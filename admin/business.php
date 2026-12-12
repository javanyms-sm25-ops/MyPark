<?php
const MYPARK_ADMIN_PAGE=true;
require dirname(__DIR__).'/includes/bootstrap.php';
require_admin();
$accessPage = defined('MYPARK_ADMIN_PERMISSIONS_PAGE');
if ($accessPage && me()['role'] !== 'superadmin') {
    http_response_code(403);
    exit(te('Permission required'));
}
require_once dirname(__DIR__).'/includes/business-management.php';
require_once dirname(__DIR__).'/includes/business-report.php';
require_once dirname(__DIR__).'/includes/business-period-report.php';
require_once dirname(__DIR__).'/includes/parking-pricing.php';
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
    if (in_array($key, ['global', ...BUSINESS_RETIRED_TABS], true)) continue;
    if (business_allowed($actor,$key,0) || (in_array($key,['pricing','campaign','reports','audit'],true) && $locations && in_array($key,$rights,true))) $tabs[$key]=$label;
}
if (!$accessPage && $_SERVER['REQUEST_METHOD'] === 'GET' && in_array($_GET['tab'] ?? null, BUSINESS_RETIRED_TABS, true)) {
    $destination = $tabs ? mypark_current_page() : mypark_portal_home($actor['role']);
    header('Location: ' . mypark_page_url($destination), true, 302);
    exit;
}
if ($super) $tabs['access']='Admin permissions';
$tab = $accessPage ? 'access' : ($_POST['tab'] ?? $_GET['tab'] ?? array_key_first($tabs));
if (!is_string($tab) || !isset($tabs[$tab])) { http_response_code(403); exit(te('Permission required')); }
$accessEditor = $tab === 'access';
$accessPath = 'superadmin/admin-permissions.php';
if ($accessEditor && !$accessPage && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $query = isset($_GET['subject']) && is_string($_GET['subject']) ? '?' . http_build_query(['subject' => $_GET['subject']]) : '';
    header('Location: ' . mypark_page_url($accessPath . $query), true, 302);
    exit;
}
$global=business_allowed($actor,$tab === 'refunds' ? 'reports' : $tab,0);
$scope=(int)($_POST['scope'] ?? $_GET['scope'] ?? ($global?0:array_key_first($locations)));
if ((!$scope && !$global) || ($scope && !isset($locations[$scope]))) {http_response_code(403);exit(te('Permission required'));}
$reportNow = time();
$reportFilter = $tab === 'reports' ? business_report_filter($_GET, $reportNow) : null;
$reportActivity = $reportFilter !== null && $reportFilter['mode'] !== 'all'
    ? business_report_activity($scope, $reportFilter) : null;
