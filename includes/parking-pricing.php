<?php

const PARKING_HOURLY_CENTS = 100;
const PARKING_DAILY_CENTS = 800;
const PARKING_DURATION_HINT = 'Choose 30 minutes or a whole number from 1 to 24 hours.';

function parking_duration_hours(mixed $value): int|float|false {
    $hours = filter_var($value, FILTER_VALIDATE_FLOAT);
    if ($hours === 0.5) return $hours;
    if ($hours === false || $hours < 1 || $hours > 24 || floor($hours) !== $hours) return false;
    return (int)$hours;
}

function parking_duration_label(float $hours): string {
    if ($hours === 0.5) return t('30 minutes');
    return t($hours === 1.0 ? '{count} hour' : '{count} hours', ['count' => $hours]);
}

function parking_fee(float $hours, string $bayType): float {
    if ($bayType === 'oku') return 0.0;
    return min(round($hours * PARKING_HOURLY_CENTS), PARKING_DAILY_CENTS) / 100;
}

function parking_price_label(): string {
    return t('RM {hourly}/hour · RM {daily} daily maximum', [
        'hourly' => number_format(PARKING_HOURLY_CENTS / 100, 2),
        'daily' => number_format(PARKING_DAILY_CENTS / 100, 2),
    ]);
}
