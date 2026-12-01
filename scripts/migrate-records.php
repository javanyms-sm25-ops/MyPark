<?php
// Install the new tables, then move old records under the workspace lock.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/database.php';
require_once __DIR__ . '/upgrade-table-keys.php';

try {
    $db = mypark_database();
    $schema = file_get_contents(dirname(__DIR__) . '/sql/database.sql');
    $upgraded = mypark_upgrade_table_keys($db, $schema);
    $tables = array_column(MYPARK_TABLES, 0);
    foreach (['users', 'user_photo_parts', ...$tables, 'parking_location_photo_parts', 'oku_proof_photos'] as $table) {
        $db->exec(mypark_schema_table($schema, $table));
    }
    $db->beginTransaction();
    $workspaces = $db->query('SELECT id FROM mypark_workspaces ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
    $moved = 0;
    foreach ($workspaces as $workspace) $moved += MyParkData::migrateWorkspace($db, $workspace);
    $db->commit();
    echo "Dedicated tables ready. Updated $upgraded tables and migrated $moved legacy records." . PHP_EOL;
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    // PDO messages can contain personal values from a failed write.
    $message = $error instanceof PDOException ? 'Database error ' . $error->getCode() : $error->getMessage();
    fwrite(STDERR, 'Record migration failed: ' . $message . PHP_EOL);
    exit(1);
}