$export = $_GET['export'] ?? null;
if ($export !== null && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($tab !== 'reports' || !in_array($export, ['pdf', 'xlsx'], true)) {
        http_response_code(400);
        exit(te('Invalid action.'));
    }
    require_once dirname(__DIR__) . '/includes/business-report-download.php';
    try {
        business_download_report($export, $scope, $scope ? $locations[$scope]['name'] : t('All locations'), $reportNow, $reportFilter, $reportActivity);
    } catch (RuntimeException $exception) {
        error_log('MyPark financial report export: ' . $exception->getMessage());
        http_response_code(500);
        exit(te('Could not generate financial report.'));
    }
    exit;
}
$pricing = $tab === 'pricing';
$pricingZones = $pricing ? array_map('parking_lot_zone', $locations) : [];
$subjects=match($tab) {
    'pricing' => $scope
        ? array_intersect_key(business_choices('zones', $actor, $scope), array_flip([$pricingZones[$scope]]))
        : business_choices('zones', $actor, $scope),
    'access'=>array_column(array_filter(MyParkData::$records['users'],static fn($a)=>$a['role']==='admin'),'name','id'),
    default=>['default'=>''],
};
if ($tab==='campaign') {
    $subjects=[];
    foreach (MyParkData::$records['business_rules'] as $r) if ($r['kind']==='campaign' && $r['scope_id']===$scope) $subjects[$r['subject']]=$r['new_value']['name'];
    $subjects['new']='New campaign';
}
$subject=(string)($_POST['subject'] ?? $_GET['subject'] ?? array_key_first($subjects));
if (($pricing || $accessEditor) && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($subjects[$subject])) {
    $subject = (string)array_key_first($subjects);
}
$pricingLocation = $scope ? $locations[$scope]['name'] : t('All locations');
$affectedLocations = $pricing ? ($scope ? 1 : count(array_keys($pricingZones, $subject, true))) : 0;
if ($pricing && isset($_GET['price_preview']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $hourly = business_parse_amount('hourly', $_GET['hourly'] ?? null);
        $daily = business_parse_amount('daily', $_GET['daily'] ?? null);
        if ($daily < $hourly) business_reject('The daily maximum must cover at least one hour.');
        echo json_encode(business_price_samples($hourly, $daily));
    } catch (RuntimeException $exception) {
        http_response_code(422);
        echo json_encode(['error' => t($exception->getMessage())]);
    }
    exit;
}
$pending=null;$error='';$input=$_POST;
$revision=count(MyParkData::$records['business_rules']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_csrf(['zones','locations','rights']);
    unset($input['csrf']);
    try {
        $action=$_POST['action'] ?? '';
        if ($action==='refund' || $action==='confirm_refund') {
            if (!$super || $tab !== 'refunds') business_reject('Permission required',403);
            $id=(int)($_POST['booking'] ?? 0);
            $b=array_column(MyParkData::$records['bookings'],null,'id')[$id] ?? [];
            $refundAmounts = $b && (!$scope || $b['lot_id'] === $scope) && in_array($b['status'], ['completed', 'cancelled'], true)
                ? parking_refund_amounts($b) : null;
            if ($refundAmounts === null) business_reject('No eligible payment for this booking.');
            if ($action==='confirm_refund') {
                $review=$_SESSION['business_refund'] ?? [];
                if (($review['actor'] ?? null)!==$actor['id'] || ($review['id'] ?? null)!==$id || !hash_equals($review['token'],$_POST['token'] ?? '')) business_reject('Review the refund again.',409);
                business_refund($id,$actor,$review['reason']); unset($_SESSION['business_refund']);
                flash(['type' => 'success', 'message' => 'Parking payment refunded.']); header('Location: business.php?' . http_build_query(['tab' => 'refunds', 'scope' => $scope, 'booking_search' => $id]), true, 303); exit;
            }
            $reason=trim($_POST['reason'] ?? '');
            if (!$reason || strlen($reason)>500) business_reject('Enter a refund reason.');
            $refund=$_SESSION['business_refund']=['id'=>$id,'actor'=>$actor['id'],'reason'=>$reason,'token'=>bin2hex(random_bytes(16))];
        } elseif (in_array($action, ['confirm', 'confirm_global_pricing'], true)) {
            $saved=$_SESSION['business_review'] ?? [];
            if (($saved['actor'] ?? null)!==$actor['id'] || ($saved['revision'] ?? null)!==$revision ||
                !hash_equals($saved['token'],$_POST['token'] ?? '') || $saved['expires']<time()) business_reject('Settings changed or review expired. Review again.',409);
            if (in_array($saved['input']['tab'] ?? null, BUSINESS_RETIRED_TABS, true)) {
                business_reject('Settings changed or review expired. Review again.', 409);
            }
            $change=business_validate($saved['input'],$actor);
            $updatesDefault = $change['kind'] === 'pricing' && !$change['scope'];
            if ($updatesDefault !== ($action === 'confirm_global_pricing')) {
                business_reject('Confirm that you want to update the default for all locations.');
            }
            business_write($change['kind'],$change['subject'],$change['scope'],$change['value'],$actor,$change['effective'],$change['reason']);
            unset($_SESSION['business_review']);
            $saveMessage = $change['kind'] === 'pass'
                ? ($change['effective'] > time()
                    ? t('Pass changes scheduled for {time} MYT.', ['time' => date('d M Y, H:i', $change['effective'])])
                    : 'Pass changes are now active for new purchases.')
                : 'Business settings saved.';
            flash(['type' => 'success', 'message' => $saveMessage]);
            $destination = $change['kind'] === 'access'
                ? mypark_page_url($accessPath . '?' . http_build_query(['subject' => $change['subject']]))
                : 'business.php?' . http_build_query(['tab'=>$change['kind'],'subject'=>$change['subject'],'scope'=>$change['scope']]);
            header('Location: ' . $destination, true, 303);
            exit;
        } elseif ($action==='review') {
            if ((string)$revision!==($input['revision'] ?? '')) business_reject('Settings changed. Reload the form.',409);
            if ($pricing && !isset($subjects[$subject])) business_reject('Choose a parking zone.');
            $pending=business_validate($input,$actor);
            $_SESSION['business_review']=['input'=>$input,'actor'=>$actor['id'],'revision'=>$revision,'token'=>bin2hex(random_bytes(16)),'expires'=>time()+600];
        } else business_reject('Invalid action.');
    } catch (RuntimeException $ex) { $error=$ex->getMessage();http_response_code(in_array($ex->getCode(),[403,409,422],true)?$ex->getCode():500); }
}
$subject=$tab==='campaign' && $subject==='new'?bin2hex(random_bytes(8)):$subject;
$rule=isset(BUSINESS_DEFAULTS[$tab])?business_value($tab,$subject,$scope):[];
$nextPass = null;
if ($tab === 'pass') {
    foreach (MyParkData::$records['business_rules'] as $revisionRow) {
        if ($revisionRow['kind'] !== 'pass' || $revisionRow['subject'] !== 'default' || $revisionRow['scope_id'] !== 0
            || $revisionRow['effective_at'] <= $reportNow) continue;
        if ($nextPass === null || $revisionRow['effective_at'] <= $nextPass['effective_at']) $nextPass = $revisionRow;
    }
}
if ($pricing && $subject !== '' && !business_revision('pricing', $subject, $scope)) {
    $rule = ['enabled' => 1] + business_rates($subject, $scope);
}
$names=array_column(MyParkData::$records['users'],'name','id');
$fieldGroups = match ($tab) {
    'pricing' => ['Rate and availability' => ['enabled', 'hourly', 'daily']],
    'pass' => [
        'Pricing and validity' => ['enabled', 'standard', 'days'],
        'First pass offer' => ['offer', 'intro', 'from', 'until'],
    ],
    'rewards' => [
        'Earning and redemption' => ['enabled', 'rate', 'threshold', 'credit', 'welcome'],
    ],
    'campaign' => [
        'Campaign details' => ['name', 'description', 'status', 'type'],
        'Benefit and limits' => ['discount', 'multiplier', 'budget', 'limit'],
        'Availability' => ['locations', 'from', 'until', 'from_time', 'until_time'],
    ],
    'access' => ['Admin permissions' => ['rights']],
    default => [],
};
$navigationGroups = [
    'Pricing & availability' => ['pricing', 'pass'],
    'Rewards & promotions' => ['rewards'],
    'Reports' => ['reports', 'audit'],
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
    'reports' => 'Review recorded payments and promotion commitments.',
    'refunds' => 'Review cancellations and refunds credited to MyPark wallets.',
    'audit' => 'Check what changed, who saved it, and when it takes effect.',
    'access' => 'Choose which business settings each Admin can manage.',
];
$sectionIcons = [
    'pricing' => 'coins', 'pass' => 'pass',
    'rewards' => 'gift', 'campaign' => 'megaphone',
    'reports' => 'chart', 'refunds' => 'wallet', 'audit' => 'clock', 'access' => 'shield',
];
$businessPage = $accessEditor ? $accessPath : mypark_current_page();
$tabUrl = static fn(string $key): string => mypark_page_url($businessPage . '?' . http_build_query(['tab' => $key]));
if ($pageFragment) {
    header('X-MyPark-Page: business');
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . current_language());
} else {
    head($accessEditor ? 'Admin permissions' : 'Pricing & rewards');
}
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/business.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/business.css') ?>">
<link rel="stylesheet" href="assets/css/parking-prices.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-prices.css') ?>">
<?php require dirname(__DIR__) . '/includes/page-navigation-status.php'; ?>
<?php $dateRangeWithTime = true; require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/parking-prices-icons.php'; ?>
<div class="business-page business-workspace<?= $tab === 'reports' ? ' business-report-workspace' : '' ?>" data-ajax-page="business" data-ajax-post data-page-validate-first>
<?php if ($pageFragment) localized_flash(flash() ?? ''); ?>
<?php if ($accessEditor): ?>
    <a class="btn btn-secondary business-account-back" href="<?= e(mypark_page_url('admin/accounts.php')) ?>"><?= te('Back to Account Management') ?></a>
