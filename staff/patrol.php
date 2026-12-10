<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/work-patrol.php';
require_once dirname(__DIR__) . '/includes/patrol-route-view.php';
require_login();
if (me()['role']!=='staff') { http_response_code(403); exit('Staff access only.'); }
header('Cache-Control: private, no-store');
header('Permissions-Policy: geolocation=(self)');
$db=mypark_database();
$ready=patrol_ready($db);
$now=time();
$actor=me();
$shift=$ready?(patrol_duty($db,$now,(int)$actor['id'])[0]??null):null;
$scheduled=$ready && !$shift ? (attendance_rows($db,$actor,'s.starts_at <= ? AND s.ends_at > ?',[$now,$now],
    evidence: false,limit: 1)[0]??null) : null;
$next=$ready && !$shift && !$scheduled ? attendance_next_shift($db,$actor,$now) : null;
$displayShift=$shift??$scheduled??$next;
$current=$ready?patrol_current($db,(int)$actor['id']):null;
$initial=patrol_payload($current,$shift,$now);
$onBreak=$shift && patrol_on_break($shift,$now);
[$checkedIn,$checkedOut]=$scheduled ? attendance_times($scheduled) : [null,null];
$attendanceLabel=match(true) {
    (bool)$onBreak=>'On scheduled break',
    $shift!==null=>'Checked in',
    $checkedOut!==null=>'Checked out',
    $scheduled!==null && $checkedIn===null=>'Check-in required',
    $displayShift!==null && $displayShift===$next=>'Upcoming shift',
    default=>'Off duty',
};
[$noticeTitle,$noticeBody]=match(true) {
    (bool)$onBreak=>['Patrol paused for your break','You can resume when your scheduled break ends at '.date('H:i',$shift['break_ends_at']).' MYT.'],
    $checkedOut!==null=>['You’re checked out','Open My Attendance to see your next shift.'],
    $scheduled!==null && $checkedIn===null=>['Check in to start a patrol','Open My Attendance to check in for this shift.'],
    default=>['No active shift','You can start a patrol after checking in during your assigned work time.'],
};
$sites=array_keys(array_column(MyParkData::$records['lots'],null,'id'));
$history=$ready?patrol_list($db,$actor,$sites,strtotime('-90 days',$now),$now+1,(int)$actor['id']):[];
$detail=filter_var($_GET['patrol']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$row=$detail?(array_column($history,null,'id')[$detail]??null):null;
if ($detail && !$row) http_response_code(404);
head('Smart Patrol');
?>
<link rel="stylesheet" href="assets/css/work-patrol.css?v=<?= filemtime(dirname(__DIR__).'/assets/css/work-patrol.css') ?>">
<div class="staff-page-heading">
  <div><h1>Smart Patrol</h1><p>Record vehicle checks and review your patrols during your assigned shift.</p></div>
</div>
<?php if (!$ready): ?>
  <section class="staff-card patrol-panel patrol-setup" aria-labelledby="patrol-setup-title">
    <span class="patrol-setup-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" class="patrol-icon"><path d="M5 17l5-9 4 5 5-8"/><circle cx="5" cy="17" r="2"/><circle cx="19" cy="5" r="2"/></svg>
    </span>
    <div class="patrol-setup-content">
      <div class="patrol-section-heading">
        <h2 id="patrol-setup-title"><?= te('Smart Patrol is unavailable') ?></h2>
        <span class="patrol-badge" data-tone="warning"><?= te('Setup pending') ?></span>
      </div>
      <p><?= te('Patrol recording and history will be available once your administrator finishes setup.') ?></p>
      <div class="patrol-actions">
        <a class="staff-button" href="staff/dashboard.php?page=vehicles"><?= te('Open Vehicle Lookup') ?></a>
        <a class="staff-button staff-secondary" href="staff/attendance.php"><?= te('Go to My Attendance') ?></a>
      </div>
    </div>
  </section>
<?php else: ?>
  <section class="staff-card patrol-panel" data-patrol data-endpoint="api/work-patrol.php" data-token="<?= e(csrf()) ?>">
    <script type="application/json" data-patrol-initial><?= json_encode($initial,JSON_THROW_ON_ERROR) ?></script>
    <div class="patrol-section-heading">
      <div>
        <h2><?= e($displayShift['lot_name']??'Your work shift') ?></h2>
        <?php if ($displayShift): ?>
          <p class="patrol-meta"><?= e(date('j M Y · H:i',$displayShift['starts_at']).' – '.date(
            date('Y-m-d',$displayShift['starts_at'])===date('Y-m-d',$displayShift['ends_at'])?'H:i':'j M H:i',$displayShift['ends_at'])) ?> MYT</p>
        <?php endif; ?>
      </div>
      <span class="patrol-badge" data-tone="<?= $shift && !$onBreak?'success':($scheduled || $onBreak?'warning':'neutral') ?>"><?= e($attendanceLabel) ?></span>
    </div>
    <?php if (!$initial['eligible']): ?>
      <div class="patrol-notice" data-patrol-ineligible>
        <svg viewBox="0 0 24 24" class="patrol-icon" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <div><strong><?= e($noticeTitle) ?></strong><p><?= e($noticeBody) ?></p></div>
        <a class="staff-button" href="staff/attendance.php">Go to My Attendance</a>
      </div>
    <?php endif; ?>
    <section class="patrol-sharing" aria-labelledby="patrol-sharing-title">
      <div class="patrol-section-heading">
        <h3 id="patrol-sharing-title">Work location sharing</h3>
        <span class="patrol-badge patrol-state" role="status" data-patrol-status data-tone="neutral">Location sharing off</span>
      </div>
      <p>Share your route while this tab is visible during your shift, or record inspections without GPS.</p>
      <details class="patrol-privacy"><summary>Who can see my route?</summary>
        <p>Assigned Operations Admins and Management can see it for seven days. You can pause or finish sharing at any time.</p>
      </details>
      <p class="patrol-stats" data-patrol-stats hidden></p>
      <div class="patrol-actions" aria-label="Patrol controls">
      <button class="staff-button staff-secondary" type="button" data-patrol-mode="manual" <?= $initial['eligible']?'':'disabled' ?>>Continue without GPS</button>
      <button class="staff-button staff-secondary" type="button" data-patrol-mode="gps" <?= $initial['eligible']?'':'disabled' ?>>Share work location</button>
      <button class="staff-button staff-secondary" type="button" data-patrol-action="pause" hidden>Pause</button>
      <button class="staff-button" type="button" data-patrol-action="finish" hidden>Finish patrol</button>
      </div>
      <p class="patrol-feedback" role="status" data-patrol-feedback></p>
    </section>
    <form class="patrol-inspect" data-patrol-inspect hidden>
      <label>Vehicle plate <input name="plate" maxlength="20" required></label>
      <button class="staff-button">Check and record inspection</button>
    </form>
    <p><a href="staff/dashboard.php?page=vehicles<?= $shift?'&amp;lot_id='.e($shift['lot_id']):'' ?>">Open Vehicle Lookup or issue a compound</a></p>
  </section>
  <?php if ($row): ?>
    <section class="staff-card patrol-panel" id="patrol-route"><h2>Your patrol route</h2>
      <?php patrol_route_view(patrol_routes($db,$row['id'],$now),(bool)$row['simulated']); ?>
    </section>
  <?php endif; ?>
  <section class="staff-card patrol-panel"><h2>Patrol history</h2>
    <?php require dirname(__DIR__).'/includes/patrol-history-table.php'; ?>
  </section>
<?php endif; ?>
<script src="assets/js/work-patrol.js?v=<?= filemtime(dirname(__DIR__).'/assets/js/work-patrol.js') ?>" defer></script>
<?php foot(); ?>

