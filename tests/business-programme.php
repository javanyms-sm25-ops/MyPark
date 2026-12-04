<?php
if (PHP_SAPI!=='cli' || !preg_match('/^mypark_test_[a-z0-9_]+$/D',getenv('MYPARK_DB_NAME') ?: '')) exit(1);
require dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/parking-booking.php';
require_once dirname(__DIR__).'/includes/business-management.php';
require_once dirname(__DIR__).'/includes/business-report.php';
require_once dirname(__DIR__).'/includes/receipt-data.php';
function verify_business(bool $ok,string $case): void {
    if (!$ok) throw new RuntimeException($case);
    echo "PASS $case\n";
}
function verify_rejected(callable $run,string $case): void {
    try {$run();} catch (RuntimeException $e) {verify_business(in_array($e->getCode(),[403,409,422],true),$case);return;}
    throw new RuntimeException($case);
}
$a=array_column(MyParkData::$records['users'],null,'role');
$user=$a['user']; $super=$a['superadmin'];$admin=$a['admin'];
$_SESSION['user']=$user;
$now=time();
$w=&wallet();
if (($argv[1] ?? '')==='readback') {
    verify_business(count(parking_pass_member_terms($user['id']))===2,'MariaDB persisted two distinct pass terms');
    verify_business(isset($w['point_events']) && count($w['point_events'])>=3,'MariaDB persisted reward and reversal entries');
    exit;
}
$w['transactions'][]=['type'=>'topup','status'=>'paid','amount'=>150,'created_at'=>date('Y-m-d H:i')];
$w['transactions'][]=['type'=>'topup','status'=>'paid','amount'=>800,'parking_rewards_program'=>true,'created_at'=>date('Y-m-d H:i')];
$w['balance']=950;$w['pin_hash']=password_hash('123456',PASSWORD_DEFAULT);
verify_business(wallet_reward_status($w)['available']===150,'Legacy points preserved and new top-ups excluded');
$vehicle=change_saved_vehicle($user['id'],['vehicle_action'=>'add','plate'=>'SAB 4567','vehicle_name'=>'QA vehicle'])['id'];
$q=parking_pass_quote($user,$vehicle,$now);
verify_business($q['price_cents']===12900,'First pass RM129');
$p=parking_pass_purchase($user,['vehicle_id'=>$vehicle,'quote'=>$q],'123456');
$now=$p['starts_at'];
verify_rejected(fn()=>parking_pass_purchase($user,['vehicle_id'=>$vehicle,'quote'=>$q],'123456'),'Duplicate pass confirmation rejected');
$q=parking_pass_quote($user,$vehicle,$now);
verify_business($q['price_cents']===13900 && $q['renewal_at']===$p['ends_at'],'Manual renewal RM139 starts at expiry');
$plan=business_value('pass'); $plan['standard']=15500;
business_write('pass','default',0,$plan,$super,$now,'QA price change');
verify_rejected(fn()=>parking_pass_purchase($user,['vehicle_id'=>$vehicle,'quote'=>$q],'123456'),'Stale pass quote rejected');
$q=parking_pass_quote($user,$vehicle,$now);$renew=parking_pass_purchase($user,['vehicle_id'=>$vehicle,'quote'=>$q],'123456');
verify_business($p['price_cents']===12900 && $renew['starts_at']===$p['ends_at'] && parking_pass_status($p,$p['ends_at'])==='expired','Historical pass and expiry protected');
verify_rejected(fn()=>parking_pass_quote($user,$vehicle,$now),'Second prepaid renewal rejected');
$r=business_value('rewards');$r['from_time']='00:00';$r['until_time']='23:59';business_write('rewards','default',0,$r,$super,$now,'QA bonus');
$start=strtotime('today 12:00');$b=['id'=>200,'user_id'=>$user['id'],'status'=>'completed','paid_amount_cents'=>4000,
    'lot_id'=>1,'bay_type'=>'regular','booked_bay_type'=>'regular','plate'=>'SAB 4567','lot'=>'QA lot','hours'=>8,'fee'=>40,
    'created_at'=>date('Y-m-d H:i'),'starts_at'=>$start,'expires_at'=>$start+3600,'slot'=>'QA'];
