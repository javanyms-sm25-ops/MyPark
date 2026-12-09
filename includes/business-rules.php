<?php
// Each published revision is a separate InnoDB row. Requests hold the workspace lock.
const BUSINESS_RIGHTS = ['pricing'=>'Parking prices', 'pass'=>'Parking passes', 'rewards'=>'Reward rules',
    'campaign'=>'Promotions', 'budget'=>'Promotion budgets', 'reports'=>'Financial reports',
    'audit'=>'Change history', 'recommendations'=>'Parking recommendations', 'global'=>'All-location management'];
const BUSINESS_RETIRED_TABS = ['recommendations', 'budget', 'campaign', 'refunds'];
const BUSINESS_DEFAULTS = [
    'pricing'=>['enabled'=>1, 'hourly'=>100, 'daily'=>800],
    'pass'=>['enabled'=>1,'standard'=>13900,'intro'=>12900,'offer'=>1,'days'=>30,
        'locations'=>[], 'zones'=>['regular','zone_b'],'from'=>'','until'=>''],
    'rewards'=>['enabled'=>1,'rate'=>1,'threshold'=>100,'credit'=>500,'welcome'=>20,'multiplier'=>2,
        'from_time'=>'18:00','until_time'=>'22:00'],
    'budget'=>['monthly'=>20000],
    'recommendations'=>['enabled'=>1, 'distance'=>35, 'availability'=>30, 'cost'=>25, 'preference'=>10],
    'campaign'=>['name'=>'','description'=>'','status'=>'draft','type'=>'discount','discount'=>100,
        'multiplier'=>2,'budget'=>0,'limit'=>1,'locations'=>[],'from'=>'','until'=>'','from_time'=>'00:00','until_time'=>'23:59'],
    'access'=>['rights'=>[]],
];

function business_write(string $kind,string $subject,int $scope,array $value,array $actor,int $effective,string $reason): void {
    $before = business_revision($kind,$subject,$scope,$effective)['new_value'] ?? null;
    MyParkData::$records['business_rules'][bin2hex(random_bytes(12))] = [
        'kind'=>$kind,'subject'=>$subject,'scope_id'=>$scope,'effective_at'=>$effective,'changed_at'=>time(),
        'actor_id'=>(int)$actor['id'],'reason'=>$reason,'old_value'=>$before,'new_value'=>$value,
    ];
}

function business_available(): bool {
    return !empty(MyParkData::$records['business_rules']);
}

function business_initialize(): void {
    if (business_available() || !mypark_business_schema_ready(mypark_database())) return;
    foreach (['pricing','pass','rewards','budget'] as $kind) {
        $value = BUSINESS_DEFAULTS[$kind];
        if ($kind === 'pass' && isset(MyParkData::$records['parking_pass_plan']['current'])) {
            $legacy = MyParkData::$records['parking_pass_plan']['current'];
            // Roll out the new list price for future purchases only.
            $value['enabled'] = (int)$legacy['on_sale'];
        }
        business_write($kind,$kind==='pricing'?'regular':'default',0,$value,['id'=>0],0,'Initial settings');
    }
    business_write('pricing','zone_b',0,['enabled'=>1,'hourly'=>150,'daily'=>1200],['id'=>0],0,'Existing covered parking rate');
}

function business_revision(string $kind,string $subject='default',int $scope=0,?int $at=null): ?array {
    $latest=null;
    $at ??= time();
    if (!class_exists('MyParkData',false)) return null;
    foreach (MyParkData::$records['business_rules'] ?? [] as $row) {
        if ($row['kind']===$kind && $row['subject']===$subject && $row['scope_id']===$scope
            && $row['effective_at'] <= $at && (!$latest || $latest['effective_at'] <= $row['effective_at'])) $latest=$row;
    }
    return $latest;
}

function business_value(string $kind,string $subject='default',int $scope=0,?int $at=null): array {
    return business_revision($kind,$subject,$scope,$at)['new_value'] ?? BUSINESS_DEFAULTS[$kind];
}

