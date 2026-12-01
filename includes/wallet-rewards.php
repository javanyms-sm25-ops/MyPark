<?php

const WALLET_REWARD_POINTS = 100;
const WALLET_REWARD_CENTS = 1000;

/** Use settled wallet entries as the source of truth, including past top-ups. */
function wallet_reward_status(array $wallet): array {
    $topupCents = $redeemedPoints = 0;
    foreach ($wallet['transactions'] ?? [] as $entry) {
        $type = $entry['type'] ?? 'topup';
        $status = $entry['status'] ?? '';
        if ($type === 'topup' && $status === 'paid') {
            $topupCents += (int) round($entry['amount'] * 100);
        } elseif ($type === 'reward' && $status === 'credited') {
            $redeemedPoints += $entry['points_spent'];
        }
    }
    $available = max(0, intdiv($topupCents, 100) - $redeemedPoints);
    return ['available' => $available, 'redeemed' => $redeemedPoints, 'needed' => max(0, WALLET_REWARD_POINTS - $available)];
}

function redeem_wallet_reward(string $expectedRedeemed): void {
    // The workspace transaction holds the lock across this check and the ledger update.
    $wallet =& wallet();
    $reward = wallet_reward_status($wallet);
    if ($expectedRedeemed !== (string)$reward['redeemed']) {
        throw new RuntimeException('Your points have changed. Review your rewards and try again.', 409);
    }
    if ($reward['needed'] > 0) {
        throw new RuntimeException('You need 100 points to claim this reward.', 422);
    }

    $wallet['balance'] = ((int) round($wallet['balance'] * 100) + WALLET_REWARD_CENTS) / 100;
    $wallet['transactions'][] = [
        'type' => 'reward',
        'status' => 'credited',
        'amount' => WALLET_REWARD_CENTS / 100,
        'points_spent' => WALLET_REWARD_POINTS,
        'created_at' => date('Y-m-d H:i'),
    ];
}
