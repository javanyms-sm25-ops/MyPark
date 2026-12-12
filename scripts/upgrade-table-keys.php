<?php

function mypark_schema_table(string $schema, string $table): string {
    if (!preg_match('/^CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . ' \(.*?^\) ENGINE=[^;]+;/ms', $schema, $match)) {
        throw new RuntimeException("Missing schema for $table.");
    }
    return $match[0];
}

/** Convert an existing users table before importing legacy accounts. */
function mypark_upgrade_driver_role(PDO $db): void {
    $role = $db->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(PDO::FETCH_ASSOC);
    $type = $role['Type'] ?? '';
    if ($type === "enum('superadmin','admin','staff','driver')") return;

    // Retain both values until the data is updated so an interrupted migration can be retried.
    if ($type === "enum('superadmin','admin','staff','user')") {
        $db->exec("ALTER TABLE users MODIFY COLUMN role ENUM('superadmin','admin','staff','user','driver') NOT NULL");
    } elseif ($type !== "enum('superadmin','admin','staff','user','driver')") {
        throw new RuntimeException('Unexpected account role definition. The users table was left unchanged.');
    }
    $db->exec("UPDATE users SET role = 'driver' WHERE role = 'user'");
    $db->exec("ALTER TABLE users MODIFY COLUMN role ENUM('superadmin','admin','staff','driver') NOT NULL");
}

/** Replace the previous table layout without converting records in place. */
function mypark_upgrade_table_keys(PDO $db, string $schema): int {
    $columns = [];
    foreach ($db->query('SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() ORDER BY ORDINAL_POSITION') as $row) {
        $columns[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row['DATA_TYPE'];
    }
    $upgrade = [];
    if (isset($columns['users']['record_key'])) {
        $upgrade['users'] = ['user_id' => 'id', 'full_name' => 'name', 'password_hash' => 'password', 'login_key' => 'record_key'];
        if (isset($columns['user_photo_parts'])) $upgrade['user_photo_parts'] = [];
    }
    foreach (MYPARK_NATURAL_KEYS as $collection => [$field]) {
        [$table, $key] = MYPARK_TABLES[$collection];
        if (!isset($columns[$table]['record_key'])) continue;
        $upgrade[$table] = [$key => $field];
        if ($table === 'parking_locations' && isset($columns['parking_location_photo_parts'])) {
            $upgrade['parking_location_photo_parts'] = ['location_id' => 'parking_locations.id'];
        }
    }
    if (($columns['wallets']['balance'] ?? null) === 'double') {
        $upgrade['wallets'] = [];
        if (isset($columns['wallet_transactions'])) {
            $upgrade['wallet_transactions'] = isset($columns['wallet_transactions']['record_key']) ? ['transaction_id' => 'record_key'] : [];
        }
        if (isset($columns['wallet_pin_attempts'])) $upgrade['wallet_pin_attempts'] = [];
    } elseif (isset($columns['wallet_transactions']['record_key'])) {
        $upgrade['wallet_transactions'] = ['transaction_id' => 'record_key'];
    }
    if (isset($columns['reviews']['record_key'])) $upgrade['reviews'] = ['review_id' => 'record_key'];
    if (!$upgrade) return 0;

    foreach ($db->query('SELECT DISTINCT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()') as $key) {
        if (isset($upgrade[$key['REFERENCED_TABLE_NAME']]) && !isset($upgrade[$key['TABLE_NAME']])) {
            throw new RuntimeException('A dependent database table needs to be upgraded first.');
        }
    }
    // A deployment interrupted during staging leaves the original tables in place.
    // Do not reuse or remove a pre-existing temporary table.
    foreach (array_keys($upgrade) as $table) {
        if (isset($columns['_mp_next_' . $table]) || isset($columns['_mp_previous_' . $table])) {
            throw new RuntimeException("Another table upgrade left temporary tables for $table.");
        }
    }
    $db->exec("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@session.sql_mode, ''), 'STRICT_ALL_TABLES')");
    $created = [];
    $swapped = false;
    try {
        foreach (array_keys($upgrade) as $table) {
            $ddl = mypark_schema_table($schema, $table);
            $ddl = str_replace("EXISTS $table (", "EXISTS `_mp_next_$table` (", $ddl);
            $ddl = preg_replace_callback('/REFERENCES ([a-z_]+) \(/', static function (array $match) use ($upgrade): string {
                return isset($upgrade[$match[1]]) ? 'REFERENCES `_mp_next_' . $match[1] . '` (' : $match[0];
            }, $ddl);
            $db->exec($ddl);
            $created[] = $table;
        }
        $db->beginTransaction();
        $db->query('SELECT id FROM mypark_workspaces ORDER BY id FOR UPDATE')->fetchAll();
        foreach ($upgrade as $table => $aliases) {
            $next = '_mp_next_' . $table;
            $money = ['parking_locations' => 'rate', 'bookings' => 'fee', 'wallets' => 'balance', 'wallet_transactions' => 'amount'];
            if (isset($money[$table])) {
                $amount = $money[$table];
                $fractions = $db->query("SELECT 1 FROM `$table`
                    WHERE ABS(`$amount` - ROUND(`$amount`, 2)) > 0.00000001 LIMIT 1")->fetchColumn();
                if ($fractions) throw new RuntimeException("Amounts with more than two decimal places need review in $table.");
            }
            $dest = $db->query("SHOW COLUMNS FROM `$next`")->fetchAll(PDO::FETCH_COLUMN);
            $source = [];
            $consumed = [];
            foreach ($dest as $column) {
                $old = $aliases[$column] ?? $column;
                if ($old === 'parking_locations.id') {
                    $source[] = 'location.id';
                    $consumed['record_key'] = true;
                    continue;
                }
                if (!isset($columns[$table][$old])) throw new RuntimeException("Cannot copy $table.$column.");
                $consumed[$old] = true;
                $source[] = $table === 'users' && $column === 'role'
                    ? "CASE WHEN source.role = 'user' THEN 'driver' ELSE source.role END"
                    : "source.`$old`";
            }
            $unexpected = array_diff_key($columns[$table], $consumed, ['record_key' => true]);
            if ($unexpected) throw new RuntimeException("Unexpected columns in $table. Original data has been kept.");
            $from = "`$table` AS source";
            if ($table === 'parking_location_photo_parts') {
                $from .= ' JOIN parking_locations AS location ON location.workspace_id = source.workspace_id
                    AND location.record_key = source.record_key';
            }
            $destSql = implode(', ', array_map(static fn($name) => "`$name`", $dest));
            $sourceSql = implode(', ', $source);
            $db->exec("INSERT INTO `$next` ($destSql) SELECT $sourceSql FROM $from");
            $before = (int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
            $after = (int)$db->query("SELECT COUNT(*) FROM `$next`")->fetchColumn();
            if ($before !== $after) throw new RuntimeException("Row count changed for $table.");
        }
        $db->commit();
        $rename = [];
        foreach (array_keys($upgrade) as $table) {
            $rename[] = "`$table` TO `_mp_previous_$table`";
            $rename[] = "`_mp_next_$table` TO `$table`";
        }
        $db->exec('RENAME TABLE ' . implode(', ', $rename));
        $swapped = true;
        foreach (array_reverse($created) as $table) $db->exec("DROP TABLE `_mp_previous_$table`");
        return count($upgrade);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if (!$swapped) {
            foreach (array_reverse($created) as $table) $db->exec("DROP TABLE IF EXISTS `_mp_next_$table`");
        }
        throw $error;
    }
}
