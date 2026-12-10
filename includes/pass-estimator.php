<?php
$estimateLocations = array_filter(bookable_parking_locations(), static fn($lot) =>
    business_participates($plan, $lot['id'], parking_lot_zone($lot)));
$recentSpend = business_recommendation($userId, $plan, $now);
?>
<section class="card pass-panel pass-estimator" id="pass-estimator" aria-labelledby="pass-estimator-title">
  <header>
    <h2 id="pass-estimator-title"><?= te('Would a pass save you money?') ?></h2>
    <p class="muted"><?= te('Compare the cost of the same visits at one location. Actual charges depend on when you park.') ?></p>
  </header>
  <?php if ($estimateLocations): ?>
    <div class="pass-estimator__fields" data-pass-estimator data-days="<?= $plan['days'] ?>" data-price="<?= $offer['price_cents'] ?>">
      <div class="pass-estimator__location" data-lot-picker>
        <label for="pass-estimator-search"><?= te('Parking location') ?></label>
        <input id="pass-estimator-search" type="search" data-lot-search autocomplete="off" maxlength="120"
          placeholder="<?= te('Search name, city or state') ?>" role="combobox" aria-autocomplete="list"
          aria-expanded="false" aria-controls="pass-estimator-options">
        <ul id="pass-estimator-options" class="pass-estimator__location-options" data-lot-options role="listbox" hidden></ul>
        <select id="pass-estimator-lot" data-lot hidden aria-hidden="true" tabindex="-1">
            <option value="" selected><?= te('Choose a location') ?></option>
            <?php foreach ($estimateLocations as $lot): $rates = business_rates(parking_lot_zone($lot), $lot['id']); ?>
              <option value="<?= e($lot['id']) ?>" data-hourly="<?= $rates['hourly'] ?>" data-cap="<?= $rates['daily'] ?>"
                data-area="<?= e(trim(($lot['city'] ?? '') . ' ' . ($lot['state'] ?? ''))) ?>"><?= e($lot['name']) ?></option>
            <?php endforeach; ?>
          </select>
        <span class="validation-sr-only" role="status" data-lot-search-status
          data-no-match="<?= te('No matching parking locations.') ?>"></span>
      </div>
      <label><?= te('Expected parking days') ?>
        <input type="number" min="1" max="<?= $plan['days'] ?>" value="<?= min(22, $plan['days']) ?>" data-visits>
      </label>
      <label><?= te('Hours per day') ?>
        <input type="number" min="0.5" max="24" step="0.5" value="8" data-hours>
      </label>
    </div>
    <dl class="pass-estimator__results">
      <?php foreach (['ordinary' => 'Pay as you park', 'price' => 'Your pass price', 'saving' => 'Estimated savings', 'break' => 'Days to break even'] as $key => $label): ?>
        <div><dt><?= te($label) ?></dt><dd data-result="<?= $key ?>">—</dd></div>
      <?php endforeach; ?>
    </dl>
    <?php if ($offer['promo_cost']): ?>
      <p class="muted"><?= te('The first-pass offer saves {amount} on the standard pass price. An equivalent renewal is currently {renewal}.', [
          'amount' => business_money($offer['promo_cost']),
          'renewal' => business_money($plan['standard']),
      ]) ?></p>
    <?php endif; ?>
    <p class="pass-estimate-feedback" role="status" data-estimate-note
       data-less="<?= te('Paying per visit costs less for this pattern.') ?>"
       data-equal="<?= te('Both options cost the same.') ?>"
       data-save="<?= te('The pass could save you money at this usage.') ?>"
       data-invalid="<?= te('Enter days and hours within the displayed range.') ?>"
       data-beyond="<?= te('Beyond pass validity') ?>">
      <svg class="pass-estimate-feedback__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <circle cx="12" cy="12" r="12" fill="currentColor"/>
        <path d="m7 12 3 3 7-7" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <span data-estimate-message></span>
    </p>
    <script src="assets/js/pass-estimator.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/pass-estimator.js') ?>" defer></script>
  <?php else: ?>
    <p class="muted"><?= te('No participating locations available.') ?></p>
  <?php endif; ?>
  <p class="pass-estimator__recent muted">
    <?= te('Eligible parking spending in the last 30 days') ?> <strong><?= e(business_money($recentSpend)) ?></strong>.
    <?php if ($plan['on_sale'] && $plan['days'] === 30 && $recentSpend > $offer['price_cents']): ?>
      <?= te('With similar usage, a pass could save {amount}.', ['amount' => business_money($recentSpend - $offer['price_cents'])]) ?>
    <?php endif; ?>
  </p>
</section>
