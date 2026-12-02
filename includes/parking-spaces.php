<?php

const PARKING_LAYOUT_SIZE = 1000;
const PARKING_MAX_SPACES = 2500;
const PARKING_SPACE_HOLD_SECONDS = 600;
const PARKING_SPACE_NOT_AVAILABLE = 'That parking bay is no longer available. Choose another bay.';
const PARKING_LAYOUT_CHANGED = 'The parking layout changed. Reload it before saving.';

function parking_space_id(mixed $id): ?string {
    if (!is_string($id) && !is_int($id)) return null;
    $id = strtoupper(trim((string)$id));
    return preg_match('/\A[A-Z0-9][A-Z0-9-]{0,15}\z/', $id) ? $id : null;
}

function parking_spaces_revision(array $lot): int {
    return (int)($lot['parking_layout']['revision'] ?? 0);
}

function parking_spaces_layout(array $lot): ?array {
    $layout = $lot['parking_layout'] ?? null;
    return !empty($layout['bays']) ? $layout : null;
}

function parking_spaces_find(array $lot, string $id): ?array {
    $id = parking_space_id($id);
    foreach (parking_spaces_layout($lot)['bays'] ?? [] as $bay) {
        if ($bay['id'] === $id) return $bay;
    }
    return null;
}

function parking_booking_is_live(array $booking, int $now): bool {
    return ($booking['status'] ?? null) === 'active'
        && (booking_expiry($booking) ?? PHP_INT_MAX) > $now;
}

function parking_spaces_allocations(array $lot, array $bookings, ?int $now = null, ?int $ignoreBookingId = null): array {
    $now ??= time();
    $allocations = [];
    foreach ($bookings as $booking) {
        if ((int)$booking['lot_id'] !== (int)$lot['id'] || !parking_booking_is_live($booking, $now)) continue;
        if ($ignoreBookingId !== null && (int)$booking['id'] === $ignoreBookingId) continue;
        $spaceId = parking_space_id($booking['space_id'] ?? null);
        if ($spaceId !== null) $allocations[$spaceId] = $booking;
    }
    return $allocations;
}

function parking_spaces_active_holds(array $lot, ?int $now = null): array {
    $now ??= time();
    return array_filter($lot['parking_holds'] ?? [], static fn(array $hold): bool => $hold['expires_at'] > $now);
}

/** Public layout and availability. Private lease credentials and booking details stay in the model. */
function parking_spaces_view(array $lot, array $bookings, ?int $viewerId = null, ?int $now = null): ?array {
    $layout = parking_spaces_layout($lot);
    if ($layout === null) return null;
    $now ??= time();
    $occupied = parking_spaces_allocations($lot, $bookings, $now);
    $holds = parking_spaces_active_holds($lot, $now);
    foreach ($layout['bays'] as &$bay) {
        $hold = $holds[$bay['id']] ?? null;
        $bay['status'] = match (true) {
            isset($occupied[$bay['id']]) => 'occupied',
            $bay['unavailable'] => 'unavailable',
            $hold !== null => 'held',
            default => 'available',
        };
        $bay['held_by_you'] = $bay['status'] === 'held' && $hold['member_id'] === $viewerId;
    }
    unset($bay);
    return $layout;
}

/** Select against workspace records already locked by MyParkData::start(). */
function parking_spaces_select(
    array $lot, array $bookings, string $type, int $memberId, ?string $spaceId = null,
    ?int $now = null, ?int $ignoreBookingId = null
): ?string {
    $layout = parking_spaces_layout($lot);
    if ($layout === null) {
        if ($spaceId === null || $spaceId === '') return null;
        throw new RuntimeException(PARKING_SPACE_NOT_AVAILABLE, 409);
    }
    $explicit = $spaceId !== null && $spaceId !== '';
    $selected = parking_space_id($spaceId);
    $now ??= time();
    $occupied = parking_spaces_allocations($lot, $bookings, $now, $ignoreBookingId);
    $holds = parking_spaces_active_holds($lot, $now);
    $firstAvailable = null;
    foreach ($layout['bays'] as $bay) {
        $id = $bay['id'];
        if ($explicit && $selected !== $id) continue;
        if ($bay['type'] !== $type || $bay['unavailable'] || isset($occupied[$id])) continue;
        $holder = $holds[$id]['member_id'] ?? null;
        if ($holder === $memberId) return $id;
        if ($holder === null) $firstAvailable ??= $id;
    }
    if ($firstAvailable !== null) return $firstAvailable;
    if ($explicit) throw new RuntimeException(PARKING_SPACE_NOT_AVAILABLE, 409);
    throw new RuntimeException($type === 'oku'
        ? 'No OKU bays are available at this location. Choose another location.'
        : 'No paid bays are available at this location. Choose another location.', 409);
}

