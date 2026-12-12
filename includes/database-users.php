<?php

/** Keep the existing development accounts consistent in setup and web requests. */
function mypark_initial_users(): array {
    $accounts = [
        [1, 'Super Admin', 'superadmin@park.com', 'super123', 'superadmin'],
        [2, 'Parking Admin', 'admin@park.com', 'admin123', 'admin'],
        [3, 'Ho Shin You', 'staff@park.com', 'staff123', 'staff'],
        [4, 'Jensen Huang', 'user@park.com', 'user123', 'driver'],
        [5, 'Jack Black', 'user2@gmail.com', 'user123', 'driver'],
    ];
    return array_map(static fn(array $account): array => [
        'id' => $account[0], 'name' => $account[1], 'email' => $account[2],
        'password' => password_hash($account[3], PASSWORD_DEFAULT),
        'role' => $account[4], 'blocked' => false,
    ], $accounts);
}

function mypark_account_is_blocked(bool $blocked, mixed $until, int $now): bool {
    return $blocked && (!is_int($until) || $until > $now);
}

/** Map normalized account columns to the format shared by the account workflows. */
function mypark_users_load(PDO $db, string $workspace, ?string $key = null): array {
    $query = $db->prepare('SELECT * FROM users WHERE workspace_id = ?'
        . ($key === null ? '' : ' AND login_key = ?') . ' ORDER BY position');
    $query->execute($key === null ? [$workspace] : [$workspace, $key]);
    $photos = $db->prepare('SELECT bytes FROM user_photo_parts
        WHERE workspace_id = ? AND user_id = ? ORDER BY part_number');
    $accounts = [];
    $now = time();
    foreach ($query as $row) {
        $account = [
            'id' => (int)$row['user_id'], 'name' => $row['full_name'], 'email' => $row['email'],
            'password' => $row['password_hash'], 'role' => $row['role'] === 'user' ? 'driver' : $row['role'],
            'blocked' => (bool)$row['blocked'],
        ];
        foreach (['phone', 'email_verified_at', 'can_review_oku'] as $field) {
            if ($row[$field] !== null) $account[$field] = $field === 'can_review_oku' ? (bool)$row[$field] : $row[$field];
        }
        $account += json_decode($row['metadata'], true, 512, JSON_THROW_ON_ERROR);
        $account['blocked'] = mypark_account_is_blocked($account['blocked'], $account['blocked_until'] ?? null, $now);
        if (!$account['blocked']) unset($account['blocked_until'], $account['block_reason']);
        $photos->execute([$workspace, $row['user_id']]);
        $parts = $photos->fetchAll(PDO::FETCH_COLUMN);
        if ($parts) $account['photo'] = implode('', $parts);
        $accounts[$row['login_key']] = $account;
    }
    return $accounts;
}

/** Persist accounts within the same workspace transaction as bookings and wallets. */
function mypark_users_save(PDO $db, string $workspace, array $previous, array $current): void {
    if ($previous === $current) return;
    $insert = $db->prepare('INSERT INTO users
        (workspace_id, login_key, position, user_id, full_name, email, password_hash, role, blocked, phone, email_verified_at, can_review_oku, metadata)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    // An UPDATE targets only its original key. A conflicting email or ID must fail,
    // rather than letting an upsert silently overwrite another account.
    $update = $db->prepare('UPDATE users SET position = ?, user_id = ?, full_name = ?, email = ?, password_hash = ?,
        role = ?, blocked = ?, phone = ?, email_verified_at = ?, can_review_oku = ?, metadata = ?
        WHERE workspace_id = ? AND login_key = ?');
    $delete = $db->prepare('DELETE FROM users WHERE workspace_id = ? AND login_key = ?');
    $clearPhoto = $db->prepare('DELETE FROM user_photo_parts WHERE workspace_id = ? AND user_id = ?');
    $writePhoto = $db->prepare('INSERT INTO user_photo_parts (workspace_id, user_id, part_number, bytes) VALUES (?, ?, ?, ?)');
    foreach (array_keys(array_diff_key($previous, $current)) as $key) $delete->execute([$workspace, (string)$key]);
    $order = array_flip(array_keys($previous));
    $columns = array_fill_keys(['id', 'name', 'email', 'password', 'role', 'blocked', 'phone', 'email_verified_at', 'can_review_oku', 'photo'], true);
    $position = 0;
    $memberRole = null;
    foreach ($current as $key => $account) {
        $old = $previous[$key] ?? null;
        if (($order[$key] ?? null) !== $position || $old !== $account) {
            if (!is_int($account['id'] ?? null) || $account['id'] < 1
                || !is_string($account['name'] ?? null) || strlen($account['name']) > 65535
                || !is_string($account['email'] ?? null) || strlen($account['email']) > 254
                || !is_string($account['password'] ?? null) || strlen($account['password']) > 255
                || !in_array($account['role'] ?? null, ['superadmin', 'admin', 'staff', 'driver'], true)
                || !is_bool($account['blocked'] ?? null)
                || (isset($account['phone']) && (!is_string($account['phone']) || strlen($account['phone']) > 50))
                || (isset($account['email_verified_at']) && (!is_string($account['email_verified_at']) || strlen($account['email_verified_at']) > 40))
                || (isset($account['can_review_oku']) && !is_bool($account['can_review_oku']))
                || (isset($account['photo']) && !is_string($account['photo']))) {
                throw new UnexpectedValueException('Invalid account fields. No account was truncated or replaced.');
            }
            if ($old !== null && $old['id'] !== $account['id']) throw new LogicException('An existing account ID cannot change.');
            $extra = array_diff_key($account, $columns);
            // Retain explicit nulls and an empty photo without changing optional-field semantics.
            foreach (['phone', 'email_verified_at', 'can_review_oku', 'photo'] as $field) {
                if (array_key_exists($field, $account) && ($account[$field] === null || $account[$field] === '')) $extra[$field] = $account[$field];
            }
            // Older databases can still store the driver role as user.
            $role = $account['role'];
            if ($role === 'driver') {
                if ($memberRole === null) {
                    $roleColumn = $db->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(PDO::FETCH_ASSOC);
                    $memberRole = str_contains($roleColumn['Type'], "'driver'") ? 'driver' : 'user';
                }
                $role = $memberRole;
            }
            $values = [$position, $account['id'], $account['name'], $account['email'], $account['password'], $role,
                (int)$account['blocked'], $account['phone'] ?? null, $account['email_verified_at'] ?? null,
                isset($account['can_review_oku']) ? (int)$account['can_review_oku'] : null,
                json_encode((object)$extra, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION)];
            if ($old === null) $insert->execute([$workspace, (string)$key, ...$values]);
            else $update->execute([...$values, $workspace, (string)$key]);
            if ($old === null || ($old['photo'] ?? null) !== ($account['photo'] ?? null)) {
                $clearPhoto->execute([$workspace, $account['id']]);
                if (isset($account['photo']) && $account['photo'] !== '') {
                    foreach (str_split($account['photo'], MYPARK_DATABASE_PART_BYTES) as $part => $bytes) {
                        $writePhoto->execute([$workspace, $account['id'], $part, $bytes]);
                    }
                }
            }
        }
        $position++;
    }
}

/** Move old JSON accounts only after their normalized replacements are stored. */
function mypark_users_migrate(PDO $db, string $workspace): int {
    if (!mypark_legacy_records_exist($db)) return 0;
    $query = $db->prepare("SELECT collection, record_key, payload FROM mypark_records
        WHERE workspace_id = ? AND collection IN ('users', 'demo_users') ORDER BY collection, position");
    $query->execute([$workspace]);
    $rows = $query->fetchAll();
    if (!$rows) return 0;
    $parts = $db->prepare("SELECT bytes FROM mypark_record_parts
        WHERE workspace_id = ? AND collection = ? AND record_key = ? ORDER BY part_number");
    $existing = mypark_users_load($db, $workspace);
    $accounts = $existing;
    foreach ($rows as $row) {
        $payload = $row['payload'];
        if ($payload === 'null') {
            $parts->execute([$workspace, $row['collection'], $row['record_key']]);
            $payload = implode('', $parts->fetchAll(PDO::FETCH_COLUMN));
        }
        $account = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($account)) throw new UnexpectedValueException('Invalid legacy account.');
        if (($account['role'] ?? null) === 'user') $account['role'] = 'driver';
        if (isset($accounts[$row['record_key']]) && $accounts[$row['record_key']] != $account) {
            throw new RuntimeException('Legacy account conflicts with the users table. No records were replaced.');
        }
        $accounts[$row['record_key']] = $account;
    }
    mypark_users_save($db, $workspace, $existing, $accounts);
    $db->prepare("DELETE FROM mypark_records WHERE workspace_id = ? AND collection IN ('users', 'demo_users')")->execute([$workspace]);
    return count($rows);
}
