<?php

const PARKING_CANCEL_REASONS = ['Wrong parking location', 'Incorrect booking details', 'Plans changed', 'Other'];

function parking_refund_amounts(array $booking): ?array {
    if (isset($booking['refunded_at']) || !empty($booking['refunded_cents'])) return null;
    $wallet = MyParkData::$records['wallets'][$booking['user_id']] ?? null;
    if ($wallet === null) return null;
    $cash = (int)($booking['paid_amount_cents'] ?? 0);
    $incentive = $booking['incentive'] ?? null;
    if ($incentive === null && $cash > 0) {
        // On legacy records, confirm the charge actually came from this wallet.
        $walletCharge = 0;
        foreach ($wallet['transactions'] ?? [] as $transaction) {
            if (($transaction['type'] ?? '') === 'parking' && ($transaction['status'] ?? '') === 'paid'
                && (int)($transaction['booking_id'] ?? 0) === $booking['id']) {
                $walletCharge += (int)round($transaction['amount'] * 100);
            }
        }
        if ($walletCharge !== $cash) return null;
    }

    $reward = (int)($incentive['parking_credit'] ?? 0);
    return $cash > 0 || $reward > 0 ? ['cash' => $cash, 'reward' => $reward] : null;
}

function parking_credit_refund(array &$booking, string $reason, int $now, ?int $approvedBy = null): bool {
    $amounts = parking_refund_amounts($booking);
    if ($amounts === null) return false;
    $wallet =& MyParkData::$records['wallets'][$booking['user_id']];
    $wallet['balance'] = ((int)round($wallet['balance'] * 100) + $amounts['cash']) / 100;
    if ($amounts['reward'] > 0) reward_credit_apply($wallet, $booking['incentive'], refund: true);
    $booking['refunded_at'] = $now;
    $booking['refunded_cents'] = $amounts['cash'];
    $booking['refunded_reward_cents'] = $amounts['reward'];
    $booking['refund_reason'] = $reason;
    $booking['refund_source'] = $approvedBy === null ? 'customer_cancel' : 'manual';
    if ($approvedBy !== null) $booking['refunded_by'] = $approvedBy;
    $wallet['transactions'][] = [
        'type' => 'parking_refund', 'status' => 'credited', 'amount' => $amounts['cash'] / 100,
        'booking_id' => $booking['id'], 'parking_credit_cents' => $amounts['reward'],
        'legacy_credit' => $booking['incentive']['legacy_credit'] ?? 0,
        'created_at' => date('Y-m-d H:i:s', $now), 'reference' => 'REF-' . $booking['id'],
    ];
    business_reverse_reward($booking, $wallet);
    return true;
}
