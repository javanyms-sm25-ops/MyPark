<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/receipt-data.php';
require_once dirname(__DIR__, 2) . '/includes/staff-data.php';
require_once dirname(__DIR__, 2) . '/includes/wallet-pin.php';
require_login();

$actor = me();
if (!in_array($actor['role'], ['driver', 'admin', 'superadmin'], true)) {
    http_response_code(403);
    exit('The compound payment page is available to members, admins and superadmins.');
}

$canPay = can_use_customer_wallet($actor);
$title = 'Scan & Pay Compound';
$isPaymentRequest = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPaymentRequest) {
    require_customer_wallet();
    check_csrf();
}
staff_store();
if (!$canPay) {
    require dirname(__DIR__, 2) . '/includes/admin-compounds.php';
    exit;
}
$pageFragment = !$isPaymentRequest && ($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') === 'compound';
header('Cache-Control: private, no-store');
if ($canPay) {
    $wallet =& wallet();
    $balanceCents = (int) round($wallet['balance'] * 100);
    $hasWalletPin = wallet_pin_is_set($wallet);
}
$query = $_GET['q'] ?? '';
$validQuery = is_string($query) && preg_match('/^[A-Z0-9][A-Z0-9 -]{0,23}$/iD', trim($query));
$query = $validQuery ? trim($query) : '';
$lookupKey = staff_plate_key($query);
$error = isset($_GET['q']) && !$validQuery ? 'Enter a compound number or vehicle plate using letters, numbers, spaces or hyphens.' : '';

function compound_matches(array $fine, string $lookupKey): bool {
    return $lookupKey !== '' && ($fine['plate_key'] === $lookupKey || staff_plate_key($fine['code']) === $lookupKey);
}

if ($isPaymentRequest) {
    $paymentStatus = 409;
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT);
    $fine = MyParkData::$records['staff_fines'][$id] ?? null;

    if (!$fine || !compound_matches($fine, $lookupKey)) {
        $error = 'Compound not found. Search for it again.';
    } elseif ($fine['status'] !== 'unpaid') {
        $error = 'This compound is ' . $fine['status'] . ' and cannot be paid.';
    } elseif ($fine['version'] !== $version) {
        $error = 'This compound changed. Review the details before paying.';
    } elseif ($fine['amount_cents'] > $balanceCents) {
        $error = 'Your wallet balance is too low. Top up your wallet and try again.';
    } else {
        try {
            wallet_pin_verify($wallet, $_POST['wallet_pin'] ?? '');
        } catch (WalletPinException $failure) {
            $paymentStatus = $failure->getCode();
            $error = $failure->getMessage();
        }
    }
    if ($error === '') {
        $paid = $fine;
        $paid['status'] = 'paid';
        $paid['paid_at'] = $paid['updated_at'] = staff_now();
        $paid['paid_amount_cents'] = $fine['amount_cents'];
        $paid['payment_reference'] = 'MP-' . strtoupper(bin2hex(random_bytes(8)));
        $paid['version']++;

        $wallet['balance'] = ($balanceCents - $paid['paid_amount_cents']) / 100;
        $wallet['transactions'][] = [
            'type' => 'compound',
            'amount' => $paid['paid_amount_cents'] / 100,
            'created_at' => date('Y-m-d H:i'),
            'status' => 'paid',
            'compound' => $paid['code'],
            'reference' => $paid['payment_reference'],
            'plate' => $paid['plate'],
        ];
        MyParkData::$records['staff_fines'][$id] = $paid;
        account_refresh_restrictions(time());
        staff_audit('fine', $id, 'paid', $actor, $fine, $paid, 'MyPark wallet payment');

        flash([
            'title' => 'Payment confirmed',
            'type' => 'success',
            'message' => t('{amount} paid for compound {compound}.', [
                'amount' => staff_money($paid['paid_amount_cents']),
                'compound' => $paid['code'],
            ]),
            'compound_payment' => [
                'user_id' => $actor['id'],
                'lookup_key' => $lookupKey,
                'code' => $paid['code'],
                'reference' => $paid['payment_reference'],
            ],
        ]);
        header('Location: ' . mypark_page_url('pages/payments/compound.php?q=' . rawurlencode($query)), true, 303);
        exit;
    }
    http_response_code($paymentStatus);
}

$results = array_filter(MyParkData::$records['staff_fines'], fn($fine) => compound_matches($fine, $lookupKey));
$compoundReceiptIds = [];
if ($canPay && $results) {
    receipt_sync();
    foreach (MyParkData::$records['receipts'][$actor['id']] ?? [] as $receipt) {
        $details = $receipt['details'];
        if ($receipt['type'] === 'compound' && isset($details['Compound number'], $details['Payment reference'])) {
            $compoundReceiptIds[$details['Compound number']][$details['Payment reference']] = $receipt['id'];
        }
    }
}
$payment = $_SESSION['flash']['compound_payment'] ?? null;
$paidReceipt = null;
$paymentMessage = '';
if (!$isPaymentRequest && $canPay && ($payment['user_id'] ?? null) === $actor['id']
    && $payment['lookup_key'] === $lookupKey) {
    $receiptId = $compoundReceiptIds[$payment['code']][$payment['reference']] ?? null;
    $paidReceipt = receipt_for_owner($actor['id'], $receiptId);
    if ($paidReceipt) $paymentMessage = flash()['message'];
}

