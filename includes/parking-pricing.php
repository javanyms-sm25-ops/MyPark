<?php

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

function parking_duration_label(float $hours): string {
    if ($hours === 0.5) return t('30 minutes');
    return t($hours === 1.0 ? '{count} hour' : '{count} hours', ['count' => $hours]);
}

function parking_hourly_cents(string $bayType): int {
    return match ($bayType) {
        'zone_b' => PARKING_ZONE_B_HOURLY_CENTS,
        'oku' => 0,
        default => PARKING_HOURLY_CENTS,
    };
}

function parking_daily_cents(string $bayType): int {
    return match ($bayType) {
        'zone_b' => PARKING_ZONE_B_DAILY_CENTS,
        'oku' => 0,
        default => PARKING_ZONE_A_DAILY_CENTS,
    };
}

function parking_fee(float $hours, string $bayType): float {
    return min(round($hours * parking_hourly_cents($bayType)), parking_daily_cents($bayType)) / 100;
}

function parking_hourly_label(string $bayType): string {
    return $bayType === 'oku' ? t('Free') : t('RM {amount}/hour', [
        'amount' => number_format(parking_hourly_cents($bayType) / 100, 2),
    ]);
}

function parking_maximum_label(string $bayType): string {
    return t('RM {amount} daily maximum', ['amount' => number_format(parking_daily_cents($bayType) / 100, 2)]);
}

function parking_rate_label(string $bayType): string {
    return $bayType === 'oku' ? t('Free') : t('RM {hourly}/hour · RM {daily} daily maximum', [
        'hourly' => number_format(parking_hourly_cents($bayType) / 100, 2),
        'daily' => number_format(parking_daily_cents($bayType) / 100, 2),
    ]);
}
