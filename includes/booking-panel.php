<?php
require_once __DIR__ . '/parking-space-view.php';
require_once __DIR__ . '/parking-location-photo.php';
$selectedLot = array_column($lots, null, 'id')[$draft['lot_id']] ?? null;
$numberedLot = $selectedLot !== null && parking_spaces_layout($selectedLot) !== null;
$draftHours = parking_duration_hours($draft['hours']);
$quoteStart = time();
$scheduleLimit = parking_scheduled_start_limit($quoteStart);
$scheduling = ($draft['start_mode'] ?? '') === 'scheduled';
$period = null;
if ($numberedLot) {
    try {
        $period = parking_reservation_period($draft, $quoteStart);
    } catch (InvalidArgumentException | RuntimeException) {
        // Invalid draft fields remain available for correction.
    }
}
$quoteHolidays = operational_holidays(mypark_database(), date('Y-m-d', $quoteStart), date('Y-m-d', $scheduleLimit + 86400));
$holidayDays = array_map(static fn($day) => strtotime($day), array_keys($quoteHolidays));
$durations = ['0.5' => '30 minutes', '1' => '1 hour', '2' => '2 hours', '3' => '3 hours', '4' => '4 hours', '24' => '1 day', 'custom' => 'Custom'];
$durationChoice = isset($durations[(string)$draftHours]) ? (string)$draftHours : 'custom';
$manualVehicle = !$customer;
$bookingContext = parking_resume_fields($draft);
$manageVehiclesUrl = 'pages/account/profile.php?' . http_build_query(['from' => 'booking'] + $bookingContext) . '#my-vehicles';
$okuProfileUrl = 'pages/account/oku-verification.php?' . http_build_query(['from' => 'booking'] + $bookingContext);
$selectedBayStatus = '';
$selectedBayOpen = false;
$paidZone = $selectedLot === null ? 'regular' : parking_lot_zone($selectedLot);
$okuSelected = $customer && ($draft['bay_type'] ?? '') === 'oku';
$canChooseOku = $customer && ($okuSelected || oku_is_approved($userId));
$selectedBayType = $okuSelected ? 'oku' : $paidZone;
$passTerms = $customer ? array_filter(parking_pass_member_terms($userId),
    static fn(array $pass): bool => $pass['ends_at'] > $quoteStart && $pass['starts_at'] <= $scheduleLimit + 86400) : [];
$passWindowsByLot = [];
foreach ($passTerms ? $lots : [] as $lot) {
    foreach ($vehicles as $vehicleId => $vehicle) {
        $windows = parking_pass_vehicle_windows($passTerms, $vehicle['plate'], $lot['id'], parking_lot_zone($lot));
        if ($windows) {
            $passWindowsByLot[$lot['id']][$vehicleId] = array_map(static fn(array $window): array => [
                $window['start'], $window['term_end'], $window['ends_at'],
            ], $windows);
        }
    }
}
if ($preferPassVehicle && $selectedLot !== null && !$okuSelected && !$scheduling && $draftHours !== false) {
    $windowsByVehicle = $passWindowsByLot[$selectedLot['id']] ?? [];
    $defaultFirst = array_intersect_key($windowsByVehicle, [$draft['vehicle_id'] => true]) + $windowsByVehicle;
    foreach ($defaultFirst as $vehicleId => $windows) {
        foreach ($windows as [$start, $termEnd, $coverageEnd]) {
            if ($start > $quoteStart || $termEnd <= $quoteStart) continue;
            if ($quoteStart + (int)($draftHours * 3600) <= $coverageEnd) {
                $draft['vehicle_id'] = (string)$vehicleId;
                break 2;
            }
            break;
        }
    }
}
$selectedVehicle = $vehicles[$draft['vehicle_id']] ?? null;
$summaryPlate = $selectedVehicle['plate'] ?? $draft['plate'];
$summaryLotId = $selectedLot['id'] ?? 0;
$summaryHourly = parking_hourly_cents($selectedBayType, $summaryLotId);
$summaryDaily = parking_daily_cents($selectedBayType, $summaryLotId);
$summaryPhoto = $selectedLot === null ? null : parking_location_map_photo_url($selectedLot);
$summaryEnd = $selectedLot === null || $draftHours === false || ($scheduling && $period === null)
    ? null : ($period['end'] ?? $quoteStart + (int)($draftHours * 3600));