function business_capabilities(array $actor): array {
    return match ($actor['role'] ?? '') {
        'superadmin'=>array_keys(BUSINESS_RIGHTS),
        'admin'=>business_value('access',(string)$actor['id'])['rights'],
        default=>[],
    };
}

function business_allowed(array $actor,string $kind,int $scope): bool {
    if (($actor['role'] ?? '')==='superadmin') return true;
    $rights=business_capabilities($actor);
    if (!in_array($kind,$rights,true)) return false;
    if (in_array('global',$rights,true)) return true;
    if (!$scope) return false;
    require_once __DIR__.'/employee-attendance.php';
    return isset(attendance_locations(mypark_database(),$actor)[$scope]);
}

function business_rates(string $zone,int $scope=0): array {
    if ($zone==='oku') return ['hourly'=>0,'daily'=>0];
    if ($scope) {
        $override=business_revision('pricing',$zone,$scope)['new_value'] ?? [];
        if (!empty($override['enabled'])) return $override;
    }
    $rule=business_revision('pricing',$zone)['new_value'] ?? null;
    if ($rule && $rule['enabled']) return $rule;
    return $zone==='zone_b' ? ['hourly'=>150,'daily'=>1200] : BUSINESS_DEFAULTS['pricing'];
}

function business_participates(array $terms,int $location,string $zone): bool {
    return (!$terms['locations'] || in_array($location,$terms['locations'],true)) && in_array($zone,$terms['zones'],true);
}

function business_period(array $rule,int $at): bool {
    $day=date('Y-m-d',$at);
    return (!$rule['from'] || $day >= $rule['from']) && (!$rule['until'] || $day <= $rule['until']);
}

function business_campaigns(int $at): array {
    $items=[];
    foreach (MyParkData::$records['business_rules'] ?? [] as $row) {
        if ($row['kind']!=='campaign') continue;
        $id=$row['subject'];
        $items[$id]=business_revision('campaign',$id,$row['scope_id'],$at);
    }
    return array_filter($items,static fn($r)=>$r && $r['new_value']['status']==='active' && business_period($r['new_value'],$at));
}

// Reserve a promotion's full cost at checkout, including the value of promised bonus points.
function business_usage(int $at,?string $campaign=null,int $user=0): array {
    $month=date('Y-m',$at);
    $monthly=$campaignCost=$uses=0;
    foreach (MyParkData::$records['parking_passes'] ?? [] as $pass) {
        if (date('Y-m',$pass['purchased_at'])===$month) $monthly+=$pass['promo_cost'] ?? 0;
    }
    foreach (MyParkData::$records['bookings'] ?? [] as $booking) {
        $award=$booking['incentive'] ?? null;
        if (!$award) continue;
        if ($award['month']===$month) $monthly+=$award['cost'];
        if ($campaign!==null && $award['campaign']===$campaign) {
            $campaignCost+=$award['campaign_cost'];
            if ($booking['user_id']===$user) ++$uses;
        }
    }
    return compact('monthly','campaignCost','uses');
}

function business_money(int $cents): string { return 'RM '.number_format($cents/100,2); }

function business_recommendation(int $user,array $terms,int $now): int {
    $total=0;
    foreach (MyParkData::$records['bookings'] ?? [] as $b) {
        $time=mypark_payment_date($b['created_at'] ?? '');
        if ($b['user_id']!==$user || $b['status']!=='completed' || !$time || $time<$now-30*86400 || $time>$now
            || !business_participates($terms,$b['lot_id'],$b['booked_bay_type'] ?? 'regular')) continue;
        $total+=max(0,($b['paid_amount_cents'] ?? 0)-($b['refunded_cents'] ?? 0)-($b['incentive']['legacy_credit'] ?? 0));
    }
    return $total;
}

function business_coverage_label(array $rule): string {
    $names=array_column(MyParkData::$records['lots'],'name','id');
    $locations=$rule['locations']?implode(', ',array_intersect_key($names,array_flip($rule['locations']))):t('All MyPark locations');
    $zones=array_map(static fn($z)=>$z==='regular'?'Zone A':'Zone B',$rule['zones']);
    return implode(' / ',$zones).' · '.$locations;
}
