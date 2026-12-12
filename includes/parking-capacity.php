<?php

require_once __DIR__ . '/parking-pricing.php';
require_once __DIR__ . '/parking-spaces.php';

// Keep the existing regular key so older records and booking links work as Zone A.
const PARKING_BAY_TYPES = [
    'regular' => 'Zone A (uncovered)',
    'zone_b' => 'Zone B (covered)',
    'oku' => 'OKU parking',
];

function booking_expiry(array $booking): ?int {
    $expiry = filter_var($booking['expires_at'] ?? null, FILTER_VALIDATE_INT);
    if ($expiry !== false && $expiry > 0) return $expiry;

    // Older reservations use their original start time rather than a new countdown.
    $hours = parking_duration_hours($booking['hours'] ?? null);
    $start = booking_start($booking);
    if ($start === null || $hours === false) return null;
    return $start + (int)($hours * 3600);
}

function booking_start(array $booking): ?int {
    $scheduled = filter_var($booking['starts_at'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($scheduled !== false) return $scheduled;
    $created = $booking['created_at'] ?? '';
    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $created, new DateTimeZone('Asia/Kuala_Lumpur'));
    return $start && $start->format('Y-m-d H:i') === $created ? $start->getTimestamp() : null;
}

function active_parking_locations(?array $lots = null): array {
    return array_values(array_filter($lots ?? MyParkData::$records['lots'], static fn(array $lot): bool => !isset($lot['deleted_at'])));
}

function bookable_parking_locations(?array $lots = null): array {
    return array_values(array_filter(active_parking_locations($lots), static fn(array $lot): bool => empty($lot['hidden_from_booking'])));
}

function popular_parking_locations(array $lots, array $bookings): array {
    $paymentCounts = [];
    foreach ($bookings as $booking) {
        $lotId = $booking['lot_id'] ?? null;
        $paidCents = $booking['paid_amount_cents'] ?? (int)round((float)($booking['fee'] ?? 0) * 100);
        if ($lotId === null || $paidCents <= 0 || !empty($booking['refunded_at'])
            || !in_array($booking['status'] ?? '', ['scheduled', 'active', 'completed'], true)) continue;
        $paymentCounts[$lotId] = ($paymentCounts[$lotId] ?? 0) + 1;
    }
    usort($lots, static fn(array $first, array $second): int =>
        ($paymentCounts[$second['id']] ?? 0) <=> ($paymentCounts[$first['id']] ?? 0));
    return $lots;
}

function parking_lot_capacity(array $lot): ?int {
    $capacity = filter_var($lot['capacity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    return $capacity === false ? null : $capacity;
}

function parking_lot_zone(array $lot): string {
    if (isset($lot['zone'])) return $lot['zone'] === 'zone_b' ? 'zone_b' : 'regular';
    // A legacy location that was already entirely covered can keep its Zone B rate.
    $paidCapacity = (parking_lot_capacity($lot) ?? 0) - (int)($lot['oku_capacity'] ?? 0);
    return $paidCapacity > 0 && (int)($lot['zone_b_capacity'] ?? 0) === $paidCapacity ? 'zone_b' : 'regular';
}

function parking_booking_bay_type(array $booking): string {
    $type = $booking['bay_type'] ?? 'regular';
    return isset(PARKING_BAY_TYPES[$type]) ? $type : 'regular';
}

function parking_live_bookings_by_lot(array $bookings, ?int $now = null): array {
    $byLot = [];
    $now ??= time();
    foreach ($bookings as $booking) {
        if (parking_booking_is_live($booking, $now)) $byLot[$booking['lot_id']][] = $booking;
    }
    return $byLot;
}

function parking_occupancy_by_lot(array $bookings): array {
    return array_map(static fn(array $sessions): array =>
        array_count_values(array_map('parking_booking_bay_type', $sessions)), parking_live_bookings_by_lot($bookings));
}

function parking_live_bay_counts(array $lot, array $liveBookings, ?int $now = null): array {
    $layout = parking_spaces_view($lot, $liveBookings, now: $now);
    if ($layout === null) {
        return parking_bay_counts($lot, array_count_values(array_map('parking_booking_bay_type', $liveBookings)));
    }

    $counts = array_fill_keys(array_keys(PARKING_BAY_TYPES), ['capacity' => 0, 'occupied' => 0, 'available' => 0]);
    foreach ($layout['bays'] as $bay) {
        $type = $bay['type'];
        ++$counts[$type]['capacity'];
        if ($bay['status'] === 'available') ++$counts[$type]['available'];
        if ($bay['status'] === 'occupied') ++$counts[$type]['occupied'];
    }
    return $counts;
}

function parking_bay_counts(array $lot, array $occupied): array {
    $total = parking_lot_capacity($lot);
    $configuredOku = filter_var($lot['oku_capacity'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $reserved = $total === null ? null : min($total, $configuredOku === false ? 0 : $configuredOku);
    $zone = parking_lot_zone($lot);
    $paidCapacity = $total === null ? null : $total - $reserved;
    $paidOccupied = ($occupied['regular'] ?? 0) + ($occupied['zone_b'] ?? 0);
    $capacity = [
        'regular' => $zone === 'regular' ? $paidCapacity : 0,
        'zone_b' => $zone === 'zone_b' ? $paidCapacity : 0,
        'oku' => $reserved,
    ];
    $holds = parking_spaces_active_holds($lot);
    $held = $unavailable = [];
    foreach (parking_spaces_layout($lot)['bays'] ?? [] as $space) {
        $type = $space['type'];
        if ($space['unavailable']) {
            $unavailable[$type] = ($unavailable[$type] ?? 0) + 1;
        } elseif (isset($holds[$space['id']])) {
            $held[$type] = ($held[$type] ?? 0) + 1;
        }
    }
    $bays = [];
    foreach ($capacity as $type => $count) {
        $used = $type === 'oku' ? ($occupied['oku'] ?? 0) : ($type === $zone ? $paidOccupied : 0);
        $blocked = ($held[$type] ?? 0) + ($unavailable[$type] ?? 0);
        $bays[$type] = [
            'capacity' => $count,
            'occupied' => $used,
            'available' => $count === null ? null : max(0, $count - $used - $blocked),
        ];
    }
    return $bays;
}

function parking_paid_bays_available(array $bays): ?int {
    $zoneA = $bays['regular']['available'];
    $zoneB = $bays['zone_b']['available'];
    return $zoneA === null || $zoneB === null ? null : $zoneA + $zoneB;
}
