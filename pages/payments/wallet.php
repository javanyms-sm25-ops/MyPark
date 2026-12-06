<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_customer_wallet();
require_once dirname(__DIR__, 2) . '/includes/parking-topup.php';
require_once dirname(__DIR__, 2) . '/includes/paypal-checkout.php';
require_once dirname(__DIR__, 2) . '/includes/wallet-pin.php';
require_once dirname(__DIR__, 2) . '/includes/parking-pass.php';
require_once dirname(__DIR__, 2) . '/includes/wallet-rewards.php';
header('Cache-Control: private, no-store');

$wallet =& wallet();
$rewardError = '';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['pin'] ?? '') === '1') {
    header('Location: ' . mypark_page_url(wallet_pin_settings_url(wallet_pin_payment_context($_GET))), true, 303);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    switch ($_POST['action'] ?? '') {
        case 'claim_birthday':
            try {
                claim_birthday_reward($wallet, MyParkData::$records['users'][$_SESSION['mypark_account_key']], MyParkData::$records['bookings'], time());
                flash(['message' => 'Birthday reward claimed. RM5 was added to your parking credit.', 'type' => 'success']);
                header('Location: ' . mypark_page_url('pages/payments/wallet.php#claimed-rewards'), true, 303);
                exit;
            } catch (RuntimeException $error) {
                http_response_code($error->getCode() ?: 422);
                $rewardError = $error->getMessage();
            }
            break;
        case 'redeem_reward':
            try {
                redeem_wallet_reward($_POST['points_redeemed'] ?? '',$_POST['pool'] ?? 'legacy');
                flash(['message' => 'Reward redeemed. Your balance has been updated.', 'type' => 'success']);
                header('Location: ' . mypark_page_url('pages/payments/wallet.php#rewards'), true, 303);
                exit;
            } catch (RuntimeException $error) {
                http_response_code($error->getCode());
                $rewardError = $error->getMessage();
            }
            break;
        case 'save_wallet_pin':
            // Forward an already-open wallet form to the Profile handler with its POST body.
            header('Location: ' . mypark_page_url(wallet_pin_settings_url(wallet_pin_payment_context($_GET))), true, 307);
            exit;
        default:
            http_response_code(400);
            exit(te('Invalid request fields.'));
    }
}
$transactions = array_reverse($wallet['transactions']);
$reward = wallet_reward_status($wallet,true);
$rewardProgress = min($reward['available'], WALLET_REWARD_POINTS);
$userId = me()['id'];
$birthday = birthday_reward_status(MyParkData::$records['users'][$_SESSION['mypark_account_key']], $wallet, MyParkData::$records['bookings'], time());
$bookings = array_column(MyParkData::$records['bookings'], null, 'id');
$invalidAmount = $_SESSION['wallet_topup_invalid_amount'][$userId] ?? null;
if (ajax_table_fragment() === null) unset($_SESSION['wallet_topup_invalid_amount'][$userId]);
$parking = parking_topup_context($userId, $_GET['parking'] ?? null);
$parkingReview = $parking['review'] ?? null;
$shortfall = $parkingReview ? parking_wallet_shortfall($parkingReview['fee'], $wallet['balance']) : 0;
$fromPass = ($_GET['return'] ?? '') === 'pass';
$passReview = $fromPass ? parking_pass_pending_review($userId, time()) : null;
$passShortfall = $passReview ? max(0, $passReview['quote']['price_cents'] - (int)round($wallet['balance'] * 100)) : 0;
$suggestedCents = max($shortfall, $passShortfall);
$suggested = $suggestedCents > 0 ? number_format(max(PAYPAL_TOPUP_MIN_CENTS, $suggestedCents) / 100, 2, '.', '') : '';
$amountError = te('Enter RM 1.00 to RM 500.00 (up to 2 decimal places).');
head('Wallet');
?>

<div class="wallet-page">
<div class="wallet-page__heading">
  <h1><?= te('My wallet') ?></h1>
  <p class="wallet-page__intro"><?= te('Manage your balance and review recent wallet activity.') ?></p>
</div>

