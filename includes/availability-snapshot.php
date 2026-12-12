<?php

require_once __DIR__ . '/demo-session.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/parking-capacity.php';

function mypark_availability_snapshot(): array {
    start_mypark_session(false);
    $session = $_SESSION;
    session_write_close();
    if (!isset($session['user'])) throw new RuntimeException('Please sign in again.', 401);

    $snapshot = MyParkData::readParkingState($session);
    $snapshot['lots'] = $snapshot['role'] === 'driver'
        ? bookable_parking_locations($snapshot['lots']) : active_parking_locations($snapshot['lots']);
    $checkedAt = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
    $now = $checkedAt->getTimestamp();
    $snapshot['bookings'] = array_filter($snapshot['bookings'], static fn(array $booking): bool =>
        parking_booking_is_live($booking, $now));
    $snapshot['checkedAt'] = $checkedAt->format(DATE_ATOM);
    return $snapshot;
}
