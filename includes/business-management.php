<?php
require_once __DIR__.'/employee-attendance.php';

const BUSINESS_FIELDS = [
    'enabled'=>['Active','switch'], 'hourly'=>['Hourly parking rate (RM)','money',0,100000],
    'daily'=>['Daily maximum (RM)','money',0,1000000], 'standard'=>['Standard pass price (RM)','money',1,1000000],
    'intro'=>['First pass price (RM)','money',0,1000000], 'offer'=>['Enable first pass offer','switch'],
    'days'=>['Validity in days','integer',1,365], 'zones'=>['Covered zones','zones'], 'locations'=>['Participating locations','locations'],
    'from'=>['Start date','date'], 'until'=>['End date','date'], 'from_time'=>['From (MYT)','time'], 'until_time'=>['Until (MYT)','time'],
    'rate'=>['Points per RM1','integer',1,100], 'threshold'=>['Points per reward','integer',1,100000],
    'credit'=>['Parking credit per reward (RM)','money',1,100000], 'welcome'=>['Welcome bonus points','integer',0,10000],
    'multiplier'=>['Points multiplier','integer',1,10], 'monthly'=>['Monthly promotion budget (RM)','money',0,100000000],
    'name'=>['Campaign name','text'], 'description'=>['Description','text'], 'status'=>['Campaign status','status'],
    'type'=>['Campaign benefit','type'], 'discount'=>['Parking discount (RM)','money',0,100000],
    'budget'=>['Lifetime campaign budget (RM)','money',0,100000000], 'limit'=>['Uses per customer','integer',0,10000],
    'rights'=>['Granted permissions','rights'],
    'distance'=>['Distance (%)','integer',0,100], 'availability'=>['Availability (%)','integer',0,100],
    'cost'=>['Estimated fee (%)','integer',0,100], 'preference'=>['Preference (%)','integer',0,100],
];
function business_choices(string $field,array $actor,int $scope): array {
    return match($field) {
        'zones'=>['regular'=>'Zone A','zone_b'=>'Zone B'],
        'locations'=>array_map(static fn($lot)=>$lot['name'], array_filter(array_column(MyParkData::$records['lots'],null,'id'),
            static fn($lot)=>!$scope || $scope===$lot['id'])),
        'rights'=>BUSINESS_RIGHTS,'status'=>['draft'=>'Draft','active'=>'Active','paused'=>'Paused','archived'=>'Archived'],
        'type'=>['discount'=>'Parking discount','multiplier'=>'Bonus points'],default=>[],
    };
}
function business_reject(string $message,int $code=422): never {throw new RuntimeException($message,$code);}

