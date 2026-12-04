<?php

require_once __DIR__ . '/parking-booking.php';
require_once __DIR__ . '/parking-availability.php';

const PARKING_RECOMMENDATION_MODES = [
    'best' => 'Best overall option',
    'closest' => 'Closest to destination',
    'cost' => 'Lowest estimated parking fee',
    'availability' => 'Most available bays',
    'preferred' => 'Preferred parking location',
];

function smart_valid_id(mixed $value): ?int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function smart_distance(array $from, array $to): float {
    $deltaLat = deg2rad($to['lat'] - $from['lat']);
    $deltaLng = deg2rad($to['lng'] - $from['lng']);
    $arc = sin($deltaLat / 2) ** 2 + cos(deg2rad($from['lat'])) * cos(deg2rad($to['lat'])) * sin($deltaLng / 2) ** 2;
    return 12742 * asin(sqrt(min(1, max(0, $arc))));
}

/** Score only eligible locations. Equally good options get the same score. */
function smart_rank_locations(array $rows, array $weights, string $mode): array {
    if (!$rows) return [];
    $weights = array_intersect_key($weights, array_flip(['distance', 'availability', 'cost', 'preference']));
    $metrics = [];
    foreach ($weights as $key => $weight) {
        $values = array_filter(array_column($rows, $key), static fn($v) => $v !== null);
        if ($values) $metrics[$key] = [min($values), max($values)];
    }
    $weightTotal = array_sum(array_intersect_key($weights, $metrics));
    foreach ($rows as &$row) {
        $row['score'] = 0.0;
        foreach ($metrics as $key => [$min, $max]) {
            if ($row[$key] === null) continue;
            $up = in_array($key, ['availability', 'preference'], true);
            $score = $max === $min ? 1.0 : ($up ? $row[$key] - $min : $max - $row[$key]) / ($max - $min);
            $row['score'] += $weightTotal ? $weights[$key] * $score / $weightTotal : 0;
        }
        $row['reasons'] = [];
        if ($row['distance'] !== null && $row['distance'] === ($metrics['distance'][0] ?? null)) $row['reasons'][] = 'Closest eligible option';
        if ($row['cost'] === $metrics['cost'][0]) $row['reasons'][] = 'Lowest estimated fee';
        if ($row['availability'] > 1 && $row['availability'] === $metrics['availability'][1]) $row['reasons'][] = 'Most available bays';
        if ($row['favourite']) $row['reasons'][] = 'Favourite location';
        if ($row['visits'] > 1) $row['reasons'][] = 'Frequently visited location';
        if ($row['covered']) $row['reasons'][] = 'Covered by your Monthly Pass';
    }
    unset($row);
    usort($rows, static function(array $a, array $b) use ($mode): int {
        $primary = match ($mode) {
            'closest' => ($a['distance'] ?? INF) <=> ($b['distance'] ?? INF),
            'cost' => $a['cost'] <=> $b['cost'],
            'availability' => $b['availability'] <=> $a['availability'],
            'preferred' => $b['preference'] <=> $a['preference'],
            default => 0,
        };
        return $primary ?: ($b['score'] <=> $a['score']) ?: strcasecmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']);
    });
    return $rows;
}

function smart_available_bays(array $lot, array $overlaps, string $zone, int $user, array $period, int $now): int {
    $layout = parking_spaces_view($lot, $overlaps, $user, $now, $period);
    if ($layout !== null) {
        return count(array_filter($layout['bays'], static fn(array $bay): bool => $bay['type'] === $zone
            && ($bay['status'] === 'available' || $bay['held_by_you'])));
    }
    if ($period['scheduled']) return 0;
    $used = [];
    foreach ($overlaps as $booking) {
        if ((int)$booking['lot_id'] !== (int)$lot['id']) continue;
        $type = parking_booking_bay_type($booking);
        $used[$type] = ($used[$type] ?? 0) + 1;
    }
    return parking_bay_counts($lot, $used)[$zone]['available'] ?? 0;
}

function smart_booking_value(array $booking): bool {
    return ($booking['status'] ?? '') === 'completed'
        && empty($booking['refunded_at']) && empty($booking['refunded_cents']);
}

