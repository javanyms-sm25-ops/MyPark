<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require dirname(__DIR__, 2) . '/includes/paypal-checkout.php';
require_customer_wallet();
require_once dirname(__DIR__, 2) . '/includes/parking-topup.php';
require_once dirname(__DIR__, 2) . '/includes/receipt-data.php';
require_once dirname(__DIR__, 2) . '/includes/wallet-demo-topup.php';
require_once dirname(__DIR__, 2) . '/includes/parking-pass.php';
header('Cache-Control: private, no-store');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'demo_card_topup') {
        $checkout =& $_SESSION['paypal_checkout'];
        try {
            wallet_credit_demo_card($checkout, me()['id'], $_POST['checkout_nonce'] ?? '');
        } catch (RuntimeException $error) {
            if ($error->getCode() === 403) {
                http_response_code(403);
                exit(te($error->getMessage()));
            }
            flash(['message' => $error->getMessage(), 'type' => 'error']);
            header('Location: ' . mypark_page_url('pages/payments/checkout.php'), true, 303);
            exit;
        }
        $parking = parking_topup_context(me()['id'], $checkout['parking'] ?? null);
        $resultQuery = ['topup' => 'complete'] + ($parking ? ['parking' => $parking['topup']] : []);
        if (!empty($checkout['return_to_pass'])) $resultQuery['return'] = 'pass';
        header('Location: ' . mypark_page_url('pages/payments/wallet.php?' . http_build_query($resultQuery)), true, 303);
        exit;
    }
    $amount = $_POST['amount'] ?? '';
    $cents = paypal_amount_cents($amount);
    $parking = parking_topup_context(me()['id'], $_POST['parking'] ?? null);
    if (isset($_POST['parking']) && $parking === null) {
        flash('This booking is no longer saved. Choose your parking details again.');
        header('Location: ' . mypark_page_url('pages/parking/parking-details.php'), true, 303);
        exit;
    }
    if ($parking && parking_wallet_shortfall($parking['review']['fee'], wallet()['balance']) === 0) {
        header('Location: ' . mypark_page_url(parking_topup_review_url($parking['topup'])), true, 303);
        exit;
    }
    $returnToPass = !$parking && ($_POST['return'] ?? '') === 'pass' && parking_pass_pending_review(me()['id'], time()) !== null;
    if ($cents === null) {
        $_SESSION['wallet_topup_invalid_amount'][me()['id']] = substr($amount, 0, 32);
        $walletUrl = $parking ? parking_topup_wallet_url($parking['topup']) : ($returnToPass ? 'pages/payments/wallet.php?return=pass#topupAmount' : 'pages/payments/wallet.php#topupAmount');
        header('Location: ' . mypark_page_url($walletUrl), true, 303);
        exit;
    }
    $_SESSION['paypal_checkout'] = [
        'user_id' => me()['id'],
        'cents' => $cents,
        'nonce' => bin2hex(random_bytes(16)),
        'return_to_pass' => $returnToPass,
    ] + ($parking ? ['parking' => $parking['topup']] : []);
    header('Location: ' . mypark_page_url('pages/payments/checkout.php'), true, 303);
    exit;
}

