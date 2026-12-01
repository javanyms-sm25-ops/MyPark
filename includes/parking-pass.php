<?php

require_once __DIR__ . '/vehicles.php';
require_once __DIR__ . '/wallet-pin.php';

const PARKING_PASS_DAYS = 30;
const PARKING_PASS_REVIEW_SECONDS = 600;
const PARKING_PASS_STATUSES = ['active' => 'Active', 'upcoming' => 'Upcoming', 'expired' => 'Expired'];
const PARKING_PASS_REVIEW_CHANGED = 'The pass price, vehicle or renewal dates changed. Review your purchase again.';

function parking_pass_plan(): array {
    return MyParkData::$records['parking_pass_plan']['current'] ?? ['price_cents' => 20000, 'on_sale' => true];
}

function parking_pass_time(int $time): string {
    return date('d M Y, H:i', $time) . ' MYT';
}

function parking_pass_status(array $pass, int $now): string {
    return match (true) {
        $pass['starts_at'] > $now => 'upcoming',
        $pass['ends_at'] <= $now => 'expired',
        default => 'active',
    };
}

function parking_pass_pending_review(int $userId, int $now): ?array {
    $review = $_SESSION['parking_pass_reviews'][$userId] ?? null;
    return $review && $review['expires_at'] > $now ? $review : null;
}

function parking_pass_member_terms(int $userId): array {
    $passes = array_filter(MyParkData::$records['parking_passes'] ?? [], static fn(array $pass): bool => $pass['user_id'] === $userId);
    uasort($passes, static fn(array $a, array $b): int => $b['ends_at'] <=> $a['ends_at']);
    return $passes;
}

/** The current term and at most one prepaid renewal cover a continuous period for the same plate. */
function parking_pass_coverage(int $userId, string $plate, int $now): ?array {
    $terms = parking_pass_member_terms($userId);
    $coverage = null;
    foreach ($terms as $pass) {
        if (vehicle_plate_key($pass['plate']) !== vehicle_plate_key($plate)) continue;
        if (parking_pass_status($pass, $now) === 'active') {
            $coverage = ['pass_id' => $pass['id'], 'ends_at' => $pass['ends_at']];
            break;
        }
    }
    if ($coverage === null) return null;
    foreach ($terms as $pass) {
        if ($pass['starts_at'] === $coverage['ends_at'] && vehicle_plate_key($pass['plate']) === vehicle_plate_key($plate)) {
            $coverage['ends_at'] = $pass['ends_at'];
            break;
        }
    }
    return $coverage;
}

/** Rebuilt on confirmation under the workspace lock. The customer reviews the plate, price and renewal boundary. */
function parking_pass_quote(array $actor, string $vehicleId, int $now): array {
    if (!can_use_customer_wallet($actor) || $actor['id'] !== (me()['id'] ?? null)) {
        throw new RuntimeException(CUSTOMER_WALLET_REQUIRED, 403);
    }
    $plan = parking_pass_plan();
    if (!$plan['on_sale']) throw new RuntimeException('Pass purchases and renewals are paused.', 409);
    $vehicle = saved_vehicles($actor['id'])[$vehicleId] ?? null;
    if ($vehicle === null) throw new RuntimeException('Choose one of your saved vehicles.', 422);

    $terms = parking_pass_member_terms($actor['id']);
    $latest = reset($terms) ?: null;
    if ($latest && $latest['starts_at'] > $now) throw new RuntimeException('Your next 30-day pass is already paid for.', 409);
    $continues = $latest && $latest['ends_at'] > $now;
    if ($continues && vehicle_plate_key($vehicle['plate']) !== vehicle_plate_key($latest['plate'])) {
        throw new RuntimeException('Renew for the same vehicle. You can choose another vehicle after your pass expires.', 422);
    }

    return [
        'user_id' => $actor['id'], 'vehicle_id' => $vehicleId, 'plate' => $vehicle['plate'],
        'price_cents' => $plan['price_cents'], 'renewal_at' => $continues ? $latest['ends_at'] : null,
        'previous_id' => $latest['id'] ?? null,
    ];
}

function parking_pass_purchase(array $actor, array $review, string $pin): array {
    $now = time();
    $quote = parking_pass_quote($actor, $review['vehicle_id'], $now);
    if ($quote !== $review['quote']) throw new RuntimeException(PARKING_PASS_REVIEW_CHANGED, 409);

    $wallet =& wallet();
    $balance = (int)round($wallet['balance'] * 100);
    if ($quote['price_cents'] > $balance) throw new RuntimeException('Your wallet balance is too low. Top up and review the pass again.', 409);
    wallet_pin_verify($wallet, $pin);

    $id = 'MP-' . strtoupper(bin2hex(random_bytes(8)));
    $start = $quote['renewal_at'] ?? $now;
    $pass = [
        'id' => $id, 'user_id' => $actor['id'], 'plate' => $quote['plate'], 'price_cents' => $quote['price_cents'],
        'purchased_at' => $now, 'starts_at' => $start, 'ends_at' => $start + PARKING_PASS_DAYS * 86400,
    ];
    MyParkData::$records['parking_passes'][$id] = $pass;
    $wallet['balance'] = ($balance - $pass['price_cents']) / 100;
    $wallet['transactions'][] = [
        'type' => 'parking_pass', 'amount' => $pass['price_cents'] / 100, 'status' => 'paid',
        'created_at' => date('Y-m-d H:i', $now), 'reference' => $id, 'plate' => $pass['plate'],
        'starts_at' => $start, 'ends_at' => $pass['ends_at'],
    ];
    return $pass;
}

function parking_pass_save_plan(array $actor, array $form): void {
    if (($actor['role'] ?? null) !== 'superadmin') throw new RuntimeException('Only Super Admin can change the pass plan.', 403);
    $price = $form['price'] ?? '';
    if (!preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,2})?\z/', $price)) {
        throw new RuntimeException('Enter a pass price from RM 1.00 to RM 500.00.', 422);
    }
    $cents = (int)round((float)$price * 100);
    if ($cents < 100 || $cents > 50000) throw new RuntimeException('Enter a pass price from RM 1.00 to RM 500.00.', 422);

    $sale = $form['on_sale'] ?? '';
    if (!in_array($sale, ['1', '0'], true)) throw new RuntimeException('Select a valid sales status.', 422);
    $current = parking_pass_plan();
    if (($form['revision'] ?? '') !== (string)($current['revision'] ?? 0)) {
        throw new RuntimeException('The plan was updated by another supervisor. Review the current settings.', 409);
    }
    MyParkData::$records['parking_pass_plan']['current'] = [
        'price_cents' => $cents, 'on_sale' => $sale === '1',
        'revision' => ($current['revision'] ?? 0) + 1, 'updated_at' => time(), 'updated_by' => $actor['id'],
    ];
}
