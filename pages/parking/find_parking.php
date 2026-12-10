<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();

$role = me()['role'];
if ($role === 'superadmin' || $role === 'staff') {
    header('Location: ' . mypark_page_url(mypark_portal_home($role)), true, 303);
    exit;
}

require_once dirname(__DIR__, 2) . '/includes/parking-availability.php';
require_once dirname(__DIR__, 2) . '/includes/oku-verification.php';

$canBook = can_use_customer_wallet(me());
if ($canBook && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once dirname(__DIR__, 2) . '/includes/customer-onboarding.php';
    customer_onboarding_visit_parking();
}
$showOkuHelp = $canBook && !oku_is_approved(me()['id']);
$query = $_GET['q'] ?? '';
$query = is_string($query) && mb_check_encoding($query, 'UTF-8') ? mb_substr(trim($query), 0, 120, 'UTF-8') : '';
$availableOnly = ($_GET['available'] ?? '') === '1';
$okuOnly = ($_GET['oku'] ?? '') === '1';
$favouritesOnly = $canBook && ($_GET['favourites'] ?? '') === '1';
$searchTerm = trim(mb_convert_kana($query, 'as', 'UTF-8'));

$lots = bookable_parking_locations();
$occupiedByLot = parking_occupancy_by_lot(MyParkData::$records['bookings']);
$locations = [];
$visibleCount = 0;
foreach ($lots as $lot) {
    $bays = parking_bay_counts($lot, $occupiedByLot[$lot['id']] ?? []);
    $searchText = implode(' ', [$lot['name'], $lot['address'] ?? '', $lot['city'] ?? '', $lot['state'] ?? '']);
    $matches = ($searchTerm === '' || mb_stripos(mb_convert_kana($searchText, 'as', 'UTF-8'), $searchTerm, 0, 'UTF-8') !== false)
        && (!$okuOnly || $bays['oku']['capacity'] > 0)
        && (!$availableOnly || ($okuOnly ? $bays['oku']['available'] : parking_paid_bays_available($bays)) > 0);
    $visibleCount += (int)$matches;
    $locations[] = ['lot' => $lot, 'bays' => $bays, 'search' => $searchText, 'matches' => $matches];
}

$catalogVersion = parking_availability_catalog_version($lots);
header('Cache-Control: private, no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['_locations'] ?? '') === '1') {
    header('Content-Type: text/html; charset=utf-8');
    header('X-MyPark-Parking-Locations: ' . $catalogVersion);
    require dirname(__DIR__, 2) . '/includes/find-parking-list.php';
    exit;
}

$mapsConfigPath = dirname(__DIR__, 2) . '/config/maps.local.php';
$mapsConfig = is_file($mapsConfigPath) ? require $mapsConfigPath : [];

