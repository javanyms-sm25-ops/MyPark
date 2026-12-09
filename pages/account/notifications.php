<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
$account = me();
if ($account['role'] === 'staff') {
    http_response_code(403);
    exit(te('Forbidden'));
}
header('Cache-Control: private, no-store');

$notifications = parking_notification_items($account);
head('Notifications');
?>

<div class="notification-page">
  <h1><?= te('Notifications') ?></h1>
  <p class="muted"><?= te('Keep MyPark open for parking arrival alerts and a reminder when your parking session has five minutes left.') ?></p>
  <?php if ($account['role'] === 'user'): ?>
    <section class="card notification-settings" aria-labelledby="paid-alert-heading">
      <h2 id="paid-alert-heading"><?= te('Parking arrival reminder') ?></h2>
      <p><?= te('Enable location alerts to get a reminder when you arrive at any mapped parking location. Remember to pay before leaving your vehicle. Alerts run while this MyPark tab is visible.') ?></p>
      <button type="button" class="ghost" data-location-alert-toggle hidden><?= te('Enable location alerts') ?></button>
      <p class="hint" data-location-alert-status role="status" hidden></p>
    </section>
  <?php endif; ?>
  <section class="card notification-inbox" aria-labelledby="notification-history-heading">
    <h2 id="notification-history-heading"><?= te('Notification history') ?></h2>
    <div data-notification-inbox><?= parking_notice_list($notifications, true) ?></div>
  </section>
</div>

<?php foot(); ?>
