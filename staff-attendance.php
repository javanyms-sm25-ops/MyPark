<?php
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/attendance-actions.php';

require_once __DIR__ . '/includes/attendance-view.php';
require_once __DIR__ . '/includes/attendance-report.php';
require_once __DIR__ . '/includes/attendance-report-view.php';

require_login();
$actor = me();
if ($actor['role'] !== 'staff') {
    http_response_code(403);
    exit(te('Only employees can record attendance.'));
}
header('Cache-Control: private, no-store');
header('Permissions-Policy: camera=(self), geolocation=(self), microphone=()');
$now = time();
$today = date('Y-m-d', $now);
$error = '';
$selected = null;
$history = [];
$calendar = null;
$calendarView = ($_GET['view'] ?? '') === 'calendar';
$monthlyRequest = $calendarView && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['shift'])
    && ($_SERVER['HTTP_X_MYPARK_MONTHLY_ATTENDANCE'] ?? '') === '1';
$month = date('Y-m', $now);
$workday = '';
$page = 'staff-attendance.php';
try {
    $db = attendance_db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $shiftId = attendance_int($_POST['shift_id'] ?? null);
        $action = $_POST['action'] ?? '';
        try {
            $message = match ($action) {
                'check_in', 'check_out', 'exception' => attendance_capture($db, $actor, $shiftId, $action, $_POST, time()),
                'correction' => attendance_correct($db, $actor, $shiftId, $_POST, time()),
                'reply' => attendance_reply($db, $actor, $shiftId, $_POST, time()),
                default => throw new RuntimeException('Invalid attendance action.', 400),
            };
            flash($message);
            $back = $calendarView ? array_filter(array_intersect_key($_GET, array_flip(['view', 'month', 'workday'])), 'is_string') : [];
            header('Location: ' . attendance_report_links($back, $page, ['shift' => $shiftId]) . '#shift-attendance', true, 303);
            exit;
        } catch (RuntimeException $failure) {
            $error = attendance_error($failure);
        }
    }
    if (!$monthlyRequest) {
        $todayHoliday = operational_holidays($db, $today, $today)[$today] ?? null;
        $history = attendance_rows($db, $actor, 's.shift_date BETWEEN ? AND ?', [date('Y-m-d', strtotime('-30 days', $now)), $today]);
        if (isset($shiftId) || isset($_GET['shift'])) {
            $selected = attendance_row($db, $actor, $shiftId ?? attendance_int($_GET['shift']));
        } else {
            foreach ($history as $row) {
                if ($row['shift_date'] === $today) $selected = $row;
                if (($row['starts_at'] <= $now && $row['ends_at'] > $now)
                    || attendance_can_check_in($row, $now) || attendance_can_check_out($row, $now)) {
                    $selected = $row;
                    break;
                }
            }
        }
    }
    if ($calendarView) {
        $month = attendance_report_month($_GET['month'] ?? null, $now);
        $workday = $_GET['workday'] ?? '';
        if ($workday !== '' && (!attendance_date($workday) || !str_starts_with($workday, $month . '-'))) {
            throw new RuntimeException('Choose a date in the selected calendar month.', 422);
        }
        $calendar = attendance_calendar($db, $actor, [], [$actor['id'] => $actor], (string)$actor['id'], $month, $now, '', $workday);
    }
} catch (RuntimeException $failure) {
    if ($error === '') $error = attendance_error($failure);
}

if ($monthlyRequest) {
    header('X-MyPark-Monthly-Attendance: 1');
    require __DIR__ . '/includes/attendance-monthly-panel.php';
    exit;
}

