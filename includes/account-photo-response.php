<?php

require_once __DIR__ . '/demo-session.php';
require_once __DIR__ . '/database.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    return;
}

$id = filter_var($_GET['account_photo'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    http_response_code(404);
    return;
}

try {
    start_mypark_session(false);
    $session = $_SESSION;
    session_write_close();
    if (!in_array($session['user']['role'] ?? '', ['admin', 'superadmin'], true)) {
        http_response_code(isset($session['user']) ? 403 : 401);
        return;
    }

    $photo = MyParkData::readAccountPhoto($session, $id);
    if (!preg_match('~\Adata:(image/(?:jpeg|png|webp));base64,~', $photo, $header)) {
        http_response_code(404);
        return;
    }
    $bytes = base64_decode(substr($photo, strlen($header[0])), true);
    if (!$bytes) {
        http_response_code(404);
        return;
    }

    header('Content-Type: ' . $header[1]);
    header('Content-Length: ' . strlen($bytes));
    if ($method === 'GET') echo $bytes;
} catch (Throwable $error) {
    if ($error instanceof RuntimeException && !($error instanceof PDOException) && $error->getCode() === 403) {
        http_response_code(403);
    } else {
        error_log('MyPark could not read the account photo.');
        http_response_code(503);
    }
}
