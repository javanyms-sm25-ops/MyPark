<section class="card rewards-panel business-panel" id="claimed-rewards" aria-labelledby="claimed-rewards-title">
  <h2 id="claimed-rewards-title"><?= te('Claimed rewards') ?></h2>
  <?php if (!$claims): ?>
    <p class="muted"><?= te('No rewards claimed yet.') ?></p>
  <?php else: ?>
    <ul class="reward-history">
      <?php foreach ($claims as $claim): ?>
        <li>
          <div>
            <strong><?= $claim['type'] === 'birthday' ? te('Birthday reward') . ' · ' : '' ?><?= e(reward_claim_label($claim)) ?></strong>
            <small><?= e($claim['created_at']) ?> MYT</small>
            <?php if (isset($claim['credit_status'])): ?>
              <small><?= te('Use by {date}', ['date' => reward_credit_deadline($claim['expires_at'])]) ?></small>
            <?php endif; ?>
          </div>
          <div>
            <strong><?= e(business_money($claim['amount_cents'])) ?></strong>
            <?php if (isset($claim['credit_status'])): ?>
              <small><?= te($claim['credit_status'] === 'Available' ? 'Reward available' : $claim['credit_status']) ?>
                <?php if ($claim['credit_status'] === 'Available'): ?>
                  · <?= te('{amount} remaining', ['amount' => business_money($claim['remaining_cents'])]) ?>
                <?php endif; ?>
              </small>
            <?php endif; ?>
            <small><?= $claim['change'] === 0 ? te('No points spent') : te('{count} points spent', ['count' => abs($claim['change'])]) ?></small>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
