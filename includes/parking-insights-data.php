<?php
require_once __DIR__ . '/smart-parking.php';

function smart_parking_insights(array $bookings, int $userId, array $vehicles, int $days, int $now): array {
    $from = $now - $days * 86400;
    $totals = array_fill_keys(['sessions','expenses','seconds','points','credit','discount','pass_uses','pass_estimate','pass_unpriced'], 0);
    $locations = $plates = $weeks = [];
    $oldestWeek = new DateTimeImmutable('monday this week', new DateTimeZone('Asia/Kuala_Lumpur'));
    $oldestWeek = $oldestWeek->setTimestamp($from)->modify('monday this week')->setTime(0, 0);
    for ($week = $oldestWeek; $week->getTimestamp() <= $now; $week = $week->modify('+7 days')) {
        $weeks[$week->format('Y-m-d')] = 0;
    }
    foreach ($bookings as $b) {
        if ($b['user_id'] !== $userId || !smart_booking_value($b)) continue;
        $end = booking_expiry($b);
        if ($end === null || $end <= $from || $end > $now) continue;
        ++$totals['sessions'];
        $totals['seconds'] += max(0, $end - (booking_start($b) ?? $end));
        $totals['expenses'] += max(0, (int)($b['paid_amount_cents'] ?? 0) - (int)($b['incentive']['legacy_credit'] ?? 0));
        $totals['points'] += max(0, (int)($b['points_awarded'] ?? 0) - (int)($b['points_reversed'] ?? 0));
        $totals['credit'] += (int)($b['incentive']['parking_credit'] ?? 0) + (int)($b['incentive']['legacy_credit'] ?? 0);
        $totals['discount'] += (int)($b['incentive']['discount'] ?? 0);
        if (!empty($b['parking_pass_id'])) {
            ++$totals['pass_uses'];
            if (isset($b['covered_estimate_cents'])) $totals['pass_estimate'] += (int)$b['covered_estimate_cents'];
            else ++$totals['pass_unpriced'];
        }
        $id = $b['lot_id'];
        $locations[$id] ??= ['name' => $b['lot'], 'count' => 0];
        ++$locations[$id]['count'];
        $plate = vehicle_plate_key($b['plate']);
        $plates[$plate] = 1 + ($plates[$plate] ?? 0);
        $weekKey = (new DateTimeImmutable('@' . $end))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))
            ->modify('monday this week')->format('Y-m-d');
        ++$weeks[$weekKey];
    }
    uasort($locations, static fn(array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcasecmp($a['name'], $b['name']));
    $registered = [];
    foreach ($vehicles as $vehicle) {
        $count = $plates[vehicle_plate_key($vehicle['plate'])] ?? 0;
        if ($count) $registered[$vehicle['plate']] = $count;
    }
    arsort($registered);
    return compact('totals', 'locations', 'registered', 'weeks');
}
