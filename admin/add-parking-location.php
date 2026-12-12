<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/dashboard-data.php';

header('Cache-Control: private, no-store');
$actor = ops_parking_location_actor();
$page = 'admin/add-parking-location.php';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) check_csrf();
$action = $isPost ? ($_POST['action'] ?? 'add_lot') : (isset($_GET['edit']) ? 'update_lot' : 'add_lot');
$editing = $action === 'update_lot';
$id = filter_var($isPost ? ($_POST['id'] ?? null) : ($_GET['edit'] ?? null), FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
$selected = $editing ? (array_column(active_parking_locations(), null, 'id')[$id] ?? null) : null;
$showForm = $action === 'add_lot' || $selected !== null;
$errorMessage = '';
try {
    if (!$showForm) {
        if ($editing) throw new RuntimeException('Parking location unavailable.', 404);
        throw new RuntimeException('Unknown operation.', 400);
    }
    if ($isPost) {
        flash(ops_mutate($actor, $_POST + ['action' => 'add_lot'], $_FILES['photo'] ?? null));
        header('Location: parking-locations.php', true, 303);
        exit;
    }
} catch (RuntimeException $error) {
    http_response_code($error->getCode() ?: 500);
    $errorMessage = $error->getMessage();
}

$fields = ['name' => '', 'city' => '', 'address' => '', 'capacity' => '', 'zone' => $selected === null ? 'regular' : parking_lot_zone($selected),
    'oku_capacity' => 0, 'lat' => '', 'lng' => ''];
if ($selected !== null) $fields = array_replace($fields, array_intersect_key($selected, $fields));
$fields['google_place_id'] = $selected === null ? '' : parking_google_place_id($selected);
if ($isPost) $fields = array_replace($fields, array_intersect_key(array_filter($_POST, 'is_string'), $fields));
$capacityMessage = t(OPS_PARKING_SPACES_ERROR, ['max' => number_format(OPS_MAX_PARKING_SPACES)]);
$capacityError = $errorMessage === $capacityMessage;
$okuCapacityError = $errorMessage === OPS_OKU_CAPACITY_ERROR;
$zoneError = $errorMessage === OPS_LOCATION_ZONE_ERROR;
$coordinateError = in_array($errorMessage, [OPS_LOCATION_LATITUDE_ERROR, OPS_LOCATION_LONGITUDE_ERROR], true);
$title = $editing ? 'Edit parking location' : 'Add parking location';
$photo = $selected === null ? null : parking_location_photo_src($selected);
$googleMapsUrl = null;
$savedPlaceId = '';
if ($selected !== null) {
    $savedPlaceId = parking_google_place_id($selected);
    $query = implode(', ', array_filter([$selected['name'], $selected['address'] ?? '', $selected['city'] ?? '',
        $selected['state'] ?? '', 'Malaysia']));
    $params = ['api' => 1, 'query' => $query];
    if ($savedPlaceId !== '') $params['query_place_id'] = $savedPlaceId;
    $googleMapsUrl = 'https://www.google.com/maps/search/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}
$mapsPath = dirname(__DIR__) . '/config/maps.local.php';
$mapsConfig = is_file($mapsPath) ? require $mapsPath : [];
head($title, 'parking-location-editor');
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<link rel="stylesheet" href="assets/css/profile.css">
<div class="operations-page">
  <div class="ops-location-heading">
    <h1><?= te($title) ?></h1>
    <a class="btn btn-secondary" href="admin/parking-locations.php"><?= te('Back to parking locations') ?></a>
  </div>
  <?php if ($errorMessage !== '' && !$capacityError && !$okuCapacityError && !$zoneError && !$coordinateError): ?><p class="error" role="alert"><?= te($errorMessage) ?></p><?php endif; ?>
  <?php if ($showForm): ?>
    <form class="card ops-location-form" id="location-form" method="post" action="<?= e($page) ?>" enctype="multipart/form-data"
          data-maps-key="<?= e(trim((string)($mapsConfig['api_key'] ?? ''))) ?>"
          data-map-id="<?= e(trim((string)($mapsConfig['map_id'] ?? '')) ?: 'DEMO_MAP_ID') ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="<?= $editing ? 'update_lot' : 'add_lot' ?>">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= e($id) ?>"><?php endif; ?>
      <input type="hidden" name="lat" value="<?= e($fields['lat']) ?>">
      <input type="hidden" name="lng" value="<?= e($fields['lng']) ?>">
      <input type="hidden" name="google_place_id" value="<?= e($fields['google_place_id']) ?>">
      <div class="ops-location-fields">
        <label><?= te('Name') ?><input name="name" value="<?= e($fields['name']) ?>" required></label>
        <label><?= te('City') ?><input name="city" value="<?= e($fields['city']) ?>" required></label>
        <label class="ops-location-wide-field"><?= te('Address') ?><input name="address" value="<?= e($fields['address']) ?>" required></label>
        <div class="ops-location-wide-field">
          <label for="location-zone"><?= te('Location zone') ?></label>
          <select id="location-zone" name="zone" required aria-describedby="location-zone-hint<?= $zoneError ? ' location-zone-error' : '' ?>"
                  <?= $zoneError ? 'aria-invalid="true"' : '' ?>>
            <?php foreach (['regular', 'zone_b'] as $zone): ?>
              <option value="<?= e($zone) ?>" <?= $fields['zone'] === $zone ? 'selected' : '' ?>>
                <?= te(PARKING_BAY_TYPES[$zone]) ?> · <?= e(parking_rate_label($zone)) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <p class="hint" id="location-zone-hint"><?= te('This zone applies to all paid bays at the location.') ?></p>
          <?php if ($zoneError): ?><p class="field-feedback" id="location-zone-error" role="alert"><?= te(OPS_LOCATION_ZONE_ERROR) ?></p><?php endif; ?>
        </div>
        <div>
          <label for="location-capacity"><?= te('Total spaces') ?></label>
          <input id="location-capacity" name="capacity" type="number" min="1" max="<?= OPS_MAX_PARKING_SPACES ?>" step="1"
                 value="<?= e($fields['capacity']) ?>" required aria-describedby="location-capacity-feedback"
                 <?= $capacityError ? 'aria-invalid="true"' : '' ?>>
          <p class="field-feedback" id="location-capacity-feedback" aria-live="polite"
             data-message="<?= e($capacityMessage) ?>"><?= $capacityError ? e($capacityMessage) : '' ?></p>
        </div>
        <div>
          <label for="location-oku-capacity"><?= te('OKU bays') ?></label>
          <input id="location-oku-capacity" name="oku_capacity" type="number" min="0" max="<?= OPS_MAX_PARKING_SPACES ?>" step="1"
                 value="<?= e($fields['oku_capacity']) ?>" required
                 aria-describedby="location-oku-capacity-hint location-oku-capacity-feedback"
                 <?= $okuCapacityError ? 'aria-invalid="true"' : '' ?>>
          <p class="field-feedback" id="location-oku-capacity-feedback" aria-live="polite"
             data-message="<?= te(OPS_OKU_CAPACITY_ERROR) ?>"><?= $okuCapacityError ? te(OPS_OKU_CAPACITY_ERROR) : '' ?></p>
        </div>
        <p class="hint ops-location-wide-field ops-location-capacity-hint" id="location-oku-capacity-hint"><?= te('OKU bays are included in the total number of spaces.') ?></p>
      </div>
      <section class="ops-location-position" aria-labelledby="location-position-heading">
        <h2 id="location-position-heading"><?= te('Map position') ?></h2>
        <div class="ops-place-search" data-place-search hidden>
          <div data-place-search-input></div>
          <p class="hint parking-search-status" data-place-search-status role="status"></p>
        </div>
        <?php if ($googleMapsUrl !== null): ?>
          <div class="ops-google-location-review">
            <a class="btn ops-google-maps-link" href="<?= e($googleMapsUrl) ?>" target="_blank" rel="noopener">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m3 6 6-2 6 2 6-2v14l-6 2-6-2-6 2V6Zm6-2v14m6-12v14"/></svg>
              <?= te('Open in Google Maps') ?>
            </a>
            <?php if ($savedPlaceId !== '' && !empty($mapsConfig['api_key'])): ?>
              <button type="button" class="btn ops-google-listing-check" data-google-location-check="<?= e($savedPlaceId) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m5 12 4 4L19 6"/></svg>
                <?= te('Check saved listing status') ?>
              </button>
            <?php endif; ?>
          </div>
          <p class="hint" data-google-location-result role="status"></p>
        <?php endif; ?>
        <p class="hint" data-location-map-status role="status" tabindex="-1"><?= te('Choose a location on the map.') ?></p>
        <p class="field-feedback" data-location-map-error role="alert" <?= $coordinateError ? '' : 'hidden' ?>><?= $coordinateError ? te('Choose a location on the map before saving.') : '' ?></p>
        <div class="ops-location-map" data-location-map role="region" aria-label="<?= te('Parking map') ?>" hidden></div>
      </section>
      <div class="ops-location-actions">
        <section class="profile-photo-editor ops-location-photo" data-photo-drop aria-labelledby="location-photo-heading">
          <div class="profile-avatar-frame">
            <img class="profile-avatar" data-photo-preview alt="<?= te('Parking location photo') ?>"
              <?php if ($photo !== null): ?>src="<?= e($photo) ?>"<?php else: ?>hidden<?php endif; ?>>
            <span class="profile-avatar-initial" data-photo-initial aria-hidden="true" <?= $photo !== null ? 'hidden' : '' ?>>P</span>
          </div>
          <div class="profile-photo-content">
            <div>
              <h2 id="location-photo-heading"><?= te('Parking location photo') ?></h2>
              <p class="profile-photo-hint" id="location-photo-hint"><?= te('JPG, PNG or WebP, up to 2 MB.') ?></p>
            </div>
            <div class="profile-photo-controls">
              <input class="validation-sr-only" id="location-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"
                aria-describedby="location-photo-hint location-photo-feedback">
              <label for="location-photo" class="btn btn-secondary profile-photo-action"><?= te($photo === null ? 'Choose photo' : 'Change photo') ?></label>
            </div>
            <p class="profile-photo-filename" data-photo-filename role="status"></p>
            <p class="field-feedback" id="location-photo-feedback" aria-live="polite" aria-atomic="true"></p>
          </div>
        </section>
        <div class="ops-location-submit">
          <a class="btn btn-secondary" href="admin/parking-locations.php"><?= te('Cancel') ?></a>
          <button type="submit"><?= te($editing ? 'Save changes' : 'Add location') ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>
</div>
<script src="assets/js/map-theme.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/map-theme.js') ?>" defer></script>
<script src="assets/js/add-parking-location.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/add-parking-location.js') ?>" defer></script>
<?php foot(); ?>