$summaryDuration = $draftHours === false ? '—' : parking_duration_label($draftHours);
$expiresToday = $summaryEnd !== null && date('Y-m-d', $summaryEnd) === date('Y-m-d', $quoteStart);
$expiresLabel = $summaryEnd === null ? '' : t(
    $expiresToday ? 'Expires today, {time}' : 'Expires {time}',
    ['time' => date($expiresToday ? 'H:i' : 'd/m/Y H:i', $summaryEnd)]
);
$draftQuote = $summaryEnd === null ? null : parking_quote(
    $draftHours, $selectedBayType, $period['start'] ?? $quoteStart, $quoteHolidays, $summaryLotId
);
if ($customer && $summaryPlate !== '' && ($draftQuote['fee'] ?? 0) > 0) {
    $draftQuote = parking_apply_member_pass($draftQuote, $userId, $summaryPlate, $summaryLotId, $selectedBayType,
        $period['start'] ?? $quoteStart, $summaryEnd);
}
$passIncludedMessage = 'Covered by your monthly parking pass. Your wallet will be charged RM 0.00.';
$passShortenMessage = 'This session ends after your monthly pass expires. Choose a shorter duration to use your pass.';
$passSwitchMessage = 'Choose the vehicle on your monthly pass to use it at this location.';
$passHint = isset($draftQuote['parking_pass_id']) ? $passIncludedMessage
    : (isset($draftQuote['pass_expires_at']) ? $passShortenMessage : '');
