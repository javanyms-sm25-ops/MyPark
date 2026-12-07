(() => {
  'use strict';

  const dialog = document.getElementById('location-photo-preview');
  if (typeof dialog?.showModal !== 'function') return;

  const list = document.getElementById('location-list');
  const title = document.getElementById('location-photo-preview-heading');
  const image = document.createElement('img');
  image.className = 'ops-location-preview-image';
  let trigger;

  list.addEventListener('click', event => {
    const button = event.target.closest('[data-preview-location-photo]');
    if (!button || dialog.open) return;
    const thumbnail = button.querySelector('img');
    trigger = button;
    title.textContent = button.dataset.previewLocationPhoto;
    image.alt = title.textContent;
    image.src = thumbnail.currentSrc || thumbnail.src;
    dialog.append(image);
    dialog.showModal();
  });

  dialog.addEventListener('close', () => {
    image.remove();
    image.removeAttribute('src');
    (trigger?.isConnected ? trigger : list.querySelector('[data-table-search]'))?.focus({ preventScroll: true });
    trigger = null;
  });
})();

(() => {
  'use strict';

  const dialog = document.getElementById('location-delete');
  if (typeof dialog?.showModal !== 'function') return;

  const form = dialog.querySelector('form');
  const action = form.elements.action;
  const locationId = form.elements.id;
  const bulkIds = form.querySelector('[data-location-delete-ids]');
  const heading = document.getElementById('location-delete-heading');
  const message = document.getElementById('location-delete-message');
  const error = dialog.querySelector('[data-location-delete-error]');
  const cancel = form.querySelector('[data-location-delete-cancel]');
  const confirm = form.querySelector('button[type="submit"]');
  const list = document.getElementById('location-list');
  const bulkButton = list.querySelector('[data-delete-selected-locations]');
  const countLabel = bulkButton.querySelector('[data-location-selection-count]');
  const checkboxes = () => [...list.querySelectorAll('[data-select-location]')];
  let trigger;

  function updateSelection() {
    const rows = checkboxes();
    const count = rows.filter(row => row.checked).length;
    const selectPage = list.querySelector('[data-select-location-page]');
    selectPage.checked = rows.length > 0 && count === rows.length;
    selectPage.indeterminate = count > 0 && count < rows.length;
    bulkButton.disabled = count === 0;
    countLabel.hidden = count === 0;
    countLabel.textContent = bulkButton.dataset.countLabel.replace('{count}', count);
  }

  list.addEventListener('change', event => {
    if (event.target.matches('[data-select-location-page]')) {
      for (const row of checkboxes()) row.checked = event.target.checked;
    } else if (!event.target.matches('[data-select-location]')) {
      return;
    }
    updateSelection();
  });
  list.addEventListener('mypark:table-updated', updateSelection);

  list.addEventListener('click', event => {
    const button = event.target.closest('[data-delete-location], [data-delete-selected-locations]');
    if (!button || dialog.open) return;
    const bulk = button === bulkButton;
    const ids = bulk ? checkboxes().filter(row => row.checked).map(row => row.value) : [];
    if (bulk && !ids.length) return;

    trigger = button;
    action.value = bulk ? 'delete_lots' : 'delete_lot';
    locationId.value = button.dataset.deleteLocation ?? '';
    bulkIds.replaceChildren(...ids.map(id => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'ids[]';
      input.value = id;
      return input;
    }));
    const label = bulk ? 'bulkLabel' : 'singleLabel';
    heading.textContent = heading.dataset[label];
    confirm.textContent = confirm.dataset[label];
    message.textContent = bulk ? dialog.dataset.bulkDeletePrompt.replace('{count}', ids.length) : button.dataset.deletePrompt;
    if (error) error.hidden = true;
    dialog.showModal();
  });

  cancel.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => {
    (trigger?.isConnected && !trigger.disabled ? trigger : list.querySelector('[data-table-search]'))?.focus();
    trigger = null;
  });
  dialog.addEventListener('cancel', event => {
    if (confirm.disabled) event.preventDefault();
  });
  form.addEventListener('submit', event => {
    const hasSelection = action.value === 'delete_lots' ? bulkIds.childElementCount > 0 : locationId.value !== '';
    if (confirm.disabled || !hasSelection) {
      event.preventDefault();
      return;
    }
    confirm.disabled = true;
    cancel.disabled = true;
  });
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    confirm.disabled = false;
    cancel.disabled = false;
    if (dialog.open) dialog.close();
    updateSelection();
  });

  updateSelection();
  if (dialog.hasAttribute('data-reopen')) {
    trigger = Array.from(list.querySelectorAll('[data-delete-location]'))
      .find(button => button.dataset.deleteLocation === locationId.value);
    dialog.showModal();
  }
})();

