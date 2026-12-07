<?php
const MYPARK_ADMIN_PAGE=true;
require dirname(__DIR__).'/includes/bootstrap.php';
require_admin();
require_once dirname(__DIR__).'/includes/business-management.php';
require_once dirname(__DIR__).'/includes/business-report.php';
header('Cache-Control: private, no-store');
header('Vary: X-MyPark-Page');
$pageFragment = ($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') === 'business';
if (!business_available()) {
    http_response_code(503);
    head('Pricing & rewards');
    echo '<section class="card"><h1>'.te('Pricing & rewards').'</h1><p>'.te('Apply the business rules database migration to open these settings.').'</p></section>';
    foot();
    exit;
}
$actor=me(); $super=$actor['role']==='superadmin';
$rights=business_capabilities($actor);
$locations=attendance_locations(mypark_database(),$actor,in_array('global',$rights,true));
$search=is_string($_GET['q'] ?? null)?$_GET['q']:'';
$tabs=[];
foreach (BUSINESS_RIGHTS as $key=>$label) {
    if ($key==='global') continue;
    if (business_allowed($actor,$key,0) || (in_array($key,['pricing','campaign','reports','audit'],true) && $locations && in_array($key,$rights,true))) $tabs[$key]=$label;
}
if ($super) $tabs['access']='Admin permissions';
$tab=$_POST['tab'] ?? $_GET['tab'] ?? array_key_first($tabs);
if (!is_string($tab) || !isset($tabs[$tab])) { http_response_code(403); exit(te('Permission required')); }
$global=business_allowed($actor,$tab,0);
$scope=(int)($_POST['scope'] ?? $_GET['scope'] ?? ($global?0:array_key_first($locations)));
if ((!$scope && !$global) || ($scope && !isset($locations[$scope]))) {http_response_code(403);exit(te('Permission required'));}
$subjects=match($tab) {
    'pricing'=>['regular'=>'Zone A','zone_b'=>'Zone B'],
    'access'=>array_column(array_filter(MyParkData::$records['users'],static fn($a)=>$a['role']==='admin'),'name','id'),
    default=>['default'=>''],
};
if ($tab==='campaign') {
    $subjects=[];
    foreach (MyParkData::$records['business_rules'] as $r) if ($r['kind']==='campaign' && $r['scope_id']===$scope) $subjects[$r['subject']]=$r['new_value']['name'];
    $subjects['new']='New campaign';
}
$subject=(string)($_POST['subject'] ?? $_GET['subject'] ?? array_key_first($subjects));
$pending=null;$error='';$input=$_POST;
$revision=count(MyParkData::$records['business_rules']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_csrf(['zones','locations','rights']);
    unset($input['csrf']);
    try {
        $action=$_POST['action'] ?? '';
        if ($action==='refund' || $action==='confirm_refund') {
            if (!$super || $tab!=='reports') business_reject('Permission required',403);
            $id=(int)($_POST['booking'] ?? 0);
            $b=array_column(MyParkData::$records['bookings'],null,'id')[$id] ?? [];
            if (!isset($b['incentive']) || isset($b['refunded_at']) || !in_array($b['status'],['completed','cancelled'],true) ||
                (!$b['paid_amount_cents'] && !$b['incentive']['parking_credit'])) business_reject('No eligible payment for this booking.');
            if ($action==='confirm_refund') {
                $review=$_SESSION['business_refund'] ?? [];
                if (($review['actor'] ?? null)!==$actor['id'] || ($review['id'] ?? null)!==$id || !hash_equals($review['token'],$_POST['token'] ?? '')) business_reject('Review the refund again.',409);
                business_refund($id,$actor,$review['reason']); unset($_SESSION['business_refund']);
                flash(['type' => 'success', 'message' => 'Parking payment refunded.']); header('Location: business.php?tab=reports',true,303); exit;
            }
            $reason=trim($_POST['reason'] ?? '');
            if (!$reason || strlen($reason)>500) business_reject('Enter a refund reason.');
            $refund=$_SESSION['business_refund']=['id'=>$id,'actor'=>$actor['id'],'reason'=>$reason,'token'=>bin2hex(random_bytes(16))];
        } elseif ($action==='confirm') {
            $saved=$_SESSION['business_review'] ?? [];
            if (($saved['actor'] ?? null)!==$actor['id'] || ($saved['revision'] ?? null)!==$revision ||
                !hash_equals($saved['token'],$_POST['token'] ?? '') || $saved['expires']<time()) business_reject('Settings changed or review expired. Review again.',409);
            $change=business_validate($saved['input'],$actor);
            business_write($change['kind'],$change['subject'],$change['scope'],$change['value'],$actor,$change['effective'],$change['reason']);
            unset($_SESSION['business_review']);flash(['type' => 'success', 'message' => 'Business settings saved.']);
            header('Location: business.php?'.http_build_query(['tab'=>$change['kind'],'subject'=>$change['subject'],'scope'=>$change['scope']]),true,303);exit;
        } elseif ($action==='review') {
            if ((string)$revision!==($input['revision'] ?? '')) business_reject('Settings changed. Reload the form.',409);
            $pending=business_validate($input,$actor);
            $_SESSION['business_review']=['input'=>$input,'actor'=>$actor['id'],'revision'=>$revision,'token'=>bin2hex(random_bytes(16)),'expires'=>time()+600];
        } else business_reject('Invalid action.');
    } catch (RuntimeException $ex) { $error=$ex->getMessage();http_response_code(in_array($ex->getCode(),[403,409,422],true)?$ex->getCode():500); }
}
$subject=$tab==='campaign' && $subject==='new'?bin2hex(random_bytes(8)):$subject;
$rule=isset(BUSINESS_DEFAULTS[$tab])?business_value($tab,$subject,$scope):[];
$names=array_column(MyParkData::$records['users'],'name','id');
$fieldGroups = match ($tab) {
    'pricing' => ['Rate and availability' => ['enabled', 'hourly', 'daily']],
    'pass' => [
        'Pricing and validity' => ['enabled', 'standard', 'days'],
        'First pass offer' => ['offer', 'intro', 'from', 'until'],
    ],
    'rewards' => [
        'Earning and redemption' => ['enabled', 'rate', 'threshold', 'credit', 'welcome'],
        'Off-peak bonus' => ['multiplier', 'from_time', 'until_time'],
    ],
    'campaign' => [
        'Campaign details' => ['name', 'description', 'status', 'type'],
        'Benefit and limits' => ['discount', 'multiplier', 'budget', 'limit'],
        'Availability' => ['locations', 'from', 'until', 'from_time', 'until_time'],
    ],
    'budget' => ['Promotion budgets' => ['monthly']],
    'recommendations' => ['Recommendation weights' => ['enabled','distance','availability','cost','preference']],
    'access' => ['Admin permissions' => ['rights']],
    default => [],
};
$navigationGroups = [
    'Pricing & availability' => ['pricing', 'pass', 'recommendations'],
    'Rewards & promotions' => ['rewards', 'campaign', 'budget'],
    'Reports & access' => ['reports', 'audit', 'access'],
];
foreach ($navigationGroups as $group => $keys) {
    $navigationGroups[$group] = array_intersect_key(array_replace(array_fill_keys($keys, ''), $tabs), array_intersect_key($tabs, array_flip($keys)));
}
$navigationGroups = array_filter($navigationGroups);
$sectionDescriptions = [
    'pricing' => 'Set hourly rates and daily limits by location and zone.',
    'pass' => 'Set the standard pass price, validity, and introductory offer.',
    'rewards' => 'Set how members earn points and redeem parking credit.',
    'campaign' => 'Manage campaign benefits, locations, and dates.',
    'budget' => 'Set the monthly limit for promotional spending.',
    'reports' => 'Review recorded payments and promotion commitments.',
    'audit' => 'Check what changed, who saved it, and when it takes effect.',
    'recommendations' => 'Set how MyPark ranks suggested parking locations.',
    'access' => 'Choose which business settings each Admin can manage.',
];
$businessPage = mypark_current_page();
$tabUrl = static fn(string $key): string => mypark_page_url($businessPage . '?' . http_build_query(['tab' => $key]));
if ($pageFragment) {
    header('X-MyPark-Page: business');
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . current_language());
} else {
    head('Pricing & rewards');
}
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/business.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/business.css') ?>">
<?php require dirname(__DIR__) . '/includes/page-navigation-status.php'; ?>
<?php endif; ?>
<div class="business-page business-workspace" data-ajax-page="business" data-ajax-post>
<?php if ($pageFragment) localized_flash(flash() ?? ''); ?>
<header class="card business-title">
    <h1><?= te('Pricing & rewards') ?></h1>
    <p><?= te('Manage parking prices, member benefits and promotional spending.') ?></p>