<?php endif; ?>
<div class="business-layout<?= $accessEditor ? ' business-layout-account' : '' ?>">
<?php if (!$accessEditor): ?>
<nav class="business-tabs" aria-label="<?= te('Business settings') ?>">
    <?php foreach ($navigationGroups as $group => $links): ?>
        <div class="business-nav-group">
            <p><?= te($group) ?></p>
            <ul>
                <?php foreach ($links as $key => $label): ?>
                    <li><a href="<?= e($tabUrl($key)) ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>><?= $priceIcon($sectionIcons[$key]) ?><span><?= te($label) ?></span></a></li>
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
<?php endif; ?>
<section class="business-panel" data-page-result>
    <header class="business-panel-title business-heading" <?= $pending || isset($refund) || $error ? '' : 'data-page-focus' ?>>
        <span class="business-icon"><?= $priceIcon($sectionIcons[$tab]) ?></span>
        <div>
            <h1><?= te($tabs[$tab]) ?></h1>
            <p><?= te($sectionDescriptions[$tab]) ?></p>
        </div>
    </header>
<?php if ($error): ?><p class="business-warning" role="alert"><?= te($error) ?></p><?php endif; ?>
<?php if ($pending):
    $updatesDefault = $pending['kind'] === 'pricing' && !$pending['scope'];
