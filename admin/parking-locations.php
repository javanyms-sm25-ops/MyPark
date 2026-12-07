<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/dashboard-data.php';

header('Cache-Control: private, no-store');
$actor = ops_parking_location_actor();
$page = 'admin/parking-locations.php';
$canDelete = $actor['role'] === 'superadmin';
$lots = active_parking_locations();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$bulkDelete = $isPost && ($_POST['action'] ?? '') === 'delete_lots';
if ($isPost) check_csrf($bulkDelete ? ['ids'] : []);
$id = filter_var($isPost ? ($_POST['id'] ?? null) : ($_GET['delete'] ?? null), FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
$selected = array_column($lots, null, 'id')[$id] ?? null;
$confirming = false;
$errorMessage = '';
if ($isPost || isset($_GET['delete'])) {
    try {
        if ($isPost && !$bulkDelete && ($_POST['action'] ?? '') !== 'delete_lot') {
            throw new RuntimeException('Unknown operation.', 400);
        }
        if (!$canDelete) throw new RuntimeException('Only Super Admin can delete parking locations.', 403);
        if (!$bulkDelete && !$selected) throw new RuntimeException('Parking location unavailable.', 404);
        $confirming = !$bulkDelete;
        if ($isPost) {
            flash(ops_mutate($actor, $_POST));
            header('Location: parking-locations.php', true, 303);
            exit;
        }
    } catch (RuntimeException $error) {
        http_response_code($error->getCode() ?: 500);
        $errorMessage = $error->getMessage();
    }
}

$deletePrompt = 'Delete {location}? It will be removed from the map and booking options. Past records will remain available.';
$bulkDeletePrompt = 'Delete {count} selected parking locations? They will be removed from the map and booking options. Past records will remain available.';
head('Parking locations');
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<div class="operations-page">
  <?php if ($errorMessage !== '' && !$confirming): ?><p class="error" role="alert"><?= te($errorMessage) ?></p><?php endif; ?>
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
        <?php if ($canDelete && $lots): ?>
          <button class="btn btn-secondary ops-location-delete-trigger" type="button" aria-haspopup="dialog" aria-controls="location-delete"
                  data-delete-selected-locations data-count-label="<?= te('{count} locations selected') ?>" disabled>
            <?= te('Delete selected') ?><span class="ops-count" data-location-selection-count aria-live="polite" hidden></span>
          </button>
        <?php endif; ?>
        <a class="btn" href="admin/add-parking-location.php"><?= te('Add parking location') ?></a>
      </div>
    </div>
    <?php
    $states = array_unique(array_filter(array_column($lots, 'state'),
        static fn(?string $state): bool => $state !== null && trim($state) !== ''));
    natcasesort($states);
    $selectable = $canDelete && $lots;
    $view = ajax_table_view('parking-locations', $lots, ($selectable ? ['selection' => 'Select all locations on this page'] : []) + [
        'name' => 'Name', 'city' => 'City', 'state' => 'State', 'address' => 'Address', 'capacity' => 'Total spaces',
        'zone' => 'Location zone', 'oku_capacity' => 'OKU bays', 'actions' => 'Actions',
    ], [
        'filter' => ['label' => 'State', 'field' => 'state', 'choices' => ['' => 'All states'] + array_combine($states, $states)],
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
        'unsortable' => ['selection'],
    ]);
    ajax_table_begin($view);
    ?>
    <p class="ops-mobile-table-hint"><?= te('Swipe the table to see more columns.') ?></p>
    <div class="ops-table-scroll" tabindex="0" role="region" aria-labelledby="location-list-heading">
      <table class="ops-table">
        <?php ajax_table_head($view, ['selection' => static function () use ($view): void { ?>
          <input type="checkbox" data-select-location-page aria-label="<?= te('Select all locations on this page') ?>"<?= !$view['rows'] ? ' disabled' : '' ?>>
        <?php }]); ?>
        <tbody>
          <?php foreach ($view['rows'] as $lot):
              $photo = parking_location_photo_src($lot);
              $bays = parking_bay_counts($lot, []);
          ?>
            <tr>
              <?php if ($selectable): ?>
                <td data-column="selection"><input type="checkbox" value="<?= e($lot['id']) ?>" data-select-location
                    aria-label="<?= te('Select {location}', ['location' => $lot['name']]) ?>"></td>
              <?php endif; ?>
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
                  <a class="ops-button" href="admin/add-parking-location.php?edit=<?= e($lot['id']) ?>"><?= te('Edit') ?></a>
                  <?php if ($canDelete): ?>
                    <button class="ops-button ops-location-delete-trigger" type="button" aria-haspopup="dialog"
                            data-delete-location="<?= e($lot['id']) ?>"
                            data-delete-prompt="<?= te($deletePrompt, ['location' => $lot['name']]) ?>"><?= te('Delete') ?></button>
                  <?php endif; ?>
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
<?php if ($canDelete && $lots): ?>
  <dialog class="confirmation-dialog" id="location-delete" data-destructive data-bulk-delete-prompt="<?= te($bulkDeletePrompt) ?>"
          aria-labelledby="location-delete-heading" aria-describedby="location-delete-message"
          <?= $confirming ? 'data-reopen' : '' ?>>
    <h2 id="location-delete-heading" data-single-label="<?= te('Delete parking location') ?>"
        data-bulk-label="<?= te('Delete selected locations') ?>"><?= te('Delete parking location') ?></h2>
    <p id="location-delete-message" class="confirmation-dialog__message"><?= $confirming ? te($deletePrompt, ['location' => $selected['name']]) : '' ?></p>
    <?php if ($confirming && $errorMessage !== ''): ?>
      <p class="error" role="alert" data-location-delete-error><?= te($errorMessage) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= e($page) ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="delete_lot">
      <input type="hidden" name="id" value="<?= $confirming ? e($id) : '' ?>">
      <div data-location-delete-ids hidden></div>
      <div class="confirmation-dialog__actions">
        <button class="btn btn-secondary" type="button" data-location-delete-cancel autofocus><?= te('Cancel') ?></button>
        <button class="btn confirmation-dialog__confirm" type="submit" data-single-label="<?= te('Delete location') ?>"
                data-bulk-label="<?= te('Delete selected') ?>"><?= te('Delete location') ?></button>
      </div>
    </form>
  </dialog>
<?php endif; ?>
<script src="assets/js/add-parking-location.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/add-parking-location.js') ?>" defer></script>
<?php foot(); ?>