$liveBookingsByLot = parking_live_bookings_by_lot(MyParkData::$records['bookings']);
?>
<section class="card" id="bookingPanel" aria-labelledby="parking-heading">
  <header class="booking-details-header">
    <a class="btn btn-secondary booking-details-back" href="pages/parking/find_parking.php">
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg>
      <?= te('Back to parking locations') ?>
    </a>
    <h1 id="parking-heading" tabindex="-1"><?= te('Parking details') ?></h1>
    <p><?= te('Choose your vehicle and parking duration.') ?>
    <?php if ($numberedLot): ?>
      <a href="<?= e(mypark_page_anchor('parking-space-heading')) ?>"><?= te('View bay map') ?></a>
    <?php endif; ?>
    </p>
  </header>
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
    <?php if ($bookingError === PARKING_WALLET_INSUFFICIENT): ?><a href="pages/payments/wallet.php"><?= te('Top up wallet') ?></a><?php endif; ?>
  </p>
  <form method="post" action="pages/parking/parking-details.php" id="bookForm" data-quote-start="<?= e($quoteStart) ?>"
        data-schedule-limit="<?= e($scheduleLimit) ?>" data-holiday-days="<?= e(json_encode($holidayDays)) ?>" novalidate<?= $review ? ' inert' : '' ?>>
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="review_parking">
    <div class="booking-details-fields">
    <label class="booking-field-heading" for="lot_id"><?= te('Location') ?></label>
    <select name="lot_id" id="lot_id" data-location-select data-select-search="off" aria-describedby="bookingLocationError" <?= isset($errors['location']) ? 'aria-invalid="true"' : '' ?> required>
      <option value=""><?= te('Select a location') ?></option>
      <?php foreach ($lots as $lot):
          $zone = parking_lot_zone($lot);
          $bays = parking_live_bay_counts($lot, $liveBookingsByLot[$lot['id']] ?? []);
          $statuses = array_map(static fn(array $bay): string => match (true) {
              $bay['capacity'] === null => t('Capacity unavailable'),
              $bay['capacity'] === 0 => t('Not offered'),
              $bay['available'] === 0 => t('Full'),
              default => t($bay['available'] === 1 ? '1 bay available' : '{count} bays available', ['count' => $bay['available']]),
          }, $bays);
          $openTypes = array_keys(array_filter($bays, static fn(array $bay): bool => $bay['available'] > 0));
          $selected = $draft['lot_id'] === (string)$lot['id'];
          if ($selected) {
              $selectedBayStatus = $statuses[$selectedBayType];
              $selectedBayOpen = in_array($selectedBayType, $openTypes, true);
          }
      ?>
        <option value="<?= e($lot['id']) ?>" data-bay-status="<?= e(json_encode($statuses, JSON_THROW_ON_ERROR)) ?>"
          data-zone="<?= e($zone) ?>" data-zone-label="<?= te(PARKING_BAY_TYPES[$zone]) ?>" data-open-types="<?= e(implode(' ', $openTypes)) ?>"
          data-photo="<?= e(parking_location_map_photo_url($lot) ?? '') ?>"
          <?php if (!empty($passWindowsByLot[$lot['id']])): ?>
            data-pass-windows="<?= e(json_encode((object)$passWindowsByLot[$lot['id']], JSON_THROW_ON_ERROR)) ?>"
          <?php endif; ?>
          <?= parking_spaces_layout($lot) !== null ? 'data-numbered-bays' : '' ?>
          data-hourly-cents="<?= parking_hourly_cents($zone, $lot['id']) ?>" data-daily-cents="<?= parking_daily_cents($zone, $lot['id']) ?>"
          <?= $selected ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="booking-error" id="bookingLocationError" <?= !isset($errors['location']) ? 'hidden' : '' ?>><?= te($errors['location'] ?? '') ?></p>

    <div class="booking-location-meta">
      <span id="bookingLocationZone" <?= $selectedLot === null ? 'hidden' : '' ?>><?= te(PARKING_BAY_TYPES[$selectedBayType]) ?></span>
      <span id="bookingBayAvailability" role="status" <?= $selectedBayOpen ? 'data-bays-available' : '' ?>
            <?= $selectedBayStatus === '' || $numberedLot ? 'hidden' : '' ?>><?= e($selectedBayStatus) ?></span>
    </div>
    <?php if ($canChooseOku): ?>
      <label class="vehicle-save-option">
        <input id="bay_type" type="checkbox" name="bay_type" value="oku" <?= $okuSelected ? 'checked' : '' ?>
          aria-describedby="bookingBayAvailability bookingBayError" <?= isset($errors['bay_type']) ? 'aria-invalid="true"' : '' ?>>
        <?= te('Use an OKU bay') ?> · <?= te('Free') ?>
      </label>
    <?php endif; ?>
    <p class="booking-error" id="bookingBayError" <?= !isset($errors['bay_type']) ? 'hidden' : '' ?>><?= te($errors['bay_type'] ?? '') ?></p>
    <?php if ($customer && !oku_is_approved($userId)): ?>
      <div id="booking-oku-help" class="booking-oku-help">
        <img src="assets/images/oku-parking.png" alt="" width="36" height="36">
        <div><a href="<?= e($okuProfileUrl) ?>"><?= te('Verify OKU eligibility') ?> <span aria-hidden="true">›</span></a>
          <p><?= te('Approval is required to book OKU parking.') ?></p>
        </div>
      </div>
    <?php endif; ?>

    <fieldset class="booking-time" id="bookingTime"<?= $numberedLot || $scheduling ? '' : ' hidden' ?>>
      <legend><?= te('When will you park?') ?></legend>
      <div class="duration-options">
        <label class="duration-option"><input type="radio" name="start_mode" value="now"<?= $scheduling ? '' : ' checked' ?>><span><?= te('Park now') ?></span></label>
        <label class="duration-option"><input type="radio" name="start_mode" value="scheduled"<?= $scheduling ? ' checked' : '' ?>><span><?= te('Schedule for later') ?></span></label>
      </div>
      <div class="booking-time__fields" id="bookingDateTime">
        <div>
          <label for="parking_date"><?= te('Parking date') ?></label>
          <input type="date" name="parking_date" id="parking_date" value="<?= e($draft['parking_date'] ?? '') ?>" data-single-date
            min="<?= date('Y-m-d', $quoteStart) ?>" max="<?= date('Y-m-d', $scheduleLimit) ?>" aria-describedby="bookingStartError">
        </div>
        <div class="booking-time-picker">
          <label id="booking-time-label" for="parking_time"><?= te('Start time (MYT)') ?></label>
          <input type="time" name="parking_time" id="parking_time" value="<?= e($draft['parking_time'] ?? '') ?>"
            aria-describedby="bookingStartError"<?= isset($errors['start']) ? ' aria-invalid="true"' : '' ?>>
          <button type="button" class="booking-time-picker__trigger" id="parking_time-trigger" hidden
              aria-haspopup="dialog" aria-expanded="false" aria-controls="booking-time-options"
              aria-labelledby="booking-time-label booking-time-value" aria-describedby="bookingStartError">
            <span id="booking-time-value">--:-- --</span>
            <span class="booking-time-picker__clock" aria-hidden="true"></span>
          </button>
          <div class="booking-time-picker__popover" id="booking-time-options" popover="auto" role="dialog"
              aria-labelledby="booking-time-label" hidden>
            <?php foreach (['Hour of day' => range(1, 12), 'Minutes' => range(0, 59), 'AM or PM' => ['PM', 'AM']] as $label => $options): ?>
              <div class="booking-time-picker__column" role="listbox" aria-label="<?= te($label) ?>">
                <?php foreach ($options as $option):
                    $value = is_int($option) ? sprintf('%02d', $option) : $option;
                ?>
                  <button type="button" role="option" aria-selected="false" tabindex="-1" value="<?= e($value) ?>"><?= e($value) ?></button>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <p class="booking-error" id="bookingStartError" role="alert"<?= isset($errors['start']) ? '' : ' hidden' ?>><?= te($errors['start'] ?? '') ?></p>
    </fieldset>

    <label class="booking-field-heading" id="bookingVehicleLabel" for="<?= $customer ? 'savedVehicle' : 'plate' ?>"><?= te($customer ? 'Vehicle' : 'Vehicle plate') ?></label>
    <?php if ($customer): ?>
      <div class="booking-vehicle-field">
      <select id="savedVehicle" name="vehicle_id" data-vehicle-select data-select-search="off" data-default-label="<?= te('Default') ?>" aria-describedby="bookingVehicleError" <?= isset($errors['vehicle']) ? 'aria-invalid="true"' : '' ?> required>
        <option value=""><?= te('Select a saved vehicle') ?></option>
        <?php foreach ($vehicles as $vehicleId => $vehicle): ?>
          <option value="<?= e($vehicleId) ?>" data-plate="<?= e($vehicle['plate']) ?>" data-vehicle-name="<?= e($vehicle['name']) ?>"
            <?= (string)$vehicleId === $defaultVehicle ? 'data-default-vehicle' : '' ?> <?= (string)$vehicleId === $draft['vehicle_id'] ? 'selected' : '' ?>>
            <?= e($vehicle['plate']) ?><?= $vehicle['name'] !== '' ? ' · ' . e($vehicle['name']) : '' ?><?= (string)$vehicleId === $defaultVehicle ? ' (' . te('Default') . ')' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="button" class="ghost booking-vehicle-trigger" id="chooseBookingVehicle"
              aria-haspopup="dialog" aria-controls="chooseVehicleDialog"
              aria-labelledby="bookingVehicleLabel bookingVehicleValue" aria-describedby="bookingVehicleError" hidden>
        <span id="bookingVehicleValue"><?= te('Select a saved vehicle') ?></span>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <a class="btn btn-secondary" id="manageBookingVehicles" href="<?= e($manageVehiclesUrl) ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <?= te('Add vehicle') ?>
      </a>
      </div>
    <?php else: ?>
      <input type="hidden" name="vehicle_id" value="manual">
    <?php endif; ?>
    <p class="booking-error" id="bookingVehicleError" <?= !isset($errors['vehicle']) ? 'hidden' : '' ?>><?= te($errors['vehicle'] ?? '') ?></p>
    <fieldset id="manualVehicle" class="manual-vehicle" <?= !$manualVehicle ? 'hidden disabled' : '' ?>>
      <?php if ($vehicles): ?><label for="plate"><?= te('Vehicle plate') ?></label><?php endif; ?>
      <input name="plate" id="plate" value="<?= e($draft['plate']) ?>" placeholder="SAB 1234" maxlength="<?= VEHICLE_PLATE_MAX_LENGTH ?>" autocapitalize="characters"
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
    <div class="booking-duration-grid">
      <div class="duration-custom" id="customDuration">
        <label for="hours"><?= te('Duration (hours)') ?></label>
        <select name="hours" id="hours" data-booking-scroll-select data-select-search="off" aria-describedby="durationHint bookingHoursError" <?= isset($errors['hours']) ? 'aria-invalid="true"' : '' ?> required>
          <?php foreach ([0.5, ...range(1, 24)] as $value): ?>
            <option value="<?= e($value) ?>"<?= (string)$draft['hours'] === (string)$value ? ' selected' : '' ?>><?= $value === 0.5 ? te('30 minutes') : te($value === 1 ? '{count} hour' : '{count} hours', ['count' => $value]) ?></option>
          <?php endforeach; ?>
        </select>
        <small id="durationHint"><?= te(PARKING_DURATION_HINT) ?></small>
      </div>
      <div class="booking-end-time" id="bookingEndTime" aria-live="polite" hidden>
        <span class="booking-end-time__label"><?= te('Booking end time') ?></span>
        <select class="booking-end-time__value" id="bookingEndTimeSelect" data-booking-end-value data-booking-scroll-select data-select-search="off" aria-label="<?= te('Booking end time') ?>"></select>
        <small><?= te('Calculated automatically from your parking duration.') ?></small>
      </div>
    </div>
    <p class="booking-error" id="bookingHoursError" <?= !isset($errors['hours']) ? 'hidden' : '' ?>><?= te($errors['hours'] ?? '') ?></p>
    </div>
    <?php parking_space_view_render($selectedLot, MyParkData::$records['bookings'], $userId,
        parking_space_id($draft['space_id'] ?? null) ?? '', $errors['space'] ?? '', $customer && oku_is_approved($userId), period: $period); ?>
    <section class="booking-details-summary" aria-labelledby="booking-summary-heading">
    <h2 id="booking-summary-heading"><?= te('Parking summary') ?></h2>
    <img class="booking-details-summary-photo" id="bookingSummaryPhoto" alt="" width="160" height="110"<?= $summaryPhoto ? ' src="' . e($summaryPhoto) . '"' : ' hidden' ?>>
    <dl>
      <div class="booking-details-summary-location">
        <dt><?= te('Location') ?></dt>
        <dd>
          <span id="bookingSummaryLocation"><?= e($selectedLot['name'] ?? '—') ?></span>
          <small id="bookingSummaryZone"<?= $selectedLot === null ? ' hidden' : '' ?>><?= te(PARKING_BAY_TYPES[$selectedBayType]) ?></small>
        </dd>
      </div>
      <div class="booking-details-summary-expiry" id="bookingSummaryExpiry"<?= $summaryEnd === null ? ' hidden' : '' ?>>
        <dt><?= te('Estimated end') ?> <small>(MYT)</small></dt>
        <dd>
          <time id="bookingSummaryEnd"<?= $summaryEnd === null ? '' : ' datetime="' . e(date(DATE_ATOM, $summaryEnd)) . '"' ?>><?= e($expiresLabel) ?></time>
          <small id="bookingSummaryParkingFor"><?= te('Parking for {duration}', ['duration' => $summaryDuration]) ?></small>
        </dd>
      </div>
      <div><dt><?= te('Vehicle') ?></dt><dd id="bookingSummaryVehicle"><?= e($summaryPlate !== '' ? $summaryPlate : '—') ?></dd></div>
      <div><dt><?= te('Duration') ?></dt><dd id="bookingSummaryDuration"><?= e($summaryDuration) ?></dd></div>
      <div><dt><?= te('Hourly rate') ?></dt><dd id="bookingSummaryHourly"><?= $selectedLot ? 'RM ' . e(number_format($summaryHourly / 100, 2)) : '—' ?></dd></div>
      <div><dt><?= te('Daily maximum') ?></dt><dd id="bookingSummaryDaily"><?= $selectedLot ? 'RM ' . e(number_format($summaryDaily / 100, 2)) : '—' ?></dd></div>
    </dl>
    <p class="booking-details-estimate"><span><?= te('Estimated fee') ?></span><b id="fee" aria-live="polite"<?= $selectedLot && $draftQuote !== null ? ' data-amount' : '' ?>><?php
      if ($selectedLot === null) {
          echo te('Select a location to calculate the fee');
      } elseif ($draftHours === false) {
          echo te('Enter a valid duration to calculate the fee');
      } elseif ($draftQuote !== null) {
          echo 'RM ' . e(number_format($draftQuote['fee'], 2));
      } else {
          echo te('Choose a valid date and time to calculate the fee.');
      }
    ?></b></p>
    <p class="hint" id="bookingPassHint" role="status"<?= $passHint === '' ? ' hidden' : '' ?>
       data-included="<?= te($passIncludedMessage) ?>" data-shorten="<?= te($passShortenMessage) ?>"
       data-switch-vehicle="<?= te($passSwitchMessage) ?>"><?= te($passHint) ?></p>
    <p class="hint" id="bookingHolidayHint" <?= $selectedLot && !empty($draftQuote['public_holiday']) ? '' : 'hidden' ?>>
      <?= te('Parking is free during public holiday hours.') ?></p>
    <button class="btn booking-details-submit" type="submit"<?= $review ? ' disabled' : '' ?>>
      <span data-submit-label><?= te('Review parking details') ?></span>
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
    </button>
    </section>
  </form>

  <?php if ($customer): ?>
    <dialog class="parking-vehicle-dialog booking-vehicle-sheet" id="chooseVehicleDialog"
            aria-labelledby="chooseVehicleTitle" aria-describedby="chooseVehicleLocation chooseVehicleHelp">
      <div class="booking-vehicle-sheet__heading">
        <h2 id="chooseVehicleTitle"><?= te($vehicles ? 'Confirm your vehicle' : 'Add your vehicle') ?></h2>
        <button type="button" class="ghost booking-vehicle-sheet__close" data-close-picker aria-label="<?= te('Close') ?>"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m5 5 14 14M19 5 5 19"/></svg></button>
      </div>
      <p class="booking-vehicle-sheet__location" id="chooseVehicleLocation" hidden><span data-picker-location></span></p>
      <p class="booking-vehicle-sheet__help" id="chooseVehicleHelp"><?= te($vehicles
          ? 'Choose the vehicle you’ll use for this parking session.' : 'Save the vehicle you want to park, then confirm its plate.') ?></p>
      <?php if ($vehicles): ?>
        <div class="booking-vehicle-summary">
          <span class="booking-vehicle-summary__icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 8 2-5h10l2 5M3 9h18v9H3zM5 18v3m14-3v3M3 13h18"/><path d="M6.5 15.5h.01m10.99 0h.01"/></svg></span>
          <div class="booking-vehicle-summary__identity">
            <div class="booking-vehicle-summary__plate"><strong data-candidate-plate></strong><span data-candidate-default class="booking-vehicle-choice__default" hidden><?= te('Default vehicle') ?></span></div>
            <small data-candidate-name hidden></small>
          </div>
          <span class="booking-vehicle-summary__selected" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg></span>
        </div>
        <?php if (count($vehicles) > 1): ?>
        <ul class="booking-vehicle-choices" id="bookingVehicleChoices" aria-label="<?= te('Saved vehicles') ?>" hidden>
          <?php foreach ($vehicles as $vehicleId => $saved): ?>
            <?php $isDefault = (string)$vehicleId === $defaultVehicle; ?>
            <li><button type="button" class="ghost booking-vehicle-choice"
                        data-select-vehicle="<?= e($vehicleId) ?>"
                        aria-pressed="<?= (string)$vehicleId === $draft['vehicle_id'] ? 'true' : 'false' ?>">
              <span class="booking-vehicle-choice__identity">
                <span class="booking-vehicle-choice__plate">
                  <strong><?= e($saved['plate']) ?></strong>
                  <?php if ($isDefault): ?><span class="booking-vehicle-choice__default"><?= te('Default') ?></span><?php endif; ?>
                </span>
                <?php if ($saved['name'] !== ''): ?><small><?= e($saved['name']) ?></small><?php endif; ?>
              </span>
              <span class="booking-vehicle-choice__indicator" aria-hidden="true"></span>
            </button></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <button type="button" class="booking-vehicle-continue" data-confirm-vehicle><?= te('Continue') ?></button>
        <div class="booking-vehicle-actions">
          <?php if (count($vehicles) > 1): ?>
            <button type="button" class="ghost" data-change-vehicle aria-expanded="false" aria-controls="bookingVehicleChoices"><?= te('Change vehicle') ?></button>
          <?php endif; ?>
          <button type="button" class="ghost" data-add-from-picker><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg><?= te('Add vehicle') ?></button>
        </div>
      <?php else: ?>
        <button type="button" class="booking-vehicle-continue" data-add-from-picker><?= te('Add vehicle') ?></button>
      <?php endif; ?>
    </dialog>
    <dialog class="parking-vehicle-dialog" id="bookingVehicleDialog" aria-labelledby="bookingVehicleDialogTitle" <?= $addVehicleError ? 'data-reopen' : '' ?>>
      <header class="booking-add-vehicle__heading">
        <h2 id="bookingVehicleDialogTitle"><?= te('Add vehicle') ?></h2>
      </header>
      <form method="post" action="pages/parking/parking-details.php" id="addBookingVehicleForm">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="add_booking_vehicle">
        <input type="hidden" name="lot_id" value="<?= e($bookingContext['lot_id'] ?? '') ?>">
        <input type="hidden" name="hours" value="<?= e($bookingContext['hours'] ?? '') ?>">
        <input type="hidden" name="bay_type" value="<?= e($bookingContext['bay_type'] ?? '') ?>">
        <input type="hidden" name="space_id" value="<?= e($bookingContext['space_id'] ?? '') ?>">
        <input type="hidden" name="start_mode" value="<?= e($bookingContext['start_mode'] ?? '') ?>">
        <input type="hidden" name="parking_date" value="<?= e($bookingContext['parking_date'] ?? '') ?>">
        <input type="hidden" name="parking_time" value="<?= e($bookingContext['parking_time'] ?? '') ?>">
        <?php if ($addVehicleError): ?><p class="booking-error" role="alert"><?= te($addVehicleError) ?></p><?php endif; ?>
        <div class="booking-add-vehicle__field">
          <label for="booking-new-plate"><span><?= te('Vehicle plate') ?></span><span class="booking-add-vehicle__required"><?= te('Required') ?></span></label>
          <input id="booking-new-plate" name="plate" value="<?= e($addVehicleError ? ($_POST['plate'] ?? '') : '') ?>" placeholder="SAB 1234" maxlength="<?= VEHICLE_PLATE_MAX_LENGTH ?>" required>
        </div>
        <div class="booking-add-vehicle__field">
          <label for="booking-new-name"><?= te('Vehicle name (optional)') ?></label>
          <input id="booking-new-name" name="vehicle_name" value="<?= e($addVehicleError ? ($_POST['vehicle_name'] ?? '') : '') ?>" placeholder="<?= te('e.g., My Myvi, Family SUV') ?>" maxlength="40">
        </div>
        <div class="parking-actions">
          <button type="button" class="ghost" data-close-vehicle-dialog><?= te('Cancel') ?></button>
          <button type="submit"><?= te('Add vehicle') ?></button>
        </div>
        <a class="vehicle-secondary-link" id="manageVehiclesInProfile" href="<?= e($manageVehiclesUrl) ?>">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="9" r="3"/><path d="M6.5 19v-1a5.5 5.5 0 0 1 11 0v1"/></svg>
          <span><?= te('Manage vehicles in Profile') ?></span>
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </a>
      </form>
    </dialog>
    <?php if ($addVehicleError): ?><noscript><p class="booking-error" role="alert"><?= te($addVehicleError) ?></p></noscript><?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($review):
    $wallet = wallet();
    $walletBalance = $wallet['balance'];
    $shortfall = parking_wallet_shortfall($review['fee'], $walletBalance);
    $canPay = $shortfall === 0;
    $needsPin = $review['fee'] > 0;
    $hasWalletPin = wallet_pin_is_set($wallet);
    $walletPinUrl = wallet_pin_settings_url(['return' => 'parking']);
    $isScheduled = !empty($review['scheduled']);
    $startAt = $review['starts_at'] ?? $review['reviewed_at'];
    $endAt = $review['ends_at'] ?? $startAt + (int)($review['hours'] * 3600);