?>
<div class="business-review business-surface" data-page-focus>
<h2><span class="business-icon"><?= $priceIcon('summary') ?></span><?= te('Review changes') ?></h2>
<dl class="business-review-meta">
    <?php if ($pricing): ?>
    <div><dt><?= te('Parking location') ?></dt><dd><?= e($pricingLocation) ?></dd></div>
    <div><dt><?= te('Parking zone') ?></dt><dd><?= te($subjects[$subject]) ?></dd></div>
    <?php endif; ?>
    <?php if ($accessEditor): ?><div><dt><?= te('Administrator') ?></dt><dd><?= e($subjects[$pending['subject']] ?? '') ?></dd></div><?php endif; ?>
    <div><dt><?= te('Reason for change') ?></dt><dd><?= e($pending['reason']) ?></dd></div>
    <div><dt><?= te('Effective from (MYT)') ?></dt><dd><?= ($pending['kind'] === 'pass' && ($input['effective'] ?? '') === '') ? te('After confirmation') : e(date('d M Y, H:i',$pending['effective'])) ?></dd></div>
</dl>
<?php $reviewFields = array_intersect_key($pending['value'], array_fill_keys(array_merge(...array_values($fieldGroups)), true)); ?>
<dl class="business-results"><?php foreach ($reviewFields as $key=>$val): ?><div><dt><?= te(BUSINESS_FIELDS[$key][0]) ?></dt><dd><?= e(business_display($key,$val)) ?></dd></div><?php endforeach; ?></dl>
<?php $v=$pending['value'];if ((isset($v['intro']) && $v['intro']<$v['standard']*.7) || (isset($v['threshold']) && $v['credit']*$v['rate']>$v['threshold']*20) || ($v['multiplier'] ?? 1)>3): ?><p role="status"><?= te('This offers a high benefit. Check the cost before confirming.') ?></p><?php endif; ?>
<?php if ($updatesDefault): ?>
<p class="pricing-scope-note" id="pricing-scope-note"><?= te('This updates the default rate for the selected zone. Locations with their own rate keep that rate.') ?></p>
<?php endif; ?>
<form method="post" data-submit-once>
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <input type="hidden" name="scope" value="<?= $scope ?>">
    <input type="hidden" name="token" value="<?= e($_SESSION['business_review']['token']) ?>">
    <div class="business-actions">
        <a class="btn btn-secondary" href="<?= e(mypark_page_url($businessPage . '?' . http_build_query(['tab'=>$tab,'scope'=>$scope,'subject'=>$subject]))) ?>"><?= te('Cancel') ?></a>
        <button type="submit" name="action" value="<?= $updatesDefault ? 'confirm_global_pricing' : 'confirm' ?>"<?= $updatesDefault ? ' aria-describedby="pricing-scope-note"' : '' ?>>
            <?= te(match (true) {
                $updatesDefault => 'Update default rate',
                $pending['kind'] === 'pass' => $pending['effective'] > time() ? 'Schedule pass changes' : 'Publish pass changes',
                default => 'Confirm changes',
            }) ?>
        </button>
    </div>
