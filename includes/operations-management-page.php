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

$isReservations = $managementTable === 'reservations';
$accountRoles = $isReservations ? [] : ops_account_creation_roles($actor);
$accountError = '';
$accountInput = [];
if (!$isReservations && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') !== 'create_account') {
        http_response_code(400);
        exit(te('Invalid request.'));
    }
    try {
        ops_create_account($actor, $_POST);
        flash(['message' => 'Account created.', 'type' => 'success']);
        header('Location: ' . mypark_page_url('admin/accounts.php'), true, 303);
        exit;
    } catch (RuntimeException $error) {
        http_response_code($error->getCode());
        if (!$accountRoles) exit(te($error->getMessage()));
        $accountError = $error->getMessage();
        $accountInput = array_intersect_key($_POST, array_flip(['name', 'email', 'role']));
    }
}
$showAccountForm = $accountRoles && (($_GET['add'] ?? '') === '1' || $accountError !== '');
$accountRole = array_key_exists($accountInput['role'] ?? '', $accountRoles) ? $accountInput['role'] : 'staff';
$snapshot = ops_snapshot($actor);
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
      <div class="<?= $isReservations ? '' : 'ops-account-intro' ?>">
        <h1 id="management-heading"><?= te($heading) ?></h1>
        <?php if (!$isReservations): ?>
          <p><?= te('Manage accounts, roles and access to MyPark.') ?></p>
        <?php endif; ?>
      </div>
      <?php if ($isReservations): ?>
        <span class="ops-count" data-total><?= te('{count} records', ['count' => count($snapshot[$managementTable])]) ?></span>
      <?php endif; ?>
      <?php if ($accountRoles): ?>
        <a class="btn ops-account-create-trigger" href="<?= e(mypark_page_url('admin/accounts.php?add=1#new-account')) ?>"
          aria-haspopup="dialog" aria-controls="new-account"><?= te('Add user') ?></a>
      <?php endif; ?>
    </div>
    <?php if ($accountRoles): ?>
      <?php require_once __DIR__ . '/password-requirements.php'; ?>
      <dialog class="ops-dialog ops-account-create" id="new-account" aria-labelledby="new-account-title" <?= $showAccountForm ? 'open' : '' ?>>
        <div class="ops-account-create-heading">
          <h2 id="new-account-title"><?= te('Add user') ?></h2>
          <a class="ops-account-create-close" data-close-account-create href="<?= e(mypark_page_url('admin/accounts.php')) ?>"
            aria-label="<?= te('Close') ?>"><span aria-hidden="true">×</span></a>
        </div>
        <?php if ($accountError !== ''): ?>
          <p class="registration-summary" role="alert"><?= te($accountError) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e(mypark_page_url('admin/accounts.php')) ?>"
          data-password-validation="new-account" data-submit-once>
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="create_account">
          <div class="ops-account-create-fields">
            <div>
              <label for="new-account-name"><?= te('Name') ?></label>
              <input id="new-account-name" name="name" value="<?= e($accountInput['name'] ?? '') ?>"
                autocomplete="off" minlength="2" maxlength="100" required autofocus>
            </div>
            <div>
              <label for="new-account-email"><?= te('Email address') ?></label>
              <input id="new-account-email" type="email" name="email" value="<?= e($accountInput['email'] ?? '') ?>"
                autocomplete="off" maxlength="254" required>
            </div>
            <div class="ops-account-create-role">
              <label for="new-account-role"><?= te('Role') ?></label>
              <select id="new-account-role" name="role" required>
                <?php foreach ($accountRoles as $role => $label): ?>
                  <option value="<?= e($role) ?>" <?= $role === $accountRole ? 'selected' : '' ?>><?= te($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label for="new-account-password"><?= te('Password') ?></label>
              <div class="password-field__control">
                <input id="new-account-password" name="password" type="password" autocomplete="new-password"
                  minlength="8" aria-describedby="new-account-requirements new-account-password-error"
                  data-requirements-error="<?= te(PASSWORD_REQUIREMENTS_ERROR) ?>" required>
              </div>
              <?php render_password_requirements('new-account-requirements'); ?>
              <p class="field-feedback" id="new-account-password-error" hidden><span data-error-text></span></p>
            </div>
            <div>
              <label for="new-account-confirm"><?= te('Confirm password') ?></label>
              <div class="password-field__control">
                <input id="new-account-confirm" name="confirm" type="password" autocomplete="new-password" minlength="8"
                  aria-describedby="new-account-confirm-error new-account-password-match" required>
              </div>
              <p class="field-feedback" id="new-account-confirm-error" aria-live="polite" hidden><span data-error-text></span></p>
              <p class="password-match" id="new-account-password-match" role="status"></p>
            </div>
          </div>
          <div class="ops-account-create-actions">
            <a class="btn btn-secondary" data-close-account-create href="<?= e(mypark_page_url('admin/accounts.php')) ?>"><?= te('Cancel') ?></a>
            <button type="submit" class="btn"><?= te('Create account') ?></button>
          </div>
        </form>
      </dialog>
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
          $columns = ['profile_picture' => 'Profile picture', 'name' => 'Name', 'email' => 'Email',
              'role_label' => 'Role', 'status' => 'Status', 'last_online_ts' => 'Last online'];
      }
      ops_table_fallback($managementTable, $rows, $heading, $columns, $isReservations ? 'No parking sessions yet' : 'No accounts yet');
      ?>
    </noscript>
  </section>
</div>
<?php require __DIR__ . '/operations-record-dialog.php'; ?>
<?php if (!$isReservations) require __DIR__ . '/account-photo-preview.php'; ?>
<script type="application/json" id="operations-data"><?= json_encode($snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php if ($isReservations) require __DIR__ . '/date-range-dialog.php'; ?>
<?php if ($accountRoles): ?>
<script src="assets/js/account-form-validation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/account-form-validation.js') ?>" defer></script>
<?php endif; ?>
<script src="assets/js/dashboard-table.js" defer></script>
<?php if (!$isReservations): ?>
<script src="assets/js/account-restrictions.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/account-restrictions.js') ?>" defer></script>
<?php endif; ?>
<script src="assets/js/dashboard.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/dashboard.js') ?>" defer></script>
<?php foot(showChatbot: !oku_can_review($actor)); ?>
