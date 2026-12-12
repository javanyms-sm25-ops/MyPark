<a class="btn receipt-ticket" href="pages/support/ticket.php?id=<?= e($booking['id']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18v5a2 2 0 0 0 0 4v5H3v-5a2 2 0 0 0 0-4V5Z"/><path d="M15 5v2m0 3v2m0 3v4"/></svg><?= te('Ticket') ?></a>
<?php if (in_array($status, ['active', 'scheduled'], true) && can_cancel_own_parking()):
    $deadline = booking_cancellation_deadline($booking);
    $canCancel = $deadline !== null && time() < $deadline;
    $cancelHintId = 'parking-cancel-policy-' . $booking['id'];
?>
  <?php if ($canCancel): ?>
    <a class="btn btn-secondary" href="<?= e($parkingListUrl . '&cancel_session=' . $booking['id']) ?>#cancel-parking"
      data-active-parking-action data-cancel-deadline="<?= e($deadline) ?>"
      aria-describedby="<?= e($cancelHintId) ?>"><?= te($status === 'scheduled' ? 'Cancel reservation' : 'Cancel session') ?></a>
  <?php endif; ?>
  <?php if ($status === 'active' && me()['role'] === 'driver' && $expiry !== null): ?>
    <?php $destinationBay = parking_switch_destination($booking); ?>
    <?php if (parking_requires_new_booking($booking, $destinationBay)): ?>
      <p class="hint"><?= te(PARKING_PAID_NEW_BOOKING) ?></p>
    <?php else: ?>
      <form method="post" action="<?= e($parkingUrl) ?>" data-active-parking-action>
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="id" value="<?= e($booking['id']) ?>">
        <input type="hidden" name="bay_type" value="<?= e($destinationBay) ?>">
        <button name="action" value="change_parking_bay" class="ghost"><?= te('Switch to {bay}', ['bay' => t(PARKING_BAY_TYPES[$destinationBay])]) ?></button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
  <p id="<?= e($cancelHintId) ?>" class="parking-cancellation-rule<?= $canCancel ? ' validation-sr-only' : '' ?>" data-cancellation-policy
    aria-live="polite"><?= te($canCancel ? ($status === 'scheduled'
        ? 'You can cancel before parking or within the first 3 minutes.' : PARKING_CANCELLATION_POLICY) : PARKING_CANCELLATION_CLOSED) ?></p>
<?php endif; ?>
