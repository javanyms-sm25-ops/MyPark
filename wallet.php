<?php
require __DIR__ . '/includes/bootstrap.php';
require_customer_wallet();
require_once __DIR__ . '/includes/parking-topup.php';
require_once __DIR__ . '/includes/paypal-checkout.php';
require_once __DIR__ . '/includes/receipt-data.php';
require_once __DIR__ . '/includes/wallet-pin.php';
require_once __DIR__ . '/includes/parking-pass.php';
require_once __DIR__ . '/includes/wallet-rewards.php';
header('Cache-Control: private, no-store');

$wallet =& wallet();
$pinError = $rewardError = '';
$pinContext = [];
$pinReturnUrl = null;
if (($_GET['return'] ?? '') === 'parking') {
    $pinContext = ['return' => 'parking'];
    $pinReturnUrl = 'parking-details.php?step=review#parkingReview';
} elseif (($_GET['return'] ?? '') === 'pass') {
    $pinContext = ['return' => 'pass'];
    $pinReturnUrl = 'parking-pass.php?review=1';
} elseif (($_GET['return'] ?? '') === 'compound') {
    $query = $_GET['q'] ?? '';
    if (is_string($query) && preg_match('/\A[A-Z0-9][A-Z0-9 -]{0,23}\z/i', $query)) {
        $pinContext = ['return' => 'compound', 'q' => $query];
        $pinReturnUrl = 'compound.php?' . http_build_query(['q' => $query]);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    switch ($_POST['action'] ?? '') {
        case 'redeem_reward':
            try {
                redeem_wallet_reward($_POST['points_redeemed'] ?? '');
                flash(['message' => 'RM10 reward credit added to your wallet.', 'type' => 'success']);
                header('Location: wallet.php#rewards', true, 303);
                exit;
            } catch (RuntimeException $error) {
                http_response_code($error->getCode());
                $rewardError = $error->getMessage();
            }
            break;
        case 'save_wallet_pin':
            $account = MyParkData::$records['users'][$_SESSION['mypark_account_key']];
            try {
                wallet_pin_save($wallet, $_POST['wallet_pin'] ?? '', $_POST['confirm_pin'] ?? '', $_POST['current_password'] ?? '', $account['password']);
                flash(['message' => 'Wallet PIN saved.', 'type' => 'success']);
                header('Location: ' . ($pinReturnUrl ?? 'wallet.php#wallet-pin'), true, 303);
                exit;
            } catch (WalletPinException $error) {
                http_response_code($error->getCode());
                $pinError = $error->getMessage();
            }
            break;
        default:
            http_response_code(400);
            exit(te('Invalid request fields.'));
    }
}
$hasWalletPin = wallet_pin_is_set($wallet);
$transactions = array_reverse($wallet['transactions']);
$reward = wallet_reward_status($wallet);
$rewardProgress = min($reward['available'], WALLET_REWARD_POINTS);
$userId = me()['id'];
$topupResult = $_GET['topup'] ?? null;
$latestCheckout = $_SESSION['paypal_checkout'] ?? null;
$topupReceiptUrl = $topupResult === 'complete'
    ? receipt_checkout_url($userId, $latestCheckout)
    : null;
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
$amountError = te('Enter an amount from RM 1.00 to RM 500.00, with up to two decimal places.');
head('Wallet');
?>

<div class="wallet-page">
<div class="wallet-page__heading">
  <h1><?= te('My wallet') ?></h1>
  <p class="wallet-page__intro"><?= te('Manage your balance and review recent wallet activity.') ?></p>
</div>
<?php if ($topupReceiptUrl): ?>
  <div class="payment-confirmation" id="topup-result" data-toast-type="success" data-toast-title="<?= te('Top-up complete') ?>">
    <p data-toast-message role="status"><?= !empty($latestCheckout['demo_card_reference'])
        ? te('{amount} was added to your wallet as test credit.', ['amount' => receipt_money($latestCheckout['cents'])])
        : te('Your top-up is in your wallet.') ?></p>
    <a class="btn" href="<?= e($topupReceiptUrl) ?>" data-toast-action><?= te('View receipt') ?></a>
  </div>
<?php endif; ?>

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
      <a href="compound.php"><?= te('Pay compounds') ?> <span aria-hidden="true">→</span></a>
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
        <a class="btn btn-secondary" href="<?= e($passReview ? 'parking-pass.php?review=1#pass-purchase' : 'parking-pass.php#pass-purchase') ?>"><?= te('Back to parking pass') ?></a>
      </div>
    <?php elseif (isset($_GET['parking'])): ?>
      <p class="muted"><?= te('This booking is no longer saved. Choose your parking details again.') ?></p>
      <a class="btn btn-secondary" href="find_parking.php"><?= te('Find parking') ?></a>
    <?php endif; ?>
    <?php if ((!$parkingReview || $shortfall > 0) && (!$passReview || $passShortfall > 0)): ?>
    <form method="post" action="checkout.php">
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

<section class="card wallet-rewards" id="rewards" aria-labelledby="wallet-rewards-title">
  <div class="wallet-rewards__heading">
    <h2 id="wallet-rewards-title"><?= te('Wallet rewards') ?></h2>
    <?php if ($reward['available'] > $rewardProgress): ?>
      <span class="wallet-rewards__balance"><?= te('{count} available points', ['count' => number_format($reward['available'])]) ?></span>
    <?php endif; ?>
  </div>
  <div class="wallet-rewards__progress">
    <div class="wallet-rewards__goal" id="reward-goal">
      <strong><?= te('{current} / {target} points', ['current' => $rewardProgress, 'target' => WALLET_REWARD_POINTS]) ?></strong>
      <span><?= $reward['needed'] === 0 ? te('Your RM10 reward is ready to claim.') : te(
          '{points} points unlock {amount} in wallet credit.',
          ['points' => WALLET_REWARD_POINTS, 'amount' => receipt_money(WALLET_REWARD_CENTS)]
      ) ?></span>
    </div>
    <progress id="reward-progress" value="<?= e($rewardProgress) ?>" max="<?= WALLET_REWARD_POINTS ?>"
              aria-label="<?= te('Progress towards your next reward') ?>" aria-describedby="reward-goal"></progress>
    <p><?= te('Earn 1 point for every RM1 in completed wallet top-ups.') ?></p>
  </div>
  <?php if ($rewardError !== ''): ?>
    <p class="field-feedback" role="alert"><?= te($rewardError) ?></p>
  <?php endif; ?>
  <?php if ($reward['needed'] === 0): ?>
    <form method="post" action="wallet.php#rewards">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="redeem_reward">
      <input type="hidden" name="points_redeemed" value="<?= e($reward['redeemed']) ?>">
      <button type="submit"><?= te('Redeem 100 points for RM10') ?></button>
    </form>
  <?php endif; ?>
</section>

<section class="wallet-activity" aria-labelledby="wallet-activity-title">
  <div class="wallet-activity__heading">
    <div>
      <h2 id="wallet-activity-title"><?= te('Recent activity') ?></h2>
      <p class="muted"><?= te('Review wallet top-ups, payments and rewards.') ?></p>
    </div>
    <a class="btn btn-secondary wallet-activity__receipts" href="receipts.php?type=topup"><?= te('Top-up receipts') ?></a>
  </div>
<?php
$transactionTypes = ['topup' => 'Top up', 'parking' => 'Parking booking', 'compound' => 'Compounds',
    'parking_pass' => 'Monthly parking pass', 'reward' => 'Reward credit'];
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
            'status' => t($type === 'reward' ? 'Credited' : ($simulated ? 'Simulated' : 'Paid')),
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
              <a href="wallet.php#rewards"><?= te('Reward credit') ?></a><br>
              <small><?= te('{count} points redeemed', ['count' => $transaction['points_spent']]) ?></small>
            <?php elseif ($type === 'parking_pass'): ?>
              <a href="parking-pass.php"><?= te('Monthly parking pass') ?></a><br><small><?= e($transaction['reference']) ?></small>
            <?php elseif ($type === 'parking'): ?>
              <?php if (($bookings[$transaction['booking_id']]['user_id'] ?? null) === $userId): ?>
                <a href="ticket.php?id=<?= e($transaction['booking_id']) ?>"><?= te('Parking booking') ?> #<?= e($transaction['booking_id']) ?></a>
              <?php else: ?>
                <?= te('Parking booking') ?> #<?= e($transaction['booking_id']) ?>
              <?php endif; ?>
              <br><small><?= e($transaction['location']) ?></small>
            <?php else: ?><?= te($simulated ? 'Simulated card top-up' : 'Top up') ?><?php endif; ?>
          </td>
          <td class="ajax-table-number"><?= in_array($type, ['compound', 'parking', 'parking_pass'], true) ? '−' : '+' ?> RM <?= number_format($transaction['amount'], 2) ?></td>
          <td><span class="tag<?= $simulated ? '' : ' paid' ?>"><?= te($type === 'reward' ? 'Credited' : ($simulated ? 'Simulated' : 'Paid')) ?></span></td>
        </tr>
      <?php endforeach; ?>
      <?php ajax_table_empty($view); ?>
    </tbody>
  </table>
</div>

<?php ajax_table_end($view); ?>
</section>

<details class="card wallet-pin-settings" id="wallet-pin" <?= $pinError !== '' || ($_GET['pin'] ?? '') === '1' ? 'open' : '' ?>>
  <summary class="wallet-pin-settings__summary">
    <span class="wallet-pin-settings__icon" aria-hidden="true">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/>
      </svg>
    </span>
    <span class="wallet-pin-settings__title"><?= te($hasWalletPin ? 'Manage wallet PIN' : 'Set up wallet PIN') ?></span>
    <svg class="wallet-pin-settings__chevron" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="m6 9 6 6 6-6"/>
    </svg>
  </summary>
  <form class="wallet-pin-settings__form" method="post" action="<?= e(wallet_pin_settings_url($pinContext)) ?>">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="save_wallet_pin">
    <p class="wallet-pin-settings__description"><?= te('Use a 6-digit PIN for wallet payments.') ?></p>
    <?php if ($pinError !== ''): ?><p class="field-feedback" role="alert"><?= te($pinError) ?></p><?php endif; ?>
    <div class="wallet-pin-fields">
      <label><?= te('Current password') ?>
        <input id="wallet-pin-password" name="current_password" type="password" autocomplete="current-password" required>
      </label>
      <label class="wallet-pin-field"><?= te($hasWalletPin ? 'New wallet PIN' : '6-digit wallet PIN') ?>
        <input name="wallet_pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required>
      </label>
      <label class="wallet-pin-field"><?= te('Confirm wallet PIN') ?>
        <input name="confirm_pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required>
      </label>
    </div>
    <div class="wallet-pin-settings__actions">
      <?php if ($pinReturnUrl !== null): ?><a class="btn btn-secondary" href="<?= e($pinReturnUrl) ?>"><?= te('Back to payment') ?></a><?php endif; ?>
      <button type="submit"><?= te('Save wallet PIN') ?></button>
    </div>
  </form>
</details>
</div>
<?php foot(); ?>
