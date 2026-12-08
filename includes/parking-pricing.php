<?php
require_once __DIR__.'/business-rules.php';

const PARKING_HOURLY_CENTS = 100;
const PARKING_ZONE_B_HOURLY_CENTS = 150;
const PARKING_ZONE_A_DAILY_CENTS = 800;
const PARKING_ZONE_B_DAILY_CENTS = 1200;
const PARKING_DURATION_HINT = 'Choose 30 minutes or a whole number from 1 to 24 hours.';

function parking_duration_hours(mixed $value): int|float|false {
    $hours = filter_var($value, FILTER_VALIDATE_FLOAT);
    if ($hours === 0.5) return $hours;
    if ($hours === false || $hours < 1 || $hours > 24 || floor($hours) !== $hours) return false;
    return (int)$hours;
}

function parking_duration_label(float $hours, ?string $language = null): string {
    if ($hours === 0.5) return t('30 minutes', language: $language);
    return t($hours === 1.0 ? '{count} hour' : '{count} hours', ['count' => $hours], $language);
}

function parking_hourly_cents(string $bayType,int $lot=0): int {
    return business_rates($bayType,$lot)['hourly'];
}

function parking_daily_cents(string $bayType,int $lot=0): int {
    return business_rates($bayType,$lot)['daily'];
}

function parking_fee(float $hours, string $bayType,int $lot=0): float {
    return parking_fee_cents($hours, parking_hourly_cents($bayType,$lot), parking_daily_cents($bayType,$lot)) / 100;
}

function parking_fee_cents(float $hours, int $hourly, int $daily): int {
    return min((int)round($hours * $hourly), $daily);
}

function parking_upcoming_holidays(int $start): array {
    return operational_holidays(mypark_database(), date('Y-m-d', $start), date('Y-m-d', $start + 86400 - 1));
}

/** Only minutes outside configured holidays contribute to the existing capped price. */
function parking_quote(float $hours, string $bayType, int $start, array $holidays,int $lot=0): array {
    $end = $start + (int)($hours * 3600);
    $freeSeconds = 0;
    foreach (array_keys($holidays) as $day) {
        $midnight = strtotime($day);
        $nextMidnight = strtotime('+1 day', $midnight);
        $freeSeconds += max(0, min($end, $nextMidnight) - max($start, $midnight));
    }
    return [
        'fee' => parking_fee($hours - $freeSeconds / 3600, $bayType,$lot),
        'public_holiday' => $freeSeconds > 0 && $bayType !== 'oku',
    ];
}

function parking_hourly_label(string $bayType,int $lot=0): string {
    return $bayType === 'oku' ? t('Free') : t('RM {amount}/hour', [
        'amount' => number_format(parking_hourly_cents($bayType,$lot) / 100, 2),
    ]);
}

function parking_maximum_label(string $bayType,int $lot=0): string {
    return t('RM {amount} daily maximum', ['amount' => number_format(parking_daily_cents($bayType,$lot) / 100, 2)]);
}

function parking_rate_label(string $bayType, ?string $language = null,int $lot=0): string {
    return $bayType === 'oku' ? t('Free', language: $language) : t('RM {hourly}/hour · RM {daily} daily maximum', [
        'hourly' => number_format(parking_hourly_cents($bayType,$lot) / 100, 2),
        'daily' => number_format(parking_daily_cents($bayType,$lot) / 100, 2),
    ], $language);
}