<div class="wallet-layout">
  <section class="wallet-balance fade-in" aria-labelledby="wallet-balance-title"
    data-wallet-user="<?= e($userId) ?>" data-wallet-balance="RM <?= e(number_format($wallet['balance'], 2)) ?>">
    <div class="wallet-balance__topline">
      <span class="wallet-balance__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 9h18M16 14h2"/><path d="M6 6V4h12"/></svg>
      </span>
      <h2 id="wallet-balance-title"><?= te('Available balance') ?></h2>
    </div>
    <div class="wallet-balance__row">
      <b id="wallet-balance-amount" data-wallet-amount aria-live="polite" aria-atomic="true">RM ••••</b>
      <button type="button" class="dashboard-wallet__toggle" aria-label="<?= te('Show wallet balance') ?>" aria-controls="wallet-balance-amount" hidden>
        <svg class="dashboard-wallet__eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
          <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
          <circle cx="12" cy="12" r="3" />
          <path class="dashboard-wallet__slash" d="M3 3 21 21" />
        </svg>
      </button>
    </div>
    <div class="wallet-balance__actions">
      <a href="pages/payments/compound.php"><?= te('Pay compounds') ?> <span aria-hidden="true">→</span></a>
    </div>
  </section>

  <section class="card wallet-topup" id="bookingTopup" aria-labelledby="wallet-topup-title">
    <h2 id="wallet-topup-title"><?= te('Top up wallet') ?></h2>
    <?php if ($parkingReview): ?>
      <div class="booking-wallet-notice<?= $shortfall > 0 ? ' booking-wallet-notice--shortfall' : '' ?>">
        <strong><?= e($parkingReview['lot']['name']) ?></strong>
        <p><?= e($parkingReview['plate']) ?> · <?= e(parking_duration_label($parkingReview['hours'])) ?></p>
        <p><?= $shortfall > 0
          ? te('You need RM {amount} more', ['amount' => number_format($shortfall / 100, 2)])
          : te('Your wallet has enough for this booking.') ?></p>
        <?php if ($shortfall > 0 && $shortfall < PAYPAL_TOPUP_MIN_CENTS): ?>
          <p><?= te('The minimum top-up is RM 1.00.') ?></p>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?= e(parking_topup_review_url($parking['topup'])) ?>"><?= te('Back to booking review') ?></a>
      </div>
    <?php elseif ($fromPass): ?>
      <div class="booking-wallet-notice">
        <?php if ($passShortfall > 0): ?><p><?= te('You need RM {amount} more', ['amount' => number_format($passShortfall / 100, 2)]) ?></p><?php endif; ?>
        <a class="btn btn-secondary" href="<?= e($passReview ? 'pages/parking/parking-pass.php?review=1#pass-purchase' : 'pages/parking/parking-pass.php#pass-purchase') ?>"><?= te('Back to parking pass') ?></a>
      </div>
    <?php elseif (isset($_GET['parking'])): ?>
      <p class="muted"><?= te('This booking is no longer saved. Choose your parking details again.') ?></p>
      <a class="btn btn-secondary" href="pages/parking/find_parking.php"><?= te('Find parking') ?></a>
    <?php endif; ?>
    <?php if ((!$parkingReview || $shortfall > 0) && (!$passReview || $passShortfall > 0)): ?>
    <form method="post" action="pages/payments/checkout.php">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <?php if ($parking): ?><input type="hidden" name="parking" value="<?= e($parking['topup']) ?>"><?php endif; ?>
      <?php if ($passReview): ?><input type="hidden" name="return" value="pass"><?php endif; ?>
      <div class="topup-options" role="group" aria-label="<?= te('Choose amount') ?>" hidden>
        <?php foreach ([10, 30, 50, 100] as $amount): ?>
          <button type="button" class="topup-choice" data-topup="<?= $amount ?>" aria-pressed="false">RM <?= $amount ?></button>
        <?php endforeach; ?>
        <button type="button" class="topup-choice topup-choice--custom" data-topup-custom
                aria-pressed="false" aria-controls="topup-custom-amount"><?= te('Other amount') ?></button>
      </div>
      <div class="wallet-topup-amount" id="topup-custom-amount">
        <label for="topupAmount"><?= te('Custom amount (RM)') ?></label>
        <input id="topupAmount" type="number" name="amount" min="1" max="500" step="0.01" inputmode="decimal" placeholder="1.00"
          value="<?= e($invalidAmount ?? $suggested) ?>" aria-describedby="topupAmountFeedback"
          <?= $invalidAmount !== null ? 'aria-invalid="true"' : '' ?> required>
        <p class="field-feedback" id="topupAmountFeedback" aria-live="polite" aria-atomic="true"
          data-message="<?= $amountError ?>"><?= $invalidAmount !== null ? $amountError : '' ?></p>
      </div>
      <button type="submit" class="wallet-topup__submit"><?= te('Top up now') ?></button>
    </form>
    <?php endif; ?>
  </section>
</div>

