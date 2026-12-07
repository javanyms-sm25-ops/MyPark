<?php
require_once __DIR__ . '/oku-verification.php';
require_once __DIR__ . '/parking-availability.php';
require_once __DIR__ . '/parking-location-photo.php';
require_once __DIR__ . '/staff-leave.php';
require_once __DIR__ . '/attendance-report.php';

// The Dashboard reads from the current database workspace.
const OPS_ROLES = ['superadmin' => 'Super Admin', 'admin' => 'Admin', 'staff' => 'Staff', 'user' => 'Member'];
const OPS_RESERVATION_STATUSES = ['scheduled', 'active', 'completed', 'cancelled'];
const OPS_MAX_PARKING_SPACES = PARKING_MAX_SPACES;
const OPS_PARKING_SPACES_ERROR = 'Enter a whole number from 1 to {max}.';
const OPS_OKU_CAPACITY_ERROR = 'Enter an OKU bay count between zero and total capacity.';
const OPS_LOCATION_ZONE_ERROR = 'Select Zone A or Zone B for this location.';
const OPS_LOCATION_LATITUDE_ERROR = 'Enter a latitude between -90 and 90.';
const OPS_LOCATION_LONGITUDE_ERROR = 'Enter a longitude between -180 and 180.';

function ops_actor(): array {
    if (!me()) throw new RuntimeException('Please sign in again.', 401);
    foreach (MyParkData::$records['users'] as $user) {
        if ($user['id'] === me()['id'] && !$user['blocked'] && in_array($user['role'], ['staff', 'admin', 'superadmin'], true)) return $user;
    }
    throw new RuntimeException('You do not have permission to access the Dashboard.', 403);
}

function ops_parking_location_actor(): array {
    try {
        $actor = ops_actor();
        if (!in_array($actor['role'], ['admin', 'superadmin'], true)) {
            throw new RuntimeException('Only an administrator can manage parking locations.', 403);
        }
        return $actor;
    } catch (RuntimeException $error) {
        if ($error->getCode() === 401) {
            header('Location: ../pages/login.php');
            exit;
        }
        http_response_code(403);
        exit(te($error->getMessage()));
    }
}

function ops_json(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function ops_valid_csrf(array $input): void {
    $token = $input['csrf'] ?? null;
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        throw new RuntimeException('Your session token has expired. Refresh the page and try again.', 403);
    }
}

