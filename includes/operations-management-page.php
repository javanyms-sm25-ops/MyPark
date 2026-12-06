<?php
const MYPARK_ADMIN_PAGE = true;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/dashboard-data.php';

header('Cache-Control: private, no-store');
try {
    $actor = ops_actor();
} catch (RuntimeException $error) {
    if ($error->getCode() === 401) {
        header('Location: ../pages/login.php');
        exit;
    }
    http_response_code(403);
    exit(te($error->getMessage()));
}

$snapshot = ops_snapshot($actor);
$isReservations = $managementTable === 'reservations';
$location = $isReservations ? filter_var($_GET['location'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
$status = $isReservations ? ($_GET['status'] ?? '') : '';
if (!in_array($status, OPS_RESERVATION_STATUSES, true)) $status = '';
$payment = $isReservations && in_array($actor['role'], ['admin', 'superadmin'], true) && ($_GET['payment'] ?? '') === 'paid' ? 'paid' : '';
$heading = $isReservations ? 'Parking sessions' : 'Account Management';
$panelId = $isReservations ? 'reservation-management' : 'account-management';
head($heading);
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<div class="operations-page">
  <section class="ops-panel ops-management-panel" id="<?= $panelId ?>" aria-labelledby="management-heading">
    <div class="ops-panel-heading">
      <h1 id="management-heading"><?= te($heading) ?></h1>
      <span class="ops-count" data-total><?= te('{count} records', ['count' => count($snapshot[$managementTable])]) ?></span>
    </div>
    <?php if (!$isReservations): ?>
      <p class="ops-caption"><?= te('Only Super Admin can block or unblock accounts.') ?></p>
    <?php endif; ?>
    <div data-table-host="<?= $managementTable ?>" data-initial-location="<?= e($location === false ? '' : $location) ?>"
         data-initial-status="<?= e($status) ?>" data-initial-payment="<?= e($payment) ?>">
      <p class="ops-initial"><?= te($isReservations ? 'Preparing parking sessions…' : 'Preparing account table…') ?></p>
    </div>
    <noscript>
      <?php
      require_once __DIR__ . '/operations-table-fallback.php';
      $rows = $snapshot[$managementTable];
      if ($isReservations) {
          $rows = ops_filter_sort($rows, $managementTable, ['location' => $location, 'status' => $status, 'payment' => $payment]);
          $columns = ['user' => 'Member', 'lot' => 'Location', 'plate' => 'Plate', 'status' => 'Status'];
          if ($payment) $columns['paid_amount'] = 'Amount paid';
      } else {
          $columns = ['profile_picture' => 'Profile picture', 'name' => 'Name', 'email' => 'Email', 'role_label' => 'Role', 'status' => 'Status'];
      }
      ops_table_fallback($managementTable, $rows, $heading, $columns, $isReservations ? 'No parking sessions yet' : 'No accounts yet');
      ?>
    </noscript>
  </section>
</div>
<?php require __DIR__ . '/operations-record-dialog.php'; ?>
<?php if (!$isReservations): ?>
  <dialog class="ops-dialog ops-account-photo-preview" id="account-photo-preview" aria-labelledby="account-photo-preview-heading">
    <div class="ops-account-photo-preview-heading">
      <h2 id="account-photo-preview-heading"><?= te('Profile Picture Preview') ?></h2>
      <form method="dialog">
        <button type="submit" aria-label="<?= te('Close') ?>" autofocus>×</button>
      </form>
    </div>
    <p role="status" hidden><?= te('Profile picture could not be loaded.') ?></p>
  </dialog>
<?php endif; ?>
<script type="application/json" id="operations-data"><?= json_encode($snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php if ($isReservations) require __DIR__ . '/date-range-dialog.php'; ?>
<script src="assets/js/dashboard-table.js" defer></script>
<script src="assets/js/dashboard.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/dashboard.js') ?>" defer></script>
<?php foot(showChatbot: !oku_can_review($actor)); ?>
