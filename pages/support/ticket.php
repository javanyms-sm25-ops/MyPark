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
head('Parking e-ticket');
?>
<div class="card ticket">
  <p class="eyebrow">MyPark SABAH</p>
  <h1><?= te('Parking e-ticket') ?> #<?= e($booking['id']) ?></h1>
  <div id="qr" data-text="<?= e('MyPark-SABAH|' . $booking['id'] . '|' . $booking['plate'] . '|' . $booking['lot']) ?>"></div>
  <p><b>Location:</b> <?= e(implode(', ', array_filter([$booking['lot'], $booking['city'] ?? '']))) ?></p>
  <?php if (isset($booking['space_id'])): ?>
    <p><b><?= te('Parking bay') ?></b> · <?= e($booking['space_id']) ?></p>
  <?php endif; ?>
  <p><b><?= te('Parking bay type') ?></b> <?= te(PARKING_BAY_TYPES[parking_booking_bay_type($booking)]) ?></p>
  <p><b><?= te('Vehicle plate') ?></b> · <?= e($booking['plate']) ?></p>
  <p><b>Member:</b> <?= e($booking['user']) ?></p>
  <p><b><?= te('Duration') ?></b> · <?= e(parking_duration_label($booking['hours'])) ?></p>
  <p><b><?= te('Scheduled start') ?></b> · <?= isset($booking['starts_at']) ? e(date('d M Y, H:i', $booking['starts_at'])) : e($booking['created_at']) ?> MYT</p>
  <p><b><?= te('Scheduled end') ?></b> · <?php if ($end !== null): ?><time datetime="<?= e(date(DATE_ATOM, $end)) ?>"><?= e(date('d M Y, H:i', $end)) ?> MYT</time><?php else: ?><?= te('End time unavailable') ?><?php endif; ?></p>
  <p><b><?= te('Parking fee') ?></b> · RM <?= e(number_format($booking['fee'], 2)) ?></p>
  <?php if (!empty($booking['parking_pass_id'])): ?><p><b><?= te('Covered by monthly parking pass') ?></b></p><?php endif; ?>
  <p><b><?= te('Status') ?></b> · <?= te(ucfirst($booking['status'])) ?></p>
  <div class="ticket-actions">
    <?php if ($receipt): ?>
      <a class="btn" href="<?= e(receipt_url($receipt)) ?>"><?= te('View receipt') ?></a>
    <?php endif; ?>
    <button type="button"<?= $receipt ? ' class="ghost"' : '' ?> onclick="window.print()"><?= te('Print / Save PDF') ?></button>
  </div>
  <p class="hint">Prototype QR ticket; entry validation will be connected to backend later.</p>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<?php if ($showFeedback) require dirname(__DIR__, 2) . '/includes/parking-feedback-dialog.php'; ?>
<?php foot(); ?>
