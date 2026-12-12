<?php
$cancelId = filter_var($_GET['cancel_session'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$cancelBooking = null;
if ($cancelId !== false && can_cancel_own_parking()) {
    foreach (MyParkData::$records['bookings'] as $candidate) {
        if ($candidate['id'] === $cancelId && $candidate['user_id'] === $userId) {
            $cancelBooking = $candidate;
            break;
        }
    }
}
$cancelDeadline = $cancelBooking === null ? null : booking_cancellation_deadline($cancelBooking);
$cancelReviewNow = time();
$refundOpen = $cancelDeadline !== null && $cancelReviewNow < $cancelDeadline;
$cancelError = match (true) {
    $cancelBooking === null => 'Booking not found.',
    !in_array($cancelBooking['status'], ['active', 'scheduled'], true) => 'Only scheduled or active bookings can be cancelled.',
    default => '',
};
if ($cancelError !== '') http_response_code($cancelBooking === null ? 404 : 409);
?>
<section class="card parking-cancellation-review" id="cancel-parking" aria-labelledby="cancel-parking-title" tabindex="-1">
  <h2 id="cancel-parking-title"><?= te('Review parking cancellation') ?></h2>
  <?php if ($cancelError !== ''): ?>
    <p role="alert"><?= te($cancelError) ?></p>
    <a class="btn btn-secondary" href="<?= e($cancelReturn) ?>"><?= te('Back to parking') ?></a>
  <?php else: ?>
    <dl>
      <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($cancelBooking['plate']) ?></dd></div>
      <div><dt><?= te('Location') ?></dt><dd><?= e($cancelBooking['lot']) ?></dd></div>
    </dl>
    <p><?= te($cancelBooking['status'] === 'scheduled'
        ? 'Cancelling releases your reserved bay for other drivers.' : 'Cancelling ends this parking session immediately.') ?></p>
    <?php if ($refundOpen): ?>
      <div data-cancel-refund-preview>
        <?php if ($refundAmounts = parking_refund_amounts($cancelBooking)): ?>
          <?php if ($refundAmounts['cash'] > 0): ?><p><?= te('Returned to wallet') ?> <strong><?= e(business_money($refundAmounts['cash'])) ?></strong></p><?php endif; ?>
          <?php if ($refundAmounts['reward'] > 0): ?><p><?= te('Parking credit restored') ?> <strong><?= e(business_money($refundAmounts['reward'])) ?></strong></p><?php endif; ?>
        <?php elseif (!empty($cancelBooking['paid_amount_cents'])): ?>
          <p><?= te('This payment needs review before it can be refunded.') ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <p data-cancel-review-status aria-live="polite"><?=
      $refundOpen ? te('Refund available until {time}.', ['time' => date('j M, g:i:s A', $cancelDeadline)]) : te(PARKING_NO_REFUND_POLICY)
    ?></p>
    <form class="parking-cancellation-actions" method="post" action="<?= e($cancelReturn) ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="id" value="<?= e($cancelId) ?>">
      <?php if (!empty($cancelFromDashboard)): ?><input type="hidden" name="manage_session" value="1"><?php endif; ?>
      <?php if (!$refundOpen): ?><input type="hidden" name="confirm_no_refund" value="1"><?php endif; ?>
      <div class="parking-cancellation-reason">
        <label for="cancel-reason"><?= te('Reason for cancellation') ?></label>
        <select id="cancel-reason" name="cancel_reason" data-cancel-reason-select data-select-search="off">
          <option value=""><?= te('Select a reason (optional)') ?></option>
          <?php foreach (PARKING_CANCEL_REASONS as $reason): ?><option value="<?= e($reason) ?>"><?= te($reason) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="parking-cancellation-other" data-cancel-other>
        <label for="cancel-other-reason"><?= te('Other reason') ?></label>
        <textarea id="cancel-other-reason" name="cancel_other_reason" rows="3" maxlength="500" placeholder="<?= te('Describe your reason (optional)') ?>"></textarea>
      </div>
      <div class="parking-cancellation-buttons">
        <a class="btn btn-secondary" href="<?= e($cancelReturn) ?>" data-keep-parking><?= te('Keep parking') ?></a>
        <button type="submit" name="action" value="cancel" class="btn danger"
          <?php if ($refundOpen): ?>data-cancel-review-deadline="<?= e($cancelDeadline) ?>" data-server-time="<?= e($cancelReviewNow) ?>"<?php endif; ?>><?=
          te($refundOpen ? 'Confirm cancellation' : 'Cancel without refund')
        ?></button>
      </div>
    </form>
  <?php endif; ?>
</section>
