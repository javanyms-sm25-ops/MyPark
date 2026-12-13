<?php

require_once dirname(__DIR__) . '/includes/demo-session.php';
require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/parking-monitor-data.php';
require_once dirname(__DIR__) . '/includes/parking-layout-image.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

try {
    start_mypark_session(false);
    $session = $_SESSION;
    session_write_close();
    if (!isset($session['user'])) throw new RuntimeException('Please sign in again.', 401);

    $id = parking_monitor_location_id($_GET['lot_id'] ?? null);
    $snapshot = MyParkData::readParkingState($session, withPhotos: false);
    $actor = ['role' => $snapshot['role'], 'id' => $snapshot['account_id']];
    $lots = parking_monitor_locations(mypark_database(), $snapshot['workspace'], $actor, $snapshot['lots'], time());
    $draft = ($_GET['draft'] ?? '') === '1';
    if ($draft && $actor['role'] !== 'superadmin') throw new RuntimeException('Parking layout photo unavailable.', 404);
    $background = $lots[$id][$draft ? 'parking_layout_draft' : 'parking_layout']['background'] ?? null;
    $key = $background['key'] ?? '';
    $mime = $background['mime'] ?? '';
    if ($key === '' || $key !== ($_GET['v'] ?? null) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('Parking layout photo unavailable.', 404);
    }

    $path = parking_layout_image_path($key);
    $limit = $mime === 'image/png' ? PARKING_LAYOUT_PNG_LIMIT : PARKING_LOCATION_PHOTO_LIMIT;
    $bytes = @file_get_contents($path, false, null, 0, $limit + 1);
    if ($bytes === false || strlen($bytes) > $limit) {
        throw new RuntimeException('Parking layout photo unavailable.', 404);
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($bytes));
    if ($method === 'GET') echo $bytes;
} catch (Throwable $error) {
    $status = $error->getCode();
    if ($error instanceof RuntimeException && !($error instanceof PDOException) && in_array($status, [401, 403, 404], true)) {
        http_response_code($status);
    } else {
        error_log('MyPark could not load a parking layout photo.');
        http_response_code(503);
    }
}