function ops_snapshot(array $actor): array {
    $super = $actor['role'] === 'superadmin';
    $grantedSites = [];
    if ($super) {
        $lotNames = array_column(active_parking_locations(), 'name', 'id');
        $grants = attendance_query(mypark_database(), 'SELECT admin_id, lot_id FROM attendance_admin_locations WHERE scope = ? ORDER BY lot_id',
            [vehicle_account_scope()])->fetchAll();
        foreach ($grants as $grant) {
            if (isset($lotNames[$grant['lot_id']])) $grantedSites[$grant['admin_id']][] = $lotNames[$grant['lot_id']];
        }
    }
    $canExport = in_array($actor['role'], ['admin', 'superadmin'], true);
    $accounts = array_map(static function ($user) use ($super, $grantedSites, $canExport) {
        preg_match('/[\p{L}\p{N}]/u', $user['name'], $initial);
        $letter = $initial[0] ?? 'P';
        return [
            'id' => (int)$user['id'], 'name' => (string)$user['name'], 'email' => (string)$user['email'],
            'role' => $user['role'], 'role_label' => OPS_ROLES[$user['role']] ?? $user['role'],
            'status' => $user['blocked'] ? 'blocked' : 'active',
            'avatar_initial' => function_exists('mb_strtoupper') ? mb_strtoupper($letter, 'UTF-8') : strtoupper($letter),
            'avatar_url' => $canExport && !empty($user['photo'])
                ? 'api/dashboard.php?account_photo=' . (int)$user['id'] : null,
        ] + ($super ? [
            'oku_review_access' => $user['role'] === 'superadmin' || ($user['role'] === 'admin' && !empty($user['can_review_oku'])),
            'attendance_locations' => $grantedSites[$user['id']] ?? [],
            'block_reason' => $user['blocked'] ? ($user['block_reason'] ?? null) : null,
        ] : []);
    }, MyParkData::$records['users']);
    $reservations = array_map(static function ($booking) use ($canExport) {
        $created = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $booking['created_at'] ?? '');
        return [
            'id' => (int)$booking['id'], 'user' => (string)$booking['user'], 'lot' => (string)$booking['lot'],
            'lot_id' => (int)$booking['lot_id'], 'city' => (string)($booking['city'] ?? ''),
            'plate' => (string)$booking['plate'], 'slot' => (string)($booking['slot'] ?? ''),
            'bay_label' => t(PARKING_BAY_TYPES[parking_booking_bay_type($booking)]),
            'hours' => (float)$booking['hours'], 'fee' => (float)$booking['fee'], 'status' => $booking['status'],
            'created_at' => $booking['created_at'] ?? '', 'created_ts' => $created ? $created->getTimestamp() : null,
            'created_day' => $created ? $created->format('Y-m-d') : '',
        ] + ($canExport ? ['paid_amount' => (int)($booking['paid_amount_cents'] ?? 0) / 100] : []);
    }, MyParkData::$records['bookings']);
    $active = array_filter($reservations, static fn($b) => $b['status'] === 'active');
    $lots = active_parking_locations();
    $snapshot = [
        'accounts' => array_values($accounts), 'reservations' => array_values($reservations),
        'roles' => OPS_ROLES, 'reservation_statuses' => OPS_RESERVATION_STATUSES,
        'account_statuses' => ['active', 'blocked'], 'csrf' => csrf(), 'actor_id' => $actor['id'],
        'can_manage_accounts' => $actor['role'] === 'superadmin',
        'can_export' => $canExport,
        'revision' => MyParkData::$records['ops_revision'] ?? 0,
        'summary' => [
            'lots' => count($lots), 'reservations' => count($reservations),
            'active' => count($active),
            'scheduled' => count(array_filter($reservations, static fn($b) => $b['status'] === 'scheduled')),
            'completed' => count(array_filter($reservations, static fn($b) => $b['status'] === 'completed')),
            'cancelled' => count(array_filter($reservations, static fn($b) => $b['status'] === 'cancelled')),
            'revenue' => array_sum(array_column(MyParkData::$records['bookings'], 'paid_amount_cents')) / 100
        ]
    ];
    if (in_array($actor['role'], ['admin', 'superadmin'], true)) {
        $snapshot['parking_availability'] = parking_dashboard_availability(
            parking_availability_catalog($lots, MyParkData::$records['bookings'], includePhotos: true),
            $actor, MyParkData::workspace(), new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'))
        );
    }
    if (oku_can_review($actor)) {
        $snapshot['summary']['pending_oku_reviews'] = count(oku_review_rows($actor, 'pending'));
    }
    if ($actor['role'] === 'admin') {
        $snapshot['summary']['pending_leave_requests'] = count(array_filter(staff_leave_rows($actor),
            static fn(array $leave) => $leave['status'] === 'pending'));
    }
    if ($super) {
        $now = time();
        $today = date('Y-m-d', $now);
        $db = mypark_database();
        $holiday = attendance_report_holidays($db, $today, $today);
        $policy = attendance_report_policy($db);
        $rows = attendance_rows($db, $actor, 's.shift_date = ?', [$today], evidence: false);
        $snapshot['summary']['attendance_exceptions_today'] = count(array_filter($rows,
            static fn($row) => attendance_report_fact($row, $holiday, $policy, $now)['exceptions'] !== []));
    }
    return $snapshot;
}

function ops_parking_oku_capacity(mixed $input, ?int $total): int {
    $reserved = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($total === null || $reserved === false || $reserved > $total) {
        throw new RuntimeException(OPS_OKU_CAPACITY_ERROR, 422);
    }
    return $reserved;
}

function ops_validate_parking_allocations(array $lot, array $occupied = []): void {
    $total = parking_lot_capacity($lot);
    ops_parking_oku_capacity($lot['oku_capacity'] ?? 0, $total);
    foreach (parking_bay_counts($lot, $occupied) as $bay) {
        if ($bay['occupied'] > $bay['capacity']) {
            throw new RuntimeException('There are too few spaces for current parking sessions.', 409);
        }
    }
}

function ops_validate_numbered_layout_settings(array $current, array $updated): void {
    if (parking_spaces_layout($current) === null) return;
    if (parking_lot_capacity($current) !== parking_lot_capacity($updated)
        || (int)($current['oku_capacity'] ?? 0) !== (int)($updated['oku_capacity'] ?? 0)
        || parking_lot_zone($current) !== parking_lot_zone($updated)) {
        throw new RuntimeException('Clear the numbered layout in Live parking before changing capacity, the paid zone or the OKU bay count.', 409);
    }
}

