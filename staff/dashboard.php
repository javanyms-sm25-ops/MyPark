<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/staff-data.php';
require_once dirname(__DIR__) . '/includes/parking-monitor-data.php';
$json = defined('MYPARK_JSON_REQUEST') || ($_GET['format'] ?? '') === 'json';
$page = $_GET['page'] ?? 'dashboard';
$pages = ['dashboard' => 'Staff dashboard', 'fines' => 'Compound Management', 'vehicles' => 'Vehicle Lookup', 'maintenance' => 'Parking Maintenance'];
try {
    $actor = staff_actor();
    if (!is_string($page) || !isset($pages[$page])) throw new RuntimeException('Staff page not found.', 404);
    if ($json && ($_GET['action'] ?? '') === 'parking_check') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new RuntimeException('Invalid request.', 400);
        check_csrf();
        $check = staff_parking_check($_POST['plate'] ?? null, $_POST['lot_id'] ?? null, time());
        staff_json(['check' => $check, 'unpaid' => staff_unpaid_fines($check['plate'])]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_POST['action'] ?? '') === 'leave_submit') {
            header('Location: ' . mypark_page_url('staff/attendance.php#leave-requests'), true, 307);
            exit;
        }
        $message = staff_change($actor, $_POST, $_FILES['photo'] ?? null);
        if ($json) staff_json(['message' => $message, 'data' => staff_client_data(staff_snapshot($actor), $page)]);
        flash($message);
        header('Location: ' . mypark_page_url('staff/dashboard.php?page=' . $page), true, 302);
        exit;
    }
    $snapshot = staff_snapshot($actor);
    if ($json && isset($_GET['table'])) staff_json(['table' => staff_table_page($snapshot, $page, ajax_table_query())]);
    if ($json) staff_json(['data' => staff_client_data($snapshot, $page)]);
} catch (RuntimeException $error) {
    $status = in_array($error->getCode(), [400, 401, 403, 404, 409, 422, 503], true) ? $error->getCode() : 500;
    if ($json) staff_json(['error' => $error->getMessage(), 'fields' => $error instanceof StaffValidationException ? $error->fields : (object)[]], $status);
    if ($status === 401) { header('Location: ' . mypark_page_url('pages/login.php')); exit; }
    http_response_code($status); echo e($error->getMessage()); exit;
}
header('Cache-Control: private, no-store');
if (in_array($page, ['maintenance', 'fines', 'vehicles'], true)) header('Permissions-Policy: camera=(self), microphone=()');
$dutyLots = $page === 'vehicles' ? parking_monitor_locations(mypark_database(), MyParkData::workspace(), $actor, MyParkData::$records['lots'], time()) : [];
$lookupLot = $_GET['lot_id'] ?? (count($dutyLots) === 1 ? (string)array_key_first($dutyLots) : '');
head($pages[$page]);
?>
<div id="staff-app" data-page="<?= e($page) ?>" data-photo-max-bytes="<?= STAFF_RECORD_PHOTO_LIMIT ?>"
     data-fine-min-cents="<?= STAFF_FINE_MIN_CENTS ?>" data-fine-max-cents="<?= STAFF_FINE_MAX_CENTS ?>" data-plate-max-length="<?= VEHICLE_PLATE_MAX_LENGTH ?>">
  <?php if ($page === 'vehicles'): ?>
    <nav class="staff-lookup-breadcrumb" aria-label="<?= te('Vehicle Lookup') ?>">
      <a href="staff/dashboard.php"><?= te('Home') ?></a><span aria-hidden="true">/</span><span aria-current="page"><?= te('Vehicle Lookup') ?></span>
    </nav>
  <?php endif; ?>
  <div class="staff-page-heading">
    <div>
      <h1 id="staff-page-title" tabindex="-1"><?= te($pages[$page]) ?></h1>
      <?php if ($page !== 'dashboard'): ?>
        <p class="staff-muted"><?= te([
          'fines' => 'Create and manage private parking compound records.',
          'vehicles' => 'Find compound and parking records for a vehicle plate.',
          'maintenance' => 'Track parking location issues from report to completion.',
        ][$page]) ?></p>
      <?php endif; ?>
    </div>
    <?php if ($page === 'dashboard'): ?>
      <time class="staff-dashboard-date" datetime="<?= e(date('Y-m-d')) ?>"><?= e(t(date('D')) . ', ' . date('j') . ' ' . t(date('F')) . ' ' . date('Y')) ?> · MYT</time>
    <?php endif; ?>
  </div>
  <?php if ($page === 'dashboard'): ?>
    <section class="staff-work-summary" aria-labelledby="staff-summary-heading">
      <h2 id="staff-summary-heading"><?= te('Work summary') ?></h2>
      <div class="staff-stats">
        <article><span><?= te('Total compounds') ?></span><strong><?= $snapshot['summary']['total_fines'] ?></strong><small><?= te('All compound records, including voids') ?></small></article>
        <article><span><?= te('Unpaid compounds') ?></span><strong><?= $snapshot['summary']['unpaid_fines'] ?></strong><small><?= te('Awaiting payment') ?></small></article>
        <article><span><?= te('Outstanding amount') ?></span><strong><?= staff_money($snapshot['summary']['outstanding_cents']) ?></strong><small><?= te('Unpaid records only') ?></small></article>
        <article><span><?= te('Open maintenance') ?></span><strong><?= $snapshot['summary']['open_maintenance'] ?></strong><small><?= te('Open or in progress') ?></small></article>
      </div>
    </section>
    <?php require dirname(__DIR__) . '/includes/staff-dashboard-shift.php'; ?>
    <?php
      $urgentMaintenance = $snapshot['summary']['urgent_maintenance'];
      $unassignedMaintenance = $snapshot['summary']['unassigned_maintenance'];
    ?>
    <section class="staff-card staff-maintenance-attention" aria-labelledby="maintenance-attention">
      <div class="staff-section-heading">
        <h2 id="maintenance-attention"><?= te('Needs attention') ?></h2>
        <?php if (!$urgentMaintenance && !$unassignedMaintenance): ?>
          <p class="staff-attention-clear"><span aria-hidden="true">✓</span><?= te('No urgent or unassigned maintenance issues.') ?></p>
        <?php else: ?>
          <div class="staff-attention-links">
            <?php if ($urgentMaintenance): ?>
              <a class="staff-button staff-secondary staff-attention-urgent" href="staff/dashboard.php?page=maintenance&amp;focus=urgent"><?= te('Urgent: {count}', ['count' => $urgentMaintenance]) ?> <span aria-hidden="true">→</span></a>
            <?php endif; ?>
            <?php if ($unassignedMaintenance): ?>
              <a class="staff-button staff-secondary" href="staff/dashboard.php?page=maintenance&amp;focus=unassigned"><?= te('Unassigned: {count}', ['count' => $unassignedMaintenance]) ?> <span aria-hidden="true">→</span></a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
    <?php $recentFines = array_slice(staff_table_page($snapshot, 'dashboard', ['table' => 'recent-fines'])['rows'], 0, 4); ?>
    <section class="staff-card" aria-labelledby="staff-recent-heading">
      <div class="staff-section-heading">
        <h2 id="staff-recent-heading"><?= te('Recent compound records') ?></h2>
        <?php if ($recentFines): ?>
          <a class="staff-button staff-secondary" href="staff/dashboard.php?page=fines"><?= te('Manage compounds') ?></a>
        <?php endif; ?>
      </div>
      <?php if ($recentFines): ?>
        <ul class="staff-recent-fines" role="list">
          <?php foreach ($recentFines as $fine): ?>
            <li>
              <div>
                <strong><?= e($fine['code']) ?> · <?= e($fine['plate']) ?></strong>
                <span class="staff-recent-violation"><?= te($fine['violation']) ?></span>
              </div>
              <div>
                <strong><?= e(staff_money($fine['amount_cents'])) ?></strong>
                <span class="staff-badge staff-badge--<?= e($fine['status']) ?>"><?= te(STAFF_FINE_STATUSES[$fine['status']]) ?></span>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="staff-recent-empty">
          <p><?= te('No compound records yet.') ?></p>
          <a class="staff-button staff-secondary" href="staff/dashboard.php?page=fines#staff-new"><?= te('New Compound') ?></a>
        </div>
      <?php endif; ?>
    </section>

  <?php elseif ($page === 'fines' || $page === 'maintenance'): ?>
    <section class="staff-card"><div class="staff-section-heading"><div><h2><?= te($page === 'fines' ? 'Compound records' : 'Maintenance records') ?></h2><span id="staff-record-count" class="staff-muted"></span></div>
      <button type="button" class="staff-button" id="staff-new"><?= te($page === 'fines' ? 'New Compound' : 'New maintenance record') ?></button></div>
      <div id="staff-records" data-kind="<?= e($page) ?>"></div>
    </section>
  <?php else: ?>
    <section class="staff-card staff-lookup-card" aria-labelledby="staff-lookup-title">
      <div class="staff-lookup-heading">
        <span class="staff-lookup-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4 4"/>
          </svg>
        </span>
        <div>
          <h2 id="staff-lookup-title"><?= te('Find a vehicle') ?></h2>
        </div>
      </div>
      <form id="staff-lookup" method="get">
      <input type="hidden" name="page" value="vehicles">
      <div class="staff-lookup-controls">
        <div>
          <label for="lookup-plate"><?= te('Vehicle plate') ?></label>
          <div class="table-search-field staff-lookup-plate">
            <input id="lookup-plate" name="plate" maxlength="<?= VEHICLE_PLATE_MAX_LENGTH ?>" autocapitalize="characters" spellcheck="false"
              placeholder="<?= te('Enter vehicle plate') ?>" aria-describedby="lookup-hint lookup-scan-status lookup-error"
              value="<?= e(is_string($_GET['plate'] ?? null) ? $_GET['plate'] : '') ?>" required>
          </div>
        </div>
        <div>
          <label for="lookup-lot-search"><?= te('Parking location') ?></label>
          <div class="staff-location-picker" data-staff-location-picker>
            <span class="staff-location-picker__icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 21s-6-5.2-6-10a6 6 0 1 1 12 0c0 4.8-6 10-6 10Z"/><circle cx="12" cy="11" r="2.2"/>
              </svg>
            </span>
            <input id="lookup-lot-search" type="search" data-location-search autocomplete="off"
              placeholder="<?= te('Search name, city, state or address') ?>" role="combobox" aria-autocomplete="list"
              aria-expanded="false" aria-controls="lookup-lot-options" aria-describedby="lookup-error"
              value="<?php foreach ($snapshot['locations'] as $location) { if (!$location['archived'] && $lookupLot === (string)$location['id']) { echo e($location['name']); break; } } ?>"
              required>
            <span class="staff-location-picker__chevron" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m6 9 6 6 6-6"/>
              </svg>
            </span>
            <ul id="lookup-lot-options" class="staff-location-picker__options" data-location-options role="listbox" hidden></ul>
            <select id="lookup-lot" name="lot_id" data-select-search="off" aria-hidden="true" tabindex="-1" hidden>
              <option value=""><?= te('Select a location') ?></option>
              <?php foreach ($snapshot['locations'] as $location): ?>
                <?php if ($location['archived']) continue; ?>
                <option value="<?= e($location['id']) ?>" data-area="<?= e(trim(($location['city'] ?? '') . ' ' . ($location['state'] ?? ''))) ?>"
                  <?= $lookupLot === (string)$location['id'] ? 'selected' : '' ?>><?= e($location['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <button type="submit" class="staff-button staff-lookup-submit">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>
          </svg>
          <span><?= te('Check parking') ?></span>
        </button>
      </div>
      <p class="staff-help" id="lookup-hint">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
          <circle cx="12" cy="12" r="9"/><path d="M12 10v6"/><circle cx="12" cy="7.5" r=".5" fill="currentColor"/>
        </svg>
        <span><?= te('Type the full plate or scan it with your camera. Check the detected plate before submitting.') ?></span>
      </p>
      <p class="staff-help" id="lookup-scan-status" role="status"></p>
      <p class="staff-field-error" id="lookup-error" role="alert" hidden></p>
      <p class="staff-help" id="lookup-status" role="status"></p>
      </form>
    </section>
    <div id="staff-lookup-results"></div>
  <?php endif; ?>
  <noscript><p class="staff-error-banner"><?= te('Enable JavaScript to manage these records.') ?></p></noscript>
</div>
<?php if ($page !== 'dashboard'): ?>
<dialog class="staff-dialog" id="staff-dialog" aria-labelledby="staff-dialog-title">
  <div class="staff-dialog-header"><h2 id="staff-dialog-title"></h2><button type="button" class="staff-button staff-secondary" id="staff-dialog-close"><?= te('Close') ?></button></div>
  <div id="staff-dialog-body"></div>
</dialog>
<script type="application/json" id="staff-data"><?= json_encode(staff_client_data($snapshot, $page), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php else: ?>
  <?php require dirname(__DIR__) . '/includes/date-range-dialog.php'; ?>
<?php endif; ?>
<?php if (in_array($page, ['vehicles', 'fines'], true)): ?>
  <script src="assets/js/plate-scanner.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/plate-scanner.js') ?>" defer></script>
<?php endif; ?>
<?php foot(); ?>
