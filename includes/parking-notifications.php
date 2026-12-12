<?php

const PARKING_REMINDER_SECONDS = 300;
const PARKING_ALERT_RADIUS_METERS = 150;

function parking_add_notice(int $userId, array $notice): void {
    $id = bin2hex(random_bytes(12));
    $items = MyParkData::$records['parking_notifications'][$userId] ?? [];
    $items[$id] = $notice + ['id' => $id, 'created_at' => time(), 'read' => false];
    MyParkData::$records['parking_notifications'][$userId] = array_slice($items, -60, null, true);
}

function parking_notification_items(array $account): array {
    $userId = $account['id'];
    $now = time();
    foreach (MyParkData::$records['bookings'] as &$booking) {
        if ($booking['user_id'] !== $userId || $booking['status'] !== 'active') continue;
        $expiry = booking_expiry($booking);
        if ($expiry === null || $expiry <= $now || $expiry - $now > PARKING_REMINDER_SECONDS ||
            ($booking['reminded_for_expiry'] ?? null) === $expiry) continue;

        parking_add_notice($userId, [
            'type' => 'ending', 'location' => $booking['lot'], 'plate' => $booking['plate'],
            'booking_id' => $booking['id'], 'expires_at' => $expiry,
        ]);
        $booking['reminded_for_expiry'] = $expiry;
    }
    unset($booking);

    $items = MyParkData::$records['parking_notifications'][$userId] ?? [];
    if ($account['role'] !== 'driver') {
        $items = array_filter($items, static fn(array $notice): bool => $notice['type'] !== 'zone');
    }
    if (!in_array($account['role'], ['admin', 'superadmin'], true)) {
        $items = array_filter($items, static fn(array $notice): bool => $notice['type'] !== 'support_feedback');
    }
    return array_reverse($items, true);
}