function ops_parking_location_fields(array $input, ?array $photoFile = null): array {
    $name = trim($input['name'] ?? '');
    $city = trim($input['city'] ?? '');
    $address = trim($input['address'] ?? '');
    $capacity = filter_var($input['capacity'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => OPS_MAX_PARKING_SPACES],
    ]);
    if ($capacity === false) {
        throw new RuntimeException(t(OPS_PARKING_SPACES_ERROR, ['max' => number_format(OPS_MAX_PARKING_SPACES)]), 422);
    }
    if ($name === '' || $city === '' || $address === '') {
        throw new RuntimeException('Enter a location name, city and address.', 422);
    }
    $lat = filter_var($input['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($input['lng'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($lat === false || abs($lat) > 90) throw new RuntimeException(OPS_LOCATION_LATITUDE_ERROR, 422);
    if ($lng === false || abs($lng) > 180) throw new RuntimeException(OPS_LOCATION_LONGITUDE_ERROR, 422);
    $fields = compact('name', 'city', 'address', 'capacity', 'lat', 'lng');
    if (array_key_exists('google_place_id', $input)) {
        $placeId = is_string($input['google_place_id']) ? trim($input['google_place_id']) : null;
        if ($placeId === null || ($placeId !== '' && !preg_match('/\A[A-Za-z0-9_-]{1,255}\z/', $placeId))) {
            throw new RuntimeException('Enter a valid Google Place ID or leave it blank.', 422);
        }
        $fields['google_place_id'] = $placeId;
    }
    if (array_key_exists('oku_capacity', $input)) {
        $fields['oku_capacity'] = ops_parking_oku_capacity($input['oku_capacity'], $capacity);
    }
    if (array_key_exists('zone', $input)) {
        if (!in_array($input['zone'], ['regular', 'zone_b'], true)) {
            throw new RuntimeException(OPS_LOCATION_ZONE_ERROR, 422);
        }
        $fields['zone'] = $input['zone'];
    }
    $photo = parking_location_photo_upload($photoFile);
    if ($photo !== null) $fields['photo'] = $photo;
    return $fields;
}

function ops_delete_parking_locations(array $actor, mixed $ids, bool $bulk = false): string {
    if ($actor['role'] !== 'superadmin') {
        throw new RuntimeException('Only Super Admin can delete parking locations.', 403);
    }
    if (!is_array($ids) || !$ids) throw new RuntimeException('Select at least one parking location.', 422);

    $lots =& MyParkData::$records['lots'];
    $activeIndexes = [];
    foreach ($lots as $index => $lot) {
        if (!isset($lot['deleted_at'])) $activeIndexes[(int)$lot['id']] = $index;
    }
    $selected = [];
    foreach ($ids as $value) {
        $id = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false || !isset($activeIndexes[$id])) {
            throw new RuntimeException('Parking location unavailable.', 404);
        }
        $selected[$id] = $activeIndexes[$id];
    }

    complete_expired_bookings();
    $now = time();
    $period = ['start' => $now, 'end' => PHP_INT_MAX];
    $occupied = parking_occupancy_by_lot(MyParkData::$records['bookings']);
    $reserved = [];
    foreach (MyParkData::$records['bookings'] as $booking) {
        $id = (int)($booking['lot_id'] ?? 0);
        if (isset($selected[$id]) && parking_booking_overlaps($booking, $period, $now)) $reserved[$id] = true;
    }
    foreach ($selected as $id => $index) {
        $error = match (true) {
            !empty($occupied[$id]) => 'End all active parking sessions at this location before deleting it.',
            isset($reserved[$id]) => 'This location has upcoming reservations. Delete it after those reservations end.',
            (bool)parking_spaces_live_holds($lots[$index], $now) => 'Wait for pending parking reviews to expire before deleting this location.',
            default => null,
        };
        if ($error !== null) {
            throw new RuntimeException($bulk ? $lots[$index]['name'] . ': ' . t($error) : $error, 409);
        }
    }

    // Validate the entire selection before archiving any location. Retain IDs for historical reports.
    $deletedAt = date(DATE_ATOM, $now);
    foreach ($selected as $index) {
        $lots[$index]['deleted_at'] = $deletedAt;
        $lots[$index]['deleted_by'] = $actor['id'];
        unset($lots[$index]['photo']);
    }
    MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
    return count($selected) === 1 ? 'Parking location deleted.' : 'Selected parking locations deleted.';
}

