<?php
$notices = parking_notification_items($user);
$unread = count(array_filter($notices, fn($notice) => !$notice['read']));
?>
<details class="notification-menu" data-notification-menu data-user="<?= e($user['id']) ?>" data-csrf="<?= e(csrf()) ?>"
  <?php if ($user['role'] === 'driver'): ?>name="driver-header-panels" data-zones="<?= e(json_encode(array_values(parking_alert_zones()), JSON_THROW_ON_ERROR)) ?>"<?php endif; ?>>
  <summary class="notification-trigger" aria-label="<?= $unread ? te('Parking notifications ({count} unread)', ['count' => $unread]) : te('Parking notifications') ?>">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"
         aria-hidden="true" focusable="false">
      <path d="M12 3a6 6 0 0 1 6 6v2.2c0 2.5 1 4.5 2.5 6.8h-17C5 15.7 6 13.7 6 11.2V9a6 6 0 0 1 6-6Z"/>
      <path d="M9.75 20.5a2.3 2.3 0 0 0 4.5 0"/>
    </svg>
    <span class="notification-badge" aria-hidden="true" <?= $unread ? '' : 'hidden' ?>><?= $unread ?: '' ?></span>
  </summary>
  <div class="notification-preview" aria-labelledby="notification-preview-heading">
    <h2 id="notification-preview-heading"><?= te('Latest notifications') ?></h2>
    <div data-notification-preview><?= parking_notice_list(array_slice($notices, 0, 3)) ?></div>
    <a class="notification-more" href="pages/account/notifications.php"><?= te('View all notifications') ?> <span aria-hidden="true">→</span></a>
  </div>
</details>
