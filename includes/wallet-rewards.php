<?php

const WALLET_REWARD_POINTS = 100;
const WALLET_REWARD_CENTS = 1000;

/** Use settled wallet entries as the source of truth, including past top-ups. */
function wallet_reward_status(array $wallet, bool $withHistory = false): array {
    $topupCents = $redeemedPoints = 0;
    $history = [];
    foreach ($wallet['transactions'] ?? [] as $entry) {
        $type = $entry['type'] ?? 'topup';
        $status = $entry['status'] ?? '';
        $cents = (int)round(($entry['amount'] ?? 0) * 100);
        if ($type === 'topup' && $status === 'paid') {
            $before = intdiv($topupCents, 100);
            $topupCents += $cents;
            $change = intdiv($topupCents, 100) - $before;
        } elseif ($type === 'reward' && $status === 'credited') {
            $pointsSpent = (int)($entry['points_spent'] ?? 0);
            $redeemedPoints += $pointsSpent;
            $change = -$pointsSpent;
        } else {
            continue;
        }
        if (!$withHistory) continue;
        $history[] = ['type' => $type, 'created_at' => (string)($entry['created_at'] ?? ''),
            'amount_cents' => $cents, 'change' => $change,
            'balance' => max(0, intdiv($topupCents, 100) - $redeemedPoints)];
    }
    $earned = intdiv($topupCents, 100);
    $available = max(0, $earned - $redeemedPoints);
    $summary = ['available' => $available, 'earned' => $earned, 'redeemed' => $redeemedPoints,
        'needed' => max(0, WALLET_REWARD_POINTS - $available)];
    return $withHistory ? $summary + ['history' => array_reverse($history)] : $summary;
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
