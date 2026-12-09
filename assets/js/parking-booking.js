/* Booking fields and review. The final price and availability come from PHP. */
(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);


  function guardSubmission(form, message) {
    if (!form) return;
    if (form.hasAttribute('data-payment-submit')) return;
    const button = form.querySelector('button:not([type="button"])');
    const label = button.querySelector('[data-submit-label]') ?? button;
    const original = label.textContent;
    let submitted = false;
    form.addEventListener('submit', event => {
      if (submitted) {
        event.preventDefault();
      } else if (!event.defaultPrevented) {
        submitted = true;
        button.disabled = true;
        label.textContent = message;
        form.setAttribute('aria-busy', 'true');
      }
    });
    window.addEventListener('pageshow', () => {
      submitted = false;
      button.disabled = false;
      label.textContent = original;
      form.removeAttribute('aria-busy');
    });
  }

  const reviewDialog = document.getElementById('parkingReview');
  if (reviewDialog) {
    const reviewForm = document.getElementById('startParkingForm');
    const editForm = document.getElementById('editParkingForm');
    const topupForm = document.getElementById('parkingTopupForm');
    guardSubmission(reviewForm, translate(reviewDialog.hasAttribute('data-scheduled') ? 'Confirming reservation…' : 'Starting parking…'));
    guardSubmission(topupForm, translate('Opening wallet…'));
    const hold = reviewDialog.querySelector('[data-parking-hold-seconds]');
    if (hold) {
      const endsAt = Date.now() + Number(hold.dataset.parkingHoldSeconds) * 1000;
      const clock = hold.querySelector('[data-parking-hold-clock]');
      const status = hold.querySelector('[data-parking-hold-status]');
      const updateHold = () => {
        const seconds = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
        clock.hidden = seconds === 0;
        if (seconds > 0) {
          const remaining = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
          clock.textContent = translate('{time} remaining', { time: remaining });
          return;
        }
        window.clearInterval(tick);
        status.textContent = translate('Your bay hold ended. Review your parking details to hold an available bay again.');
        for (const payment of [reviewForm, topupForm]) {
          if (payment) payment.querySelector('button:not([type="button"])').disabled = true;
        }
      };
      const tick = window.setInterval(updateHold, 1000);
      for (const payment of [reviewForm, topupForm]) {
        payment?.addEventListener('submit', event => {
          if (Date.now() >= endsAt) {
            event.preventDefault();
            updateHold();
          }
        }, { capture: true });
      }
      updateHold();
      window.addEventListener('pageshow', updateHold);
      document.addEventListener('visibilitychange', updateHold);
    }
    if (typeof reviewDialog.showModal === 'function') {
      reviewDialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (!reviewForm?.hasAttribute('aria-busy') && !topupForm?.hasAttribute('aria-busy')) editForm.requestSubmit();
      });
      reviewDialog.close();
      reviewDialog.showModal();
    }
  }

  const form = document.getElementById('bookForm');
  if (!form) return;
  const location = document.getElementById('lot_id');
  const okuChoice = document.getElementById('bay_type');
  const space = document.getElementById('parking-space-select');
  const locationZone = document.getElementById('bookingLocationZone');
  const bayAvailability = document.getElementById('bookingBayAvailability');
  const vehicle = document.getElementById('savedVehicle');
  let vehicleControl = vehicle;
  const manual = document.getElementById('manualVehicle');
  const plate = document.getElementById('plate');
  const saveVehicle = manual.querySelector('[name="save_vehicle"]');
  const hours = document.getElementById('hours');
  const timeGroup = document.getElementById('bookingTime');
  const scheduleChoice = form.querySelector('[name="start_mode"][value="scheduled"]');
  const nowChoice = form.querySelector('[name="start_mode"][value="now"]');
  const dateTime = document.getElementById('bookingDateTime');
  const dateField = document.getElementById('parking_date');
  const dateControl = () => document.getElementById('parking_date-trigger') ?? dateField;
  const timeField = document.getElementById('parking_time');
  const endLabel = document.getElementById('bookingEndTime');
  const endValue = endLabel?.querySelector('[data-booking-end-value]');
  const durationPicker = document.getElementById('durationPicker');
  const customDuration = document.getElementById('customDuration');
  const fee = document.getElementById('fee');
  const summaryLocation = document.getElementById('bookingSummaryLocation');
  const summaryPhoto = document.getElementById('bookingSummaryPhoto');
  const summaryZone = document.getElementById('bookingSummaryZone');
  const summaryExpiry = document.getElementById('bookingSummaryExpiry');
  const summaryEnd = document.getElementById('bookingSummaryEnd');
  const summaryParkingFor = document.getElementById('bookingSummaryParkingFor');
  const summaryVehicle = document.getElementById('bookingSummaryVehicle');
  const summaryDuration = document.getElementById('bookingSummaryDuration');
  const summaryHourly = document.getElementById('bookingSummaryHourly');
  const summaryDaily = document.getElementById('bookingSummaryDaily');
  const holidayHint = document.getElementById('bookingHolidayHint');
  const quoteStart = Number(form.dataset.quoteStart);
  const scheduleLimit = Number(form.dataset.scheduleLimit);
  const pageOpened = performance.now();
  const currentTime = () => quoteStart + (performance.now() - pageOpened) / 1000;
  const locale = document.documentElement.lang || 'en';
  const timeZone = 'Asia/Kuala_Lumpur';
  const timeFormat = new Intl.DateTimeFormat(locale, {
    dateStyle: 'medium', timeStyle: 'short', timeZone,
  });
  const shortTime = new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone });
  const malaysiaDate = new Intl.DateTimeFormat(locale, { dateStyle: 'short', timeZone });
  const holidayDays = JSON.parse(form.dataset.holidayDays || '[]');
  const summaryError = document.getElementById('bookingError');
  const manage = document.getElementById('manageBookingVehicles');
  const profileLink = document.getElementById('manageVehiclesInProfile');
  const okuLink = document.querySelector('#booking-oku-help a');
  const dialog = document.getElementById('bookingVehicleDialog');
  const addForm = document.getElementById('addBookingVehicleForm');
  const fieldErrors = {
    location: document.getElementById('bookingLocationError'),
    bay: document.getElementById('bookingBayError'),
    vehicle: document.getElementById('bookingVehicleError'),
    plate: document.getElementById('bookingPlateError'),
    hours: document.getElementById('bookingHoursError'),
    start: document.getElementById('bookingStartError'),
  };

  const hoursValue = () => Number(hours.value);

  function validHours() {
    const value = hoursValue();
    return value === 0.5 || (Number.isInteger(value) && value >= 1 && value <= 24);
  }

  const money = cents => `RM ${(cents / 100).toFixed(2)}`;

  function updateVehicleSummary() {
    const plateNumber = manual.disabled ? vehicle.selectedOptions[0]?.dataset.plate : plate.value.trim();
    summaryVehicle.textContent = plateNumber || '—';
  }

  let hasLayout = location.selectedOptions[0]?.hasAttribute('data-numbered-bays');

  function parkingStart() {
    if (!scheduleChoice.checked) return quoteStart;
    if (!dateField.value || !timeField.value || !dateField.validity.valid || !timeField.validity.valid) return NaN;
    return Date.parse(`${dateField.value}T${timeField.value}:00+08:00`) / 1000;
  }

  function updateTimeFields() {
    timeGroup.hidden = !hasLayout && !scheduleChoice.checked;
    dateTime.hidden = !scheduleChoice.checked;
    dateField.disabled = timeField.disabled = !scheduleChoice.checked;
    dateControl().disabled = dateField.disabled;
    const start = parkingStart();
    const valid = usingCustom && Boolean(location.value) && Number.isFinite(start) && validHours();
    endLabel.hidden = !valid;
    if (valid && endValue) {
      const currentHours = hoursValue();
      const choices = [.5, ...Array.from({ length: 24 }, (_, index) => index + 1)];
      if (!choices.includes(currentHours)) choices.push(currentHours);
      endValue.replaceChildren(...choices.map(duration => {
        const option = document.createElement('option');
        option.value = String(duration);
        option.textContent = `${timeFormat.format((start + duration * 3600) * 1000)} MYT`;
        option.selected = duration === currentHours;
        return option;
      }));
    }
  }

  function updateSummaryExpiry() {
    const now = currentTime();
    const scheduled = scheduleChoice.checked;
    const start = scheduled ? parkingStart() : now;
    const validStart = Number.isFinite(start) && (!scheduled || (hasLayout && start > now && start <= scheduleLimit));
    summaryExpiry.hidden = !location.value || !validHours() || !validStart;
    if (summaryExpiry.hidden) return;

    const end = (start + hoursValue() * 3600) * 1000;
    const today = malaysiaDate.format(end) === malaysiaDate.format(now * 1000);
    const label = translate(today ? 'Expires today, {time}' : 'Expires {time}', {
      time: (today ? shortTime : timeFormat).format(end),
    });
    if (summaryEnd.textContent !== label) summaryEnd.textContent = label;
    summaryEnd.dateTime = new Date(end).toISOString();
    summaryParkingFor.textContent = translate('Parking for {duration}', { duration: summaryDuration.textContent });
  }

  summaryPhoto.addEventListener('error', () => { summaryPhoto.hidden = true; });
  if (summaryPhoto.hasAttribute('src') && summaryPhoto.complete && !summaryPhoto.naturalWidth) summaryPhoto.hidden = true;
  window.setInterval(updateSummaryExpiry, 15000);
  window.addEventListener('pageshow', updateSummaryExpiry);

  function updateParkingContext() {
    const selected = location.selectedOptions[0]?.dataset;
    const useOku = okuChoice?.checked === true;
    const zoneLabel = useOku && location.value ? translate('OKU parking') : selected?.zoneLabel ?? '';
    const bayType = useOku ? 'oku' : selected?.zone;
    const statuses = JSON.parse(selected?.bayStatus ?? '{}');
    const status = statuses[bayType] ?? '';
    locationZone.hidden = !zoneLabel;
    if (locationZone.textContent.trim() !== zoneLabel) locationZone.textContent = zoneLabel;
    bayAvailability.hidden = !status || hasLayout;
    bayAvailability.toggleAttribute('data-bays-available', selected?.openTypes?.split(' ').includes(bayType) === true);
    if (bayAvailability.textContent !== status) bayAvailability.textContent = status;
    const hourlyCents = useOku ? 0 : Number(selected?.hourlyCents);
    const dailyCents = useOku ? 0 : Number(selected?.dailyCents);
    const duration = hoursValue();
    const validDuration = validHours();
    summaryLocation.textContent = location.value ? location.selectedOptions[0].textContent.trim() : '—';
    const photo = selected?.photo || '';
    if (photo !== (summaryPhoto.getAttribute('src') || '')) {
      if (photo) summaryPhoto.setAttribute('src', photo);
      else summaryPhoto.removeAttribute('src');
      summaryPhoto.hidden = !photo;
    }
    summaryZone.textContent = zoneLabel;
    summaryZone.hidden = !zoneLabel;
    summaryDuration.textContent = validDuration ? translate(duration === 0.5 ? '30 minutes' : duration === 1 ? '{count} hour' : '{count} hours', { count: duration }) : '—';
    summaryHourly.textContent = location.value ? money(hourlyCents) : '—';
    summaryDaily.textContent = location.value ? money(dailyCents) : '—';
    let estimate = translate('Select a location to calculate the fee');
    const start = parkingStart();
    fee.toggleAttribute('data-amount', Boolean(location.value) && Number.isFinite(start) && validDuration);
    holidayHint.hidden = true;
    if (location.value) {
      if (!Number.isFinite(start)) {
        estimate = translate('Choose a valid date and time to calculate the fee.');
      } else if (validDuration) {
        const seconds = duration * 3600;
        const freeSeconds = holidayDays.reduce((total, day) => total + Math.max(0,
          Math.min(start + seconds, day + 86400) - Math.max(start, day)), 0);
        const feeCents = Math.min(Math.round((seconds - freeSeconds) * hourlyCents / 3600), dailyCents);
        holidayHint.hidden = useOku || freeSeconds === 0;
        estimate = money(feeCents);
      } else {
        estimate = translate('Enter a valid duration to calculate the fee');
      }
    }
    if (fee.textContent.trim() !== estimate) fee.textContent = estimate;
    updateTimeFields();
    updateSummaryExpiry();

    const context = {
      lot_id: location.value, hours: validHours() ? hours.value : '',
      bay_type: useOku ? 'oku' : '', space_id: space?.value || '',
      start_mode: scheduleChoice.checked ? 'scheduled' : '',
      parking_date: scheduleChoice.checked ? dateField.value : '',
      parking_time: scheduleChoice.checked ? timeField.value : '',
    };
    for (const link of [manage, profileLink, okuLink]) {
      if (!link) continue;
      const url = new URL(link.href);
      for (const [key, value] of Object.entries(context)) {
        if (value) url.searchParams.set(key, value);
        else url.searchParams.delete(key);
      }
      link.href = url.href;
    }
    if (addForm) {
      for (const [key, value] of Object.entries(context)) addForm.elements.namedItem(key).value = value;
    }
  }

  function setError(name, input, message = '') {
    const display = fieldErrors[name];
    display.textContent = message;
    display.hidden = !message;
    if (input) {
      if (message) input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
    }
  }

  function updateVehicleFields() {
    const isManual = !vehicle || vehicle.value === 'manual';
    manual.hidden = !isManual;
    manual.disabled = !isManual;
    updateVehicleSummary();
  }

  location.addEventListener('change', () => {
    hasLayout = location.selectedOptions[0]?.hasAttribute('data-numbered-bays');
    if (!hasLayout) nowChoice.checked = true;
    setError('location', location);
    setError('bay', okuChoice);
    updateParkingContext();
  });
  form.addEventListener('parking:layout', event => {
    hasLayout = event.detail.hasLayout;
    updateParkingContext();
  });
  [scheduleChoice, nowChoice, dateField, timeField].forEach(field => field.addEventListener('change', () => {
    dateControl().removeAttribute('aria-invalid');
    setError('start', timeField);
    updateParkingContext();
  }));
  space?.addEventListener('change', updateParkingContext);
  okuChoice?.addEventListener('change', () => {
    setError('bay', okuChoice);
    updateParkingContext();
  });

  let customHours = hours.value;
  let usingCustom = false;
  function applyDuration(choice) {
    if (!choice) return;
    if (usingCustom) customHours = hours.value;
    usingCustom = choice.value === 'custom';
    hours.value = usingCustom ? customHours : choice.value;
    hours.readOnly = !usingCustom;
    customDuration.hidden = !usingCustom;
    updateParkingContext();
  }
  durationPicker.querySelectorAll('input[type="radio"]').forEach(choice => {
    choice.addEventListener('change', () => {
      if (!choice.checked) return;
      setError('hours', hours);
      applyDuration(choice);
      form.dispatchEvent(new CustomEvent('parking:period-changed'));
    });
  });
  hours.addEventListener('change', () => {
    const customChoice = durationPicker.querySelector('input[value="custom"]');
    if (customChoice) customChoice.checked = true;
    usingCustom = true;
    customHours = hours.value;
    customDuration.hidden = false;
    setError('hours', hours);
    updateParkingContext();
  });
  endValue?.addEventListener('change', () => {
    const customChoice = durationPicker.querySelector('input[value="custom"]');
    if (!customChoice) return;
    customChoice.checked = true;
    usingCustom = true;
    hours.value = endValue.value;
    customHours = endValue.value;
    customDuration.hidden = false;
    setError('hours', hours);
    updateParkingContext();
    form.dispatchEvent(new CustomEvent('parking:period-changed'));
  });
  durationPicker.hidden = false;
  applyDuration(durationPicker.querySelector('input:checked'));
  hours.addEventListener('input', () => {
    setError('hours', hours);
    updateParkingContext();
  });

  vehicle?.addEventListener('change', () => {
    updateVehicleFields();
    if (manual.disabled && saveVehicle) saveVehicle.checked = false;
    setError('vehicle', vehicleControl);
    setError('plate', plate);
  });
  plate.addEventListener('input', () => {
    plate.value = plate.value.toUpperCase();
    updateVehicleSummary();
    setError('plate', plate);
    if (!vehicle) setError('vehicle', null);
  });
  updateVehicleFields();

  form.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    const locationMessage = location.value ? '' : translate('Select a parking location.');
    const vehicleMessage = vehicle && !vehicle.value ? translate('Choose a saved vehicle from your account before reviewing parking.') : '';
    const manualPlate = plate.value.trim().replace(/\s+/g, ' ');
    const validPlate = manualPlate.length <= plate.maxLength && /^[A-Za-z0-9][A-Za-z0-9 -]*$/.test(manualPlate);
    const plateMessage = !manual.disabled && !validPlate
      ? translate('Enter a plate of up to 20 characters using letters, numbers, spaces or hyphens.') : '';
    const hoursMessage = validHours() ? '' : document.getElementById('durationHint').textContent;
    const start = parkingStart();
    const now = currentTime();
    const startMessage = scheduleChoice.checked && (!Number.isFinite(start) || start <= now || start > scheduleLimit)
      ? translate('Choose a future date and time within the next 30 days.') : '';
    setError('location', location, locationMessage);
    setError('vehicle', vehicleControl, vehicleMessage);
    setError('plate', plate, plateMessage);
    setError('hours', hours, hoursMessage);
    setError('start', dateField.value ? timeField : dateControl(), startMessage);

    if (locationMessage || vehicleMessage || plateMessage || hoursMessage || startMessage) {
      event.preventDefault();
      summaryError.textContent = translate('Check the highlighted booking details.');
      summaryError.hidden = false;
      const firstInvalid = form.querySelector('[aria-invalid="true"]');
      firstInvalid?.focus();
    }
  });
  if (!reviewDialog) guardSubmission(form, translate('Checking details…'));

  if (dialog && typeof dialog.showModal === 'function') {
    function openAddVehicle() {
      updateParkingContext();
      dialog.showModal();
    }
    manage.addEventListener('click', event => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      openAddVehicle();
    });
    dialog.querySelector('[data-close-vehicle-dialog]').addEventListener('click', () => dialog.close());
    if (dialog.hasAttribute('data-reopen')) dialog.showModal();
    guardSubmission(addForm, translate('Saving vehicle…'));

    const picker = document.getElementById('chooseVehicleDialog');
    const trigger = document.getElementById('chooseBookingVehicle');
    const choiceText = trigger.querySelector('#bookingVehicleValue');
    const choices = picker.querySelectorAll('[data-select-vehicle]');
    const choiceList = picker.querySelector('#bookingVehicleChoices');
    const changeChoice = picker.querySelector('[data-change-vehicle]');
    const confirmChoice = picker.querySelector('[data-confirm-vehicle]');
    const addChoice = picker.querySelector('[data-add-from-picker]');
    const locationText = picker.querySelector('#chooseVehicleLocation');
    const candidatePlate = picker.querySelector('[data-candidate-plate]');
    const candidateDefault = picker.querySelector('[data-candidate-default]');
    const candidateName = picker.querySelector('[data-candidate-name]');
    const placeholder = choiceText.textContent;
    let candidate = '';
    let returnToPicker = false;

    function renderVehicleChoice() {
      choiceText.textContent = vehicle.value ? vehicle.selectedOptions[0].textContent.trim() : placeholder;
    }

    function showChoices(visible) {
      if (!choiceList) return;
      choiceList.hidden = !visible;
      changeChoice.setAttribute('aria-expanded', String(visible));
    }

    function previewVehicle(id) {
      candidate = id;
      const option = Array.from(vehicle.options).find(entry => entry.value === id);
      candidatePlate.textContent = option.dataset.plate;
      candidateDefault.hidden = !option.hasAttribute('data-default-vehicle');
      candidateName.hidden = !option.dataset.vehicleName;
      candidateName.textContent = option.dataset.vehicleName;
      confirmChoice.textContent = translate('Continue with {plate}', { plate: option.dataset.plate });
      choices.forEach(choice => choice.setAttribute('aria-pressed', String(choice.dataset.selectVehicle === candidate)));
    }

    vehicleControl = trigger;
    if (vehicle.hasAttribute('aria-invalid')) {
      trigger.setAttribute('aria-invalid', 'true');
      vehicle.removeAttribute('aria-invalid');
    }
    document.getElementById('bookingVehicleLabel').htmlFor = trigger.id;
    vehicle.hidden = true;
    trigger.hidden = false;
    renderVehicleChoice();
    vehicle.addEventListener('change', renderVehicleChoice);

    function openPicker() {
      if (reviewDialog || dialog.open || picker.open) return;
      locationText.hidden = !location.value;
      locationText.querySelector('[data-picker-location]').textContent = location.value
        ? translate('Parking at {location}', { location: location.selectedOptions[0].textContent.trim() }) : '';
      showChoices(false);
      if (confirmChoice) {
        const firstVehicle = vehicle.options[1].value;
        previewVehicle(vehicle.value || firstVehicle);
      }
      picker.showModal();
      (confirmChoice ?? addChoice).focus();
    }

    trigger.addEventListener('click', openPicker);
    picker.querySelector('[data-close-picker]').addEventListener('click', () => picker.close());
    addChoice.addEventListener('click', () => {
      returnToPicker = true;
      picker.close();
      openAddVehicle();
    });
    dialog.addEventListener('close', () => {
      if (returnToPicker) openPicker();
      returnToPicker = false;
    });
    changeChoice?.addEventListener('click', () => {
      const visible = choiceList.hidden;
      showChoices(visible);
      if (visible) choiceList.querySelector('[aria-pressed="true"]').focus();
    });
    choices.forEach(choice => {
      choice.addEventListener('click', () => {
        previewVehicle(choice.dataset.selectVehicle);
        showChoices(false);
        confirmChoice.focus();
      });
    });
    confirmChoice?.addEventListener('click', () => {
      vehicle.value = candidate;
      vehicle.dispatchEvent(new Event('change', { bubbles: true }));
      picker.close();
      if (location.value) {
        const duration = usingCustom ? hours : durationPicker.querySelector('input:checked');
        duration?.focus({ preventScroll: true });
        durationPicker.scrollIntoView({ block: 'start' });
      } else {
        location.focus();
      }
    });
  }

  if (!summaryError.hidden) {
    (form.querySelector('[aria-invalid="true"]') || summaryError).focus();
  } else if (reviewDialog || window.location.hash === '#bookingPanel') {
    const heading = document.getElementById(reviewDialog ? 'parking-review-heading' : 'parking-heading');
    window.addEventListener('pageshow', () => heading.focus({ preventScroll: true }), { once: true });
  }
}());