/** A successful review claims one bay. A rejected choice preserves the previous hold. */
function parking_spaces_hold(array &$lots, array $bookings, int $lotId, int $memberId, string $spaceId, ?int $now = null): array {
    $now ??= time();
    foreach ($lots as $key => $lot) {
        if ((int)$lot['id'] !== $lotId || isset($lot['deleted_at'])) continue;
        $bay = parking_spaces_find($lot, $spaceId);
        if ($bay === null) break;
        parking_spaces_select($lot, $bookings, $bay['type'], $memberId, $bay['id'], $now);
        $hold = ['space_id' => $bay['id'], 'member_id' => $memberId, 'expires_at' => $now + PARKING_SPACE_HOLD_SECONDS,
            'token' => bin2hex(random_bytes(32))];
        parking_spaces_release($lots, $memberId);
        $lots[$key]['parking_holds'] = parking_spaces_active_holds($lots[$key], $now);
        $lots[$key]['parking_holds'][$bay['id']] = $hold;
        return $hold;
    }
    throw new RuntimeException(PARKING_SPACE_NOT_AVAILABLE, 409);
}

function parking_spaces_release(
    array &$lots, int $memberId, ?int $lotId = null, ?string $spaceId = null, ?string $token = null
): void {
    foreach ($lots as &$lot) {
        if ($lotId !== null && (int)$lot['id'] !== $lotId) continue;
        foreach ($lot['parking_holds'] ?? [] as $heldId => $hold) {
            if ($spaceId !== null && (string)$heldId !== parking_space_id($spaceId)) continue;
            if ($hold['member_id'] !== $memberId || ($token !== null && !hash_equals($hold['token'], $token))) continue;
            unset($lot['parking_holds'][$heldId]);
        }
        if (empty($lot['parking_holds'])) unset($lot['parking_holds']);
    }
    unset($lot);
}

function parking_spaces_verify_hold(array $lot, int $memberId, string $spaceId, string $token, ?int $now = null): bool {
    $hold = parking_spaces_active_holds($lot, $now)[parking_space_id($spaceId)] ?? null;
    return $hold !== null && $hold['member_id'] === $memberId && hash_equals($hold['token'], $token);
}

function parking_layout_integer(mixed $value, int $min, int $max): int|false {
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
}

function parking_spaces_normalize_bay(mixed $input): array {
    if (!is_array($input)) throw new RuntimeException('Enter valid parking bay details.', 422);
    $id = parking_space_id($input['id'] ?? null);
    if ($id === null) throw new RuntimeException('Use a bay number with 1 to 16 letters, numbers or hyphens.', 422);
    $row = is_string($input['row'] ?? null) ? trim($input['row']) : null;
    if ($row === null || !preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}\p{Zs}._-]{0,23}\z/u', $row)) {
        throw new RuntimeException('Enter a row name from 1 to 24 characters.', 422);
    }
    $type = $input['type'] ?? null;
    if (!is_string($type) || !isset(PARKING_BAY_TYPES[$type])) throw new RuntimeException('Choose a valid parking bay type.', 422);

    $limit = PARKING_LAYOUT_SIZE;
    $x = parking_layout_integer($input['x'] ?? null, 0, $limit - 1);
    $y = parking_layout_integer($input['y'] ?? null, 0, $limit - 1);
    $width = parking_layout_integer($input['width'] ?? null, 1, $limit);
    $depth = parking_layout_integer($input['depth'] ?? null, 1, $limit);
    $rotation = parking_layout_integer($input['rotation'] ?? 0, -180, 180);
    if ($x === false || $y === false || $width === false || $depth === false || $rotation === false
        || $x + $width > $limit || $y + $depth > $limit) {
        throw new RuntimeException('Place each parking bay inside the layout and enter a rotation from -180 to 180 degrees.', 422);
    }
    $unavailable = $input['unavailable'] ?? false;
    if (!is_bool($unavailable)) throw new RuntimeException('Choose a valid parking bay status.', 422);
    return compact('id', 'row', 'x', 'y', 'width', 'depth', 'rotation', 'type', 'unavailable');
}

