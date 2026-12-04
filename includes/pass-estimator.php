<?php
$estimateLocations=array_filter(active_parking_locations(),static fn($l)=>business_participates($plan,$l['id'],parking_lot_zone($l)));
$recentSpend=business_recommendation($userId,$plan,$now);
?>
<section class="card business-panel" id="pass-estimator"><h2><?= te('Would a pass save you money?') ?></h2>
<p><?= te('Compare the cost of the same visits at one location. Actual charges depend on when you park.') ?></p>
<?php if ($estimateLocations): ?>
<div class="business-fields" data-pass-estimator data-days="<?= $plan['days'] ?>" data-price="<?= $offer['price_cents'] ?>" data-standard="<?= $plan['standard'] ?>">
<label><?= te('Parking location') ?><select data-lot><?php foreach ($estimateLocations as $lot): $rates=business_rates(parking_lot_zone($lot),$lot['id']); ?><option data-hourly="<?= $rates['hourly'] ?>" data-cap="<?= $rates['daily'] ?>"><?= e($lot['name']) ?></option><?php endforeach; ?></select></label>
<label><?= te('Expected parking days') ?><input type="number" min="1" max="<?= $plan['days'] ?>" value="<?= min(22,$plan['days']) ?>" data-visits></label>
<label><?= te('Hours per day') ?><input type="number" min="0.5" max="24" step="0.5" value="8" data-hours></label></div>
<dl class="business-results"><?php foreach (['ordinary'=>'Pay as you park','price'=>'Your pass price','saving'=>'Estimated savings','break'=>'Days to break even'] as $k=>$label): ?><div><dt><?= te($label) ?></dt><dd data-result="<?= $k ?>">—</dd></div><?php endforeach; ?></dl>
<?php if ($offer['promo_cost']): ?>
<p class="pass-estimate-renewal"><?= te('The first-pass offer saves {amount} on the standard pass price. An equivalent renewal is currently {renewal}.', [
    'amount' => business_money($offer['promo_cost']),
    'renewal' => business_money($plan['standard']),
]) ?></p>
<?php endif; ?>
<p class="pass-estimate-feedback" role="status" data-estimate-note data-less="<?= te('Paying per visit costs less for this pattern.') ?>" data-equal="<?= te('Both options cost the same.') ?>" data-save="<?= te('The pass could save you money at this usage.') ?>" data-invalid="<?= te('Enter days and hours within the displayed range.') ?>" data-beyond="<?= te('Beyond pass validity') ?>"></p>
<script src="assets/js/pass-estimator.js" defer></script>
<?php else: ?><p><?= te('No participating locations available.') ?></p><?php endif; ?>
<p><?= te('Eligible parking spending in the last 30 days') ?> <strong><?= e(business_money($recentSpend)) ?></strong>.
<?php if ($plan['on_sale'] && $plan['days']===30 && $recentSpend>$offer['price_cents']): ?>
<?= te('With similar usage, a pass could save {amount}.',['amount'=>business_money($recentSpend-$offer['price_cents'])]) ?>
<?php endif; ?></p></section>