<?php

if (PHP_SAPI !== 'cli' || getenv('MYPARK_DB_NAME') !== 'mypark_presentation') exit(1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/presentation-data.php';

try {
    presentation_seed();
    echo "Presentation records are ready.\n";
} catch (Throwable $error) {
    http_response_code(500);
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
