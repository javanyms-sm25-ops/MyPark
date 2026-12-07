<?php

require_once __DIR__ . '/attendance-actions.php';

const ATTENDANCE_SHIFT_PRESETS = [
    'weekday' => ['label' => 'Mon–Fri · 08:00–17:00 · Lunch 12:00–13:00', 'start_time' => '08:00', 'end_time' => '17:00',
        'break_start' => '12:00', 'break_end' => '13:00', 'days' => [1, 2, 3, 4, 5]],
    'saturday' => ['label' => 'Saturday · 08:00–13:00', 'start_time' => '08:00', 'end_time' => '13:00',
        'break_start' => '', 'break_end' => '', 'days' => [6]],
];
const ATTENDANCE_PLANNER_DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function attendance_roster_week(mixed $date, string $today): string {
    if (!attendance_date($date) || $date < '1900-02-01' || $date > '9998-12-01') $date = $today;
    return date('Y-m-d', strtotime('monday this week', strtotime($date)));
}

function attendance_roster_url(string $page, string $week, int $lotId, array $extra = []): string {
    return $page . '?' . http_build_query(['tab' => 'schedule', 'roster_week' => $week, 'roster_lot' => $lotId] + $extra);
}

function attendance_roster_shifts(PDO $db, int $lotId, string $week, bool $includeCarryIn = false): array {
    return attendance_roster_range($db, $lotId, $week, date('Y-m-d', strtotime($week . ' +6 days')), $includeCarryIn);
}

function attendance_roster_range(PDO $db, int $lotId, string $firstDay, string $lastDay, bool $includeCarryIn = false): array {
    $from = $includeCarryIn ? date('Y-m-d', strtotime($firstDay . ' -1 day')) : $firstDay;
    return attendance_query($db, 'SELECT s.id, s.staff_id, s.lot_id, s.lot_name, s.shift_date,
        s.starts_at, s.ends_at, s.break_starts_at, s.break_ends_at,
        EXISTS (SELECT 1 FROM attendance_records r WHERE r.shift_id = s.id) AS has_attendance
        FROM attendance_shifts s WHERE s.scope = ? AND s.lot_id = ? AND s.shift_date BETWEEN ? AND ?
        ORDER BY s.shift_date, s.starts_at, s.staff_id', [
        vehicle_account_scope(), $lotId, $from, $lastDay,
    ])->fetchAll();
}

/** Minimum simultaneous staff in the period, excluding scheduled lunch. */
function attendance_coverage_minimum(array $shifts, int $start, int $end): int {
    $counts = [$start => 0, $end => 0];
    foreach ($shifts as $shift) {
        $intervals = $shift['break_starts_at'] === null ? [[$shift['starts_at'], $shift['ends_at']]] : [
            [$shift['starts_at'], $shift['break_starts_at']], [$shift['break_ends_at'], $shift['ends_at']],
        ];
        foreach ($intervals as [$from, $to]) {
            $from = max($from, $start);
            $to = min($to, $end);
            if ($from >= $to) continue;
            $counts[$from] = ($counts[$from] ?? 0) + 1;
            $counts[$to] = ($counts[$to] ?? 0) - 1;
        }
    }
    ksort($counts, SORT_NUMERIC);
    $active = 0;
    $minimum = count($shifts);
    foreach ($counts as $at => $change) {
        if ($at >= $end) break;
        $active += $change;
        $minimum = min($active, $minimum);
    }
    return $minimum;
}

function attendance_roster_time_fields(array $shift): array {
    return [
        'start_time' => date('H:i', $shift['starts_at']),
        'end_time' => date('H:i', $shift['ends_at']),
        'break_start' => $shift['break_starts_at'] === null ? '' : date('H:i', $shift['break_starts_at']),
        'break_end' => $shift['break_ends_at'] === null ? '' : date('H:i', $shift['break_ends_at']),
    ];
}

function attendance_roster_hours(array $shift): string {
    return date('H:i', $shift['starts_at']) . '–' . date('H:i', $shift['ends_at'])
        . (date('Y-m-d', $shift['starts_at']) !== date('Y-m-d', $shift['ends_at']) ? ' (+1)' : '');
}

function attendance_roster_editable(array $shift, int $now): bool {
    return $shift['starts_at'] > $now && empty($shift['has_attendance']);
}

function attendance_edit_roster_shift(PDO $db, array $actor, array $fields, int $now): string {
    // attendance_row limits Admins to their assigned locations. The save also checks the destination.
    $shift = attendance_row($db, $actor, attendance_int($fields['shift_id'] ?? null), evidence: false);
    if ($actor['role'] === 'admin') unset($fields['break_start'], $fields['break_end']);
    if ($shift['starts_at'] <= $now) throw new RuntimeException('Only upcoming shifts can be edited.', 409);
    $input = ['staff_id' => $shift['staff_id'], 'shift_date' => $shift['shift_date']] + $fields;
    [$start] = attendance_shift_times($input);
    if ($start <= $now) throw new RuntimeException('Only upcoming shifts can be edited.', 409);
    return attendance_save_shift($db, $actor, $input, expectedShift: $shift);
}

