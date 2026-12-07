<?php

function mypark_database_name(): string {
    static $name;
    if ($name !== null) return $name;

    $environmentName = getenv('MYPARK_DB_NAME');
    if ($environmentName !== false && $environmentName !== '') return $name = $environmentName;

    $localFile = __DIR__ . '/presentation.local.php';
    $localPort = mypark_loopback_preview_port();
    if ($localPort !== null && is_file($localFile)) {
        $preview = require $localFile;
        if ($preview === $localPort) return $name = 'mypark_presentation';
        if (is_array($preview) && ($preview['team_port'] ?? null) === $localPort) {
            return $name = 'mypark_team_presentation';
        }
    }
    return $name = 'mypark_sabah';
}

function mypark_loopback_preview_port(): ?int {
    if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        return null;
    }
    $port = (int)($_SERVER['SERVER_PORT'] ?? 0);
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    return $port > 0 && in_array($host, ["localhost:$port", "127.0.0.1:$port", "[::1]:$port"], true) ? $port : null;
}
