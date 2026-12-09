<?php

require_once __DIR__ . '/vehicles.php';
require_once __DIR__ . '/wallet-pin.php';

const PARKING_PASS_DAYS = 30;
const PARKING_PASS_REVIEW_SECONDS = 600;
const PARKING_PASS_STATUSES = ['active' => 'Active', 'upcoming' => 'Upcoming', 'expired' => 'Expired'];
const PARKING_PASS_REVIEW_CHANGED = 'The pass price, vehicle or renewal dates changed. Review your purchase again.';

function parking_pass_plan(): array {
    $plan=business_value('pass');
    if (!business_available()) {
        $legacy=MyParkData::$records['parking_pass_plan']['current'] ?? ['price_cents'=>20000,'on_sale'=>true];
        $plan['standard']=$legacy['price_cents'];
        $plan['enabled']=(int)$legacy['on_sale'];
        $plan['offer']=0;
    }
    return $plan+['price_cents'=>$plan['standard'],'on_sale'=>(bool)$plan['enabled']];
}

function parking_pass_offer(array $plan,int $user,int $now): array {
    $discount=$plan['standard']-$plan['intro'];
    $eligible=$plan['offer'] && $discount>0 && !parking_pass_member_terms($user) && business_period($plan,$now)
        && business_usage($now)['monthly']+$discount<=business_value('budget')['monthly'];
    return ['price_cents'=>$eligible?$plan['intro']:$plan['standard'],'promo_cost'=>$eligible?$discount:0];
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
function parking_pass_coverage(int $userId, string $plate, int $now,int $lot=0,string $zone="regular"): ?array {
    $terms = parking_pass_member_terms($userId);
    $coverage = null;
    foreach ($terms as $pass) {
        if ($lot && isset($pass["terms"]) && !business_participates($pass["terms"],$lot,$zone)) continue;
        if (vehicle_plate_key($pass['plate']) !== vehicle_plate_key($plate)) continue;
        if (parking_pass_status($pass, $now) === 'active') {
            $coverage = ['pass_id' => $pass['id'], 'ends_at' => $pass['ends_at']];
            break;
        }
    }
    if ($coverage === null) return null;
    foreach ($terms as $pass) {
        if ($lot && isset($pass["terms"]) && !business_participates($pass["terms"],$lot,$zone)) continue;
        if ($pass['starts_at'] === $coverage['ends_at'] && vehicle_plate_key($pass['plate']) === vehicle_plate_key($plate)) {
            $coverage['ends_at'] = $pass['ends_at'];
            break;
        }
    }
    return $coverage;
}

/** Rebuilt on confirmation under the workspace lock. The customer reviews the plate, price and renewal boundary. */
function parking_pass_quote(array $actor, string $vehicleId, int $now): array {
    require_new_parking_access($actor['id']);
    if (!can_use_customer_wallet($actor) || $actor['id'] !== (me()['id'] ?? null)) {
        throw new RuntimeException(CUSTOMER_WALLET_REQUIRED, 403);
    }
    $plan = parking_pass_plan();
    if (!$plan['on_sale']) throw new RuntimeException('Pass purchases and renewals are paused.', 409);
    $vehicle = saved_vehicles($actor['id'])[$vehicleId] ?? null;
    if ($vehicle === null) throw new RuntimeException('Choose one of your saved vehicles.', 422);

    $terms = parking_pass_member_terms($actor['id']);
    $latest = reset($terms) ?: null;
    if ($latest && $latest['starts_at'] > $now) throw new RuntimeException('Your next pass is already paid for.', 409);
    $continues = $latest && $latest['ends_at'] > $now;
    if ($continues && vehicle_plate_key($vehicle['plate']) !== vehicle_plate_key($latest['plate'])) {
        throw new RuntimeException('Renew for the same vehicle. You can choose another vehicle after your pass expires.', 422);
    }

    return parking_pass_offer($plan,$actor['id'],$now) + [
        'terms'=>$plan, 'user_id' => $actor['id'], 'vehicle_id' => $vehicleId, 'plate' => $vehicle['plate'],
        'renewal_at' => $continues ? $latest['ends_at'] : null,
        'previous_id' => $latest['id'] ?? null,
    ];
}

function parking_pass_purchase(array $actor, array $review, string $pin): array {
    require_new_parking_access($actor['id']);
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
        'terms'=>$quote['terms'], 'promo_cost'=>$quote['promo_cost'], 'renewal_of'=>$quote['previous_id'],
        'purchased_at' => $now, 'starts_at' => $start, 'ends_at' => $start + $quote['terms']['days'] * 86400,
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
