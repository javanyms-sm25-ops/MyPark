(() => {
  'use strict';

  const menu = document.querySelector('[data-notification-menu]');
  if (!menu) return;

  const translate = window.MyParkLocale.text;
  const trigger = menu.querySelector('summary');
  const badge = menu.querySelector('.notification-badge');
  const preview = menu.querySelector('[data-notification-preview]');
  const inbox = document.querySelector('[data-notification-inbox]');
  const endpoint = inbox ? 'api/notifications.php?all=1' : 'api/notifications.php';
  const rendered = new WeakMap();
  const announced = new Set();
  const announcementPrefix = 'mypark:notice:' + menu.dataset.user + ':';
  let queue = Promise.resolve(false);
  let sessionExpired = false;
  let stopLocationAlerts;

  function renderList(target, html) {
    if (!target || rendered.get(target) === html) return;
    const focusedNotice = target.contains(document.activeElement)
      ? document.activeElement.closest('[data-notice]')?.dataset.notice : null;
    target.innerHTML = html;
    rendered.set(target, html);
    if (focusedNotice) target.querySelector('[data-notice="' + CSS.escape(focusedNotice) + '"] a')?.focus({ preventScroll: true });
  }

  function announce(notice) {
    if (document.hidden || announced.has(notice.id)) return;
    announced.add(notice.id);
    const key = announcementPrefix + notice.id;
    try {
      if (sessionStorage.getItem(key)) return;
      sessionStorage.setItem(key, '1');
    } catch (_) {
      // In-memory tracking still prevents repeated announcements on this page.
    }
    const success = notice.type === 'payment' || notice.type === 'cancelled' || notice.type === 'account_restored';
    const options = { key, details: notice.type === 'ending' };
    if (notice.arrival_lot_id) {
      showLocationToast(notice.message, 'warning', notice.arrival_lot_id);
      return;
    }
    window.MyParkToast?.show(notice.message, success ? 'success' : 'warning', options);
  }

  function showLocationToast(message, type, lotId = null) {
    if (document.hidden) return;
    const link = document.createElement('a');
    link.href = lotId === null
      ? 'pages/parking/find_parking.php#find-parking-query'
      : 'pages/parking/parking-details.php?lot_id=' + lotId;
    link.textContent = translate(lotId === null ? 'Choose a parking location' : 'View parking details');
    window.MyParkToast?.show(message, type, {
      key: lotId === null ? 'parking-location-unavailable' : 'parking-location:' + type + ':' + lotId,
      title: translate('Parking arrival reminder'),
      action: link,
    });
  }

  function expireSession() {
    sessionExpired = true;
    window.clearInterval(refreshTimer);
    stopLocationAlerts?.();
    badge.hidden = true;
    badge.textContent = '';
    trigger.setAttribute('aria-label', translate('Parking notifications'));

    const signIn = menu.querySelector('.notification-more');
    signIn.href = 'pages/login.php';
    signIn.textContent = translate('Sign in again');

    for (const list of [preview, inbox]) {
      if (!list) continue;
      const message = document.createElement('p');
      message.className = 'notification-empty';
      message.textContent = translate('Your session has expired.');
      if (list === inbox) {
        const link = signIn.cloneNode(true);
        link.classList.remove('notification-more');
        message.append(' ', link);
      }
      list.replaceChildren(message);
    }
  }

  function load(fields) {
    queue = queue.then(async () => {
      if (sessionExpired) return false;
      const options = { cache: 'no-store', signal: AbortSignal.timeout?.(8000) };
      if (fields) {
        options.method = 'POST';
        options.body = new URLSearchParams({ ...fields, csrf: menu.dataset.csrf });
      }
      const response = await fetch(endpoint, options);
      if (response.status === 401) {
        expireSession();
        return false;
      }
      if (!response.ok) return false;
      const state = await response.json();

      badge.hidden = state.unread === 0;
      badge.textContent = state.unread || '';
      trigger.setAttribute('aria-label', state.unread
        ? translate('Parking notifications ({count} unread)', { count: state.unread })
        : translate('Parking notifications'));
      renderList(preview, state.preview);
      renderList(inbox, state.inbox);
      if (state.parking_restricted === false) document.querySelector('[data-account-restriction-notice]')?.remove();
      state.live.forEach(announce);
      return state;
    }).catch(() => false);
    return queue;
  }

  function markVisible() {
    if (document.hidden) return;
    const visibleList = inbox || (menu.open ? preview : null);
    if (!visibleList) return;
    const ids = Array.from(visibleList.querySelectorAll('[data-unread]'), item => item.dataset.notice);
    if (ids.length) load({ action: 'read', ids: ids.join(',') });
  }

  function refresh() {
    if (!sessionExpired && !document.hidden) load().then(ok => { if (ok) markVisible(); });
  }

  menu.addEventListener('toggle', () => {
    if (!menu.open) return;
    const openNavigation = menu.parentElement.querySelector('.nav-toggle[aria-expanded="true"]');
    openNavigation?.click();
    refresh();
  });
  document.addEventListener('click', event => {
    if (event.isTrusted && menu.open && !menu.contains(event.target)) menu.open = false;
  });
  menu.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !menu.open) return;
    event.preventDefault();
    menu.open = false;
    trigger.focus();
  });
  const refreshTimer = window.setInterval(refresh, 15000);
  refresh();
  window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
  document.addEventListener('visibilitychange', refresh);

  if (!menu.hasAttribute('data-zones')) return;
  const zones = JSON.parse(menu.dataset.zones);
  const geolocation = navigator.geolocation;
  const toggle = document.querySelector('[data-location-alert-toggle]');
  const status = document.querySelector('[data-location-alert-status]');
  const realGpsAvailable = window.isSecureContext && Boolean(geolocation) && zones.length > 0;
  const locatingMessage = 'Checking your location…';
  const arrivalDelay = 8000;
  const confirmationRetryDelay = 3000;
  const watchOptions = { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 };
  let arrivalCandidate = null;
  const locationKey = 'mypark:zone-alerts:' + menu.dataset.user;
  let locationEnabled = false;
  let currentZone = null;
  let currentArrivalMessage = '';
  let positionWatch = null;
  let enteringZone = false;
  let checkOnEnable = false;

  try {
    const savedPreference = localStorage.getItem(locationKey);
    const previousPreference = sessionStorage.getItem(locationKey);
    locationEnabled = (savedPreference ?? previousPreference) === '1';
    if (savedPreference === null && previousPreference !== null) {
      localStorage.setItem(locationKey, previousPreference);
    }
  } catch (_) {
    try { locationEnabled = sessionStorage.getItem(locationKey) === '1'; } catch (_) {}
  }

  function updateLocationControl(message = '') {
    if (toggle) {
      toggle.textContent = translate(locationEnabled ? 'Disable location alerts' : 'Enable location alerts');
      toggle.disabled = enteringZone || sessionExpired;
    }
    if (!status) return;
    const translated = sessionExpired ? translate('Your session has expired.') : (message ? translate(message) : '');
    if (status.textContent !== translated) status.textContent = translated;
    status.hidden = !message;
  }

  function rememberZone(id, message = '') {
    currentZone = id;
    currentArrivalMessage = message;
  }

  function distanceToZone(coords, zone) {
    const radians = degrees => degrees * Math.PI / 180;
    const deltaLat = radians(zone.lat - coords.latitude);
    const deltaLng = radians(zone.lng - coords.longitude);
    const arc = Math.sin(deltaLat / 2) ** 2 + Math.cos(radians(coords.latitude)) *
      Math.cos(radians(zone.lat)) * Math.sin(deltaLng / 2) ** 2;
    return 12742000 * Math.asin(Math.sqrt(Math.min(1, arc)));
  }

  function clearArrivalCandidate() {
    if (arrivalCandidate) window.clearTimeout(arrivalCandidate.timer);
    arrivalCandidate = null;
  }

  function findArrivalZone(nearby, accuracy) {
    const margin = accuracy <= 100 ? Math.min(accuracy, 40) : accuracy;
    return nearby.filter(({ zone, distance }) => distance + margin <= zone.radius)
      .sort((a, b) => a.distance - b.distance)[0];
  }

  function hasDeparted(distance, accuracy, zone) {
    return distance - accuracy > zone.radius + 40;
  }

  function requestArrivalConfirmation(candidate, delay) {
    candidate.timer = window.setTimeout(() => {
      if (candidate !== arrivalCandidate) return;
      geolocation.getCurrentPosition(position => {
        if (candidate !== arrivalCandidate) return;
        if (position.timestamp <= candidate.firstReading) {
          retryArrivalConfirmation(candidate);
          return;
        }
        checkPosition(position);
      }, error => {
        if (candidate !== arrivalCandidate) return;
        if (error.code !== 1) {
          retryArrivalConfirmation(candidate);
          return;
        }
        clearArrivalCandidate();
        handleLocationError(error);
      }, watchOptions);
    }, delay);
  }

  function retryArrivalConfirmation(candidate) {
    if (!candidate.retried) {
      candidate.retried = true;
      requestArrivalConfirmation(candidate, confirmationRetryDelay);
      return;
    }
    clearArrivalCandidate();
    handleLocationError({});
  }

  function checkZonePayment(zone, immediate = false) {
    enteringZone = true;
    updateLocationControl('Checking whether parking payment is needed…');
    load({ action: 'zone', lot_id: zone.id }).then(result => {
      enteringZone = false;
      if (sessionExpired) return;
      if (locationEnabled) {
        const arrivalStatus = result?.arrival_status;
        const message = {
          reminded: 'Your parking reminder is in Notifications.',
          covered: 'You already have parking coverage here.',
          free: 'Parking is free here today.',
        }[arrivalStatus];
        if (message) rememberZone(zone.id, message);
        updateLocationControl(message || 'Could not check parking payment. MyPark will check again when your location updates.');
        if (immediate) {
          const details = {
            reminded: 'You are near {location}. If you parked here, start a parking session and pay in MyPark.',
            covered: 'You already have parking coverage at {location}.',
            free: 'Parking is free at {location} today.',
          }[arrivalStatus];
          if (details) {
            showLocationToast(translate(details, { location: zone.name }), arrivalStatus === 'reminded' ? 'warning' : 'info', zone.id);
          } else {
            suggestParking(zone);
          }
        }
      }
      if (result) markVisible();
    });
  }

  function suggestParking(zone = null) {
    if (!zone) {
      showLocationToast(translate('Could not find your location. Choose where you parked.'), 'info');
      return;
    }
    showLocationToast(translate('Nearest paid parking: {location}. Open parking details if you parked there.', { location: zone.name }), 'info', zone.id);
  }

  function checkPosition({ coords, timestamp }) {
    if (!locationEnabled || document.hidden || enteringZone) return;
    const accuracy = coords.accuracy;
    const immediate = checkOnEnable;
    checkOnEnable = false;
    const nearby = zones.map(zone => ({ zone, distance: distanceToZone(coords, zone) }));
    if (!Number.isFinite(accuracy) || accuracy < 0 || accuracy > Math.max(...zones.map(zone => zone.radius))) {
      if (immediate) suggestParking();
      clearArrivalCandidate();
      updateLocationControl('Turn on precise location so MyPark can check which parking area you are in.');
      return;
    }
    const previous = nearby.find(item => item.zone.id === currentZone);
    if (previous && hasDeparted(previous.distance, accuracy, previous.zone)) rememberZone(null);

    const closest = findArrivalZone(nearby, accuracy);
    if (immediate && (!closest || coords.speed > 3)) {
      const nearest = nearby.reduce((best, item) => item.distance < best.distance ? item : best);
      suggestParking(nearest.zone);
    }
    if (!closest) {
      clearArrivalCandidate();
      const nearParking = nearby.some(({ zone, distance }) => distance - accuracy <= zone.radius);
      updateLocationControl(nearParking
        ? 'Turn on precise location so MyPark can check which parking area you are in.'
        : 'No parking location is within your current location range.');
      return;
    }
    const { zone } = closest;
    if (zone.id === currentZone) {
      clearArrivalCandidate();
      updateLocationControl(currentArrivalMessage || 'Location alerts are on.');
      return;
    }
    if (coords.speed > 3) {
      clearArrivalCandidate();
      updateLocationControl('MyPark checks for parking once you stop moving.');
      return;
    }
    if (immediate) {
      clearArrivalCandidate();
      checkZonePayment(zone, true);
      return;
    }
    if (arrivalCandidate?.id !== zone.id) {
      clearArrivalCandidate();
      const candidate = { id: zone.id, confirmAfter: Date.now() + arrivalDelay, firstReading: timestamp };
      arrivalCandidate = candidate;
      updateLocationControl('Confirming your arrival at a parking location…');
      requestArrivalConfirmation(candidate, arrivalDelay);
      return;
    }
    if (timestamp <= arrivalCandidate.firstReading || Date.now() < arrivalCandidate.confirmAfter) {
      return;
    }
    clearArrivalCandidate();
    checkZonePayment(zone);
  }

  function handleLocationError(error) {
    if (checkOnEnable) {
      checkOnEnable = false;
      suggestParking();
    }
    if (error.code === 1) {
      setLocationEnabled(false, 'Allow location access in your browser to use these alerts.');
    } else {
      updateLocationControl('Location is unavailable. Turn on location on your device to resume parking alerts.');
    }
  }

  function stopPositionWatch() {
    clearArrivalCandidate();
    if (positionWatch === null) return;
    geolocation.clearWatch(positionWatch);
    positionWatch = null;
  }

  function syncPositionWatch() {
    if (sessionExpired || !realGpsAvailable || !locationEnabled || document.hidden) {
      stopPositionWatch();
      return;
    }
    if (positionWatch !== null) return;
    updateLocationControl(locatingMessage);
    const watch = geolocation.watchPosition(position => {
      if (positionWatch === watch) checkPosition(position);
    }, error => {
      if (positionWatch === watch && !enteringZone && (error.code === 1 || !arrivalCandidate)) handleLocationError(error);
    }, watchOptions);
    positionWatch = watch;
  }

  function applyLocationPreference(enabled, message = '') {
    locationEnabled = enabled;
    if (!enabled) {
      checkOnEnable = false;
      rememberZone(null);
    }
    updateLocationControl(message);
    syncPositionWatch();
  }

  function setLocationEnabled(enabled, message = '') {
    const value = enabled ? '1' : '0';
    try { localStorage.setItem(locationKey, value); } catch (_) {
      try { sessionStorage.setItem(locationKey, value); } catch (_) {}
    }
    applyLocationPreference(enabled, message);
  }

  stopLocationAlerts = () => {
    stopPositionWatch();
    updateLocationControl();
  };
  if (!realGpsAvailable) {
    updateLocationControl(!zones.length ? 'No paid parking locations are mapped yet.' : 'Location alerts require HTTPS or localhost and a browser with location access.');
    return;
  }
  if (toggle) {
    toggle.hidden = false;
    updateLocationControl(locationEnabled ? locatingMessage : '');
    toggle.addEventListener('click', () => {
      checkOnEnable = !locationEnabled;
      setLocationEnabled(!locationEnabled);
    });
  }
  window.addEventListener('storage', event => {
    if (event.key === locationKey) applyLocationPreference(event.newValue === '1');
  });
  document.addEventListener('visibilitychange', syncPositionWatch);
  window.addEventListener('pagehide', stopPositionWatch);
  window.addEventListener('pageshow', syncPositionWatch);

  syncPositionWatch();
})();
