<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_customer_wallet();
require_once dirname(__DIR__, 2) . '/includes/parking-pass.php';
require_once dirname(__DIR__, 2) . '/includes/receipt-data.php';

header('Cache-Control: private, no-store');
$actor = me();
$userId = $actor['id'];
$wallet = wallet();
$plan = parking_pass_plan();
$now = time();
$offer=parking_pass_offer($plan,$userId,$now);
$error = '';
$review = parking_pass_pending_review($userId, $now);
$showReview = ($_GET['review'] ?? '') === '1';
$selection = '';

try {
    $vehicles = saved_vehicle_state($userId);
    $selection = $vehicles['selected_id'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'review_pass') {
            unset($_SESSION['parking_pass_reviews'][$userId]);
            $selection = $_POST['vehicle_id'] ?? '';
            $quote = parking_pass_quote($actor, $selection, $now);
            $_SESSION['parking_pass_reviews'][$userId] = [
                'vehicle_id' => $selection, 'quote' => $quote, 'token' => bin2hex(random_bytes(32)),
                'expires_at' => $now + PARKING_PASS_REVIEW_SECONDS,
            ];
            header('Location: ' . mypark_page_url('pages/parking/parking-pass.php?review=1#pass-purchase'), true, 303);
            exit;
        }
        if ($action !== 'buy_pass') throw new RuntimeException('Invalid request.', 400);
        $showReview = true;
        if (!$review || !hash_equals($review['token'], $_POST['review_token'] ?? '')) {
            throw new RuntimeException('Your pass review expired. Review the purchase again.', 409);
        }
        $pass = parking_pass_purchase($actor, $review, $_POST['wallet_pin'] ?? '');
        unset($_SESSION['parking_pass_reviews'][$userId]);
        flash(['message' => $pass['starts_at'] > $now ? 'Your monthly pass renewal is confirmed.' : 'Your monthly parking pass is active.', 'type' => 'success']);
        header('Location: ' . mypark_page_url('pages/parking/parking-pass.php#my-parking-pass'), true, 303);
        exit;
    } elseif ($showReview) {
        if (!$review) throw new RuntimeException('Your pass review expired. Review the purchase again.', 409);
        if (parking_pass_quote($actor, $review['vehicle_id'], $now) !== $review['quote']) {
            throw new RuntimeException(PARKING_PASS_REVIEW_CHANGED, 409);
        }
    }
} catch (RuntimeException $failure) {
    http_response_code($failure->getCode());
    $error = $failure->getMessage();
    if (!$failure instanceof WalletPinException) $showReview = false;
}
$quote = $showReview ? ($review['quote'] ?? null) : null;
$terms = parking_pass_member_terms($userId);
$active = $upcoming = null;
foreach ($terms as $term) {
    $status = parking_pass_status($term, $now);
    if ($status === 'active') $active = $term;
    if ($status === 'upcoming') $upcoming = $term;
}
$options = $vehicles['vehicles'] ?? [];
if ($active) {
    $options = array_filter($options, static fn(array $vehicle): bool =>
        vehicle_plate_key($vehicle['plate']) === vehicle_plate_key($active['plate']));
}
$balanceCents = (int)round($wallet['balance'] * 100);
$shortfall = $quote ? max(0, $quote['price_cents'] - $balanceCents) : 0;
receipt_sync();
$passReceipts = [];
foreach (MyParkData::$records['receipts'][$userId] ?? [] as $receipt) {
    if ($receipt['type'] === 'parking_pass') $passReceipts[$receipt['details']['Payment reference']] = $receipt;
}
head('Monthly parking pass', 'member-parking-pass');
?>
<link rel="stylesheet" href="assets/css/parking-pass.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/parking-pass.css') ?>">
<div class="parking-pass-page">
  <header class="parking-pass-hero">
    <div class="pass-hero-intro">
      <span class="pass-hero-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" focusable="false">
          <path d="m4 11 7-7a1.5 1.5 0 0 1 2.1 0l1.5 1.5a2.6 2.6 0 0 0 3.7 3.7l1.7 1.7a1.5 1.5 0 0 1 0 2.1l-7 7a1.5 1.5 0 0 1-2.1 0l-1.5-1.5a2.6 2.6 0 0 0-3.7-3.7L4 13.1a1.5 1.5 0 0 1 0-2.1Z"/>
        </svg>
      </span>
      <div>
        <h1><?= te('Monthly parking pass') ?></h1>
        <p><?= te('One vehicle, one upfront payment at participating locations.') ?></p>
      </div>
    </div>
    <?php if ($plan['on_sale']): ?>
      <div class="pass-hero-price">
        <strong><?= e(receipt_money($offer['price_cents'])) ?></strong>
        <div class="pass-hero-price__details">
          <b><?= te('{count} days', ['count' => $plan['days']]) ?></b>
          <?php if ($offer['promo_cost']): ?>
            <span><?= te('First pass offer') ?></span>
            <span><?= te('Standard price') ?> <?= e(business_money($plan['standard'])) ?></span>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </header>

  <div class="pass-panels">
    <section class="card pass-panel" id="my-parking-pass" aria-labelledby="my-pass-title">
      <h2 id="my-pass-title"><?= te('My parking pass') ?></h2>
      <?php if ($active): ?>
        <span class="pass-badge" data-pass-status="active"><?= te('Active') ?></span>
        <dl class="pass-summary">
          <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($active['plate']) ?></dd></div>
          <div><dt><?= te('Covered until') ?></dt><dd><?= e(parking_pass_time($active['ends_at'])) ?></dd></div>
          <div><dt><?= te('Coverage') ?></dt><dd><?= e(business_coverage_label($active['terms'] ?? ['locations' => [], 'zones' => ['regular', 'zone_b']])) ?></dd></div>
        </dl>
        <?php if ($upcoming): ?>
          <p class="pass-note"><?= te('Your next pass is paid for. Renewal starts on {start}.', ['start' => parking_pass_time($upcoming['starts_at'])]) ?>
          <?= te('Valid until') ?> <?= e(parking_pass_time($upcoming['ends_at'])) ?></p>
        <?php endif; ?>
        <a href="pages/parking/find_parking.php" class="btn"><?= te('Find parking') ?></a>
      <?php else: ?>
        <span class="pass-current-status"><?= te('No active parking pass') ?></span>
      <?php endif; ?>
      <h3><?= te('How it works') ?></h3>
      <ul class="pass-benefits">
        <li><?= e(business_coverage_label($plan)) ?> · <?= te('Subject to bay availability.') ?></li>
        <li><?= te('Start a session each time you park. The session must finish before your pass expires.') ?></li>
        <li><?= te('Renew when you’re ready. Passes never renew automatically.') ?></li>
      </ul>
    </section>

    <section class="card pass-panel<?= $quote ? ' pass-review' : '' ?>" id="pass-purchase" aria-labelledby="pass-purchase-title">
      <h2 id="pass-purchase-title"><?= te($quote ? 'Review pass purchase' : ($active ? 'Renew parking pass' : 'Buy a parking pass')) ?></h2>
      <?php if ($error !== ''): ?><p class="error" role="alert" id="pass-error"><?= te($error) ?></p><?php endif; ?>
      <?php if ($quote): ?>
        <?php $estimatedExpiry = ($quote['renewal_at'] ?? $now) + $quote['terms']['days'] * 86400; ?>
        <dl class="pass-summary pass-summary--review">
          <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($quote['plate']) ?></dd></div>
          <div><dt><?= te('Pass starts') ?></dt><dd><?= $quote['renewal_at'] ? e(parking_pass_time($quote['renewal_at'])) : te('As soon as you pay') ?></dd></div>
          <div><dt><?= te('Valid for') ?></dt><dd><?= te('{count} days', ['count' => $quote['terms']['days']]) ?></dd></div>
          <div><dt><?= te('Estimated expiry') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $estimatedExpiry)) ?>"><?= e(parking_pass_time($estimatedExpiry)) ?></time></dd></div>
          <div><dt><?= te('Wallet balance') ?></dt><dd><?= e(receipt_money($balanceCents)) ?></dd></div>
          <div class="pass-summary__total"><dt><?= te('Total to pay') ?></dt><dd><?= e(receipt_money($quote['price_cents'])) ?></dd></div>
        </dl>
        <?php if ($shortfall): ?>
          <div class="pass-review__topup">
            <p role="status">
              <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false">
                <circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>
              </svg>
              <span><?= te('You need RM {amount} more', ['amount' => number_format($shortfall / 100, 2)]) ?></span>
            </p>
            <a class="btn" href="pages/payments/wallet.php?return=pass#bookingTopup"><?= te('Top up wallet') ?></a>
          </div>
        <?php elseif (!wallet_pin_is_set($wallet)): ?>
          <a class="btn" href="<?= e(wallet_pin_settings_url(['return' => 'pass'])) ?>"><?= te('Set up wallet PIN') ?></a>
        <?php else: ?>
          <form method="post" action="pages/parking/parking-pass.php?review=1#pass-purchase" class="pass-form" data-submit-once data-payment-submit>
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="buy_pass">
            <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
            <label for="pass-pin"><?= te('6-digit wallet PIN') ?></label>
            <input data-wallet-pin id="pass-pin" name="wallet_pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6"
              <?= $error !== '' ? 'aria-invalid="true" aria-describedby="pass-error"' : '' ?> required>
            <button type="submit" data-confirm-title="<?= te('Confirm parking pass payment') ?>"
              data-confirm="<?= te('Pay {amount} from your wallet for the parking pass for {plate}?', ['amount' => receipt_money($quote['price_cents']), 'plate' => $quote['plate']]) ?>">
              <?= te('Pay {amount} from wallet', ['amount' => receipt_money($quote['price_cents'])]) ?>
            </button>
          </form>
        <?php endif; ?>
        <a class="pass-back" href="pages/parking/parking-pass.php#pass-purchase">
          <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <path d="M20 12H4m7-7-7 7 7 7"/>
          </svg>
          <span><?= te('Back to parking pass') ?></span>
        </a>
      <?php elseif (!$plan['on_sale']): ?>
        <p class="pass-note"><?= te('Pass purchases and renewals are paused. Current passes stay valid until they expire.') ?></p>
      <?php elseif ($upcoming): ?>
        <p class="muted"><?= te('Your next pass is already paid for.') ?></p>
      <?php elseif (!$options): ?>
        <p class="muted"><?= te($active ? 'Add the vehicle on your current pass to your saved vehicles to renew.' : 'Add a vehicle to your account to buy a pass.') ?></p>
        <a href="pages/account/profile.php?vehicle_edit=new#vehicle-editor" class="btn"><?= te('Add vehicle') ?></a>
      <?php else: ?>
        <p class="muted"><?= te($active ? 'Renew for the same vehicle. Your next term begins when this pass ends.' : 'Choose the vehicle to cover.') ?></p>
        <form method="post" action="pages/parking/parking-pass.php#pass-purchase" class="pass-form">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="review_pass">
          <label for="pass-vehicle"><?= te('Vehicle plate') ?></label>
          <select id="pass-vehicle" name="vehicle_id" data-vehicle-select data-select-search="off" data-default-label="<?= te('Default') ?>" required>
            <?php foreach ($options as $id => $vehicle): ?>
              <option value="<?= e($id) ?>" data-plate="<?= e($vehicle['plate']) ?>" data-vehicle-name="<?= e($vehicle['name'] ?? '') ?>"<?= (string)$id === (string)($vehicles['default_id'] ?? '') ? ' data-default-vehicle' : '' ?> <?= (string)$id === (string)$selection ? 'selected' : '' ?>><?= e($vehicle['plate'] . (!empty($vehicle['name']) ? ' · ' . $vehicle['name'] : '')) ?></option>
            <?php endforeach; ?>
          </select>
          <button><?= te('Review purchase') ?></button>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <?php require dirname(__DIR__, 2).'/includes/pass-estimator.php'; ?>
  <?php if ($terms): ?>
    <section class="card pass-panel" aria-labelledby="pass-history-title">
      <div class="pass-heading"><h2 id="pass-history-title"><?= te('Recent pass purchases') ?></h2>
        <a href="pages/payments/receipts.php?type=parking_pass"><?= te('View recent receipts') ?></a></div>
      <div class="pass-history">
        <?php foreach (array_slice($terms, 0, 3) as $term):
            $status = parking_pass_status($term, $now);
            $receipt = $passReceipts[$term['id']] ?? null; ?>
          <div class="pass-history-row">
            <div><strong><?= e($term['plate']) ?> · <?= e(receipt_money($term['price_cents'])) ?></strong>
              <small><?= e($term['id']) ?></small></div>
            <div><small><?= te('Valid from') ?> · <?= e(parking_pass_time($term['starts_at'])) ?></small>
              <small><?= te('Valid until') ?> · <?= e(parking_pass_time($term['ends_at'])) ?></small></div>
            <span class="pass-badge" data-pass-status="<?= e($status) ?>"><?= te(PARKING_PASS_STATUSES[$status]) ?></span>
            <?php if ($receipt): ?><a href="<?= e(receipt_url($receipt)) ?>"><?= te('View receipt') ?></a><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<link rel="stylesheet" href="assets/css/vehicle-select.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/vehicle-select.css') ?>">
<script src="assets/js/vehicle-select.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/vehicle-select.js') ?>" defer></script>
<?php foot(); ?>
