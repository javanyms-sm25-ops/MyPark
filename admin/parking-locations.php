<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/dashboard-data.php';

header('Cache-Control: private, no-store');
$actor = ops_parking_location_actor();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit(te('Unknown operation.'));
}
$lots = active_parking_locations();
head('Parking locations');
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<div class="operations-page">
  <section class="ops-panel ops-location-list" id="location-list" aria-labelledby="location-list-heading">
    <div class="ops-panel-heading">
      <div class="ops-location-list-title">
        <span class="ops-location-list-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">
            <path d="M19 10c0 5-7 10-7 10s-7-5-7-10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.25"/>
          </svg>
        </span>
        <div>
          <h1 id="location-list-heading"><?= te('Parking locations') ?></h1>
          <span class="ops-location-list-total"><?= te('{count} records', ['count' => count($lots)]) ?></span>
        </div>
      </div>
      <div class="ops-row-actions">
        <a class="btn" href="admin/add-parking-location.php"><?= te('Add parking location') ?></a>
      </div>
    </div>
    <?php
    $states = array_unique(array_filter(array_column($lots, 'state'),
        static fn(?string $state): bool => $state !== null && trim($state) !== ''));
    natcasesort($states);
    $view = ajax_table_view('parking-locations', $lots, [
        'name' => 'Name', 'city' => 'City', 'state' => 'State', 'address' => 'Address', 'capacity' => 'Total spaces',
        'zone' => 'Location zone', 'oku_capacity' => 'OKU bays', 'actions' => 'Actions',
    ], [
        'filter' => ['label' => 'State', 'field' => 'state', 'choices' => ['' => 'All states'] + array_combine($states, $states), 'select_search' => false],
        'values' => static function (array $lot): array {
            $bays = parking_bay_counts($lot, []);
            return array_replace($lot, [
                'capacity' => parking_lot_capacity($lot),
                'zone' => t(PARKING_BAY_TYPES[parking_lot_zone($lot)]),
                'oku_capacity' => $bays['oku']['capacity'],
            ]);
        },
        'search_label' => 'Search parking locations',
        'empty' => $lots ? 'No matching parking locations.' : 'No parking locations yet.',
        'numeric' => ['capacity', 'oku_capacity'],
    ]);
    ajax_table_begin($view);
    ?>
    <p class="ops-mobile-table-hint"><?= te('Swipe the table to see more columns.') ?></p>
    <div class="ops-table-scroll" tabindex="0" role="region" aria-labelledby="location-list-heading">
      <table class="ops-table">
        <?php ajax_table_head($view); ?>
        <tbody>
          <?php foreach ($view['rows'] as $lot):
              $photo = parking_location_photo_src($lot);
              $bays = parking_bay_counts($lot, []);
          ?>
            <tr>
              <th scope="row" data-column="name">
                <div class="ops-location-identity">
                  <?php if ($photo !== null): ?>
                    <button type="button" class="ops-location-thumb" data-preview-location-photo="<?= e($lot['name']) ?>"
                            aria-haspopup="dialog" aria-controls="location-photo-preview"
                            aria-label="<?= te('Enlarge photo of {location}', ['location' => $lot['name']]) ?>">
                      <img src="<?= e($photo) ?>" alt="" loading="lazy" decoding="async">
                    </button>
                  <?php else: ?>
                    <span class="ops-location-thumb" role="img" aria-label="<?= te('No photo') ?>">—</span>
                  <?php endif; ?>
                  <span><?= e($lot['name']) ?></span>
                </div>
              </th>
              <td data-column="city"><?= e(trim((string)($lot['city'] ?? '')) ?: '—') ?></td>
              <td data-column="state"><?= e(trim((string)($lot['state'] ?? '')) ?: '—') ?></td>
              <td data-column="address"><?= e(trim((string)($lot['address'] ?? '')) ?: '—') ?></td>
              <td data-column="capacity" class="ajax-table-number"><?= e(parking_lot_capacity($lot) ?? '—') ?></td>
              <td data-column="zone"><span class="ops-location-zone"><?= te(PARKING_BAY_TYPES[parking_lot_zone($lot)]) ?></span></td>
              <td data-column="oku_capacity" class="ajax-table-number"><?= e($bays['oku']['capacity'] ?? '—') ?></td>
              <td data-column="actions">
                <div class="ops-row-actions">
                  <a class="ops-button ops-location-edit" href="admin/add-parking-location.php?edit=<?= e($lot['id']) ?>"
                     aria-label="<?= te('Edit') ?> · <?= e($lot['name']) ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                      <path d="m4 16 12-12a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Zm10-10 3 3"/>
                    </svg>
                    <?= te('Edit') ?>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php ajax_table_empty($view); ?>
        </tbody>
      </table>
    </div>
    <?php ajax_table_end($view); ?>
  </section>
</div>
<?php if ($lots): ?>
  <dialog class="ops-dialog ops-location-preview" id="location-photo-preview" aria-labelledby="location-photo-preview-heading">
    <div class="ops-location-preview-heading">
      <h2 id="location-photo-preview-heading"></h2>
      <form method="dialog">
        <button type="submit" class="btn btn-secondary" autofocus><?= te('Close') ?></button>
      </form>
    </div>
  </dialog>
<?php endif; ?>
<script src="assets/js/add-parking-location.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/add-parking-location.js') ?>" defer></script>
<?php foot(); ?>
