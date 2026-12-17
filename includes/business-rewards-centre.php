<link rel="stylesheet" href="assets/css/business.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/business.css') ?>">
<section class="card business-panel" id="rewards" aria-labelledby="wallet-rewards-title">
<h2 id="wallet-rewards-title"><?= te('MyPark Rewards Centre') ?></h2>
<dl class="business-results rewards-balances"><div><dt><?= te('Available points') ?></dt><dd><?= e($reward['available']) ?></dd></div>
<div><dt><?= te('Promotional parking credit') ?></dt><dd><?= e(business_money(reward_credit_available($wallet, time()))) ?></dd>
<small><?= te('Applied automatically when you pay for parking.') ?></small></div></dl>
<?php $rules=business_value('rewards');
if (!business_available()) $rules['enabled']=0; ?>
<p><?= !business_available()?te('Earn 1 point for every RM1 in completed wallet top-ups.'):($rules['enabled']?te($rules['rate']===1?'Earn 1 point per RM1 of eligible completed parking.':'Earn {rate} points per RM1 of eligible completed parking.',['rate'=>$rules['rate']]):te('New points earning is paused.')) ?>
<?php if (business_available()): ?> <?= te('Points round down per session. Wallet top-ups, passes, compounds and free credits do not earn points.') ?><?php endif; ?></p>
<details><summary><?= te('Programme terms') ?></summary><p><?= te('Welcome bonus') ?> · <?= (int)$rules['welcome'] ?> <?= te('points') ?>.
<?= te('Off-peak bonus') ?> · <?= (int)$rules['multiplier'] ?>× · <?= e($rules['from_time'].'–'.$rules['until_time']) ?> MYT.
<?= te('Bonuses depend on the remaining promotion budget. Parking credits apply automatically to parking.') ?></p>
<p><?= te('New parking rewards expire 90 days after redemption. New birthday rewards expire 30 days after claiming.') ?></p></details>
<?php if ($rewardError): ?><p role="alert"><?= te($rewardError) ?></p><?php endif; ?>
<div class="reward-offers">
<article class="reward-offer birthday-offer">
  <h3><?= te('Birthday reward') ?> · <?= e(business_money(BIRTHDAY_CREDIT_CENTS)) ?></h3>
  <?php if ($birthday['state'] === 'profile'): ?>
    <p><?= te('Add your date of birth to unlock your annual birthday reward.') ?></p>
    <a class="btn btn-secondary" href="pages/account/profile.php?birthday=1#reward-profile"><?= te('Add birthday in My Profile') ?></a>
  <?php elseif ($birthday['state'] === 'ready'): ?>
    <p><?= te('Claim by {date} (MYT).', ['date' => $birthday['through']]) ?></p>
    <p><?= te('Use by {date} if claimed now.', ['date' => reward_credit_deadline(reward_credit_expiry(time(), BIRTHDAY_REWARD_USE_DAYS))]) ?></p>
    <form method="post" action="pages/payments/wallet.php#rewards" data-submit-once>
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="claim_birthday">
      <button class="btn" type="submit"><?= te('Claim RM5 parking credit') ?></button>
    </form>
  <?php elseif ($birthday['state'] === 'claimed'): ?>
    <p><?= te('You have already claimed this birthday reward.') ?></p>
    <a href="#claimed-rewards"><?= te('View claimed rewards') ?></a>
  <?php elseif ($birthday['state'] === 'outside'): ?>
    <p><?= te('Your next birthday reward window starts on {date}.', ['date' => $birthday['next']]) ?></p>
  <?php else: ?>
    <p><?= te('Complete a paid parking session to qualify by {date} (MYT).', ['date' => $birthday['through']]) ?></p>
  <?php endif; ?>
  <details>
    <summary><?= te('Birthday reward terms') ?></summary>
    <p><?= te(BIRTHDAY_REWARD_TERMS) ?></p>
    <p><?= te(BIRTHDAY_CREDIT_TERMS) ?></p>
  </details>
