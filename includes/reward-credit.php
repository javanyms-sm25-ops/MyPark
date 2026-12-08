<?php

const BIRTHDAY_REWARD_USE_DAYS = 30;
const PARKING_REWARD_USE_DAYS = 90;

function reward_credit_expiry(int $now, int $days): int {
    return (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))
        ->modify('+' . $days . ' days')->getTimestamp();
}

function reward_credit_deadline(int $expires): string {
    return (new DateTimeImmutable('@' . $expires))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))
        ->format('j M Y, H:i') . ' MYT';
}

function reward_credit_issue(array &$wallet, int $amount, int $now, int $days): array {
    $id = bin2hex(random_bytes(16));
    $expires = reward_credit_expiry($now, $days);
    $wallet['expiring_reward_credits'][$id] = ['remaining' => $amount, 'expires_at' => $expires];
    return ['reward_credit_id' => $id, 'expires_at' => $expires];
}

function reward_credit_available(array $wallet, int $at): int {
    $balance = max(0, (int)($wallet['parking_credit_cents'] ?? 0));
    foreach ($wallet['expiring_reward_credits'] ?? [] as $credit) {
        if ($credit['expires_at'] > $at) $balance += $credit['remaining'];
    }
    return $balance;
}

function reward_credit_next_expiry(array $wallet, int $now): ?int {
    $next = null;
    foreach ($wallet['expiring_reward_credits'] ?? [] as $credit) {
        $expires = $credit['expires_at'];
        if ($credit['remaining'] > 0 && $expires > $now && ($next === null || $expires < $next)) {
            $next = $expires;
        }
    }
    return $next;
}

/** Spend the soonest-expiring rewards first, then older parking credit. */
function reward_credit_allocate(array $wallet, int $amount, int $at): array {
    $credits = $wallet['expiring_reward_credits'] ?? [];
    uasort($credits, static fn(array $a, array $b): int => $a['expires_at'] <=> $b['expires_at']);
    $allocations = [];
    foreach ($credits as $id => $credit) {
        if ($amount === 0) break;
        if ($credit['expires_at'] <= $at || $credit['remaining'] === 0) continue;
        $allocated = min($amount, $credit['remaining']);
        $allocations[$id] = $allocated;
        $amount -= $allocated;
    }
    return $allocations;
}

/** Checkout and refunds use the same allocation, keeping each reward's original deadline. */
function reward_credit_apply(array &$wallet, array $incentive, bool $refund = false): void {
    $allocations = $incentive['reward_credit_allocations'] ?? [];
    $sign = $refund ? 1 : -1;
    $legacy = $incentive['parking_credit'] - array_sum($allocations);
    if ($legacy !== 0) {
        $wallet['parking_credit_cents'] = ($wallet['parking_credit_cents'] ?? 0) + $sign * $legacy;
    }
    foreach ($allocations as $id => $amount) {
        $wallet['expiring_reward_credits'][$id]['remaining'] += $sign * $amount;
    }
}