(() => {
  'use strict';

  const form = document.querySelector('.ops-location-form');
  if (!form) return;

  const translate = window.MyParkLocale?.text ?? (message => message);
  const canvas = form.querySelector('[data-location-map]');
  const status = form.querySelector('[data-location-map-status]');
  const mapError = form.querySelector('[data-location-map-error]');
  const search = form.querySelector('[data-place-search]');
  const searchStatus = search.querySelector('[data-place-search-status]');
  const name = form.elements.name;
  const city = form.elements.city;
  const address = form.elements.address;
  const capacity = form.elements.capacity;
  const capacityFeedback = document.getElementById('location-capacity-feedback');
  const okuCapacity = form.elements.oku_capacity;
  const okuCapacityFeedback = document.getElementById('location-oku-capacity-feedback');
  const latitude = form.elements.lat;
  const longitude = form.elements.lng;
  const placeId = form.elements.google_place_id;
  const submit = form.querySelector('button[type="submit"]');

  function validateCount(input, feedbackField, pattern, showError = true) {
    input.setCustomValidity('');
    const valid = input.validity.valid && pattern.test(input.value);
    const message = valid ? '' : feedbackField.dataset.message;
    input.setCustomValidity(message);
    const feedback = showError ? message : '';
    input.setAttribute('aria-invalid', String(feedback !== ''));
    if (feedbackField.textContent !== feedback) feedbackField.textContent = feedback;
    return valid;
  }

  const validateCapacity = showError => validateCount(capacity, capacityFeedback, /^[1-9][0-9]*$/, showError);
  function validateOkuCapacity(showError) {
    okuCapacity.max = capacity.validity.valid ? capacity.value : capacity.max;
    return validateCount(okuCapacity, okuCapacityFeedback, /^(0|[1-9][0-9]*)$/, showError);
  }

  capacity.addEventListener('input', () => {
    validateCapacity();
    validateOkuCapacity();
  });
  capacity.addEventListener('invalid', () => validateCapacity());
  okuCapacity.addEventListener('input', () => validateOkuCapacity());
  okuCapacity.addEventListener('invalid', () => validateOkuCapacity());
  form.addEventListener('submit', event => {
    const capacityValid = validateCapacity();
    const okuCapacityValid = validateOkuCapacity();
    if (!capacityValid || !okuCapacityValid) {
      event.preventDefault();
      (capacityValid ? okuCapacity : capacity).focus();
    } else if (!readPosition()) {
      event.preventDefault();
      status.focus();
      if (!failed) {
        mapError.textContent = translate('Choose a location on the map before saving.');
        mapError.hidden = false;
      }
    }
  });
  validateCapacity(capacity.value !== '' || capacity.hasAttribute('aria-invalid'));
  validateOkuCapacity(okuCapacity.value !== '' || okuCapacity.hasAttribute('aria-invalid'));

  function readPosition() {
    if (!latitude.value.trim() || !longitude.value.trim()) return null;
    const lat = Number(latitude.value);
    const lng = Number(longitude.value);
    return Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? { lat, lng } : null;
  }
  let failed = false;
  let timeout, stopMapTheme;
  let lookupVersion = 0;
  const autofilled = new Map();

  function clearSearchLoading() {
    if (!searchStatus.hasAttribute('data-searching')) return;
    searchStatus.removeAttribute('data-searching');
    searchStatus.textContent = '';
  }

  function cityFrom(components) {
    for (const type of ['locality', 'postal_town', 'administrative_area_level_3', 'administrative_area_level_2', 'sublocality']) {
      const component = components?.find(part => part.types.includes(type));
      const cityName = component?.longText ?? component?.long_name;
      if (cityName) return cityName;
    }
    return '';
  }

  function fill(field, value) {
    field.value = value ?? '';
    autofilled.set(field, field.value);
  }

  function clearPreviousAddress() {
    for (const field of [city, address]) {
      if (field.value === autofilled.get(field)) field.value = '';
      autofilled.delete(field);
    }
  }

  function failMap() {
    failed = true;
    clearTimeout(timeout);
    stopMapTheme?.();
    lookupVersion++;
    clearSearchLoading();
    submit.disabled = false;
    canvas.hidden = true;
    search.hidden = true;
    mapError.hidden = true;
    status.textContent = translate('Google Maps could not load. Check the Maps configuration and reload this page.');
  }

  if (!form.dataset.mapsKey) {
    failMap();
    return;
  }

  async function mountPlaceSearch(selectPlace) {
    const searchUnavailable = () => {
      searchStatus.textContent = translate('Place search is unavailable. Use the map or enter the details manually.');
    };
    try {
      const { PlaceAutocompleteElement } = await google.maps.importLibrary('places');
      if (failed) return;
      const autocomplete = new PlaceAutocompleteElement({
        includedRegionCodes: ['my'],
        locationBias: { north: 7.6, south: 3.9, east: 119.5, west: 114.9 },
        placeholder: translate('Search by place name'),
        description: translate('Search for an address or landmark in Malaysia'),
      });
      autocomplete.addEventListener('gmp-select', ({ placePrediction }) => {
        searchStatus.textContent = '';
        selectPlace(placePrediction);
      });
      autocomplete.addEventListener('gmp-error', () => {
        clearSearchLoading();
        searchStatus.textContent = translate('Google Places denied the search. Check that Places API (New) is enabled and allowed for this site’s Maps key. You can still choose a pin on the map.');
      });
      search.querySelector('[data-place-search-input]').append(autocomplete);
      search.hidden = false;
    } catch (_) {
      if (failed) return;
      searchUnavailable();
      search.hidden = false;
    }
  }

  window.gm_authFailure = failMap;
  window.myParkInitAddLocation = async () => {
    if (failed) return;

    try {
      const { ColorScheme } = await google.maps.importLibrary('core');
      if (failed) return;
      const position = readPosition();
      canvas.hidden = false;
      const pin = new google.maps.marker.AdvancedMarkerElement({ title: translate('Selected location') });
      let map, geocoder;

      function updatePin(pan = true) {
        const point = readPosition();
        if (point) {
          pin.position = point;
          pin.map = map;
          if (pan) map.panTo(point);
        } else {
          pin.map = null;
        }
      }

      function setPosition(point) {
        latitude.value = point.lat().toFixed(6);
        longitude.value = point.lng().toFixed(6);
        mapError.hidden = true;
        updatePin();
      }

      async function lookupLocation(getDetails, fromSearch = false) {
        const version = ++lookupVersion;
        submit.disabled = true;
        clearSearchLoading();
        status.textContent = '';
        if (fromSearch) searchStatus.setAttribute('data-searching', '');
        const loadingStatus = fromSearch ? searchStatus : status;
        loadingStatus.textContent = translate('Looking up location details…');
        try {
          const details = await getDetails();
          if (version !== lookupVersion) return;
          if (details.position) {
            map.setZoom(15);
            setPosition(details.position);
            placeId.value = details.placeId;
          }
          if (details.name && (!name.value.trim() || name.value === autofilled.get(name))) fill(name, details.name);
          fill(city, details.city);
          fill(address, details.address);
          status.textContent = translate(city.value && address.value
            ? 'City and address filled. Review them before saving.'
            : 'Enter any missing city or address details.');
        } catch (_) {
          if (version === lookupVersion) status.textContent = translate('Location details are unavailable. Enter the city and address manually.');
        } finally {
          if (version === lookupVersion) {
            clearSearchLoading();
            submit.disabled = false;
          }
        }
      }

      function pickPosition({ latLng }) {
        if (!latLng) return;
        clearPreviousAddress();
        placeId.value = '';
        setPosition(latLng);
        lookupLocation(async () => {
          if (!geocoder) {
            const { Geocoder } = await google.maps.importLibrary('geocoding');
            geocoder ??= new Geocoder();
          }
          const { results } = await geocoder.geocode({ location: latLng });
          const result = results[0];
          return { city: cityFrom(result?.address_components), address: result?.formatted_address };
        });
      }

      stopMapTheme = window.MyParkMapTheme.mount(canvas, ColorScheme, {
        center: position ?? { lat: 5.4, lng: 117 },
        zoom: position ? 15 : 8,
        mapId: form.dataset.mapId,
        gestureHandling: 'cooperative',
        mapTypeControl: false,
        streetViewControl: false,
        clickableIcons: false,
      }, (nextMap, replacing) => {
        map = nextMap;
        map.addListener('click', pickPosition);
        updatePin(!replacing);
      }, failMap);

      mountPlaceSearch(placePrediction => lookupLocation(async () => {
        const place = placePrediction.toPlace();
        await place.fetchFields({ fields: ['location', 'formattedAddress', 'addressComponents'] });
        if (!place.location) throw new Error('The selected place has no map position.');
        return {
          position: place.location,
          placeId: place.id,
          name: placePrediction.mainText?.text,
          city: cityFrom(place.addressComponents),
          address: place.formattedAddress,
        };
      }, true));
      status.textContent = translate(position ? 'Pin placed. Click or tap another spot to move it.' : 'Choose a location on the map.');
      clearTimeout(timeout);
    } catch (_) {
      failMap();
    }
  };

  const params = new URLSearchParams({
    key: form.dataset.mapsKey,
    v: 'weekly',
    loading: 'async',
    libraries: 'marker',
    callback: 'myParkInitAddLocation',
    region: 'MY',
    language: document.documentElement.lang === 'zh-Hans' ? 'zh-CN' : document.documentElement.lang || 'en',
  });
  const script = document.createElement('script');
  script.async = true;
  script.src = 'https://maps.googleapis.com/maps/api/js?' + params;
  script.addEventListener('error', failMap, { once: true });
  status.textContent = translate('Loading Google Maps…');
  timeout = setTimeout(failMap, 15000);
  document.head.append(script);
})();
