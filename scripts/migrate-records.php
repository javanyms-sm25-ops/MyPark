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
    foreach (['users', 'user_photo_parts', ...$tables, 'parking_location_photo_parts', 'oku_proof_photos', 'payment_records',
        'staff_leave_evidence_parts', 'team_message_threads', 'team_message_posts', 'team_message_recipients'] as $table) {
        $db->exec(mypark_schema_table($schema, $table));
    }
    mypark_upgrade_driver_role($db);
    $db->exec('ALTER TABLE parking_locations
        ADD COLUMN IF NOT EXISTS `state` VARCHAR(64) NULL AFTER city,
        ADD COLUMN IF NOT EXISTS `approximate_lat` DOUBLE NULL AFTER lng,
        ADD COLUMN IF NOT EXISTS `approximate_lng` DOUBLE NULL AFTER approximate_lat');
    preg_match_all('/^CREATE TRIGGER IF NOT EXISTS payment_records_(?:no_update|no_delete)\b[^;]+;/m', $schema, $guards);
    if (count($guards[0]) !== 2) throw new RuntimeException('Missing payment history protections.');
    foreach ($guards[0] as $trigger) $db->exec($trigger);
    $db->beginTransaction();
    $workspaces = $db->query('SELECT id FROM mypark_workspaces ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
    $moved = 0;
    foreach ($workspaces as $workspace) {
        $moved += MyParkData::migrateWorkspace($db, $workspace);
        $sources = [];
        foreach (MYPARK_PAYMENT_SOURCES as $collection) {
            $sources[$collection] = mypark_collection_load($db, $workspace, $collection);
        }
        mypark_archive_payments($db, $workspace, [], $sources);
    }
    $db->commit();
    echo "Dedicated tables ready. Updated $upgraded tables and migrated $moved legacy records." . PHP_EOL;
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    // PDO messages can contain personal values from a failed write.
    $message = $error instanceof PDOException ? 'Database error ' . $error->getCode() : $error->getMessage();
    fwrite(STDERR, 'Record migration failed: ' . $message . PHP_EOL);
    exit(1);
}