</form>
</div>
<?php elseif (isset($refund)): ?>
<div class="business-review business-surface" data-page-focus><h2><span class="business-icon"><?= $priceIcon('wallet') ?></span><?= te('Confirm refund') ?></h2><p> #<?= $id ?> · <?= e($refund['reason']) ?> · <?= te('Returned to wallet') ?> <?= e(business_money($refundAmounts['cash'])) ?><?php if ($refundAmounts['reward']): ?> · <?= te('Parking credit restored') ?> <?= e(business_money($refundAmounts['reward'])) ?><?php endif; ?></p>
<form method="post"><input type="hidden" name="tab" value="refunds"><input type="hidden" name="scope" value="<?= $scope ?>"><input type="hidden" name="booking" value="<?= $id ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="token" value="<?= e($refund['token']) ?>"><div class="business-actions">
    <a class="btn btn-secondary" href="<?= e($tabUrl('refunds') . '&scope=' . $scope) ?>"><?= te('Cancel') ?></a>
    <button name="action" value="confirm_refund"><?= te('Confirm refund') ?></button>
</div></form></div>
<?php elseif ($pricing): ?>
<?php require dirname(__DIR__) . '/includes/parking-prices-view.php'; ?>
<?php elseif ($accessEditor && !$subjects): ?>
<p class="business-surface"><?= te('No Admin accounts to manage.') ?></p>
<?php else: ?>
<?php if (in_array($tab,['campaign','reports','refunds','audit','access'],true)):
    $usesLocationPicker = in_array($tab, ['reports', 'audit'], true);
    $scopeFieldId = $tab === 'reports' ? 'financial-scope' : 'audit-scope';
