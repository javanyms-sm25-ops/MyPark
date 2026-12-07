<?php

require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/parking-monitor-data.php';
require_once dirname(__DIR__) . '/includes/parking-space-view.php';
require_once dirname(__DIR__) . '/includes/parking-layout-image.php';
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
$title = $super ? 'Central parking monitor' : 'Live parking';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$error = '';
$formSection = '';
$csv = '';
$points = null;
$needsUpload = false;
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
        $csv = parking_monitor_layout_csv($layout);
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

            case 'publish_layout':
            case 'clear_layout':
                $clear = $action === 'clear_layout';
                if (!$clear) {
                    $csv = $_POST['layout_csv'] ?? '';
                    $points = $_POST['layout_points'] ?? null;
                    $needsUpload = ($_POST['layout_photo_expected'] ?? '') === '1'
                        || ($_FILES['layout_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
                }
                if (($_POST['confirm'] ?? '') !== '1') {
                    throw new RuntimeException($clear ? 'Confirm that you want to remove numbering.' : 'Confirm that you checked the layout against the site.', 422);
                }
                $bays = $clear ? [] : parking_monitor_read_layout($csv, $layout, $points);
                $image = $clear ? null : parking_layout_read_image($_FILES['layout_photo'] ?? null);
                $remove = $clear || ($_POST['remove_layout_photo'] ?? '') === '1';
                if ($needsUpload && $image === null && !$remove) {
                    throw new RuntimeException('Choose the replacement photo again before publishing.', 422);
                }
                $background = $image['metadata'] ?? ($remove ? [] : null);
                $updated = parking_spaces_publish($lot, $bookings, $bays, $revision, $now, $background);
                if (isset($updated['background'])) parking_monitor_validate_photo_bays($updated['bays']);
                if ($image !== null) parking_layout_write_image($image);
                parking_layout_clean_image_on_shutdown($layout['background'] ?? null, $updated['background'] ?? null);
                $before = $layout;
                $after = $updated;
                $reason = '';
                $auditAction = $clear ? 'Bay layout removed' : 'Bay layout published';
                $success = $clear ? 'Bay layout removed. Drivers can still choose the location.' : 'Bay layout published.';
                break;

            default:
                throw new RuntimeException('Unknown operation.', 400);
        }

        foreach (MyParkData::$records['lots'] as &$record) {
            if ((int)$record['id'] !== $lotId) continue;
            if ($updated !== ($record['parking_layout'] ?? null)) {
                $record['parking_layout'] = $updated;
                staff_store();
                staff_audit('parking-bay-layout', $lotId, $auditAction, $actor, $before, $after, $reason);
            }
            break;
        }
        unset($record);
        flash(['message' => $success, 'type' => 'success']);
        header('Location: ' . mypark_page_url('admin/parking-monitor.php?lot_id=' . $lotId . '#' . $formSection), true, 303);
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
$portfolio = $payload['operations']['locations'] ?? [];
$sessions = $payload['operations']['sessions'] ?? [];
$sessionCount = $payload['operations']['sessionCount'] ?? 0;
$upcoming = $payload['operations']['upcoming'] ?? [];
$upcomingCount = $payload['operations']['upcomingCount'] ?? 0;
$overallUsage = $payload['operations']['overallUsage'] ?? null;
$usage = $site['usage'] ?? null;
$manageAction = $site ? 'admin/parking-monitor.php?lot_id=' . $lotId : '';
$layoutRevision = $lot ? parking_spaces_revision($lot) : 0;
$audit = $super && $site ? array_slice(array_reverse(MyParkData::$records['staff_audit']['parking-bay-layout:' . $lotId] ?? []), 0, 20) : [];
$bayValue = parking_space_id($isPost && $action === 'update_bay' ? ($_POST['space_id'] ?? null) : null);
$backLink = $staff ? 'staff/attendance.php' : 'admin/parking-locations.php';
$bayStatus = array_column($payload['layout']['bays'] ?? [], 'status', 'id');
$currentBayState = $bayStatus[$bayValue] ?? '';
$layoutPhoto = $super && $lot ? parking_layout_public_background($lot) : null;
$editorPoints = $points ?? json_encode((object)array_column($layout['bays'] ?? [], 'polygon', 'id'), JSON_THROW_ON_ERROR);
$noStaffAssignment = $staff && $site === null && !$lots && $error === '';
head($title);
?>
<link rel="stylesheet" href="assets/css/parking-monitor.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-monitor.css') ?>">
<script src="assets/js/parking-monitor.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-monitor.js') ?>" defer></script>
<div class="parking-monitor" data-parking-monitor>
  <header class="parking-monitor-heading">
    <div>
      <h1><?= te($title) ?></h1>
      <p><?= te($super ? 'See how parking locations are being used and manage numbered bays.'
          : ($staff ? 'Check bays and active sessions during your assigned shift.'
          : 'Monitor active parking and manage bay availability at your assigned locations.')) ?></p>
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
      <?= te('Live parking access changed. Reload to see your assigned locations.') ?>
      <a href="admin/parking-monitor.php"><?= te('Reload live parking') ?></a>
    </p>
    <div class="parking-monitor-data" data-monitor-data>
      <section class="card parking-monitor-panel parking-monitor-overview" aria-labelledby="monitor-site-title">
        <div class="parking-monitor-toolbar">
          <form method="get" action="admin/parking-monitor.php" class="parking-monitor-location">
            <label><?= te('Parking location') ?>
              <select name="lot_id">
                <?php foreach ($lots as $location): ?>
                  <option value="<?= e($location['id']) ?>" <?= (int)$location['id'] === $lotId ? 'selected' : '' ?>><?= e($location['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button type="submit" class="btn ghost"><?= te('View location') ?></button>
          </form>
          <button type="button" class="btn ghost" data-monitor-refresh hidden><?= te('Refresh status') ?></button>
        </div>
        <div class="parking-monitor-summary">
          <div>
            <div class="parking-monitor-live">
              <span><?= te('Current availability') ?></span>
              <time data-monitor-checked datetime="<?= e($payload['checkedAt']) ?>"><?= e(date('H:i:s', strtotime($payload['checkedAt']))) ?> MYT</time>
            </div>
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
        <p class="parking-monitor-freshness" data-monitor-freshness role="status"><?= te('Based on MyPark bookings and checkout holds. Auto-refreshes every 20 seconds.') ?></p>
      </section>

      <details class="card parking-monitor-panel" aria-labelledby="monitor-upcoming-title"<?= ($payload['operations']['upcomingNextHour'] ?? 0) > 0 ? ' open' : '' ?>>
        <summary id="monitor-upcoming-title"><?= te('Upcoming reservations') ?> <strong class="parking-monitor-session-count" data-monitor-upcoming-count><?= e($upcomingCount) ?></strong></summary>
        <p><?= te('Starting within the next hour') ?> · <strong data-monitor-upcoming-hour><?= e($payload['operations']['upcomingNextHour'] ?? 0) ?></strong></p>
        <p data-monitor-upcoming-empty <?= $upcoming ? 'hidden' : '' ?>><?= te('No upcoming reservations at this location.') ?></p>
        <p data-monitor-upcoming-limit <?= $upcomingCount <= PARKING_MONITOR_SESSIONS_LIMIT ? 'hidden' : '' ?>><?= te('Showing the next 50 reservations.') ?></p>
        <div class="parking-monitor-table" role="region" aria-labelledby="monitor-upcoming-title" tabindex="0" data-monitor-upcoming-table <?= !$upcoming ? 'hidden' : '' ?>>
          <table>
            <thead><tr><th scope="col"><?= te('Parking bay') ?></th><th scope="col"><?= te('Vehicle plate') ?></th>
              <th scope="col"><?= te('Scheduled start') ?></th><th scope="col"><?= te('Scheduled end') ?></th><th scope="col"><?= te('Session reference') ?></th></tr></thead>
            <tbody data-monitor-upcoming>
              <?php foreach ($upcoming as $row): ?>
                <tr><th scope="row"><?= e($row['spaceId'] ?? '—') ?><small><?= te(PARKING_BAY_TYPES[$row['type']]) ?></small></th>
                    <td><?= e($row['plate']) ?></td><td><?= e($row['startsAt'] ? (new DateTimeImmutable($row['startsAt']))->format('d M Y, H:i') . ' MYT' : '—') ?></td>
                    <td><?= e($row['endsAt'] ? (new DateTimeImmutable($row['endsAt']))->format('d M Y, H:i') . ' MYT' : '—') ?></td><td>#<?= e($row['id']) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>

      <div class="parking-monitor-stage<?= $layout === null ? ' parking-monitor-stage--summary' : '' ?>">
        <?php parking_space_view_render($lot, MyParkData::$records['bookings'], monitor: true); ?>
        <section class="card parking-monitor-panel parking-monitor-inspection" data-monitor-inspection <?= $layout === null ? 'hidden' : '' ?> aria-labelledby="monitor-bay-title">
          <h2 id="monitor-bay-title"><?= te('Bay details') ?></h2>
          <p data-inspect-empty><?= te('Choose a bay on the map or in the list to inspect it.') ?></p>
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

      <?php if (!$staff && count($portfolio) > 1): ?>
        <details class="card parking-monitor-panel parking-monitor-portfolio" <?= $super ? 'open' : '' ?>>
          <summary><?= te($super ? 'All locations' : 'Assigned locations') ?></summary>
          <p class="parking-monitor-overall">
            <span><?= te('Overall occupancy') ?></span>
            <strong data-monitor-overall><?= $overallUsage === null ? '—' : e($overallUsage . '%') ?></strong>
            <small data-monitor-partial-capacity <?= !($payload['operations']['missingCapacity'] ?? false) ? 'hidden' : '' ?>>
              <?= te('Locations with capacity set') ?>
            </small>
          </p>
          <ul>
            <?php foreach ($portfolio as $row): ?>
              <li>
                <a href="admin/parking-monitor.php?lot_id=<?= e($row['id']) ?>" data-monitor-site="<?= e($row['id']) ?>"
                   <?= $row['id'] === $lotId ? 'aria-current="page"' : '' ?>>
                  <strong><?= e($row['name']) ?></strong>
                  <span><b data-site-usage><?= $row['usage'] === null ? '—' : e($row['usage'] . '%') ?></b>
                    <small data-site-busy <?= ($row['usage'] ?? 0) < 85 ? 'hidden' : '' ?>><?= te('High occupancy') ?></small></span>
                  <span class="parking-monitor-site-available"><?= te('Available') ?> <b data-site-available><?= e($row['available'] ?? '—') ?></b></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </details>
      <?php endif; ?>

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
        <details class="card parking-monitor-panel" id="manage-bay" <?= $formSection === 'manage-bay' ? 'open' : '' ?>>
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

      <?php if ($super): ?>
        <script src="assets/js/parking-layout-editor.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-layout-editor.js') ?>" defer></script>
        <details class="card parking-monitor-panel" id="manage-layout" <?= $layout === null || $formSection === 'manage-layout' ? 'open' : '' ?>>
          <summary><?= te('Manage numbered bay layout') ?></summary>
          <p><?= te('Set the bay numbers and trace them on a parking photo. Publish when the preview matches the site.') ?></p>
          <?php if ($error !== '' && $formSection === 'manage-layout'): ?><p class="error" role="alert"><?= te($error) ?></p><?php endif; ?>
          <?php if ($layout === null): ?><p class="hint"><?= te('This location currently uses capacity totals. Drivers can still start parking here.') ?></p><?php endif; ?>
          <form method="post" action="<?= e($manageAction) ?>#manage-layout" enctype="multipart/form-data" data-monitor-layout-form>
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="publish_layout">
            <input type="hidden" name="lot_id" value="<?= e($lotId) ?>"><input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
            <input type="hidden" name="layout_points" value="<?= e($editorPoints) ?>">
            <input type="hidden" name="layout_photo_expected" value="<?= $needsUpload ? '1' : '0' ?>">
            <?php if ($layout === null && $site['capacity'] > 0): ?>
              <button type="button" class="btn ghost" data-monitor-template data-capacity="<?= e($site['capacity']) ?>"
                data-oku="<?= e(parking_bay_counts($lot, [])['oku']['capacity']) ?>"
                data-zone="<?= e(parking_lot_zone($lot)) ?>" hidden><?= te('Create draft bay numbers') ?></button>
              <p class="hint" data-monitor-template-note hidden><?= te('Draft bay numbers added. Edit the labels to match the site.') ?></p>
            <?php endif; ?>
            <details class="parking-monitor-layout-grid" data-monitor-layout-grid <?= $csv === '' ? 'open' : '' ?>>
              <summary><?= te('Bay numbers and grid coordinates') ?></summary>
              <div class="parking-monitor-csv-help">
                <p><?= te('Enter one line per bay in the order below. Use regular for Zone A, zone_b for Zone B or oku for an accessible bay.') ?></p>
                <code><?= e(PARKING_MONITOR_CSV_HEADER) ?></code>
                <p><?= te('Use a 1000 × 1000 grid with X and Y from the top left. Rotation is measured in degrees. Bay counts must match the location settings.') ?></p>
              </div>
            <label for="parking-layout-csv"><?= te('Bay layout CSV') ?></label>
            <textarea id="parking-layout-csv" name="layout_csv" rows="8" maxlength="300000" spellcheck="false" required><?= e($csv) ?></textarea>
            </details>
            <section class="parking-layout-editor" aria-labelledby="parking-layout-editor-title" data-layout-editor hidden>
              <div class="parking-layout-editor-head">
                <h3 id="parking-layout-editor-title"><?= te('Parking photo and bay outlines') ?></h3>
                <p><?= te('Use a top-down or angled site image. Trace each bay clockwise around its painted edges.') ?></p>
              </div>
              <input type="hidden" name="MAX_FILE_SIZE" value="<?= PARKING_LOCATION_PHOTO_LIMIT ?>">
              <label for="parking-layout-photo"><?= te('Parking layout photo') ?></label>
              <input type="file" name="layout_photo" id="parking-layout-photo" accept="image/jpeg,image/png,image/webp" aria-describedby="parking-layout-photo-help">
              <small id="parking-layout-photo-help"><?= te('Optional. Use a JPG, PNG or WebP image under 2 MB.') ?></small>
              <?php if ($layoutPhoto): ?>
                <label class="parking-monitor-check"><input type="checkbox" name="remove_layout_photo" value="1" <?= ($_POST['remove_layout_photo'] ?? '') === '1' ? 'checked' : '' ?>>
                  <?= te('Remove the photo and show the grid') ?></label>
              <?php endif; ?>
              <div data-layout-image-edit hidden>
                <div class="parking-layout-editor-tools" data-layout-tracing-tools>
                  <label><?= te('Parking bay') ?><select data-layout-edit-bay aria-describedby="parking-layout-editor-progress"></select></label>
                  <button type="button" class="btn ghost" data-layout-trace><?= te('Trace bay corners') ?></button>
                  <button type="button" class="btn ghost" data-layout-undo hidden><?= te('Undo corner') ?></button>
                  <button type="button" class="btn ghost" data-layout-stop hidden><?= te('Cancel tracing') ?></button>
                  <button type="button" class="btn ghost" data-layout-next><?= te('Next untraced bay') ?></button>
                </div>
                <div class="parking-layout-editor-bar">
                  <p id="parking-layout-editor-progress" data-layout-progress role="status"></p>
                  <div class="parking-layout-zoom" role="group" aria-label="<?= te('Preview zoom') ?>">
                    <button type="button" class="btn ghost" data-layout-zoom="out" aria-label="<?= te('Zoom out') ?>">−</button>
                    <button type="button" class="btn ghost" data-layout-zoom="reset"><?= te('Fit preview') ?></button>
                    <button type="button" class="btn ghost" data-layout-zoom="in" aria-label="<?= te('Zoom in') ?>">+</button>
                  </div>
                </div>
                <figure class="parking-layout-preview" aria-label="<?= te('Parking layout preview') ?>">
                  <div class="parking-layout-canvas" data-layout-preview>
                    <img alt="<?= te('Parking layout preview') ?>" data-layout-photo data-published-url="<?= e($layoutPhoto['url'] ?? '') ?>" hidden>
                    <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" data-layout-points></svg>
                  </div>
                </figure>
                <details class="parking-layout-coordinates" data-layout-manual>
                  <summary><?= te('Enter corner coordinates') ?></summary>
                  <div class="parking-layout-corner-fields">
                    <?php for ($corner = 1; $corner <= 4; $corner++): ?>
                    <fieldset><legend><?= te('Corner {number}', ['number' => $corner]) ?></legend>
                      <label>X <input type="number" data-layout-coordinate min="0" max="1000" step="1" inputmode="numeric"></label>
                      <label>Y <input type="number" data-layout-coordinate min="0" max="1000" step="1" inputmode="numeric"></label>
                    </fieldset>
                    <?php endfor; ?>
                  </div>
                  <button type="button" class="btn ghost" data-layout-save-coordinates><?= te('Use these corners') ?></button>
                </details>
              </div>
              <p class="hint" data-layout-message role="status"></p>
            </section>
            <label class="parking-monitor-check"><input type="checkbox" name="confirm" value="1" required>
              <?= te('I checked that this layout matches the parking site.') ?></label>
            <button class="btn"><?= te('Publish bay layout') ?></button>
          </form>
          <?php if ($layout !== null): ?>
            <form method="post" action="<?= e($manageAction) ?>#manage-layout" class="parking-monitor-remove">
              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="clear_layout">
              <input type="hidden" name="lot_id" value="<?= e($lotId) ?>"><input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
              <label class="parking-monitor-check"><input type="checkbox" name="confirm" value="1" required>
                <?= te('Remove bay numbering and return to capacity-only booking.') ?></label>
              <button class="btn ghost"><?= te('Remove bay layout') ?></button>
            </form>
          <?php endif; ?>
        </details>

        <details class="card parking-monitor-panel parking-monitor-audit">
          <summary><?= te('Recent layout and bay changes') ?></summary>
          <?php if (!$audit): ?><p><?= te('No layout or bay changes have been recorded.') ?></p><?php else: ?>
            <ol>
              <?php foreach ($audit as $entry): ?>
                <li><strong><?= te($entry['action']) ?><?= isset($entry['after']['id']) ? ' · ' . e($entry['after']['id']) : '' ?></strong>
                  <small><?= e((new DateTimeImmutable($entry['at']))->format('d M Y, H:i')) ?> MYT · <?= e($entry['actor_name']) ?></small>
                  <?php if ($entry['reason'] !== ''): ?><span><?= e($entry['reason']) ?></span><?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>
        </details>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php foot(false); ?>
