<?php

require_once __DIR__ . '/attendance-actions.php';

const ATTENDANCE_SHIFT_PRESETS = [
    'weekday' => ['label' => 'Weekday · 08:00–17:00', 'start_time' => '08:00', 'end_time' => '17:00',
        'break_start' => '12:00', 'break_end' => '13:00', 'days' => [1, 2, 3, 4, 5]],
    'saturday' => ['label' => 'Saturday · 08:00–13:00', 'start_time' => '08:00', 'end_time' => '13:00',
        'break_start' => '', 'break_end' => '', 'days' => [6]],
];
const ATTENDANCE_PLANNER_DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function attendance_plan_shifts(PDO $db, array $actor, array $fields, string $today): array {
    if ($actor['role'] !== 'superadmin') {
        throw new RuntimeException('Only Super Admin can assign shifts in bulk.', 403);
    }

    $from = $fields['date_from'] ?? '';
    $to = $fields['date_to'] ?? '';
    if (!attendance_date($from) || !attendance_date($to) || $from < $today || $to < $from
        || $to > date('Y-m-d', strtotime($from . ' +30 days'))) {
        throw new RuntimeException('Choose a date range of up to 31 days starting today or later.', 422);
    }
    $lotId = attendance_int($fields['lot_id'] ?? null);
    $lot = attendance_locations($db, $actor)[$lotId] ?? null;
    if (!$lot || isset($lot['deleted_at'])) throw new RuntimeException('Choose a parking location', 422);
    if (attendance_number($lot['lat'] ?? null, -90, 90) === null || attendance_number($lot['lng'] ?? null, -180, 180) === null) {
        throw new RuntimeException('This workplace needs valid map coordinates.', 422);
    }

    $staffIds = $fields['staff_ids'] ?? [];
    $days = $fields['days'] ?? [];
    if (!is_array($staffIds) || !$staffIds) throw new RuntimeException('Select at least one employee.', 422);
    if (!is_array($days) || !$days) throw new RuntimeException('Select at least one working day.', 422);
    if (count($staffIds) > 500 || count($days) > 7) throw new RuntimeException('Review up to 500 shifts at a time.', 422);
    $staffIds = array_values(array_unique(array_map(static fn($id) => attendance_int($id), $staffIds)));
    $days = array_values(array_unique(array_map(static fn($day) => attendance_int($day, 1, 7), $days)));
    $accounts = attendance_accounts();
    foreach ($staffIds as $id) {
        if (($accounts[$id]['role'] ?? null) !== 'staff' || $accounts[$id]['blocked']) {
            throw new RuntimeException('Choose an active employee and a workplace you manage.', 422);
        }
    }

    $hours = array_intersect_key($fields, array_flip(['start_time', 'end_time', 'break_start', 'break_end']));
    $dates = [];
    for ($date = new DateTimeImmutable($from); $date->format('Y-m-d') <= $to; $date = $date->modify('+1 day')) {
        if (!in_array((int)$date->format('N'), $days, true)) continue;
        $day = $date->format('Y-m-d');
        $times = attendance_shift_times(['shift_date' => $day] + $hours);
        if ($times[0] <= time()) throw new RuntimeException('Choose shifts that have not started yet.', 422);
        $dates[$day] = $times;
    }
    if (!$dates) throw new RuntimeException('No selected working days fall within this date range.', 422);
    if (count($dates) * count($staffIds) > 500) throw new RuntimeException('Review up to 500 shifts at a time.', 422);

    $placeholders = implode(', ', array_fill(0, count($staffIds), '?'));
    $existing = [];
    $rows = attendance_query($db, "SELECT staff_id, shift_date, starts_at, ends_at
        FROM attendance_shifts WHERE scope = ? AND staff_id IN ($placeholders)
        AND (shift_date BETWEEN ? AND ? OR (starts_at < ? AND ends_at > ?))",
        [vehicle_account_scope(), ...$staffIds, $from, $to, end($dates)[1], reset($dates)[0]])->fetchAll();
    foreach ($rows as $row) $existing[$row['staff_id']][] = $row;

    $holidays = operational_holidays($db, $from, date('Y-m-d', end($dates)[1] - 1));
    $entries = [];
    foreach ($staffIds as $id) {
        foreach ($dates as $day => [$start, $end, $breakStart, $breakEnd]) {
            $window = ['staff_id' => $id, 'starts_at' => $start, 'ends_at' => $end];
            $holiday = shift_operational_holiday($holidays, $start, $end);
            $conflict = $holiday !== null ? 'Public holiday' : (attendance_leave($window) ? 'Approved leave' : '');
            foreach ($existing[$id] ?? [] as $other) {
                if ($conflict !== '') break;
                if ($other['shift_date'] === $day) $conflict = 'Already scheduled that day';
                elseif ($other['starts_at'] < $end && $other['ends_at'] > $start) $conflict = 'Overlapping shift';
            }
            $entries[] = $window + ['staff_name' => $accounts[$id]['name'], 'shift_date' => $day,
                'break_starts_at' => $breakStart, 'break_ends_at' => $breakEnd, 'conflict' => $conflict, 'holiday' => $holiday];
        }
    }

    return ['lot_id' => $lotId, 'lot_name' => $lot['name'], 'entries' => $entries, 'hours' => $hours];
}

function attendance_shift_plan_hash(array $plan): string {
    return hash('sha256', serialize($plan));
}

function attendance_confirm_shift_plan(PDO $db, array $actor, array $fields, string $today): int {
    if ($actor['role'] !== 'superadmin') throw new RuntimeException('Only Super Admin can assign shifts in bulk.', 403);
    $preview = $_SESSION['attendance_shift_preview'] ?? null;
    $token = $fields['preview_token'] ?? '';
    if (!$preview || !is_string($token) || !hash_equals($preview['token'], $token)
        || $preview['actor_id'] !== $actor['id'] || $preview['scope'] !== vehicle_account_scope()) {
        throw new RuntimeException('Preview your shifts again before saving.', 409);
    }

    // The workspace transaction serializes scheduling and leave changes.
    $plan = attendance_plan_shifts($db, $actor, $preview['fields'], $today);
    if (!hash_equals($preview['hash'], attendance_shift_plan_hash($plan))) {
        throw new RuntimeException('The schedule or approved leave has changed. Preview your shifts again.', 409);
    }
    $ready = array_filter($plan['entries'], static fn($entry) => $entry['conflict'] === '');
    if (!$ready) throw new RuntimeException('There are no conflict-free shifts to save.', 409);

    $db->exec('SAVEPOINT attendance_shift_batch');
    try {
        foreach ($ready as $entry) {
            attendance_save_shift($db, $actor,
                ['staff_id' => $entry['staff_id'], 'lot_id' => $plan['lot_id'], 'shift_date' => $entry['shift_date']] + $plan['hours'],
                createOnly: true);
        }
        $db->exec('RELEASE SAVEPOINT attendance_shift_batch');
    } catch (Throwable $error) {
        $db->exec('ROLLBACK TO SAVEPOINT attendance_shift_batch');
        $db->exec('RELEASE SAVEPOINT attendance_shift_batch');
        throw $error;
    }
    unset($_SESSION['attendance_shift_preview']);
    return count($ready);
}
