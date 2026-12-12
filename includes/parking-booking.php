<?php

require_once __DIR__ . '/vehicles.php';
require_once __DIR__ . '/parking-capacity.php';
require_once __DIR__ . '/oku-verification.php';
require_once __DIR__ . '/wallet-pin.php';
require_once __DIR__ . '/public-holidays.php';
require_once __DIR__ . '/parking-pass.php';
require_once __DIR__ . '/parking-feedback.php';

const PARKING_WALLET_INSUFFICIENT = 'Your wallet balance is too low. Top up your wallet and try again.';
const PARKING_REVIEW_CHANGED = 'The parking details or price changed. Review them before starting.';
const PARKING_HOLD_EXPIRED = 'Your bay hold ended. Review your parking details to hold an available bay again.';

/** Carry the booking choices that can be shared in links. */
function parking_resume_fields(array $query): array {
    $fields = [];
    $lotId = filter_var($query['lot_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $hours = parking_duration_hours($query['hours'] ?? null);
    if ($lotId !== false) $fields['lot_id'] = $lotId;
    if ($hours !== false) $fields['hours'] = $hours;
    if (($query['bay_type'] ?? null) === 'oku') $fields['bay_type'] = 'oku';
    $space = parking_space_id($query['space_id'] ?? null);
    if ($lotId !== false && $space !== null) $fields['space_id'] = $space;
    if (($query['start_mode'] ?? '') === 'scheduled') {
        $fields['start_mode'] = 'scheduled';
        foreach (['parking_date', 'parking_time'] as $key) {
            if (is_string($query[$key] ?? null) && strlen($query[$key]) <= 10) $fields[$key] = $query[$key];
        }
    }
    return $fields;
}

function parking_draft_from_post(array $input): array {
    return [
        'lot_id' => $input['lot_id'] ?? '',
        'bay_type' => is_string($input['bay_type'] ?? null) ? $input['bay_type'] : 'regular',
        'space_id' => $input['space_id'] ?? '',
        'vehicle_id' => is_string($input['vehicle_id'] ?? null) ? $input['vehicle_id'] : '',
        'plate' => is_string($input['plate'] ?? null) ? trim($input['plate']) : '',
        'hours' => $input['hours'] ?? '',
        'start_mode' => $input['start_mode'] ?? 'now',
        'parking_date' => $input['parking_date'] ?? '',
        'parking_time' => $input['parking_time'] ?? '',
        'save_vehicle' => ($input['save_vehicle'] ?? '') === '1',
    ];
}

function parking_bay_error(array $actor, ?array $lot, string $bayType, bool $checkCapacity = true): ?string {
    if (!isset(PARKING_BAY_TYPES[$bayType])) return 'Choose a valid parking bay type.';
    if ($bayType === 'oku' && ($actor['role'] !== 'driver' || !oku_is_approved($actor['id']))) {
        return OKU_APPROVAL_REQUIRED;
    }
    if ($lot === null) return null;
    if ($bayType !== 'oku' && $bayType !== parking_lot_zone($lot)) {
        return 'This location no longer offers your original parking zone.';
    }
    if (!$checkCapacity) return null;

    // Capacity-only locations support immediate parking.
    $occupied = parking_occupancy_by_lot(MyParkData::$records['bookings']);
    $bay = parking_bay_counts($lot, $occupied[$lot['id']] ?? [])[$bayType];
    if ($bay['capacity'] === null) return 'Capacity unavailable';
    if ($bay['available'] > 0) return null;
    return $bayType === 'oku'
        ? 'No OKU bays are available at this location. Choose another location.'
        : 'No paid bays are available at this location. Choose another location.';
}

/** Rebuild the details from server-side records for both review and confirmation. */
function validate_parking_draft(array $actor, array $draft, ?int $now = null): array {
    $now ??= time();
    complete_expired_bookings();
    $errors = [];
    try {
        require_new_parking_access($actor['id']);
    } catch (RuntimeException $restriction) {
        return ['errors' => ['location' => $restriction->getMessage()], 'details' => null];
    }
    $lotId = filter_var($draft['lot_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $lots = array_column(bookable_parking_locations(), null, 'id');
    $lot = $lots[$lotId] ?? null;
    $numbered = $lot !== null && parking_spaces_layout($lot) !== null;
    $requestedSpace = $draft['space_id'] ?? '';
    $space = parking_space_id($requestedSpace);
    $bay = $numbered && $space !== null ? parking_spaces_find($lot, $space) : null;
    $requestedType = $draft['bay_type'] ?? 'regular';
    $bayType = $lot && in_array($requestedType, ['regular', 'zone_b'], true)
        ? parking_lot_zone($lot) : $requestedType;
    if ($lot === null) {
        $errors['location'] = $lotId === false ? 'Select a parking location.' : 'This parking location is unavailable for new bookings.';
    }
    $hours = parking_duration_hours($draft['hours'] ?? null);
    $period = null;
    if ($hours === false) {
        $errors['hours'] = PARKING_DURATION_HINT;
    } else {
        try {
            $period = parking_reservation_period($draft, $now);
            if ($period['scheduled'] && $lot !== null && !$numbered) $errors['start'] = PARKING_SCHEDULE_NUMBERED;
        } catch (RuntimeException $error) {
            $errors['start'] = $error->getMessage();
        }
    }

    $bayType = $bay['type'] ?? $bayType;
    $bayError = parking_bay_error($actor, $lot, $bayType, !$numbered);
    if ($bayError !== null) $errors[$numbered && $bay ? 'space' : 'bay_type'] = $bayError;
    $spaceId = null;
    if ($numbered && $requestedSpace === '') {
        $errors['space'] = 'Choose an available parking bay.';
    } elseif ($lot && ($numbered || $requestedSpace !== '')) {
        if ($space === null || !$bay) {
            $errors['space'] = 'That bay is no longer listed for this location. Choose another bay.';
        } elseif ($bayError === null && $period !== null) {
            try {
                $spaceId = parking_spaces_select($lot, MyParkData::$records['bookings'], $bayType, $actor['id'], $space, $now, period: $period);
            } catch (InvalidArgumentException | RuntimeException $error) {
                $errors['space'] = $error->getMessage();
            }
        }
    }

    $manual = $actor['role'] !== 'driver' && $draft['vehicle_id'] === 'manual';
    $vehicles = $actor['role'] === 'driver' ? saved_vehicles($actor['id']) : [];
    $plate = null;
    if ($manual) {
        $plate = normalize_vehicle_plate($draft['plate']);
        if ($plate === null) $errors['plate'] = VEHICLE_PLATE_ERROR;
    } else {
        $selected = $vehicles[$draft['vehicle_id']] ?? null;
        $plate = $selected === null ? null : normalize_vehicle_plate($selected['plate']);
        if ($plate === null) $errors['vehicle'] = 'Choose a saved vehicle from your account before reviewing parking.';
    }

    if ($plate !== null && $period !== null) {
        $key = vehicle_plate_key($plate);
        foreach (MyParkData::$records['bookings'] as $booking) {
            if (vehicle_plate_key($booking['plate']) === $key && parking_booking_overlaps($booking, $period, $now)) {
                $errors['vehicle'] = parking_booking_is_live($booking, $now) && !$period['scheduled']
                    ? 'This vehicle already has an active parking session. End it before booking again.'
                    : 'This vehicle already has parking booked for part of that time.';
                break;
            }
        }
    }

    $quote = $errors ? null : parking_member_quote($actor, $plate, $bayType, $lotId, $hours, $period, $now);
    return [
        'errors' => $errors,
        'details' => $errors ? null : [
            'lot' => $lot,
            'bay_type' => $bayType,
            'space_id' => $spaceId,
            'plate' => $plate,
            'vehicle_id' => $manual ? null : $draft['vehicle_id'],
            'hours' => $hours,
            'scheduled' => $period['scheduled'],
            'starts_at' => $period['start'],
            'ends_at' => $period['end'],
            'save_vehicle' => false,
        ] + $quote,
    ];
}

function parking_apply_member_pass(array $quote, int $userId, string $plate, int $lotId, string $bayType, int $start, int $end): array {
    if ($quote['fee'] <= 0) return $quote;

    $coverage = parking_pass_coverage($userId, $plate, $start, $lotId, $bayType);
    if ($coverage === null) return $quote;
    if ($end > $coverage['ends_at']) {
        $quote['pass_expires_at'] = $coverage['ends_at'];
        return $quote;
    }

    $quote['covered_estimate_cents'] = (int)round($quote['fee'] * 100);
    $quote['fee'] = 0.0;
    $quote['parking_pass_id'] = $coverage['pass_id'];
    return $quote;
}

/** Share checkout's payable estimate with recommendation results. */
function parking_member_quote(array $actor, string $plate, string $bayType, int $lotId, float $hours,
    array $period, int $now, ?array $holidays = null): array {
    $start = $period['start'];
    $quote = parking_quote($hours, $bayType, $start, $holidays ?? parking_upcoming_holidays($start), $lotId);
    if ($actor['role'] === 'driver') {
        $quote = parking_apply_member_pass($quote, $actor['id'], $plate, $lotId, $bayType, $start, $period['end']);
    }
    if ($actor['role'] === 'driver') {
        $quote['incentive']=business_incentive($actor['id'],$lotId,$start,(int)round($quote['fee']*100),$now,MyParkData::$records['wallets'][$actor['id']] ?? []);
        $quote['fee']=$quote['incentive']['cash']/100;
    }
    return $quote;
}

function parking_review_matches(array $details, array $review): bool {
    return $details['bay_type'] === ($review['bay_type'] ?? 'regular')
        && $details['lot']['id'] === ($review['lot']['id'] ?? null)
        && $details['hours'] === ($review['hours'] ?? null)
        && $details['vehicle_id'] === ($review['vehicle_id'] ?? null)
        && ($details['scheduled'] ?? false) === ($review['scheduled'] ?? false)
        && (empty($details['scheduled']) || ($details['starts_at'] === $review['starts_at'] && $details['ends_at'] === $review['ends_at']))
        && ($details['space_id'] ?? null) === ($review['space_id'] ?? null)
        && ($details['incentive'] ?? null) === ($review['incentive'] ?? null)
        && $details['fee'] === $review['fee'] && $details['plate'] === $review['plate']
        && $details['public_holiday'] === ($review['public_holiday'] ?? false)
        && ($details['parking_pass_id'] ?? null) === ($review['parking_pass_id'] ?? null);
}

function parking_create_review(array $actor, array &$draft, array $details): array {
    $now = time();
    $review = $details + ['token' => bin2hex(random_bytes(32)), 'reviewed_at' => $now];
    // The review only needs the site's display data. Hold ownership lives in location records.
    $review['lot'] = array_intersect_key($details['lot'], array_flip(['id', 'name', 'city']));
    if ($details['space_id'] !== null) {
        $hold = parking_spaces_hold(MyParkData::$records['lots'], MyParkData::$records['bookings'],
            $details['lot']['id'], $actor['id'], $details['space_id'], $now,
            ['start' => $details['starts_at'], 'end' => $details['ends_at'], 'scheduled' => $details['scheduled']]);
        $draft['space_id'] = $hold['space_id'];
        $draft['bay_type'] = $details['bay_type'];
        $review['hold_token'] = $hold['token'];
        $review['hold_expires_at'] = $hold['expires_at'];
    }
    return $review;
}

function parking_release_review(?array $review, int $userId): void {
    if (isset($review['space_id'], $review['hold_token'])) {
        parking_spaces_release(MyParkData::$records['lots'], $userId, $review['lot']['id'], $review['space_id'], $review['hold_token']);
    }
}

function parking_review_hold_valid(array $review, int $userId, int $now): bool {
    if (!isset($review['space_id'])) return true;
    $lot = array_column(MyParkData::$records['lots'], null, 'id')[$review['lot']['id']] ?? null;
    $period = empty($review['scheduled']) ? null : ['start' => $review['starts_at'], 'end' => $review['ends_at']];
    return $lot !== null && isset($review['hold_token'])
        && parking_spaces_verify_hold($lot, $userId, $review['space_id'], $review['hold_token'], $now, $period);
}

function start_parking(array $actor, array $details, string $walletPin = ''): int {
    if (!can_use_customer_wallet($actor)) throw new RuntimeException(CUSTOMER_WALLET_REQUIRED, 403);

    require_new_parking_access($actor['id']);
    $now = time();
    $scheduled = !empty($details['scheduled']);
    // Check again at the write boundary, including callers that bypass the review page.
    $checked = validate_parking_draft($actor, [
        'lot_id' => (string)$details['lot']['id'],
        'bay_type' => $details['bay_type'],
        'space_id' => $details['space_id'] ?? '',
        'vehicle_id' => $details['vehicle_id'] ?? 'manual',
        'plate' => $details['plate'],
        'hours' => (string)$details['hours'],
        'start_mode' => $scheduled ? 'scheduled' : 'now',
        'parking_date' => $scheduled ? date('Y-m-d', $details['starts_at']) : '',
        'parking_time' => $scheduled ? date('H:i', $details['starts_at']) : '',
        'save_vehicle' => false,
    ], $now);
    if ($checked['errors']) throw new RuntimeException(reset($checked['errors']), 409);
    if (!parking_review_matches($checked['details'], $details)) {
        throw new RuntimeException(PARKING_REVIEW_CHANGED, 409);
    }
    if (!parking_review_hold_valid($details, $actor['id'], $now)) {
        throw new RuntimeException(PARKING_HOLD_EXPIRED, 409);
    }
    $wallet =& wallet();
    $balanceCents = (int) round($wallet['balance'] * 100);
    $feeCents = (int) round($checked['details']['fee'] * 100);
    if ($feeCents > $balanceCents) throw new RuntimeException(PARKING_WALLET_INSUFFICIENT, 409);
    if ($feeCents > 0) wallet_pin_verify($wallet, $walletPin);

    $bookingId = max(MyParkData::$records['last_booking_id'] ?? 0, max(array_column(MyParkData::$records['bookings'], 'id') ?: [0])) + 1;
    MyParkData::$records['last_booking_id'] = $bookingId;
    MyParkData::$records['bookings'][] = [
        'id' => $bookingId,
        'user_id' => $actor['id'],
        'user' => $actor['name'],
        'lot_id' => $details['lot']['id'],
        'bay_type' => $details['bay_type'],
        'booked_bay_type' => $details['bay_type'],
        'lot' => $details['lot']['name'],
        'city' => $details['lot']['city'] ?? null,
        'slot' => $details['space_id'] ?? 'P' . str_pad((string)$bookingId, 2, '0', STR_PAD_LEFT),
        'plate' => $details['plate'],
        'vehicle_id' => $details['vehicle_id'] ?? null,
        'hours' => $details['hours'],
        'incentive'=>$checked['details']['incentive'],
        'fee' => $details['fee'],
        'paid_amount_cents' => $feeCents,
        'parking_pass_id' => $details['parking_pass_id'] ?? null,
        'status' => $scheduled ? 'scheduled' : 'active',
        'created_at' => date('Y-m-d H:i', $now),
        'starts_at' => $checked['details']['starts_at'],
        'expires_at' => $checked['details']['ends_at'],
    ] + array_intersect_key($checked['details'], ['covered_estimate_cents' => true]) + (isset($details['space_id']) ? ['space_id' => $details['space_id']] : []);
    reward_credit_apply($wallet, $checked['details']['incentive']);
    if ($feeCents > 0) {
        $wallet['balance'] = ($balanceCents - $feeCents) / 100;
        $wallet['transactions'][] = [
            'type' => 'parking', 'amount' => $feeCents / 100,
            'created_at' => date('Y-m-d H:i', $now), 'status' => 'paid',
            'booking_id' => $bookingId, 'location' => $details['lot']['name'],
        ];
        parking_payment_notice($actor['id'], $feeCents, $details['lot']['name']);
        parking_feedback_offer($actor, $bookingId, $feeCents);
    }
    parking_release_review($details, $actor['id']);
    MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
    return $bookingId;
}

const PARKING_PAID_NEW_BOOKING = 'To use a paid bay other than your original zone, start a new parking session.';

function parking_booked_bay_type(array $booking): string {
    // Historical paid bookings used Zone A, even if the driver later switched to OKU.
    return $booking['booked_bay_type'] ?? (parking_booking_bay_type($booking) === 'zone_b' ? 'zone_b' : 'regular');
}

function parking_switch_destination(array $booking): string {
    if (parking_booking_bay_type($booking) !== 'oku') return 'oku';
    return parking_booked_bay_type($booking) === 'zone_b' ? 'zone_b' : 'regular';
}

function parking_requires_new_booking(array $booking, string $bayType): bool {
    $paidCents = $booking['paid_amount_cents'] ?? round((float)($booking['fee'] ?? 0) * 100);
    $covered = !empty($booking['parking_pass_id']);
    return $bayType !== 'oku' && ((!$covered && (int)$paidCents === 0 && empty($booking['incentive']['original'])) || $bayType !== parking_booked_bay_type($booking));
}

function change_parking_bay(array $member, int $id, string $bayType): void {
    if ($member['role'] !== 'driver') {
        throw new RuntimeException('Only members can change their parking bay type.', 403);
    }
    complete_expired_bookings();
    $lots = array_column(MyParkData::$records['lots'], null, 'id');
    foreach (MyParkData::$records['bookings'] as &$booking) {
        if ($booking['id'] !== $id || $booking['user_id'] !== $member['id']) continue;
        if ($booking['status'] !== 'active' || (booking_expiry($booking) ?? 0) <= time()) {
            throw new RuntimeException('Only active stays can change bay type.', 409);
        }
        if (parking_booking_bay_type($booking) === $bayType) {
            throw new RuntimeException('This stay already uses that bay type.', 409);
        }
        if (!isset(PARKING_BAY_TYPES[$bayType])) {
            throw new RuntimeException('Choose a valid parking bay type.', 422);
        }
        if (parking_requires_new_booking($booking, $bayType)) {
            throw new RuntimeException(PARKING_PAID_NEW_BOOKING, 409);
        }
        $lot = $lots[$booking['lot_id']] ?? null;
        if ($lot === null) throw new RuntimeException('Parking location unavailable.', 409);
        $numbered = parking_spaces_layout($lot) !== null;
        $error = parking_bay_error($member, $lot, $bayType, !$numbered);
        if ($error !== null) throw new RuntimeException($error, $error === OKU_APPROVAL_REQUIRED ? 403 : 422);
        if ($numbered) {
            $now = time();
            $period = ['start' => $now, 'end' => booking_expiry($booking)];
            $spaceId = parking_spaces_select($lot, MyParkData::$records['bookings'], $bayType, $member['id'], null, $now, $id, $period);
            $booking['slot'] = $booking['space_id'] = $spaceId;
            parking_spaces_release(MyParkData::$records['lots'], $member['id'], $lot['id'], $spaceId);
        }

        // The location, original start, remaining time and fee stay the same.
        $booking['booked_bay_type'] ??= parking_booked_bay_type($booking);
        $booking['bay_type'] = $bayType;
        MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
        return;
    }
    unset($booking);
    throw new RuntimeException('Booking not found.', 404);
}
