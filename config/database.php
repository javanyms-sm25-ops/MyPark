<?php

require_once __DIR__ . '/database-name.php';

// Local XAMPP defaults. For other accounts, supply credentials via the PHP environment.
return [
    'host' => getenv('MYPARK_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('MYPARK_DB_PORT') ?: '3306',
    'name' => mypark_database_name(),
    'user' => getenv('MYPARK_DB_USER') ?: 'root',
    'password' => (string)getenv('MYPARK_DB_PASSWORD'),
];