$lookupUrl = 'pages/payments/compound.php?q=' . rawurlencode($query);
$walletPinUrl = wallet_pin_settings_url(['return' => 'compound', 'q' => $query]);
if ($pageFragment) header('X-MyPark-Page: compound');
else head($title);
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/compound.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/compound.css') ?>">
<?php require dirname(__DIR__, 2) . '/includes/page-navigation-status.php'; ?>
<?php endif; ?>
<div class="compound-page" data-ajax-page="compound">
  <?php if ($paidReceipt): ?>
    <div class="payment-confirmation" data-toast-type="success" data-toast-title="<?= te('Payment confirmed') ?>">
      <p role="status"><strong><?= te('Payment confirmed') ?></strong><br><span data-toast-message><?= e($paymentMessage) ?></span></p>
      <a class="btn" href="<?= e(receipt_url($paidReceipt)) ?>" data-toast-action><?= te('View receipt') ?></a>
    </div>
  <?php endif; ?>
  <section class="compound-hero" aria-labelledby="compound-title">
    <h1 id="compound-title"><?= te($title) ?></h1>
    <p><?= te('Pay compounds through MyPark Wallet. Your receipt is available after payment.') ?></p>
    <div class="card compound-search">
      <form action="pages/payments/compound.php" method="get" id="compound-lookup" role="search">
        <label for="compound-query"><?= te('Compound number or vehicle plate') ?></label>
        <div class="compound-search-row">
          <input id="compound-query" name="q" value="<?= e($query) ?>" maxlength="24" placeholder="F-000001 or SAB 1234" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
          <button type="submit"><?= te('Search') ?></button>
        </div>
      </form>
      <div class="compound-scan">
        <span><?= te('Or scan the barcode on your compound notice') ?></span>
        <button type="button" id="compound-scan" class="compound-scan-button" aria-haspopup="dialog" aria-controls="compound-camera" hidden><span class="compound-barcode" aria-hidden="true"></span> <?= te('Scan barcode') ?></button>
        <noscript><p>Enter the number above to look up your compound.</p></noscript>
      </div>
      <p id="compound-scan-status" class="hint" role="status"></p>
    </div>
  </section>

  <?php if ($canPay): ?>
    <div class="compound-wallet" data-wallet-user="<?= e($actor['id']) ?>" data-wallet-balance="<?= e(staff_money($balanceCents)) ?>">
      <div class="compound-wallet__summary">
        <span class="compound-wallet__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7V5a2 2 0 0 1 2-2h12v4M4 7h15a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a1 1 0 0 1 1-1Z"/><circle cx="17" cy="14" r="1"/></svg></span>
        <div class="compound-wallet__balance">
          <div class="compound-wallet__label"><?= te('Wallet balance') ?>
            <button type="button" class="dashboard-wallet__toggle" aria-label="<?= te('Hide wallet balance') ?>" aria-controls="compound-wallet-amount" hidden><svg class="dashboard-wallet__eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="dashboard-wallet__slash" d="M3 3 21 21"/></svg></button>
          </div>
          <strong id="compound-wallet-amount" data-wallet-amount aria-live="polite" aria-atomic="true"><?= staff_money($balanceCents) ?></strong>
        </div>
      </div>
      <div class="compound-wallet__actions">
        <a class="btn compound-wallet__topup" href="pages/payments/wallet.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><?= te('Top up wallet') ?></a>
        <a class="btn btn-secondary compound-wallet__receipts" href="pages/payments/receipts.php?type=compound"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 3 3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M9 9h6M9 13h4"/></svg><?= te('View compound receipts') ?></a>
      </div>
    </div>
  <?php endif; ?>
  <?php if ($error): ?><p class="error" role="alert"><?= te($error) ?></p><?php endif; ?>

  <?php if ($query !== ''): ?>
    <section aria-labelledby="compound-results-title" data-page-result>
      <h2 id="compound-results-title"><?= te('Search results') ?></h2>
      <?php if (!$results): ?><p class="card">No compounds found for <?= e($query) ?>. Check the number and try again.</p><?php endif; ?>
      <div class="compound-results">
        <?php foreach ($results as $fine):
            $receiptId = $compoundReceiptIds[$fine['code']][$fine['payment_reference'] ?? ''] ?? null;
        ?>
          <article class="card compound-result">
            <div class="compound-result-heading">
              <div class="compound-result__identity">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z"/><path d="M14 3v6h6M8 13h8M8 17h5"/></svg>
                <div><h3><?= e($fine['code']) ?></h3><p><?= te('Parking fine') ?></p></div>
              </div>
              <span class="tag <?= e($fine['status']) ?>"><?= te(STAFF_FINE_STATUSES[$fine['status']]) ?></span>
            </div>
            <dl class="compound-result__details">
              <div class="compound-result__vehicle"><dt><?= te('Vehicle') ?></dt><dd><?= e($fine['plate']) ?></dd></div>
              <div><dt><?= te('Violation') ?></dt><dd><?= e($fine['violation']) ?></dd></div>
              <div><dt><?= te('Issued') ?></dt><dd><?= e(date('d M Y, g:i a', $fine['occurred_ts'])) ?></dd></div>
              <div class="compound-result__amount"><dt><?= te('Amount') ?></dt><dd><strong><?= staff_money($fine['amount_cents']) ?></strong></dd></div>
            </dl>

            <?php if ($canPay && $fine['status'] === 'unpaid' && !$hasWalletPin): ?>
              <a class="btn" href="<?= e($walletPinUrl) ?>"><?= te('Set up wallet PIN') ?></a>
            <?php elseif ($canPay && $fine['status'] === 'unpaid'): ?>
              <form method="post" action="<?= e($lookupUrl) ?>"
                data-compound-payment="<?= te('Pay {amount} for {compound} from your wallet?', ['amount' => staff_money($fine['amount_cents']), 'compound' => $fine['code']]) ?>">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="id" value="<?= $fine['id'] ?>">
                <input type="hidden" name="version" value="<?= $fine['version'] ?>">
                <div data-compound-pin class="wallet-pin-field">
                  <label><?= te('6-digit wallet PIN') ?>
                    <input data-wallet-pin name="wallet_pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required>
                  </label>
                  <p class="hint"><a href="<?= e($walletPinUrl) ?>"><?= te('Forgot wallet PIN?') ?></a></p>
                </div>
                <button type="submit" class="compound-result__pay" aria-haspopup="dialog"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M7 15h4"/></svg><?= te('Pay {amount} with wallet', ['amount' => staff_money($fine['amount_cents'])]) ?></button>
              </form>
            <?php elseif ($fine['status'] === 'paid' && $receiptId !== null): ?>
              <a class="btn" href="pages/payments/receipts.php?type=compound&amp;id=<?= e($receiptId) ?>"><?= te('View receipt') ?><span class="validation-sr-only"> <?= e($fine['code']) ?></span></a>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php if ($pageFragment) exit; ?>

