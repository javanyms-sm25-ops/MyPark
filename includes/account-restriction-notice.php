<?php
$account = MyParkData::$records['users'][$_SESSION['mypark_account_key'] ?? ''] ?? [];
$restrictions = $account['parking_restrictions'] ?? [];
if (!$restrictions) return;
$compounds = [];
foreach ($restrictions as $restriction) {
    foreach ($restriction['compounds'] as $compound) {
        $remaining = account_restriction_outstanding(['compounds' => [$compound]]);
        if ($remaining > 0) $compounds[$compound['id']] = [$compound['code'], $remaining];
    }
}
?>
<section class="card" aria-labelledby="parking-access-notice" data-account-restriction-notice>
    <h2 id="parking-access-notice"><?= te('Parking access restricted') ?></h2>
    <p><?= te('You can pay outstanding compounds and manage existing sessions. New bookings, passes and reward redemptions are paused.') ?></p>
    <ul>
        <?php foreach ($restrictions as $restriction): ?>
        <li><?= te($restriction['reason']) ?><?php if ($restriction['remarks'] !== ''): ?> · <?= e($restriction['remarks']) ?><?php endif; ?>
        <?php if ($restriction['duration'] === 'settlement'): ?> · <?= te('Access is restored after linked payments are verified.') ?>
        <?php elseif ($restriction['until'] !== null): ?> · <?= e(date('d M Y, H:i', $restriction['until'])) ?> MYT
        <?php else: ?> · <?= te('Until manually unblocked') ?><?php endif; ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($compounds): ?>
        <p><?= e(count($compounds)) ?> <?= te('Unpaid compounds') ?> · <?= e(business_money(array_sum(array_column($compounds, 1)))) ?></p>
        <ul><?php foreach ($compounds as [$code, $balance]): ?>
            <li><a href="<?= e(mypark_page_url('pages/payments/compound.php?q=' . rawurlencode($code))) ?>"><?= e($code) ?> · <?= e(business_money($balance)) ?></a></li>
        <?php endforeach; ?></ul>
    <?php endif; ?>
    <a href="<?= e(mypark_page_url('pages/support/support.php')) ?>"><?= te('Contact support') ?></a>
</section>
