<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/attendance-actions.php';
require_once dirname(__DIR__) . '/includes/staff-data.php';

require_once dirname(__DIR__) . '/includes/attendance-view.php';
require_once dirname(__DIR__) . '/includes/attendance-report.php';
require_once dirname(__DIR__) . '/includes/attendance-report-view.php';

require_login();
$actor = me();
if ($actor['role'] !== 'staff') {
    http_response_code(403);
    exit(te('Only employees can record attendance.'));
}
header('Cache-Control: private, no-store');
header('Permissions-Policy: camera=(self), geolocation=(self), microphone=()');
$leaveError = '';
$leaveSubmission = $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['action'] ?? '', ['leave_submit', 'leave_attach'], true);
if ($leaveSubmission) {
    try {
        $message = staff_change($actor, $_POST, $_FILES['leave_evidence'] ?? null);
        flash($message);
        header('Location: ' . mypark_page_url('staff/attendance.php#leave-requests'), true, 303);
        exit;
    } catch (RuntimeException $failure) {
        if (!in_array($failure->getCode(), [404, 409, 422], true)) throw $failure;
        $leaveError = $failure->getMessage();
        http_response_code($failure->getCode());
    }
}
$now = time();
$today = date('Y-m-d', $now);
$error = '';
$selected = $nextShift = null;
$history = [];
$calendar = null;
$calendarView = ($_GET['view'] ?? '') === 'calendar';
$monthlyRequest = $calendarView && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['shift'])
    && ($_SERVER['HTTP_X_MYPARK_MONTHLY_ATTENDANCE'] ?? '') === '1';
$month = date('Y-m', $now);
$workday = '';
$page = 'staff/attendance.php';
try {
    $db = attendance_db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$leaveSubmission) {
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
            header('Location: ' . mypark_page_url(attendance_report_links($back, $page, ['shift' => $shiftId]) . '#shift-attendance'), true, 303);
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
            if (!$selected && !$calendarView) $nextShift = attendance_next_shift($db, $actor, $now);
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
    require dirname(__DIR__) . '/includes/attendance-monthly-panel.php';
    exit;
}