function smart_recommendations(array $actor, array $input, array $sites, array $vehicles, ?int $now = null): array {
    $now ??= time();
    $mode = $input['criterion'] ?? 'best';
    if (!is_string($mode) || !isset(PARKING_RECOMMENDATION_MODES[$mode])) {
        throw new InvalidArgumentException('Choose a recommendation preference.', 422);
    }
    $vehicleId = $input['vehicle_id'] ?? '';
    $vehicle = is_string($vehicleId) ? ($vehicles[$vehicleId] ?? null) : null;
    if ($vehicle === null) throw new InvalidArgumentException('Choose one of your saved vehicles.', 422);

    $sites = array_column($sites, null, 'id');
    $origin = null;
    if (($input['destination'] ?? '') !== '') {
        $dest = smart_valid_id($input['destination']);
        $origin = isset($sites[$dest]) ? parking_map_position($sites[$dest]) : null;
        if ($origin === null) throw new InvalidArgumentException('Choose a destination from the list.', 422);
    } elseif (($input['latitude'] ?? '') !== '' || ($input['longitude'] ?? '') !== '') {
        $lat = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180) {
            throw new InvalidArgumentException('Choose a destination from the list.', 422);
        }
        $origin = ['lat' => $lat, 'lng' => $lng];
    }
    if ($mode === 'closest' && $origin === null) throw new InvalidArgumentException('Choose a destination to compare distances.', 422);

    $oku = ($input['zone'] ?? '') === 'oku';
    if (!in_array($input['zone'] ?? 'paid', ['paid', 'regular', 'zone_b', 'oku'], true)) {
        throw new InvalidArgumentException('Choose a valid parking bay type.', 422);
    }
    if ($oku && !oku_is_approved($actor['id'])) throw new InvalidArgumentException(OKU_APPROVAL_REQUIRED, 422);
    $period = parking_reservation_period($input, $now);
    $hours = parking_duration_hours($input['hours']);
    $bookings = MyParkData::$records['bookings'];
    $overlaps = array_filter($bookings, static fn(array $b): bool => parking_booking_overlaps($b, $period, $now));
    $plate = vehicle_plate_key($vehicle['plate']);
    foreach ($overlaps as $b) {
        if (vehicle_plate_key($b['plate']) === $plate) {
            throw new InvalidArgumentException('This vehicle already has parking booked for part of that time.', 422);
        }
    }

    $visits = [];
    foreach ($bookings as $b) {
        if ($b['user_id'] === $actor['id'] && smart_booking_value($b) && (booking_expiry($b) ?? 0) >= $now - 90 * 86400) {
            $visits[$b['lot_id']] = 1 + ($visits[$b['lot_id']] ?? 0);
        }
    }
    $favouriteIds = array_flip(array_filter(array_map('smart_valid_id',
        explode(',', substr(is_string($input['favourites'] ?? null) ? $input['favourites'] : '', 0, 3000)))));
    $preferred = smart_valid_id($input['preferred'] ?? null);
    $holidays = parking_upcoming_holidays($period['start']);
    $rows = [];
    foreach ($sites as $id => $lot) {
        $zone = $oku ? 'oku' : parking_lot_zone($lot);
        if (in_array($input['zone'] ?? '', ['regular', 'zone_b'], true) && $input['zone'] !== $zone) continue;
        $available = smart_available_bays($lot, $overlaps, $zone, $actor['id'], $period, $now);
        if ($available < 1) continue;
        $point = $origin ? parking_map_position($lot) : null;
        if ($mode === 'closest' && !$point) continue;
        $quote = parking_member_quote($actor, $vehicle['plate'], $zone, $id, $hours, $period, $now, $holidays);
        $favourite = isset($favouriteIds[$id]);
        $visitCount = $visits[$id] ?? 0;
        $timing = array_intersect_key($input, array_flip(['hours', 'start_mode', 'parking_date', 'parking_time']));
        $fields = parking_resume_fields(['lot_id' => $id, 'bay_type' => $zone] + $timing);
        $rows[] = [
            'id' => $id, 'name' => $lot['name'], 'zone' => $zone, 'availability' => $available,
            'cost' => (int)round($quote['fee'] * 100),
            'distance' => $point ? smart_distance($origin, $point) : null,
            'favourite' => $favourite, 'visits' => $visitCount, 'covered' => !empty($quote['parking_pass_id']),
            'preference' => 2 * (int)($preferred === $id) + (int)$favourite + min($visitCount, 10) / 10,
            'url' => 'pages/parking/parking-details.php?' . http_build_query($fields + ['vehicle_id' => $vehicleId]),
        ];
    }
    return smart_rank_locations($rows, business_value('recommendations'), $mode);
}

/** Use ownership and current eligibility, with no previous bay, fee or payment. */
function smart_rebook(array $bookings, array $sites, array $vehicles, array $actor): ?array {
    $sites = array_column($sites, null, 'id');
    usort($bookings, static fn(array $a, array $b): int => (booking_start($b) ?? 0) <=> (booking_start($a) ?? 0));
    foreach ($bookings as $b) {
        $lot = $sites[$b['lot_id']] ?? null;
        if (!$lot || $b['user_id'] !== $actor['id'] || !smart_booking_value($b)) continue;
        $hours = parking_duration_hours($b['hours'] ?? null) ?: 1;
        $zone = parking_booked_bay_type($b);
        if ($zone === 'oku' && (!oku_is_approved($actor['id']) || empty($lot['oku_capacity']))) continue;
        $fields = ['lot_id' => $lot['id'], 'hours' => $hours, 'bay_type' => $zone === 'oku' ? 'oku' : parking_lot_zone($lot)];
        $plate = vehicle_plate_key($b['plate']);
        foreach ($vehicles as $id => $vehicle) {
            if (vehicle_plate_key($vehicle['plate']) === $plate) {
                $fields['vehicle_id'] = $id;
                break;
            }
        }
        return ['name' => $lot['name'], 'hours' => $hours, 'url' => 'pages/parking/parking-details.php?' . http_build_query($fields)];
    }
    return null;
}