</article>
<?php foreach ($reward['pools'] as $key => $pool):
    $legacy = $key === 'legacy';
    if (!$legacy && $pool['credit'] === 500 && $pool['balance'] <= 0) continue;
?>
<article class="reward-offer">
<h3><?= te($legacy?'Original wallet rewards':'Parking rewards') ?> · <?= e(business_money($pool['credit'])) ?></h3>
<p><?= e($pool['balance'].' / '.$pool['threshold']) ?> <?= te('points') ?> · <?= te($legacy?'Wallet credit':'Parking credit') ?></p>
<progress aria-label="<?= te('Progress towards your next reward') ?>" max="<?= $pool['threshold'] ?>" value="<?= max(0,min($pool['balance'],$pool['threshold'])) ?>"></progress>
<?php if (min($reward['available'],$pool['balance']) >= $pool['threshold']): ?>
<?php if (!$legacy): ?><p><?= te('Use by {date} if redeemed now.', ['date' => reward_credit_deadline(reward_credit_expiry(time(), PARKING_REWARD_USE_DAYS))]) ?></p><?php endif; ?>
<form method="post" action="pages/payments/wallet.php#rewards" data-submit-once><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="redeem_reward"><input type="hidden" name="points_redeemed" value="<?= $reward['redeemed'] ?>"><input type="hidden" name="pool" value="<?= e($key) ?>"><button><?= te('Redeem reward') ?></button></form><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<details class="reward-points-history">
  <summary><?= te('Points history') ?> <span class="reward-count">(<?= count($reward['history']) ?>)</span></summary>
  <?php if (!$reward['history']): ?>
    <p class="muted"><?= te('No points activity yet.') ?></p>
  <?php else: ?>
    <ul class="reward-history">
      <?php foreach ($reward['history'] as $row): ?>
        <li>
          <div>
            <strong><?= in_array($row['type'], ['reward', 'redeem'], true)
                ? e(business_money($row['amount_cents']) . ' · ' . reward_claim_label($row))
                : te(business_event_label($row['type'])) ?></strong>
            <small><?= e($row['created_at']) ?> MYT</small>
          </div>
          <strong class="reward-points-change<?= $row['change'] > 0 ? ' reward-points-change--positive' : '' ?>"><?= te('{count} points', ['count' => sprintf('%+d', $row['change'])]) ?></strong>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</details>
<?php $campaigns = business_campaigns(time()); ?>
<?php if ($campaigns): ?>
  <?php $locationNames = array_column(bookable_parking_locations(), 'name', 'id'); ?>
  <section class="reward-promotions" aria-labelledby="active-reward-promotions">
    <h3 id="active-reward-promotions"><?= te('Active promotions') ?></h3>
    <ul class="reward-promotions__list">
      <?php foreach ($campaigns as $revision):
          $campaign = $revision['new_value'];
          $locations = $campaign['locations'] ?? [];
          $locationName = count($locations) === 1 ? ($locationNames[reset($locations)] ?? '') : '';
      ?>
        <li class="reward-promotion">
          <div class="reward-promotion__title">
            <strong><?= e($campaign['name']) ?></strong>
            <?php if ($locationName !== ''): ?><span class="reward-promotion__location"><?= e($locationName) ?></span><?php endif; ?>
          </div>
          <p>
            <?php if ($campaign['description'] !== ''): ?><?= e($campaign['description']) ?> · <?php endif; ?>
            <?= e($campaign['from_time'] . '–' . $campaign['until_time']) ?> MYT
          </p>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>
<?php $rewardPlan=parking_pass_plan();$offer=parking_pass_offer($rewardPlan,$userId,time());
if ($rewardPlan['on_sale'] && $rewardPlan['days']===30 && business_recommendation($userId,$rewardPlan,time())>$offer['price_cents']): ?><p><?= te('A pass could cost less based on your last 30 days.') ?></p><?php endif; ?>
<a class="btn btn-secondary reward-pass-link" href="pages/parking/parking-pass.php#pass-estimator"><?= te('Compare monthly pass savings') ?></a>
</section>
<?php $claims = $reward['claims']; require __DIR__ . '/reward-claims-view.php'; ?>