head('My Attendance');
?>
<link rel="stylesheet" href="assets/css/employee-attendance.css">
<div class="employee-attendance">
  <div class="staff-page-heading">
    <div><h1><?= te('My Attendance') ?></h1><p><?= te('Record your shift and review your attendance in Malaysia time.') ?></p></div>
    <div class="attendance-actions">
      <a class="btn btn-secondary" href="#attendance-history"><?= te('View Attendance History') ?></a>
      <a class="btn btn-secondary" href="staff-attendance.php?view=calendar#attendance-calendar"><?= te('Monthly Calendar') ?></a>
    </div>
  </div>
  <?php if ($error !== ''): ?><p class="attendance-notice" role="alert"><?= te($error) ?></p><?php endif; ?>
  <section class="staff-card" id="shift-attendance" aria-labelledby="shift-attendance-heading" data-attendance-location-messages
    data-location-working="<?= te('Getting your current location. Allow access if your browser asks.') ?>"
    data-location-refining="<?= te('Location found with ±{accuracy} m accuracy. Looking for a more precise reading…') ?>"
    data-location-approximate="<?= te('Location accuracy is too low. Best reading ±{accuracy} m, required ±{limit} m. Retry outdoors or submit for review.') ?>"
    data-location-denied="<?= te('Location access is blocked. Allow it in your browser and device settings, then try again, or submit for review.') ?>"
    data-location-failed="<?= te('Your device could not get a location. Move to a spot with a better signal and try again, or submit for review.') ?>"
    data-location-unavailable="<?= te('Location is unavailable in this browser or connection. Open MyPark over HTTPS or on localhost, or submit for review.') ?>"
    data-retry-location="<?= te('Retry location') ?>"
    data-submitting="<?= te('Saving attendance…') ?>">
    <div class="attendance-heading">
      <div><h2 id="shift-attendance-heading"><?= te($selected && $selected['shift_date'] !== $today ? 'Shift Attendance' : 'Today’s Attendance') ?></h2>
        <p><?= e($actor['name']) ?> · <?= e(attendance_staff_id($actor['id'])) ?></p></div>
      <?php if ($selected):
          $shiftStatus = attendance_status($selected, $now);
          $statusText = in_array($shiftStatus, ['on_time', 'late'], true) ? 'Checked in' : ATTENDANCE_LABELS[$shiftStatus];
      ?>
        <span class="attendance-badge attendance-<?= e($shiftStatus) ?>"><?= te($statusText) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($selected): ?>
      <?php
        $row = $selected;
        $photoUrl = 'api/attendance-photo.php?shift=' . $row['id'];
        $requests = attendance_query($db, 'SELECT * FROM attendance_requests WHERE shift_id = ? ORDER BY id DESC', [$row['id']])->fetchAll();
        [$clockIn, $clockOut] = attendance_times($row);
        $canCheckIn = attendance_can_check_in($row, $now);
        $canCheckOut = attendance_can_check_out($row, $now);
        $locationAccuracy = $canCheckIn || $canCheckOut ? ($row['accuracy_m'] ?? attendance_settings($db)['accuracy_m']) : null;
      ?>
      <dl class="attendance-facts">
        <div><dt><?= te('Assigned Location') ?></dt><dd><?= e($row['lot_name']) ?></dd></div>
        <div><dt><?= te('Scheduled shift') ?></dt><dd><?= e(attendance_clock($row['starts_at'])) ?> – <?= e(attendance_clock($row['ends_at'])) ?> MYT</dd></div>
        <?php if ($row['break_starts_at'] !== null): ?>
          <div><dt><?= te('Lunch break') ?></dt><dd><?= e(attendance_break_label($row['break_starts_at'], $row['break_ends_at'], $row['starts_at'])) ?></dd></div>
        <?php endif; ?>
        <?php if ($clockIn !== null): ?><div><dt><?= te('Check In') ?></dt><dd><?= e(attendance_clock($clockIn)) ?> MYT</dd></div><?php endif; ?>
        <?php if ($clockOut !== null): ?><div><dt><?= te('Check Out') ?></dt><dd><?= e(attendance_clock($clockOut)) ?> MYT</dd></div><?php endif; ?>
      </dl>
      <?php if ($shiftStatus === 'holiday'): ?>
        <p class="attendance-workflow-feedback"><?= e($row['operational_holiday']) ?> · <?= te('Staff are off on public holidays.') ?></p>
      <?php elseif ($shiftStatus === 'pending'): ?>
        <p class="attendance-workflow-feedback" role="status"><?= te('This attendance record is awaiting supervisor review.') ?></p>
      <?php elseif (!$canCheckIn && $shiftStatus === 'scheduled' && $now < $row['starts_at'] - 1800): ?>
        <p class="attendance-workflow-feedback"><?= te('Check-in opens at {time} MYT.', ['time' => attendance_clock($row['starts_at'] - 1800)]) ?></p>
      <?php endif; ?>
      <?php if ($canCheckIn || $canCheckOut): ?>
        <div class="attendance-workflow">
          <h3><?= te($canCheckIn ? 'Check in for this shift' : 'Check out of this shift') ?></h3>
          <ol class="attendance-workflow-steps" aria-label="<?= te('Attendance steps') ?>">
            <?php if ($canCheckIn): ?><li data-attendance-step="photo" aria-current="step"><?= te('Take a photo') ?></li><?php endif; ?>
            <li data-attendance-step="location" <?= $canCheckOut ? 'aria-current="step"' : '' ?>><?= te('Confirm location') ?></li>
            <li data-attendance-step="submit"><?= te('Submit attendance') ?></li>
          </ol>
          <p class="attendance-location-note"><?= te('MyPark asks your device for its current location when you submit a check-in or check-out.') ?></p>
      <?php endif; ?>
      <?php if ($canCheckIn): ?>
        <form id="attendance-action" tabindex="-1" method="post" class="attendance-controls" data-attendance-camera data-attendance-location data-location-accuracy="<?= e($locationAccuracy) ?>"
          data-camera-working="<?= te('Opening the camera…') ?>"
          data-camera-failed="<?= te('Camera unavailable. Request an exception below or allow camera access and try again.') ?>"
          data-photo-ready="<?= te('Photo ready. Submit your check-in to record your location.') ?>">
          <?= attendance_fields('check_in', $row['id']) ?>
          <input type="hidden" name="photo">
          <button type="button" class="staff-button" data-start-camera data-retake="<?= te('Retake photo') ?>" hidden><?= te('Open camera') ?></button>
          <video class="attendance-preview" data-attendance-video autoplay muted playsinline hidden aria-label="<?= te('Live camera preview') ?>"></video>
          <img class="attendance-preview" data-attendance-preview hidden alt="<?= te('Captured attendance photo preview') ?>">
          <div class="attendance-actions">
            <button class="staff-button" type="button" data-take-photo hidden><?= te('Capture photo') ?></button>
            <button class="staff-button staff-secondary" type="button" data-cancel-camera hidden><?= te('Cancel camera') ?></button>
            <button class="staff-button" type="submit" data-submit-photo hidden><?= te('Submit check-in') ?></button>
            <button class="staff-button staff-secondary" type="button" data-submit-without-location hidden><?= te('Submit for review') ?></button>
          </div>
          <p data-capture-status role="status" hidden></p>
          <noscript><p><?= te('Enable JavaScript to take a photo, or request an exception below.') ?></p></noscript>
        </form>
        <details class="attendance-details">
          <summary><?= te('Camera unavailable? Request an exception') ?></summary>
          <p><?= te('Your check-in time will be recorded and sent for review.') ?></p>
          <form method="post" class="attendance-controls" data-attendance-location data-location-accuracy="<?= e($locationAccuracy) ?>">
            <?= attendance_fields('exception', $row['id']) ?>
            <label><?= te('Reason') ?><textarea name="reason" maxlength="500" required></textarea></label>
            <div class="attendance-actions">
              <button class="staff-button" type="submit"><?= te('Send check-in for review') ?></button>
              <button class="staff-button staff-secondary" type="button" data-submit-without-location hidden><?= te('Submit for review') ?></button>
            </div>
            <p data-capture-status role="status" hidden></p>
          </form>
        </details>
      <?php endif; ?>
      <?php if ($canCheckOut): ?>
        <form id="attendance-action" tabindex="-1" method="post" class="attendance-controls" data-attendance-location data-location-accuracy="<?= e($locationAccuracy) ?>">
          <?= attendance_fields('check_out', $row['id']) ?>
          <div class="attendance-actions">
            <button class="staff-button" type="submit"><?= te('Check Out') ?></button>
            <button class="staff-button staff-secondary" type="button" data-submit-without-location hidden><?= te('Submit for review') ?></button>
          </div>
          <p data-capture-status role="status" hidden></p>
          <noscript><p><?= te('Location cannot be captured without JavaScript. Your check-out will be sent for review.') ?></p></noscript>
        </form>
      <?php endif; ?>
      <?php if ($canCheckIn || $canCheckOut): ?></div><?php endif; ?>
      <?php
        $staffAttendanceSummaryShown = true;
        require __DIR__ . '/includes/attendance-detail.php';
      ?>
      <?php if ($row['review_status'] !== 'pending' && $now >= $row['starts_at'] - 1800 && !attendance_leave($row) && ($shiftStatus !== 'holiday')): ?>
        <details class="attendance-details">
          <summary><?= te('Request Attendance Correction') ?></summary>
          <p><?= te('Enter the time you want reviewed, using Malaysia time. Leave the other field blank if it is correct.') ?></p>
          <form method="post" class="attendance-controls">
            <?= attendance_fields('correction', $row['id']) ?>
            <div class="attendance-fields">
              <label><?= te('Proposed check-in') ?><input type="datetime-local" name="proposed_in"></label>
              <label><?= te('Proposed check-out') ?><input type="datetime-local" name="proposed_out"></label>
            </div>
            <label><?= te('Reason') ?><textarea name="reason" maxlength="500" required></textarea></label>
            <button class="staff-button"><?= te('Send correction request') ?></button>
          </form>
        </details>
      <?php endif; ?>
    <?php elseif ($error === ''): ?>
      <p><?= e(date('d M Y', $now)) ?> · <?= attendance_badge(!empty($todayHoliday) ? 'holiday' : 'rest') ?></p><p><?= !empty($todayHoliday) ? e($todayHoliday) . ' · ' . te('Staff are off on public holidays.') : te('You have no scheduled shift today.') ?></p>
    <?php endif; ?>
  </section>

  <?php if ($calendarView) require __DIR__ . '/includes/attendance-monthly-panel.php'; ?>

  <section class="staff-card" id="attendance-history" aria-labelledby="attendance-history-heading">
    <h2 id="attendance-history-heading"><?= te('Attendance History') ?></h2>
    <p><?= te('Your shifts from the last 31 calendar days.') ?></p>
    <?php
    $view = ajax_table_view('attendance-history', $history, [
        'shift_date' => 'Date', 'lot_name' => 'Assigned Location', 'in' => 'Check In', 'out' => 'Check Out',
        'duration' => 'Working duration', 'status' => 'Attendance status', 'in_zone' => 'Location status', 'actions' => 'Details',
    ], [
        'values' => static function (array $entry) use ($now): array {
            [$in, $out] = attendance_times($entry);
            return $entry + ['in' => $in, 'out' => $out,
                'duration' => $in === null || $out === null ? null : max(0, $out - $in),
                'status' => attendance_status($entry, $now)];
        },
        'filter' => ['label' => 'Attendance status', 'field' => 'status', 'choices' => ['' => 'All statuses']
            + array_intersect_key(ATTENDANCE_LABELS, array_flip(['pending', 'rejected', 'checked_out', 'on_time', 'late', 'leave', 'missing', 'scheduled']))],
        'empty' => $error === '' ? 'No shifts to show yet.' : 'Attendance history is unavailable.',
    ]);
    ajax_table_begin($view);
    ?>
      <div class="attendance-table" tabindex="0" role="region" aria-label="<?= te('Attendance History') ?>"><table>
        <?php ajax_table_head($view); ?>
        <tbody><?php foreach ($view['rows'] as $entry): [$in, $out] = attendance_times($entry); ?>
          <tr><th scope="row"><?= e($entry['shift_date']) ?></th><td><?= e($entry['lot_name']) ?></td>
            <td><?= e(attendance_clock($in)) ?></td><td><?= e(attendance_clock($out)) ?></td><td><?= e(attendance_duration($entry)) ?></td>
            <td><?= attendance_badge(attendance_status($entry, $now)) ?></td><td><?= attendance_badge($entry['in_zone']) ?></td>
            <td><a class="btn btn-secondary" href="staff-attendance.php?shift=<?= $entry['id'] ?>#shift-attendance"><?= te('View details') ?></a></td></tr>
        <?php endforeach; ajax_table_empty($view); ?></tbody>
      </table></div>
    <?php ajax_table_end($view); ?>
  </section>
</div>
<script src="assets/js/employee-attendance.js" defer></script>
<?php if ($calendarView) require __DIR__ . '/includes/month-picker-dialog.php'; ?>
<?php foot(false); ?>
