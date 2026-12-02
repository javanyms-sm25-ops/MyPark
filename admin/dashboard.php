<?php
const MYPARK_ADMIN_PAGE = true;
$paymentFragment = !defined('MYPARK_JSON_REQUEST') && $_SERVER['REQUEST_METHOD'] === 'GET'
    && ($_GET['payment_fragment'] ?? '') === '1';
if ($paymentFragment) define('MYPARK_DASHBOARD_BACKGROUND', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/dashboard-data.php';
$isJson = defined('MYPARK_JSON_REQUEST') || ($_GET['format'] ?? '') === 'json';
$okuReviewAction = in_array($_POST['action'] ?? '', ['oku_decide', 'oku_reviewer_access'], true);
$okuCapacityAction = ($_POST['action'] ?? '') === 'set_oku_capacity';
$leaveReviewAction = ($_POST['action'] ?? '') === 'leave_review';
$redirect = match (true) {
    $okuReviewAction => 'dashboard.php?oku_status=' . oku_queue_filter($_POST['oku_status'] ?? null) . '#oku-verification',
    $okuCapacityAction => 'parking-locations.php',
    $leaveReviewAction => 'attendance.php',
    default => 'dashboard.php',
};
try {
    $actor = ops_actor();
    if ($paymentFragment) {
        if ($actor['role'] !== 'superadmin') throw new RuntimeException('You do not have permission to access the Dashboard.', 403);
        header('Cache-Control: private, no-store');
        header('Content-Type: text/html; charset=utf-8');
        require dirname(__DIR__) . '/includes/payment-summary.php';
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($_POST as $value) if (!is_string($value) || str_contains($value, "\0")) throw new RuntimeException('Invalid request fields.', 400);
        $message = ops_mutate($actor, $_POST);
        if ($isJson) ops_json(['message' => $message, 'data' => ops_snapshot($actor)]);
        flash($message);
        header('Location: ' . $redirect, true, 303);
        exit;
    }
    // Keep older links from the dashboard's capacity alerts working.
    $legacyLocation = filter_var($_GET['reservation_location'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$isJson && $actor['role'] === 'superadmin' && $legacyLocation !== false) {
        header('Location: reservations.php?' . http_build_query(['location' => $legacyLocation, 'status' => 'active']), true, 302);
        exit;
    }
    $snapshot = ops_snapshot($actor);
    if ($isJson && isset($_GET['table'])) {
        $table = $_GET['table'];
        if (!in_array($table, ['accounts', 'reservations'], true)) throw new RuntimeException('Table unavailable.', 404);
        $query = ajax_table_query();
        $query += ['sort' => 'id', 'dir' => $table === 'accounts' ? 'asc' : 'desc'];
        $rows = ops_filter_sort($snapshot[$table], $table, $query);
        ops_json(['table' => ajax_table_page($rows, $query['row_page'] ?? null, $query['size'] ?? null)]);
    }
    if ($isJson) ops_json(['data' => $snapshot]);
} catch (RuntimeException $error) {
    $status = in_array($error->getCode(), [400, 401, 403, 404, 409, 422, 503], true) ? $error->getCode() : 500;
    if ($isJson) ops_json(['error' => $error->getMessage()], $status);
    if ($paymentFragment) {
        header('Cache-Control: private, no-store');
        http_response_code($status);
        exit;
    }
    if ($status === 401) { header('Location: ../pages/login.php'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($status !== 403 || !($okuReviewAction || $leaveReviewAction))) {
        flash($okuReviewAction || $okuCapacityAction || $leaveReviewAction ? $error->getMessage() : 'Operation failed: ' . $error->getMessage());
        header('Location: ' . $redirect, true, 303);
        exit;
    }
    http_response_code($status);
    head('Dashboard');
    echo '<p class="error">' . te($error->getMessage()) . '</p>';
    foot();
    exit;
}
$canReviewOku = oku_can_review($actor);
if ($canReviewOku || $actor['role'] === 'admin') header('Cache-Control: private, no-store');
$availability = $snapshot['parking_availability'] ?? null;
$isSuperAdmin = $actor['role'] === 'superadmin';
$isManagement = in_array($actor['role'], ['admin', 'superadmin'], true);
$dashboardQuery = http_build_query($_GET);
$dashboardUrl = 'admin/dashboard.php' . ($dashboardQuery !== '' ? '?' . $dashboardQuery : '');
$mapsApiKey = $mapsId = '';
if ($availability !== null) {
    $mapsConfigPath = dirname(__DIR__) . '/config/maps.local.php';
    $mapsConfig = is_file($mapsConfigPath) ? require $mapsConfigPath : [];
    $mapsApiKey = trim((string)($mapsConfig['api_key'] ?? ''));
    $mapsId = trim((string)($mapsConfig['map_id'] ?? '')) ?: 'DEMO_MAP_ID';
}
head($isManagement ? 'Operations overview' : 'Dashboard', $isManagement ? 'ops-overview-page' : '');
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<div class="operations-page ops-overview">
  <div class="ops-overview-heading">
    <div class="ops-page-intro">
      <?php if ($isManagement): ?>
        <p class="ops-overview-role">
          <?= te(OPS_ROLES[$actor['role']]) ?><?php if ($isSuperAdmin): ?> <span aria-hidden="true">·</span> <?= te('All locations') ?><?php endif; ?>
        </p>
        <h1><?= te('Operations overview') ?></h1>
        <p class="ops-overview-intro"><?= te($isSuperAdmin
            ? 'Manage parking, staff attendance, and payments.'
            : 'Manage parking, shifts, and staff leave.') ?></p>
      <?php else: ?>
        <h1><?= te('Dashboard') ?></h1>
        <p class="ops-overview-intro"><?= te('Manage reservations and member access.') ?></p>
        <div class="ops-overview-fallback">
          <a class="btn" href="admin/reservations.php"><?= te('Parking sessions') ?></a>
          <a class="btn btn-secondary" href="admin/accounts.php"><?= te('Account Management') ?></a>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($isManagement): ?>
      <?php $clockTime = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')); ?>
      <div class="ops-clock">
        <span class="ops-clock__label"><?= te('Malaysia time') ?> · MYT</span>
        <time data-ops-clock datetime="<?= e($clockTime->format(DATE_ATOM)) ?>">
          <span class="ops-clock__time"><?= e($clockTime->format('H:i:s')) ?></span>
          <span class="ops-clock__date"><?= e($clockTime->format('j M Y')) ?></span>
        </time>
      </div>
    <?php endif; ?>
  </div>
  <?php if ($isManagement): ?>
    <section class="ops-panel ops-attention" id="needs-attention" aria-labelledby="needs-attention-heading" hidden>
      <div class="ops-panel-heading">
        <h2 id="needs-attention-heading"><?= te('Needs attention') ?></h2>
      </div>
      <p class="ops-attention-empty" data-attention-empty hidden>
        <span aria-hidden="true">✓</span> <?= te('No issues need attention right now.') ?>
      </p>
      <ul class="ops-attention-list" data-attention-list></ul>
    </section>
    <noscript><p class="ops-caption"><?= te('Enable JavaScript to see dashboard alerts.') ?></p></noscript>
    <?php
    $quickActions = $isSuperAdmin ? [
        ['admin/reservations.php', 'View parking sessions', 'Find active and past sessions.'],
        ['admin/employee-attendance.php?tab=schedule', 'Open shift roster', 'See who is scheduled this week.'],
        [$dashboardUrl . '#payment-summary', 'View payment summary', 'See monthly and yearly totals.'],
    ] : [
        ['admin/parking-locations.php', 'Parking locations', 'Update site details and bay capacity.'],
        ['admin/reservations.php?status=active', 'View active parking sessions', 'Find parking sessions in progress.'],
        ['admin/employee-attendance.php?tab=schedule', 'Open shift roster', 'See who is scheduled this week.'],
        ['admin/attendance.php#attendance-management', 'Review leave requests', 'Approve or decline staff leave.'],
    ];
    ?>
    <section class="ops-quick-actions" aria-labelledby="quick-actions-heading">
      <div class="ops-quick-actions__heading">
        <h2 id="quick-actions-heading"><?= te('Quick actions') ?></h2>
        <nav class="ops-jump" aria-label="<?= te('Dashboard sections') ?>">
          <details data-ops-jump>
            <summary><?= te('Jump to') ?></summary>
            <ul>
              <li hidden data-attention-jump><a href="<?= e($dashboardUrl . '#needs-attention') ?>" data-ops-jump-target="needs-attention"><?= te('Needs attention') ?></a></li>
              <?php if ($isSuperAdmin): ?>
                <li><a href="<?= e($dashboardUrl . '#payment-summary') ?>" data-ops-jump-target="payment-summary"><?= te('Payment summary') ?></a></li>
              <?php endif; ?>
              <li><a href="<?= e($dashboardUrl . '#reservation-status') ?>" data-ops-jump-target="reservation-status"><?= te('Parking sessions by status') ?></a></li>
              <?php if ($availability !== null): ?>
                <li><a href="<?= e($dashboardUrl . '#parking-availability') ?>" data-ops-jump-target="parking-availability"><?= te('Parking Availability Map') ?></a></li>
              <?php endif; ?>
              <li><a href="admin/reservations.php"><?= te('Parking sessions') ?></a></li>
              <?php if ($canReviewOku): ?>
                <li><a href="<?= e($dashboardUrl . '#oku-verification') ?>" data-ops-jump-target="oku-verification"><?= te('OKU Verification') ?></a></li>
              <?php endif; ?>
              <li><a href="compound.php"><?= te('Compound overview') ?></a></li>
              <li><a href="admin/accounts.php"><?= te('Account Management') ?></a></li>
            </ul>
          </details>
        </nav>
      </div>
      <ul class="ops-quick-actions__links<?= $isSuperAdmin ? '' : ' ops-quick-actions__links--admin' ?>">
        <?php foreach ($quickActions as [$url, $label, $description]): ?>
          <li>
            <a href="<?= e($url) ?>">
              <strong><?= te($label) ?></strong>
              <span><?= te($description) ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <div class="stats ops-overview-stats">
    <div class="card"><small><?= te('Parking locations') ?></small><b data-ops-stat="lots"><?= $snapshot['summary']['lots'] ?></b></div>
    <div class="card"><small><?= te('Parking sessions') ?></small><b data-ops-stat="reservations"><?= $snapshot['summary']['reservations'] ?></b></div>
    <div class="card"><small><?= te('Active sessions') ?></small><b data-ops-stat="active"><?= $snapshot['summary']['active'] ?></b></div>
    <div class="card"><small><?= te('Parking payments recorded') ?></small><b data-ops-stat="revenue">RM <?= number_format($snapshot['summary']['revenue'], 2) ?></b></div>
  </div>
  <?php if ($isSuperAdmin && ajax_table_fragment() === null) require dirname(__DIR__) . '/includes/payment-summary.php'; ?>
  <?php if ($isManagement): ?>
    <?php $reservationStatuses = ['active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled']; ?>
    <section class="ops-panel ops-reservation-chart" id="reservation-status" aria-labelledby="reservation-status-heading">
      <div class="ops-panel-heading">
        <h2 id="reservation-status-heading"><?= te('Parking sessions by status') ?></h2>
        <span class="ops-count" role="status"><?= te('Total parking sessions') ?> <strong data-reservation-total><?= $snapshot['summary']['reservations'] ?></strong></span>
      </div>
      <div class="ops-dates ops-reservation-date-filter" role="group" aria-label="<?= te('Filter by date') ?>" data-reservation-dates hidden>
        <div>
          <label for="chart-created-from"><?= te('Created from') ?></label>
          <input type="date" id="chart-created-from">
        </div>
        <div>
          <label for="chart-created-to"><?= te('Created to') ?></label>
          <input type="date" id="chart-created-to">
        </div>
        <button class="ops-button" type="button" data-reservation-clear-dates hidden><?= te('Clear dates') ?></button>
      </div>
      <div class="ops-reservation-chart__layout">
        <div class="ops-reservation-pie" data-reservation-pie aria-hidden="true"
          <?= $snapshot['summary']['reservations'] === 0 ? 'data-empty' : '' ?>
          style="<?php foreach ($reservationStatuses as $status => $label): ?>--count-<?= $status ?>:<?= $snapshot['summary'][$status] ?>;<?php endforeach; ?>"></div>
        <div>
          <p class="ops-reservation-chart__empty" data-reservation-empty<?= $snapshot['summary']['reservations'] > 0 ? ' hidden' : '' ?>><?= te('No parking sessions yet') ?></p>
          <dl class="ops-reservation-chart__legend">
            <?php foreach ($reservationStatuses as $status => $label): ?>
              <div data-reservation-status="<?= $status ?>">
                <dt><?= te($label) ?></dt>
                <dd><?= $snapshot['summary'][$status] ?></dd>
              </div>
            <?php endforeach; ?>
          </dl>
        </div>
      </div>
    </section>
  <?php endif; ?>
  <?php if ($availability !== null): ?>
    <section class="ops-panel" id="parking-availability" aria-labelledby="parking-availability-heading"
      data-map-enabled="true" data-maps-key="<?= e($mapsApiKey) ?>" data-maps-id="<?= e($mapsId) ?>">
      <div class="ops-panel-heading ops-availability-heading">
        <div>
          <h2 id="parking-availability-heading"><?= te('Parking Availability Map') ?></h2>
          <p class="ops-caption">
            <?= te('Select a marker or location, then choose View parking sessions.') ?>
            <?= te($isSuperAdmin ? 'Updates every minute while this page is open.' : 'Updates every 20 seconds while this page is open.') ?>
          </p>
        </div>
        <a class="btn btn-secondary" href="admin/reservations.php" data-reservations-link><?= te('View parking sessions') ?></a>
      </div>
      <p class="ops-caption" data-maps-message role="status" hidden></p>
      <p class="ops-notice" data-availability-error role="alert" hidden></p>
      <div class="ops-availability-layout">
        <div class="ops-map-canvas" data-parking-map role="region" aria-label="<?= te('Map of parking locations') ?>" hidden></div>
        <div class="ops-availability-sidebar">
          <label class="ops-availability-search" hidden>
            <span class="validation-sr-only"><?= te('Search parking locations') ?></span>
            <input type="search" data-availability-search maxlength="120" autocomplete="off"
                   placeholder="<?= te('Search city or parking lot') ?>" aria-controls="parking-availability-locations">
          </label>
          <p class="validation-sr-only" data-availability-search-status role="status"></p>
          <ul class="ops-availability-list" id="parking-availability-locations" data-availability-locations
              aria-label="<?= te('Parking locations') ?>"></ul>
        </div>
      </div>
      <noscript><p class="ops-caption"><?= te('Enable JavaScript to use the parking availability map.') ?></p></noscript>
    </section>
  <?php endif; ?>
  <?php if ($canReviewOku) require dirname(__DIR__) . '/includes/oku-queue.php'; ?>
</div>
<script type="application/json" id="operations-data" data-fast-availability="<?= $actor['role'] === 'admin' ? 'true' : 'false' ?>"><?= json_encode($snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/dashboard-table.js" defer></script>
<?php if ($availability !== null): ?><script src="assets/js/parking-availability-map.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-availability-map.js') ?>" defer></script><?php endif; ?>
<script src="assets/js/dashboard.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/dashboard.js') ?>" defer></script>
<?php foot(showChatbot: !$canReviewOku); ?>
