<?php

require dirname(__DIR__) . '/includes/availability-snapshot.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

try {
    $snapshot = mypark_availability_snapshot();
    if (!in_array($snapshot['role'], ['driver', 'admin', 'superadmin'], true)) {
        http_response_code(403);
        exit;
    }

    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $photo = array_column($snapshot['lots'], 'photo', 'id')[$id] ?? '';
    if (!preg_match('~\Adata:(image/(?:jpeg|png|webp));base64,~', $photo, $header)) {
        http_response_code(404);
        exit;
    }
    $bytes = base64_decode(substr($photo, strlen($header[0])), true);
    if (!$bytes) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: ' . $header[1]);
    header('Content-Length: ' . strlen($bytes));
    if ($method === 'GET') echo $bytes;
} catch (Throwable $error) {
    $status = $error->getCode();
    if ($error instanceof RuntimeException && !($error instanceof PDOException) && in_array($status, [401, 403], true)) {
        http_response_code($status);
    } else {
        error_log('MyPark could not read the parking location photo.');
        http_response_code(503);
    }
}
