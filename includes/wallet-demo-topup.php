<?php

require_once __DIR__ . '/paypal-checkout.php';

function wallet_demo_card_available(array $server): bool {
    foreach (['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_REAL_IP', 'HTTP_VIA'] as $proxyHeader) {
        if (isset($server[$proxyHeader])) return false;
    }
    return in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)
        && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?\z/i', $server['HTTP_HOST'] ?? '') === 1;
}

function wallet_credit_demo_card(mixed &$checkout, int $userId, string $nonce): void {
    if (!wallet_demo_card_available($_SERVER)) {
        throw new RuntimeException('Simulated card top-ups are only available on localhost.', 403);
    }
    if (!is_array($checkout) || ($checkout['user_id'] ?? null) !== $userId
        || !is_string($checkout['nonce'] ?? null) || !hash_equals($checkout['nonce'], $nonce)) {
        throw new RuntimeException('This checkout has changed. Refresh the page and review the amount.', 409);
    }
    if (!empty($checkout['order_id']) || (!empty($checkout['credited']) && empty($checkout['demo_card_reference']))) {
        throw new RuntimeException('Start a new top-up to switch from PayPal to a simulated card.', 409);
    }
    $cents = $checkout['cents'] ?? null;
    if (!is_int($cents) || $cents < PAYPAL_TOPUP_MIN_CENTS || $cents > PAYPAL_TOPUP_MAX_CENTS) {
        throw new RuntimeException('Select an amount in your wallet to start checkout.', 409);
    }

    $reference = 'SIM-CARD-' . $checkout['nonce'];
    // The workspace transaction serializes writes to the member's wallet.
    $wallet =& wallet();
    foreach ($wallet['transactions'] as $transaction) {
        if (in_array($transaction['method'] ?? null, ['simulated_card', 'demo_card'], true) && ($transaction['reference'] ?? null) === $reference) {
            $checkout['credited'] = true;
            $checkout['demo_card_reference'] = $reference;
            return;
        }
    }
    $wallet['balance'] = ((int) round($wallet['balance'] * 100) + $cents) / 100;
    $wallet['transactions'][] = [
        'type' => 'topup', 'parking_rewards_program' => business_available(), 'method' => 'simulated_card', 'amount' => $cents / 100,
        'created_at' => date('Y-m-d H:i'), 'status' => 'paid', 'reference' => $reference,
    ];
    $checkout['credited'] = true;
    $checkout['demo_card_reference'] = $reference;
    wallet_topup_success($userId, $cents);
}
