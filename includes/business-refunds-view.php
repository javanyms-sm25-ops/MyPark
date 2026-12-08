<?php
$refundSearch = is_string($_GET['booking_search'] ?? null) ? trim($_GET['booking_search']) : '';
$refundRows = array_filter(MyParkData::$records['bookings'], static function (array $booking) use ($scope, $refundSearch): bool {
    return (!$scope || $booking['lot_id'] === $scope)
        && ($refundSearch === '' || (string)$booking['id'] === ltrim($refundSearch, '#'))
        && (isset($booking['refunded_at']) || ($booking['status'] === 'cancelled'
            && (!empty($booking['paid_amount_cents']) || !empty($booking['incentive']['parking_credit']))));
});
usort($refundRows, static fn(array $a, array $b): int =>
    ($b['refunded_at'] ?? $b['cancelled_at'] ?? mypark_payment_date($b['created_at'] ?? null) ?? 0)
    <=> ($a['refunded_at'] ?? $a['cancelled_at'] ?? mypark_payment_date($a['created_at'] ?? null) ?? 0)
    ?: ($b['id'] <=> $a['id']));
$refundPageCount = max(1, (int)ceil(count($refundRows) / 20));
$refundPage = min($refundPageCount, max(1, filter_var($_GET['refund_page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
$refundPageUrl = static fn(int $page): string => $tabUrl('refunds') . '&' . http_build_query([
    'scope' => $scope, 'booking_search' => $refundSearch, 'refund_page' => $page,
]);
?>
<section class="business-surface business-refunds">
    <h2><span class="business-icon"><?= $priceIcon('wallet') ?></span><?= te('Refund activity') ?></h2>
    <p class="business-note"><?= te('Wallet payments return to the MyPark wallet for future use. Withdrawals are unavailable. Parking reward credit returns to its original balance.') ?></p>
    <div class="business-refund-list">
        <?php foreach (array_slice($refundRows, ($refundPage - 1) * 20, 20) as $booking):
            $recorded = isset($booking['refunded_at']);
            $at = $booking['refunded_at'] ?? $booking['cancelled_at'] ?? null;
            $source = ($booking['refund_source'] ?? '') === 'customer_cancel' ? 'Customer cancellation' : ($recorded ? 'Super Admin refund' : 'Cancelled');
            $reason = $booking['refund_reason'] ?? $booking['cancel_reason'] ?? '';
            ?>
            <article class="business-refund-entry">
                <header>
                    <div><strong><?= te('Booking number') ?> #<?= e($booking['id']) ?></strong><small><?= e($booking['lot']) ?></small></div>
                    <span class="business-refund-status<?= $recorded ? ' is-credited' : '' ?>"><?= te($recorded ? 'Credited' : 'No refund recorded') ?></span>
                </header>
                <dl>
                    <div><dt><?= te('Activity') ?></dt><dd><?= te($source) ?></dd></div>
                    <div><dt><?= te('Date and time (MYT)') ?></dt><dd><?= $at === null ? te('Not recorded') : e(date('d M Y, H:i', $at)) ?></dd></div>
                    <?php if ($recorded): ?>
                    <div><dt><?= te('Returned to wallet') ?></dt><dd><?= e(business_money($booking['refunded_cents'] ?? 0)) ?></dd></div>
                    <?php $reward = $booking['refunded_reward_cents'] ?? $booking['incentive']['parking_credit'] ?? 0; if ($reward > 0): ?>
                        <div><dt><?= te('Parking credit restored') ?></dt><dd><?= e(business_money($reward)) ?></dd></div>
                    <?php endif; endif; ?>
                    <div class="business-refund-reason"><dt><?= te('Reason') ?></dt><dd><?= $reason !== '' ? te($reason) : te('Not recorded') ?></dd></div>
                </dl>
            </article>
        <?php endforeach; ?>
        <?php if (!$refundRows): ?><p class="business-note"><?= te('No parking refunds or paid cancellations match these filters.') ?></p><?php endif; ?>
    </div>
    <?php if ($refundPageCount > 1): ?>
        <nav class="business-actions" aria-label="<?= te('Refund activity') ?>">
            <?php if ($refundPage > 1): ?><a class="btn btn-secondary" href="<?= e($refundPageUrl($refundPage - 1)) ?>"><?= te('Previous') ?></a><?php endif; ?>
            <span><?= te('Page') ?> <?= $refundPage ?> / <?= $refundPageCount ?></span>
            <?php if ($refundPage < $refundPageCount): ?><a class="btn btn-secondary" href="<?= e($refundPageUrl($refundPage + 1)) ?>"><?= te('Next') ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
<?php if ($super): ?>
<section class="business-surface">
    <h2><span class="business-icon"><?= $priceIcon('summary') ?></span><?= te('Refund a parking payment') ?></h2>
    <form method="post" class="business-fields">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="tab" value="refunds">
        <input type="hidden" name="scope" value="<?= $scope ?>">
        <label><?= te('Booking number') ?><input type="number" name="booking" min="1" value="<?= e($refundSearch) ?>" required></label>
        <label><?= te('Reason') ?><input name="reason" maxlength="500" required></label>
        <button name="action" value="refund"><?= te('Review refund') ?></button>
    </form>
</section>
<?php endif; ?>