function attendance_plan_shifts(PDO $db, array $actor, array $fields, string $today, array $changes = [], ?int $now = null): array {
    if ($actor['role'] !== 'superadmin') {
        throw new RuntimeException('Only Super Admin can assign shifts in bulk.', 403);
    }
    $now ??= time();
    $lotId = attendance_int($fields['lot_id'] ?? null);
    $lot = attendance_locations($db, $actor)[$lotId] ?? null;
    if (!$lot || isset($lot['deleted_at'])) throw new RuntimeException('Choose a parking location', 422);
    if (attendance_number($lot['lat'] ?? null, -90, 90) === null || attendance_number($lot['lng'] ?? null, -180, 180) === null) {
        throw new RuntimeException('This workplace needs valid map coordinates.', 422);
    }

    $copy = ($fields['action'] ?? '') === 'copy_week';
    $candidates = [];
    if ($copy) {
        $week = attendance_roster_week($fields['roster_week'] ?? '', $today);
        $sourceWeek = date('Y-m-d', strtotime($week . ' -7 days'));
        foreach (attendance_roster_shifts($db, $lotId, $sourceWeek) as $shift) {
            $day = date('Y-m-d', strtotime($shift['shift_date'] . ' +7 days'));
            $candidates[$day . ':' . $shift['staff_id']] = [
                'shift_date' => $day, 'staff_id' => $shift['staff_id'],
            ] + attendance_roster_time_fields($shift);
        }
        if (!$candidates) throw new RuntimeException('There are no shifts to copy from the previous week at this location.', 422);
    } else {
        $from = $fields['date_from'] ?? '';
        $to = $fields['date_to'] ?? '';
        if (!attendance_date($from) || !attendance_date($to) || $from < $today || $to < $from
            || $to > date('Y-m-d', strtotime($from . ' +30 days'))) {
            throw new RuntimeException('Choose a date range of up to 31 days starting today or later.', 422);
        }
        $staffIds = $fields['staff_ids'] ?? [];
        $days = $fields['days'] ?? [];
        if (!is_array($staffIds) || !$staffIds) throw new RuntimeException('Select at least one employee.', 422);
        if (!is_array($days) || !$days) throw new RuntimeException('Select at least one working day.', 422);
        if (count($staffIds) > 500 || count($days) > 7) throw new RuntimeException('Review up to 500 shifts at a time.', 422);
        $staffIds = array_unique(array_map(static fn($id) => attendance_int($id), $staffIds));
        $days = array_unique(array_map(static fn($day) => attendance_int($day, 1, 7), $days));
        $hours = array_intersect_key($fields, array_flip(['start_time', 'end_time', 'break_start', 'break_end']));
        for ($date = new DateTimeImmutable($from); $date->format('Y-m-d') <= $to; $date = $date->modify('+1 day')) {
            if (!in_array((int)$date->format('N'), $days, true)) continue;
            $day = $date->format('Y-m-d');
            foreach ($staffIds as $id) {
                $candidates[$day . ':' . $id] = ['shift_date' => $day, 'staff_id' => $id] + $hours;
            }
        }
        if (!$candidates) throw new RuntimeException('No selected working days fall within this date range.', 422);
    }
    if (count($candidates) > 500) throw new RuntimeException('Review up to 500 shifts at a time.', 422);

    $accounts = attendance_accounts();
    $entries = [];
    foreach ($candidates as $key => $candidate) {
        $id = $changes[$key] ?? $candidate['staff_id'];
        $day = $candidate['shift_date'];
        [$start, $end, $breakStart, $breakEnd] = attendance_shift_times($candidate);
        $active = ($accounts[$id]['role'] ?? null) === 'staff' && !$accounts[$id]['blocked'];
        $entries[$key] = [
            'staff_id' => $id, 'staff_name' => $accounts[$id]['name'] ?? attendance_staff_id($id),
            'shift_date' => $day, 'starts_at' => $start, 'ends_at' => $end,
            'break_starts_at' => $breakStart, 'break_ends_at' => $breakEnd,
            'conflict' => $id === 0 ? 'Skipped by supervisor' : ($active ? '' : 'Employee unavailable'),
            'holiday' => null, 'existing' => null,
        ];
        if ($id === 0) {
            $original = $candidate['staff_id'];
            $entries[$key]['staff_id'] = $original;
            $entries[$key]['staff_name'] = $accounts[$original]['name'] ?? attendance_staff_id($original);
        }
    }

    $starts = min(array_column($entries, 'starts_at'));
    $ends = max(array_column($entries, 'ends_at'));
    $from = date('Y-m-d', $starts);
    $to = date('Y-m-d', $ends - 1);
    $holidays = operational_holidays($db, $from, $to);
    $ids = array_values(array_unique(array_column($entries, 'staff_id')));
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $existing = [];
    $rows = attendance_query($db, "SELECT id, staff_id, lot_name, shift_date, starts_at, ends_at
        FROM attendance_shifts WHERE scope = ? AND staff_id IN ($placeholders)
        AND (shift_date BETWEEN ? AND ? OR (starts_at < ? AND ends_at > ?))
        ORDER BY starts_at, id", [vehicle_account_scope(), ...$ids, $from, $to, $ends, $starts])->fetchAll();
    foreach ($rows as $row) $existing[$row['staff_id']][] = $row;

    // Keep an unaffected original assignment ahead of any replacement for the same employee.
    uasort($entries, static fn($a, $b) => [$a['starts_at'], $a['staff_id']] <=> [$b['starts_at'], $b['staff_id']]);
    $entries = array_diff_key($entries, $changes) + array_intersect_key($entries, $changes);
    foreach ($entries as &$entry) {
        if ($entry['conflict'] === 'Skipped by supervisor') continue;
        $start = $entry['starts_at'];
        $end = $entry['ends_at'];
        $id = $entry['staff_id'];
        $holiday = shift_operational_holiday($holidays, $start, $end);
        if ($holiday !== null) {
            $entry['holiday'] = $holiday;
            $entry['conflict'] = 'Public holiday';
        } elseif ($start <= $now) {
            $entry['conflict'] = 'Shift already started';
        } elseif ($entry['conflict'] === '' && attendance_leave($entry)) {
            $entry['conflict'] = 'Approved leave';
        }
        if ($entry['conflict'] !== '') continue;
        foreach ($existing[$id] ?? [] as $other) {
            $sameDay = $other['shift_date'] === $entry['shift_date'];
            if (!$sameDay && !($other['starts_at'] < $end && $other['ends_at'] > $start)) continue;
            $entry['conflict'] = isset($other['id'])
                ? ($sameDay ? 'Already scheduled that day' : 'Overlapping shift') : 'Already in this preview';
            $entry['existing'] = isset($other['id']) ? $other : null;
            break;
        }
        if ($entry['conflict'] === '') $existing[$id][] = $entry;
    }
    unset($entry);
    return ['copy' => $copy, 'lot_id' => $lotId, 'lot_name' => $lot['name'], 'entries' => $entries];
}

function attendance_shift_plan_hash(array $plan): string {
    return hash('sha256', serialize($plan));
}

function attendance_shift_preview(array $actor, array $fields): array {
    $preview = $_SESSION['attendance_shift_preview'] ?? [];
    $token = $fields['preview_token'] ?? '';
    if (!is_string($token) || !isset($preview['token']) || !hash_equals($preview['token'], $token)
        || ($preview['actor_id'] ?? null) !== $actor['id'] || ($preview['scope'] ?? null) !== vehicle_account_scope()) {
        throw new RuntimeException('Preview your shifts again before saving.', 409);
    }
    return $preview;
}

function attendance_store_shift_preview(array $actor, array $fields, array $changes, array $plan): string {
    $token = bin2hex(random_bytes(24));
    $_SESSION['attendance_shift_preview'] = ['token' => $token, 'actor_id' => $actor['id'],
        'scope' => vehicle_account_scope(), 'fields' => $fields, 'changes' => $changes,
        'hash' => attendance_shift_plan_hash($plan)];
    return $token;
}

function attendance_confirm_shift_plan(PDO $db, array $actor, array $fields, string $today, ?int $now = null): int {
    if ($actor['role'] !== 'superadmin') throw new RuntimeException('Only Super Admin can assign shifts in bulk.', 403);
    $preview = attendance_shift_preview($actor, $fields);

    // The workspace transaction serializes scheduling and leave changes.
    $plan = attendance_plan_shifts($db, $actor, $preview['fields'], $today, $preview['changes'] ?? [], $now);
    if (!hash_equals($preview['hash'], attendance_shift_plan_hash($plan))) {
        throw new RuntimeException('The schedule changed. Check the updated preview before saving.', 409);
    }
    $ready = array_filter($plan['entries'], static fn($entry) => $entry['conflict'] === '');
    if (!$ready) throw new RuntimeException('There are no conflict-free shifts to save.', 409);

    $db->exec('SAVEPOINT attendance_shift_batch');
    try {
        foreach ($ready as $entry) {
            attendance_save_shift($db, $actor, [
                'staff_id' => $entry['staff_id'], 'lot_id' => $plan['lot_id'], 'shift_date' => $entry['shift_date'],
            ] + attendance_roster_time_fields($entry), createOnly: true);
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
