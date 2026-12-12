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
$overviewPath = (me()['role'] ?? '') === 'superadmin' ? 'superadmin/dashboard.php' : 'admin/dashboard.php';
$redirect = match (true) {
    $okuReviewAction => $overviewPath . '?oku_status=' . oku_queue_filter($_POST['oku_status'] ?? null) . '#oku-verification',
    $okuCapacityAction => 'admin/parking-locations.php',
    $leaveReviewAction => 'admin/attendance.php',
    default => $overviewPath,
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
        header('Location: ' . mypark_page_url($redirect), true, 303);
        exit;
    }
    // Keep older links from the dashboard's capacity alerts working.
    $legacyLocation = filter_var($_GET['reservation_location'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$isJson && $actor['role'] === 'superadmin' && $legacyLocation !== false) {
        header('Location: ' . mypark_page_url('admin/reservations.php?' . http_build_query(['location' => $legacyLocation, 'status' => 'active'])), true, 302);
        exit;
    }
    if ($isJson && isset($_GET['assess_account'])) {
        if ($actor['role'] !== 'superadmin') throw new RuntimeException('Only Management can block or unblock accounts.', 403);
        $id = filter_var($_GET['assess_account'], FILTER_VALIDATE_INT);
        $account = array_column(MyParkData::$records['users'], null, 'id')[$id] ?? null;
        if (!$account || $account['role'] === 'superadmin') throw new RuntimeException('Account not available for restriction.', 404);
        $restrictions = [];
        foreach ($account['parking_restrictions'] ?? [] as $key => $restriction) {
            $restrictions[] = ['id' => $key, 'outstanding' => account_restriction_outstanding($restriction)] + $restriction;
        }
        if ($account['blocked']) {
            array_unshift($restrictions, ($account['login_restriction'] ?? [
                'reason' => $account['block_reason'] ?? t('Blocked'), 'until' => $account['blocked_until'] ?? null,
            ]) + ['id' => 'login', 'outstanding' => 0]);
        }
        foreach ($restrictions as &$restriction) $restriction['reason'] = t($restriction['reason']);
        unset($restriction);
        $compounds = account_financial_assessment($account, time());
        ops_json(['compounds' => $compounds, 'assessment_version' => account_assessment_version($compounds), 'restrictions' => $restrictions,
            'history' => array_reverse(array_slice($account['restriction_history'] ?? [], -20)),
            'reasons' => array_map(static fn($reason) => array_map('t', $reason), ACCOUNT_RESTRICTION_REASONS)]);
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
    if ($status === 401) require_login();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($status !== 403 || !($okuReviewAction || $leaveReviewAction))) {
        flash($okuReviewAction || $okuCapacityAction || $leaveReviewAction ? $error->getMessage() : 'Operation failed: ' . $error->getMessage());
        header('Location: ' . mypark_page_url($redirect), true, 303);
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
$paymentQuery = http_build_query(array_intersect_key(ajax_table_query(), array_flip(['payment_year', 'payment_month', 'payment_history', 'payment_date'])));
$statCards = [
    'lots' => ['Parking locations', 'admin/parking-locations.php'],
    'reservations' => ['Parking sessions', 'admin/reservations.php'],
    'active' => ['Active sessions', 'admin/reservations.php?status=active'],
    'revenue' => ['Parking payments recorded', $isSuperAdmin
        ? 'superadmin/payment-summary.php' . ($paymentQuery === '' ? '' : '?' . $paymentQuery)
        : 'admin/reservations.php?payment=paid'],
];
$mapsApiKey = $mapsId = '';
if ($availability !== null) {
    $mapsConfigPath = dirname(__DIR__) . '/config/maps.local.php';
    $mapsConfig = is_file($mapsConfigPath) ? require $mapsConfigPath : [];
    $mapsApiKey = trim((string)($mapsConfig['api_key'] ?? ''));
    $mapsId = trim((string)($mapsConfig['map_id'] ?? '')) ?: 'DEMO_MAP_ID';
}
head($isManagement ? 'Operations overview' : 'Dashboard', $isManagement ? 'ops-overview-page' : '');
?>
<link rel="stylesheet" href="assets/css/parking-map-markers.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-map-markers.css') ?>">
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<div class="operations-page ops-overview">
  <div class="ops-overview-heading">
    <div class="ops-page-intro">
      <?php if ($isManagement): ?>
        <p class="ops-overview-role">
          <?= te(OPS_ROLES[$actor['role']]) ?><?php if ($isSuperAdmin): ?> <span aria-hidden="true">·</span> <?= te('All locations') ?><?php endif; ?>
        </p>
        <h1><?= te($isSuperAdmin ? 'Management Dashboard' : 'Dashboard') ?></h1>
        <h2 class="ops-overview-subtitle"><?= te('Operations overview') ?></h2>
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
  <?php endif; ?>
  <div class="stats ops-overview-stats">
    <?php $statIcons = [
        'lots' => 'M19 10c0 5-7 10-7 10s-7-5-7-10a7 7 0 1 1 14 0Z M12 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z',
        'reservations' => 'M5 6h14v14H5z M8 4v4m8-4v4M5 10h14',
        'active' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z M12 7v5l3 2',
        'revenue' => 'M4 6h16v12H4z M4 10h16m-12 4h3',
    ]; ?>
    <?php foreach ($statCards as $key => [$label, $url]): ?>
      <?php $value = $key === 'revenue' ? 'RM ' . number_format($snapshot['summary'][$key], 2) : $snapshot['summary'][$key]; ?>
      <?php if ($isManagement): ?><a class="card ops-stat-link" href="<?= e($url) ?>">
      <?php else: ?><div class="card"><?php endif; ?>
        <?php if ($isManagement): ?>
          <span class="ops-stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($statIcons[$key]) ?>"/></svg>
          </span>
        <?php endif; ?>
        <small><?= te($label) ?></small><b data-ops-stat="<?= e($key) ?>"><?= e($value) ?></b>
      <?php if ($isManagement): ?></a><?php else: ?></div><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php if ($isSuperAdmin && ajax_table_fragment() === null) require dirname(__DIR__) . '/includes/payment-summary.php'; ?>
  <?php if ($isManagement): ?>
    <?php
      $reservationStatuses = ['scheduled' => 'Scheduled', 'active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
      $reservationCount = $snapshot['summary']['reservations'];
    ?>
    <section class="ops-panel ops-reservation-chart" id="reservation-status" aria-labelledby="reservation-status-heading">
      <div class="ops-panel-heading">
        <h2 id="reservation-status-heading"><?= te('Parking sessions by status') ?></h2>
        <span class="ops-reservation-chart__total" role="status">
          <?= te('Sessions shown') ?> <strong data-reservation-total><?= e(number_format($reservationCount)) ?></strong>
        </span>
      </div>
      <div class="ops-reservation-date-filter" role="group" aria-labelledby="chart-date-label" data-reservation-dates hidden>
        <strong id="chart-date-label"><?= te('Session creation date') ?> <small>MYT</small></strong>
        <div class="ops-reservation-date-controls">
          <div class="ops-reservation-date-presets">
            <button class="ops-button" type="button" data-reservation-period="all" aria-pressed="true"><?= te('All dates') ?></button>
            <button class="ops-button" type="button" data-reservation-period="today" aria-pressed="false"><?= te('Today') ?></button>
            <button class="ops-button" type="button" data-reservation-period="week" aria-pressed="false"><?= te('Last 7 days') ?></button>
          </div>
          <div class="ops-dates">
            <div>
              <label for="chart-created-from"><?= te('Start date') ?></label>
              <input type="date" id="chart-created-from" aria-describedby="chart-date-label">
            </div>
            <div>
              <label for="chart-created-to"><?= te('End date') ?></label>
              <input type="date" id="chart-created-to" aria-describedby="chart-date-label">
            </div>
          </div>
        </div>
      </div>
      <div class="ops-reservation-chart__body">
        <p class="ops-reservation-chart__empty" data-reservation-empty<?= $reservationCount ? ' hidden' : '' ?>><?= te('No parking sessions yet') ?></p>
        <dl class="ops-reservation-chart__bars" data-reservation-bars<?= !$reservationCount ? ' hidden' : '' ?>>
          <?php foreach ($reservationStatuses as $status => $label):
              $count = $snapshot['summary'][$status];
              $share = $reservationCount ? $count / $reservationCount * 100 : 0;
              $percent = rtrim(rtrim(number_format($share, 1, '.', ''), '0'), '.') . '%';
          ?>
            <div data-reservation-status="<?= e($status) ?>">
              <dt><?= te($label) ?></dt>
              <dd>
                <span class="ops-reservation-chart__track" aria-hidden="true">
                  <span class="ops-reservation-chart__bar" data-reservation-bar style="--status-share: <?= e(number_format($share, 4, '.', '')) ?>%"></span>
                </span>
                <strong data-reservation-count><?= e(number_format($count)) ?></strong>
                <span class="ops-reservation-chart__share" data-reservation-share><?= e($percent) ?></span>
              </dd>
            </div>
          <?php endforeach; ?>
        </dl>
      </div>
    </section>
  <?php endif; ?>
  <?php if ($availability !== null): ?>
    <section class="ops-panel" id="parking-availability" aria-labelledby="parking-availability-heading"
      data-map-enabled="true" data-maps-key="<?= e($mapsApiKey) ?>" data-maps-id="<?= e($mapsId) ?>">
      <div class="ops-panel-heading ops-availability-heading">
        <div>
          <h2 id="parking-availability-heading"><?= te('Parking Availability Map') ?></h2>
          <p class="ops-caption"><?= te('Browse parking locations to see available bays and staff check-ins.') ?></p>
        </div>
        <div class="ops-availability-actions">
          <p class="ops-availability-update muted" data-availability-checked hidden></p>
          <a class="btn" href="admin/reservations.php" data-reservations-link><?= te('View parking sessions') ?></a>
        </div>
      </div>
      <p class="ops-caption" data-maps-message role="status" hidden></p>
      <p class="ops-notice" data-availability-error role="alert" hidden></p>
      <div class="ops-availability-layout">
        <section class="ops-availability-sidebar" aria-labelledby="parking-availability-locations-heading">
          <div class="ops-availability-panel-title">
            <h3 id="parking-availability-locations-heading"><?= te('Parking locations') ?></h3>
          </div>
          <div class="ops-availability-search" data-availability-search-area hidden>
            <label for="availability-location-search"><?= te('Search parking locations') ?></label>
            <div class="ops-availability-search-input">
              <svg class="ops-availability-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="6"/><path d="m15 15 5 5"/></svg>
              <input type="search" id="availability-location-search" data-availability-search maxlength="120" autocomplete="off"
                     placeholder="<?= te('Search name, city or state') ?>" aria-controls="parking-availability-locations">
              <button type="button" class="btn btn-secondary" data-availability-clear
                      aria-label="<?= te('Clear search') ?>" hidden><?= te('Clear') ?></button>
            </div>
          </div>
          <p class="validation-sr-only" data-availability-search-status role="status"></p>
          <div class="ops-availability-controls" data-availability-controls hidden>
            <div class="ops-availability-pagination">
              <button type="button" class="btn btn-secondary" data-availability-prev aria-label="<?= te('Previous location') ?>" aria-controls="parking-availability-locations">‹</button>
              <span data-availability-position aria-live="polite"></span>
              <button type="button" class="btn btn-secondary" data-availability-next aria-label="<?= te('Next location') ?>" aria-controls="parking-availability-locations">›</button>
            </div>
          </div>
          <ul class="ops-availability-list" id="parking-availability-locations" data-availability-locations
              aria-label="<?= te('Parking locations') ?>" tabindex="0"></ul>
        </section>
        <section class="ops-availability-map" aria-labelledby="parking-availability-map-heading" hidden>
          <div class="ops-availability-map-heading">
            <div class="ops-availability-panel-title">
              <div>
                <h3 id="parking-availability-map-heading"><?= te('Parking map') ?></h3>
                <p data-map-location><?= te('All locations') ?></p>
              </div>
            </div>
            <button type="button" class="btn btn-secondary" data-map-overview>
              <svg class="ops-availability-inline-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 4v5h-5M4 20v-5h5M4.7 9a8 8 0 0 1 13.2-4L20 9M4 15l2.1 4A8 8 0 0 0 19.3 15"/></svg>
              <?= te('Reset map view') ?>
            </button>
          </div>
          <?php $mapLocateControls = 'availability-map'; require dirname(__DIR__) . '/includes/parking-map-locate.php'; ?>
          <div class="ops-availability-map-frame">
            <div class="ops-map-canvas parking-map-canvas" id="availability-map" data-parking-map role="region"
                 aria-label="<?= te('Map of parking locations') ?>" aria-describedby="availability-map-hint"></div>
          </div>
          <?php if ($mapsApiKey !== ''): ?>
            <small class="ops-availability-map-credit">
              <a href="https://www.geonames.org/">GeoNames</a> ·
              <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap</a>
            </small>
          <?php endif; ?>
          <p class="validation-sr-only" id="availability-map-hint"><?= te('Select a numbered marker to zoom in.') ?></p>
          <p class="ops-availability-map-hint" data-location-status role="status"></p>
        </section>
      </div>
      <noscript><p class="ops-caption"><?= te('Enable JavaScript to use the parking availability map.') ?></p></noscript>
    </section>
  <?php endif; ?>
  <?php if ($canReviewOku) require dirname(__DIR__) . '/includes/oku-review-workspace.php'; ?>
</div>
<script type="application/json" id="operations-data"><?= json_encode($snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/dashboard-table.js" defer></script>
<?php if ($availability !== null): ?>
<script src="assets/js/map-theme.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/map-theme.js') ?>" defer></script>
<script src="assets/js/parking-map-motion.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-map-motion.js') ?>" defer></script>
<script src="assets/js/parking-map-markers.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-map-markers.js') ?>" defer></script>
<script src="assets/js/parking-availability-map.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-availability-map.js') ?>" defer></script>
<?php endif; ?>
<script src="assets/js/dashboard.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/dashboard.js') ?>" defer></script>
<?php foot(showChatbot: !$canReviewOku); ?>