function business_parse_amount(string $key, mixed $raw): int {
    [$label, $type, $minimum, $maximum] = BUSINESS_FIELDS[$key];
    if (!is_string($raw) || !preg_match($type==='money'?'/^\d{1,9}(?:\.\d{1,2})?$/D':'/^\d{1,9}$/D',$raw)) business_reject('Enter a valid amount: '.$label);
    $parts = explode('.', $raw);
    $amount = $type === 'money' ? (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0') : (int)$raw;
    if ($amount < $minimum || $amount > $maximum) business_reject('Value outside the allowed range: '.$label);
    return $amount;
}

function business_price_samples(int $hourly, int $daily): array {
    $samples = [];
    foreach ([1, 3, 10] as $hours) {
        $samples[$hours] = [
            'amount' => 'RM ' . number_format(parking_fee_cents($hours, $hourly, $daily) / 100, 2),
            'capped' => $hours * $hourly > $daily,
        ];
    }
    return $samples;
}

function business_validate(array $input,array $actor): array {
    $kind=$input['tab'] ?? '';
    if (!isset(BUSINESS_DEFAULTS[$kind])) business_reject('Choose a settings section.');
    $scope=filter_var($input['scope'] ?? '0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($scope===false || ($scope && (!in_array($kind,['pricing','campaign'],true) ||
        !isset(array_column(MyParkData::$records['lots'],null,'id')[$scope])))) business_reject('Choose a valid location.');
    if (!business_allowed($actor,$kind,$scope) || ($kind==='access' && $actor['role']!=='superadmin')) business_reject('You do not have permission for this change.',403);
    $subject=$input['subject'] ?? 'default';
    if ($kind==='pricing' && !in_array($subject,['regular','zone_b'],true)) business_reject('Choose a parking zone.');
    if ($kind==='access' && (array_column(MyParkData::$records['users'],null,'id')[$subject]['role'] ?? '')!=='admin') business_reject('Select an Admin account.');
    if ($kind==='campaign' && !preg_match('/^[a-f0-9]{16}$/D',$subject)) business_reject('Select a valid campaign.');
    if (!in_array($kind,['pricing','access','campaign'],true) && $subject!=='default') business_reject('Invalid setting.');
    $reason=trim($input['reason'] ?? '');
    if ($reason==='' || strlen($reason)>500) business_reject('Enter a reason of up to 500 characters.');
    $when=$input['effective'] ?? '';
    $date=$when===''?null:DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$when);
    if ($when!=='' && (!$date || $date->format('Y-m-d\TH:i')!==$when || $date->getTimestamp()<time()-60)) business_reject('Choose a current or future effective time.');
    $effective=max(time(),$date?->getTimestamp() ?? 0);
    $value=[];
    $passCoverage = $kind === 'pass' ? business_value('pass', $subject, $scope, $effective) : [];
    foreach (BUSINESS_DEFAULTS[$kind] as $key=>$default) {
        if ($kind === 'pass' && in_array($key, ['locations', 'zones'], true)) {
            $value[$key] = $passCoverage[$key] ?? $default;
            continue;
        }
        $spec=BUSINESS_FIELDS[$key];
        [$label,$type]=$spec;
        $raw=$input[$key] ?? null;
        if (in_array($type,['locations','rights'],true)) {
            $list=$raw ?? [];
            if (!is_array($list) || array_diff($list,array_keys(business_choices($key,$actor,$scope)))) business_reject('Invalid selection: '.$label);
            $value[$key]=array_values(array_unique($key==='locations'?array_map('intval',$list):$list));
        } elseif ($type==='switch') {
            if (!in_array($raw,[null,'1'],true)) business_reject('Invalid switch.');
            $value[$key]=(int)($raw==='1');
        } elseif ($type==='money' || $type==='integer') {
            $value[$key]=business_parse_amount($key, $raw);
        } elseif ($type==='date') {
            $raw=$raw ?? '';
            if ($raw!=='' && !attendance_date($raw)) business_reject('Choose a valid date.');
            $value[$key]=$raw;
        } elseif ($type==='time') {
            if (!attendance_time($raw)) business_reject('Choose a valid time.');
            $value[$key]=$raw;
        } elseif ($type==='text') {
            $raw=trim($raw ?? '');
            if ($raw==='' || strlen($raw)>500) business_reject('Enter a name and description, up to 500 characters each.');
            $value[$key]=$raw;
        } else {
            if (!isset(business_choices($key,$actor,$scope)[$raw])) business_reject('Choose a valid option.');
            $value[$key]=$raw;
        }
    }
    if ($kind==='recommendations' && array_sum(array_intersect_key($value, array_flip(['distance','availability','cost','preference']))) !== 100) {
        business_reject('Recommendation weights must total 100%.');
    }
    if ($kind==='pricing' && $value['daily']<$value['hourly']) business_reject('The daily maximum must cover at least one hour.');
    if ($kind==='pass' && $value['intro']>$value['standard']) business_reject('First pass price cannot exceed the standard price.');
    if (!empty($value['from']) && !empty($value['until']) && $value['from']>$value['until']) business_reject('End date must be on or after the start date.');
    if (isset($value['from_time']) && $value['from_time']>=$value['until_time']) business_reject('End time must be later than start time.');
    if ($kind==='campaign') {
        $old=business_revision($kind,$subject,$scope,$effective);
        foreach (MyParkData::$records['business_rules'] as $r) if ($r['kind']==='campaign' && $r['subject']===$subject && $r['scope_id']!==$scope) business_reject('Campaign location cannot be changed.');
        if (($old['new_value']['budget'] ?? 0)!==$value['budget'] && !business_allowed($actor,'budget',$scope)) business_reject('Budget permission is required.',403);
        if ($value['budget']<business_usage($effective,$subject)['campaignCost']) business_reject('Budget is below existing commitments.');
    }
    if ($kind==='budget' && $value['monthly']<business_usage($effective)['monthly']) business_reject('Budget is below existing commitments.');
    return compact('kind','subject','scope','value','effective','reason');
}
function business_display(string $key,mixed $value): string {
    $type=BUSINESS_FIELDS[$key][1] ?? '';
    if ($type==='money') return business_money($value);
    if ($type==='switch') return t($value?'Yes':'No');
    if (is_array($value)) {
        $choices=business_choices($key,[],0);
        return $value?implode(', ',array_map(static fn($v)=>t($choices[$v] ?? (string)$v),$value)):t($key==='locations'?'All participating locations':'None');
    }
    return $value===''?'—':t((string)$value);
}
