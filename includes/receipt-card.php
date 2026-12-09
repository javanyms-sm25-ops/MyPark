<?php
$isParking = $booking !== null || $item['type'] === 'parking';
$isTopup = ($item['type'] ?? '') === 'topup';
$title = $item ? receipt_title($item) : 'Parking booking';
$summary = $booking['plate'] ?? $item['details']['Vehicle plate'] ?? $item['details']['Compound number'] ?? '';
$amount = $item['amount_cents'] ?? (int)round($booking['fee'] * 100);
$status = $booking['status'] ?? '';
$expiry = $status === 'active' ? booking_expiry($booking) : null;
$bayType = $booking ? parking_booking_bay_type($booking) : null;
$duration = isset($item['details']['Duration']) ? t($item['details']['Duration'])
    : ($booking ? parking_duration_label($booking['hours']) : '—');
?>
<li class="card receipt-row<?= $isParking ? ' receipt-row--parking' : '' ?><?= $isTopup ? ' receipt-row--topup' : '' ?>"<?php if ($booking): ?> data-parking-session data-status="<?= e($status) ?>" data-plate="<?= e($summary) ?>"<?php endif; ?>>
  <div>
    <?php if ($isTopup): ?>
      <span class="receipt-topup-icon" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 12V8a3 3 0 0 1 3-3h15v6M7 11h17a3 3 0 0 1 3 3v12H15M26 17h-5a3 3 0 0 0 0 6h6"/><circle cx="9" cy="25" r="6" fill="currentColor" stroke="none"/><path d="M9 22v6m-3-3h6" stroke="#fff"/></svg></span>
      <div class="receipt-topup-copy">
    <?php endif; ?>
    <h3><?= te($title) ?><?php if ($summary !== ''): ?> · <?php if ($isParking): ?><span class="receipt-plate"><?= e($summary) ?></span><?php else: ?><?= e($summary) ?><?php endif; ?><?php endif; ?></h3>
    <?php if (isset($item['driver_id'])): ?><p><?= te('Driver') ?> · <?= e($driverNames[$item['driver_id']]) ?></p><?php endif; ?>
    <p><?php if ($at): ?><time datetime="<?= e(date(DATE_ATOM, $at)) ?>"><?= e($isTopup ? str_replace(', ', ' · ', receipt_time($at)) : receipt_time($at)) ?></time><?php else: ?>—<?php endif; ?></p>
    <?php if ($isTopup): ?></div><?php endif; ?>
  </div>
  <p class="receipt-row-amount"><?= e(receipt_money($amount)) ?></p>
  <?php if ($item && !$isParking): ?>
    <a class="btn" href="<?= e($parkingListUrl . '&id=' . $item['id'] . (isset($item['driver_id']) ? '&driver=' . $item['driver_id'] : '')) ?>"><?php if ($isTopup): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 3 3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M9 9h6M9 13h4"/></svg><?php endif; ?><?= te('View receipt') ?><span class="receipt-sr-only"> <?= e($item['number']) ?></span></a>
  <?php endif; ?>
  <?php if ($isParking): ?>
    <div class="receipt-parking-info">
      <dl class="receipt-parking-details">
        <div>
          <dt><?= te('Location') ?></dt>
          <dd><?= e($booking['lot'] ?? $item['details']['Location'] ?? '—') ?>
            <?php if ($bayType !== null): ?><small><?= te(PARKING_BAY_TYPES[$bayType]) ?></small><?php endif; ?>
          </dd>
        </div>
        <div><dt><?= te('Duration') ?></dt><dd><?= e($duration) ?></dd></div>
        <?php if (isset($booking['space_id'])): ?>
          <div><dt><?= te('Parking bay') ?></dt><dd><?= e($booking['space_id']) ?></dd></div>
        <?php endif; ?>
        <?php if ($booking): ?>
          <div class="receipt-parking-status">
            <dt><?= te('Status') ?></dt>
            <dd>
              <span class="tag <?= e($status) ?>"><?= te(ucfirst($status)) ?></span>
              <?php if ($expiry !== null): ?><span class="parking-timer" data-expires="<?= e($expiry) ?>">--:--:--</span><small class="timer-label"><?= te('Time remaining') ?></small><?php endif; ?>
            </dd>
          </div>
        <?php endif; ?>
        <?php if ($status === 'scheduled'): ?>
          <div><dt><?= te('Scheduled start') ?></dt><dd><?= e(receipt_time($booking['starts_at'])) ?></dd></div>
          <div><dt><?= te('Scheduled end') ?></dt><dd><?= e(receipt_time(booking_expiry($booking))) ?></dd></div>
        <?php endif; ?>
      </dl>
      <div class="receipt-parking-footer">
        <div class="receipt-parking-actions">
          <?php if ($booking): ?>
            <div class="parking-session-actions"><?php require __DIR__ . '/parking-session-actions.php'; ?></div>
          <?php endif; ?>
          <?php if ($item): ?>
            <a class="btn receipt-view" href="<?= e($parkingListUrl . '&id=' . $item['id'] . (isset($item['driver_id']) ? '&driver=' . $item['driver_id'] : '')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 3 3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M9 9h6M9 13h4"/></svg><?= te('View receipt') ?><span class="receipt-sr-only"> <?= e($item['number']) ?></span></a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>
</li>
