<?php

/** This view uses attendance events, without exposing GPS or attendance evidence. */
function parking_dashboard_availability(array $locations, array $actor, string $workspace, DateTimeImmutable $checkedAt): array {
    $db = mypark_database();
    $visible = array_fill_keys(array_column($locations, 'id'), true);
    if ($actor['role'] === 'admin') {
        $grants = $db->prepare('SELECT lot_id FROM attendance_admin_locations WHERE scope = ? AND admin_id = ?');
        $grants->execute([$workspace, $actor['id']]);
        $visible = array_intersect_key($visible, array_fill_keys($grants->fetchAll(PDO::FETCH_COLUMN), true));
    }

    $staffing = [];
    if ($visible) {
        $now = $checkedAt->getTimestamp();
        $today = $checkedAt->setTime(0, 0)->getTimestamp();
        $placeholders = implode(',', array_fill(0, count($visible), '?'));
        $query = $db->prepare("SELECT s.lot_id, s.staff_id, s.ends_at, u.blocked, JSON_EXTRACT(u.metadata, '$.blocked_until') AS blocked_until,
            COALESCE(r.corrected_in, r.checked_in) AS time_in,
            COALESCE(r.corrected_out, r.checked_out) AS time_out
            FROM attendance_shifts s JOIN attendance_records r ON r.shift_id = s.id
            JOIN users u ON u.workspace_id = s.scope AND u.user_id = s.staff_id
            WHERE s.scope = ? AND s.starts_at <= ? AND s.ends_at > ?
              AND s.lot_id IN ($placeholders) AND u.role = 'staff'");
        $query->execute([$workspace, $now, $today, ...array_keys($visible)]);
        foreach (array_keys($visible) as $id) {
            $staffing[$id] = ['checked_in' => 0, 'last_check_in' => null, 'last_check_out' => null];
        }
        $present = [];
        foreach ($query as $row) {
            if (mypark_account_is_blocked((bool)$row['blocked'], json_decode($row['blocked_until'] ?? 'null', true), $now)) continue;
            $id = $row['lot_id'];
            $in = $row['time_in'] === null ? null : (int)$row['time_in'];
            $out = $row['time_out'] === null ? null : (int)$row['time_out'];
            if ($in === null || $in > $now) continue;
            $checkedOut = $out !== null && $out <= $now;
            if ($row['ends_at'] > $now && !$checkedOut && !isset($present[$id][$row['staff_id']])) {
                $present[$id][$row['staff_id']] = true;
                ++$staffing[$id]['checked_in'];
            }
            if ($in >= $today && $in > ($staffing[$id]['last_check_in'] ?? 0)) {
                $staffing[$id]['last_check_in'] = $in;
            }
            if ($checkedOut && $out >= $today && $out > ($staffing[$id]['last_check_out'] ?? 0)) {
                $staffing[$id]['last_check_out'] = $out;
            }
        }
    }
    return ['locations' => $locations, 'staffing' => (object)$staffing, 'refreshed_at' => $checkedAt->format(DATE_ATOM)];
}

require_once __DIR__ . '/parking-capacity.php';
require_once __DIR__ . '/parking-location-photo.php';

function parking_map_position(array $lot): ?array {
    foreach (['', 'approximate_'] as $prefix) {
        $lat = filter_var($lot[$prefix . 'lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($lot[$prefix . 'lng'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat !== false && $lng !== false && abs($lat) <= 90 && abs($lng) <= 180) {
            return ['lat' => $lat, 'lng' => $lng, 'approximate' => $prefix !== ''];
        }
    }
    return null;
}

function parking_google_place_id(array $lot): string {
    if (array_key_exists('google_place_id', $lot)) return (string)$lot['google_place_id'];

    // These IDs are already used in MyPark's Google Maps links. Match the original pin.
    return match ([$lot['name'], (float)($lot['lat'] ?? 0), (float)($lot['lng'] ?? 0)]) {
        ['Kota Kinabalu Waterfront', 5.9804, 116.0735] => 'ChIJgY6SMZJpOzIR0-2MreF6hDA',
        ['Tawau Tanjung Market', 4.2434983, 117.8847606] => 'ChIJ1T2ghWSeFTIRXimi6GGgzxQ',
        ['TAR UMT Sabah', 6.02849, 116.12928] => 'ChIJ8VsyzltmOzIRX7xFwXfPe_w',
        default => '',
    };
}

/** Fingerprint the location details that are rendered in the Find Parking list. */
function parking_availability_catalog_version(array $lots): string {
    $catalog = array_map(static fn(array $lot): array => [
        $lot['id'], $lot['name'], $lot['city'] ?? '', $lot['state'] ?? '', $lot['address'] ?? '',
        parking_map_position($lot), parking_google_place_id($lot),
        parking_lot_zone($lot), isset($lot['parking_layout']['background']),
        parking_location_map_photo_url($lot),
    ], $lots);
    return hash('sha256', json_encode($catalog, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
}

/** Build a whitelist of lot metadata and aggregate bay counts, with no booking details. */
function parking_availability_catalog(array $lots, array $bookings, bool $includePhotos = false): array {
    $now = time();
    $liveBookings = parking_live_bookings_by_lot($bookings, $now);
    $locations = [];
    foreach ($lots as $lot) {
        $id = (int)$lot['id'];
        $bays = parking_live_bay_counts($lot, $liveBookings[$id] ?? [], $now);
        $capacity = $bays['oku']['capacity'] === null ? null : array_sum(array_column($bays, 'capacity'));
        $occupied = array_sum(array_column($bays, 'occupied'));
        $mapPosition = parking_map_position($lot);
        $location = [
            'id' => $id,
            'name' => (string)$lot['name'],
            'city' => (string)($lot['city'] ?? ''),
            'state' => (string)($lot['state'] ?? ''),
            'position' => $mapPosition === null ? null : ['lat' => $mapPosition['lat'], 'lng' => $mapPosition['lng']],
            'position_approximate' => $mapPosition['approximate'] ?? false,
            'zone' => parking_lot_zone($lot),
            'capacity' => $capacity,
            'sample_capacity' => !empty($lot['sample_capacity']),
            'occupied' => $occupied,
            'available' => $capacity === null ? null : array_sum(array_column($bays, 'available')),
            'bays' => $bays,
        ];
        if ($includePhotos) {
            $location['photo_url'] = parking_location_map_photo_url($lot);
            $location['photo_generated'] = parking_location_photo_is_generated($location['photo_url']);
        }
        $locations[] = $location;
    }
    return $locations;
}
