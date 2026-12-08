<?php
require_once __DIR__.'/business-rules.php';
require_once __DIR__.'/reward-credit.php';

function business_point_cost(int $points,array $r): int {
    return intdiv($points*$r['credit']+$r['threshold']-1,$r['threshold']);
}

// Apply at most one campaign. Discount takes priority, then the highest funded points bonus.
function business_incentive(int $user,int $location,int $start,int $fee,int $now,array $wallet): array {
    $r=business_value('rewards');
    if (!business_available()) $r['enabled']=0;
    $time=date('H:i',$start);
    $creditAt = max($now, $start);
    $balance = reward_credit_available($wallet, $creditAt);
    $legacy=business_legacy_credit($wallet);
    $funds=max(0,business_value('budget')['monthly']-business_usage($now)['monthly']);
    $best=['discount'=>0,'multiple'=>1,'campaign'=>null,'campaign_cost'=>0,'cost'=>0];
    if ($fee>0) {
        if ($r['enabled'] && $time >= $r['from_time'] && $time < $r['until_time']) {
            $extra=intdiv(max(0,$fee-$balance-$legacy)*$r['rate'],100)*($r['multiplier']-1);
            $cost=business_point_cost($extra,$r);
            if ($extra && $cost <= $funds) { $best['multiple']=$r['multiplier']; $best['cost']=$cost; }
        }
        foreach (business_campaigns($now) as $id=>$row) {
            $c=$row['new_value'];
            if (($row['scope_id'] && $location!==$row['scope_id']) || ($c['locations'] && !in_array($location,$c['locations'],true))
                || !business_period($c,$start) || $time<$c['from_time'] || $time>$c['until_time']) continue;
            $usage=business_usage($now,$id,$user);
            if ($usage['uses'] >= $c['limit']) continue;
            $discount=$c['type']==='discount'?min($fee,$c['discount']):0;
            $multiple=$c['type']==='multiplier' && $r['enabled']?$c['multiplier']:1;
            $extra=intdiv(max(0,$fee-$discount-$balance-$legacy)*$r['rate'],100)*($multiple-1);
            $cost=$discount+business_point_cost($extra,$r);
            if (!$cost || $cost>$funds || $usage['campaignCost']+$cost>$c['budget']) continue;
            if ($discount>$best['discount'] || ($discount===$best['discount'] && $multiple>$best['multiple'])) {
                $best=compact('discount','multiple','cost')+['campaign'=>$id,'campaign_cost'=>$cost];
            }
        }
    }
    $welcome=0;
    $eligibleCash=max(0,$fee-$best['discount']-$balance-$legacy);
    if ($r['enabled'] && $eligibleCash>0 && empty($wallet['first_paid_parking'])) {
        $reserved=false;
        foreach (MyParkData::$records['bookings'] ?? [] as $booking) {
            if ($booking['user_id']===$user && in_array($booking['status'],['scheduled','active'],true) && !empty($booking['incentive']['welcome'])) $reserved=true;
        }
        $cost=business_point_cost($r['welcome'],$r);
        if (!$reserved && $best['cost']+$cost<=$funds) { $welcome=$r['welcome']; $best['cost']+=$cost; }
    }
    $promo=min($balance,$fee-$best['discount']);
    $allocations = reward_credit_allocate($wallet, $promo, $creditAt);
    if ($allocations) $best['reward_credit_allocations'] = $allocations;
    return $best+['welcome'=>$welcome,'month'=>date('Y-m',$now),'parking_credit'=>$promo,'cash'=>$fee-$best['discount']-$promo,
        'legacy_credit'=>min($legacy,$fee-$best['discount']-$promo),'rule'=>$r,'original'=>$fee];
}

function business_event(array &$wallet,array $booking,int $points,string $type): void {
    $r=$booking['incentive']['rule'];
    $wallet['point_events'][]=['type'=>$type,'booking_id'=>$booking['id'],'pool'=>$r['threshold'].'-'.$r['credit'],
        'threshold'=>$r['threshold'],'credit'=>$r['credit'],'created_at'=>date('Y-m-d H:i'),
        'amount_cents'=>$booking['paid_amount_cents'],'change'=>$points];
}

function business_settle_reward(array &$booking): void {
    if (!isset($booking['incentive']) || isset($booking['points_awarded']) || $booking['status']!=='completed') return;
    $a=&$booking['incentive'];
    $r=$a['rule'];
    $booking['points_awarded']=0;
    if (!$r['enabled'] || $a['cash']<=$a['legacy_credit'] || !empty($booking['refunded_cents'])) return;
    $wallet=&MyParkData::$records['wallets'][$booking['user_id']];
    $points=intdiv(($a['cash']-$a['legacy_credit'])*$r['rate'],100)*$a['multiple'];
    if (!empty($a['welcome']) && empty($wallet['first_paid_parking'])) {
        $wallet['first_paid_parking']=$booking['id'];
        $points+=$a['welcome'];
        $booking['welcome_points']=$a['welcome'];
    }
    if ($points) business_event($wallet,$booking,$points,'parking_points');
    $booking['points_awarded']=$points;
}

// Called in the same transaction as a full refund. The ledger keeps the original award.
function business_reverse_reward(array &$booking,array &$wallet): void {
    if (empty($booking['points_awarded']) || isset($booking['points_reversed'])) return;
    business_event($wallet,$booking,-$booking['points_awarded'],'reversal');
    $booking['points_reversed']=$booking['points_awarded'];
}

function business_event_label(string $type): string {
    return match($type) {
        'reward','redeem'=>'Reward redeemed','parking_points'=>'Completed parking','reversal'=>'Refund adjustment',
        default=>'Wallet top-up',
    };
}

function business_legacy_credit(array $wallet): int {
    $credit=0;
    foreach ($wallet['transactions'] ?? [] as $tx) {
        $type=$tx['type'] ?? '';
        $amount=(int)round(($tx['amount'] ?? 0)*100);
        if ($type==='reward' && ($tx['reward_pool'] ?? 'legacy')==='legacy' && $tx['status']==='credited') $credit+=$amount;
        elseif (in_array($type,['parking','compound','parking_pass'],true) && $tx['status']==='paid') $credit=max(0,$credit-$amount);
        elseif ($type==='parking_refund') $credit+=$tx['legacy_credit'] ?? 0;
    }
    return $credit;
}
