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
    if (!in_array($actor['role'], ['driver', ...PARKING_MONITOR_ROLES], true)) {
        throw new RuntimeException('You do not have access to live parking.', 403);
    }
    $now = time();
    $lots = parking_monitor_locations(mypark_database(), $snapshot['workspace'], $actor, $snapshot['lots'], $now);
    $bookings = $snapshot['bookings'];
    $result = parking_monitor_payload($lots, $bookings, $lotId, $actor, $now);
    if ($actor['role'] === 'driver' && isset($_GET['start_mode'])) {
        $period = parking_reservation_period($_GET, $now);
        $lot = $lots[$lotId];
        $layout = parking_spaces_view($lot, $bookings, $actor['id'], $now, $period);
        if ($period['scheduled'] && $layout === null) throw new RuntimeException(PARKING_SCHEDULE_NUMBERED, 422);
        if ($layout !== null) {
            $result['layout'] = $layout;
            $result['location'] = parking_monitor_summary($lot, [], $layout);
        }
        $result['period'] = $period;
    }
    echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = $error->getCode();
    if ($error instanceof RuntimeException && !($error instanceof PDOException)
        && in_array($code, [400, 401, 403, 404, 422], true)) {
        require_once dirname(__DIR__) . '/includes/localization.php';
        http_response_code($code);
        echo json_encode(['ok' => false, 'error' => t($error->getMessage())]);
    } else {
        error_log('MyPark could not read the numbered parking availability snapshot: ' . $error->getMessage());
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => 'Parking availability is temporarily unavailable.']);
    }
}
