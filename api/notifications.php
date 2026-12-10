<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

if (!me()) {
    http_response_code(401);
    exit('{}');
}
require_login();
$account = me();
if ($account['role'] === 'staff') {
    http_response_code(403);
    exit('{}');
}

$userId = $account['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'check_demo_arrival') {
        if (!parking_arrival_demo_allowed($account)) {
            http_response_code(403);
            exit('{}');
        }
        $zoneId = filter_var($_POST['lot_id'] ?? null, FILTER_VALIDATE_INT);
        if ($zoneId === false || !isset(parking_alert_zones()[$zoneId])) {
            http_response_code(422);
            exit('{}');
        }
        $lot = array_column(bookable_parking_locations(), null, 'id')[$zoneId];
        echo json_encode([
            'covered' => parking_arrival_coverage($userId, $lot, time()) !== null,
            'location' => $lot['name'],
        ], JSON_THROW_ON_ERROR);
        exit;
    }
    if (($_POST['action'] ?? '') === 'read') {
        $ids = explode(',', substr($_POST['ids'] ?? '', 0, 1500));
        foreach ($ids as $id) {
            if (isset(MyParkData::$records['parking_notifications'][$userId][$id])) {
                MyParkData::$records['parking_notifications'][$userId][$id]['read'] = true;
            }
        }
    } elseif (($_POST['action'] ?? '') === 'zone') {
        if ($account['role'] !== 'user') {
            http_response_code(403);
            exit('{}');
        }
        $zoneId = filter_var($_POST['lot_id'] ?? null, FILTER_VALIDATE_INT);
        if ($zoneId === false || !isset(parking_alert_zones()[$zoneId])) {
            http_response_code(422);
            exit('{}');
        }
        parking_zone_notice($userId, $zoneId);
    } else {
        http_response_code(400);
        exit('{}');
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('{}');
}

$items = parking_notification_items($account);
$unread = array_filter($items, fn($notice) => !$notice['read']);
$statuses = array_column(MyParkData::$records['bookings'], 'status', 'id');
$now = time();
$live = array_filter($unread, fn($notice) => match ($notice['type']) {
    'ending' => $notice['expires_at'] > $now && ($statuses[$notice['booking_id']] ?? '') === 'active',
    'zone', 'cancelled', 'account_restored' => $now - $notice['created_at'] <= 120,
    // Wallet top-ups display their confirmation on the checkout return page.
    'payment' => isset($notice['location']) && !isset($notice['compound']) && $now - $notice['created_at'] <= 120,
    default => false,
});

$result = [
    'unread' => count($unread),
    'parking_restricted' => !empty(MyParkData::$records['users'][$_SESSION['mypark_account_key'] ?? '']['parking_restrictions']),
    'preview' => parking_notice_list(array_slice($items, 0, 3)),
    'live' => array_values(array_map(fn($notice) => [
        'id' => $notice['id'], 'type' => $notice['type'], 'message' => parking_notice_message($notice),
        'arrival_lot_id' => !empty($notice['arrival']) ? $notice['lot_id'] : null,
    ], $live)),
];
if (($_GET['all'] ?? '') === '1') $result['inbox'] = parking_notice_list($items, true);
echo json_encode($result, JSON_THROW_ON_ERROR);