?>
<section class="business-surface business-filter-card">
<h2 id="business-filter-title"<?= $tab === 'reports' ? ' class="validation-sr-only"' : '' ?>><span class="business-icon"><?= $priceIcon('filter') ?></span><?= te('Filters') ?></h2>
<form method="get" class="business-fields business-filter" aria-labelledby="business-filter-title" <?= $usesLocationPicker ? 'data-page-auto-submit' : '' ?>><input type="hidden" name="tab" value="<?= e($tab) ?>">
<?php if ($usesLocationPicker): ?>
    <div class="business-location-picker monthly-employee-picker" data-business-location-picker>
        <label for="<?= e($scopeFieldId) ?>"><?= te('Parking location') ?></label>
        <select id="<?= e($scopeFieldId) ?>" name="scope" data-select-search="off">
            <?php if ($global): ?><option value="0" <?= $scope === 0 ? 'selected' : '' ?>><?= te('All locations') ?></option><?php endif; ?>
            <?php foreach ($locations as $lot): ?>
                <option value="<?= e($lot['id']) ?>" data-city="<?= e($lot['city'] ?? '') ?>" data-state="<?= e($lot['state'] ?? '') ?>"
                    <?= $scope === (int)$lot['id'] ? 'selected' : '' ?>><?= te($lot['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="monthly-employee-field table-search-field" hidden>
            <input type="search" id="<?= e($scopeFieldId) ?>-search" data-monthly-search autocomplete="off"
                placeholder="<?= te('Search name, city or state') ?>">
            <button type="button" class="monthly-employee-toggle" aria-label="<?= te('Show parking locations') ?>" tabindex="-1" hidden></button>
        </div>
        <div class="monthly-employee-popup" hidden>
            <ul id="<?= e($scopeFieldId) ?>-options" role="listbox" aria-label="<?= te('Parking location') ?>"></ul>
            <p class="monthly-employee-empty" role="status" hidden><?= te('No matching parking locations.') ?></p>
        </div>
    </div>
<?php elseif ($tab !== 'access'): ?>
    <label><?= te('Parking location') ?><select name="scope"><?php foreach (($global?[0=>'All locations']:[])+array_column($locations,'name','id') as $k=>$label): ?><option value="<?= e($k) ?>" <?= $scope===$k?'selected':'' ?>><?= te($label) ?></option><?php endforeach; ?></select></label>
<?php endif; ?>
<?php if ($subjects!==['default'=>'']): ?><label><?= te(match($tab){'access'=>'Administrator','pricing'=>'Parking zone',default=>'Campaign'}) ?><select name="subject"><?php foreach ($subjects as $k=>$label): ?><option value="<?= e($k) ?>" <?= (string)$k===$subject || ($k==='new' && !isset($subjects[$subject]))?'selected':'' ?>><?= te($label) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if ($tab === 'reports'): ?>
    <label><?= te('Reporting period') ?>
        <select name="period" id="financial-period">
            <?php foreach (['day' => 'By day', 'month' => 'By month', 'year' => 'By year', 'all' => 'All time'] as $mode => $label): ?>
                <option value="<?= $mode ?>" <?= $reportFilter['mode'] === $mode ? 'selected' : '' ?>><?= te($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label for="financial-date"><?= te('Date (MYT)') ?>
        <input type="date" id="financial-date" name="date" data-single-date data-page-filter-date value="<?= e($reportFilter['selectedDate']) ?>">
    </label>
<?php elseif ($tab === 'refunds'): ?>
    <label><?= te('Booking number') ?><input type="search" name="booking_search" value="<?= e(is_string($_GET['booking_search'] ?? null) ? $_GET['booking_search'] : '') ?>"></label>
<?php elseif ($tab === 'audit'): ?><label><?= te('Search changes') ?><input name="q" value="<?= e($search) ?>"></label><?php endif; ?>
<button type="submit" class="btn-secondary"<?= $tab === 'reports' ? ' data-financial-apply' : '' ?>><?= te('Show') ?></button></form>
</section>
<?php endif; ?>
<?php if ($tab === 'reports'): ?>
<?php require dirname(__DIR__) . '/includes/business-financial-view.php'; ?>
<?php elseif ($tab === 'refunds'): ?>
<?php require dirname(__DIR__) . '/includes/business-refunds-view.php'; ?>
<?php elseif ($tab==='audit'): ?>
<?php require dirname(__DIR__) . '/includes/business-audit-view.php'; ?>
<?php else: ?>
<?php if ($nextPass !== null): ?>
<div class="business-surface business-pass-scheduled" role="status">
    <strong><?= te('Scheduled pass changes') ?></strong>
    <p><?= te('On {time} MYT, the standard price becomes {amount} and the pass is valid for {days} days.', [
        'time' => date('d M Y, H:i', $nextPass['effective_at']),
        'amount' => business_money($nextPass['new_value']['standard']),
        'days' => $nextPass['new_value']['days'],
    ]) ?></p>
    <p><?= te('The form shows the rates currently in effect.') ?></p>
</div>
<?php endif; ?>
<form method="post" class="business-edit<?= $tab === 'rewards' ? ' business-edit--rewards' : '' ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="revision" value="<?= $revision ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="scope" value="<?= $scope ?>"><input type="hidden" name="subject" value="<?= e($subject) ?>">
<?php if ($tab === 'rewards'): ?>
  <?php foreach (['multiplier', 'from_time', 'until_time'] as $preservedKey): ?>
    <input type="hidden" name="<?= e($preservedKey) ?>" value="<?= e($rule[$preservedKey]) ?>">
  <?php endforeach; ?>
<?php endif; ?>
<?php foreach ($fieldGroups as $groupLabel => $keys): ?>
<section class="business-fields-group business-surface">
<h2><span class="business-icon"><?= $priceIcon($sectionIcons[$tab]) ?></span><?= te($groupLabel) ?></h2>
<div class="business-fields">
<?php foreach ($keys as $key): $val=$rule[$key]; [$label,$type]=BUSINESS_FIELDS[$key];$spec=BUSINESS_FIELDS[$key]; ?>
<?php if (in_array($type,['locations','rights'],true)): ?><fieldset class="business-options"><legend><?= te($label) ?></legend><?php if ($type==='locations'): ?><small><?= te('Leave empty to include all locations in scope.') ?></small><?php endif; ?><?php foreach (business_choices($key,$actor,$scope) as $k=>$name): ?>
    <?php if ($type === 'rights' && in_array($k, BUSINESS_RETIRED_TABS, true)): ?>
        <?php if (in_array($k, $val, true)): ?><input type="hidden" name="rights[]" value="<?= e($k) ?>"><?php endif; ?>
        <?php continue; ?>
    <?php endif; ?>
    <label class="business-check"><input type="checkbox" name="<?= e($key) ?>[]" value="<?= e($k) ?>" <?= in_array($k,$val,true)?'checked':'' ?>><?= te($name) ?></label><?php endforeach; ?></fieldset>
<?php elseif ($type==='switch'): ?><label class="business-switch"><input type="checkbox" role="switch" name="<?= e($key) ?>" value="1" <?= $val?'checked':'' ?>><span class="business-switch-track" aria-hidden="true"></span><strong><?= te($label) ?></strong></label>
<?php elseif (in_array($type,['type','status'],true)): ?><label><?= te($label) ?><select name="<?= e($key) ?>"><?php foreach (business_choices($key,$actor,$scope) as $k=>$name): ?><option value="<?= e($k) ?>" <?= $val===$k?'selected':'' ?>><?= te($name) ?></option><?php endforeach; ?></select></label>
<?php else: ?><label<?= $type === 'date' ? ' for="business-field-' . e($key) . '"' : '' ?>><?= te($label) ?><input <?= $type === 'date' ? 'id="business-field-' . e($key) . '" data-single-date' : '' ?> name="<?= e($key) ?>" value="<?= e($type==='money'?number_format($val/100,2,'.',''):$val) ?>" type="<?= e(in_array($type,['money','integer'],true)?'number':$type) ?>" <?= isset($spec[2])?'min="'.($spec[2]/($type==='money'?100:1)).'" max="'.($spec[3]/($type==='money'?100:1)).'"':'' ?> <?= $type==='money'?'step="0.01"':'' ?> <?= $type==='date'?'':'required' ?>></label><?php endif; endforeach; ?>
</div>
</section>
<?php endforeach; ?>
<section class="business-fields-group business-publish business-surface">
<h2><span class="business-icon"><?= $priceIcon('calendar') ?></span><?= te('Review and publish') ?></h2>
<div class="business-fields">
<label for="business-effective"><?= te('Effective from (MYT)') ?>
    <input type="datetime-local" id="business-effective" name="effective" data-single-date-time aria-describedby="business-effective-hint" value="<?= e(is_string($input['effective'] ?? null) ? $input['effective'] : '') ?>">
    <small id="business-effective-hint"><?= te('Leave empty to apply after confirmation.') ?></small>
</label>
<label><?= te('Reason for change') ?><textarea name="reason" maxlength="500" rows="2" required></textarea></label>
</div>
</section>
<div class="business-action-bar"><button><?= te('Review changes') ?></button></div>
</form>
<?php endif; endif; ?></section>
</div>
</div>
<?php if ($pageFragment) exit; ?>
<script src="assets/js/parking-prices.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-prices.js') ?>" defer></script>
<script src="assets/js/monthly-employee-picker.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/monthly-employee-picker.js') ?>" defer></script>
<script src="assets/js/page-navigation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(); ?>