head('Find parking', 'find-parking-page');
?>
<link rel="stylesheet" href="assets/css/parking-map-markers.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/parking-map-markers.css') ?>">
<link rel="stylesheet" href="assets/css/find-parking.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/find-parking.css') ?>">
<div class="find-parking<?= $okuOnly ? ' is-oku-search' : '' ?>" data-find-parking
     data-catalog-version="<?= e($catalogVersion) ?>"
     data-maps-key="<?= e(trim($mapsConfig['api_key'] ?? '')) ?>"
     data-map-id="<?= e($mapsConfig['map_id'] ?? 'DEMO_MAP_ID') ?>">
  <section class="find-parking-search" aria-label="<?= te('Search parking locations') ?>">
    <header class="find-parking-panel-title find-parking-intro">
      <span class="find-parking-heading-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M20 10c0 5-8 11-8 11s-8-6-8-11a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.4"/></svg>
      </span>
      <div>
        <h1><?= te('Find Parking with MyPark') ?></h1>
        <p class="find-parking-note"><?= te('Search, filter and view nearby parking locations in real time.') ?></p>
      </div>
    </header>
    <form id="find-parking-filters" method="get" action="pages/parking/find_parking.php" data-parking-filters>
      <div class="find-parking-filter-row">
        <div class="find-parking-query">
          <label for="find-parking-query" class="validation-sr-only"><?= te('Search parking locations') ?></label>
          <div class="find-parking-query-field">
            <svg class="find-parking-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
            <input id="find-parking-query" name="q" type="search" value="<?= e($query) ?>"
                   placeholder="<?= te('Search name, city, state or address') ?>" maxlength="120" autocomplete="off"
                   aria-controls="find-parking-list">
          </div>
        </div>
        <div class="find-parking-filters" role="group" aria-labelledby="find-parking-filter-title">
          <div class="find-parking-control-heading" id="find-parking-filter-title">
            <span class="find-parking-heading-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" focusable="false"><path d="M3 7h3m5 0h10M3 17h10m5 0h3"/><circle cx="8.5" cy="7" r="2.5"/><circle cx="15.5" cy="17" r="2.5"/></svg>
            </span>
            <?= te('Filter locations') ?>
          </div>
          <div class="find-parking-filter-options">
            <label>
              <input type="checkbox" name="available" value="1" aria-controls="find-parking-list" <?= $availableOnly ? 'checked' : '' ?>>
              <?= te('Available now') ?>
            </label>
            <label>
              <input type="checkbox" name="oku" value="1" aria-controls="find-parking-list" <?= $okuOnly ? 'checked' : '' ?>>
              <?= te('OKU bays') ?>
            </label>
            <?php if ($canBook): ?>
              <label data-favourites-filter hidden>
                <input type="checkbox" name="favourites" value="1" aria-controls="find-parking-list" disabled <?= $favouritesOnly ? 'checked' : '' ?>>
                <?= te('Favourites') ?>
              </label>
            <?php endif; ?>
            <a class="btn btn-secondary" href="pages/parking/find_parking.php" data-parking-clear <?= $query !== '' || $availableOnly || $okuOnly ? '' : 'hidden' ?>><?= te('Clear filters') ?></a>
          </div>
        </div>
      </div>
    </form>
    <noscript>
      <div class="find-parking-tools">
        <button type="submit" class="btn btn-secondary" form="find-parking-filters"><?= te('Apply filters') ?></button>
      </div>
    </noscript>
    <p class="find-parking-note parking-search-status" data-parking-search-status role="status"></p>
    <p class="find-parking-note" data-parking-refresh-status role="status"></p>
    <p class="find-parking-note" data-location-status role="status"></p>
    <?php $arrivalZones = $role === 'user' ? array_filter(parking_alert_zones(), static fn(array $zone): bool => $zone['arrival']) : []; ?>
    <?php if ($arrivalZones): ?>
      <div class="find-parking-arrival">
        <div class="find-parking-panel-title">
          <span class="find-parking-heading-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/></svg>
          </span>
          <div>
            <strong><?= te('Parking arrival reminder') ?></strong>
            <p class="find-parking-note"><?= te('Enable location alerts to get a reminder when you arrive at any mapped parking location. Remember to pay before leaving your vehicle. Alerts run while this MyPark tab is visible.') ?></p>
            <p class="find-parking-note" data-location-alert-status role="status" hidden></p>
          </div>
        </div>
        <div class="find-parking-arrival-actions">
          <button type="button" class="btn btn-secondary" data-location-alert-toggle hidden><?= te('Enable location alerts') ?></button>
          <button type="button" class="btn btn-primary" data-location-alert-check hidden><?= te('Check my location') ?></button>
        </div>
        <?php if (parking_arrival_demo_allowed(me())): ?>
          <div class="find-parking-arrival-demo" data-arrival-demo hidden>
            <label class="find-parking-demo-toggle">
              <input type="checkbox" role="switch" data-arrival-demo-toggle aria-controls="arrival-demo-controls">
              <?= te('Demo Mode') ?>
            </label>
            <div id="arrival-demo-controls" data-arrival-demo-controls hidden>
              <p class="find-parking-note"><?= te('Simulate an arrival or departure without changing parking records.') ?></p>
              <div class="find-parking-demo-actions">
                <label for="arrival-demo-location"><?= te('Parking location') ?>
                  <select id="arrival-demo-location" data-arrival-demo-location data-select-search="off">
                    <option value=""><?= te('Choose a parking location') ?></option>
                    <?php foreach ($lots as $lot): if (isset($arrivalZones[$lot['id']])): ?>
                      <option value="<?= e($lot['id']) ?>"><?= e($lot['name']) ?></option>
                    <?php endif; endforeach; ?>
                  </select>
                </label>
                <button type="button" class="btn" data-arrival-demo-arrive disabled><?= te('Simulate Arrival') ?></button>
                <button type="button" class="btn btn-secondary" data-arrival-demo-depart disabled><?= te('Simulate Departure') ?></button>
              </div>
              <p class="find-parking-note" data-arrival-demo-status role="status" aria-atomic="true"></p>
            </div>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="find-parking-results card" aria-labelledby="find-parking-heading">
    <div class="find-parking-result-heading">
      <div class="find-parking-panel-title">
        <span class="find-parking-heading-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M20 10c0 5-8 11-8 11s-8-6-8-11a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.4"/></svg>
        </span>
        <div>
          <h2 id="find-parking-heading" tabindex="-1"><?= te('Parking locations') ?></h2>
          <p class="find-parking-note" data-parking-result-count role="status" aria-atomic="true">
            <?= te($visibleCount === 1 ? '{count} location found' : '{count} locations found', ['count' => $visibleCount]) ?>
          </p>
        </div>
      </div>
      <div class="find-parking-carousel" data-parking-carousel hidden>
        <div class="find-parking-carousel-nav" role="group" aria-label="<?= te('Browse parking locations') ?>">
          <button type="button" class="btn btn-secondary" data-carousel-previous aria-controls="find-parking-list" aria-label="<?= te('Previous location') ?>">‹</button>
          <span class="find-parking-note" data-carousel-position role="status"></span>
          <button type="button" class="btn btn-secondary" data-carousel-next aria-controls="find-parking-list" aria-label="<?= te('Next location') ?>">›</button>
        </div>
      </div>
    </div>
    <p class="find-parking-note find-parking-map-message" data-map-message role="status"></p>
    <noscript><p class="find-parking-note"><?= te('Enable JavaScript to use the parking map.') ?></p></noscript>

    <div class="find-parking-list-wrap">
      <div class="card find-parking-empty" data-parking-empty <?= $visibleCount ? 'hidden' : '' ?>>
        <div data-parking-empty-default>
          <h3><?= te($lots ? 'No matching parking locations.' : 'No parking locations yet.') ?></h3>
          <p class="find-parking-note" <?= $lots ? '' : 'hidden' ?>><?= te('Try a different search or clear your filters.') ?></p>
        </div>
        <?php if ($canBook): ?>
          <div data-favourites-empty hidden>
            <h3><?= te('No favourites yet') ?></h3>
            <p class="find-parking-note"><?= te('Tap the heart on a parking location to save it in this browser.') ?></p>
            <button class="btn btn-secondary" type="button" data-show-all-parking><?= te('Show all locations') ?></button>
          </div>
          <div data-favourites-no-match hidden>
            <h3><?= te('No favourites match your filters.') ?></h3>
            <p class="find-parking-note"><?= te('Try a different search or clear your filters.') ?></p>
          </div>
        <?php endif; ?>
      </div>
      <?php require dirname(__DIR__, 2) . '/includes/find-parking-list.php'; ?>
    </div>
  </section>

  <section class="find-parking-map-panel card" aria-labelledby="find-parking-map-heading" aria-describedby="find-parking-map-hint" hidden>
    <div class="find-parking-map-heading">
      <div class="find-parking-panel-title">
        <span class="find-parking-heading-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3V6Zm6-3v15m6-12v15"/></svg>
        </span>
        <div><h2 id="find-parking-map-heading"><?= te('Parking map') ?></h2><p class="find-parking-note" data-carousel-map-location></p></div>
      </div>
      <a class="find-parking-map-back" href="<?= e(mypark_page_anchor('find-parking-heading')) ?>"><?= te('Back to results') ?></a>
    </div>
    <?php $mapLocateControls = 'find-parking-map find-parking-list'; require dirname(__DIR__, 2) . '/includes/parking-map-locate.php'; ?>
    <div class="find-parking-map parking-map-canvas" id="find-parking-map"></div>
    <p class="find-parking-map-hint" id="find-parking-map-hint"><?= te('Numbers show grouped parking locations. Select a number to zoom in.') ?></p>
    <small class="find-parking-map-credits">
      <a href="https://www.geonames.org/">GeoNames</a> ·
      <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a>
    </small>
  </section>

</div>
<?php if ($canBook): ?><script src="assets/js/parking-favourites.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/parking-favourites.js') ?>" defer></script><?php endif; ?>
<script src="assets/js/map-theme.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/map-theme.js') ?>" defer></script>
<script src="assets/js/parking-map-motion.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/parking-map-motion.js') ?>" defer></script>
<script src="assets/js/parking-map-markers.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/parking-map-markers.js') ?>" defer></script>
<script src="assets/js/find-parking.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/find-parking.js') ?>" defer></script>
<?php foot(); ?>
