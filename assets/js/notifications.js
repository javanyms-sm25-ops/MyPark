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
      const link = document.createElement('a');
      link.href = 'pages/parking/parking-details.php?lot_id=' + notice.arrival_lot_id;
      link.textContent = translate('View parking details');
      options.action = link;
    }
    window.MyParkToast?.show(notice.message, success ? 'success' : 'warning', options);
  }

  function load(fields) {
    queue = queue.then(async () => {
      const options = { cache: 'no-store', signal: AbortSignal.timeout?.(8000) };
      if (fields) {
        options.method = 'POST';
        options.body = new URLSearchParams({ ...fields, csrf: menu.dataset.csrf });
      }
      const response = await fetch(endpoint, options);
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
      return true;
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
    if (!document.hidden) load().then(ok => { if (ok) markVisible(); });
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
  refresh();
  window.setInterval(refresh, 15000);
  window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
  document.addEventListener('visibilitychange', refresh);

  if (!menu.hasAttribute('data-zones')) return;
  const zones = JSON.parse(menu.dataset.zones);
  const geolocation = navigator.geolocation;
  const toggle = document.querySelector('[data-location-alert-toggle]');
  const status = document.querySelector('[data-location-alert-status]');
  const checkLocation = document.querySelector('[data-location-alert-check]');
  const arrivalZone = zones.find(zone => zone.arrival);
  const demo = document.querySelector('[data-arrival-demo]');
  const realGpsAvailable = window.isSecureContext && Boolean(geolocation) && zones.length > 0;
  let demoEnabled = false;
  const locatingMessage = 'Checking your location…';
  const arrivalDelay = 20000;
  const watchOptions = { enableHighAccuracy: true, maximumAge: 10000, timeout: 15000 };
  let arrivalCandidate = null;
  const locationKey = 'mypark:zone-alerts:' + menu.dataset.user;
  let locationEnabled = false;
  let currentZone = null;
  let positionWatch = null;
  let enteringZone = false;
  let manualCheck = null;

  try {
    locationEnabled = sessionStorage.getItem(locationKey) === '1';
    currentZone = Number(sessionStorage.getItem(locationKey + ':current')) || null;
  } catch (_) {
    // The control still works while the current page remains open.
  }

  function updateLocationControl(message = '') {
    if (toggle) {
      toggle.textContent = translate(locationEnabled ? 'Disable location alerts' : 'Enable location alerts');
      toggle.disabled = demoEnabled;
    }
    if (checkLocation) {
      checkLocation.hidden = !realGpsAvailable || !locationEnabled || !arrivalZone || demoEnabled;
      checkLocation.disabled = Boolean(manualCheck || enteringZone);
    }
    if (!status) return;
    const translated = message ? translate(message) : '';
    if (status.textContent !== translated) status.textContent = translated;
    status.hidden = !message;
  }

  function rememberZone(id) {
    currentZone = id;
    try {
      if (id === null) sessionStorage.removeItem(locationKey + ':current');
      else sessionStorage.setItem(locationKey + ':current', String(id));
    } catch (_) {}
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

  function findArrivalZone(nearby, accuracy, arrivalOnly) {
    return nearby.filter(({ zone, distance }) => {
      if (arrivalOnly && !zone.arrival) return false;
      const margin = zone.arrival && accuracy <= 100 ? Math.min(accuracy, 40) : accuracy;
      return distance + margin <= zone.radius;
    }).sort((a, b) => a.distance - b.distance)[0];
  }

  function hasDeparted(distance, accuracy, zone) {
    return distance - accuracy > zone.radius + 40;
  }

  function checkPosition({ coords }, confirmedArrival = null, manual = false) {
    if (demoEnabled || !locationEnabled || document.hidden || enteringZone || manualCheck) return;
    const accuracy = coords.accuracy;
    const nearby = zones.map(zone => ({ zone, distance: distanceToZone(coords, zone) }));
    if (!Number.isFinite(accuracy) || accuracy < 0 || accuracy > Math.max(...zones.map(zone => zone.radius))) {
      clearArrivalCandidate();
      updateLocationControl('Your location is too approximate. Try Check my location with precise location enabled.');
      return;
    }
    const previous = nearby.find(item => item.zone.id === currentZone);
    if (previous && hasDeparted(previous.distance, accuracy, previous.zone)) rememberZone(null);

    const closest = findArrivalZone(nearby, accuracy, manual);
    if (!closest) {
      clearArrivalCandidate();
      const nearParking = nearby.some(({ zone, distance }) => zone.arrival && distance - accuracy <= zone.radius);
      updateLocationControl(nearParking
        ? 'Your location is too approximate. Try Check my location with precise location enabled.'
        : arrivalZone ? 'No parking location is within your current location range.' : 'Location alerts are on.');
      return;
    }
    const { zone } = closest;
    if (zone.id === currentZone) {
      clearArrivalCandidate();
      updateLocationControl(zone.arrival ? 'Your parking reminder is in Notifications.' : 'Location alerts are on.');
      return;
    }
    if (zone.arrival && coords.speed > 3) {
      clearArrivalCandidate();
      updateLocationControl('Check your location again once you have stopped.');
      return;
    }
    if (zone.arrival && !manual && zone.id !== confirmedArrival) {
      if (arrivalCandidate?.id === zone.id) return;
      clearArrivalCandidate();
      const candidate = { id: zone.id };
      arrivalCandidate = candidate;
      updateLocationControl('Confirming your arrival at a parking location…');
      candidate.timer = window.setTimeout(() => {
        geolocation.getCurrentPosition(position => {
          if (arrivalCandidate !== candidate) return;
          clearArrivalCandidate();
          checkPosition(position, zone.id);
        }, error => {
          if (arrivalCandidate !== candidate) return;
          clearArrivalCandidate();
          handleLocationError(error);
        }, watchOptions);
      }, arrivalDelay);
      return;
    }
    clearArrivalCandidate();
    enteringZone = true;
    updateLocationControl(zone.arrival ? 'Saving your parking reminder…' : 'Location alerts are on.');
    load({ action: 'zone', lot_id: zone.id }).then(ok => {
      enteringZone = false;
      if (locationEnabled && ok) rememberZone(zone.id);
      if (locationEnabled && !demoEnabled) {
        updateLocationControl(ok
          ? (zone.arrival ? 'Your parking reminder is in Notifications.' : 'Location alerts are on.')
          : 'Could not save the reminder. Try Check my location again.');
      }
      if (ok) markVisible();
    });
  }

  function handleLocationError(error) {
    if (error.code === 1) {
      setLocationEnabled(false, 'Allow location access in your browser to use these alerts.');
    } else {
      updateLocationControl('Location is unavailable. Turn on device location and try Check my location.');
    }
  }

  function stopPositionWatch() {
    clearArrivalCandidate();
    manualCheck = null;
    if (positionWatch === null) return;
    geolocation.clearWatch(positionWatch);
    positionWatch = null;
  }

  function syncPositionWatch() {
    if (!realGpsAvailable || demoEnabled || !locationEnabled || document.hidden) {
      stopPositionWatch();
      return;
    }
    if (positionWatch !== null) return;
    updateLocationControl(locatingMessage);
    const watch = geolocation.watchPosition(position => {
      if (positionWatch === watch) checkPosition(position);
    }, error => {
      if (positionWatch === watch && !manualCheck && !enteringZone) handleLocationError(error);
    }, watchOptions);
    positionWatch = watch;
  }

  function setLocationEnabled(enabled, message = '') {
    locationEnabled = enabled;
    try { sessionStorage.setItem(locationKey, enabled ? '1' : '0'); } catch (_) {}
    if (!enabled) rememberZone(null);
    syncPositionWatch();
    updateLocationControl(message);
  }

  if (demo) {
    const demoToggle = demo.querySelector('[data-arrival-demo-toggle]');
    const controls = demo.querySelector('[data-arrival-demo-controls]');
    const selector = demo.querySelector('[data-arrival-demo-location]');
    const arrive = demo.querySelector('[data-arrival-demo-arrive]');
    const depart = demo.querySelector('[data-arrival-demo-depart]');
    const demoStatus = demo.querySelector('[data-arrival-demo-status]');
    let demoZone = null;
    let request = null;
    let sequence = 0;

    function renderDemo(message = '', values = {}) {
      controls.hidden = !demoEnabled;
      selector.disabled = Boolean(demoZone || request);
      arrive.disabled = !selector.value || Boolean(demoZone || request);
      depart.disabled = !demoZone || Boolean(request);
      if (message) demoStatus.textContent = translate(message, values);
    }

    demo.hidden = false;
    demoToggle.checked = false;
    renderDemo();
    demoToggle.addEventListener('change', () => {
      demoEnabled = demoToggle.checked;
      request?.abort();
      request = null;
      demoZone = null;
      demoStatus.textContent = '';
      syncPositionWatch();
      updateLocationControl(demoEnabled ? 'Real GPS is paused during Demo Mode.'
        : locationEnabled ? locatingMessage : '');
      renderDemo();
    });
    selector.addEventListener('change', () => {
      demoStatus.textContent = '';
      renderDemo();
    });
    arrive.addEventListener('click', async () => {
      if (!demoEnabled || demoZone || request) return;
      const selected = zones.find(zone => zone.arrival && String(zone.id) === selector.value);
      if (!selected) return;
      const coords = { latitude: selected.lat, longitude: selected.lng, accuracy: 5 };
      const match = findArrivalZone([{ zone: selected, distance: distanceToZone(coords, selected) }], coords.accuracy, true);
      if (!match) return;

      const check = new AbortController();
      request = check;
      renderDemo('Checking simulated arrival…');
      try {
        const response = await fetch(endpoint, {
          method: 'POST', cache: 'no-store', signal: check.signal,
          body: new URLSearchParams({ action: 'check_demo_arrival', csrf: menu.dataset.csrf, lot_id: match.zone.id }),
        });
        if (!response.ok) throw new Error('Demo coverage check failed');
        const { covered, location } = await response.json();
        if (request !== check) return;
        demoZone = match.zone;
        const message = covered
          ? 'Demo: Parking is already covered at {location}. No reminder was sent.'
          : 'Demo reminder: You arrived at {location}. Remember to pay for parking.';
        renderDemo(message, { location });
        if (!covered) window.MyParkToast?.show(translate(message, { location }), 'warning', {
          key: announcementPrefix + 'simulated-arrival-' + (++sequence),
          title: translate('Simulated notification'),
        });
      } catch (_) {
        if (request === check) renderDemo('Could not check the simulated arrival. Try again.');
      } finally {
        if (request === check) {
          request = null;
          renderDemo();
        }
      }
    });
    depart.addEventListener('click', () => {
      if (!demoEnabled || !demoZone || request) return;
      const coords = {
        latitude: -demoZone.lat,
        longitude: demoZone.lng > 0 ? demoZone.lng - 180 : demoZone.lng + 180,
        accuracy: 5,
      };
      if (hasDeparted(distanceToZone(coords, demoZone), coords.accuracy, demoZone)) {
        demoZone = null;
        renderDemo('Demo: Departure recorded. You can simulate another arrival.');
      }
    });
  }

  if (!realGpsAvailable) {
    updateLocationControl(!zones.length ? 'No paid parking locations are mapped yet.' : 'Location alerts require HTTPS or localhost and a browser with location access.');
    return;
  }
  if (toggle) {
    toggle.hidden = false;
    updateLocationControl(locationEnabled ? locatingMessage : '');
    toggle.addEventListener('click', () => setLocationEnabled(!locationEnabled,
      locationEnabled ? '' : locatingMessage));
  }
  checkLocation?.addEventListener('click', () => {
    if (demoEnabled || !locationEnabled || document.hidden || enteringZone || manualCheck) return;
    clearArrivalCandidate();
    const request = {};
    manualCheck = request;
    updateLocationControl(locatingMessage);
    geolocation.getCurrentPosition(position => {
      if (manualCheck !== request) return;
      manualCheck = null;
      checkPosition(position, null, true);
    }, error => {
      if (manualCheck !== request) return;
      manualCheck = null;
      handleLocationError(error);
    }, watchOptions);
  });
  document.addEventListener('visibilitychange', syncPositionWatch);
  window.addEventListener('pagehide', stopPositionWatch);
  window.addEventListener('pageshow', syncPositionWatch);

  syncPositionWatch();
})();
