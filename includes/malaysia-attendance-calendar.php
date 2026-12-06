<?php

function malaysia_attendance_weekend(string $region, int $year): array {
    return in_array($region, ['Kedah', 'Kelantan', 'Terengganu'], true)
        || ($region === 'Johor' && $year >= 2014 && $year < 2025)
        ? [5, 6] : [6, 7];
}

/** Official dates used for calendar display. Workspace holidays keep their reporting and operational effects. */
function malaysia_attendance_holidays(int $year, string $region): ?array {
    static $years;
    $years ??= require dirname(__DIR__) . '/config/malaysia-attendance-holidays.php';
    if (!isset($years[$year])) return null;

    $dates = [];
    foreach ($years[$year] as $entry) {
        [$date, $name] = $entry;
        if (!isset($entry[2]) || in_array($region, $entry[2], true)) $dates[$year . '-' . $date][] = $name;
    }

    $weekend = malaysia_attendance_weekend($region, $year);
    $weeklyHoliday = $weekend === [5, 6] ? 5 : 7;
    $substitutes = [];
    foreach ($dates as $key => $names) {
        $date = new DateTimeImmutable($key);
        if ((int)$date->format('N') !== $weeklyHoliday) continue;

        do {
            $date = $date->modify('+1 day');
            $substitute = $date->format('Y-m-d');
        } while (isset($dates[$substitute]) || isset($substitutes[$substitute])
            || in_array((int)$date->format('N'), $weekend, true));
        $substitutes[$substitute] = implode(' / ', $names) . ' (' . t('Substitute holiday') . ')';
    }

    return array_map(static fn(array $names): string => implode(' / ', $names), $dates) + $substitutes;
}
