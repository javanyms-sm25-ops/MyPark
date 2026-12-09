<?php
if (($_SERVER['HTTP_X_MYPARK_FEEDBACK'] ?? '') === '1') define('MYPARK_JSON_REQUEST', true);
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_once dirname(__DIR__, 2) . '/includes/parking-feedback.php';

$user = me();
$ticketId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$bookingKey = null;
foreach (MyParkData::$records['bookings'] as $key => $booking) {
    if ($booking['id'] === $ticketId && ($booking['user_id'] === $user['id']
        || in_array($user['role'], ['staff', 'admin', 'superadmin'], true))) {
        $bookingKey = $key;
    }
}
if ($bookingKey === null) {
    http_response_code(404);
    exit('Ticket not found');
}

$booking = MyParkData::$records['bookings'][$bookingKey];
$feedbackError = '';
$showFeedback = false;
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        if (($_POST['action'] ?? '') !== 'parking_feedback' || $booking['user_id'] !== $user['id']) {
            throw new RuntimeException('This feedback request is unavailable.', 403);
        }
        parking_feedback_submit($user, $ticketId, $_POST);
        if (defined('MYPARK_JSON_REQUEST')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'message' => t('Thank you for your feedback!')]);
            exit;
        }
        flash(['type' => 'success', 'message' => 'Thank you for your feedback!']);
        header('Location: ' . mypark_page_url('pages/support/ticket.php?id=' . $ticketId), true, 303);
        exit;
    } catch (RuntimeException $error) {
        http_response_code($error->getCode() ?: 422);
        $feedbackError = $error->getMessage();
        if (defined('MYPARK_JSON_REQUEST')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => t($feedbackError)]);
            exit;
        }
        $showFeedback = $user['role'] === 'user' && $booking['user_id'] === $user['id'];
    }
} elseif ($booking['user_id'] === $user['id']) {
    $showFeedback = parking_feedback_show($user, $ticketId);
}
$receipt = null;
$end = booking_expiry($booking);
if ($booking['user_id'] === $user['id'] && $user['role'] !== 'staff') {
    require_once dirname(__DIR__, 2) . '/includes/receipt-data.php';
    receipt_sync();
    $receipt = receipt_for_owner($user['id'], MyParkData::$records['bookings'][$bookingKey]['receipt_id'] ?? null);
}

header('Cache-Control: private, no-store');
$ticketIcon = static function (string $name): string {
    $paths = [
        'location' => '<path d="M20 10c0 6-8 11-8 11S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'car' => '<path d="m5 7 2-4h10l2 4M3 8h18v9H3zM5 17v3m14-3v3M3 12h18"/><circle cx="6.5" cy="14.5" r=".5"/><circle cx="17.5" cy="14.5" r=".5"/>',
        'receipt' => '<path d="M6 3 9 5l3-2 3 2 3-2v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 9h6M9 13h6M9 17h4"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
};
head('Parking e-ticket');
?>
<link rel="stylesheet" href="assets/css/ticket.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/ticket.css') ?>">
<section class="ticket" aria-labelledby="ticket-title">
  <div class="card ticket-card">
    <div class="ticket-top">
      <p class="eyebrow">MyPark</p>
      <div class="ticket-heading">
        <h1 id="ticket-title"><?= te('Parking e-ticket') ?> #<?= e($booking['id']) ?></h1>
        <span class="ticket-status" data-status="<?= e($booking['status']) ?>" aria-label="<?= te('Status') ?>: <?= te(ucfirst($booking['status'])) ?>"><?php if ($booking['status'] === 'completed'): ?><?= $ticketIcon('check') ?><?php endif; ?><?= te(ucfirst($booking['status'])) ?></span>
      </div>
      <p class="ticket-location"><?= $ticketIcon('location') ?><span><span class="validation-sr-only"><?= te('Location') ?>: </span><?= e(implode(', ', array_filter([$booking['lot'], $booking['city'] ?? '']))) ?></span></p>
      <div class="ticket-qr-area">
        <div id="qr" data-text="<?= e('MyPark-SABAH|' . $booking['id'] . '|' . $booking['plate'] . '|' . $booking['lot']) ?>"></div>
        <p class="ticket-scan-hint"><?= te('Scan at entrance/exit reader') ?></p>
      </div>
    </div>
    <div class="ticket-information">
      <dl class="ticket-details">
        <div class="ticket-vehicle"><dt><?= te('Vehicle plate') ?></dt><dd><?= $ticketIcon('car') ?><?= e($booking['plate']) ?></dd></div>
        <div class="ticket-bay"><dt><?= te(isset($booking['space_id']) ? 'Parking bay' : 'Parking bay type') ?></dt><dd><?php if (isset($booking['space_id'])): ?><?= e($booking['space_id']) ?><span class="ticket-bay-description"> · <?= te(PARKING_BAY_TYPES[parking_booking_bay_type($booking)]) ?></span><?php else: ?><?= te(PARKING_BAY_TYPES[parking_booking_bay_type($booking)]) ?><?php endif; ?></dd></div>
        <?php if (isset($booking['space_id'])): ?><div class="ticket-print-detail ticket-bay-type"><dt><?= te('Parking bay type') ?></dt><dd><?= te(PARKING_BAY_TYPES[parking_booking_bay_type($booking)]) ?></dd></div><?php endif; ?>
        <div class="ticket-duration"><dt><?= te('Duration') ?></dt><dd><?= e(parking_duration_label($booking['hours'])) ?></dd></div>
        <div class="ticket-member"><dt><?= te('Member') ?></dt><dd><?= e($booking['user']) ?></dd></div>
        <div class="ticket-start"><dt><?= te('Scheduled start') ?></dt><dd><?= isset($booking['starts_at']) ? e(date('d M Y, H:i', $booking['starts_at'])) : e($booking['created_at']) ?> MYT</dd></div>
        <div class="ticket-end"><dt><?= te('Scheduled end') ?></dt><dd><?php if ($end !== null): ?><time datetime="<?= e(date(DATE_ATOM, $end)) ?>"><?= e(date('d M Y, H:i', $end)) ?> MYT</time><?php else: ?><?= te('End time unavailable') ?><?php endif; ?></dd></div>
        <div class="ticket-print-detail ticket-print-status"><dt><?= te('Status') ?></dt><dd><?= te(ucfirst($booking['status'])) ?></dd></div>
        <div class="ticket-fee"><dt><?= te('Parking fee') ?></dt><dd>RM <?= e(number_format($booking['fee'], 2)) ?></dd></div>
      </dl>
      <?php if (!empty($booking['parking_pass_id'])): ?><p class="ticket-pass-note"><?= te('Covered by monthly parking pass') ?></p><?php endif; ?>
    </div>
  </div>
  <div class="ticket-actions">
    <?php if ($receipt): ?>
      <a class="btn" href="<?= e(receipt_url($receipt)) ?>"><?= $ticketIcon('receipt') ?><?= te('View receipt') ?></a>
    <?php endif; ?>
    <button type="button" class="ghost" onclick="window.print()"><?= $ticketIcon('download') ?><?= te('Print / Save PDF') ?></button>
  </div>
</section>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<?php if ($showFeedback) require dirname(__DIR__, 2) . '/includes/parking-feedback-dialog.php'; ?>
<?php foot(); ?>
