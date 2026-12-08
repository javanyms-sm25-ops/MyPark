<?php

require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/parking-monitor-data.php';
require_once dirname(__DIR__) . '/includes/parking-space-view.php';
require_once dirname(__DIR__) . '/includes/parking-layout-editor.php';
require_once dirname(__DIR__) . '/includes/staff-data.php';

require_login();
header('Cache-Control: private, no-store');
$actor = me();
if (!in_array($actor['role'], PARKING_MONITOR_ROLES, true)) {
    http_response_code(403);
    exit(te('You do not have access to live parking.'));
}

$staff = $actor['role'] === 'staff';
$super = $actor['role'] === 'superadmin';
$canManageBays = !$staff;
$now = time();
$title = 'Live parking';
$pageFragment = ($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') === 'live-parking';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$error = '';
$formSection = '';
$csv = '';
$points = null;
$payload = null;
$lotId = null;
$lot = null;
$lots = [];
$layout = null;
$action = '';

try {
    $lots = parking_monitor_locations(mypark_database(), MyParkData::workspace(), $actor, MyParkData::$records['lots'], $now);
    $requested = $isPost ? ($_POST['lot_id'] ?? '') : ($_GET['lot_id'] ?? null);
    $lotId = $requested === null ? array_key_first($lots) : parking_monitor_location_id($requested);
    if ($requested !== null && !isset($lots[$lotId])) {
        throw new RuntimeException('This parking location is unavailable or outside your access.', 404);
    }
    if ($lotId !== null) {
        $lot = $lots[$lotId];
        $layout = parking_spaces_layout($lot);
        $payload = parking_monitor_payload($lots, MyParkData::$records['bookings'], $lotId, $actor, $now);
    }

    if ($isPost) {
        check_csrf();
        $action = $_POST['action'] ?? '';
        if (!$canManageBays || (!$super && $action !== 'update_bay')) {
            throw new RuntimeException('You do not have permission to change this parking layout.', 403);
        }
        $formSection = $action === 'update_bay' ? 'manage-bay' : 'manage-layout';
        $revision = filter_var($_POST['revision'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($revision === false) throw new RuntimeException('Reload live parking before saving this change.', 409);
        $bookings = MyParkData::$records['bookings'];
        $nextDraft = $lot['parking_layout_draft'] ?? null;
        $draftToken = $_POST['draft_version'] ?? '';

        switch ($action) {
            case 'update_bay':
                $bayId = parking_space_id($_POST['space_id'] ?? null);
                $desired = $_POST['state'] ?? '';
                if ($bayId === null || !in_array($desired, ['unavailable', 'available'], true)) {
                    throw new RuntimeException('Choose a bay and its new status.', 422);
                }
                $before = array_column($layout['bays'] ?? [], null, 'id')[$bayId] ?? null;
                $reason = trim($_POST['reason'] ?? '');
                if ($reason === '' || preg_match('/\A.{1,200}\z/us', $reason) !== 1) {
                    throw new RuntimeException('Enter a reason of no more than 200 characters.', 422);
                }
                $updated = parking_spaces_set_unavailable($lot, $bookings, $bayId, $desired === 'unavailable', $revision, $now);
                $after = array_column($updated['bays'], null, 'id')[$bayId];
                $auditAction = $desired === 'unavailable' ? 'Bay made unavailable' : 'Bay reopened';
                $success = 'Parking bay status saved.';
                break;

            case 'save_layout_draft':
            case 'publish_layout':
            case 'clear_layout':
                $clear = $action === 'clear_layout';
                $savingDraft = $action === 'save_layout_draft';
                if (!$clear) {
                    $csv = $_POST['layout_csv'] ?? '';
                    $points = $_POST['layout_points'] ?? null;
                }
                if ($clear && ($_POST['confirm'] ?? '') !== '1') {
                    throw new RuntimeException('Confirm that you want to remove numbering.', 422);
                }
                parking_spaces_require_revision($lot, $revision);
                if (!$clear) parking_editor_check_draft($lot, $draftToken);
                [$background, $image] = $clear ? [[], null] : parking_editor_background($lot, $_POST, $_FILES['layout_photo'] ?? null);
                if ($savingDraft) {
                    $nextDraft = parking_editor_draft($lot, $revision, $draftToken, $csv, $points ?? '{}', $background);
                    $success = 'Parking layout draft saved.';
                } else {
                    $bays = $clear ? [] : parking_monitor_read_layout($csv, $layout, $points);
                    $updated = parking_spaces_publish($lot, $bookings, $bays, $revision, $now, $background);
                    parking_editor_validate_geometry($updated['bays'], isset($updated['background']));
                    if ($layout !== null && array_replace($updated, ['revision' => $revision]) === $layout) {
                        $updated = $layout;
                    }
                    if (!$clear) $nextDraft = null;
                    $before = $layout;
                    $after = $updated;
                    $reason = '';
                    $auditAction = $clear ? 'Bay layout removed' : 'Bay layout published';
                    $success = $clear ? 'Bay layout removed. Drivers can still choose the location.' : 'Bay layout published.';
                }
                if ($image !== null) parking_layout_write_image($image);
                parking_layout_clean_images_on_shutdown(
                    [$layout['background'] ?? [], $lot['parking_layout_draft']['background'] ?? []],
                    [($savingDraft ? $layout : $updated)['background'] ?? [], $nextDraft['background'] ?? []]
                );
                break;

            default:
                throw new RuntimeException('Unknown operation.', 400);
        }

        foreach (MyParkData::$records['lots'] as &$record) {
            if ((int)$record['id'] !== $lotId) continue;
            if ($nextDraft === null) unset($record['parking_layout_draft']);
            else $record['parking_layout_draft'] = $nextDraft;
            if (isset($updated) && $updated !== ($record['parking_layout'] ?? null)) {
                $record['parking_layout'] = $updated;
                staff_store();
                staff_audit('parking-bay-layout', $lotId, $auditAction, $actor, $before, $after, $reason);
            }
            break;
        }
        unset($record);
        flash(['message' => $success, 'type' => 'success']);
        $destination = match ($action) {
            'save_layout_draft' => '&editor=1#manage-layout',
            'update_bay' => '&bay_status=1#manage-bay',
            default => '#monitor-space-heading',
        };
        header('Location: ' . mypark_page_url('admin/parking-monitor.php?lot_id=' . $lotId . $destination), true, 303);
        exit;
    }
} catch (RuntimeException $failure) {
    if ($failure instanceof PDOException) {
        error_log('MyPark parking monitor failed: ' . $failure->getMessage());
        http_response_code(503);
        $error = 'Live parking is temporarily unavailable. Try refreshing the page.';
        $payload = null;
    } else {
        http_response_code(in_array($failure->getCode(), [400, 403, 404, 409, 422, 503], true) ? $failure->getCode() : 422);
        $error = $failure->getMessage();
    }
}

$statusLabels = parking_space_status_labels();
$site = $payload['location'] ?? null;
$sessions = $payload['operations']['sessions'] ?? [];
$sessionCount = $payload['operations']['sessionCount'] ?? 0;
$usage = $site['usage'] ?? null;
$manageAction = $site ? 'admin/parking-monitor.php?lot_id=' . $lotId : '';
$layoutRevision = $lot ? parking_spaces_revision($lot) : 0;
$editingLayout = $super && $site && ($formSection === 'manage-layout' || ($_GET['editor'] ?? '') === '1');
$showMaintenance = $formSection === 'manage-bay' || ($_GET['bay_status'] ?? '') === '1';
$renderLayoutEditor = $super ? static function () use (
    $lot, $layout, $isPost, $action, $formSection, $site, $layoutRevision, $csv, $points, $error, $manageAction, $lotId
): void {
    require dirname(__DIR__) . '/includes/parking-layout-editor-view.php';
} : null;
$bayValue = parking_space_id($isPost && $action === 'update_bay' ? ($_POST['space_id'] ?? null) : null);
$backLink = $staff ? 'staff/attendance.php' : 'admin/parking-locations.php';
$bayStatus = array_column($payload['layout']['bays'] ?? [], 'status', 'id');
$currentBayState = $bayStatus[$bayValue] ?? '';
$noStaffAssignment = $staff && $site === null && !$lots && $error === '';
if ($pageFragment) {
    header('X-MyPark-Page: live-parking');
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . current_language());
} else {
    head($title);
}
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/parking-monitor.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-monitor.css') ?>">
<script src="assets/js/parking-monitor.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-monitor.js') ?>" defer></script>
<?php parking_space_view_assets(); ?>
<?php if ($super): ?>
  <link rel="stylesheet" href="assets/css/parking-layout-editor.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-layout-editor.css') ?>">
  <script src="assets/js/parking-layout-editor.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-layout-editor.js') ?>" defer></script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/page-navigation-status.php'; ?>
<?php endif; ?>
<div class="parking-monitor" data-parking-monitor data-ajax-page="live-parking" data-ajax-post data-page-validate-first>
  <?php if ($pageFragment) localized_flash(flash() ?? ''); ?>
  <header class="parking-monitor-heading">
    <div>
      <h1><?= te($title) ?></h1>
      <p><?= te(match ($actor['role']) {
          'superadmin' => 'Check bay availability and active sessions, and edit numbered bay layouts.',
          'staff' => 'Check bays and active sessions during your assigned shift.',
          default => 'Monitor active parking and manage bay availability at your assigned locations.',
      }) ?></p>
    </div>
    <?php if ($staff && $site !== null): ?>
      <a class="btn" href="<?= e('staff/dashboard.php?' . http_build_query(['page'=>'vehicles','lot_id'=>$lotId])) ?>"><?= te('Check a vehicle') ?></a>
    <?php endif; ?>
    <?php if (!$noStaffAssignment): ?>
      <a class="btn ghost" href="<?= e($backLink) ?>"><?= te($staff ? 'My attendance' : 'Parking locations') ?></a>
    <?php endif; ?>
  </header>

  <?php if ($error !== '' && $formSection === ''): ?><p class="error" role="alert"><?= te($error) ?></p><?php endif; ?>
  <?php if ($noStaffAssignment): ?>
    <section class="card parking-monitor-panel parking-monitor-offshift" aria-labelledby="live-parking-offshift-title">
      <span class="parking-monitor-offshift-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
          <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
      </span>
      <div class="parking-monitor-offshift-content">
        <div class="parking-monitor-offshift-heading">
          <h2 id="live-parking-offshift-title"><?= te('No active shift assignment') ?></h2>
          <span class="parking-monitor-offshift-status"><?= te('Shift required') ?></span>
        </div>
        <p><?= te('Live parking opens during your assigned shift. Check My Attendance for your work location and shift times.') ?></p>
        <a class="staff-button" href="<?= e($backLink) ?>"><?= te('Go to My Attendance') ?></a>
      </div>
    </section>
  <?php elseif ($site === null): ?>
    <section class="card parking-monitor-panel">
      <?php if ($lots): ?>
        <h2><?= te('Choose an available location') ?></h2>
        <ul class="parking-monitor-links"><?php foreach ($lots as $location): ?>
          <li><a href="admin/parking-monitor.php?lot_id=<?= e($location['id']) ?>"><?= e($location['name']) ?></a></li>
        <?php endforeach; ?></ul>
      <?php elseif ($error === ''): ?>
        <h2><?= te('No parking locations assigned') ?></h2>
        <p><?= te($super ? 'Add a parking location to start monitoring availability.'
            : 'Ask a Super Admin to grant location access in Attendance settings.') ?></p>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <p class="parking-monitor-access" role="alert" data-monitor-restricted hidden>
      <span data-monitor-rechecking><?= te('Live parking access changed. Checking your assigned locations…') ?></span>
      <span data-monitor-session-ended hidden><?= te('Your session has expired.') ?> <a href="pages/login.php"><?= te('Sign in again') ?></a></span>
    </p>
    <div class="parking-monitor-data" data-monitor-data>
      <section class="card parking-monitor-panel parking-monitor-overview" aria-labelledby="monitor-site-title">
        <div class="parking-monitor-toolbar">
          <form method="get" action="admin/parking-monitor.php" class="parking-monitor-location" data-page-auto-submit>
            <label for="monitor-location-select" id="monitor-location-label"><?= te('Parking location') ?></label>
            <select name="lot_id" id="monitor-location-select">
              <?php foreach ($lots as $location): ?>
                <option value="<?= e($location['id']) ?>" data-city="<?= e($location['city'] ?? '') ?>"
                  <?= (int)$location['id'] === $lotId ? 'selected' : '' ?>><?= e($location['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn ghost" data-location-fallback><?= te('View location') ?></button>
            <button type="button" class="parking-monitor-location-toggle" id="monitor-location-toggle"
              aria-expanded="false" aria-controls="monitor-location-options"
              aria-labelledby="monitor-location-label monitor-location-name" hidden>
              <svg aria-hidden="true" class="parking-monitor-location-pin" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>
              </svg>
              <span id="monitor-location-name"><?= e($site['name']) ?></span>
              <svg aria-hidden="true" class="parking-monitor-location-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div class="parking-monitor-location-popup" id="monitor-location-options" hidden>
              <div class="parking-monitor-location-search">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                  stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
                <input type="search" data-location-search autocomplete="off"
                  aria-label="<?= te('Search parking locations') ?>" placeholder="<?= te('Search parking locations') ?>">
              </div>
              <ul class="parking-monitor-location-list" data-location-list></ul>
              <p class="parking-monitor-location-empty" role="status" hidden><?= te('No matching parking locations.') ?></p>
            </div>
          </form>
        </div>
        <div class="parking-monitor-summary">
          <div>
            <h2 id="monitor-site-title"><?= e($site['name']) ?></h2>
            <?php if ($site['city'] !== ''): ?><p class="parking-monitor-city"><?= e($site['city']) ?></p><?php endif; ?>
          </div>
          <div class="parking-monitor-usage">
            <span id="monitor-occupancy-label"><?= te('Occupancy') ?></span>
            <strong data-monitor-metric="usage"><?= $usage === null ? '—' : e($usage . '%') ?></strong>
            <meter aria-labelledby="monitor-occupancy-label" min="0" max="100" value="<?= e($usage ?? 0) ?>"
              data-monitor-occupancy <?= $usage === null ? 'hidden' : '' ?>></meter>
          </div>
        </div>
        <dl class="parking-monitor-metrics">
          <?php foreach (array_intersect_key($statusLabels, array_flip(['available', 'occupied', 'held', 'unavailable'])) as $metric => $label): ?>
            <div class="parking-monitor-metric" data-monitor-status="<?= e($metric) ?>">
              <dt><?= te($label) ?></dt><dd data-monitor-metric="<?= e($metric) ?>"><?= e($site[$metric] ?? '—') ?></dd>
            </div>
          <?php endforeach; ?>
        </dl>
      </section>

      <div class="parking-monitor-stage<?= $layout === null ? ' parking-monitor-stage--summary' : '' ?>">
        <?php parking_space_view_render($lot, MyParkData::$records['bookings'], monitor: true,
            renderEditor: $renderLayoutEditor, editing: $editingLayout); ?>
        <section class="card parking-monitor-panel parking-monitor-inspection" data-monitor-inspection <?= $layout === null ? 'hidden' : '' ?> aria-labelledby="monitor-bay-title">
          <h2 id="monitor-bay-title"><?= te('Bay details') ?></h2>
          <p data-inspect-empty><?= te('Choose a bay on the map to inspect it.') ?></p>
          <div data-inspect-detail hidden>
            <span class="parking-monitor-bay" data-inspect-id></span>
            <span class="parking-monitor-state" data-inspect-status></span>
            <dl>
              <div><dt><?= te('Row') ?></dt><dd data-inspect-row></dd></div>
              <div><dt><?= te('Parking bay type') ?></dt><dd data-inspect-type></dd></div>
              <div data-inspect-session hidden><dt><?= te('Vehicle plate') ?></dt><dd data-inspect-plate></dd></div>
              <div data-inspect-session hidden><dt><?= te('Scheduled end') ?></dt><dd data-inspect-end></dd></div>
              <div data-inspect-session hidden><dt><?= te('Session reference') ?></dt><dd data-inspect-reference></dd></div>
              <div data-inspect-upcoming hidden><dt><?= te('Next reservation') ?></dt><dd data-inspect-next-reservation></dd></div>
            </dl>
            <?php if ($staff): ?><a class="btn ghost" href="staff/dashboard.php?page=vehicles" data-inspect-lookup hidden><?= te('Check this vehicle') ?></a><?php endif; ?>
            <?php if ($canManageBays): ?><a href="<?= e(mypark_page_anchor('manage-bay')) ?>" data-monitor-maintenance-link><?= te('Manage bay availability') ?></a><?php endif; ?>
          </div>
        </section>
      </div>

      <section class="card parking-monitor-panel" aria-labelledby="monitor-sessions-title">
        <div class="parking-monitor-section-head"><h2 id="monitor-sessions-title"><?= te('Active parking sessions') ?></h2>
           <strong class="parking-monitor-session-count" data-monitor-session-count><?= e($sessionCount) ?></strong></div>
        <p data-monitor-empty <?= $sessions ? 'hidden' : '' ?>><?= te('No active MyPark sessions at this location.') ?></p>
          <p data-monitor-limit <?= $sessionCount <= PARKING_MONITOR_SESSIONS_LIMIT ? 'hidden' : '' ?>>
          <?= te('Showing the 50 most recent active sessions. Choose a numbered bay to inspect its session.') ?>
        </p>
        <div class="parking-monitor-table" role="region" aria-labelledby="monitor-sessions-title" tabindex="0" data-monitor-table <?= !$sessions ? 'hidden' : '' ?>>
          <table>
            <thead><tr><th scope="col"><?= te('Parking bay') ?></th><th scope="col"><?= te('Vehicle plate') ?></th>
              <th scope="col"><?= te('Scheduled end') ?></th><th scope="col"><?= te('Session reference') ?></th></tr></thead>
            <tbody data-monitor-sessions>
              <?php foreach ($sessions as $row): ?>
                <tr><th scope="row"><?= e($row['spaceId'] ?? '—') ?><small><?= te(PARKING_BAY_TYPES[$row['type']]) ?></small></th>
                    <td><?= e($row['plate']) ?></td><td><?= e($row['endsAt'] ? (new DateTimeImmutable($row['endsAt']))->format('d M Y, H:i') . ' MYT' : '—') ?></td>
                    <td>#<?= e($row['id']) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <?php if ($canManageBays && $layout !== null): ?>
        <details class="card parking-monitor-panel" id="manage-bay" <?= $showMaintenance ? 'open data-page-focus' : '' ?>>
          <summary><?= te('Manage bay availability') ?></summary>
          <p><?= te('Close a free bay for maintenance or reopen it. Active sessions and reservations keep their bay.') ?></p>
          <?php if ($error !== '' && $formSection === 'manage-bay'): ?><p class="error" role="alert"><?= te($error) ?></p><?php endif; ?>
          <form method="post" action="<?= e($manageAction) ?>#manage-bay" class="parking-monitor-form" data-monitor-maintenance>
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="update_bay">
            <input type="hidden" name="lot_id" value="<?= e($lotId) ?>"><input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
            <label><?= te('Parking bay') ?><select name="space_id" required>
              <option value=""><?= te('Choose a bay') ?></option>
              <?php foreach ($layout['bays'] as $bay): ?>
                <option value="<?= e($bay['id']) ?>" <?= $bayValue === $bay['id'] ? 'selected' : '' ?>>
                  <?= e($bay['id'] . ' · ' . t($statusLabels[$bayStatus[$bay['id']]])) ?>
                </option>
              <?php endforeach; ?>
            </select></label>
            <label><?= te('New status') ?><select name="state" required>
                <option value="unavailable" <?= ($isPost ? ($_POST['state'] ?? '') === 'unavailable' : $currentBayState !== 'unavailable') ? 'selected' : '' ?>><?= te('Unavailable') ?></option>
                <option value="available" <?= ($isPost ? ($_POST['state'] ?? '') === 'available' : $currentBayState === 'unavailable') ? 'selected' : '' ?>><?= te('Available') ?></option>
            </select></label>
            <label class="parking-monitor-reason"><?= te('Reason') ?><input name="reason" maxlength="200" type="text" required
              value="<?= e($action === 'update_bay' && is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '') ?>"></label>
            <p class="hint" data-monitor-maintenance-hint hidden><?= te('This bay has an active session or reservation. Wait for it to end.') ?></p>
            <button class="btn"><?= te('Save bay status') ?></button>
          </form>
        </details>
      <?php endif; ?>

    </div>
  <?php endif; ?>
</div>
<?php if ($pageFragment) exit; ?>
<script src="assets/js/page-navigation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(false); ?>
