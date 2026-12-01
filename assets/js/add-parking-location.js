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
  const locationId = form.elements.id;
  const message = document.getElementById('location-delete-message');
  const error = dialog.querySelector('[data-location-delete-error]');
  const cancel = form.querySelector('[data-location-delete-cancel]');
  const confirm = form.querySelector('button[type="submit"]');
  const list = document.getElementById('location-list');
  let trigger;

  list.addEventListener('click', event => {
    const button = event.target.closest('[data-delete-location]');
    if (!button) return;
    trigger = button;
    locationId.value = button.dataset.deleteLocation;
    message.textContent = button.dataset.deletePrompt;
    if (error) error.hidden = true;
    dialog.showModal();
  });

  cancel.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => {
    (trigger?.isConnected ? trigger : list.querySelector('[data-table-search]'))?.focus();
    trigger = null;
  });
  dialog.addEventListener('cancel', event => {
    if (confirm.disabled) event.preventDefault();
  });
  form.addEventListener('submit', event => {
    if (confirm.disabled || !locationId.value) {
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
  });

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
  const impact = form.querySelector('[data-location-impact]');
  const availability = impact.querySelector('[data-impact-availability]');
  const zone = form.elements.zone;
  function showImpact() {
    const total = capacity.valueAsNumber;
    const reserved = okuCapacity.valueAsNumber;
    if (!Number.isInteger(total) || total < 1 || total > Number(capacity.max)
      || !Number.isInteger(reserved) || reserved < 0 || reserved > total) {
      availability.textContent = translate('Enter valid total and OKU bay counts to preview availability.');
      return;
    }
    const paid = total - reserved - Number(impact.dataset.paidOccupied);
    const oku = reserved - Number(impact.dataset.okuOccupied);
    if (impact.dataset.currentZone && impact.dataset.currentZone !== zone.value
      && (Number(impact.dataset.paidOccupied) + Number(impact.dataset.okuOccupied)) > 0) {
      availability.textContent = translate('Wait until active parking sessions end before changing the location zone.');
      return;
    }
    availability.textContent = paid < 0 || oku < 0
      ? translate('The proposed capacity is below the number of bays currently occupied.')
      : translate('After saving: {paid} paid bays and {oku} OKU bays available.', { paid, oku })
        + ' · ' + zone.selectedOptions[0].textContent.trim();
  }
  form.addEventListener('input', event => {
    if ([capacity, okuCapacity, zone].includes(event.target)) showImpact();
  });
  showImpact();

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
    if (capacityValid && okuCapacityValid) return;
    event.preventDefault();
    (capacityValid ? okuCapacity : capacity).focus();
  });
  validateCapacity(capacity.value !== '' || capacity.hasAttribute('aria-invalid'));
  validateOkuCapacity(okuCapacity.value !== '' || okuCapacity.hasAttribute('aria-invalid'));

  function readPosition() {
    if (!latitude.value.trim() || !longitude.value.trim()) return null;
    const lat = latitude.valueAsNumber;
    const lng = longitude.valueAsNumber;
    return Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? { lat, lng } : null;
  }
  let failed = false;
  let timeout;
  let lookupVersion = 0;
  let updatePin;
  const autofilled = new Map();

  function clearSearchLoading() {
    if (!searchStatus.hasAttribute('data-searching')) return;
    searchStatus.removeAttribute('data-searching');
    searchStatus.textContent = '';
  }

  for (const coordinate of [latitude, longitude]) {
    coordinate.addEventListener('input', () => {
      // A service response must not replace a position an Admin has just entered.
      lookupVersion++;
      clearSearchLoading();
      placeId.value = '';
      submit.disabled = false;
      if (coordinate.hasAttribute('aria-invalid')) {
        coordinate.removeAttribute('aria-invalid');
        const feedback = document.getElementById(coordinate.id + '-error');
        if (feedback) feedback.hidden = true;
      }
      if (updatePin && !failed) {
        updatePin();
        status.textContent = translate('Check that the coordinates match the parking address before saving.');
      }
    });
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
    lookupVersion++;
    clearSearchLoading();
    submit.disabled = false;
    canvas.hidden = true;
    search.hidden = true;
    status.textContent = translate('Google Maps is unavailable. Enter latitude and longitude below to continue.');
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
  window.myParkInitAddLocation = () => {
    if (failed) return;

    try {
      const position = readPosition();
      canvas.hidden = false;
      const map = new google.maps.Map(canvas, {
        center: position ?? { lat: 5.4, lng: 117 },
        zoom: position ? 15 : 8,
        mapId: form.dataset.mapId,
        gestureHandling: 'cooperative',
        mapTypeControl: false,
        streetViewControl: false,
        clickableIcons: false,
      });
      const pin = new google.maps.marker.AdvancedMarkerElement({ title: translate('Selected location') });
      let geocoder;

      updatePin = () => {
        const point = readPosition();
        if (point) {
          pin.position = point;
          pin.map = map;
          map.panTo(point);
        } else {
          pin.map = null;
        }
      };

      function setPosition(point) {
        latitude.value = point.lat().toFixed(6);
        longitude.value = point.lng().toFixed(6);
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

      map.addListener('click', ({ latLng }) => {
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
      });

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
      updatePin();
      status.textContent = translate(position ? 'Pin placed. Click or tap another spot to move it.' : 'Choose a pin on the map or enter the coordinates below.');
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
