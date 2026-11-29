<?php
$selectedLot = array_column($lots, null, 'id')[$draft['lot_id']] ?? null;
$draftHours = parking_duration_hours($draft['hours']);
$durations = ['0.5' => '30 minutes', '1' => '1 hour', '2' => '2 hours', '3' => '3 hours', '4' => '4 hours', '24' => '1 day', 'custom' => 'Custom'];
$durationChoice = isset($durations[(string)$draftHours]) ? (string)$draftHours : 'custom';
$manualVehicle = !$customer;
$bookingContext = parking_resume_fields($draft);
$manageVehiclesUrl = 'profile.php?' . http_build_query(['from' => 'booking'] + $bookingContext) . '#my-vehicles';
$okuProfileUrl = 'oku-verification.php?' . http_build_query(['from' => 'booking'] + $bookingContext);
?>
<section class="card" id="bookingPanel" aria-labelledby="parking-heading">
  <p><a class="btn btn-secondary" href="dashboard.php#locations"><?= te('Back to parking locations') ?></a></p>
  <h1 id="parking-heading" tabindex="-1"><?= te('Parking details') ?></h1>
  <p><?= te('Choose a location, vehicle and duration. Your parking time starts when you confirm.') ?></p>
  <ol class="booking-steps">
    <li><b>1</b> <?= te('Choose a location') ?></li>
    <li<?= !$review ? ' aria-current="step"' : '' ?>><b>2</b> <?= te('Choose a vehicle and duration') ?></li>
    <li<?= $review ? ' aria-current="step"' : '' ?>><b>3</b> <?= te('Review and start parking') ?></li>
  </ol>
  <?php if ($topupCredited && !$review): ?>
    <div class="booking-wallet-notice">
      <p role="status"><?= te('Your top-up is in your wallet.') ?></p>
      <?php if ($topupReceiptUrl): ?>
        <a class="btn btn-secondary" href="<?= e($topupReceiptUrl) ?>"><?= te('View top-up receipt') ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <p id="bookingError" class="booking-error" role="alert" tabindex="-1" <?= !$bookingError && !$errors ? 'hidden' : '' ?>>
    <?= te($bookingError ?: ($errors ? 'Check the highlighted booking details.' : '')) ?>
    <?php if ($bookingError === PARKING_WALLET_INSUFFICIENT): ?><a href="wallet.php"><?= te('Top up wallet') ?></a><?php endif; ?>
  </p>
  <form method="post" action="parking-details.php" id="bookForm" novalidate<?= $review ? ' inert' : '' ?>
    data-hourly-cents="<?= e(PARKING_HOURLY_CENTS) ?>" data-daily-cents="<?= e(PARKING_DAILY_CENTS) ?>">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="review_parking">
    <label for="lot_id"><?= te('Location') ?></label>
    <select name="lot_id" id="lot_id" aria-describedby="bookingLocationError" <?= isset($errors['location']) ? 'aria-invalid="true"' : '' ?> required>
      <option value=""><?= te('Select a location') ?></option>
      <?php foreach ($lots as $lot): ?>
        <option value="<?= e($lot['id']) ?>" <?= $draft['lot_id'] === (string)$lot['id'] ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="booking-error" id="bookingLocationError" <?= !isset($errors['location']) ? 'hidden' : '' ?>><?= te($errors['location'] ?? '') ?></p>

    <?php if ($customer): ?>
      <label for="bay_type"><?= te('Parking bay type') ?></label>
      <select id="bay_type" name="bay_type" aria-describedby="bookingBayError<?= oku_is_approved($userId) ? '' : ' booking-oku-help' ?>"
        <?= isset($errors['bay_type']) ? 'aria-invalid="true"' : '' ?>>
        <?php foreach (PARKING_BAY_TYPES as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= ($draft['bay_type'] ?? 'regular') === $key ? 'selected' : '' ?>><?= te($label) ?><?= $key === 'oku' ? ' · ' . te('Free') : '' ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
    <p class="booking-error" id="bookingBayError" <?= !isset($errors['bay_type']) ? 'hidden' : '' ?>><?= te($errors['bay_type'] ?? '') ?></p>
    <?php if ($customer && !oku_is_approved($userId)): ?>
      <p class="hint" id="booking-oku-help"><a href="<?= e($okuProfileUrl) ?>"><?= te('OKU Parking Verification') ?></a> · <?= te('Approval is required to book OKU parking.') ?></p>
    <?php endif; ?>

    <div class="vehicle-toolbar">
      <label id="bookingVehicleLabel" for="<?= $customer ? 'savedVehicle' : 'plate' ?>"><?= te($customer ? 'Vehicle' : 'Vehicle plate') ?></label>
      <?php if ($customer): ?>
        <a class="btn btn-secondary" id="manageBookingVehicles" href="<?= e($manageVehiclesUrl) ?>"><?= te('Add vehicle') ?></a>
      <?php endif; ?>
    </div>
    <?php if ($customer): ?>
      <select id="savedVehicle" name="vehicle_id" aria-describedby="bookingVehicleError" <?= isset($errors['vehicle']) ? 'aria-invalid="true"' : '' ?> required>
        <option value=""><?= te('Select a saved vehicle') ?></option>
        <?php foreach ($vehicles as $vehicleId => $vehicle): ?>
          <option value="<?= e($vehicleId) ?>" <?= (string)$vehicleId === $draft['vehicle_id'] ? 'selected' : '' ?>>
            <?= e($vehicle['plate']) ?><?= $vehicle['name'] !== '' ? ' · ' . e($vehicle['name']) : '' ?><?= (string)$vehicleId === $defaultVehicle ? ' (' . te('Default') . ')' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="button" class="ghost booking-vehicle-trigger" id="chooseBookingVehicle"
              aria-haspopup="dialog" aria-controls="chooseVehicleDialog"
              aria-labelledby="bookingVehicleLabel bookingVehicleValue" aria-describedby="bookingVehicleError" hidden>
        <span id="bookingVehicleValue"><?= te('Select a saved vehicle') ?></span><span aria-hidden="true">›</span>
      </button>
    <?php else: ?>
      <input type="hidden" name="vehicle_id" value="manual">
    <?php endif; ?>
    <p class="booking-error" id="bookingVehicleError" <?= !isset($errors['vehicle']) ? 'hidden' : '' ?>><?= te($errors['vehicle'] ?? '') ?></p>
    <?php if ($customer && !$vehicles): ?>
      <p class="hint"><a class="btn btn-secondary" href="<?= e($manageVehiclesUrl) ?>"><?= te('Add your vehicle to start parking') ?></a></p>
    <?php endif; ?>
    <fieldset id="manualVehicle" class="manual-vehicle" <?= !$manualVehicle ? 'hidden disabled' : '' ?>>
      <?php if ($vehicles): ?><label for="plate"><?= te('Vehicle plate') ?></label><?php endif; ?>
      <input name="plate" id="plate" value="<?= e($draft['plate']) ?>" placeholder="SAB 1234" maxlength="10" autocapitalize="characters"
        aria-describedby="bookingPlateError bookingVehicleError" <?= isset($errors['plate']) ? 'aria-invalid="true"' : '' ?> required>
      <p class="booking-error" id="bookingPlateError" <?= !isset($errors['plate']) ? 'hidden' : '' ?>><?= te($errors['plate'] ?? '') ?></p>
      <?php if ($customer): ?>
        <label class="vehicle-save-option"><input type="checkbox" name="save_vehicle" value="1" <?= $manualVehicle && $draft['save_vehicle'] ? 'checked' : '' ?>> <?= te('Save this vehicle to my account') ?></label>
      <?php endif; ?>
    </fieldset>

    <fieldset class="duration-picker" id="durationPicker" hidden>
      <legend><?= te('Parking duration') ?></legend>
      <div class="duration-options">
        <?php foreach ($durations as $value => $label): ?>
          <label class="duration-option">
            <input type="radio" name="duration_choice" value="<?= e($value) ?>" <?= $durationChoice === (string)$value ? 'checked' : '' ?> aria-controls="customDuration"><span><?= te($label) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="duration-custom" id="customDuration">
      <label for="hours"><?= te('Duration (hours)') ?></label>
      <input type="number" name="hours" id="hours" min="0.5" max="24" step="any" value="<?= e($draft['hours']) ?>" aria-describedby="durationHint bookingHoursError" <?= isset($errors['hours']) ? 'aria-invalid="true"' : '' ?> required>
      <small id="durationHint"><?= te(PARKING_DURATION_HINT) ?></small>
    </div>
    <p class="booking-error" id="bookingHoursError" <?= !isset($errors['hours']) ? 'hidden' : '' ?>><?= te($errors['hours'] ?? '') ?></p>
    <p class="hint"><?= e(parking_price_label()) ?></p>
    <p><?= te('Estimated fee') ?>: <b id="fee" aria-live="polite"><?php
      if ($selectedLot === null) {
          echo te('Select a location to calculate the fee');
      } elseif ($draftHours === false) {
          echo te('Enter a valid duration to calculate the fee');
      } else {
          echo 'RM ' . e(number_format(parking_fee($draftHours, $draft['bay_type'] ?? 'regular'), 2));
      }
    ?></b></p>
    <button type="submit"<?= $review ? ' disabled' : '' ?>><?= te('Submit') ?></button>
  </form>

  <?php if ($customer): ?>
    <dialog class="parking-vehicle-dialog booking-vehicle-sheet" id="chooseVehicleDialog"
            aria-labelledby="chooseVehicleTitle" aria-describedby="chooseVehicleHelp"
            data-preference-key="mypark:prompt-for-vehicle:<?= e($userId) ?>"
            <?= $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['step']) && $requestedVehicle === '' && !$bookingError ? 'data-auto-prompt' : '' ?>>
      <div class="booking-vehicle-sheet__heading">
        <h2 id="chooseVehicleTitle"><?= te('Select your vehicle') ?></h2>
        <button type="button" class="ghost booking-vehicle-sheet__close" data-close-picker aria-label="<?= te('Close') ?>">×</button>
      </div>
      <p class="booking-vehicle-sheet__help" id="chooseVehicleHelp"><?= te('Choose the vehicle you parked at this location.') ?></p>
      <?php if ($vehicles): ?>
        <ul class="booking-vehicle-choices">
          <?php foreach ($vehicles as $vehicleId => $saved): ?>
            <li><button type="button" class="ghost booking-vehicle-choice"
                        data-select-vehicle="<?= e($vehicleId) ?>"
                        aria-pressed="<?= (string)$vehicleId === $draft['vehicle_id'] ? 'true' : 'false' ?>">
              <span><strong><?= e($saved['plate']) ?></strong><?php if ($saved['name'] !== ''): ?><small><?= e($saved['name']) ?></small><?php endif; ?></span>
              <span aria-hidden="true">›</span>
            </button></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p><?= te('Add your vehicle to start parking') ?></p>
      <?php endif; ?>
      <label class="booking-vehicle-preference">
        <?= te('Always prompt me to choose a vehicle') ?>
        <input type="checkbox" role="switch" data-prompt-for-vehicle checked>
      </label>
      <button type="button" class="booking-vehicle-add" data-add-from-picker><span aria-hidden="true">+</span> <?= te('Add vehicle') ?></button>
    </dialog>
    <dialog class="parking-vehicle-dialog" id="bookingVehicleDialog" aria-labelledby="bookingVehicleDialogTitle" <?= $addVehicleError ? 'data-reopen' : '' ?>>
      <h2 id="bookingVehicleDialogTitle"><?= te('Add vehicle') ?></h2>
      <form method="post" action="parking-details.php" id="addBookingVehicleForm">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="add_booking_vehicle">
        <input type="hidden" name="lot_id" value="<?= e($bookingContext['lot_id'] ?? '') ?>">
        <input type="hidden" name="hours" value="<?= e($bookingContext['hours'] ?? '') ?>">
        <input type="hidden" name="bay_type" value="<?= e($bookingContext['bay_type'] ?? '') ?>">
        <?php if ($addVehicleError): ?><p class="booking-error" role="alert"><?= te($addVehicleError) ?></p><?php endif; ?>
        <label for="booking-new-plate"><?= te('Vehicle plate') ?></label>
        <input id="booking-new-plate" name="plate" value="<?= e($addVehicleError ? ($_POST['plate'] ?? '') : '') ?>" placeholder="SAB 1234" maxlength="20" required>
        <label for="booking-new-name"><?= te('Vehicle name (optional)') ?></label>
        <input id="booking-new-name" name="vehicle_name" value="<?= e($addVehicleError ? ($_POST['vehicle_name'] ?? '') : '') ?>" maxlength="40">
        <div class="parking-actions">
          <button type="submit"><?= te('Add vehicle') ?></button>
          <button type="button" class="ghost" data-close-vehicle-dialog><?= te('Cancel') ?></button>
        </div>
        <a class="btn btn-secondary vehicle-secondary-link" id="manageVehiclesInProfile" href="<?= e($manageVehiclesUrl) ?>"><?= te('Manage vehicles in Profile') ?></a>
      </form>
    </dialog>
    <?php if ($addVehicleError): ?><noscript><p class="booking-error" role="alert"><?= te($addVehicleError) ?></p></noscript><?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($review):
    $walletBalance = demo_wallet()['balance'];
    $shortfall = parking_wallet_shortfall($review['fee'], $walletBalance);
    $canPay = $shortfall === 0;
