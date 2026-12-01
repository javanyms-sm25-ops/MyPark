<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
require_once dirname(__DIR__) . '/includes/parking-pass.php';
require_once dirname(__DIR__) . '/includes/receipt-data.php';

header('Cache-Control: private, no-store');
$actor = me();
$super = $actor['role'] === 'superadmin';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$super) {
        http_response_code(403);
        exit(te('Only Super Admin can change the pass plan.'));
    }
    check_csrf();
    try {
        parking_pass_save_plan($actor, $_POST);
        flash(['message' => 'Parking pass settings saved.', 'type' => 'success']);
        header('Location: parking-passes.php#pass-plan', true, 303);
        exit;
    } catch (RuntimeException $failure) {
        http_response_code($failure->getCode());
        $error = $failure->getMessage();
    }
}

$plan = parking_pass_plan();
$now = time();
$accounts = array_column(MyParkData::$records['users'], 'name', 'id');
$rows = [];
$counts = array_fill_keys(array_keys(PARKING_PASS_STATUSES), 0);
$total = 0;
foreach (array_reverse(MyParkData::$records['parking_passes'] ?? []) as $pass) {
    $status = parking_pass_status($pass, $now);
    $counts[$status]++;
    $total += $pass['price_cents'];
    $rows[] = $pass + ['status' => $status, 'member' => $accounts[$pass['user_id']] ?? '—'];
}
$view = ajax_table_view('parking-passes', $rows, [
    'member' => 'Member', 'plate' => 'Vehicle plate', 'status' => 'Status', 'ends_at' => 'Valid until',
    'price_cents' => 'Amount paid', 'id' => 'Pass reference',
], [
    'numeric' => ['price_cents'], 'empty' => 'No parking passes have been purchased.',
    'search_label' => 'Search member, plate or pass reference',
    'filter' => ['label' => 'Pass status', 'field' => 'status', 'choices' => ['' => 'All statuses'] + PARKING_PASS_STATUSES],
]);
head('Parking passes');
?>
<link rel="stylesheet" href="assets/css/parking-pass.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-pass.css') ?>">
<div class="parking-pass-page">
  <header class="parking-pass-hero card">
    <div>
      <h1><?= te('Parking passes') ?></h1>
      <p><?= te('Verify vehicle coverage and review monthly pass purchases.') ?></p>
    </div>
    <div class="pass-hero-price"><strong><?= e(receipt_money($plan['price_cents'])) ?></strong>
      <span><?= te($plan['on_sale'] ? 'Sales open' : 'Sales paused') ?> · <?= te('per 30 days') ?></span></div>
  </header>

  <dl class="pass-metrics">
    <div class="card"><dt><?= te('Active passes') ?></dt><dd><?= e($counts['active']) ?></dd></div>
    <div class="card"><dt><?= te('Upcoming renewals') ?></dt><dd><?= e($counts['upcoming']) ?></dd></div>
    <div class="card"><dt><?= te('Expired passes') ?></dt><dd><?= e($counts['expired']) ?></dd></div>
    <div class="card"><dt><?= te('Pass payments recorded') ?></dt><dd><?= e(receipt_money($total)) ?></dd></div>
  </dl>

  <section class="card pass-panel" aria-labelledby="pass-records-title">
    <h2 id="pass-records-title"><?= te('Pass purchase records') ?></h2>
    <?php ajax_table_begin($view); ?>
      <div class="pass-table-wrap" role="region" aria-labelledby="pass-records-title" tabindex="0">
        <table>
          <?php ajax_table_head($view); ?>
          <tbody>
            <?php foreach ($view['rows'] as $row): ?>
              <tr>
                <th scope="row"><?= e($row['member']) ?></th><td><?= e($row['plate']) ?></td>
                <td><span class="pass-badge" data-pass-status="<?= e($row['status']) ?>"><?= te(PARKING_PASS_STATUSES[$row['status']]) ?></span></td>
                <td><?= e(parking_pass_time($row['ends_at'])) ?><small><?= te('Valid from') ?> · <?= e(parking_pass_time($row['starts_at'])) ?></small></td>
                <td class="ajax-table-number"><?= e(receipt_money($row['price_cents'])) ?></td>
                <td><?= e($row['id']) ?><small><?= e(parking_pass_time($row['purchased_at'])) ?></small></td>
              </tr>
            <?php endforeach; ?>
            <?php ajax_table_empty($view); ?>
          </tbody>
        </table>
      </div>
    <?php ajax_table_end($view); ?>
  </section>

  <?php if ($super): ?>
    <section class="card pass-panel" id="pass-plan" aria-labelledby="pass-plan-title">
      <h2 id="pass-plan-title"><?= te('Pass plan settings') ?></h2>
      <p class="muted"><?= te('Price and sales settings apply to future purchases and renewals. Paid passes keep their original price and dates.') ?></p>
      <?php if ($error !== ''): ?><p class="error" role="alert"><?= te($error) ?></p><?php endif; ?>
      <form method="post" action="admin/parking-passes.php#pass-plan" class="pass-plan-form">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="revision" value="<?= e($plan['revision'] ?? 0) ?>">
        <label for="pass-price"><?= te('Price per 30 days (RM)') ?>
          <input id="pass-price" type="number" name="price" min="1" max="500" step="0.01" required value="<?= e(number_format($plan['price_cents'] / 100, 2, '.', '')) ?>">
        </label>
        <label for="pass-sales"><?= te('Pass sales') ?>
          <select name="on_sale" id="pass-sales">
            <option value="1" <?= $plan['on_sale'] ? 'selected' : '' ?>><?= te('Sales open') ?></option>
            <option value="0" <?= !$plan['on_sale'] ? 'selected' : '' ?>><?= te('Sales paused') ?></option>
          </select>
        </label>
        <button><?= te('Save settings') ?></button>
      </form>
    </section>
  <?php endif; ?>
</div>
<?php foot(); ?>
