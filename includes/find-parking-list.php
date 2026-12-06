<?php
$parkingIcons = [
    'pin' => '<path d="M20 10c0 5-8 11-8 11s-8-6-8-11a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.4"/>',
    'distance' => '<path d="m21 3-7.2 18-3.2-7.6L3 10.2 21 3Z"/>',
    'heart' => '<path d="M20.8 5.6a4.6 4.6 0 0 0-6.5 0L12 7.9 9.7 5.6a4.6 4.6 0 0 0-6.5 6.5l8.8 8.8 8.8-8.8a4.6 4.6 0 0 0 0-6.5Z"/>',
    'car' => '<path d="m5 10 1.4-4a2 2 0 0 1 1.9-1.3h7.4A2 2 0 0 1 17.6 6l1.4 4M4 10h16a1 1 0 0 1 1 1v6H3v-6a1 1 0 0 1 1-1Zm1 7v2m14-2v2M7 13.5h1m8 0h1"/>',
    'oku' => '<circle cx="11" cy="3.5" r="1.4"/><path d="m10.8 6 .7 7h6l2.5 5h2M11 9h5m-7.8.8a5.6 5.6 0 1 0 7.9 7.8"/>',
    'check' => '<path d="m5 12 4 4L19 6"/>',
    'tag' => '<path d="M20 4h-6L4 14a1.5 1.5 0 0 0 0 2.1l3.9 3.9a1.5 1.5 0 0 0 2.1 0L20 10V4Z"/><circle cx="16.5" cy="7.5" r=".65"/>',
    'map' => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3V6Zm6-3v15M15 6v15"/>',
    'chevron' => '<path d="m9 6 6 6-6 6"/>',
];
$parkingIcon = static function (string $name) use ($parkingIcons): void { ?>
  <svg class="find-parking-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
       stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $parkingIcons[$name] ?></svg>
<?php }; ?>
<ul class="find-parking-list" id="find-parking-list">
  <?php foreach ($locations as $location): ?>
    <?php
    ['lot' => $lot, 'bays' => $bays, 'search' => $searchText, 'matches' => $matches] = $location;
    $zone = parking_lot_zone($lot);
    $mapPosition = parking_map_position($lot);
    $hasPosition = $mapPosition !== null;
    $photo = parking_location_map_photo_url($lot);
    $generatedPhoto = parking_location_photo_is_generated($photo);
    $address = implode(' · ', array_unique(array_filter([$lot['address'] ?? '', $lot['city'] ?? '', $lot['state'] ?? ''])));
    $area = $lot['state'] ?? '';
    if ($area === '') $area = ($lot['city'] ?? '') ?: ($lot['address'] ?? '');
    ?>
    <li class="find-parking-location" data-parking-location="<?= e($lot['id']) ?>"
        data-search="<?= e($searchText) ?>" data-paid-available="<?= e(parking_paid_bays_available($bays)) ?>"
        data-oku-capacity="<?= e($bays['oku']['capacity']) ?>" data-oku-available="<?= e($bays['oku']['available']) ?>"
        <?php if ($hasPosition): ?>data-lat="<?= e($mapPosition['lat']) ?>" data-lng="<?= e($mapPosition['lng']) ?>"<?= $mapPosition['approximate'] ? ' data-approximate-position' : '' ?><?php endif; ?>
        <?php if ($photo !== null && $hasPosition): ?>data-photo-url="<?= e($photo) ?>"<?= $generatedPhoto ? ' data-photo-generated' : '' ?><?php endif; ?>
        <?= $matches ? '' : 'hidden' ?>>
      <?php if ($photo !== null): ?>
        <figure class="find-parking-location-photo">
          <img src="<?= e($photo) ?>" alt="" width="420" height="210" loading="lazy" decoding="async">
        </figure>
      <?php endif; ?>
      <div class="find-parking-location-heading">
        <div>
          <h3><?= e($lot['name']) ?></h3>
          <div class="find-parking-location-meta">
            <?php if ($area !== ''): ?>
              <p class="find-parking-address"<?= $address !== $area ? ' title="' . e($address) . '"' : '' ?>><?php $parkingIcon('pin'); ?><span><?= e($area) ?></span></p>
            <?php endif; ?>
            <?php if ($hasPosition): ?>
              <p class="find-parking-distance" data-parking-distance hidden><?php $parkingIcon('distance'); ?><span></span></p>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($canBook): ?>
          <button type="button" class="find-parking-favourite" data-wish="<?= e($lot['id']) ?>" data-wish-icon aria-pressed="false"
                  aria-label="<?= te('Favourite {location}', ['location' => $lot['name']]) ?>" hidden><?php $parkingIcon('heart'); ?></button>
        <?php endif; ?>
      </div>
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
              <span class="find-parking-bay-icon"><?php $parkingIcon($isOku ? 'oku' : 'car'); ?></span>
              <span>
                <?= te($isOku ? 'OKU parking' : 'Regular parking') ?>
                <span class="find-parking-zone"><?= te($isOku ? 'Accessible parking' : PARKING_BAY_TYPES[$type]) ?></span>
              </span>
            </dt>
            <dd>
              <span class="find-parking-status" data-bay-status="<?= e($state) ?>" data-bay-level="<?= e($level) ?>">
                <?php $parkingIcon('check'); ?><span data-bay-status-label><?= te($status, ['count' => $bay['available']]) ?></span>
              </span>
              <div class="find-parking-bay-rate" data-parking-bay-rate <?= $showRate ? '' : 'hidden' ?>>
                <?php $parkingIcon('tag'); ?>
                <strong><?= e(parking_hourly_label($type, $lot['id'])) ?></strong>
                <?php if ($isOku): ?>
                  <div class="find-parking-eligibility" data-parking-eligibility <?= $bay['capacity'] > 0 ? '' : 'hidden' ?>>
                    <p><?= te('Reserved for drivers with approved OKU verification.') ?></p>
                    <?php if ($showOkuHelp): ?>
                      <a href="pages/account/oku-verification.php" data-verify-oku><span><?= te('Verify OKU eligibility') ?></span><?php $parkingIcon('chevron'); ?></a>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  <span class="find-parking-daily-max"><?= e(parking_maximum_label($zone, $lot['id'])) ?></span>
                <?php endif; ?>
              </div>
            </dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="find-parking-actions">
        <?php if ($canBook): ?>
          <a class="btn" href="<?= e('pages/parking/parking-details.php?' . http_build_query(['lot_id' => $lot['id']] + ($okuOnly ? ['bay_type' => 'oku'] : []))) ?>"
             data-select-parking><?php $parkingIcon('pin'); ?><span><?= te('Park now') ?></span></a>
          <?php if (parking_spaces_layout($lot) !== null): ?>
            <a class="btn btn-secondary" data-reserve-parking
               href="<?= e('pages/parking/parking-details.php?' . http_build_query(['lot_id' => $lot['id'], 'start_mode' => 'scheduled'] + ($okuOnly ? ['bay_type' => 'oku'] : []))) ?>"><?= te('Reserve for later') ?></a>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($hasPosition): ?>
          <button class="btn btn-secondary" type="button" data-show-on-map aria-pressed="false"
                  aria-controls="find-parking-map" hidden><?php $parkingIcon('map'); ?><span><?= te('Show on map') ?></span></button>
        <?php endif; ?>
      </div>
    </li>
  <?php endforeach; ?>
</ul>
