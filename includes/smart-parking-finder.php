<details class="card smart-panel smart-finder" id="smart-parking"<?= $smartRequest ? ' open' : '' ?>>
  <summary><?= te('Smart parking recommendations') ?></summary>
  <p class="muted"><?= te('Compare availability and estimated fees for your vehicle and parking time.') ?></p>
  <?php if (!$smartVehicles): ?>
    <a class="btn btn-secondary" href="pages/account/profile.php?vehicle_edit=new#vehicle-editor"><?= te('Add vehicle') ?></a>
  <?php else: ?>
    <form method="post" action="pages/parking/find_parking.php#smart-comparison" class="smart-form" data-smart-form>
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="recommend">
      <input type="hidden" name="latitude">
      <input type="hidden" name="longitude">
      <input type="hidden" name="favourites">
      <label><?= te('Prioritise') ?>
        <select name="criterion">
          <?php foreach (PARKING_RECOMMENDATION_MODES as $key => $label): ?>
            <option value="<?= e($key) ?>"<?= ($smartInput['criterion'] ?? 'best') === $key ? ' selected' : '' ?>><?= te($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= te('Vehicle plate') ?>
        <select name="vehicle_id" required>
          <?php foreach ($smartVehicles as $id => $vehicle): ?>
            <option value="<?= e($id) ?>"<?= ($smartInput['vehicle_id'] ?? $smartVehicleState['selected_id']) === $id ? ' selected' : '' ?>><?= e($vehicle['plate']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= te('Parking bay type') ?>
        <select name="zone">
          <?php foreach (['paid' => 'Any regular parking'] + PARKING_BAY_TYPES as $key => $label): ?>
            <?php if ($key === 'oku' && $showOkuHelp) continue; ?>
            <option value="<?= e($key) ?>"<?= ($smartInput['zone'] ?? ($okuOnly && !$showOkuHelp ? 'oku' : 'paid')) === $key ? ' selected' : '' ?>><?= te($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= te('Parking duration') ?>
        <select name="hours">
          <?php foreach ([0.5, ...range(1, 24)] as $duration): ?>
            <option value="<?= $duration ?>"<?= (string)($smartInput['hours'] ?? '1') === (string)$duration ? ' selected' : '' ?>><?= e(parking_duration_label($duration)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= te('Parking start') ?>
        <select name="start_mode" data-smart-mode>
          <option value="now"><?= te('Park now') ?></option>
          <option value="scheduled"<?= ($smartInput['start_mode'] ?? '') === 'scheduled' ? ' selected' : '' ?>><?= te('Reserve in advance') ?></option>
        </select>
      </label>
      <label data-smart-schedule><?= te('Date (MYT)') ?><input type="date" name="parking_date" value="<?= e($smartInput['parking_date'] ?? '') ?>"></label>
      <label data-smart-schedule><?= te('Start time (MYT)') ?><input type="time" name="parking_time" value="<?= e($smartInput['parking_time'] ?? '') ?>"></label>
      <label><?= te('Destination landmark') ?>
        <select name="destination">
          <option value=""><?= te('No destination selected') ?></option>
          <?php foreach ($lots as $lot): if (!parking_map_position($lot)) continue; ?>
            <option value="<?= e($lot['id']) ?>"<?= (string)($smartInput['destination'] ?? '') === (string)$lot['id'] ? ' selected' : '' ?>><?= e($lot['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= te('Preferred parking location') ?>
        <select name="preferred">
          <option value=""><?= te('No preferred location') ?></option>
          <?php foreach ($lots as $lot): ?>
            <option value="<?= e($lot['id']) ?>"<?= (string)($smartInput['preferred'] ?? '') === (string)$lot['id'] ? ' selected' : '' ?>><?= e($lot['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="smart-actions">
        <button><?= te('Compare parking') ?></button>
        <button class="btn btn-secondary" type="button" data-smart-location hidden><?= te('Use my location') ?></button>
      </div>
      <p class="smart-form-status muted" data-smart-status role="status"></p>
    </form>
    <?php if ($smartError): ?>
      <p class="field-feedback" id="smart-comparison" tabindex="-1" role="alert"><?= te($smartError) ?></p>
    <?php elseif ($smartRequest): ?>
      <section id="smart-comparison" tabindex="-1" aria-labelledby="smart-results-title">
        <h2 id="smart-results-title"><?= te('Recommended parking') ?></h2>
        <p class="muted"><?= te('Estimates use current rules and MyPark reservations. Availability and prices are checked again at booking. Distances are straight-line estimates.') ?></p>
        <?php if (!$smartResults): ?>
          <p><?= te('No eligible bays match your choices. Try another time, duration or bay type.') ?></p>
        <?php else: ?>
          <ol class="smart-ranked">
            <?php foreach (array_slice($smartResults, 0, 5) as $option): ?>
              <li>
                <div>
                  <h3><?= e($option['name']) ?></h3>
                  <p><?= te(PARKING_BAY_TYPES[$option['zone']]) ?> · <?= te('{count} available', ['count' => $option['availability']]) ?></p>
                  <?php if ($option['distance'] !== null): ?><p><?= te('About {distance} km away', ['distance' => number_format($option['distance'], 1)]) ?></p><?php endif; ?>
                  <?php if ($option['reasons']): ?>
                    <p class="smart-reasons"><?= implode(' · ', array_map('te', $option['reasons'])) ?></p>
                  <?php endif; ?>
                </div>
                <div class="smart-choice">
                  <span><?= te('Estimated amount to pay') ?></span>
                  <strong><?= e(business_money($option['cost'])) ?></strong>
                  <a class="btn btn-secondary" href="<?= e($option['url']) ?>"><?= te('Select location') ?></a>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  <?php endif; ?>
</details>