</header>
<div class="business-layout">
<nav class="business-tabs" aria-label="<?= te('Business settings') ?>">
    <?php foreach ($navigationGroups as $group => $links): ?>
        <div class="business-nav-group">
            <p><?= te($group) ?></p>
            <ul>
                <?php foreach ($links as $key => $label): ?>
                    <li><a href="<?= e($tabUrl($key)) ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>><?= te($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</nav>
<form method="get" action="<?= e(mypark_page_url($businessPage)) ?>" class="business-section-picker">
    <label for="business-section"><?= te('Business settings') ?></label>
    <div>
        <select id="business-section" name="tab">
            <?php foreach ($navigationGroups as $group => $links): ?>
                <optgroup label="<?= te($group) ?>">
                    <?php foreach ($links as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $key === $tab ? 'selected' : '' ?>><?= te($label) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
        <button class="btn-secondary" type="submit"><?= te('Show') ?></button>
    </div>
</form>
<section class="card business-panel" data-page-result>
    <header class="business-panel-title">
        <h2><?= te($tabs[$tab]) ?></h2>
        <p><?= te($sectionDescriptions[$tab]) ?></p>
    </header>
<?php if ($error): ?><p class="business-warning" role="alert"><?= te($error) ?></p><?php endif; ?>
<?php if ($pending): ?>
<div class="business-review">
<h3><?= te('Review changes') ?></h3>
<dl class="business-review-meta">
    <div><dt><?= te('Reason for change') ?></dt><dd><?= e($pending['reason']) ?></dd></div>
    <div><dt><?= te('Effective from (MYT)') ?></dt><dd><?= e(date('d M Y, H:i',$pending['effective'])) ?></dd></div>
</dl>
<?php $reviewFields = array_intersect_key($pending['value'], array_fill_keys(array_merge(...array_values($fieldGroups)), true)); ?>
<dl class="business-results"><?php foreach ($reviewFields as $key=>$val): ?><div><dt><?= te(BUSINESS_FIELDS[$key][0]) ?></dt><dd><?= e(business_display($key,$val)) ?></dd></div><?php endforeach; ?></dl>
<?php $v=$pending['value'];if ((isset($v['intro']) && $v['intro']<$v['standard']*.7) || (isset($v['threshold']) && $v['credit']*$v['rate']>$v['threshold']*20) || ($v['multiplier'] ?? 1)>3): ?><p role="status"><?= te('This offers a high benefit. Check the cost before confirming.') ?></p><?php endif; ?>
<form method="post" data-submit-once><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="scope" value="<?= $scope ?>"><input type="hidden" name="token" value="<?= e($_SESSION['business_review']['token']) ?>"><div class="business-actions">
    <a class="btn btn-secondary" href="<?= e(mypark_page_url($businessPage . '?' . http_build_query(['tab'=>$tab,'scope'=>$scope,'subject'=>$subject]))) ?>"><?= te('Cancel') ?></a>
    <button name="action" value="confirm"><?= te('Confirm changes') ?></button>
</div></form>
</div>
<?php elseif (isset($refund)): ?>
<div class="business-review"><p><?= te('Confirm refund') ?> #<?= $id ?> · <?= e(business_money($b['paid_amount_cents'])) ?> + <?= e(business_money($b['incentive']['parking_credit'])) ?> <?= te('Parking credit') ?> · <?= e($refund['reason']) ?></p>
<form method="post"><input type="hidden" name="tab" value="reports"><input type="hidden" name="booking" value="<?= $id ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="token" value="<?= e($refund['token']) ?>"><div class="business-actions">
    <a class="btn btn-secondary" href="<?= e($tabUrl('reports')) ?>"><?= te('Cancel') ?></a>
    <button name="action" value="confirm_refund"><?= te('Confirm refund') ?></button>
</div></form></div>
<?php else: ?>
<?php if (in_array($tab,['pricing','campaign','reports','audit','access'],true)): ?>
<form method="get" class="business-fields business-filter"><input type="hidden" name="tab" value="<?= e($tab) ?>">
<?php if ($tab!=='access'): ?><label><?= te('Parking location') ?><select name="scope"><?php foreach (($global?[0=>'All locations']:[])+array_column($locations,'name','id') as $k=>$label): ?><option value="<?= e($k) ?>" <?= $scope===$k?'selected':'' ?>><?= te($label) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if ($subjects!==['default'=>'']): ?><label><?= te(match($tab){'access'=>'Administrator','pricing'=>'Parking zone',default=>'Campaign'}) ?><select name="subject"><?php foreach ($subjects as $k=>$label): ?><option value="<?= e($k) ?>" <?= (string)$k===$subject || ($k==='new' && !isset($subjects[$subject]))?'selected':'' ?>><?= te($label) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if ($tab==='audit'): ?><label><?= te('Search changes') ?><input name="q" value="<?= e($search) ?>"></label><?php endif; ?>
<button class="btn-secondary"><?= te('Show') ?></button></form>
<?php endif; ?>
<?php if ($tab==='reports'): ?><p><?= te('All-time recorded activity. Promotion commitments are for the current month.') ?></p>
<dl class="business-results"><?php foreach (business_metrics($scope,time()) as $label=>$n): ?><div><dt><?= te($label) ?></dt><dd><?= e($n) ?></dd></div><?php endforeach; ?></dl>
<?php if ($super): ?><details><summary><?= te('Refund a parking payment') ?></summary><form method="post" class="business-fields"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="tab" value="reports"><label><?= te('Booking number') ?><input type="number" name="booking" min="1" required></label><label><?= te('Reason') ?><input name="reason" required maxlength="500"></label><button name="action" value="refund"><?= te('Review refund') ?></button></form></details><?php endif; ?>
<?php elseif ($tab==='audit'): ?>
<div class="business-history">
<?php $hasAuditRows = false; foreach (array_reverse(MyParkData::$records['business_rules']) as $r):
if (($scope && $r['scope_id']!==$scope) || !business_allowed($actor,'audit',$r['scope_id'])) continue;
$subjectLabel = match ($r['kind']) {
    'pricing' => t($r['subject'] === 'zone_b' ? 'Zone B' : 'Zone A'),
    'campaign' => $r['new_value']['name'] ?? '',
    'access' => $names[$r['subject']] ?? '',
    default => '',
};
$summary=implode(' · ',array_filter([
    t(BUSINESS_RIGHTS[$r['kind']] ?? 'Admin permissions'),
    $subjectLabel,
    $names[$r['actor_id']] ?? t('System'),
    $r['reason'],
]));
if (stripos($summary,$search)===false) continue;
$hasAuditRows = true; ?>
<details><summary><span><?= e($summary) ?></span><time datetime="<?= e(date(DATE_ATOM, $r['changed_at'])) ?>"><?= e(date('d M Y', $r['changed_at'])) ?></time></summary><p><?= te('Saved') ?> <?= e(date('d M Y H:i',$r['changed_at'])) ?> · <?= te('Effective') ?> <?= e(date('d M Y H:i',$r['effective_at'] ?: $r['changed_at'])) ?> MYT · <?= e($locations[$r['scope_id']]['name'] ?? t('All locations')) ?></p>
<?php foreach ($r['new_value'] as $key=>$v): ?><p><?= te(BUSINESS_FIELDS[$key][0]) ?> · <?= e(isset($r['old_value'][$key])?business_display($key,$r['old_value'][$key]):'—') ?> → <?= e(business_display($key,$v)) ?></p><?php endforeach; ?></details><?php endforeach; ?>
<?php if (!$hasAuditRows): ?><p class="muted"><?= te('No changes match these filters.') ?></p><?php endif; ?>
</div>
<?php else: ?>
<form method="post" class="business-edit"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="revision" value="<?= $revision ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="scope" value="<?= $scope ?>"><input type="hidden" name="subject" value="<?= e($subject) ?>">
<?php foreach ($fieldGroups as $groupLabel => $keys): ?>
<section class="business-fields-group">
<h3><?= te($groupLabel) ?></h3>
<div class="business-fields">
<?php foreach ($keys as $key): $val=$rule[$key]; [$label,$type]=BUSINESS_FIELDS[$key];$spec=BUSINESS_FIELDS[$key]; ?>
<?php if (in_array($type,['locations','rights'],true)): ?><fieldset class="business-options"><legend><?= te($label) ?></legend><?php if ($type==='locations'): ?><small><?= te('Leave empty to include all locations in scope.') ?></small><?php endif; ?><?php foreach (business_choices($key,$actor,$scope) as $k=>$name): ?><label class="business-check"><input type="checkbox" name="<?= e($key) ?>[]" value="<?= e($k) ?>" <?= in_array($k,$val,true)?'checked':'' ?>><?= te($name) ?></label><?php endforeach; ?></fieldset>
<?php elseif ($type==='switch'): ?><label class="business-check"><input type="checkbox" name="<?= e($key) ?>" value="1" <?= $val?'checked':'' ?>><?= te($label) ?></label>
<?php elseif (in_array($type,['type','status'],true)): ?><label><?= te($label) ?><select name="<?= e($key) ?>"><?php foreach (business_choices($key,$actor,$scope) as $k=>$name): ?><option value="<?= e($k) ?>" <?= $val===$k?'selected':'' ?>><?= te($name) ?></option><?php endforeach; ?></select></label>
<?php else: ?><label><?= te($label) ?><input name="<?= e($key) ?>" value="<?= e($type==='money'?number_format($val/100,2,'.',''):$val) ?>" type="<?= e(in_array($type,['money','integer'],true)?'number':$type) ?>" <?= isset($spec[2])?'min="'.($spec[2]/($type==='money'?100:1)).'" max="'.($spec[3]/($type==='money'?100:1)).'"':'' ?> <?= $type==='money'?'step="0.01"':'' ?> <?= $type==='date'?'':'required' ?>></label><?php endif; endforeach; ?>
</div>
</section>
<?php endforeach; ?>
<section class="business-fields-group business-publish">
<h3><?= te('Review and publish') ?></h3>
<div class="business-fields">
<label><?= te('Effective from (MYT)') ?><input type="datetime-local" name="effective"><small><?= te('Leave empty to apply after confirmation.') ?></small></label>
<label><?= te('Reason for change') ?><input name="reason" maxlength="500" required></label></div>
<button><?= te('Review changes') ?></button>
</section></form>
<?php endif; endif; ?></section>
</div>
</div>
<?php if ($pageFragment) exit; ?>
<script src="assets/js/page-navigation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(); ?>