function parking_spaces_require_revision(array $lot, int $expectedRevision): void {
    if (parking_spaces_revision($lot) !== $expectedRevision) throw new RuntimeException(PARKING_LAYOUT_CHANGED, 409);
}

/** Returns the next persisted layout document. An empty list restores capacity-only booking. */
function parking_spaces_publish(array $lot, array $bookings, mixed $bays, int $expectedRevision, ?int $now = null): array {
    parking_spaces_require_revision($lot, $expectedRevision);
    $now ??= time();
    if (!is_array($bays) || !array_is_list($bays) || count($bays) > PARKING_MAX_SPACES) {
        throw new RuntimeException('Enter a list of valid parking bays.', 422);
    }
    $numbers = [];
    $positions = [];
    $types = array_fill_keys(array_keys(PARKING_BAY_TYPES), 0);
    foreach ($bays as $input) {
        $bay = parking_spaces_normalize_bay($input);
        if (isset($numbers[$bay['id']])) throw new RuntimeException('Use a different number for every parking bay.', 422);
        $position = $bay['x'] . ':' . $bay['y'];
        if (isset($positions[$position])) throw new RuntimeException('Place each parking bay at a different position.', 422);
        $numbers[$bay['id']] = $bay;
        $positions[$position] = true;
        $types[$bay['type']]++;
    }

    if ($bays) {
        $zone = parking_lot_zone($lot);
        $okuCapacity = (int)($lot['oku_capacity'] ?? 0);
        $capacity = parking_lot_capacity($lot);
        if (count($bays) !== $capacity || $types['oku'] !== $okuCapacity || $types[$zone] !== $capacity - $okuCapacity) {
            throw new RuntimeException('Match the location’s total capacity, paid zone and OKU bay count before saving the layout.', 422);
        }
    }

    $currentBays = array_column(parking_spaces_layout($lot)['bays'] ?? [], null, 'id');
    // A legacy ticket's generated reference does not identify a physical bay.
    foreach ($bookings as $booking) {
        if ((int)$booking['lot_id'] !== (int)$lot['id'] || !parking_booking_is_live($booking, $now)) continue;
        $id = parking_space_id($booking['space_id'] ?? null);
        if (!isset($currentBays[$id], $numbers[$id]) || $currentBays[$id] !== $numbers[$id]) {
            throw new RuntimeException('Wait for active parking sessions to end before changing their bays.', 409);
        }
    }
    foreach (parking_spaces_active_holds($lot, $now) as $id => $hold) {
        if (!isset($currentBays[$id], $numbers[$id]) || $currentBays[$id] !== $numbers[$id]) {
            throw new RuntimeException('Wait for pending parking reviews to expire before changing their bays.', 409);
        }
    }
    return ['revision' => $expectedRevision + 1, 'bays' => array_values($numbers)];
}

function parking_spaces_set_unavailable(
    array $lot, array $bookings, string $spaceId, bool $unavailable, int $expectedRevision, ?int $now = null
): array {
    parking_spaces_require_revision($lot, $expectedRevision);
    $id = parking_space_id($spaceId);
    $layout = parking_spaces_layout($lot);
    foreach ($layout['bays'] ?? [] as $index => $bay) {
        if ($bay['id'] !== $id) continue;
        if ($bay['unavailable'] === $unavailable) return $layout;
        $now ??= time();
        if ($unavailable && (isset(parking_spaces_allocations($lot, $bookings, $now)[$id])
            || isset(parking_spaces_active_holds($lot, $now)[$id]))) {
            throw new RuntimeException('Wait until the bay is free before marking it unavailable.', 409);
        }
        $layout['bays'][$index]['unavailable'] = $unavailable;
        $layout['revision']++;
        return $layout;
    }
    throw new RuntimeException('Parking bay unavailable.', 404);
}
