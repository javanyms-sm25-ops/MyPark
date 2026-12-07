<?php
const MYPARK_ADMIN_PAGE=true;
require dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/work-patrol.php';
require_once dirname(__DIR__).'/includes/patrol-route-view.php';
require_admin();
header('Cache-Control: private, no-store');
$actor=me(); $db=mypark_database(); $now=time();
$ready=patrol_ready($db);
$sites=attendance_locations($db,$actor);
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
<section class="card patrol-panel">
  <h1>Work patrols</h1>
  <p><?= $actor['role']==='superadmin'?'All authorised locations':'Your assigned locations' ?> · Malaysia time</p>
  <?php if (!$ready): ?><p>Apply the Smart Patrol database migration to see duty and patrol records.</p><?php endif; ?>
  <form action="admin/patrol.php" method="get" class="patrol-filters" data-date-range>
    <label>From <input type="date" id="patrol-from" name="from" value="<?= e($from) ?>" data-date-range-start required></label>
    <label>Through <input type="date" id="patrol-to" name="to" value="<?= e($to) ?>" data-date-range-end required></label>
    <label>Location <select name="site"><option value="0">All authorised locations</option>
      <?php foreach (attendance_locations($db,$actor) as $loc): ?><option value="<?= e($loc['id']) ?>" <?= $loc['id']===$site?'selected':'' ?>><?= e($loc['name']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Staff ID <input type="number" name="staff" min="0" value="<?= $staff?e($staff):'' ?>" placeholder="All staff"></label>
    <button class="btn">Apply filters</button>
  </form>
</section>
<?php if ($ready): ?>
<section class="card patrol-panel"><h2>On duty now <span class="patrol-count"><?= count($duty) ?></span></h2>
  <p class="muted">Sharing status refreshes with this page. Breaks and check-outs end live sharing.</p>
  <?php if (!$duty): ?><p>No checked-in staff at these locations.</p><?php endif; ?>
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
</section>
<?php if ($row): ?>
<section class="card patrol-panel" id="patrol-route"><h2>Patrol details</h2>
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
<section class="card patrol-panel"><h2>Patrol history</h2>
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
<?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/work-patrol.js?v=<?= filemtime(dirname(__DIR__).'/assets/js/work-patrol.js') ?>" defer></script>
<?php foot(); ?>
