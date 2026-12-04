<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/staff-data.php';
require_once dirname(__DIR__) . '/includes/receipt-data.php';

require_login();
try {
    $actor = staff_actor();
} catch (RuntimeException $error) {
    http_response_code($error->getCode());
    exit(te($error->getMessage()));
}

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
$code = $_GET['fine'] ?? '';
$payment = null;
if (is_string($code) && preg_match('/\AF-[0-9]{6,20}\z/', $code)) {
    foreach (MyParkData::$records['staff_fines'] ?? [] as $fine) {
        if ($fine['code'] !== $code) continue;
        $payment = staff_fine_payment_record($fine, $actor);
        break;
    }
}
if ($payment === null) http_response_code(404);
head('Compound payment record');
?>
<link rel="stylesheet" href="assets/css/receipts.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/receipts.css') ?>">
<div class="receipts-page">
  <a class="receipts-link receipt-back" href="staff/dashboard.php?page=fines<?= $payment ? '&amp;q=' . e(rawurlencode($payment['code'])) : '' ?>"><?= te('Back to Compound Management') ?></a>
  <?php if ($payment === null): ?>
    <section class="card">
      <h1><?= te('Compound payment record unavailable') ?></h1>
      <p><?= te('Open a compound you issued in Compound Management to view its recorded payment.') ?></p>
    </section>
  <?php else: ?>
    <article class="card receipt-detail" aria-labelledby="payment-title">
      <p class="receipt-brand">MyPark Sabah</p>
      <h1 id="payment-title"><?= te('Compound payment record') ?></h1>
      <dl class="receipt-details">
        <div><dt><?= te('Compound ID') ?></dt><dd><?= e($payment['code']) ?></dd></div>
        <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($payment['plate']) ?></dd></div>
        <div><dt><?= te('Recorded payment time (MYT)') ?></dt><dd><?= $payment['time'] === false ? '—' : e(receipt_time($payment['time'])) ?></dd></div>
        <div><dt><?= te('Payment reference') ?></dt><dd><?= e($payment['reference'] !== '' ? $payment['reference'] : '—') ?></dd></div>
        <div class="receipt-total"><dt><?= te('Amount paid') ?></dt><dd><?= e(receipt_money($payment['amount'])) ?></dd></div>
      </dl>
      <?php if ($payment['void']): ?>
        <p><?= te('This compound was voided. The recorded payment is retained.') ?></p>
      <?php endif; ?>
      <p><?= te('For staff payment verification.') ?></p>
      <div class="receipt-actions">
        <button type="button" onclick="window.print()"><?= te('Print or save as PDF') ?></button>
      </div>
    </article>
  <?php endif; ?>
</div>
<?php foot(false); ?>
