<a class="btn receipt-ticket" href="pages/support/ticket.php?id=<?= e($booking['id']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18v5a2 2 0 0 0 0 4v5H3v-5a2 2 0 0 0 0-4V5Z"/><path d="M15 5v2m0 3v2m0 3v4"/></svg><?= te('Ticket') ?></a>
<?php if (in_array($status, ['active', 'scheduled'], true) && can_cancel_own_parking()):
    $deadline = booking_cancellation_deadline($booking);
    $refundOpen = $deadline !== null && time() < $deadline;
    $cancelHintId = 'parking-cancel-policy-' . $booking['id'];
?>
  <a class="btn btn-secondary" href="<?= e($parkingListUrl . '&cancel_session=' . $booking['id']) ?>#cancel-parking"
    data-active-parking-action data-cancel-review
    aria-describedby="<?= e($cancelHintId) ?>"><?= te($status === 'scheduled' ? 'Cancel reservation' : 'Cancel') ?></a>
  <p id="<?= e($cancelHintId) ?>" class="parking-cancellation-rule<?= $refundOpen ? ' validation-sr-only' : '' ?>" data-cancellation-policy
    <?php if ($refundOpen): ?>data-refund-deadline="<?= e($deadline) ?>"<?php endif; ?>
    aria-live="polite"><?= te($refundOpen ? ($status === 'scheduled'
        ? PARKING_SCHEDULED_CANCELLATION_POLICY : PARKING_CANCELLATION_POLICY) : PARKING_NO_REFUND_POLICY) ?></p>
<?php endif; ?>
