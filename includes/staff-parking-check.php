<?php

require_once __DIR__ . '/public-holidays.php';
require_once __DIR__ . '/vehicles.php';

const STAFF_FINE_REASONS = [
    'no_active_session' => 'No active parking session',
    'wrong_bay' => 'Parked in the wrong bay',
    'obstruction' => 'Blocking access',
    'other' => 'Other parking issue',
];

const STAFF_PARKING_CHECK_LABELS = [
    'paid' => 'Active paid session found',
    'parking_pass' => 'Active monthly pass session found',
    'holiday' => 'Public holiday · Free parking',
    'oku' => 'Active free OKU session found',
    'active_unconfirmed' => 'Active session found. Payment could not be confirmed.',
    'unverifiable' => 'A parking record could not be verified.',
    'no_active_session' => 'No active MyPark session found at this location',
];

function staff_parking_check(mixed $plate, mixed $lotId, int $now): array {
    $plate = vehicle_plate_text($plate);
    $lotId = filter_var($lotId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $lot = array_column(active_parking_locations(), null, 'id')[$lotId] ?? null;
    $errors = [];
    if ($plate === null) $errors['plate'] = VEHICLE_PLATE_ERROR;
    if (!$lot) $errors['lot_id'] = 'Select an existing parking location.';
    if ($errors) throw new StaffValidationException($errors);

    $key = staff_plate_key($plate);
    $match = $latest = null;
    $unverifiable = false;
    foreach (MyParkData::$records['bookings'] as $booking) {
        if (staff_plate_key($booking['plate']) !== $key || (int)$booking['lot_id'] !== $lotId) continue;
        $start = booking_start($booking);
        $end = booking_expiry($booking);
        if ($start === null || $end === null || $end <= $start) {
            if ($booking['status'] === 'active') $unverifiable = true;
            continue;
        }
        if ($start > $now) continue;
        $session = ['id' => $booking['id'], 'start' => $start, 'end' => $end, 'status' => $booking['status'],
            'paid_cents' => $booking['paid_amount_cents'] ?? null, 'bay_type' => parking_booking_bay_type($booking),
            'space_id' => parking_space_id($booking['space_id'] ?? null),
            'credit_cents' => $booking['incentive']['parking_credit'] ?? 0,
            'covered_by_pass' => !empty($booking['parking_pass_id'])];
        if ($latest === null || $start > $latest['start']) $latest = $session;
        if (parking_booking_is_live($booking, $now) && ($match === null || $start > $match['start'])) {
            $match = $session;
        }
    }

    $today = date('Y-m-d', $now);
    $holiday = operational_holidays(mypark_database(), $today, $today)[$today] ?? null;
    $status = match (true) {
        $holiday !== null => 'holiday',
        (($match['paid_cents'] ?? 0) > 0 || ($match['credit_cents'] ?? 0) > 0) => 'paid',
        $match !== null && $match['bay_type'] === 'oku' && $match['paid_cents'] === 0 => 'oku',
        !empty($match['covered_by_pass']) => 'parking_pass',
        $match !== null => 'active_unconfirmed',
        $unverifiable => 'unverifiable',
        default => 'no_active_session',
    };

    return ['plate' => $plate, 'lot_id' => $lotId, 'location' => $lot['name'], 'checked_at' => $now,
        'status' => $status, 'session' => $match ?? $latest, 'holiday' => $holiday];
}

function staff_unpaid_fines(string $plate): array {
    $key = staff_plate_key($plate);
    $unpaid = [];
    foreach (MyParkData::$records['staff_fines'] ?? [] as $fine) {
        if ($fine['plate_key'] !== $key || $fine['status'] !== 'unpaid') continue;
        $unpaid[] = array_intersect_key($fine, array_flip(['id', 'code', 'violation', 'amount_cents', 'occurred_ts']));
    }
    usort($unpaid, static fn(array $a, array $b) => $b['occurred_ts'] <=> $a['occurred_ts'] ?: $b['id'] <=> $a['id']);
    return ['count' => count($unpaid), 'items' => array_slice($unpaid, 0, 5)];
}

function staff_fine_rates(): array {
    static $rates;
    if ($rates !== null) return $rates;

    $configured = require dirname(__DIR__) . '/config/fine-rates.php';
    $rates = [];
    foreach (array_intersect_key($configured, STAFF_FINE_REASONS) as $reason => $cents) {
        if (!is_int($cents) || $cents < STAFF_FINE_MIN_CENTS || $cents > STAFF_FINE_MAX_CENTS) {
            error_log('MyPark ignored an invalid configured fine rate.');
            continue;
        }
        $rates[$reason] = $cents;
    }
    return $rates;
}

function staff_new_fine_fields(array $input): array {
    $now = time();
    $evidence = staff_parking_check($input['plate'] ?? null, $input['lot_id'] ?? null, $now);
    $reason = $input['violation_reason'] ?? '';
    $errors = [];
    if (!isset(STAFF_FINE_REASONS[$reason])) {
        $errors['violation_reason'] = 'Choose a parking violation reason.';
    } elseif ($reason === 'no_active_session' && $evidence['status'] !== 'no_active_session') {
        $errors['violation_reason'] = 'A missing parking session cannot be confirmed. Check parking again.';
    }
    $observation = staff_text($input, 'observation', 'On-site observation', 500, $errors, false);
    if ($reason === 'other' && preg_match('/[^\s\p{Z}\x{FEFF}]/u', $observation) !== 1) {
        $errors['observation'] = t('Enter a reason for the other parking issue.');
    }
    if ($errors) throw new StaffValidationException($errors);

    $rate = staff_fine_rates()[$reason] ?? null;
    if ($rate !== null) {
        $configuredAmount = number_format($rate / 100, 2, '.', '');
        if (($input['amount'] ?? '') !== $configuredAmount) {
            throw new StaffValidationException(['amount' => 'The approved amount has changed. Reopen the compound form to see the current amount.']);
        }
        $input['amount'] = $configuredAmount;
    }
    $input['violation'] = STAFF_FINE_REASONS[$reason];
    $input['occurred_at'] = date('Y-m-d\TH:i', $now);
    $fields = staff_fine_fields($input);
    $fields['occurred_ts'] = $now;
    if ($rate !== null) $fields['approved_rate_cents'] = $rate;
    return $fields + ['violation_reason' => $reason, 'lot_id' => $evidence['lot_id'],
        'location' => $evidence['location'], 'observation' => $observation, 'parking_evidence' => $evidence];
}
