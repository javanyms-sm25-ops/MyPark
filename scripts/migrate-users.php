<?php
// Run after backing up the database: php scripts/migrate-users.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/database.php';

try {
    $db = mypark_database();
    $schema = file_get_contents(dirname(__DIR__) . '/sql/database.sql');
    // Install only the account tables; do not run unrelated schema upgrades.
    foreach (['users', 'user_photo_parts'] as $table) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . $table . ' \(.*?\) ENGINE=.*?;/s', $schema, $match)) {
            throw new RuntimeException('Account schema was not found.');
        }
        $db->exec($match[0]);
    }
    $db->beginTransaction();
    $workspaces = $db->query('SELECT id FROM mypark_workspaces ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
    $migrated = 0;
    $seeded = 0;
    foreach ($workspaces as $workspace) {
        $migrated += mypark_users_migrate($db, $workspace);
        if (!mypark_users_load($db, $workspace)) {
            $accounts = mypark_initial_users();
            mypark_users_save($db, $workspace, [], $accounts);
            $seeded += count($accounts);
        }
    }
    $db->commit();
    echo "Users table ready. Migrated: $migrated; initial accounts created: $seeded." . PHP_EOL;
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, 'User migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
