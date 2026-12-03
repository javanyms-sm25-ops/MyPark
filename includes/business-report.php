<?php
function business_refund(int $id,array $actor,string $reason): void {
    if ($actor['role']!=='superadmin') business_reject('Only Super Admin can refund parking.',403);
    if (!trim($reason) || strlen($reason)>500) business_reject('Enter a refund reason.');
    foreach (MyParkData::$records['bookings'] as &$b) {
        if ($b['id']!==$id) continue;
        if (!isset($b['incentive']) || isset($b['refunded_at']) || !in_array($b['status'],['completed','cancelled'],true)) break;
        $w=&MyParkData::$records['wallets'][$b['user_id']];
        $cash=$b['paid_amount_cents']; $credit=$b['incentive']['parking_credit'];
        if (!$cash && !$credit) break;
        $w['balance']=((int)round($w['balance']*100)+$cash)/100;
        $w['parking_credit_cents']=($w['parking_credit_cents'] ?? 0)+$credit;
        $b['refunded_at']=time(); $b['refunded_cents']=$cash;
        $b['refunded_by']=$actor['id']; $b['refund_reason']=trim($reason);
        $w['transactions'][]=['type'=>'parking_refund','status'=>'credited','amount'=>$cash/100,'booking_id'=>$id,
            'parking_credit_cents'=>$credit,'legacy_credit'=>$b['incentive']['legacy_credit'],'created_at'=>date('Y-m-d H:i'),'reference'=>'REF-'.$id];
        business_reverse_reward($b,$w);
        return;
    }
    business_reject('This booking has no eligible payment to refund.',409);
}
function business_metrics(int $scope,int $now): array {
    $visits=[]; $paid=$refunds=$legacySpend=$live=$capacity=0;
    foreach (MyParkData::$records['bookings'] as $b) {
        if ($scope && $b['lot_id']!==$scope) continue;
        $paid+=$b['paid_amount_cents'] ?? 0; $refunds+=$b['refunded_cents'] ?? 0;
        if (empty($b['refunded_at'])) $legacySpend+=$b['incentive']['legacy_credit'] ?? 0;
        if (in_array($b['status'],['completed','active'],true)) $visits[$b['user_id']]=1+($visits[$b['user_id']] ?? 0);
        if (parking_booking_is_live($b,$now)) ++$live;
    }
    foreach (active_parking_locations() as $lot) if (!$scope || $lot['id']===$scope) $capacity+=($lot['capacity'] ?? 0)+($lot['oku_capacity'] ?? 0);
    $metrics=['Parking payments'=>business_money($paid),'Refunds'=>business_money($refunds),'Legacy reward credit spent'=>business_money($legacySpend),'Net parking payments'=>business_money($paid-$refunds-$legacySpend),
        'Repeat parking customers'=>count(array_filter($visits,static fn($n)=>$n>1)), 'Active booked bays / listed capacity'=>$live.' / '.$capacity];
    if ($scope) return $metrics;
    $passSales=$active=$expired=$renewals=$credit=$earned=$spent=$redemption=$walletBalances=$pointsLiability=0;
    foreach (MyParkData::$records['parking_passes'] ?? [] as $p) {
        $passSales+=$p['price_cents']; $active+=(int)($p['starts_at']<=$now && $p['ends_at']>$now); $expired+=(int)($p['ends_at']<=$now);
        $renewals+=(int)!empty($p['renewal_of']);
    }
    foreach (MyParkData::$records['wallets'] ?? [] as $w) {
        $r=wallet_reward_status($w); $earned+=$r['earned']; $spent+=$r['redeemed']; $credit+=$w['parking_credit_cents'] ?? 0;
        foreach ($r['pools'] as $pool) $pointsLiability+=intdiv(max(0,$pool['balance'])*$pool['credit']+$pool['threshold']-1,$pool['threshold']);
        $walletBalances+=(int)round($w['balance']*100);
        foreach ($w['transactions'] ?? [] as $tx) if (($tx['type'] ?? '')==='reward') $redemption+=(int)round($tx['amount']*100);
    }
    return $metrics+['Pass sales'=>business_money($passSales),'Active passes'=>$active,'Expired passes'=>$expired,
        'Recorded renewals'=>$renewals,'Net points issued'=>$earned,'Points redeemed'=>$spent,'Redeemed reward value'=>business_money($redemption),
        'Unspent parking credit'=>business_money($credit),'Estimated value of outstanding points'=>business_money($pointsLiability),
        'Wallet balances (including legacy credits)'=>business_money($walletBalances),
        'Promotion commitments this month'=>business_money(business_usage($now)['monthly']).' / '.business_money(business_value('budget')['monthly'])];
}