function ops_change_parking_location(array $actor, string $action, int|false $id, array $input, ?array $photoFile = null): string {
    if ($action === 'delete_lot') return ops_delete_parking_locations($actor, [$id]);
    if (!in_array($actor['role'], ['admin', 'superadmin'], true)) {
        throw new RuntimeException('Only an administrator can manage parking locations.', 403);
    }

    $lots =& MyParkData::$records['lots'];
    if ($action === 'add_lot') {
        $fields = ops_parking_location_fields($input, $photoFile) + ['zone' => 'regular'];
        ops_validate_parking_allocations($fields);
        $lots[] = [
            'id' => max(array_column($lots, 'id') ?: [0]) + 1,
            'rate' => parking_hourly_cents($fields['zone']) / 100,
        ] + $fields;
        $message = 'Parking location added.';
    } else {
        $index = null;
        foreach ($lots as $key => $lot) {
            if ((int)$lot['id'] === $id && !isset($lot['deleted_at'])) {
                $index = $key;
                break;
            }
        }
        if ($index === null) throw new RuntimeException('Parking location unavailable.', 404);

        complete_expired_bookings();
        $occupied = parking_occupancy_by_lot(MyParkData::$records['bookings'])[$id] ?? [];
        $currentZone = parking_lot_zone($lots[$index]);
        $fields = ops_parking_location_fields($input, $photoFile) + ['zone' => $currentZone];
        if ($fields['zone'] !== $currentZone && $occupied) {
            throw new RuntimeException('Wait until active parking sessions end before changing the location zone.', 409);
        }
        $updated = array_replace($lots[$index], $fields, ['rate' => parking_hourly_cents($fields['zone']) / 100]);
        ops_validate_numbered_layout_settings($lots[$index], $updated);
        ops_validate_parking_allocations($updated, $occupied);
        unset($updated['sample_capacity']);
        $lots[$index] = $updated;
        $message = 'Parking location updated.';
    }
    MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
    return $message;
}

function ops_mutate(array $actor, array $input, ?array $photoFile = null): string {
    ops_valid_csrf($input);
    $action = $input['action'] ?? '';
    if ($action === 'leave_review') return staff_leave_review($actor, $input);
    if ($action === 'delete_lots') return ops_delete_parking_locations($actor, $input['ids'] ?? [], true);
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    if (in_array($action, ['add_lot', 'update_lot', 'delete_lot'], true)) {
        return ops_change_parking_location($actor, $action, $id, $input, $photoFile);
    }
    if ($action === 'oku_decide') {
        return oku_decide($actor, $input['submission_id'] ?? '', $input['decision'] ?? '', $input['reason'] ?? '',
            $input['reason_code'] ?? null, $input['reason_details'] ?? '');
    }
    if ($action === 'oku_reviewer_access') {
        $adminId = filter_var($input['admin_id'] ?? null, FILTER_VALIDATE_INT);
        $access = $input['access'] ?? '';
        if ($adminId === false || !in_array($access, ['grant', 'revoke'], true)) {
            throw new RuntimeException('Invalid OKU review access request.', 422);
        }
        return oku_set_reviewer_access($actor, $adminId, $access === 'grant');
    }
    if ($action === 'set_oku_capacity') {
        if (!in_array($actor['role'], ['admin', 'superadmin'], true)) {
            throw new RuntimeException('Only an administrator can set OKU bay capacity.', 403);
        }
        complete_expired_bookings();
        $occupied = parking_occupancy_by_lot(MyParkData::$records['bookings']);
        foreach (MyParkData::$records['lots'] as &$lot) {
            if ($lot['id'] !== $id || isset($lot['deleted_at'])) continue;
            $total = parking_lot_capacity($lot);
            $reserved = ops_parking_oku_capacity($input['oku_capacity'] ?? null, $total);
            $updated = array_replace($lot, ['zone' => parking_lot_zone($lot), 'oku_capacity' => $reserved]);
            ops_validate_numbered_layout_settings($lot, $updated);
            ops_validate_parking_allocations($updated, $occupied[$id] ?? []);
            $lot = $updated;
            MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
            return 'OKU bay allocation updated.';
        }
        unset($lot);
        throw new RuntimeException('Parking location unavailable.', 404);
    }
    if ($action === 'status') {
        throw new RuntimeException('Reservation status updates automatically.', 403);
    }
    if ($action === 'toggle_user') {
        if ($actor['role'] !== 'superadmin') throw new RuntimeException('Only Super Admin can block or unblock accounts.', 403);
        foreach (MyParkData::$records['users'] as &$user) {
            if ($user['id'] !== $id) continue;
            $current = $user['blocked'] ? 'blocked' : 'active';
            $next = $input['status'] ?? '';
            if (($input['expected_status'] ?? '') !== $current) throw new RuntimeException('This account has changed. Refresh and try again.', 409);
            if (!in_array($next, ['active', 'blocked'], true) || $next === $current) throw new RuntimeException('Invalid account status change.', 422);
            if ($next === 'blocked') {
                if ($user['id'] === $actor['id']) throw new RuntimeException('You cannot block your own account.', 422);
                $activeSuperAdmins = count(array_filter(MyParkData::$records['users'], static fn($u) => $u['role'] === 'superadmin' && !$u['blocked']));
                if ($user['role'] === 'superadmin' && $activeSuperAdmins <= 1) throw new RuntimeException('The last active Super Admin cannot be blocked.', 422);
                $reason = trim($input['block_reason'] ?? '');
                if (!mb_check_encoding($reason, 'UTF-8') || !preg_match('/\S/u', $reason) || mb_strlen($reason) > 500) {
                    throw new RuntimeException('Enter a reason of 1 to 500 characters.', 422);
                }
                $user['block_reason'] = $reason;
            } else {
                unset($user['block_reason']);
            }
            $user['blocked'] = $next === 'blocked';
            MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
            return 'Account ' . ($user['blocked'] ? 'blocked.' : 'unblocked.');
        }
        unset($user);
        throw new RuntimeException('Account not found.', 404);
    }
    throw new RuntimeException('Unknown operation.', 400);
}

