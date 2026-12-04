<?php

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
        parking_map_position($lot),
        !empty($lot['sample_capacity']),
        parking_lot_zone($lot), isset($lot['parking_layout']['background']),
        parking_location_map_photo_url($lot),
    ], $lots);
    return hash('sha256', json_encode($catalog, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
}

/** Build a whitelist of lot metadata and aggregate bay counts, with no booking details. */
function parking_availability_catalog(array $lots, array $bookings, bool $includePhotos = false): array {
    $occupiedByLot = parking_occupancy_by_lot($bookings);
    $locations = [];
    foreach ($lots as $lot) {
        $id = (int)$lot['id'];
        $capacity = parking_lot_capacity($lot);
        $bays = parking_bay_counts($lot, $occupiedByLot[$id] ?? []);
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
