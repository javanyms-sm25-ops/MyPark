<?php
$selectedVehicleId = $vehicleState['selected_id'];
$selectedVehicle = $vehicleState['vehicles'][$selectedVehicleId ?? ''] ?? null;
?>
<div class="selected-vehicle-notice" id="vehicle-selection-notice" hidden>
  <span aria-hidden="true">✓</span>
  <p id="vehicle-selection-status" role="status" aria-live="polite"></p>
  <button type="button" data-dismiss-vehicle-notice aria-label="<?= te('Close') ?>">×</button>
</div>
<section class="card selected-vehicle" id="selected-vehicle" aria-labelledby="selected-vehicle-title">
  <div class="selected-vehicle__summary">
    <span class="dashboard-card-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" focusable="false">
        <path d="M5 17v2m14-2v2M4 11l1.5-4A2 2 0 0 1 7.4 5h9.2a2 2 0 0 1 1.9 2l1.5 4M7 14h.01M17 14h.01"/>
        <rect x="3" y="10" width="18" height="7" rx="2"/>
      </svg>
    </span>
    <div class="selected-vehicle__identity">
      <h2 id="selected-vehicle-title"><?= te('Selected vehicle') ?></h2>
      <?php if ($selectedVehicle): ?>
        <div class="selected-vehicle__current"><strong class="selected-vehicle__plate" id="selected-vehicle-plate"><?= e($selectedVehicle['plate']) ?></strong><span class="selected-vehicle__active"><?= te('Active') ?></span></div>
        <span class="muted" id="selected-vehicle-name"<?= $selectedVehicle['name'] === '' ? ' hidden' : '' ?>><?= e($selectedVehicle['name']) ?></span>
      <?php else: ?>
        <p class="muted"><?= te('Add your vehicle to start parking') ?></p>
      <?php endif; ?>
    <?php if ($vehicleState['vehicles']): ?>
      <form method="post" action="pages/parking/dashboard.php#selected-vehicle" id="vehicle-selection-form" data-endpoint="api/vehicles.php">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="select_vehicle">
        <label for="parking-vehicle-selector"><?= te('Switch vehicle') ?></label>
        <div class="selected-vehicle__picker">
          <select id="parking-vehicle-selector" name="vehicle_id" data-vehicle-select data-select-search="off" data-trigger-label="<?= te('Switch vehicle') ?>" data-default-label="<?= te('Default') ?>" required>
            <?php foreach ($vehicleState['vehicles'] as $id => $vehicle): ?>
              <option value="<?= e($id) ?>" data-plate="<?= e($vehicle['plate']) ?>" data-name="<?= e($vehicle['name']) ?>" data-vehicle-name="<?= e($vehicle['name']) ?>"<?= (string)$id === $vehicleState['default_id'] ? ' data-default-vehicle' : '' ?><?= (string)$id === $selectedVehicleId ? ' selected' : '' ?>>
                <?= e($vehicle['plate']) ?><?= $vehicle['name'] !== '' ? ' · ' . e($vehicle['name']) : '' ?><?= (string)$id === $vehicleState['default_id'] ? ' (' . te('Default') . ')' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="ghost" data-save-selection><?= te('Use vehicle') ?></button>
        </div>
      </form>
    <?php endif; ?>
    </div>
  </div>
  <div class="selected-vehicle__controls">
    <p class="selected-vehicle__quick-label"><?= te('Quick actions') ?></p>
    <div class="parking-actions">
      <a class="btn" href="pages/account/profile.php?from=parking&amp;vehicle_edit=new#vehicle-editor">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 4v16M4 12h16"/></svg>
        <?= te($selectedVehicle ? 'Add vehicle' : 'Add your vehicle to start parking') ?>
      </a>
      <a class="btn btn-secondary vehicle-secondary-link" href="pages/account/profile.php#my-vehicles">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
          <path d="m9 3-.5 2.4-2 .9-2.1-1.2-2 3.4 1.8 1.6v2.3l-1.8 1.6 2 3.5 2.2-1.2 1.9 1 .5 2.7h4l.5-2.7 1.9-1 2.2 1.2 2-3.5-1.8-1.6v-2.3l1.8-1.6-2-3.4-2.1 1.2-2-.9L13 3Z"/><circle cx="11" cy="11.5" r="3"/>
        </svg>
        <?= te('Manage vehicles') ?>
      </a>
    </div>
  </div>
  <div class="selected-vehicle__art" aria-hidden="true">
    <img src="assets/images/vehicle-sedan.png?v=<?= filemtime(__DIR__ . '/../assets/images/vehicle-sedan.png') ?>" alt="" width="1728" height="896" decoding="async">
  </div>
  <p class="selected-vehicle__feedback booking-error" id="vehicle-selection-error" role="alert"<?= !$vehicleSelectionError ? ' hidden' : '' ?>><?= te($vehicleSelectionError) ?></p>
</section>
<link rel="stylesheet" href="assets/css/vehicle-select.css?v=<?= filemtime(__DIR__ . '/../assets/css/vehicle-select.css') ?>">
<link rel="stylesheet" href="assets/css/vehicle-selector.css?v=<?= filemtime(__DIR__ . '/../assets/css/vehicle-selector.css') ?>">
<script src="assets/js/vehicle-select.js?v=<?= filemtime(__DIR__ . '/../assets/js/vehicle-select.js') ?>" defer></script>
<script src="assets/js/vehicles.js?v=<?= filemtime(__DIR__ . '/../assets/js/vehicles.js') ?>" defer></script>
