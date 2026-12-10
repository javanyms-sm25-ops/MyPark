<?php
// Existing installations: php scripts/migrate-team-message-reads.php
// Only adds the read-receipt table; does not modify or delete any messages.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/includes/database.php';
try {
    mypark_database()->exec(file_get_contents(dirname(__DIR__) . '/sql/team-message-reads.sql'));
    echo "Team message read receipts ready. Existing messages preserved.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Read-receipt upgrade failed (" . $error->getCode() . ").\n");
    exit(1);
}
