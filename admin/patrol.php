<?php
const MYPARK_ADMIN_PAGE=true;
require dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/work-patrol.php';
require_once dirname(__DIR__).'/includes/patrol-route-view.php';
require_admin();
header('Cache-Control: private, no-store');
$actor=me(); $db=mypark_database(); $now=time();
$ready=patrol_ready($db);
$authorisedSites=attendance_locations($db,$actor);
$sites=$authorisedSites;
$site=filter_var($_GET['site']??0,FILTER_VALIDATE_INT);
$staff=filter_var($_GET['staff']??0,FILTER_VALIDATE_INT);
if ($site===false || $staff===false || $site<0 || $staff<0 || ($site && !isset($sites[$site]))) {
    http_response_code(403); exit('This filter is outside your access.');
}
$from=$_GET['from']??date('Y-m-d',strtotime('-7 days',$now));
$to=$_GET['to']??date('Y-m-d',$now);
if (!attendance_date($from)||!attendance_date($to)||$from>$to||strtotime($to)-strtotime($from)>90*86400) {
    http_response_code(422); exit('Select valid dates within a 90-day period.');
}
$filters=compact('site','staff','from','to');
if ($site) $sites=array_intersect_key($sites,[$site=>true]);
$history=$ready?patrol_list($db,$actor,array_keys($sites),strtotime($from),strtotime($to.' +1 day'),$staff):[];
$detail=filter_var($_GET['patrol']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$row=$detail?(array_column($history,null,'id')[$detail]??null):null;
if (isset($_GET['patrol']) && !$row) { http_response_code(404); exit('Patrol not found for these assigned locations and filters.'); }
$staffNames=array_column(MyParkData::$records['users'],'name','id');
$duty=$ready?array_filter(patrol_duty($db,$now),static fn($s)=>isset($sites[$s['lot_id']]) && (!$staff || $s['staff_id']===$staff)):[];
head('Work patrols');
?>
<link rel="stylesheet" href="assets/css/work-patrol.css?v=<?= filemtime(dirname(__DIR__).'/assets/css/work-patrol.css') ?>">
<div class="patrol-management">
<section class="card patrol-panel patrol-management-header">
  <div class="patrol-management-title">
    <span class="patrol-setup-icon" aria-hidden="true"><svg class="patrol-icon" viewBox="0 0 24 24"><path d="M12 22s7-3 7-9V5l-7-3-7 3v8c0 6 7 9 7 9Z"/><path d="m9 12 2 2 4-4"/></svg></span>
    <div><h1>Work patrols</h1>
  <p><?= $actor['role']==='superadmin'?'All authorised locations':'Your assigned locations' ?> · MYT</p></div>
  </div>
  <?php if (!$ready): ?><p>Apply the Smart Patrol database migration to see duty and patrol records.</p><?php endif; ?>
  <form action="admin/patrol.php" method="get" class="patrol-filters" data-date-range>
    <label>From <input type="date" id="patrol-from" name="from" value="<?= e($from) ?>" data-date-range-start required></label>
    <label>Through <input type="date" id="patrol-to" name="to" value="<?= e($to) ?>" data-date-range-end required></label>
    <label class="patrol-location-filter">Location <select name="site" data-select-search="off"><option value="0">All authorised locations</option>
      <?php foreach ($authorisedSites as $loc): ?><option value="<?= e($loc['id']) ?>" <?= $loc['id']===$site?'selected':'' ?>><?= e($loc['name']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Staff ID <input type="number" name="staff" min="0" value="<?= $staff?e($staff):'' ?>" placeholder="All staff"></label>
    <div class="patrol-filter-actions">
      <button type="submit" class="btn">Apply filters</button>
      <?php if (array_intersect_key($_GET, $filters)): ?><a class="btn btn-secondary" href="admin/patrol.php"><?= te('Clear filters') ?></a><?php endif; ?>
    </div>
  </form>
</section>
<?php if ($ready): ?>
<section class="card patrol-panel patrol-live" aria-labelledby="patrol-duty-title">
  <div class="patrol-section-heading">
    <h2 id="patrol-duty-title">On duty now</h2>
    <span class="patrol-count"><?= count($duty) ?> <?= te('Staff') ?></span>
  </div>
  <?php if (!$duty): ?>
  <p class="muted">No checked-in staff match these filters.</p>
  <?php else: ?>
  <p class="muted">Sharing status updates when you refresh. Breaks and check-outs end sharing.</p>
  <ul class="patrol-duty">
  <?php foreach ($duty as $s):
    $p=patrol_current($db,(int)$s['staff_id']);
    $info=patrol_payload($p,$s,$now);
    $break=patrol_on_break($s,$now);
    $label=match (true) {
        $break=>'On break',
        $info['sharing']=>'Sharing work location',
        $info['state']==='paused'=>'Patrol paused · GPS off',
        $info['state']==='active' && $info['mode']==='gps'=>'On patrol · No current GPS reading',
        $info['state']==='active'=>'On patrol · GPS off',
        default=>'Checked in · GPS off',
    }; ?>
    <li><div><strong><?= e($staffNames[$s['staff_id']]??'Staff') ?></strong> · <?= e(attendance_staff_id($s['staff_id'])) ?>
      <small><?= e($s['lot_name']) ?><?= $info['simulated']?' · Simulated':'' ?></small></div>
      <span class="patrol-badge" data-tone="<?= $break || $info['state']==='paused'?'warning':($info['sharing']?'success':'neutral') ?>"><?= e($label) ?></span></li>
  <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php if ($row): ?>
<section class="card patrol-panel" id="patrol-route">
  <div class="patrol-section-heading">
    <h2>Patrol details</h2>
    <a class="btn btn-secondary" href="<?= e('admin/patrol.php?' . http_build_query($filters) . '#patrol-history') ?>">Back to patrol history</a>
  </div>
  <p><?= e($staffNames[$row['staff_id']]??'Staff') ?> · <?= e($sites[$row['lot_id']]['name']) ?> · <?= e(date('j M Y, H:i',$row['started_at'])) ?> MYT</p>
  <?php $summary=patrol_payload($row,array_column(patrol_duty($db,$now,(int)$row['staff_id']),null,'id')[$row['shift_id']]??null,$now); ?>
  <dl class="patrol-summary">
    <div><dt>Status</dt><dd><span class="patrol-badge" data-tone="<?= $summary['sharing']?'success':($summary['state']==='paused'?'warning':'neutral') ?>"><?= e($summary['sharing']?'Sharing work location':ucfirst($summary['state'])) ?></span></dd></div>
    <div><dt>Duration</dt><dd><?= e(patrol_duration($summary['seconds'])) ?></dd></div>
    <div><dt>Estimated distance</dt><dd><?= $summary['metres']?e($summary['metres'].' m'):'—' ?></dd></div>
    <div><dt>Inspections</dt><dd><?= e($row['inspections']) ?></dd></div>
  </dl>
  <?php patrol_route_view(patrol_routes($db,$row['id'],$now),(bool)$row['simulated']); ?>
  <h3>Recorded vehicle inspections</h3>
  <ul class="patrol-events">
  <?php foreach (attendance_query($db,'SELECT checked_at,result FROM work_patrol_inspections WHERE patrol_id=? ORDER BY checked_at DESC LIMIT 100',[$row['id']])->fetchAll() as $item): ?>
    <li><?= e(date('H:i',$item['checked_at'])) ?> · <?= e(STAFF_PARKING_CHECK_LABELS[$item['result']]??$item['result']) ?></li>
  <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<section class="card patrol-panel patrol-history-panel" id="patrol-history" aria-labelledby="patrol-history-title">
  <div class="patrol-section-heading">
    <h2 id="patrol-history-title">Patrol history</h2>
    <span class="patrol-count"><?= te('{count} records', ['count'=>count($history)]) ?></span>
  </div>
  <?php if ($history): ?><p class="muted patrol-table-hint"><?= te('Swipe the table to see more columns.') ?></p><?php endif; ?>
  <?php require dirname(__DIR__).'/includes/patrol-history-table.php'; ?>
</section>
<?php foreach (['staff_fines'=>'Verified parking compounds','staff_maintenance'=>'Maintenance reports'] as $collection=>$label): ?>
<section class="card patrol-panel"><h2><?= e($label) ?></h2>
  <ul class="patrol-events">
    <?php
    $matches=array_filter(MyParkData::$records[$collection]??[],static function ($r) use ($sites,$staff,$from,$to,$row,$collection){
        if (!isset($sites[$r['lot_id']]) || ($staff && $r['created_by']!==$staff) || !empty($r['deleted_at'])
            || ($collection==='staff_fines' && empty($r['parking_evidence']))
            || ($row && ($r['patrol_id']??null)!==$row['id'])) return false;
        $day=date('Y-m-d',strtotime($r['created_at']));
        return $day>=$from && $day<=$to;
    });
    foreach (array_slice(array_reverse($matches),0,50) as $r): ?>
    <li><strong><?= e($r['code']) ?></strong> · <?= e($r['title']??$r['violation']) ?> · <?= e($sites[$r['lot_id']]['name']) ?> · <?= e($r['status']) ?></li>
    <?php endforeach; ?>
    <?php if (!$matches): ?><li>No records for these filters.</li><?php endif; ?>
  </ul>
</section>
<?php endforeach; ?>
<?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/work-patrol.js?v=<?= filemtime(dirname(__DIR__).'/assets/js/work-patrol.js') ?>" defer></script>
<?php foot(); ?>
