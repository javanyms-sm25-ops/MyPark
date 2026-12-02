<?php

require_once dirname(__DIR__) . '/includes/demo-session.php';
require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/parking-monitor-data.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    echo json_encode(['ok' => false, 'error' => 'Only retrieval is available on this endpoint.']);
    exit;
}

try {
    $lotId = parking_monitor_location_id($_GET['lot_id'] ?? null);
    if ($lotId === null) throw new RuntimeException('Choose a parking location.', 400);
    start_mypark_session(false);
    $session = $_SESSION;
    session_write_close();
    if (!isset($session['user'])) throw new RuntimeException('Please sign in again.', 401);
    $snapshot = MyParkData::readParkingState($session, withPhotos: false);
    $actor = ['id' => $snapshot['account_id'], 'role' => $snapshot['role']];
    if (!in_array($actor['role'], ['user', ...PARKING_MONITOR_ROLES], true)) {
        throw new RuntimeException('You do not have access to live parking.', 403);
    }
    $now = time();
    $lots = parking_monitor_locations(mypark_database(), $snapshot['workspace'], $actor, $snapshot['lots'], $now);
    $result = parking_monitor_payload($lots, $snapshot['bookings'], $lotId, $actor, $now);
    echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = $error->getCode();
    if ($error instanceof RuntimeException && !($error instanceof PDOException) && in_array($code, [400, 401, 403, 404], true)) {
        http_response_code($code);
        echo json_encode(['ok' => false, 'error' => $error->getMessage()]);
    } else {
        error_log('MyPark could not read the numbered parking availability snapshot: ' . $error->getMessage());
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => 'Parking availability is temporarily unavailable.']);
    }
}