?>
  <dialog class="parking-review-dialog confirmation-dialog" id="parkingReview" aria-labelledby="parking-review-heading"<?= $isScheduled ? ' data-scheduled' : '' ?> open>
    <h2 id="parking-review-heading" tabindex="-1"><?= te($isScheduled ? 'Review your parking reservation' : 'Review your parking session') ?></h2>
    <p><?= te(isset($review['parking_pass_id'])
      ? 'Covered by your monthly parking pass. Your wallet will be charged RM 0.00.'
      : ($isScheduled ? ($review['fee'] > 0 ? 'Your wallet is charged when you confirm. Your bay is reserved for the times shown below.' : 'Confirm to reserve this bay and get your parking e-ticket.') : ($review['fee'] > 0
      ? 'The parking fee is deducted from your MyPark wallet when you confirm. The times below are estimates in Malaysia time.'
      : (!empty($review['public_holiday']) ? 'Public holiday parking is free. Start a session to get your e-ticket.'
        : 'OKU parking is free. The times below are estimates in Malaysia time.')))) ?></p>
    <?php if (isset($review['pass_expires_at'])): ?>
      <p class="booking-wallet-notice"><?= te('Your pass ends at {end}, before this session would finish. Choose a shorter duration, renew your pass, or pay the amount shown.', ['end' => parking_pass_time($review['pass_expires_at'])]) ?></p>
    <?php endif; ?>
    <?php if (!empty($review['public_holiday']) && $review['fee'] > 0): ?>
      <p><?= te('Parking is free during public holiday hours.') ?></p>
    <?php endif; ?>
    <p class="hint parking-review-policy"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10h.01"/></svg><span><?= te($isScheduled ? PARKING_SCHEDULED_CANCELLATION_POLICY : PARKING_CANCELLATION_POLICY) ?></span></p>
    <?php if ($isScheduled && $needsPin): ?>
      <p class="hint"><?= te('The parking fee stays charged. Your wallet balance will stay the same.') ?></p>
    <?php endif; ?>
    <?php if (isset($review['hold_expires_at'])): ?>
      <p class="booking-wallet-notice" data-parking-hold-seconds="<?= max(0, $review['hold_expires_at'] - time()) ?>">
        <span data-parking-hold-status role="status">
        <?= te('Bay {bay} is held for you until {time} MYT.', ['bay' => $review['space_id'], 'time' => date('H:i', $review['hold_expires_at'])]) ?>
        </span> <strong data-parking-hold-clock role="timer" hidden></strong>
      </p>
    <?php endif; ?>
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
      <div><dt><?= te('Location') ?></dt><dd><?= e(implode(' · ', array_filter([$review['lot']['name'], $review['lot']['city'] ?? $review['lot']['state'] ?? '']))) ?></dd></div>
      <?php if (isset($review['space_id'])): ?>
        <div><dt><?= te('Parking bay') ?></dt><dd><strong><?= e($review['space_id']) ?></strong></dd></div>
      <?php endif; ?>
      <div><dt><?= te('Parking bay type') ?></dt><dd><?= te(PARKING_BAY_TYPES[$review['bay_type']]) ?></dd></div>
      <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($review['plate']) ?></dd></div>
      <div><dt><?= te('Duration') ?></dt><dd><?= e(parking_duration_label($review['hours'])) ?></dd></div>
      <div><dt><?= te($isScheduled ? 'Scheduled start' : 'Estimated start') ?></dt><dd><?= e(date('d M Y, H:i', $startAt)) ?> MYT</dd></div>
      <div><dt><?= te($isScheduled ? 'Scheduled end' : 'Estimated end') ?></dt><dd><?= e(date('d M Y, H:i', $endAt)) ?> MYT</dd></div>
      <?php foreach (['discount'=>'Promotion discount','parking_credit'=>'Parking credit applied'] as $field=>$label): if (!empty($review['incentive'][$field])): ?>
        <div><dt><?= te($label) ?></dt><dd>−<?= e(business_money($review['incentive'][$field])) ?></dd></div>
      <?php endif; endforeach; ?>
      <div class="parking-summary__total"><dt><?= te('Amount to pay') ?></dt><dd><strong>RM <?= e(number_format($review['fee'], 2)) ?></strong></dd></div>
      <div><dt><?= te('Wallet balance') ?></dt><dd>RM <?= e(number_format($walletBalance, 2)) ?></dd></div>
    </dl>
    <?php if ($review['save_vehicle']): ?><p class="hint"><?= te('This vehicle will also be saved to your account when you start parking.') ?></p><?php endif; ?>
    <?php if ($canPay && $needsPin && $hasWalletPin): ?>
      <label class="wallet-pin-field"><?= te('6-digit wallet PIN') ?>
        <input data-wallet-pin name="wallet_pin" form="startParkingForm" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6"
          <?= $walletPinError !== '' ? 'aria-invalid="true" aria-describedby="parking-wallet-pin-error"' : '' ?> required>
      </label>
      <?php if ($walletPinError !== ''): ?><p class="wallet-pin-error" id="parking-wallet-pin-error" role="alert"><?= te($walletPinError) ?></p><?php endif; ?>
      <p class="hint"><a href="<?= e($walletPinUrl) ?>"><?= te('Forgot wallet PIN?') ?></a></p>
    <?php endif; ?>
    <div class="parking-actions confirmation-dialog__actions">
      <form method="post" action="pages/parking/parking-details.php" id="editParkingForm">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="edit_parking">
        <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
        <button class="ghost"><?= te('Edit details') ?></button>
      </form>
      <?php if ($canPay && $needsPin && !$hasWalletPin): ?>
        <a class="btn" href="<?= e($walletPinUrl) ?>"><?= te('Set up wallet PIN') ?></a>
      <?php elseif ($canPay): ?>
        <form method="post" action="pages/parking/parking-details.php" id="startParkingForm" data-submit-once<?= $review['fee'] > 0 ? ' data-payment-submit' : '' ?>>
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="start_parking">
          <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
          <input type="hidden" name="payment_method" value="wallet">
          <button><?= te($isScheduled ? ($review['fee'] > 0 ? 'Pay and reserve bay' : 'Confirm reservation')
              : ($review['fee'] > 0 ? 'Pay and start parking' : 'Start parking now')) ?></button>
        </form>
      <?php else: ?>
        <form method="post" action="pages/parking/parking-details.php" id="parkingTopupForm">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="top_up_parking">
          <input type="hidden" name="review_token" value="<?= e($review['token']) ?>">
          <button><?= te('Top up wallet') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </dialog>
<?php endif; ?>
<link rel="stylesheet" href="assets/css/vehicle-select.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/vehicle-select.css') ?>">
<script src="assets/js/vehicle-select.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/vehicle-select.js') ?>" defer></script>
<script src="assets/js/parking-booking.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-booking.js') ?>" defer></script>
