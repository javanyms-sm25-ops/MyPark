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
    http_response_code(409);
    exit(te('Open Pricing & rewards to change the pass plan.'));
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
    <div class="pass-hero-actions">
      <?php if (business_allowed($actor, 'pass', 0)): ?>
        <a class="btn pass-pricing-link" href="admin/business.php?tab=pass">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
               stroke-linecap="round" aria-hidden="true" focusable="false">
            <path d="M4 6h5m4 0h7M4 12h9m4 0h3M4 18h3m4 0h9M11 4v4m4 2v4m-6 2v4"/>
          </svg>
          <span><?= te('Manage pass pricing') ?></span>
        </a>
      <?php endif; ?>
      <div class="pass-hero-price"><strong><?= e(receipt_money($plan['price_cents'])) ?></strong>
        <span><?= te($plan['on_sale'] ? 'Sales open' : 'Sales paused') ?> · <?= te('{count} days',['count'=>$plan['days']]) ?></span></div>
    </div>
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
</div>
<?php foot(); ?>
