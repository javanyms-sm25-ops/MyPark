<?php
if (PHP_SAPI !== 'cli' || !preg_match('/\Amypark_test_[a-z0-9_]+\z/D', getenv('MYPARK_DB_NAME') ?: '')) exit(1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/parking-insights-data.php';
require_once dirname(__DIR__) . '/includes/business-management.php';

function smart_expect(bool $value, string $name): void {
    if (!$value) throw new RuntimeException($name);
    echo "PASS $name\n";
}
function smart_expect_rejected(callable $call, string $name, int $code = 422): void {
    try { $call(); } catch (RuntimeException | InvalidArgumentException $e) {
        smart_expect($e->getCode() === $code, $name);
        return;
    }
    throw new RuntimeException($name);
}

$users = array_column(MyParkData::$records['users'], null, 'role');
$user = $users['user'];
$_SESSION['user'] = $user;
$now = time();
$vehicle = change_saved_vehicle($user['id'], ['vehicle_action'=>'add','plate'=>'SAB 1210'])['id'];
$vehicles = saved_vehicles($user['id']);
$input = ['vehicle_id'=>$vehicle,'hours'=>'1','zone'=>'paid','criterion'=>'best','destination'=>'1'];
$lots = [
    ['id'=>1,'name'=>'Closest','lat'=>5.9,'lng'=>116.1,'capacity'=>2],
    ['id'=>2,'name'=>'Cheapest','lat'=>6.1,'lng'=>116.3,'capacity'=>3],
    ['id'=>3,'name'=>'Most bays','lat'=>6.2,'lng'=>116.4,'capacity'=>5],
    ['id'=>4,'name'=>'Closed','lat'=>5.9,'lng'=>116.1,'capacity'=>0],
];
MyParkData::$records['lots']=$lots;
foreach ([1=>300,2=>100,3=>250] as $id=>$price) {
    business_write('pricing','regular',$id,['hourly'=>$price,'daily'=>800,'enabled'=>1],$users['superadmin'],$now,'QA setup');
}
$rank = fn(array $change = []) => smart_recommendations($user,$change+$input,active_parking_locations(),$vehicles,$now);
smart_expect($rank(['criterion'=>'closest'])[0]['id']===1,'Closest uses destination and excludes zero capacity');
smart_expect($rank(['criterion'=>'cost'])[0]['id']===2,'Cheapest uses configured location rate');
smart_expect($rank(['criterion'=>'availability'])[0]['id']===3,'Availability preference ranks by eligible bays');
smart_expect($rank(['criterion'=>'preferred','preferred'=>'2','favourites'=>'1'])[0]['id']===2,'Explicit preference ranks ahead of browser favourite');
smart_expect($rank(['criterion'=>'preferred','favourites'=>'1'])[0]['id']===1,'Browser favourite contributes to the preference score');
smart_expect(count($rank())===3,'Default scores only eligible locations');
smart_expect_rejected(fn()=> $rank(['criterion'=>'closest','destination'=>'']), 'Closest requires an origin');
smart_expect_rejected(fn()=> $rank(['zone'=>'oku']), 'Unverified OKU is rejected');
smart_expect_rejected(fn()=> $rank(['hours'=>'25']), 'Invalid duration is rejected');
smart_expect_rejected(fn()=> $rank(['criterion'=>'anything']), 'Invalid priority is rejected');
smart_expect_rejected(fn()=> $rank(['vehicle_id'=>'unknown']), 'Unknown vehicle is rejected');

$id='MP-smart-qa';
MyParkData::$records['parking_passes'][$id]=['id'=>$id,'user_id'=>$user['id'],'plate'=>'SAB 1210','price_cents'=>13900,
    'purchased_at'=>$now-3600,'starts_at'=>$now-3600,'ends_at'=>$now+7200,'terms'=>['locations'=>[3],'zones'=>['regular']]];
$covered=$rank(['criterion'=>'cost'])[0];
smart_expect($covered['id']===3 && $covered['cost']===0 && $covered['covered'],'Active pass applies to matching vehicle, location and period');
smart_expect($rank(['criterion'=>'cost','hours'=>'4'])[0]['id']===2,'Pass does not cover a session ending after expiry');
MyParkData::$records['parking_passes'][$id]['ends_at']=$now-1;
smart_expect($rank(['criterion'=>'cost'])[0]['id']===2,'Expired pass is excluded from the price estimate');
business_write('pricing','regular',1,['hourly'=>50,'daily'=>800,'enabled'=>1],$users['superadmin'],$now,'QA changed rate');
smart_expect($rank(['criterion'=>'cost'])[0]['id']===1,'Changed price is reflected in recommendation');

$start=$now+86400;
$lot=$lots[0];
$lot['parking_layout']=['bays'=>[
    ['id'=>'A1','type'=>'regular','unavailable'=>true], ['id'=>'A2','type'=>'regular','unavailable'=>false],
    ['id'=>'O1','type'=>'oku','unavailable'=>false],
]];
MyParkData::$records['lots'][0]=$lot;
$booked=['id'=>5,'lot_id'=>1,'user_id'=>55,'plate'=>'QA 9999','status'=>'scheduled','starts_at'=>$start-120,'expires_at'=>$start+4200,'space_id'=>'A2','bay_type'=>'regular'];
MyParkData::$records['bookings']=[$booked];
$scheduled=['start_mode'=>'scheduled','parking_date'=>date('Y-m-d',$start),'parking_time'=>date('H:i',$start)];
smart_expect($rank($scheduled)===[],'Maintenance and conflicting reservations excluded; capacity-only locations cannot be prebooked');
MyParkData::$records['bookings']=[];
smart_expect($rank($scheduled)[0]['availability']===1,'Matching numbered bay is eligible for advance booking');
MyParkData::$records['bookings']=[array_replace($booked,['plate'=>'SAB 1210'])];
smart_expect_rejected(fn()=> $rank($scheduled), 'Vehicle overlap checked before ranking');

$stay=['id'=>6,'user_id'=>$user['id'],'lot_id'=>1,'lot'=>'Closest','plate'=>'SAB 1210','status'=>'completed',
    'starts_at'=>$now-86400,'expires_at'=>$now-82800,'hours'=>1,'space_id'=>'A1','paid_amount_cents'=>500,
    'incentive'=>['legacy_credit'=>100,'discount'=>25,'parking_credit'=>50],'points_awarded'=>4];
$pastPass=array_replace($stay,['id'=>7,'parking_pass_id'=>$id,'paid_amount_cents'=>0,'incentive'=>[],'covered_estimate_cents'=>100,'points_awarded'=>0]);
$arr=[$stay,$pastPass,array_replace($stay,['user_id'=>55]),array_replace($stay,['refunded_at'=>$now]),array_replace($stay,['status'=>'cancelled']),array_replace($stay,['expires_at'=>$now-8*86400])];
$insight=smart_parking_insights($arr,$user['id'],$vehicles,7,$now)['totals'];
smart_expect($insight['sessions']===2 && $insight['expenses']===400 && $insight['seconds']===7200,'Insights isolate customer, period and completed expenses');
smart_expect($insight['points']===4 && $insight['credit']===150 && $insight['discount']===25 && $insight['pass_estimate']===100,'Insights separate rewards, credits, discounts and estimates');
smart_expect(smart_parking_insights([], $user['id'], [], 90, $now)['totals']['sessions']===0,'Empty history returns a zero summary');
$rebook=smart_rebook($arr,[$lot],$vehicles,$user);
smart_expect(str_contains($rebook['url'], 'vehicle_id='.$vehicle) && !str_contains($rebook['url'],'space_id')
    && !str_contains($rebook['url'],'fee'),'Rebook retains saved vehicle and omits previous maintenance bay and fee');
smart_expect(smart_rebook([$stay],[array_replace($lot,['id'=>99])],$vehicles,$user)===null,'Rebook omits inactive locations');

$config=['tab'=>'recommendations','reason'=>'Test weights','enabled'=>'1','distance'=>'35','availability'=>'30','cost'=>'25','preference'=>'10'];
smart_expect_rejected(fn()=>business_validate($config,$users['admin']),'Unauthorised Admin cannot edit global weights',403);
smart_expect_rejected(fn()=>business_validate(array_replace($config,['distance'=>'34']),$users['superadmin']),'Weights must sum to 100 percent');
smart_expect(business_validate($config,$users['superadmin'])['value']['distance']===35,'Super Admin can validate a valid set of weights');
