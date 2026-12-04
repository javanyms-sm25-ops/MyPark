<link rel="stylesheet" href="assets/css/business.css">
<section class="card business-panel" id="rewards" aria-labelledby="wallet-rewards-title">
<h2 id="wallet-rewards-title"><?= te('MyPark Rewards Centre') ?></h2>
<dl class="business-results rewards-balances"><div><dt><?= te('Available points') ?></dt><dd><?= e($reward['available']) ?></dd></div>
<div><dt><?= te('Promotional parking credit') ?></dt><dd><?= e(business_money($wallet['parking_credit_cents'] ?? 0)) ?></dd>
<small><?= te('Applied automatically when you pay for parking.') ?></small></div></dl>
<?php $rules=business_value('rewards');
if (!business_available()) $rules['enabled']=0; ?>
<p><?= !business_available()?te('Earn 1 point for every RM1 in completed wallet top-ups.'):($rules['enabled']?te($rules['rate']===1?'Earn 1 point per RM1 of eligible completed parking.':'Earn {rate} points per RM1 of eligible completed parking.',['rate'=>$rules['rate']]):te('New points earning is paused.')) ?>
<?php if (business_available()): ?> <?= te('Points round down per session. Wallet top-ups, passes, compounds and free credits do not earn points.') ?><?php endif; ?></p>
<details><summary><?= te('Programme terms') ?></summary><p><?= te('Welcome bonus') ?> · <?= (int)$rules['welcome'] ?> <?= te('points') ?>.
<?= te('Off-peak bonus') ?> · <?= (int)$rules['multiplier'] ?>× · <?= e($rules['from_time'].'–'.$rules['until_time']) ?> MYT.
<?= te('Bonuses depend on the remaining promotion budget. Parking credits apply automatically to parking.') ?></p></details>
<?php if ($rewardError): ?><p role="alert"><?= te($rewardError) ?></p><?php endif; ?>
<div class="reward-offers">
<?php foreach ($reward['pools'] as $key=>$pool): $legacy=$key==='legacy'; ?>
<article class="reward-offer">
<h3><?= te($legacy?'Original wallet rewards':'Parking rewards') ?> · <?= e(business_money($pool['credit'])) ?></h3>
<p><?= e($pool['balance'].' / '.$pool['threshold']) ?> <?= te('points') ?> · <?= te($legacy?'Wallet credit':'Parking credit') ?></p>
<progress aria-label="<?= te('Progress towards your next reward') ?>" max="<?= $pool['threshold'] ?>" value="<?= max(0,min($pool['balance'],$pool['threshold'])) ?>"></progress>
<?php if (min($reward['available'],$pool['balance']) >= $pool['threshold']): ?><form method="post" action="pages/payments/wallet.php#rewards" data-submit-once><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="redeem_reward"><input type="hidden" name="points_redeemed" value="<?= $reward['redeemed'] ?>"><input type="hidden" name="pool" value="<?= e($key) ?>"><button><?= te('Redeem reward') ?></button></form><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<details><summary><?= te('Points history') ?> (<?= count($reward['history']) ?>)</summary>
<?php if (!$reward['history']): ?><p class="muted"><?= te('No points activity yet.') ?></p><?php else: ?>
<ul class="reward-history">
<?php foreach ($reward['history'] as $row): ?>
  <li><div><strong><?= te(business_event_label($row['type'])) ?></strong><small><?= e($row['created_at']) ?> MYT</small></div>
    <strong><?= te('{count} points', ['count' => sprintf('%+d', $row['change'])]) ?></strong></li>
<?php endforeach; ?>
</ul>
<?php endif; ?></details>
<?php $campaigns=business_campaigns(time()); if ($campaigns): ?><h3><?= te('Active promotions') ?></h3><?php foreach ($campaigns as $r): $c=$r['new_value']; ?><p><strong><?= e($c['name']) ?></strong> · <?= e($c['description']) ?> · <?= e($c['from_time'].'–'.$c['until_time']) ?> MYT</p><?php endforeach; endif; ?>
<?php $rewardPlan=parking_pass_plan();$offer=parking_pass_offer($rewardPlan,$userId,time());
if ($rewardPlan['on_sale'] && $rewardPlan['days']===30 && business_recommendation($userId,$rewardPlan,time())>$offer['price_cents']): ?><p><?= te('A pass could cost less based on your last 30 days.') ?></p><?php endif; ?>
<a href="pages/parking/parking-pass.php#pass-estimator"><?= te('Compare monthly pass savings') ?></a></section>
