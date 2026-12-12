<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/attendance-shift-planner.php';
require_once dirname(__DIR__) . '/includes/attendance-report.php';
require_once dirname(__DIR__) . '/includes/attendance-report-view.php';

require_login();
$actor = me();
if (!in_array($actor['role'], ['admin', 'superadmin'], true)) {
    http_response_code(403);
    exit(te('You do not have access to attendance management.'));
}

header('Cache-Control: private, no-store');
$attendanceAjax = ($_SERVER['HTTP_X_MYPARK_ATTENDANCE'] ?? '') === '1';
$super = $actor['role'] === 'superadmin';
$now = time();
$today = date('Y-m-d', $now);
$page = 'admin/employee-attendance.php';
$tabs = ['overview' => 'Overview', 'schedule' => 'Shift roster', 'records' => 'Attendance Records',
    'calendar' => 'Monthly Calendar', 'exceptions' => 'Attendance issues', 'reports' => 'Reports'];
if ($super) $tabs += ['holidays' => 'Public holidays', 'settings' => 'Settings'];
$error = '';
$shiftPlan = null;
$shiftPreviewToken = '';
$shiftPlannerInput = [];
$rosterWeek = attendance_roster_week($_GET['roster_week'] ?? null, $today);
$rosterMonthly = ($_GET['roster_view'] ?? '') === 'month' && $_SERVER['REQUEST_METHOD'] !== 'POST'
    && !isset($_GET['edit_shift']) && !isset($_GET['new_day']) && !isset($_GET['assign']);
$requestedMonth = $_GET['roster_month'] ?? '';
$monthDate = is_string($requestedMonth) ? $requestedMonth . '-01' : '';
$rosterMonthStart = attendance_date($monthDate) && $monthDate >= '1900-02-01' && $monthDate <= '9998-12-01'
    ? $monthDate : substr($rosterWeek <= $today && $today <= date('Y-m-d', strtotime($rosterWeek . ' +6 days')) ? $today : $rosterWeek, 0, 7) . '-01';
$rosterMonthEnd = date('Y-m-t', strtotime($rosterMonthStart));
$rosterLot = 0;
$rosterShifts = $rosterHolidays = [];
$rosterEdit = null;
$holidayPreview = null;
$ready = false;
$detail = $report = $calendar = $todayReport = $trendReport = null;
$overviewDateSelected = !empty($_GET['from']) || !empty($_GET['to']);
$month = date('Y-m', $now);
$calendarEmployee = $calendarEmployeeSearch = $calendarLocation = $workday = '';
$monthlyStaff = [];
$monthlyRequest = $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['tab'] ?? '') === 'calendar'
    && !isset($_GET['shift']) && !isset($_GET['export']) && ($_GET['generate'] ?? '') !== 'download'
    && ($_SERVER['HTTP_X_MYPARK_MONTHLY_ATTENDANCE'] ?? '') === '1';
$tab = 'overview';
$reportType = 'custom';
$format = 'pdf';
$filters = ['from' => $today, 'to' => $today, 'employee' => '', 'location' => '', 'status' => '', 'search' => '', 'exception' => ''];
$contextFields = array_flip([...array_keys($filters), 'tab', 'month', 'workday', 'calendar_employee', 'calendar_location', 'report_type', 'format', 'row_page', 'roster_week', 'roster_lot']);
$returnQuery = array_filter(array_intersect_key($_GET, $contextFields), 'is_string');