head('My Attendance');
?>
<link rel="stylesheet" href="assets/css/employee-attendance.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/employee-attendance.css') ?>">
<div class="employee-attendance staff-attendance">
  <div class="staff-page-heading staff-attendance-heading">
    <div><h1><?= te('My Attendance') ?></h1><p><?= te('Check in when you arrive and check out when you leave. All times are in Malaysia time (MYT).') ?></p></div>
  </div>
  <?php if ($error !== ''): ?><p class="attendance-notice" role="alert"><?= te($error) ?></p><?php endif; ?>
  <section class="staff-card" id="shift-attendance" aria-labelledby="shift-attendance-heading" data-attendance-location-messages
    data-location-working="<?= te('Getting your current location. Allow access if your browser asks.') ?>"
    data-location-refining="<?= te('Location found with ±{accuracy} m accuracy. Looking for a more precise reading…') ?>"
    data-location-denied="<?= te('Location access is blocked. Allow it in your browser and device settings, then try again, or submit for review.') ?>"
    data-location-failed="<?= te('Your device could not get a location. Move to a spot with a better signal and try again, or submit for review.') ?>"
    data-location-unavailable="<?= te('Location is unavailable in this browser or connection. Open MyPark over HTTPS or on localhost, or submit for review.') ?>"
    data-retry-location="<?= te('Retry location') ?>"
    data-submitting="<?= te('Saving attendance…') ?>">
    <div class="attendance-heading staff-attendance-summary">
      <div class="staff-attendance-card-title">
        <span class="staff-attendance-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
            <rect x="4" y="6" width="16" height="14" rx="2"/><path d="M8 4v4m8-4v4M4 10h16m-11 5 2 2 4-4"/>
          </svg>
        </span>
        <div>
          <h2 id="shift-attendance-heading"><?= te($selected && $selected['shift_date'] !== $today ? 'Shift Attendance' : 'Today’s Attendance') ?></h2>
          <p><?= e($actor['name']) ?> · <?= e(attendance_staff_id($actor['id'])) ?></p>
        </div>
      </div>
      <?php if ($selected):
          $shiftStatus = attendance_status($selected, $now);
          $statusText = in_array($shiftStatus, ['on_time', 'late'], true) ? 'Checked in' : ATTENDANCE_LABELS[$shiftStatus];
      ?>
        <span class="attendance-badge attendance-<?= e($shiftStatus) ?>"><?= te($statusText) ?></span>
      <?php elseif ($error === '' && empty($todayHoliday)): ?>
        <span class="attendance-badge staff-attendance-offshift"><?= te('No shift today') ?></span>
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
        $shiftDate = date('D, j M Y', $row['starts_at']);
        $shiftHours = date('j M, H:i', $row['starts_at']) . ' – ' . date('j M, H:i', $row['ends_at']);
        if ($row['shift_date'] === date('Y-m-d', $row['ends_at'])) {
            $shiftHours = date('H:i', $row['starts_at']) . ' – ' . date('H:i', $row['ends_at']);
        }
        $nextStep = match (true) {
            $canCheckIn => 'Take a photo to start check-in. MyPark will ask for your location when you submit.',
            $canCheckOut => 'Check out when you finish work. MyPark will ask for your location.',
            $shiftStatus === 'pending' && !empty($row['awaiting_reply']) => 'Your supervisor asked for more information. Open the attendance reviews to reply.',
            $shiftStatus === 'pending' => 'Your supervisor is reviewing this attendance record.',
            $shiftStatus === 'rejected' => 'Your supervisor did not approve this record. Open the attendance reviews to see the reason.',
            $shiftStatus === 'checked_out' => 'Check-in and check-out are recorded. You’re done for this shift.',
            $shiftStatus === 'leave' => 'Your leave is approved for this shift.',
            $shiftStatus === 'holiday' => 'Staff are off on public holidays.',
            $shiftStatus === 'missing' => 'Check-in was missed. Request a correction below if the record is wrong.',
            $clockIn !== null && $clockOut === null => 'The check-out window has closed. Request a correction below if the record is wrong.',
            default => 'Check-in opens at {time} MYT.',
        };
      ?>
      <dl class="attendance-facts">
        <div><dt><?= te('Assigned Location') ?></dt><dd><?= e($row['lot_name']) ?></dd></div>
        <div><dt><?= te('Scheduled shift') ?></dt><dd><span class="staff-shift-date"><?= e($shiftDate) ?></span><?= e($shiftHours) ?> MYT</dd></div>
        <?php if ($row['break_starts_at'] !== null): ?>
          <div><dt><?= te('Lunch break') ?></dt><dd><?= e(attendance_break_label($row['break_starts_at'], $row['break_ends_at'], $row['starts_at'])) ?></dd></div>
        <?php endif; ?>
        <?php if ($clockIn !== null): ?><div><dt><?= te('Check In') ?></dt><dd><?= e(attendance_clock($clockIn)) ?> MYT</dd></div><?php endif; ?>
        <?php if ($clockOut !== null): ?><div><dt><?= te('Check Out') ?></dt><dd><?= e(attendance_clock($clockOut)) ?> MYT</dd></div><?php endif; ?>
      </dl>
      <?php if (!$canCheckIn && !$canCheckOut): ?>
        <p class="attendance-workflow-feedback">
          <?php if ($shiftStatus === 'holiday'): ?><?= e($row['operational_holiday']) ?> · <?php endif; ?>
          <?= te($nextStep, ['time' => date('j M, H:i', $row['starts_at'] - 1800)]) ?>
        </p>
      <?php endif; ?>
      <?php if ($canCheckIn || $canCheckOut): ?>
        <div class="attendance-workflow">
          <h3><?= te($canCheckIn ? 'Check in for this shift' : 'Check out of this shift') ?></h3>
          <p class="attendance-location-note"><?= te($nextStep) ?> <?= te('If MyPark captures a location it cannot verify, your attendance time is saved for review.') ?></p>
      <?php endif; ?>
      <?php if ($canCheckIn): ?>
        <form id="attendance-action" tabindex="-1" method="post" class="attendance-controls" data-attendance-camera data-attendance-location data-location-accuracy="<?= e($locationAccuracy) ?>"
          data-camera-working="<?= te('Opening the camera…') ?>"
          data-camera-failed="<?= te('Allow camera access and retry, or request an exception below.') ?>"
          data-photo-ready="<?= te('Photo ready. Submit to record your check-in and location.') ?>">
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
          <p><?= te('We’ll save your check-in time for review.') ?></p>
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
      <?php if ($canCheckIn || $canCheckOut): ?>
          <ol class="attendance-workflow-steps" aria-label="<?= te('Attendance steps') ?>">
            <?php if ($canCheckIn): ?><li data-attendance-step="photo" aria-current="step"><?= te('Take a photo') ?></li><?php endif; ?>
            <li data-attendance-step="location" <?= $canCheckOut ? 'aria-current="step"' : '' ?>><?= te('Confirm location') ?></li>
            <li data-attendance-step="submit"><?= te('Submit attendance') ?></li>
          </ol>
        </div>
      <?php endif; ?>
      <?php if ($requests): ?>
        <a class="attendance-quick-date attendance-review-link" href="<?= e(mypark_page_anchor('shift-reviews')) ?>"><?= te(!empty($row['awaiting_reply']) ? 'Reply to your supervisor' : 'Attendance reviews') ?></a>
      <?php endif; ?>
      <?php
        $staffAttendanceSummaryShown = true;
        require dirname(__DIR__) . '/includes/attendance-detail.php';
      ?>
      <?php if ($row['review_status'] !== 'pending' && $now >= $row['starts_at'] - 1800 && !attendance_leave($row) && ($shiftStatus !== 'holiday')): ?>
        <details class="attendance-details">
          <summary><?= te('Request Attendance Correction') ?></summary>
          <p id="attendance-correction-time-help"><?= te('Enter the time you want reviewed, using Malaysia time. Leave the other field blank if it is correct.') ?></p>
          <form method="post" class="attendance-controls">
            <?= attendance_fields('correction', $row['id']) ?>
            <div class="attendance-fields attendance-correction-times">
              <?php foreach (['proposed_in' => 'Proposed check-in', 'proposed_out' => 'Proposed check-out'] as $name => $label):
                  $inputId = 'correction-' . $name;
              ?>
                <div class="attendance-correction-field">
                  <label for="<?= e($inputId) ?>"><?= te($label) ?></label>
                  <div class="attendance-correction-control">
                    <input type="datetime-local" name="<?= e($name) ?>" id="<?= e($inputId) ?>" aria-describedby="attendance-correction-time-help">
                    <button class="attendance-correction-picker" type="button" hidden data-correction-picker
                            aria-controls="<?= e($inputId) ?>" aria-label="<?= e(t('Select date and time') . ' · ' . t($label)) ?>">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                        <rect x="4" y="6" width="16" height="14" rx="2"/><path d="M8 4v4m8-4v4M4 11h16"/>
                      </svg>
                    </button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <label><?= te('Reason') ?><textarea name="reason" maxlength="500" required></textarea></label>
            <button class="staff-button"><?= te('Send correction request') ?></button>
          </form>
        </details>
      <?php endif; ?>
    <?php elseif ($error === ''): ?>
      <div class="staff-attendance-shiftnote">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
          <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
        <p><?= !empty($todayHoliday) ? e($todayHoliday) . ' · ' . te('Staff are off on public holidays.') : te('You have no scheduled shift today.') ?></p>
      </div>
      <?php if ($nextShift): ?>
        <div class="attendance-heading staff-attendance-next">
          <div>
            <h3><?= te('Next scheduled shift') ?></h3>
            <p><?= e($nextShift['lot_name']) ?> · <?= e(date('D, j M Y', $nextShift['starts_at'])) ?>
              · <?= e(attendance_break_label($nextShift['starts_at'], $nextShift['ends_at'], $nextShift['starts_at'])) ?></p>
          </div>
          <a class="btn btn-secondary" href="staff/attendance.php?shift=<?= e($nextShift['id']) ?>#shift-attendance"><?= te('View shift') ?></a>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <nav class="attendance-actions staff-attendance-links" aria-label="<?= te('Attendance sections') ?>">
    <a class="btn btn-secondary" href="<?= e(mypark_page_anchor('attendance-history')) ?>"><?= te('Attendance History') ?></a>
    <a class="btn btn-secondary" href="staff/attendance.php?view=calendar#calendar-month"<?= $calendarView ? ' aria-current="page"' : '' ?>><?= te('Monthly Calendar') ?></a>
    <a class="btn btn-secondary" href="<?= e(mypark_page_anchor('leave-requests')) ?>"><?= te('Leave requests') ?></a>
  </nav>

  <?php if ($calendarView) require dirname(__DIR__) . '/includes/attendance-monthly-panel.php'; ?>

  <section class="staff-card" id="attendance-history" aria-labelledby="attendance-history-heading">
    <header class="staff-attendance-history-heading">
      <h2 id="attendance-history-heading"><?= te('Attendance History') ?></h2>
      <p><?= te('Your shifts from the last 31 calendar days.') ?></p>
    </header>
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
        'empty' => $error !== '' ? 'Attendance history is unavailable.'
            : ($history ? 'No attendance records match these filters.' : 'No shifts to show yet.'),
    ]);
    ajax_table_begin($view);
    ?>
      <div class="attendance-table" tabindex="0" role="region" aria-label="<?= te('Attendance History') ?>"><table>
        <?php ajax_table_head($view); ?>
        <tbody><?php foreach ($view['rows'] as $entry): [$in, $out] = attendance_times($entry); ?>
          <tr><th scope="row"><?= e($entry['shift_date']) ?></th><td><?= e($entry['lot_name']) ?></td>
            <?php foreach ([$in, $out] as $stamp): ?>
              <td><?php if ($stamp === null): ?>—<?php else: ?>
                <time class="staff-attendance-clock" datetime="<?= e(date(DATE_ATOM, $stamp)) ?>">
                  <span><?= e(date('d M Y,', $stamp)) ?></span> <span><?= e(date('H:i:s', $stamp)) ?></span>
                </time>
              <?php endif; ?></td>
            <?php endforeach; ?>
            <td><?= e(attendance_duration($entry)) ?></td>
            <td><?= attendance_badge(attendance_status($entry, $now)) ?></td><td><?= attendance_badge($entry['in_zone']) ?></td>
            <td><a class="btn btn-secondary" href="staff/attendance.php?shift=<?= $entry['id'] ?>#shift-attendance"><?= te('View details') ?></a></td></tr>
        <?php endforeach; ajax_table_empty($view); ?></tbody>
      </table></div>
    <?php ajax_table_end($view); ?>
  </section>
  <?php require dirname(__DIR__) . '/includes/staff-leave-panel.php'; ?>
</div>
<script src="assets/js/employee-attendance.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/employee-attendance.js') ?>" defer></script>
<?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<?php if ($calendarView): ?>
  <?php $standaloneMonthlyAttendance = false; require dirname(__DIR__) . '/includes/month-picker-dialog.php'; ?>
  <script src="assets/js/monthly-attendance.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/monthly-attendance.js') ?>" defer></script>
<?php endif; ?>
<?php foot(false); ?>