// Export applies the same filter -> typed sort pipeline to the full authorized set.
function ops_filter_sort(array $rows, string $table, array $query): array {
    $textKeys = $table === 'accounts' ? ['name', 'email'] : ['user', 'plate', 'lot'];
    $q = trim(is_string($query['q'] ?? null) ? $query['q'] : '');
    $fold = static fn($value) => function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    $rows = array_values(array_filter($rows, static function ($row) use ($query, $q, $fold, $textKeys, $table) {
        if ($q !== '' && !str_contains($fold(implode(' ', array_map(static fn($key) => $row[$key], $textKeys))), $fold($q))) return false;
        foreach (['status', 'role'] as $key) if (!empty($query[$key]) && ($row[$key] ?? '') !== $query[$key]) return false;
        if ($table === 'reservations') {
            if (($query['payment'] ?? '') === 'paid' && ($row['paid_amount'] ?? 0) <= 0) return false;
            if (!empty($query['location']) && (string)$row['lot_id'] !== (string)$query['location']) return false;
            if (!empty($query['from']) && (!$row['created_day'] || $row['created_day'] < $query['from'])) return false;
            if (!empty($query['to']) && (!$row['created_day'] || $row['created_day'] > $query['to'])) return false;
        }
        return true;
    }));
    $allowed = $table === 'accounts' ? ['id', 'name', 'email', 'role_label', 'status'] : ['id', 'user', 'lot', 'plate', 'fee', 'hours', 'status', 'created_ts'];
    $sort = in_array($query['sort'] ?? '', $allowed, true) ? $query['sort'] : 'id';
    $direction = ($query['dir'] ?? 'desc') === 'asc' ? 1 : -1;
    usort($rows, static function ($a, $b) use ($sort, $direction) {
        $left = $a[$sort]; $right = $b[$sort];
        if ($left === null || $right === null) return $left === $right ? $a['id'] <=> $b['id'] : ($left === null ? 1 : -1);
        $order = in_array($sort, ['id', 'fee', 'hours', 'created_ts'], true) ? $left <=> $right : strnatcasecmp($left, $right);
        return $order ? $direction * $order : $a['id'] <=> $b['id'];
    });
    return $rows;
}

function ops_csv_cell($value): string {
    $value = (string)$value;
    return preg_match('/^(?:\s*[=+@-]|[\t\r\n])/u', $value) ? "'" . $value : $value;
}
