<?php

// The named columns are the record format. Metadata retains optional legacy fields.
const MYPARK_TABLES = [
    'business_rules' => ['business_rule_history', 'change_id', null, null, [
        'int' => 'scope_id effective_at changed_at actor_id',
        'text' => 'kind subject reason',
        'json' => 'old_value new_value',
    ]],
    'lots' => ['parking_locations', 'location_id', null, null, [
        'int' => 'capacity oku_capacity deleted_by',
        'number' => 'rate lat lng approximate_lat approximate_lng',
        'text' => 'name city state address zone google_place_id deleted_at',
    ]],
    'bookings' => ['bookings', 'booking_id', null, null, [
        'int' => 'user_id lot_id paid_amount_cents expires_at reminded_for_expiry',
        'number' => 'hours fee',
        'text' => 'user lot city slot plate vehicle_id bay_type booked_bay_type status created_at receipt_id',
    ]],
    'parking_pass_plan' => ['parking_pass_plan', 'plan_key', null, null, [
        'int' => 'price_cents revision updated_at updated_by',
        'bool' => 'on_sale',
    ]],
    'parking_passes' => ['parking_passes', 'pass_id', null, null, [
        'int' => 'user_id price_cents purchased_at starts_at ends_at',
        'text' => 'plate',
    ]],
    'wallets' => ['wallets', 'user_id', null, null, [
        'number' => 'balance',
        'text' => 'pin_hash',
    ]],
    'wallet_transactions' => ['wallet_transactions', 'transaction_id', 'user_id', null, [
        'int' => 'booking_id',
        'number' => 'amount',
        'text' => 'type status created_at location reference compound plate receipt_id method',
    ]],
    'wallet_pin_attempts' => ['wallet_pin_attempts', 'purpose', 'user_id', null, [
        'int' => 'count until',
    ]],
    'receipts' => ['receipts', 'receipt_id', 'user_id', null, [
        'text' => 'type number',
        'int' => 'at amount_cents',
        'json' => 'details',
    ]],
    'reviews' => ['reviews', 'review_id', null, null, [
        'int' => 'user_id rating',
        'text' => 'review at',
    ]],
    'staff_fines' => ['staff_fines', 'fine_id', null, null, [
        'int' => 'amount_cents occurred_ts created_by version paid_amount_cents lot_id photo_version approved_rate_cents',
        'text' => 'code plate plate_key violation occurred_at notes created_at updated_at created_by_name status paid_at payment_reference voided_at void_reason violation_reason location observation',
        'json' => 'parking_evidence',
    ]],
    'staff_maintenance' => ['staff_maintenance', 'maintenance_id', null, null, [
        'int' => 'lot_id assignee_id created_by version photo_version',
        'text' => 'title description code location status category priority assignee_name progress_note created_at updated_at created_by_name deleted_at',
    ]],
    'staff_audit' => ['staff_audit', 'record_key', 'record_ref', null, [
        'int' => 'actor_id',
        'text' => 'action at actor_name reason',
        'json' => 'before after',
    ]],
    'staff_counters' => ['staff_counters', 'kind', null, 'last_id', [
        'int' => 'last_id',
    ]],
    'staff_requests' => ['staff_requests', 'request_key', null, null, [
        'text' => 'fingerprint message',
    ]],
    'staff_leave_requests' => ['staff_leave_requests', 'leave_request_id', null, null, [
        'int' => 'staff_id reviewer_id',
        'text' => 'staff_name start_date end_date reason status submitted_at reviewer_name reviewed_at',
    ]],
    'oku_submissions' => ['oku_submissions', 'submission_id', null, null, [
        'int' => 'member_id submitted_at reviewer_id reviewed_at',
        'text' => 'status proof_mime reviewer_name reason',
    ]],
    'oku_latest' => ['oku_latest', 'member_id', null, 'submission_id', [
        'text' => 'submission_id',
    ]],
    'parking_notifications' => ['parking_notifications', 'notification_id', 'user_id', null, [
        'int' => 'created_at booking_id expires_at lot_id amount_cents',
        'bool' => 'read',
        'text' => 'type location plate compound',
    ]],
    'parking_zone_notice_at' => ['parking_zone_notices', 'lot_id', 'user_id', 'notified_at', [
        'int' => 'notified_at',
    ]],
    'pending_registrations' => ['pending_registrations', 'token_hash', null, null, [
        'int' => 'expires_at password_attempts',
        'text' => 'account_name account_email account_password',
    ]],
    'workspace_counters' => ['workspace_counters', 'counter_name', null, 'counter_value', [
        'int' => 'counter_value',
    ]],
];

