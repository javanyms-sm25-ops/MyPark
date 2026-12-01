<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/dashboard-data.php';

header('Cache-Control: private, no-store');
try {
    $actor = ops_actor();
    if (!in_array($actor['role'], ['admin', 'superadmin'], true)) {
        throw new RuntimeException('Only Admin and Super Admin can view staff leave requests.', 403);
    }
    $canReviewLeave = $actor['role'] === 'admin';
} catch (RuntimeException $error) {
    if ($error->getCode() === 401) {
        header('Location: ../pages/login.php');
        exit;
    }
    http_response_code(403);
    exit(te($error->getMessage()));
}

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$validFilterDate = static fn($date): bool => is_string($date) && ($date === '' || staff_leave_date_is_valid($date));
$rangeError = '';
if (!$validFilterDate($from) || !$validFilterDate($to) || ($from !== '' && $to !== '' && $from > $to)) {
    $rangeError = 'Enter valid dates with an end date on or after the start date.';
    $from = $to = '';
}
$dateQuery = http_build_query(array_filter(['from' => $from, 'to' => $to]));
$attendanceTarget = 'attendance.php' . ($dateQuery !== '' ? '?' . $dateQuery : '');
$leaveRequests = array_filter(staff_leave_rows($actor), static fn($leave) =>
    ($from === '' || $leave['end_date'] >= $from) && ($to === '' || $leave['start_date'] <= $to)
);

$reviewError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        ops_valid_csrf($_POST);
        if (($_POST['action'] ?? '') !== 'leave_review') {
            throw new RuntimeException('Invalid request fields.', 400);
        }
        flash(staff_leave_review($actor, $_POST));
        header('Location: ' . $attendanceTarget, true, 303);
        exit;
    } catch (RuntimeException $error) {
        http_response_code($error->getCode());
        $reviewError = $error->getMessage();
    }
}

head('Attendance');
?>
<link rel="stylesheet" href="assets/css/dashboard.css">
<link rel="stylesheet" href="assets/css/attendance.css">
<div class="operations-page attendance-page">
  <a class="btn btn-secondary" href="admin/employee-attendance.php#attendance-leave-preview"><?= te('Back to attendance') ?></a>
  <h1><?= te('Leave requests') ?></h1>
  <p class="attendance-subtitle"><?= te($canReviewLeave ? 'Review staff leave requests.' : 'View staff leave requests. Admin records approvals and rejections.') ?></p>
  <?php
  require dirname(__DIR__) . '/includes/attendance-management.php';
  if ($canReviewLeave) require dirname(__DIR__) . '/includes/attendance-leave-dialog.php';
  ?>
</div>
<?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<?php if ($canReviewLeave): ?><script src="assets/js/attendance.js" defer></script><?php endif; ?>
<?php foot(); ?>
