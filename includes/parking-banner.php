<?php

require_once __DIR__ . '/parking-capacity.php';
require_once __DIR__ . '/parking-location-photo.php';

function parking_banner_slides(array $rankedLots): array {
    $bannerPhotos = [
        'Kota Kinabalu Waterfront' => 'kota-kinabalu-waterfront.webp',
        'Sandakan Central Parking' => 'sandakan-central-parking.webp',
        'Tawau Tanjung Market' => 'tawau-tanjung-market.webp',
        'TAR UMT Sabah' => 'tar-umt-sabah.webp',
    ];
    $slides = [];
    foreach ($rankedLots as $lot) {
        $name = $lot['name'];
        $photo = isset($bannerPhotos[$name]) ? 'assets/images/parkingmaps/' . $bannerPhotos[$name]
            : parking_location_photo_src(['name' => $name]);
        if ($photo === null || !is_file(dirname(__DIR__) . '/' . $photo)) continue;
        $slides[] = ['name' => $name, 'photo' => $photo];
        if (count($slides) === 8) break;
    }
    return $slides;
}

function parking_banner_photo(array $slides): void {
    $photo = $slides[0]['photo'] ?? 'assets/images/parkingmaps/kota-kinabalu-waterfront.webp';
    [$width, $height] = @getimagesize(dirname(__DIR__) . '/' . $photo) ?: [960, 480];
    ?>
    <div class="parking-banner__photos" aria-hidden="true">
      <div class="parking-banner__slide">
        <img class="parking-banner__photo" src="<?= e($photo) ?>" alt="" width="<?= e($width) ?>" height="<?= e($height) ?>" fetchpriority="high">
      </div>
    </div>
    <?php
}

function parking_banner_controls(array $slides): void {
    $rotates = count($slides) > 1;
    ?>
    <?php if ($rotates): ?>
      <div class="parking-banner__controls" role="group" aria-label="<?= te('Parking photo controls') ?>" hidden>
        <button type="button" data-banner-previous aria-label="<?= te('Previous parking photo') ?>"><span aria-hidden="true"></span></button>
        <button type="button" data-banner-next aria-label="<?= te('Next parking photo') ?>"><span aria-hidden="true"></span></button>
      </div>
    <?php endif; ?>
    <?php if ($slides): ?>
      <div class="parking-banner__footer">
        <p class="parking-banner__caption"><span class="slide-location"><?= e($slides[0]['name']) ?></span></p>
      </div>
    <?php endif; ?>
    <?php if ($rotates): ?>
      <script type="application/json" data-banner-slides><?= json_encode($slides, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
    <?php endif; ?>
    <script src="assets/js/parking-banner.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-banner.js') ?>" defer></script>
    <?php
}
