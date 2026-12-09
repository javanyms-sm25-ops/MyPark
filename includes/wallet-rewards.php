<?php

require_once __DIR__ . '/member-birthday-rewards.php';

const WALLET_REWARD_POINTS = 100;
const WALLET_REWARD_CENTS = 1000;

/** Use settled wallet entries as the source of truth, including past top-ups. */
function legacy_wallet_rewards(array $wallet, bool $withHistory = false): array {
    $topupCents = $redeemedPoints = 0;
    $history = [];
    foreach ($wallet['transactions'] ?? [] as $entry) {
        $type = $entry['type'] ?? 'topup';
        $status = $entry['status'] ?? '';
        $cents = (int)round(($entry['amount'] ?? 0) * 100);
        if ($type === 'topup' && $status === 'paid' && empty($entry['parking_rewards_program'])) {
            $before = intdiv($topupCents, 100);
            $topupCents += $cents;
            $change = intdiv($topupCents, 100) - $before;
        } elseif ($type === 'reward' && $status === 'credited' && empty($entry['reward_pool'])) {
            $pointsSpent = (int)($entry['points_spent'] ?? 0);
            $redeemedPoints += $pointsSpent;
            $change = -$pointsSpent;
        } else {
            continue;
        }
        if (!$withHistory) continue;
        $history[] = ['type' => $type, 'created_at' => (string)($entry['created_at'] ?? ''),
            'amount_cents' => $cents, 'change' => $change,
            'reward_kind' => $type === 'reward' ? 'wallet_credit' : null,
            'balance' => max(0, intdiv($topupCents, 100) - $redeemedPoints)];
    }
    $earned = intdiv($topupCents, 100);
    $available = max(0, $earned - $redeemedPoints);
    $summary = ['available' => $available, 'earned' => $earned, 'redeemed' => $redeemedPoints,
        'needed' => max(0, WALLET_REWARD_POINTS - $available)];
    return $withHistory ? $summary + ['history' => array_reverse($history)] : $summary;
}

require_once __DIR__.'/business-incentives.php';

function wallet_reward_status(array $wallet,bool $withHistory=false): array {
    $legacy=legacy_wallet_rewards($wallet,$withHistory);
    $pools=[];
    if ($legacy['earned'] || !business_available()) $pools['legacy']=['threshold'=>100,'credit'=>1000,'balance'=>$legacy['available']];
    $rule=business_value('rewards');
    $current=$rule['threshold'].'-'.$rule['credit'];
    if (business_available()) $pools[$current]=['threshold'=>$rule['threshold'],'credit'=>$rule['credit'],'balance'=>0];
    $events=$legacy['history'] ?? [];
    $earned=$legacy['earned'];
    $redeemed=$legacy['redeemed'];
    foreach ($wallet['point_events'] ?? [] as $event) {
        $key=$event['pool'];
        $pools[$key] ??= ['threshold'=>$event['threshold'],'credit'=>$event['credit'],'balance'=>0];
        $pools[$key]['balance']+=$event['change'];
        if ($event['type']==='redeem') $redeemed-=$event['change'];
        else $earned+=$event['change'];
        if ($withHistory) $events[]=$event+['balance'=>max(0,$earned-$redeemed),
            'reward_kind'=>$event['type']==='redeem' ? ($key==='legacy' ? 'wallet_credit' : 'parking_credit') : null];
    }
    if ($withHistory) usort($events,static fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
    $available=array_sum(array_map(static fn(array $pool): int => max(0,$pool['balance']),$pools));
    $needed=PHP_INT_MAX;
    foreach ($pools as $pool) $needed=min($needed,max(0,$pool['threshold']-min($available,$pool['balance'])));
    $claims = [];
    if ($withHistory) {
        $claims = array_merge(array_values(array_filter($events, static fn(array $event): bool =>
            in_array($event['type'], ['reward', 'redeem'], true))), array_values($wallet['birthday_claims'] ?? []));
        $now = time();
        foreach ($claims as &$claim) {
            if (!isset($claim['reward_credit_id'], $wallet['expiring_reward_credits'][$claim['reward_credit_id']])) continue;
            $remaining = $wallet['expiring_reward_credits'][$claim['reward_credit_id']]['remaining'];
            $claim['remaining_cents'] = $remaining;
            $claim['credit_status'] = match (true) {
                $remaining === 0 => 'Used',
                $claim['expires_at'] <= $now => 'Expired',
                default => 'Available',
            };
        }
        unset($claim);
        usort($claims, static fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
    }
    return compact('claims','available','earned','redeemed','needed','pools')+['history'=>$events];
}

function redeem_wallet_reward(string $expectedRedeemed,string $poolKey='legacy'): void {
    require_new_parking_access(me()['id']);
    $wallet=&wallet();
    $status=wallet_reward_status($wallet);
    if ((string)$status['redeemed']!==$expectedRedeemed) throw new RuntimeException('Your points changed. Refresh your rewards.',409);
    $pool=$status['pools'][$poolKey] ?? null;
    if (!$pool || min($status['available'],$pool['balance'])<$pool['threshold']) throw new RuntimeException('You need more points for this reward.',422);
    $legacy=$poolKey==='legacy';
    $now = time();
    $credit = [];
    if ($legacy) {
        $wallet['balance'] = ((int)round($wallet['balance'] * 100) + $pool['credit']) / 100;
    } else {
        $credit = reward_credit_issue($wallet, $pool['credit'], $now, PARKING_REWARD_USE_DAYS);
    }
    $at = date('Y-m-d H:i', $now);
    $wallet['transactions'][]=['type'=>'reward','status'=>'credited','amount'=>$pool['credit']/100,'points_spent'=>$pool['threshold'],
        'reward_pool'=>$poolKey,'created_at'=>$at];
    $wallet['point_events'][]=['type'=>'redeem','change'=>-$pool['threshold'],'pool'=>$poolKey,'threshold'=>$pool['threshold'],
        'credit'=>$pool['credit'],'reward_kind'=>$legacy?'wallet_credit':'parking_credit','amount_cents'=>$pool['credit'],'created_at'=>$at] + $credit;
}