// Main tables use their domain ID as the primary key in each workspace.
const MYPARK_NATURAL_KEYS = [
    'lots' => ['id', 'int'],
    'bookings' => ['id', 'int'],
    'parking_passes' => ['id', 'text'],
    'staff_fines' => ['id', 'int'],
    'staff_maintenance' => ['id', 'int'],
    'staff_leave_requests' => ['id', 'int'],
    'oku_submissions' => ['id', 'text'],
    'receipts' => ['id', 'text'],
    'parking_notifications' => ['id', 'text'],
    'pending_registrations' => ['token_hash', 'text'],
];

const MYPARK_WORKSPACE_COUNTERS = ['last_booking_id', 'ops_revision', 'staff_revision'];

/** Fresh installations do not create the shared legacy tables. */
function mypark_legacy_records_exist(PDO $db): bool {
    static $known;
    $known ??= new WeakMap();
    return $known[$db] ??= (bool)$db->query("SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mypark_records' AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
}

function mypark_migrate_oku_photo(PDO $db, string $workspace, string $id, string $payload): void {
    $bytes = base64_decode($payload, true);
    if ($bytes === false || $bytes === '') throw new UnexpectedValueException('Invalid legacy OKU photo.');
    $parts = $db->prepare('SELECT bytes FROM oku_proof_photos WHERE workspace_id = ? AND submission_id = ? ORDER BY part_number');
    $parts->execute([$workspace, $id]);
    $existing = $parts->fetchAll(PDO::FETCH_COLUMN);
    if ($existing) {
        if (implode('', $existing) !== $bytes) throw new RuntimeException('Conflicting legacy OKU photo.');
        return;
    }
    $write = $db->prepare('INSERT INTO oku_proof_photos (workspace_id, submission_id, part_number, bytes) VALUES (?, ?, ?, ?)');
    foreach (str_split($bytes, MYPARK_DATABASE_PART_BYTES) as $index => $part) {
        $write->execute([$workspace, $id, $index, $part]);
    }
}

/** Group only records that belong to a parent; each child has its own SQL row. */
function mypark_record_key(string $collection, int|string $arrayKey, mixed $record): int|string {
    if (!isset(MYPARK_NATURAL_KEYS[$collection])) return $arrayKey;
    [$field, $type] = MYPARK_NATURAL_KEYS[$collection];
    $value = $record[$field] ?? null;
    if ($type === 'int' ? !is_int($value) || $value < 1 : !is_string($value) || $value === '') {
        throw new UnexpectedValueException("Missing or invalid ID in $collection.");
    }
    return $value;
}

function mypark_table_rows(array $records, ?string $group, string $collection): array {
    $rows = [];
    $groupPosition = 0;
    foreach ($group === null ? ['' => $records] : $records as $owner => $items) {
        $position = 0;
        foreach ($items as $key => $record) {
            $owner = (string)$owner;
            $key = (string)mypark_record_key($collection, $key, $record);
            $index = strlen($owner) . ':' . $owner . $key;
            if (isset($rows[$index])) throw new UnexpectedValueException("Duplicate ID in $collection.");
            $rows[$index] = [$owner, $key, $groupPosition, $position++, $record];
        }
        $groupPosition++;
    }
    return $rows;
}

function mypark_table_columns(array $fields): array {
    $columns = [];
    foreach ($fields as $type => $names) {
        foreach (explode(' ', $names) as $name) $columns[$name] = $type;
    }
    return $columns;
}

function mypark_table_json(mixed $value): string {
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
}

function mypark_table_load(PDO $db, string $workspace, string $collection): array {
    [$table, $key, $group, $scalar, $fields] = MYPARK_TABLES[$collection];
    $columns = mypark_table_columns($fields);
    $order = $group === null ? 'position' : 'group_position, position';
    $query = $db->prepare("SELECT * FROM `$table` WHERE workspace_id = ? ORDER BY $order");
    $query->execute([$workspace]);
    $result = [];
    foreach ($query as $row) {
        $record = $row['metadata'] === null ? [] : json_decode($row['metadata'], true, 512, JSON_THROW_ON_ERROR);
        if (isset(MYPARK_NATURAL_KEYS[$collection])) {
            [$field, $type] = MYPARK_NATURAL_KEYS[$collection];
            $record[$field] = $type === 'int' ? (int)$row[$key] : $row[$key];
        }
        foreach ($columns as $name => $type) {
            if ($row[$name] === null) continue;
            $record[$name] = match ($type) {
                'int' => (int)$row[$name],
                'number' => (float)$row[$name],
                'bool' => (bool)$row[$name],
                'json' => json_decode($row[$name], true, 512, JSON_THROW_ON_ERROR),
                default => $row[$name],
            };
        }
        if ($collection === 'pending_registrations') {
            foreach (['name', 'email', 'password'] as $field) {
                if (!array_key_exists('account_' . $field, $record)) continue;
                $record['account'][$field] = $record['account_' . $field];
                unset($record['account_' . $field]);
            }
        }
        $value = $scalar === null ? $record : $record[$scalar];
        if ($group === null) $result[$row[$key]] = $value;
        else $result[$row[$group]][$row[$key]] = $value;
    }
    return $result;
}

function mypark_table_save(PDO $db, string $workspace, string $collection, array $previous, array $current): void {
    if ($previous === $current) return;
    [$table, $key, $group, $scalar, $fields] = MYPARK_TABLES[$collection];
    $columns = mypark_table_columns($fields);
    $rowKey = $group === null ? ['workspace_id', $key] : ['workspace_id', $group, $key];
    $identity = implode(' AND ', array_map(static fn($name) => "`$name` = ?", $rowKey));
    $dataColumns = [...($group === null ? [] : ['group_position']), 'position', ...array_keys($columns), 'metadata'];
    $insertColumns = implode(', ', array_map(static fn($name) => "`$name`", [...$rowKey, ...$dataColumns]));
    $placeholders = implode(', ', array_fill(0, count($rowKey) + count($dataColumns), '?'));
    $updates = implode(', ', array_map(static fn($name) => "`$name` = VALUES(`$name`)", $dataColumns));
    $write = $db->prepare("INSERT INTO `$table` ($insertColumns) VALUES ($placeholders) ON DUPLICATE KEY UPDATE $updates");
    $delete = $db->prepare("DELETE FROM `$table` WHERE $identity");

    $olderRows = mypark_table_rows($previous, $group, $collection);
    $currentRows = mypark_table_rows($current, $group, $collection);
    foreach (array_diff_key($olderRows, $currentRows) as [$owner, $item]) {
        $delete->execute($group === null ? [$workspace, $item] : [$workspace, $owner, $item]);
    }
    foreach ($currentRows as $rowId => $row) {
        if (($olderRows[$rowId] ?? null) === $row) continue;
        [$owner, $item, $groupPosition, $position, $value] = $row;
        $record = $scalar === null ? $value : [$scalar => $value];
        if (!is_array($record)) throw new UnexpectedValueException("Invalid $collection record.");
        if (isset(MYPARK_NATURAL_KEYS[$collection])) unset($record[MYPARK_NATURAL_KEYS[$collection][0]]);
        if ($collection === 'pending_registrations') {
            foreach (['name', 'email', 'password'] as $field) {
                if (!array_key_exists($field, $record['account'] ?? [])) continue;
                $record['account_' . $field] = $record['account'][$field];
                unset($record['account'][$field]);
            }
            if (($record['account'] ?? []) === []) unset($record['account']);
        }
        $params = $group === null ? [$workspace, $item, $position] : [$workspace, $owner, $item, $groupPosition, $position];
        foreach ($columns as $name => $type) {
            $field = $record[$name] ?? null;
            $valid = match ($type) {
                'int' => is_int($field),
                'number' => (is_float($field) || is_int($field)) && is_finite((float)$field),
                'bool' => is_bool($field),
                'text' => is_string($field),
                'json' => true,
            };
            if ($field !== null && !$valid) {
                throw new UnexpectedValueException("Invalid field $name in $collection.");
            }
            $params[] = match (true) {
                $field === null => null,
                $type === 'json' => mypark_table_json($field),
                $type === 'bool' => (int)$field,
                default => $field,
            };
            if ($field !== null) unset($record[$name]);
        }
        $params[] = $record ? mypark_table_json($record) : null;
        $write->execute($params);
    }
}

/** Locations link to a separate photo table and wallets to their own ledger. */
function mypark_business_schema_ready(PDO $db): bool {
    static $checked;
    $checked ??= new WeakMap();
    return $checked[$db] ??= (bool)$db->query("SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'business_rule_history' AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
}

function mypark_collection_load(PDO $db, string $workspace, string $collection): array {
    if ($collection === 'business_rules' && !mypark_business_schema_ready($db)) return [];
    $records = mypark_table_load($db, $workspace, $collection);
    if ($collection === 'lots' && $records) {
        $parts = $db->prepare('SELECT location_id, bytes FROM parking_location_photo_parts
            WHERE workspace_id = ? ORDER BY location_id, part_number');
        $parts->execute([$workspace]);
        foreach ($parts as $part) {
            $key = $part['location_id'];
            $records[$key]['photo'] = ($records[$key]['photo'] ?? '') . $part['bytes'];
        }
    }
    if ($collection === 'wallets' && $records) {
        $transactions = mypark_table_load($db, $workspace, 'wallet_transactions');
        $attempts = mypark_table_load($db, $workspace, 'wallet_pin_attempts');
        foreach ($records as $key => &$wallet) {
            $wallet['transactions'] = $transactions[$key] ?? [];
            if (isset($attempts[$key])) $wallet['pin_attempts'] = $attempts[$key];
        }
        unset($wallet);
    }
    return $records;
}

function mypark_wallet_fields(array $wallets, string $field): array {
    $data = [];
    foreach ($wallets as $userId => $wallet) {
        if (!empty($wallet[$field])) $data[$userId] = $wallet[$field];
    }
    return $data;
}

function mypark_wallet_main(array $wallets): array {
    $main = [];
    foreach ($wallets as $userId => $wallet) {
        $main[$userId] = array_diff_key($wallet, ['transactions' => true, 'pin_attempts' => true]);
    }
    return $main;
}

function mypark_location_main(array $locations): array {
    foreach ($locations as &$location) {
        if (!empty($location['photo'])) unset($location['photo']);
    }
    unset($location);
    return $locations;
}

function mypark_collection_save(PDO $db, string $workspace, string $collection, array $previous, array $current): void {
    if ($previous === $current) return;
    if ($collection === 'wallets') {
        mypark_table_save($db, $workspace, 'wallets', mypark_wallet_main($previous), mypark_wallet_main($current));
        foreach (['transactions' => 'wallet_transactions', 'pin_attempts' => 'wallet_pin_attempts'] as $field => $table) {
            mypark_table_save($db, $workspace, $table, mypark_wallet_fields($previous, $field), mypark_wallet_fields($current, $field));
        }
        return;
    }
    if ($collection !== 'lots') {
        mypark_table_save($db, $workspace, $collection, $previous, $current);
        return;
    }
    mypark_table_save($db, $workspace, 'lots', mypark_location_main($previous), mypark_location_main($current));
    $delete = $db->prepare('DELETE FROM parking_location_photo_parts WHERE workspace_id = ? AND location_id = ?');
    $write = $db->prepare('INSERT INTO parking_location_photo_parts (workspace_id, location_id, part_number, bytes) VALUES (?, ?, ?, ?)');
    $previousById = array_column($previous, null, 'id');
    foreach ($current as $location) {
        $locationId = $location['id'];
        $photo = $location['photo'] ?? '';
        if (($previousById[$locationId]['photo'] ?? '') === $photo) continue;
        $delete->execute([$workspace, $locationId]);
        if ($photo !== '') {
            foreach (str_split($photo, MYPARK_DATABASE_PART_BYTES) as $index => $bytes) {
                $write->execute([$workspace, $locationId, $index, $bytes]);
            }
        }
    }
}
