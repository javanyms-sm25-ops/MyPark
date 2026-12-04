<?php
require_once __DIR__ . '/attendance-actions.php';

$now = time();
$today = date('Y-m-d', $now);
$shift = $nextShift = $todayHoliday = $status = null;
$isDayOff = true;
$shiftUnavailable = false;
try {
    $db = mypark_database();
    $todayHoliday = operational_holidays($db, $today, $today)[$today] ?? null;
    $shifts = attendance_rows($db, $actor,
        's.shift_date = ? OR (s.shift_date < ? AND (s.ends_at > ? OR COALESCE(r.corrected_in, r.checked_in) >= ?))',
        [$today, $today, $now, $now - 86400], evidence: false);
    foreach ($shifts as $candidate) {
        if ($candidate['shift_date'] === $today) $shift = $candidate;
        // An unfinished overnight shift can still need a check-out.
        if (attendance_can_check_out($candidate, $now)
            || ($candidate['shift_date'] !== $today && $candidate['ends_at'] > $now)) {
            $shift = $candidate;
            break;
        }
    }
    $status = $shift !== null ? attendance_status($shift, $now) : null;
    $isDayOff = $shift === null || in_array($status, ['leave', 'holiday'], true);
    if ($isDayOff) $nextShift = attendance_next_shift($db, $actor, $now);
} catch (PDOException $error) {
    $shiftUnavailable = true;
    error_log('MyPark could not load the staff dashboard shift.');
}

$canCheckOut = $shift !== null && attendance_can_check_out($shift, $now);
$canCheckIn = !$canCheckOut && $shift !== null && attendance_can_check_in($shift, $now);
$hasAttendanceAction = $canCheckIn || $canCheckOut;
$attendanceUrl = 'staff/attendance.php';
$attendanceAction = 'View schedule';
if ($shift !== null) {
    $statusLabel = in_array($status, ['on_time', 'late'], true) ? 'Checked in' : ATTENDANCE_LABELS[$status];
}
if (!$isDayOff) {
    [$checkedIn, $checkedOut] = attendance_times($shift);
    $attendanceAction = $canCheckOut ? 'Check Out' : ($canCheckIn ? 'Check In' : 'View Attendance Details');
    $attendanceUrl .= '?shift=' . $shift['id'] . ($hasAttendanceAction ? '#attendance-action' : '#shift-attendance');
} elseif ($shiftUnavailable) {
    $attendanceAction = 'Open My Attendance';
    $attendanceUrl .= '#shift-attendance';
} else {
    $calendarQuery = ['view' => 'calendar'];
    if ($nextShift !== null) {
        $calendarQuery += ['month' => substr($nextShift['shift_date'], 0, 7), 'workday' => $nextShift['shift_date']];
    }
    $attendanceUrl .= '?' . http_build_query($calendarQuery) . '#attendance-calendar';
}

$displayShift = $isDayOff ? $nextShift : $shift;
$holidayName = $shift['operational_holiday'] ?? $todayHoliday;
if ($displayShift !== null) {
    $startFormat = date('Y-m-d', $displayShift['starts_at']) === date('Y-m-d', $displayShift['ends_at']) ? 'H:i' : 'j M, H:i';
    $shiftHours = date($startFormat, $displayShift['starts_at']) . ' – ' . date($startFormat, $displayShift['ends_at']) . ' MYT';
}
?>
<div class="staff-dashboard-top">
  <section class="staff-card staff-shift-card" aria-labelledby="staff-shift-title">
    <div class="staff-shift-heading">
      <h2 id="staff-shift-title"><?= te($shift !== null && $shift['shift_date'] !== $today ? 'Previous shift' : 'Today’s shift') ?></h2>
      <?php if ($shift !== null): ?>
        <span class="staff-badge staff-shift-status staff-shift-status--<?= e($status) ?>"><?= te($statusLabel) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($isDayOff): ?>
      <p class="staff-shift-message">
        <?php if ($shiftUnavailable): ?>
          <?= te('Attendance is temporarily unavailable. Please try again.') ?>
        <?php elseif ($status === 'leave'): ?>
          <?= te('Your leave is approved for this shift.') ?>
        <?php elseif ($holidayName !== null): ?>
          <?= e($holidayName) ?> · <?= te('Staff are off on public holidays.') ?>
        <?php else: ?>
          <?= te('You have no scheduled shift today.') ?>
        <?php endif; ?>
      </p>
      <?php if ($nextShift !== null): ?>
        <h3 class="staff-next-shift">
          <?= te('Next scheduled shift') ?>
          <time datetime="<?= e($nextShift['shift_date']) ?>"><?= e(date('D, j M Y', $nextShift['starts_at'])) ?></time>
        </h3>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($displayShift !== null): ?>
      <dl class="staff-shift-facts">
        <div><dt><?= te('Assigned Location') ?></dt><dd><?= e($displayShift['lot_name']) ?></dd></div>
        <div><dt><?= te('Scheduled shift') ?></dt><dd><?= e($shiftHours) ?></dd></div>
        <?php if ($displayShift['break_starts_at'] !== null && $displayShift['break_ends_at'] !== null): ?>
          <div><dt><?= te('Lunch break') ?></dt><dd><?= e(attendance_break_label($displayShift['break_starts_at'], $displayShift['break_ends_at'], $displayShift['starts_at'])) ?></dd></div>
        <?php endif; ?>
        <?php if (($checkedIn ?? null) !== null): ?>
          <div><dt><?= te('Check In') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $checkedIn)) ?>"><?= e(date('j M, H:i', $checkedIn)) ?> MYT</time></dd></div>
        <?php endif; ?>
        <?php if (($checkedOut ?? null) !== null): ?>
          <div><dt><?= te('Check Out') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $checkedOut)) ?>"><?= e(date('j M, H:i', $checkedOut)) ?> MYT</time></dd></div>
        <?php endif; ?>
      </dl>
      <?php if ($shift !== null && $status === 'scheduled' && $now < $shift['starts_at'] - 1800): ?>
        <p class="staff-shift-message"><?= te('Check-in opens at {time} MYT.', ['time' => date('j M, H:i', $shift['starts_at'] - 1800)]) ?></p>
      <?php endif; ?>
    <?php endif; ?>
    <div class="staff-shift-actions">
      <a class="staff-button<?= $hasAttendanceAction ? '' : ' staff-secondary' ?>" href="<?= e($attendanceUrl) ?>"><?= te($attendanceAction) ?></a>
      <a class="staff-shift-leave" href="<?= e(mypark_page_anchor('leave-requests')) ?>"><?= te('Leave requests') ?></a>
    </div>
  </section>
  <section class="staff-card staff-dashboard-actions" aria-labelledby="staff-quick-actions">
    <h2 id="staff-quick-actions"><?= te('Quick actions') ?></h2>
    <a class="staff-button<?= $hasAttendanceAction ? ' staff-secondary' : '' ?>" href="staff/dashboard.php?page=vehicles#lookup-plate">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4 4"/></svg>
      <?= te('Look up a vehicle') ?>
    </a>
    <a class="staff-button staff-secondary" href="staff/dashboard.php?page=maintenance#staff-new">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10.3 4.6a2 2 0 0 1 3.4 0l7 12.1a2 2 0 0 1-1.7 3H5a2 2 0 0 1-1.7-3zM12 9v4m0 3h.01"/></svg>
      <?= te('Report a parking issue') ?>
    </a>
  </section>
</div>