?>
  <dialog class="parking-review-dialog" id="parkingReview" aria-labelledby="parking-review-heading" open>
    <h2 id="parking-review-heading" tabindex="-1"><?= te('Review your parking session') ?></h2>
    <p><?= te($review['fee'] > 0
      ? 'The parking fee is deducted from your MyPark wallet when you confirm. The times below are estimates in Malaysia time.'
      : 'OKU parking is free. The times below are estimates in Malaysia time.') ?></p>
    <p class="hint"><?= te(PARKING_CANCELLATION_POLICY) ?></p>
    <?php if ($topupCredited): ?>
      <div class="booking-wallet-notice">
        <p role="status"><?= te('Your top-up is in your wallet.') ?></p>
        <?php if ($topupReceiptUrl): ?>
          <a class="btn btn-secondary" href="<?= e($topupReceiptUrl) ?>"><?= te('View top-up receipt') ?></a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if (!$canPay): ?>
      <div class="booking-wallet-notice booking-wallet-notice--shortfall">
        <strong><?= te('You need RM {amount} more', ['amount' => number_format($shortfall / 100, 2)]) ?></strong>
        <p><?= te('After topping up, you’ll return here to review your parking details.') ?></p>
      </div>
    <?php endif; ?>
    <dl class="parking-summary">
      <div><dt><?= te('Location') ?></dt><dd><?= e($review['lot']['name']) ?> · <?= e($review['lot']['city']) ?></dd></div>
      <div><dt><?= te('Parking bay type') ?></dt><dd><?= te(PARKING_BAY_TYPES[$review['bay_type']]) ?></dd></div>
      <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($review['plate']) ?></dd></div>
      <div><dt><?= te('Duration') ?></dt><dd><?= e(parking_duration_label($review['hours'])) ?></dd></div>
      <div><dt><?= te('Estimated start') ?></dt><dd><?= e(date('d M Y, H:i', $review['reviewed_at'])) ?> MYT</dd></div>
      <div><dt><?= te('Estimated end') ?></dt><dd><?= e(date('d M Y, H:i', $review['reviewed_at'] + (int)($review['hours'] * 3600))) ?> MYT</dd></div>
      <div><dt><?= te('Fee') ?></dt><dd><strong>RM <?= e(number_format($review['fee'], 2)) ?></strong></dd></div>
      <div><dt><?= te('Wallet balance') ?></dt><dd>RM <?= e(number_format($walletBalance, 2)) ?></dd></div>
    </dl>
    <?php if ($review['save_vehicle']): ?><p class="hint"><?= te('This vehicle will also be saved to your account when you start parking.') ?></p><?php endif; ?>
    <div class="parking-actions">
      <form method="post" action="parking-details.php" id="editParkingForm">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="edit_parking">
        <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
        <button class="ghost"><?= te('Edit details') ?></button>
      </form>
      <?php if ($canPay): ?>
        <form method="post" action="parking-details.php" id="startParkingForm">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="start_parking">
          <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
          <input type="hidden" name="payment_method" value="wallet">
          <button><?= te($review['fee'] > 0 ? 'Pay and start parking' : 'Start parking now') ?></button>
        </form>
      <?php else: ?>
        <form method="post" action="parking-details.php" id="parkingTopupForm">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="top_up_parking">
          <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
          <button><?= te('Top up wallet') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </dialog>
<?php endif; ?>
<script src="assets/js/parking-booking.js" defer></script>
