<?php
function business_refund(int $id, array $actor, string $reason): void {
    if ($actor['role'] !== 'superadmin') business_reject('Only Super Admin can refund parking.', 403);
    $reason = trim($reason);
    if ($reason === '' || strlen($reason) > 500) business_reject('Enter a refund reason.');
    foreach (MyParkData::$records['bookings'] as &$booking) {
        if ($booking['id'] !== $id || !in_array($booking['status'], ['completed', 'cancelled'], true)) continue;
        if (parking_credit_refund($booking, $reason, time(), $actor['id'])) {
            MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
            return;
        }
        break;
    }
    business_reject('This booking has no eligible payment to refund.', 409);
}
const BUSINESS_REPORT_PERIOD = 'All-time recorded activity. Promotion commitments are for the current month.';

function business_metrics(int $scope, int $now, ?callable $formatMoney = null): array {
    $formatMoney ??= 'business_money';
    $visits=[]; $paid=$refunds=$legacySpend=$live=$capacity=0;
    foreach (MyParkData::$records['bookings'] as $b) {
        if ($scope && $b['lot_id']!==$scope) continue;
        $paid+=$b['paid_amount_cents'] ?? 0; $refunds+=$b['refunded_cents'] ?? 0;
        if (empty($b['refunded_at'])) $legacySpend+=$b['incentive']['legacy_credit'] ?? 0;
        if (in_array($b['status'],['completed','active'],true)) $visits[$b['user_id']]=1+($visits[$b['user_id']] ?? 0);
        if (parking_booking_is_live($b,$now)) ++$live;
    }
    foreach (active_parking_locations() as $lot) if (!$scope || $lot['id']===$scope) $capacity+=($lot['capacity'] ?? 0)+($lot['oku_capacity'] ?? 0);
    $metrics=['Parking payments'=>$formatMoney($paid),'Refunds'=>$formatMoney($refunds),'Legacy reward credit spent'=>$formatMoney($legacySpend),'Net parking payments'=>$formatMoney($paid-$refunds-$legacySpend),
        'Repeat parking customers'=>count(array_filter($visits,static fn($n)=>$n>1)), 'Active booked bays / listed capacity'=>$live.' / '.$capacity];
    if ($scope) return $metrics;
    $passSales=$active=$expired=$renewals=$credit=$earned=$spent=$redemption=$walletBalances=$pointsLiability=0;
    foreach (MyParkData::$records['parking_passes'] ?? [] as $p) {
        $passSales+=$p['price_cents']; $active+=(int)($p['starts_at']<=$now && $p['ends_at']>$now); $expired+=(int)($p['ends_at']<=$now);
        $renewals+=(int)!empty($p['renewal_of']);
    }
    foreach (MyParkData::$records['wallets'] ?? [] as $w) {
        $r=wallet_reward_status($w); $earned+=$r['earned']; $spent+=$r['redeemed']; $credit += reward_credit_available($w, $now);
        foreach ($r['pools'] as $pool) $pointsLiability+=intdiv(max(0,$pool['balance'])*$pool['credit']+$pool['threshold']-1,$pool['threshold']);
        $walletBalances+=(int)round($w['balance']*100);
        foreach ($w['transactions'] ?? [] as $tx) if (($tx['type'] ?? '')==='reward') $redemption+=(int)round($tx['amount']*100);
    }
    return $metrics+['Pass sales'=>$formatMoney($passSales),'Active passes'=>$active,'Expired passes'=>$expired,
        'Recorded renewals'=>$renewals,'Net points issued'=>$earned,'Points redeemed'=>$spent,'Redeemed reward value'=>$formatMoney($redemption),
        'Unspent parking credit'=>$formatMoney($credit),'Estimated value of outstanding points'=>$formatMoney($pointsLiability),
        'Wallet balances (including legacy credits)'=>$formatMoney($walletBalances),
        'Promotion commitments this month'=>business_money(business_usage($now)['monthly']).' / '.business_money(business_value('budget')['monthly'])];
}
