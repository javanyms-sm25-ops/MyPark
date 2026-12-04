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
    ?>
    <div class="parking-banner__photos" aria-hidden="true">
      <img class="parking-banner__photo" src="<?= e($slides[0]['photo'] ?? 'assets/images/parkingmaps/kota-kinabalu-waterfront.webp') ?>" alt=""
           width="960" height="480" fetchpriority="high">
    </div>
    <?php
}

function parking_banner_controls(array $slides): void {
    if (!$slides) return;
    $rotates = count($slides) > 1;
    ?>
    <?php if ($rotates): ?>
      <div class="parking-banner__controls" role="group" aria-label="<?= te('Parking photo controls') ?>" hidden>
        <button type="button" data-banner-previous aria-label="<?= te('Previous parking photo') ?>"><span aria-hidden="true"></span></button>
        <button type="button" data-banner-next aria-label="<?= te('Next parking photo') ?>"><span aria-hidden="true"></span></button>
      </div>
    <?php endif; ?>
    <div class="parking-banner__footer">
      <?php if ($rotates): ?>
        <button type="button" data-banner-toggle data-pause="<?= te('Pause parking photos') ?>" data-play="<?= te('Play parking photos') ?>"
                aria-label="<?= te('Pause parking photos') ?>" hidden>
          <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false">
            <path data-banner-pause-icon d="M4 2h2.5v12H4zM9.5 2H12v12H9.5z"/>
            <path data-banner-play-icon d="M5 2l9 6-9 6z"/>
          </svg>
        </button>
      <?php endif; ?>
      <p class="parking-banner__caption"><?= e($slides[0]['name']) ?></p>
    </div>
    <?php if ($rotates): ?>
      <script type="application/json" data-banner-slides><?= json_encode($slides, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
      <script src="assets/js/parking-banner.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-banner.js') ?>" defer></script>
    <?php endif; ?>
    <?php
}