$b['incentive']=business_incentive($user['id'],1,$start,4000,$now,$w);
MyParkData::$records['bookings'][]=$b;$booking=&MyParkData::$records['bookings'][array_key_last(MyParkData::$records['bookings'])];
business_settle_reward($booking);business_settle_reward($booking);
verify_business($booking['points_awarded']===100 && wallet_reward_status($w)['available']===250,'Off-peak 2x and welcome once; duplicate settlement ignored');
redeem_wallet_reward('0','100-500');verify_business($w['parking_credit_cents']===500,'100 points redeem RM5 restricted credit');
verify_rejected(fn()=>redeem_wallet_reward('0','100-500'),'Replay redemption rejected');
redeem_wallet_reward('100','legacy');verify_business(wallet_reward_status($w)['available']===50,'Legacy 100 points still redeem RM10');
$creditQuote=business_incentive($user['id'],1,$start,600,$now,$w);
verify_business($creditQuote['cash']===100 && $creditQuote['parking_credit']===500 && $creditQuote['legacy_credit']===100,'Free credits excluded from eligible spending');
receipt_sync();$receipt=MyParkData::$records['receipts'][$user['id']][$booking['receipt_id']];
business_refund(200,$super,'Test full refund');receipt_sync();
verify_business($booking['points_reversed']===100 && $receipt===MyParkData::$records['receipts'][$user['id']][$booking['receipt_id']],'Refund reversal and immutable receipt');
verify_rejected(fn()=>business_refund(200,$super,'Repeat'),'Duplicate refund rejected');
verify_business(!business_allowed($admin,'pricing',0),'Admin denied without explicit global grant');
business_write('access',(string)$admin['id'],0,['rights'=>['global','pricing']],$super,$now,'QA grant');
verify_business(business_allowed($admin,'pricing',0) && !business_allowed($admin,'rewards',0),'Granular admin grant');
business_write('access',(string)$admin['id'],0,['rights'=>[]],$super,$now,'QA revoke');
verify_business(!business_allowed($admin,'pricing',0),'Admin grant revoked');
$c=BUSINESS_DEFAULTS['campaign'];$c=array_replace($c,['name'=>'QA campaign','description'=>'QA','status'=>'active','budget'=>50,'discount'=>100]);
business_write('campaign','abcdef1234567890',1,$c,$super,$now,'QA campaign');
verify_business(business_incentive($user['id'],1,$start,800,$now,$w)['discount']===0,'Campaign lifetime budget enforced');
$c['budget']=500;business_write('campaign','abcdef1234567890',1,$c,$super,$now,'QA funded');
$award=business_incentive($user['id'],1,$start,800,$now,$w);
verify_business($award['discount']===100 && $award['multiple']===1,'One funded campaign, no stacking');
verify_business(business_incentive($user['id'],2,$start,800,$now,$w)['discount']===0,'Campaign location enforced');
$db=mypark_database();
$db->prepare('INSERT INTO attendance_admin_locations (scope,admin_id,lot_id) VALUES (?,?,?)')->execute([vehicle_account_scope(),$admin['id'],1]);
business_write('access',(string)$admin['id'],0,['rights'=>['pricing']],$super,$now,'Scoped grant');
$set=['tab'=>'pricing','scope'=>'1','subject'=>'regular','reason'=>'Scoped rate','enabled'=>'1','hourly'=>'2.50','daily'=>'8.00'];
verify_business(business_validate($set,$admin)['value']['hourly']===250,'Scoped Admin can change assigned location price');
verify_rejected(fn()=>business_validate(array_replace($set,['scope'=>'2']),$admin),'Scoped Admin denied another location');
verify_rejected(fn()=>business_validate(array_replace($set,['scope'=>'0']),$admin),'Scoped Admin denied workspace-wide price');
business_write('budget','default',0,['monthly'=>0],$super,$now,'QA ceiling');
verify_business(business_incentive($user['id'],1,$start,800,$now,$w)['discount']===0,'Monthly ceiling enforced');

$lot=current(array_filter(active_parking_locations(),static fn($lot)=>parking_spaces_layout($lot)===null));
$zone=parking_lot_zone($lot);
$draft=parking_draft_from_post(['lot_id'=>$lot['id'],'hours'=>'1','vehicle_id'=>$vehicle]);
$day=strtotime('+1 day');
business_write('pricing',$zone,$lot['id'],['enabled'=>1,'hourly'=>620,'daily'=>800],$super,$day,'QA scheduled price');
verify_business(business_rates($zone,$lot['id'])['hourly']!==620,'Future price is dormant');
business_write('pricing',$zone,$lot['id'],['enabled'=>1,'hourly'=>241,'daily'=>800],$super,time(),'QA current price');
$other=change_saved_vehicle($user['id'],['vehicle_action'=>'add','plate'=>'SAB 7654'])['id'];
$draft['vehicle_id']=$other;
$w['parking_credit_cents']=100;
$details=validate_parking_draft($user,$draft)['details'];
verify_business($details!==null && $details['incentive']['cash']===141,'Booking uses location rate and restricted credit');
business_write('pricing',$zone,$lot['id'],['enabled'=>1,'hourly'=>321,'daily'=>800],$super,time(),'QA price recheck');
verify_rejected(fn()=>start_parking($user,$details,'123456'),'Stale booking price cannot be charged');
$details=validate_parking_draft($user,$draft)['details'];
$id=start_parking($user,$details,'123456');
verify_business($w['parking_credit_cents']===0 && $details['incentive']['cash']===221,'Booking debits correct cash and credit under workspace lock');
verify_rejected(fn()=>start_parking($user,$details,'123456'),'Duplicate parking session denied');
cancel_booking($id,$user['id']);
business_refund($id,$super,'QA cancelled booking refund');
verify_business($w['parking_credit_cents']===100,'Refund restores original restricted credit separately');