<?php require dirname(__DIR__, 2).'/includes/business-rewards-centre.php'; ?>
<section class="wallet-activity" aria-labelledby="wallet-activity-title">
  <div class="wallet-activity__heading">
    <div>
      <h2 id="wallet-activity-title"><?= te('Recent activity') ?></h2>
      <p class="muted"><?= te('Review wallet top-ups, payments and rewards.') ?></p>
    </div>
    <a class="btn btn-secondary wallet-activity__receipts" href="pages/payments/receipts.php?type=topup"><?= te('Top-up receipts') ?></a>
  </div>
<?php
$transactionTypes = ['topup' => 'Top up', 'parking' => 'Parking booking', 'compound' => 'Compounds',
    'parking_pass' => 'Monthly parking pass', 'reward' => 'Reward credit', 'parking_refund'=>'Parking refund'];
$view = ajax_table_view('wallet-activity', $transactions, [
    'created_at' => 'Date', 'transaction' => 'Transaction', 'amount' => 'Amount', 'status' => 'Status',
], [
    'values' => static function (array $transaction) use ($transactionTypes): array {
        $type = $transaction['type'] ?? 'topup';
        $simulated = in_array($transaction['method'] ?? null, ['simulated_card', 'demo_card'], true);
        return [
            'created_at' => $transaction['created_at'],
            'transaction' => t($simulated ? 'Simulated card top-up' : ($transactionTypes[$type] ?? 'Top up')) . ' ' . ($transaction['location'] ?? '')
                . ' ' . ($transaction['compound'] ?? '') . ' ' . ($transaction['reference'] ?? '') . ' ' . ($transaction['booking_id'] ?? ''),
            'type' => $type,
            'amount' => in_array($type, ['parking', 'compound', 'parking_pass'], true) ? -(float)$transaction['amount'] : (float)$transaction['amount'],
            'status' => t(in_array($type,['reward','parking_refund'],true) ? 'Credited' : ($simulated ? 'Simulated' : 'Paid')),
        ];
    },
    'filter' => ['label' => 'Transaction', 'field' => 'type', 'choices' => ['' => 'All transactions'] + $transactionTypes],
    'empty' => 'No wallet activity yet.', 'numeric' => ['amount'],
]);
ajax_table_begin($view);
?>
<div class="table-wrap">
  <table>
    <?php ajax_table_head($view); ?>
    <tbody>
      <?php foreach ($view['rows'] as $transaction): ?>
        <?php
        $type = $transaction['type'] ?? 'topup';
        $simulated = in_array($transaction['method'] ?? null, ['simulated_card', 'demo_card'], true);
        ?>
        <tr>
          <td><?= e($transaction['created_at']) ?></td>
          <td>
            <?php if ($type === 'compound'): ?>
              Compound <?= e($transaction['compound']) ?><br><small>Receipt <?= e($transaction['reference']) ?></small>
            <?php elseif ($type === 'reward'): ?>
              <a href="pages/payments/wallet.php#rewards"><?= te('Reward credit') ?></a><br>
              <small><?= te('{count} points redeemed', ['count' => $transaction['points_spent']]) ?></small>
            <?php elseif ($type === 'parking_refund'): ?><?= te('Parking refund') ?> #<?= e($transaction['booking_id']) ?>
            <?php elseif ($type === 'parking_pass'): ?>
              <a href="pages/parking/parking-pass.php"><?= te('Monthly parking pass') ?></a><br><small><?= e($transaction['reference']) ?></small>
            <?php elseif ($type === 'parking'): ?>
              <?php if (($bookings[$transaction['booking_id']]['user_id'] ?? null) === $userId): ?>
                <a href="pages/support/ticket.php?id=<?= e($transaction['booking_id']) ?>"><?= te('Parking booking') ?> #<?= e($transaction['booking_id']) ?></a>
              <?php else: ?>
                <?= te('Parking booking') ?> #<?= e($transaction['booking_id']) ?>
              <?php endif; ?>
              <br><small><?= e($transaction['location']) ?></small>
            <?php else: ?><?= te($simulated ? 'Simulated card top-up' : 'Top up') ?><?php endif; ?>
          </td>
          <td class="ajax-table-number"><?= in_array($type, ['compound', 'parking', 'parking_pass'], true) ? '−' : '+' ?> RM <?= number_format($transaction['amount'], 2) ?></td>
          <td><span class="tag<?= $simulated ? '' : ' paid' ?>"><?= te(in_array($type,['reward','parking_refund'],true) ? 'Credited' : ($simulated ? 'Simulated' : 'Paid')) ?></span></td>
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
