<ul class="find-parking-list" id="find-parking-list">
  <?php foreach ($locations as $location): ?>
    <?php
    ['lot' => $lot, 'bays' => $bays, 'search' => $searchText, 'matches' => $matches] = $location;
    $zone = parking_lot_zone($lot);
    $mapPosition = parking_map_position($lot);
    $hasPosition = $mapPosition !== null;
    $photo = parking_location_map_photo_url($lot);
    $generatedPhoto = parking_location_photo_is_generated($photo);
    $hasVisualLayout = isset($lot['parking_layout']['background']);
    ?>
    <li class="find-parking-location" data-parking-location="<?= e($lot['id']) ?>"
        data-search="<?= e($searchText) ?>" data-paid-available="<?= e(parking_paid_bays_available($bays)) ?>"
        data-oku-capacity="<?= e($bays['oku']['capacity']) ?>" data-oku-available="<?= e($bays['oku']['available']) ?>"
        <?= !empty($lot['sample_capacity']) ? 'data-sample-capacity' : '' ?>
        <?php if ($hasPosition): ?>data-lat="<?= e($mapPosition['lat']) ?>" data-lng="<?= e($mapPosition['lng']) ?>"<?= $mapPosition['approximate'] ? ' data-approximate-position' : '' ?><?php endif; ?>
        <?php if ($photo !== null && $hasPosition): ?>data-photo-url="<?= e($photo) ?>"<?= $generatedPhoto ? ' data-photo-generated' : '' ?><?php endif; ?>
        <?= $matches ? '' : 'hidden' ?>>
      <?php if ($photo !== null): ?>
        <figure class="find-parking-location-photo">
          <img src="<?= e($photo) ?>" alt="" width="420" height="210" loading="lazy" decoding="async">
        </figure>
      <?php endif; ?>
      <div class="find-parking-location-heading">
        <h3><?= e($lot['name']) ?></h3>
        <?php if ($canBook): ?>
          <button type="button" class="find-parking-favourite" data-wish="<?= e($lot['id']) ?>" aria-pressed="false"
                  aria-label="<?= te('Favourite {location}', ['location' => $lot['name']]) ?>" hidden>♡</button>
        <?php endif; ?>
      </div>
      <p class="find-parking-address"><?= e(implode(' · ', array_filter([$lot['address'] ?? '', $lot['city'] ?? '', $lot['state'] ?? '']))) ?></p>
      <?php if (!empty($lot['sample_capacity'])): ?><p class="find-parking-note"><?= te('Demo availability') ?></p><?php endif; ?>
      <?php if ($hasPosition): ?><p class="find-parking-distance" data-parking-distance hidden></p><?php endif; ?>
      <dl class="find-parking-availability">
        <?php foreach ([$zone, 'oku'] as $type):
            $isOku = $type === 'oku';
            $bay = $bays[$type];
            $state = match (true) {
                $bay['capacity'] === null => 'unknown',
                $bay['capacity'] === 0 => 'none',
                $bay['available'] === 0 => 'full',
                default => 'available',
            };
            $level = match (true) {
                $state !== 'available' => '',
                $bay['available'] <= 5 => 'critical',
                $bay['available'] <= 10 => 'low',
                default => 'normal',
            };
            $status = match ($state) {
                'unknown' => 'Availability unknown',
                'none' => $isOku ? 'No OKU bays at this location' : 'No regular bays at this location',
                'full' => $isOku ? 'OKU bays full' : 'Regular bays full',
                default => $isOku
                    ? ($bay['available'] === 1 ? '1 OKU bay available' : '{count} OKU bays available')
                    : ($bay['available'] === 1 ? '1 regular bay available' : '{count} regular bays available'),
            };
            $showRate = $state !== 'none' && (!$isOku || $state !== 'unknown');
        ?>
          <div class="find-parking-bay" data-parking-bay="<?= e($type) ?>">
            <dt>
              <?php if ($isOku): ?>
                <img class="find-parking-oku-symbol" src="assets/images/oku-parking.png" width="22" height="22" alt="">
              <?php endif; ?>
              <?= te($isOku ? 'OKU parking' : 'Regular parking') ?>
              <?php if (!$isOku): ?><span class="find-parking-zone"><?= te(PARKING_BAY_TYPES[$type]) ?></span><?php endif; ?>
            </dt>
            <dd>
              <span class="find-parking-status" data-bay-status="<?= e($state) ?>" data-bay-level="<?= e($level) ?>"><?= te($status, ['count' => $bay['available']]) ?></span>
              <div class="find-parking-bay-rate" data-parking-bay-rate <?= $showRate ? '' : 'hidden' ?>>
                <strong><?= e(parking_hourly_label($type,$lot['id'])) ?></strong>
                <?php if (!$isOku): ?><span><?= e(parking_maximum_label($zone,$lot['id'])) ?></span><?php endif; ?>
              </div>
              <?php if ($isOku): ?>
                <div class="find-parking-eligibility" data-parking-eligibility <?= $bay['capacity'] > 0 ? '' : 'hidden' ?>>
                  <p><?= te('Reserved for drivers with approved OKU verification.') ?></p>
                  <?php if ($showOkuHelp): ?>
                    <a href="oku-verification.php" data-verify-oku><?= te('Verify OKU eligibility') ?></a>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="find-parking-actions">
        <?php if ($canBook): ?>
          <a class="btn" href="<?= e('parking-details.php?' . http_build_query(['lot_id' => $lot['id']] + ($okuOnly ? ['bay_type' => 'oku'] : []))) ?>"
             data-select-parking><?= te($hasVisualLayout ? 'Choose a bay' : 'Select location') ?></a>
        <?php endif; ?>
        <?php if ($hasPosition): ?>
          <button class="btn btn-secondary" type="button" data-show-on-map aria-pressed="false"
                  aria-controls="find-parking-map" hidden><?= te('Show on map') ?></button>
        <?php endif; ?>
      </div>
    </li>
  <?php endforeach; ?>
</ul>
