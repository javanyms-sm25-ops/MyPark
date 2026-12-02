<?php
$notices = parking_notification_items($user);
$unread = count(array_filter($notices, fn($notice) => !$notice['read']));
?>
<details class="notification-menu" data-notification-menu data-user="<?= e($user['id']) ?>" data-csrf="<?= e(csrf()) ?>"
  <?php if ($user['role'] === 'user'): ?>name="driver-header-panels" data-zones="<?= e(json_encode(array_values(parking_alert_zones()), JSON_THROW_ON_ERROR)) ?>"<?php endif; ?>>
  <summary class="notification-trigger" aria-label="<?= $unread ? te('Parking notifications ({count} unread)', ['count' => $unread]) : te('Parking notifications') ?>">
    <?php if ($user['role'] === 'user'): ?>
      <svg class="driver-notification-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
           stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/>
      </svg>
    <?php else: ?>
      <span aria-hidden="true">🔔</span>
    <?php endif; ?>
    <span class="notification-badge" aria-hidden="true" <?= $unread ? '' : 'hidden' ?>></span>
  </summary>
  <div class="notification-preview" aria-labelledby="notification-preview-heading">
    <h2 id="notification-preview-heading"><?= te('Latest notifications') ?></h2>
    <div data-notification-preview><?= parking_notice_list(array_slice($notices, 0, 3)) ?></div>
    <a class="notification-more" href="notifications.php"><?= te('View all notifications') ?> <span aria-hidden="true">→</span></a>
  </div>
</details>
