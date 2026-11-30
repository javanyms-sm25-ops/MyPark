<?php
require_once __DIR__ . '/attendance-actions.php';

$now = time();
$today = date('Y-m-d', $now);
$shift = null;
$shiftUnavailable = false;
try {
    $db = mypark_database();
    $todayHoliday = operational_holidays($db, $today, $today)[$today] ?? null;
    $shifts = attendance_rows($db, $actor,
        's.shift_date = ? OR (s.shift_date < ? AND (s.ends_at > ? OR COALESCE(r.corrected_in, r.checked_in) >= ?))',
        [$today, $today, $now, $now - 86400], evidence: false);
    foreach ($shifts as $candidate) {
        if ($candidate['shift_date'] === $today) $shift = $candidate;
        // An unfinished overnight shift still needs a check-out.
        if (attendance_can_check_out($candidate, $now)
            || ($candidate['shift_date'] !== $today && $candidate['ends_at'] > $now)) {
            $shift = $candidate;
            break;
        }
    }
} catch (PDOException $error) {
    $shiftUnavailable = true;
    error_log('MyPark could not load the staff dashboard shift.');
}

$attendanceUrl = 'staff-attendance.php';
$attendanceAction = 'Open My Attendance';
$attendanceAnchor = '#shift-attendance';
?>
<div class="staff-dashboard-top">
  <section class="staff-card staff-shift-card" aria-labelledby="staff-shift-title">
    <div class="staff-shift-heading">
      <h2 id="staff-shift-title"><?= te($shift !== null && $shift['shift_date'] !== $today ? 'Previous shift' : 'Today’s shift') ?></h2>
      <?php if ($shift !== null):
          [$checkedIn, $checkedOut] = attendance_times($shift);
          $status = attendance_status($shift, $now);
          $statusLabel = in_array($status, ['on_time', 'late'], true) ? 'Checked in' : ATTENDANCE_LABELS[$status];
          $attendanceUrl .= '?shift=' . (int)$shift['id'];
          if (attendance_can_check_out($shift, $now)) {
              $attendanceAction = 'Check Out';
          } elseif (attendance_can_check_in($shift, $now)) {
              $attendanceAction = 'Check In';
          } else {
              $attendanceAction = 'View Attendance Details';
          }
          if (in_array($attendanceAction, ['Check In', 'Check Out'], true)) $attendanceAnchor = '#attendance-action';
          $startFormat = date('Y-m-d', $shift['starts_at']) === date('Y-m-d', $shift['ends_at']) ? 'H:i' : 'd M, H:i';
      ?>
        <span class="staff-badge staff-shift-status staff-shift-status--<?= e($status) ?>"><?= te($statusLabel) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($shift !== null): ?>
      <dl class="staff-shift-facts">
        <div><dt><?= te('Assigned Location') ?></dt><dd><?= e($shift['lot_name']) ?></dd></div>
        <div><dt><?= te('Scheduled shift') ?></dt><dd><?= e(date($startFormat, $shift['starts_at'])) ?> – <?= e(date($startFormat, $shift['ends_at'])) ?> MYT</dd></div>
        <?php if ($shift['break_starts_at'] !== null): ?>
          <div><dt><?= te('Lunch break') ?></dt><dd><?= e(attendance_break_label($shift['break_starts_at'], $shift['break_ends_at'], $shift['starts_at'])) ?></dd></div>
        <?php endif; ?>
        <?php if ($checkedIn !== null): ?>
          <div><dt><?= te('Check In') ?></dt><dd><?= e(date('d M, H:i', $checkedIn)) ?> MYT</dd></div>
        <?php endif; ?>
        <?php if ($checkedOut !== null): ?>
          <div><dt><?= te('Check Out') ?></dt><dd><?= e(date('d M, H:i', $checkedOut)) ?> MYT</dd></div>
        <?php endif; ?>
      </dl>
      <?php if ($status === 'scheduled' && $now < $shift['starts_at'] - 1800): ?>
        <p><?= te('Check-in opens at {time} MYT.', ['time' => date('d M, H:i', $shift['starts_at'] - 1800)]) ?></p>
      <?php endif; ?>
    <?php elseif (!empty($todayHoliday)): ?>
      <p><?= e($todayHoliday) ?> · <?= te('Staff are off on public holidays.') ?></p>
    <?php else: ?>
      <p><?= te($shiftUnavailable ? 'Attendance is temporarily unavailable. Please try again.' : 'You have no scheduled shift today.') ?></p>
    <?php endif; ?>
    <a class="staff-button<?= $attendanceAnchor === '#shift-attendance' ? ' staff-secondary' : '' ?>" href="<?= e($attendanceUrl . $attendanceAnchor) ?>"><?= te($attendanceAction) ?></a>
  </section>
  <section class="staff-card staff-dashboard-actions" aria-labelledby="staff-quick-actions">
    <h2 id="staff-quick-actions"><?= te('Quick actions') ?></h2>
    <a class="staff-button staff-secondary" href="staff.php?page=vehicles#lookup-plate"><?= te('Look up a vehicle') ?></a>
    <a class="staff-button staff-secondary" href="staff.php?page=maintenance#staff-new"><?= te('Report a parking issue') ?></a>
  </section>
</div>