<?php if ($canPay && $hasWalletPin): ?>
  <dialog id="compound-payment" class="confirmation-dialog" aria-labelledby="compound-payment-title" aria-describedby="compound-payment-message">
    <h2 id="compound-payment-title"><?= te('Confirm compound payment') ?></h2>
    <p id="compound-payment-message" class="confirmation-dialog__message"></p>
    <form method="dialog">
      <label class="wallet-pin-field" for="compound-dialog-pin"><?= te('6-digit wallet PIN') ?>
        <input data-wallet-pin id="compound-dialog-pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required autofocus>
      </label>
      <p class="hint"><a href="<?= e($walletPinUrl) ?>"><?= te('Forgot wallet PIN?') ?></a></p>
      <div class="confirmation-dialog__actions">
        <button type="button" class="btn btn-secondary" data-cancel-payment><?= te('Cancel') ?></button>
        <button class="btn" type="submit"><?= te('Pay with wallet') ?></button>
      </div>
    </form>
  </dialog>
<?php endif; ?>

<dialog id="compound-camera" class="compound-camera" aria-labelledby="compound-camera-title">
  <div class="compound-camera__heading">
    <h2 id="compound-camera-title" tabindex="-1" autofocus><?= te('Scan compound barcode') ?></h2>
    <form method="dialog">
      <button type="submit" class="compound-camera__close" aria-label="<?= te('Close camera') ?>"><span aria-hidden="true">×</span></button>
    </form>
  </div>
  <p id="compound-camera-status" role="status"><?= te('Requesting camera access…') ?></p>
  <div class="compound-camera__preview" data-compound-camera-preview hidden>
    <video muted playsinline aria-label="<?= te('Live camera preview') ?>"></video>
    <div class="compound-camera__overlay" aria-hidden="true">
      <div class="compound-camera__frame">
        <span class="compound-camera__corner"></span>
        <span class="compound-camera__corner"></span>
        <span class="compound-camera__corner"></span>
        <span class="compound-camera__corner"></span>
        <div class="compound-camera__sweep"></div>
      </div>
      <span class="compound-camera__hint"><?= te('Align barcode within the frame') ?></span>
    </div>
  </div>
</dialog>
<script src="assets/js/compound.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/compound.js') ?>" defer></script>
<script src="assets/js/page-navigation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(); ?>
