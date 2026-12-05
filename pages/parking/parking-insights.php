<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_customer_wallet();
require_once dirname(__DIR__, 2) . '/includes/parking-insights-data.php';
header('Cache-Control: private, no-store');
header('Vary: X-MyPark-Page');
$pageFragment = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && ($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') === 'parking-insights';
$days = filter_var($_GET['days'] ?? 30, FILTER_VALIDATE_INT);
$days = in_array($days, [7, 30, 90], true) ? $days : 30;
$userId = me()['id'];
$now = time();
$insights = smart_parking_insights(MyParkData::$records['bookings'], $userId, saved_vehicles($userId), $days, $now);
$totals = $insights['totals'];
$plan = parking_pass_plan();
$passPrice = parking_pass_offer($plan, $userId, $now)['price_cents'];
$recentSpend = business_recommendation($userId, $plan, $now);
$hasActivePass = array_filter(parking_pass_member_terms($userId), static fn(array $p): bool => parking_pass_status($p, $now) === 'active');
if ($pageFragment) {
    header('X-MyPark-Page: parking-insights');
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . current_language());
} else {
    head('My parking insights');
}
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/smart-parking.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/smart-parking.css') ?>">
<?php require dirname(__DIR__, 2) . '/includes/page-navigation-status.php'; ?>
<?php endif; ?>
<div data-ajax-page="parking-insights">
<header class="smart-insights-head">
  <div><h1><?= te('My parking insights') ?></h1><p class="muted"><?= te('Completed, non-refunded parking sessions in Malaysia time.') ?></p></div>
  <form method="get" class="smart-period" data-page-auto-submit>
    <label for="insight-days"><?= te('Date range') ?></label>
    <select id="insight-days" name="days">
      <?php foreach ([7, 30, 90] as $period): ?>
        <option value="<?= $period ?>"<?= $period === $days ? ' selected' : '' ?>><?= te('Last {count} days', ['count' => $period]) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-secondary" type="submit"><?= te('Apply') ?></button>
  </form>
</header>

<?php if (!$totals['sessions']): ?>
  <section class="card smart-panel">
    <h2><?= te('No completed parking in this period') ?></h2>
    <p><?= te('Choose a longer date range or find a location to start parking.') ?></p>
    <a class="btn btn-secondary" href="pages/parking/find_parking.php"><?= te('Find parking') ?></a>
  </section>
<?php else: ?>
  <section class="smart-metrics" aria-label="<?= te('Parking summary') ?>">
    <?php foreach ([
      'Cash spent on parking' => business_money($totals['expenses']),
      'Completed sessions' => number_format($totals['sessions']),
      'Recorded parking hours' => number_format($totals['seconds'] / 3600, 1),
      'Parking points earned' => number_format($totals['points']),
    ] as $label => $value): ?>
      <div class="card"><span><?= te($label) ?></span><strong><?= e($value) ?></strong></div>
    <?php endforeach; ?>
  </section>
  <div class="smart-insights-grid">
    <section class="card smart-panel">
      <h2><?= te('Completed sessions by week') ?></h2>
      <?php $max = max(1, ...array_values($insights['weeks'])); ?>
      <ol class="smart-chart">
        <?php foreach ($insights['weeks'] as $day => $count): ?>
          <li><time datetime="<?= e($day) ?>"><?= e(date('j M Y', strtotime($day))) ?></time>
            <meter min="0" max="<?= $max ?>" value="<?= $count ?>" aria-hidden="true"></meter><strong><?= e($count) ?></strong></li>
        <?php endforeach; ?>
      </ol>
    </section>
    <section class="card smart-panel">
      <h2><?= te('Most visited locations') ?></h2>
      <ol class="smart-list"><?php foreach (array_slice($insights['locations'], 0, 5) as $location): ?>
        <li><span><?= e($location['name']) ?></span><strong><?= e($location['count']) ?></strong></li>
      <?php endforeach; ?></ol>
      <h3><?= te('Most used registered vehicle') ?></h3>
      <p><?= $insights['registered'] ? e(array_key_first($insights['registered'])) : te('No current saved vehicle matches this history.') ?></p>
    </section>
    <section class="card smart-panel">
      <h2><?= te('Discounts and credits') ?></h2>
      <dl class="smart-totals">
        <div><dt><?= te('Promotion discounts received') ?></dt><dd><?= e(business_money($totals['discount'])) ?></dd></div>
        <div><dt><?= te('Promotional credits used') ?></dt><dd><?= e(business_money($totals['credit'])) ?></dd></div>
      </dl>
    </section>
    <section class="card smart-panel">
      <h2><?= te('Monthly Pass usage') ?></h2>
      <dl class="smart-totals">
        <div><dt><?= te('Pass-covered sessions') ?></dt><dd><?= e($totals['pass_uses']) ?></dd></div>
        <div><dt><?= te('Estimated fees avoided before pass cost') ?></dt><dd><?= $totals['pass_uses'] > $totals['pass_unpriced'] ? e(business_money($totals['pass_estimate'])) : '—' ?></dd></div>
      </dl>
      <?php if ($totals['pass_unpriced']): ?><p class="muted"><?= te('Some earlier pass sessions have no saved estimate.') ?></p><?php endif; ?>
      <?php if (!$hasActivePass && $plan['on_sale'] && $plan['days'] === 30 && $recentSpend > $passPrice): ?>
        <p><?= te('With similar usage, a pass could save {amount}.', ['amount' => business_money($recentSpend - $passPrice)]) ?></p>
      <?php endif; ?>
      <a href="pages/parking/parking-pass.php#pass-estimator"><?= te('Compare monthly pass savings') ?></a>
    </section>
  </div>
  <p class="muted"><?= te('Parking spend excludes wallet top-ups, pass purchases and promotional credit. Duration uses the start and end times recorded by MyPark.') ?></p>
<?php endif; ?>
</div>
<?php if ($pageFragment) exit; ?>
<script src="assets/js/page-navigation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(); ?>
