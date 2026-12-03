<?php

require_once __DIR__ . '/parking-pricing.php';

const PARKING_RESERVATION_DAYS = 30;
const PARKING_SCHEDULE_INVALID = 'Choose a parking date and start time in Malaysia time.';
const PARKING_SCHEDULE_PAST = 'Choose a start time in the future or select Park now.';
const PARKING_SCHEDULE_LIMIT = 'Choose a start time within the next 30 days.';
const PARKING_SCHEDULE_NUMBERED = 'Advance reservations are available at locations with numbered bays.';

function parking_scheduled_start_limit(int $now): int {
    return $now + PARKING_RESERVATION_DAYS * 86400;
}

/** Parse the same Malaysia-time booking window for the map, review and payment. */
function parking_reservation_period(array $input, ?int $now = null): array {
    $now ??= time();
    $mode = $input['start_mode'] ?? 'now';
    $hours = parking_duration_hours($input['hours'] ?? null);
    if ($hours === false) throw new RuntimeException(PARKING_DURATION_HINT, 422);
    if (!in_array($mode, ['now', 'scheduled'], true)) throw new RuntimeException(PARKING_SCHEDULE_INVALID, 422);

    $start = $now;
    if ($mode === 'scheduled') {
        $day = $input['parking_date'] ?? null;
        $time = $input['parking_time'] ?? null;
        if (!is_string($day) || !is_string($time)
            || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $day) || !preg_match('/\A\d{2}:\d{2}\z/', $time)) {
            throw new RuntimeException(PARKING_SCHEDULE_INVALID, 422);
        }
        $value = "$day $time";
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, new DateTimeZone('Asia/Kuala_Lumpur'));
        if (!$parsed || $parsed->format('Y-m-d H:i') !== $value) throw new RuntimeException(PARKING_SCHEDULE_INVALID, 422);
        $start = $parsed->getTimestamp();
        if ($start <= $now) throw new RuntimeException(PARKING_SCHEDULE_PAST, 422);
        if ($start > parking_scheduled_start_limit($now)) throw new RuntimeException(PARKING_SCHEDULE_LIMIT, 422);
    }
    return ['start' => $start, 'end' => $start + (int)($hours * 3600), 'scheduled' => $mode === 'scheduled'];
}

/** Half-open intervals let a second session begin as the previous session ends. */
function parking_periods_overlap(int $firstStart, int $firstEnd, int $secondStart, int $secondEnd): bool {
    return $firstStart < $secondEnd && $secondStart < $firstEnd;
}