$checkout = $_SESSION['paypal_checkout'] ?? null;
if (!is_array($checkout) || ($checkout['user_id'] ?? null) !== me()['id']) $checkout = null;
$parking = parking_topup_context(me()['id'], $checkout['parking'] ?? null);
$returnToPass = !empty($checkout['return_to_pass']);
$walletUrl = $parking ? parking_topup_wallet_url($parking['topup']) : ($returnToPass ? 'pages/payments/wallet.php?return=pass#bookingTopup' : 'pages/payments/wallet.php');
$showDemoCard = wallet_demo_card_available($_SERVER) && empty($checkout['order_id']);
$successUrl = $parking ? parking_topup_review_url($parking['topup']) : ('pages/payments/wallet.php?topup=complete' . ($returnToPass ? '&return=pass#bookingTopup' : ''));
$topupReceiptUrl = receipt_checkout_url(me()['id'], $checkout);
$config = paypal_config();
$configured = !empty($config['client_id']) && !empty($config['client_secret']);
$credited = !empty($checkout['credited']);
head('Checkout');
?>
<link rel="stylesheet" href="assets/css/checkout.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/checkout.css') ?>">
<div class="checkout-page">
  <a class="checkout-back" href="<?= e($walletUrl) ?>"><span aria-hidden="true">←</span> <?= te($parking ? 'Change top-up amount' : 'Back to wallet') ?></a>
  <div class="checkout-heading">
    <p class="eyebrow"><?= te('Checkout') ?></p>
    <h1><?= te('Top up wallet') ?></h1>
  </div>
  <?php if ($checkout): ?>
    <div class="checkout-layout">
      <section class="checkout-card checkout-summary" aria-labelledby="checkout-summary-title">
        <h2 id="checkout-summary-title"><?= te('Order summary') ?></h2>
        <p class="checkout-item"><?= te('Wallet top-up') ?></p>
        <dl class="checkout-total">
          <dt><?= te($credited ? 'Amount added' : 'Amount to pay') ?></dt>
          <dd><?= e(receipt_money($checkout['cents'])) ?></dd>
        </dl>
        <?php if ($parking && !$credited): ?>
          <p class="muted"><?= te('You can continue your booking after this top-up.') ?></p>
          <a href="<?= e($successUrl) ?>"><?= te('Back to booking review') ?></a>
        <?php endif; ?>
      </section>
      <section class="checkout-card checkout-payment" aria-labelledby="checkout-payment-title">
        <h2 id="checkout-payment-title"><?= te($credited ? 'Top-up complete' : 'Payment method') ?></h2>
        <?php if ($credited): ?>
          <p class="checkout-environment"><?= te(!empty($checkout['demo_card_reference']) ? 'Simulated card top-up' : 'PayPal Sandbox') ?></p>
          <div class="payment-confirmation">
            <p role="status"><?= te('Your top-up is in your wallet.') ?></p>
            <?php if ($topupReceiptUrl): ?>
              <a class="btn" href="<?= e($topupReceiptUrl) ?>"><?= te('View receipt') ?></a>
            <?php endif; ?>
          </div>
          <a class="btn btn-secondary" href="<?= e($successUrl) ?>"><?= te($parking ? 'Back to booking review' : 'View wallet') ?></a>
        <?php else: ?>
          <fieldset class="checkout-methods" id="checkout-methods">
            <legend class="validation-sr-only"><?= te('Payment method') ?></legend>
            <?php $paymentMethods = ['paypal' => 'PayPal Sandbox'] + ($showDemoCard ? ['card' => 'Simulated credit or debit card'] : [])
                + ['fpx' => 'FPX simulation', 'qr' => 'DuitNow QR simulation']; ?>
            <?php foreach ($paymentMethods as $method => $label): ?>
              <label><input type="radio" name="checkout-method" value="<?= e($method) ?>" <?= $method === 'paypal' ? 'checked' : '' ?>> <?= te($label) ?></label>
            <?php endforeach; ?>
          </fieldset>
          <div data-payment-panel="paypal">
            <p class="checkout-environment"><?= te('PayPal Sandbox · Test payment') ?></p>
            <p class="muted"><?= te('Use a PayPal sandbox account. This top-up adds test credit only.') ?></p>
            <?php if (!$configured): ?>
              <p class="checkout-error" role="alert"><?= te('PayPal Sandbox has not been set up on this server.') ?></p>
            <?php elseif (extension_loaded('curl')): ?>
              <div id="paypal-checkout" data-csrf="<?= e(csrf()) ?>" data-client-id="<?= e($config['client_id']) ?>"
                data-amount="<?= e(number_format($checkout['cents'] / 100, 2, '.', '')) ?>"
                data-order-id="<?= e($checkout['order_id'] ?? '') ?>" data-checkout-nonce="<?= e($checkout['nonce']) ?>"
                data-success-url="<?= e($successUrl) ?>">
                <p id="paypal-status" role="status" aria-live="polite"><?= te('Loading PayPal…') ?></p>
                <paypal-button id="paypal-button" type="pay" hidden></paypal-button>
                <paypal-basic-card-container id="paypal-card" hidden>
                  <paypal-basic-card-button id="paypal-card-button"></paypal-basic-card-button>
                </paypal-basic-card-container>
              </div>
              <script src="assets/js/checkout.js" defer></script>
              <script src="https://www.sandbox.paypal.com/web-sdk/v6/core" defer></script>
            <?php else: ?>
              <p class="checkout-error" role="alert"><?= te('PayPal Sandbox is unavailable. Please try again later.') ?></p>
            <?php endif; ?>
          </div>
          <?php if ($showDemoCard): ?>
          <div data-payment-panel="card" hidden>
            <p class="checkout-environment"><?= te('Simulated card top-up') ?></p>
            <p class="muted"><?= te('Use sample card details. This top-up adds test credit without charging a card.') ?></p>
            <?php // These sample fields are local only. Single-row text areas avoid payment and password autofill. ?>
            <form class="checkout-card-fields" id="checkout-card-simulation" method="post" action="pages/payments/checkout.php" autocomplete="off" novalidate data-payment-submit>
              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
              <input type="hidden" name="action" value="demo_card_topup">
              <input type="hidden" name="checkout_nonce" value="<?= e($checkout['nonce']) ?>">
              <label class="checkout-card-field checkout-card-field--wide"><?= te('Name on card') ?>
                <textarea rows="1" autocomplete="off" spellcheck="false" placeholder="<?= te('e.g. Alex Tan') ?>" maxlength="80" required></textarea>
              </label>
              <label class="checkout-card-field checkout-card-field--wide"><?= te('Card number') ?>
                <textarea id="checkout-card-number" rows="1" autocomplete="off" spellcheck="false" inputmode="numeric" placeholder="1234 1234 1234 1234" maxlength="19" required
                  data-format="[0-9](?:[ -]?[0-9]){15}" data-invalid="<?= te('Enter exactly 16 digits for the card number.') ?>"></textarea>
              </label>
              <label class="checkout-card-field"><?= te('Expiry date') ?>
                <textarea id="checkout-card-expiry" rows="1" autocomplete="off" spellcheck="false" inputmode="numeric" placeholder="MM/YY" maxlength="5" required
                  data-format="(?:0[1-9]|1[0-2])/?[0-9]{2}" data-invalid="<?= te('Enter the expiry date as MM/YY.') ?>"
                  data-expired="<?= te('This card has expired. Enter a current or future expiry month.') ?>"></textarea>
              </label>
              <label class="checkout-card-field"><?= te('Security code (CVV/CVC)') ?>
                <textarea rows="1" autocomplete="off" spellcheck="false" inputmode="numeric" placeholder="<?= te('3 or 4 digits') ?>" maxlength="4" required
                  data-format="[0-9]{3,4}" data-invalid="<?= te('Enter a 3 or 4 digit test code.') ?>"></textarea>
              </label>
              <button type="submit" id="checkout-card-submit" disabled><?= te('Pay {amount}', ['amount' => receipt_money($checkout['cents'])]) ?></button>
            </form>
          </div>
          <?php endif; ?>
          <div data-payment-panel="fpx" hidden>
            <p class="muted"><?= te('Simulation only. No money is charged or added to your wallet.') ?></p>
            <label for="checkout-fpx-bank"><?= te('Select a test bank') ?></label>
            <select id="checkout-fpx-bank">
              <option value=""><?= te('Choose a bank') ?></option>
              <option>Maybank</option><option>CIMB Bank</option><option>Public Bank</option>
            </select>
            <button type="button" data-simulate-payment disabled><?= te('Simulate payment') ?></button>
          </div>
          <div class="checkout-qr-panel" data-payment-panel="qr" hidden>
            <p class="muted"><?= te('Simulation only. No money is charged or added to your wallet.') ?></p>
            <figure class="checkout-qr-card">
              <div class="checkout-qr-face">
                <strong>Duit<span>Now</span> QR</strong>
                <div id="checkout-sample-qr" role="img" aria-label="<?= te('Sample QR code for testing') ?>"
                  data-qr-text="<?= e('MyPark sample QR | No payment | ' . receipt_money($checkout['cents'])) ?>"></div>
                <span>MyPark</span>
              </div>
              <figcaption><?= te('Sample QR code for testing') ?></figcaption>
            </figure>
            <button type="button" data-simulate-payment><?= te('Simulate payment') ?></button>
          </div>
          <div class="checkout-simulation-result" hidden>
            <p id="checkout-simulation-status" role="status" data-complete="<?= te('Simulation complete. Your wallet balance is unchanged.') ?>">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor"/><path d="m7.5 12 3 3 6-6" fill="none" stroke="var(--card)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
              <span data-simulation-message></span>
            </p>
            <button type="button" class="checkout-methods-back" data-back-payment-methods><?= te('Back to payment methods') ?></button>
          </div>
          <noscript><?= te('Enable JavaScript to choose a payment method.') ?></noscript>
          <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
          <script src="assets/js/checkout-methods.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/checkout-methods.js') ?>" defer></script>
        <?php endif; ?>
      </section>
    </div>
  <?php else: ?>
    <div class="checkout-card checkout-empty">
      <p><?= te('Select an amount in your wallet to start checkout.') ?></p>
      <a class="btn" href="pages/payments/wallet.php"><?= te('Choose amount') ?></a>
    </div>
  <?php endif; ?>
</div>
<?php foot(); ?>