function parking_alert_zones(): array {
    $zones = [];
    foreach (bookable_parking_locations() as $lot) {
        $id = (int)$lot['id'];
        $lat = filter_var($lot['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($lot['lng'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180 || ($lat == 0 && $lng == 0)) continue;
        $bayType = parking_lot_zone($lot);
        $paidCapacity = parking_bay_counts($lot, [])[$bayType]['capacity'];
        if ($paidCapacity === null || $paidCapacity <= 0 || parking_fee(0.5, $bayType, $id) <= 0) continue;
        $zones[$id] = ['id' => $id, 'name' => $lot['name'], 'lat' => $lat, 'lng' => $lng, 'radius' => PARKING_ALERT_RADIUS_METERS];
    }
    return $zones;
}

function parking_arrival_coverage(int $userId, array $lot, int $now): ?string {
    foreach (MyParkData::$records['bookings'] as $booking) {
        if (($booking['user_id'] ?? null) === $userId && ($booking['lot_id'] ?? null) === $lot['id']
            && empty($booking['refunded_at']) && parking_booking_is_live($booking, $now)) {
            return $booking['plate'];
        }
    }

    require_once __DIR__ . '/parking-pass.php';
    foreach (parking_pass_member_terms($userId) as $pass) {
        if (parking_pass_coverage($userId, $pass['plate'], $now, $lot['id'], parking_lot_zone($lot))) {
            return $pass['plate'];
        }
    }
    return null;
}

function parking_arrival_status(int $userId, array $lot, int $now, array $holidays): string {
    if (isset($holidays[date('Y-m-d', $now)])) return 'free';
    return parking_arrival_coverage($userId, $lot, $now) === null ? 'payment_needed' : 'covered';
}

function parking_zone_notice(int $userId, array $lot, int $now): string {
    $status = parking_arrival_status($userId, $lot, $now, parking_upcoming_holidays($now));
    if ($status !== 'payment_needed') return $status;

    $zoneId = $lot['id'];
    // A reload or concurrent tab should not create repeated alerts for the same location.
    if ($now - (MyParkData::$records['parking_zone_notice_at'][$userId][$zoneId] ?? 0) < 600) return 'reminded';

    parking_add_notice($userId, ['type' => 'zone', 'location' => $lot['name'], 'lot_id' => $zoneId, 'arrival' => true]);
    MyParkData::$records['parking_zone_notice_at'][$userId][$zoneId] = $now;
    return 'reminded';
}

function parking_payment_notice(int $userId, int $amountCents, ?string $location = null): void {
    parking_add_notice($userId, [
        'type' => 'payment', 'amount_cents' => $amountCents, 'location' => $location,
    ]);
}

function wallet_topup_success(int $userId, int $amountCents): void {
    $notice = ['type' => 'payment', 'amount_cents' => $amountCents];
    parking_add_notice($userId, $notice);
    flash(['type' => 'success', 'message' => parking_notice_message($notice)]);
}

function parking_notice_title(array $notice): string {
    return t(match ($notice['type']) {
        'account_restored' => 'Account access restored',
        'ending' => 'Parking ends soon',
        'cancelled' => 'Parking cancelled',
        'zone' => !empty($notice['arrival']) ? 'Parking arrival reminder' : 'Paid parking nearby',
        'payment' => 'Payment successful',
        'support_feedback' => ($notice['support_kind'] ?? '') === 'review' ? 'New customer review' : 'New support message',
    });
}

function parking_notice_message(array $notice): string {
    return match ($notice['type']) {
        'support_feedback' => t(($notice['support_kind'] ?? '') === 'review'
            ? 'A member submitted a review. Open Review to read it.'
            : 'A member submitted a support message.'),
        'account_restored' => t('Your MyPark account can use parking services normally again.'),
        'ending' => t('Parking for {plate} at {location} ends at {time} MYT.', [
            'plate' => $notice['plate'], 'location' => $notice['location'], 'time' => date('H:i', $notice['expires_at']),
        ]),
        'cancelled' => t('Parking for {plate} at {location} was cancelled.', [
            'plate' => $notice['plate'], 'location' => $notice['location'],
        ]),
        'zone' => t(match (true) {
            empty($notice['arrival']) => 'You are near {location}. See parking rates and availability.',
            isset($notice['covered_plate']) => 'Did you park at {location}? MyPark found parking coverage for {plate}.',
            default => 'You are near {location}. If you parked here, start a parking session and pay in MyPark.',
        }, ['location' => $notice['location'], 'plate' => $notice['covered_plate'] ?? '']),
        'payment' => t(match (true) {
            isset($notice['location']) => 'You paid RM {amount} for parking at {location}.',
            isset($notice['compound']) => 'You paid RM {amount} for compound {number}.',
            default => 'RM {amount} was added to your wallet.',
        }, [
            'amount' => number_format($notice['amount_cents'] / 100, 2),
            'location' => $notice['location'] ?? '', 'number' => $notice['compound'] ?? '',
        ]),
    };
}

function parking_notice_list(array $items, bool $showLinks = false): string {
    $portal = (me()['role'] ?? '') === 'superadmin' ? 'superadmin' : 'admin';
    ob_start();
    if (!$items): ?>
      <p class="notification-empty"><?= te('No notifications yet.') ?></p>
    <?php else: ?>
      <ul class="notification-items">
        <?php foreach ($items as $notice): ?>
          <li class="notification-item" data-notice="<?= e($notice['id']) ?>" <?= $notice['read'] ? '' : 'data-unread' ?>>
            <div class="notification-item__heading">
              <strong><?= e(parking_notice_title($notice)) ?></strong>
              <time datetime="<?= e(date(DATE_ATOM, $notice['created_at'])) ?>"><?= e(date('j M, H:i', $notice['created_at'])) ?> MYT</time>
            </div>
            <p><?= e(parking_notice_message($notice)) ?></p>
            <?php if ($showLinks || $notice['type'] === 'support_feedback' || !empty($notice['arrival'])):
                [$url, $label] = match ($notice['type']) {
                    'support_feedback' => ($notice['support_kind'] ?? '') === 'review'
                        ? [$portal . '/review.php', 'Open Review']
                        : [$portal . '/review.php?view=messages', 'Support messages'],
                    'account_restored' => ['pages/parking/dashboard.php', 'Dashboard'],
                    'ending', 'cancelled' => ['pages/payments/receipts.php?type=parking#parking-sessions', 'View parking sessions'],
                    'zone' => ['pages/parking/parking-details.php?lot_id=' . $notice['lot_id'], 'View parking details'],
                    'payment' => match (true) {
                        isset($notice['location']) => ['pages/payments/receipts.php?type=parking', 'View parking receipts'],
                        isset($notice['compound']) => ['pages/payments/receipts.php?type=compound', 'View compound receipts'],
                        default => ['pages/payments/receipts.php?type=topup', 'View wallet top-up receipts'],
                    },
                };
            ?>
              <a class="btn btn-secondary" href="<?= e($url) ?>"><?= te($label) ?></a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif;
    return ob_get_clean();
}