try {
    $db = attendance_db();
    if (($_GET['tab'] ?? '') === 'schedule') {
        $rosterLocations = array_filter(attendance_locations($db, $actor), static fn($lot) => !isset($lot['deleted_at']));
        $requestedLot = is_string($_GET['roster_lot'] ?? null) ? $_GET['roster_lot'] : '';
        $rosterLot = (int)(isset($rosterLocations[$requestedLot]) ? $requestedLot : array_key_first($rosterLocations));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf(($_POST['action'] ?? '') === 'preview_shifts' ? ['staff_ids', 'days'] : []);
        try {
            $action = $_POST['action'] ?? '';
            if (in_array($action, ['preview_shifts', 'copy_week', 'adjust_shifts'], true)) {
                if ($action === 'adjust_shifts') {
                    $draft = attendance_shift_preview($actor, $_POST);
                    $shiftPlannerInput = $draft['fields'];
                    $changes = $draft['changes'] ?? [];
                    $plan = attendance_plan_shifts($db, $actor, $shiftPlannerInput, $today, $changes, $now);
                    $key = $_POST['skip_key'] ?? ($_POST['replace_key'] ?? '');
                    if (!isset($plan['entries'][$key])) throw new RuntimeException('Choose a shift from the preview.', 422);
                    $replacement = isset($_POST['skip_key']) ? 0 : attendance_int($_POST['replacement'] ?? null);
                    $employee = attendance_accounts()[$replacement] ?? null;
                    if ($replacement && (($employee['role'] ?? null) !== 'staff' || $employee['blocked'])) {
                        throw new RuntimeException('Choose an active employee and a workplace you manage.', 422);
                    }
                    $changes[$key] = $replacement;
                } else {
                    $shiftPlannerInput = $action === 'copy_week'
                        ? ['action' => 'copy_week', 'lot_id' => (string)$rosterLot, 'roster_week' => $rosterWeek]
                        : $_POST;
                    $changes = [];
                }
                $shiftPlan = attendance_plan_shifts($db, $actor, $shiftPlannerInput, $today, $changes, $now);
                $shiftPreviewToken = attendance_store_shift_preview($actor, $shiftPlannerInput, $changes, $shiftPlan);
            } elseif (in_array($action, ['preview_public_holiday', 'preview_remove_public_holiday'], true)) {
                if (!$super) throw new RuntimeException('Only Management can change reporting settings.', 403);
                $holidayPreview = attendance_public_holiday_preview($db, $_POST, $today);
            } else {
                $shiftFields = $_POST;
                if ($action === 'save_shift' && (!$super || (($_POST['break_start'] ?? '') === '' && ($_POST['break_end'] ?? '') === ''
                    && ($_POST['remove_break'] ?? '') !== '1'))) {
                    unset($shiftFields['break_start'], $shiftFields['break_end']);
                }
                $message = match ($action) {
                    'save_shift' => attendance_save_shift($db, $actor, $shiftFields, createOnly: true),
                    'edit_roster_shift' => attendance_edit_roster_shift($db, $actor, $_POST, $now),
                    'confirm_shifts' => t('{count} shifts scheduled.', ['count' => attendance_confirm_shift_plan($db, $actor, $_POST, $today, $now)]),
                    'save_settings' => attendance_save_settings($db, $actor, $_POST),
                    'grant_scope', 'revoke_scope' => attendance_set_scope($db, $actor, $_POST),
                    'review' => attendance_decide($db, $actor, attendance_int($_POST['shift_id'] ?? null), $_POST),
                    'leave_review' => staff_leave_review($actor, $_POST),
                    'save_report_policy' => attendance_save_report_policy($db, $actor, $_POST),
                    'save_public_holiday', 'remove_public_holiday' => attendance_save_holiday($db, $actor,
                        ['action' => $action === 'save_public_holiday' ? 'save_holiday' : 'remove_holiday', 'operational' => '1'] + $_POST),
                    'save_holiday', 'remove_holiday' => attendance_save_holiday($db, $actor, ['operational' => '0'] + $_POST),
                    default => throw new RuntimeException('Invalid attendance action.', 400),
                };
                flash($message);
                $target = match ($action) {
                    'review' => attendance_report_links($returnQuery + ['tab' => 'records'], 'employee-attendance.php',
                        ['shift' => (int)$_POST['shift_id']]) . '#record',
                    'leave_review' => attendance_report_links($returnQuery, 'employee-attendance.php',
                        ['tab' => 'overview']) . '#attendance-leave-preview',
                    'save_settings' => 'employee-attendance.php?tab=settings#settings',
                    'grant_scope', 'revoke_scope' => 'employee-attendance.php?tab=settings#access',
                    'save_public_holiday', 'remove_public_holiday' => 'employee-attendance.php?tab=holidays',
                    'save_report_policy', 'save_holiday', 'remove_holiday' => 'employee-attendance.php?tab=settings#reporting-policy',
                    'confirm_shifts', 'edit_roster_shift' => attendance_roster_url('employee-attendance.php', $rosterWeek, $rosterLot) . '#weekly-roster',
                    'save_shift' => attendance_roster_url('employee-attendance.php',
                        attendance_roster_week($_POST['shift_date'] ?? null, $today), (int)$_POST['lot_id']) . '#weekly-roster',
                    default => 'employee-attendance.php?tab=schedule',
                };
                if ($attendanceAjax) {
                    header('X-MyPark-Attendance-Redirect: ' . $target, true, 204);
                } else {
                    header('Location: ' . $target, true, 303);
                }
                exit;
            }
        } catch (RuntimeException $failure) {
            if ($super && in_array($_POST['action'] ?? '', ['confirm_shifts', 'adjust_shifts'], true)) {
                try {
                    $draft = attendance_shift_preview($actor, $_POST);
                    $shiftPlannerInput = $draft['fields'];
                    $changes = $draft['changes'] ?? [];
                    $shiftPlan = attendance_plan_shifts($db, $actor, $shiftPlannerInput, $today, $changes, $now);
                    $shiftPreviewToken = attendance_store_shift_preview($actor, $shiftPlannerInput, $changes, $shiftPlan);
                } catch (RuntimeException) {
                    // The form can still be submitted again if its source is no longer available.
                }
            }
            $error = attendance_error($failure);
        }
    }

    $accounts = attendance_accounts();
    $managedLocations = attendance_locations($db, $actor);
    $locations = $super ? $managedLocations : attendance_locations($db, $actor, allLocations: true);
    $employees = array_filter($accounts, static fn($account) => $account['role'] === 'staff');
    $staff = $employees;
    uasort($staff, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    $activeEmployees = array_filter($staff, static fn($account) => !$account['blocked']);
    $activeLocations = array_filter($managedLocations, static fn($lot) => !isset($lot['deleted_at']));
    $canSchedule = $activeEmployees && $activeLocations;
    $ready = true;
    $tab = attendance_report_choice($_GET['tab'] ?? (isset($_GET['shift']) ? 'records' : 'overview'), $tabs, 'Choose a valid attendance section.');
    if ($tab === 'schedule' && $rosterLot) {
        if ($shiftPlan !== null && !$shiftPlan['copy']) {
            $rosterLot = $shiftPlan['lot_id'];
            $rosterWeek = attendance_roster_week($shiftPlannerInput['date_from'], $today);
        }
        $rangeStart = $rosterMonthly ? $rosterMonthStart : $rosterWeek;
        $rangeEnd = $rosterMonthly ? $rosterMonthEnd : date('Y-m-d', strtotime($rosterWeek . ' +6 days'));
        $rosterShifts = attendance_roster_range($db, $rosterLot, $rangeStart, $rangeEnd, includeCarryIn: true);
        $rosterHolidays = operational_holidays($db, date('Y-m-d', strtotime($rangeStart . ' -1 day')), date('Y-m-d', strtotime($rangeEnd . ' +1 day')));
        $editId = filter_var($_GET['edit_shift'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($editId) $rosterEdit = array_column($rosterShifts, null, 'id')[$editId] ?? null;
    }
    if ($tab === 'settings') {
        $settings = attendance_settings($db);
        $admins = array_filter($accounts, static fn($account) => $account['role'] === 'admin' && !$account['blocked']);
        $grants = attendance_query($db, 'SELECT admin_id, lot_id FROM attendance_admin_locations WHERE scope = ? ORDER BY admin_id, lot_id',
            [vehicle_account_scope()])->fetchAll();
        $audit = attendance_query($db, 'SELECT * FROM attendance_audit WHERE scope = ? ORDER BY id DESC LIMIT 50',
            [vehicle_account_scope()])->fetchAll();
    }
    $reportType = attendance_report_choice($_GET['report_type'] ?? 'custom', ATTENDANCE_REPORT_TYPES, 'Choose a valid report type.');
    $format = attendance_report_choice($_GET['format'] ?? 'pdf', ATTENDANCE_REPORT_FORMATS, 'Choose a valid report format.');
    $download = $_GET['export'] ?? (($_GET['generate'] ?? '') === 'download' ? $format : '');
    if ($download !== '') $download = attendance_report_choice($download, ATTENDANCE_REPORT_FORMATS, 'Choose a valid report format.');
    $type = match (true) {
        $tab === 'reports' || $download !== '' => $reportType,
        $tab === 'exceptions' => 'exceptions',
        default => 'custom',
    };

    if (isset($_GET['shift']) && $download === '') {
        $shiftId = attendance_int($_GET['shift']);
        $detail = attendance_row($db, $actor, $shiftId, evidence: false, allLocations: true);
        $showAttendanceEvidence = $super || isset($managedLocations[$detail['lot_id']]);
        $requests = [];
        if ($showAttendanceEvidence) {
            $detail = attendance_row($db, $actor, $shiftId);
            $requests = attendance_query($db, 'SELECT * FROM attendance_requests WHERE shift_id = ? ORDER BY id DESC', [$shiftId])->fetchAll();
        }
    }
    if ($tab === 'calendar' && $download === '') {
        $monthlyStaff = $staff;
        $filters = attendance_report_filters($_GET, $locations, $staff, $now, 'custom');
        $month = attendance_report_month($_GET['month'] ?? null, $now);
        if (isset($_GET['calendar_employee_search'])) {
            $input = $_GET['calendar_employee_search'];
            if (!is_string($input) || strlen($input) > 512 || !mb_check_encoding($input, 'UTF-8') || str_contains($input, "\0")) {
                throw new RuntimeException('Enter a valid employee name or staff ID.', 422);
            }
            $calendarEmployeeSearch = trim($input);
            $calendarEmployee = attendance_monthly_employee($monthlyStaff, $calendarEmployeeSearch);
        } else {
            $calendarEmployee = $_GET['calendar_employee'] ?? $filters['employee'];
        }
        $calendarLocation = $_GET['calendar_location'] ?? $filters['location'];
        $workday = $_GET['workday'] ?? '';
        if (!is_string($calendarEmployee) || !is_string($calendarLocation)
            || ($calendarEmployee !== '' && !isset($monthlyStaff[$calendarEmployee]))) {
            throw new RuntimeException('Choose an employee available in your attendance scope.', 422);
        }
        if ($calendarLocation !== '' && !isset($locations[$calendarLocation])) {
            throw new RuntimeException('You do not have access to that parking location.', 403);
        }
        if ($workday !== '' && (!attendance_date($workday) || !str_starts_with($workday, $month . '-'))) {
            throw new RuntimeException('Choose a date in the selected calendar month.', 422);
        }
        if ($super && $calendarEmployee === '' && !isset($_GET['calendar_employee_search']) && !isset($_GET['calendar_employee']) && $filters['employee'] === ''
            && $calendarLocation === '' && $workday === '' && $activeEmployees) {
            $firstDay = $month . '-01';
            [$access, $scope] = attendance_visibility($actor);
            $candidates = attendance_query($db, "SELECT s.staff_id FROM attendance_shifts s
                LEFT JOIN attendance_records r ON r.shift_id = s.id
                WHERE $access AND s.shift_date BETWEEN ? AND ?
                GROUP BY s.staff_id ORDER BY COUNT(r.checked_out) DESC, COUNT(*) DESC, s.staff_id",
                [...$scope, $firstDay, date('Y-m-t', strtotime($firstDay))])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($candidates as $employeeId) {
                if (isset($activeEmployees[$employeeId])) {
                    $calendarEmployee = (string)$employeeId;
                    break;
                }
            }
        }
        if ($calendarEmployee !== '') {
            $calendar = attendance_calendar($db, $actor, $locations, $monthlyStaff, $calendarEmployee, $month, $now, $calendarLocation, $workday);
        }
    } elseif ($download !== '' || !in_array($tab, ['schedule', 'settings'], true)) {
        // Keep typed filter values in the builder when a report cannot be generated.
        $filters = array_replace($filters, array_intersect_key($returnQuery, $filters));
        $reportLocations = $download === '' ? $locations : $managedLocations;
        $reportStaff = $download === '' || $super ? $staff : attendance_report_staff($db, $actor, $staff);
        $report = attendance_report($db, $actor, $reportLocations, $reportStaff, $_GET, $now, $type, allLocations: $download === '');
        $filters = $report['filters'];
        if ($download !== '') {
            require_once dirname(__DIR__) . '/includes/attendance-export.php';
            try {
                attendance_send_report($report, $reportStaff, $reportLocations, $download);
                exit;
            } catch (Throwable $failure) {
                error_log('Attendance export failed: ' . get_class($failure));
                throw new RuntimeException('The report could not be generated. Try a smaller date range or another format.', 503, $failure);
            }
        }
        if ($tab === 'overview') {
            $scopeFilters = array_intersect_key($filters, array_flip(['employee', 'location', 'search']));
            $todayReport = $filters['from'] === $today && $filters['to'] === $today && $filters['status'] === ''
                ? $report
                : attendance_report($db, $actor, $locations, $staff, $scopeFilters, $now, allLocations: true);
            $trendReport = $overviewDateSelected ? $report : attendance_report($db, $actor, $locations, $staff,
                ['from' => date('Y-m-01', $now), 'to' => $today] + $scopeFilters + ['status' => $filters['status']], $now, allLocations: true);
        }
    }
} catch (RuntimeException $failure) {
    if ($error === '') $error = attendance_error($failure);
}

if ($monthlyRequest) {
    header('X-MyPark-Monthly-Attendance: 1');
    require dirname(__DIR__) . '/includes/attendance-monthly-panel.php';
    exit;
}

$tabFilters = array_intersect_key($returnQuery, $filters);
$pendingLeave = array_filter(staff_leave_rows($actor), static fn(array $leave): bool => $leave['status'] === 'pending');
$assignmentError = $error !== '' && $tab === 'schedule' && !$super && $ready && $canSchedule
    && ($_POST['action'] ?? '') === 'save_shift';
if ($attendanceAjax) header('X-MyPark-Attendance: 1');
else head('Attendance');
?>
<?php if (!$attendanceAjax): ?>
<link rel="stylesheet" href="assets/css/dashboard.css">
<link rel="stylesheet" href="assets/css/attendance.css">
<link rel="stylesheet" href="assets/css/employee-attendance.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/employee-attendance.css') ?>">
<p class="table-filter-status muted" data-attendance-loading role="status" hidden></p>
<p class="attendance-notice" data-attendance-request-error role="alert" hidden></p>
<?php endif; ?>
<div class="operations-page employee-attendance<?= match ($tab) { 'records' => ' employee-attendance--records', 'overview' => ' employee-attendance--overview', 'reports' => ' employee-attendance--reports', default => '' } ?>" id="employee-attendance">
  <div class="attendance-workspace-header">
    <div class="attendance-heading attendance-page-header">
      <div class="ops-page-intro">
        <h1><?= te('Attendance') ?></h1>
        <p class="ops-subtitle"><?= te($super
            ? 'Plan staff shifts and review attendance across all parking locations.'
            : 'View attendance across locations. Schedule shifts and review evidence for locations you manage.') ?></p>
      </div>
      <a class="btn btn-secondary attendance-leave-link" href="admin/attendance.php">
        <?= te('Leave requests') ?>
        <?php if ($pendingLeave): ?>
          <span class="attendance-badge attendance-pending"><?= te('{count} pending', ['count' => count($pendingLeave)]) ?></span>
        <?php endif; ?>
      </a>
    </div>
    <?php if ($ready): ?>
      <?php foreach ([false, true] as $compact): ?>
        <?php if ($compact): ?>
          <details class="attendance-section-picker">
            <summary>
              <span><?= te('Attendance sections') ?></span>
              <strong><?= te($tabs[$tab]) ?></strong>
            </summary>
        <?php endif; ?>
        <nav class="attendance-tabs<?= $compact ? ' attendance-tabs--compact' : ' attendance-tabs--wide' ?>" aria-label="<?= te('Attendance sections') ?>">
          <?php foreach ($tabs as $key => $label): ?>
            <a <?= $key === $tab ? 'aria-current="page"' : '' ?> href="<?= e(attendance_report_links($tabFilters, $page,
              ['tab' => $key, 'exception' => $key === 'exceptions' ? ($tabFilters['exception'] ?? '') : ''])) ?>"><?= te($label) ?></a>
          <?php endforeach; ?>
        </nav>
        <?php if ($compact): ?></details><?php endif; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php if ($attendanceAjax) localized_flash(flash() ?? ''); ?>
  <?php if ($error !== '' && !$assignmentError): ?><p class="attendance-notice" role="alert" id="attendance-form-error" tabindex="-1"><?= te($error) ?></p><?php endif; ?>
  <?php if ($ready): ?>
    <?php if ($detail): ?>
      <section class="ops-panel attendance-panel" id="record" aria-labelledby="record-heading">
        <?php $resultsQuery = array_diff_key(array_filter($_GET, 'is_string'), ['shift' => true]); ?>
        <a class="attendance-back" href="<?= e(attendance_report_links($resultsQuery, $page, ['tab' => $tab])) ?><?= match ($tab) { 'calendar' => '#attendance-calendar', 'schedule' => '#weekly-roster', default => '#report-rows' } ?>"><?= te('Back to results') ?></a>
        <div class="attendance-heading"><div><h2 id="record-heading"><?= te('Attendance Details') ?></h2>
          <p><?= e($employees[$detail['staff_id']]['name'] ?? '—') ?> · <?= e(attendance_staff_id($detail['staff_id'])) ?></p></div>
          <?= attendance_badge(attendance_status($detail, $now)) ?></div>
        <?php
          $row = $detail;
          $photoUrl = 'api/attendance-photo.php?shift=' . $row['id'];
          $reviewAction = attendance_report_links($returnQuery + ['tab' => $tab], $page, ['shift' => $row['id']]) . '#record';
          require dirname(__DIR__) . '/includes/attendance-detail.php';
        ?>
      </section>
    <?php endif; ?>

    <?php require dirname(__DIR__) . '/includes/attendance-admin-panels.php'; ?>

    <?php if ($tab === 'schedule' && $rosterLot): ?>
      <?php require dirname(__DIR__) . '/includes/attendance-roster-view.php'; ?>
    <?php endif; ?>
    <?php if ($tab === 'schedule' && !$rosterMonthly && $canSchedule && $super): ?>
      <?php require dirname(__DIR__) . '/includes/attendance-shift-planner-view.php'; ?>
    <?php endif; ?>
    <?php if ($tab === 'schedule' && !$rosterMonthly && $canSchedule && !$super): ?>
      <?php
        $requestedDay = $_GET['new_day'] ?? null;
        $assignDay = attendance_date($requestedDay) && $requestedDay >= $rosterWeek && $requestedDay <= $weekEnd
            ? $requestedDay : max($rosterWeek, $today);
        $showAssignment = ($_GET['assign'] ?? '') === '1' || $requestedDay !== null || ($_POST['action'] ?? '') === 'save_shift';
        $assignUrl = attendance_roster_url($page, $rosterWeek, $rosterLot, ['assign' => 1]);
      ?>
      <details class="ops-panel attendance-panel roster-assign" id="shift-planner" <?= $showAssignment ? 'open' : '' ?>>
        <summary><?= te('Schedule an employee shift') ?></summary>
        <?php if ($assignmentError): ?><p class="attendance-notice" role="alert"><?= te($error) ?></p><?php endif; ?>
        <form method="post" action="<?= e($assignUrl) ?>#shift-planner" class="attendance-controls">
          <?= attendance_fields('save_shift') ?>
          <div class="attendance-fields roster-form-section">
            <label><?= te('Employee') ?><select name="staff_id" required><option value=""><?= te('Choose an employee') ?></option>
              <?php foreach ($activeEmployees as $account): ?><option value="<?= $account['id'] ?>" <?= ($_POST['staff_id'] ?? '') === (string)$account['id'] ? 'selected' : '' ?>><?= e($account['name'] . ' · ' . attendance_staff_id($account['id'])) ?></option><?php endforeach; ?>
            </select></label>
            <label><?= te('Parking location') ?><select name="lot_id" required>
              <?php foreach ($activeLocations as $lot): ?>
                <option value="<?= $lot['id'] ?>" <?= ($_POST['lot_id'] ?? (string)$rosterLot) === (string)$lot['id'] ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
              <?php endforeach; ?>
            </select></label>
            <label><?= te('Date') ?><input type="date" id="attendance-shift-date" name="shift_date" value="<?= e($_POST['shift_date'] ?? $assignDay) ?>" data-single-date required></label>
            <label><?= te('Start time') ?><input type="time" name="start_time" value="<?= e($_POST['start_time'] ?? '') ?>" required></label>
            <label><?= te('End time') ?><input type="time" name="end_time" value="<?= e($_POST['end_time'] ?? '') ?>" required></label>
          </div>
          <p class="muted"><?= te('If the end time is earlier than the start time, the shift ends the next day.') ?></p>
          <div class="attendance-actions roster-form-actions">
            <a class="btn btn-secondary" href="<?= e($rosterUrl) ?>#weekly-roster"><?= te('Back to roster') ?></a>
            <button class="btn"><?= te('Save shift') ?></button>
          </div>
        </form>
      </details>
    <?php elseif ($tab === 'schedule' && !$canSchedule): ?>
      <p class="attendance-empty"><?= te(!$super && !$activeLocations
          ? 'Ask Management to assign you a parking location before scheduling shifts.'
          : 'An active employee and parking location are required to schedule a shift.') ?></p>
    <?php endif; ?>
    <?php if ($tab === 'holidays' && $super) require dirname(__DIR__) . '/includes/public-holidays-view.php'; ?>
    <?php if ($tab === 'settings' && isset($audit)):
      require dirname(__DIR__) . '/includes/attendance-settings.php';
      require dirname(__DIR__) . '/includes/attendance-report-policy-view.php';
    endif; ?>
  <?php endif; ?>
</div>
<?php if ($attendanceAjax) exit; ?>
<dialog class="roster-shift-dialog" id="roster-shift-dialog" aria-labelledby="roster-shift-dialog-title">
  <header class="attendance-heading">
    <h2 id="roster-shift-dialog-title"><?= te('Shift details') ?></h2>
    <form method="dialog">
      <button class="btn btn-secondary" autofocus><?= te('Close') ?></button>
    </form>
  </header>
  <div class="employee-attendance" data-roster-shift-content></div>
</dialog>
<?php
require dirname(__DIR__) . '/includes/date-range-dialog.php';
$standaloneMonthlyAttendance = false;
require dirname(__DIR__) . '/includes/month-picker-dialog.php';
?>
<?php if ($super): ?>
<script src="assets/js/attendance-shift-planner.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/attendance-shift-planner.js') ?>" defer></script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/attendance-leave-dialog.php'; ?>
<script src="assets/js/attendance.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/attendance.js') ?>" defer></script>
<script src="assets/js/monthly-employee-picker.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/monthly-employee-picker.js') ?>" defer></script>
<script src="assets/js/employee-attendance.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/employee-attendance.js') ?>" defer></script>
<script src="assets/js/attendance-navigation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/attendance-navigation.js') ?>" defer></script>
<?php foot(false); ?>
