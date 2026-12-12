<?php

require_once __DIR__ . '/parking-capacity.php';

const PARKING_MONITOR_ROLES = ['staff', 'admin', 'superadmin'];
const PARKING_MONITOR_SESSIONS_LIMIT = 50;
const PARKING_MONITOR_CSV_HEADER = 'Bay,Row,Type,X,Y,Width,Depth,Rotation';

function parking_monitor_location_id(mixed $value): ?int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function parking_monitor_myt(int $timestamp): DateTimeImmutable {
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
}

/** Match the existing location grants and current scheduled staff shifts in this workspace. */
function parking_monitor_locations(PDO $db, string $workspace, array $actor, array $lots, int $now): array {
    $lots = array_column(active_parking_locations($lots), null, 'id');
    if (in_array($actor['role'], ['driver', 'superadmin'], true)) return $lots;
    if ($actor['role'] === 'admin') {
        $query = $db->prepare('SELECT lot_id FROM attendance_admin_locations WHERE scope = ? AND admin_id = ?');
        $query->execute([$workspace, $actor['id']]);
        return array_intersect_key($lots, array_flip($query->fetchAll(PDO::FETCH_COLUMN)));
    }

    if ($actor['role'] !== 'staff') return [];
    $query = $db->prepare('SELECT lot_id, starts_at, ends_at FROM attendance_shifts
        WHERE scope = ? AND staff_id = ? AND starts_at <= ? AND ends_at > ?');
    $query->execute([$workspace, $actor['id'], $now, $now]);
    $shifts = $query->fetchAll();
    if ($shifts === []) return [];

    $holiday = $db->prepare('SELECT 1 FROM attendance_report_holidays
        WHERE scope = ? AND is_operational = 1 AND holiday_date BETWEEN ? AND ? LIMIT 1');
    $leave = $db->prepare("SELECT 1 FROM staff_leave_requests
        WHERE workspace_id = ? AND staff_id = ? AND status = 'approved'
            AND start_date <= ? AND end_date >= ? LIMIT 1");
    $assigned = [];
    foreach ($shifts as $shift) {
        $from = parking_monitor_myt((int)$shift['starts_at'])->format('Y-m-d');
        $through = parking_monitor_myt((int)$shift['ends_at'] - 1)->format('Y-m-d');
        $holiday->execute([$workspace, $from, $through]);
        $leave->execute([$workspace, $actor['id'], $through, $from]);
        if (!$holiday->fetchColumn() && !$leave->fetchColumn()) $assigned[$shift['lot_id']] = true;
    }
    return array_intersect_key($lots, $assigned);
}

function parking_monitor_summary(array $lot, array $bookings, ?array $layout): array {
    $capacity = $layout === null ? parking_lot_capacity($lot) : count($layout['bays']);
    $bays = $layout === null ? [] : array_count_values(array_column($layout['bays'], 'status'));
    $occupied = $layout === null ? count($bookings) : ($bays['occupied'] ?? 0);
    $reserved = $bays['reserved'] ?? 0;
    $held = $bays['held'] ?? 0;
    $unavailable = $bays['unavailable'] ?? 0;
    $usable = $capacity === null ? null : max(0, $capacity - $unavailable);
    $usage = $usable > 0 ? min(100, (int)round(100 * $occupied / $usable)) : null;
    $available = $capacity === null ? null : max(0, $usable - $occupied - $reserved - $held);
    if ($layout === null && $capacity !== null) {
        $byType = array_count_values(array_map('parking_booking_bay_type', $bookings));
        $available = array_sum(array_column(parking_bay_counts($lot, $byType), 'available'));
    }
    return [
        'id' => (int)$lot['id'], 'name' => (string)$lot['name'], 'city' => (string)($lot['city'] ?? ''),
        'capacity' => $capacity, 'numbered' => $layout !== null, 'occupied' => $occupied,
        'held' => $held, 'reserved' => $reserved, 'unavailable' => $unavailable,
        'available' => $available,
        'usage' => $usage,
    ];
}

function parking_monitor_payload(array $lots, array $bookings, int $lotId, array $actor, int $now): array {
    if (!isset($lots[$lotId])) throw new RuntimeException('This parking location is unavailable or outside your access.', 404);
    $lot = $lots[$lotId];
    $inScope = [];
    $reservations = [];
    foreach ($bookings as $booking) {
        $site = (int)$booking['lot_id'];
        if (!isset($lots[$site])) continue;
        if ($actor['role'] === 'driver' && $site !== $lotId) continue;
        if (parking_booking_is_live($booking, $now)) $inScope[$site][] = $booking;
        if ($actor['role'] !== 'driver' && $site === $lotId && parking_booking_is_reserved($booking, $now)) {
            $reservations[] = $booking;
        }
    }
    $currentBookings = $inScope[$lotId] ?? [];
    $layout = parking_spaces_view($lot, $currentBookings, $actor['role'] === 'driver' ? (int)$actor['id'] : null, $now);
    $location = parking_monitor_summary($lot, $currentBookings, $layout);
    $payload = [
        'ok' => true, 'checkedAt' => parking_monitor_myt($now)->format(DATE_ATOM),
        'layout' => $layout, 'location' => $location,
    ];
    if ($actor['role'] === 'driver') return $payload;

    $portfolio = [];
    foreach ($lots as $id => $site) {
        $sessions = $inScope[$id] ?? [];
        $portfolio[] = $id === $lotId ? $location : parking_monitor_summary(
            $site, $sessions, parking_spaces_view($site, $sessions, null, $now)
        );
    }
    $reportable = array_filter($portfolio, static fn(array $site): bool => $site['capacity'] !== null);
    $totalUsable = array_sum(array_column($reportable, 'capacity')) - array_sum(array_column($reportable, 'unavailable'));
    $totalOccupied = array_sum(array_column($reportable, 'occupied'));

    // Only active session identifiers, plates and expiration are useful for an on-site check.
    $sessionInfo = static function (array $booking): array {
        $start = booking_start($booking);
        $expiry = booking_expiry($booking);
        return [
            'id' => (int)$booking['id'], 'plate' => (string)($booking['plate'] ?? ''),
            'spaceId' => parking_space_id($booking['space_id'] ?? null),
            'type' => parking_booking_bay_type($booking),
            'startsAt' => $start === null ? null : parking_monitor_myt($start)->format(DATE_ATOM),
            'endsAt' => $expiry === null ? null : parking_monitor_myt($expiry)->format(DATE_ATOM),
        ];
    };
    usort($currentBookings, static fn(array $a, array $b): int => (int)$b['id'] <=> (int)$a['id']);
    usort($reservations, static fn(array $a, array $b): int => booking_start($a) <=> booking_start($b));
    $upcomingByBay = [];
    foreach ($reservations as $booking) {
        $space = parking_space_id($booking['space_id'] ?? null);
        if ($space !== null && !isset($upcomingByBay[$space])) $upcomingByBay[$space] = $sessionInfo($booking);
    }
    $blocked = array_unique([...array_keys($upcomingByBay), ...array_column(parking_spaces_live_holds($lot, $now), 'space_id')]);
    $allocated = $layout === null ? [] : parking_spaces_allocations($lot, $currentBookings, $now);
    $payload['operations'] = [
        'locations' => $portfolio,
        'overallUsage' => $totalUsable > 0 ? min(100, (int)round(100 * $totalOccupied / $totalUsable)) : null,
        'missingCapacity' => count($reportable) !== count($portfolio),
        'sessions' => array_map($sessionInfo, array_slice($currentBookings, 0, PARKING_MONITOR_SESSIONS_LIMIT)),
        'sessionCount' => count($currentBookings),
        'baySessions' => (object)array_map($sessionInfo, $allocated),
        'upcoming' => array_map($sessionInfo, array_slice($reservations, 0, PARKING_MONITOR_SESSIONS_LIMIT)),
        'upcomingCount' => count($reservations),
        'upcomingNextHour' => count(array_filter($reservations, static fn(array $booking): bool => booking_start($booking) <= $now + 3600)),
        'bayReservations' => (object)$upcomingByBay,
        'blockedBays' => array_values(array_map('strval', $blocked)),
    ];
    return $payload;
}

function parking_monitor_layout_csv(?array $layout): string {
    if (!$layout) return '';
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, PARKING_MONITOR_CSV_HEADER . "\n");
    foreach ($layout['bays'] as $bay) {
        fputcsv($stream, [$bay['id'], $bay['row'], $bay['type'], $bay['x'], $bay['y'],
            $bay['width'], $bay['depth'], $bay['rotation']], ',', '"', '');
    }
    rewind($stream);
    $csv = stream_get_contents($stream);
    fclose($stream);
    return (string)$csv;
}

function parking_monitor_read_layout(string $csv, ?array $current, ?string $pointInput = null): array {
    if ($csv === '' || strlen($csv) > 300000) {
        throw new RuntimeException('Enter a bay layout of no more than 300,000 characters.', 422);
    }
    $existingBays = array_column($current['bays'] ?? [], null, 'id');
    $points = $pointInput === null ? array_column($current['bays'] ?? [], 'polygon', 'id') : parking_monitor_read_points($pointInput);
    $bays = [];
    foreach (preg_split('/\R/u', trim($csv)) ?: [] as $i => $line) {
        if (trim($line) === '' || ($i === 0 && trim($line) === PARKING_MONITOR_CSV_HEADER)) continue;
        $fields = array_map('trim', str_getcsv($line, ',', '"', ''));
        if (count($fields) !== 8) {
            throw new RuntimeException('Each bay row needs a bay label, row, type, X, Y, width, depth and rotation.', 422);
        }
        [$id, $row, $type, $x, $y, $width, $depth, $rotation] = $fields;
        $key = parking_space_id($id) ?? '';
        $existing = $existingBays[$key] ?? null;
        $bay = compact('id', 'row', 'type', 'x', 'y', 'width', 'depth', 'rotation')
            + ['unavailable' => $existing['unavailable'] ?? false];
        if (array_key_exists($key, $points)) $bay['polygon'] = $points[$key];
        $bays[] = $bay;
    }
    if ($bays === []) throw new RuntimeException('Enter at least one bay to publish a layout.', 422);
    return $bays;
}

function parking_monitor_read_points(string $value): array {
    $points = strlen($value) <= 400000 ? json_decode($value, false, 8) : null;
    if (!($points instanceof stdClass)) throw new RuntimeException('Enter valid coordinates for the parking bays.', 422);
    return (array)$points;
}

/** Check the finished polygons after individual points have been normalized by the model. */
function parking_monitor_validate_photo_bays(array $bays): void {
    $shapes = [];
    foreach ($bays as $bay) {
        $polygon = $bay['polygon'] ?? null;
        if ($polygon === null) throw new RuntimeException('Trace four corners for every bay before publishing a parking photo.', 422);
        $x = array_column($polygon, 0);
        $y = array_column($polygon, 1);
        $shapes[] = ['polygon' => $polygon, 'left' => min($x), 'right' => max($x), 'top' => min($y), 'bottom' => max($y)];
    }
    usort($shapes, static fn(array $a, array $b): int => $a['left'] <=> $b['left']);
    foreach ($shapes as $index => $shape) {
        for ($other = $index + 1; isset($shapes[$other]) && $shapes[$other]['left'] < $shape['right']; $other++) {
            $candidate = $shapes[$other];
            if ($candidate['top'] >= $shape['bottom'] || $candidate['bottom'] <= $shape['top']) continue;
            if (parking_monitor_polygons_overlap($shape['polygon'], $candidate['polygon'])) {
                throw new RuntimeException('Bay outlines overlap. Adjust the corners so each bay can be selected separately.', 422);
            }
        }
    }
}

/** Convex parking bays may share a painted boundary. Their interiors must stay separate. */
function parking_monitor_polygons_overlap(array $first, array $second): bool {
    foreach ([$first, $second] as $points) {
        for ($i = 0; $i < 4; $i++) {
            [$x, $y] = $points[$i];
            [$nextX, $nextY] = $points[($i + 1) % 4];
            $dx = $nextX - $x;
            $dy = $nextY - $y;
        $project = static fn(array $p): float => $p[0] * $dy - $p[1] * $dx;
            $a = array_map($project, $first);
            $b = array_map($project, $second);
        if (max($a) <= min($b) + 0.000001 || max($b) <= min($a) + 0.000001) return false;
        }
    }
    return true;
}
