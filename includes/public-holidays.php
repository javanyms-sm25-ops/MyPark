<?php

/** Dates configured for both free parking and staff days off in this workspace. */
function operational_holidays(PDO $db, string $from, string $to): array {
    $query = $db->prepare('SELECT holiday_date, name FROM attendance_report_holidays
        WHERE scope = ? AND is_operational = 1 AND holiday_date BETWEEN ? AND ? ORDER BY holiday_date');
    $query->execute([MyParkData::workspace(), $from, $to]);
    return $query->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** A date on which any part of the scheduled shift falls. End times are exclusive. */
function shift_operational_holiday(array $holidays, int $start, int $end): ?string {
    return $holidays[date('Y-m-d', $start)] ?? $holidays[date('Y-m-d', $end - 1)] ?? null;
}
