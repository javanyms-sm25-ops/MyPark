<?php
const MYPARK_SUPERADMIN_PAGE = true;
$paymentFragment = $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['payment_fragment'] ?? '') === '1';
if ($paymentFragment) define('MYPARK_DASHBOARD_BACKGROUND', true);
require dirname(__DIR__) . '/includes/bootstrap.php';

header('Cache-Control: private, no-store');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$actor = me();
$standalonePaymentSummary = true;
if ($paymentFragment) {
    header('Content-Type: text/html; charset=utf-8');
    require dirname(__DIR__) . '/includes/payment-summary.php';
    exit;
}

head('Payment summary');
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<div class="operations-page">
  <?php require dirname(__DIR__) . '/includes/payment-summary.php'; ?>
</div>
<script src="assets/js/dashboard.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/dashboard.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>
