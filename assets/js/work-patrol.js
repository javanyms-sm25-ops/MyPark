'use strict';

document.querySelectorAll('[data-patrol-route]').forEach((route) => {
  const button = route.querySelector('[data-patrol-replay]');
  const paths = JSON.parse(route.querySelector('[data-patrol-coordinates]').textContent);
  const coordinates = paths.flat();
  const canvas = route.querySelector('[data-patrol-map]');
  const frame = route.querySelector('[data-patrol-map-frame]');
  const actions = route.querySelector('[data-patrol-map-actions]');
  const lapCount = route.querySelector('[data-patrol-lap-count]');
  const lapFinishes = JSON.parse(route.querySelector('[data-patrol-lap-finishes]').textContent);
  const playLabel = button.textContent.trim();
  let lastPosition = null;
  let index = 0;
  let playback;
  const message = route.querySelector('[data-patrol-map-message]');
  const fit = route.querySelector('[data-patrol-fit]');
  let moveMarker;
  let stopMapTheme;
  let failed = false;

  if (route.dataset.mapsKey) {
    const fail = () => {
      failed = true;
      clearTimeout(timeout);
      stopMapTheme?.();
      moveMarker = undefined;
      clearInterval(playback);
      frame.hidden = true;
      actions.hidden = true;
      message.textContent = 'Street map could not load. Refresh to try again.';
      message.hidden = false;
    };
    const timeout = setTimeout(fail, 15000);
    window.gm_authFailure = fail;
    window.myParkInitPatrolMap = async () => {
      try {
        const maps = window.google.maps;
        const { ColorScheme } = await maps.importLibrary('core');
        if (failed) return;
        frame.hidden = false;
        stopMapTheme = window.MyParkMapTheme.mount(canvas, ColorScheme, {
          center: coordinates[0],
          zoom: 18,
          maxZoom: 20,
          ...(route.dataset.mapsId ? { mapId: route.dataset.mapsId } : {}),
          gestureHandling: 'cooperative',
          mapTypeControl: false,
          streetViewControl: false,
        }, (map, replacing) => {
          const bounds = new maps.LatLngBounds();
          coordinates.forEach(point => bounds.extend(point));
          const frameRoute = () => {
            if (bounds.getNorthEast().equals(bounds.getSouthWest())) {
              map.setCenter(coordinates[0]);
              map.setZoom(18);
            } else {
              map.fitBounds(bounds, 54);
            }
          };
          fit.onclick = frameRoute;
          if (!replacing) frameRoute();
          const symbol = (color, scale) => ({
            path: maps.SymbolPath.CIRCLE, scale, fillColor: color, fillOpacity: 1,
            strokeColor: '#fff', strokeWeight: 2,
          });
          paths.forEach(path => {
            if (path.length < 2) {
              new maps.Marker({ map, position: path[0], icon: symbol('#146f95', 4), clickable: false });
              return;
            }
            new maps.Polyline({ map, path, strokeColor: '#fff', strokeWeight: 8, clickable: false });
            new maps.Polyline({ map, path, strokeColor: '#146f95', strokeWeight: 5, clickable: false });
          });
          new maps.Marker({
            map, position: coordinates[0], title: 'Route start', icon: symbol('#157854', 6),
          });
          if (button) {
            const marker = new maps.Marker({
              map, icon: symbol('#d95b17', 7), visible: false, zIndex: 100, clickable: false,
            });
            moveMarker = point => {
              marker.setPosition(point);
              marker.setVisible(true);
            };
            if (lastPosition !== null) moveMarker(lastPosition);
          }
          maps.event.addListenerOnce(map, 'tilesloaded', () => {
            if (failed) return;
            clearTimeout(timeout);
            message.hidden = true;
            actions.hidden = false;
          });
        }, fail);
      } catch (_) {
        fail();
      }
    };
    const script = document.createElement('script');
    const params = new URLSearchParams({
      key: route.dataset.mapsKey, v: 'weekly', loading: 'async', callback: 'myParkInitPatrolMap',
      auth_referrer_policy: 'origin', region: 'MY',
      language: document.documentElement.lang === 'zh-Hans' ? 'zh-CN' : document.documentElement.lang || 'en',
    });
    script.src = 'https://maps.googleapis.com/maps/api/js?' + params;
    script.async = true;
    script.addEventListener('error', fail, { once: true });
    document.head.append(script);
  }

  function step() {
    lastPosition = coordinates[index];
    moveMarker?.(lastPosition);
    if (index === 0 || lapFinishes.includes(index)) {
      const completed = lapFinishes.filter(finish => finish <= index).length;
      lapCount.textContent = `${completed} / ${lapFinishes.length} estimated loops`;
    }
    index++;
    if (index === coordinates.length) {
      clearInterval(playback);
      playback = null;
      index = 0;
      button.textContent = playLabel;
    }
  }
  button.addEventListener('click', () => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
      step();
      button.textContent = index ? 'Next route point' : playLabel;
      return;
    }
    if (playback) {
      clearInterval(playback);
      playback = null;
      button.textContent = 'Resume playback';
      return;
    }
    playback = setInterval(step, 220);
    button.textContent = 'Pause playback';
    step();
  });
});

document.querySelectorAll('[data-patrol]').forEach((panel) => {
  const feedback = panel.querySelector('[data-patrol-feedback]');
  const status = panel.querySelector('[data-patrol-status]');
  const stats = panel.querySelector('[data-patrol-stats]');
  const attendanceNotice = panel.querySelector('[data-patrol-ineligible]');
  const controls = [...panel.querySelectorAll('button')];
  const form = panel.querySelector('[data-patrol-inspect]');
  const modeButtons = [...panel.querySelectorAll('[data-patrol-mode]')];
  const pause = panel.querySelector('[data-patrol-action="pause"]');
  const finish = panel.querySelector('[data-patrol-action="finish"]');
  const geo = navigator.geolocation;
  if (!window.crypto?.getRandomValues) {
    status.textContent = 'Open MyPark on HTTPS or localhost to use Smart Patrol.';
    modeButtons.forEach((button) => { button.disabled = true; });
    return;
  }
  const device = [...crypto.getRandomValues(new Uint8Array(32))].map((n) => n.toString(16).padStart(2, '0')).join('');
  let state = JSON.parse(panel.querySelector('[data-patrol-initial]').textContent);
  let running = false;
  let busy = false;
  let timer;
  let watch;
  let latest;
  let leaseTimer;

  function request(action, fields = {}, keepalive = false) {
    const body = new URLSearchParams({ csrf: panel.dataset.token, device, id: state.id ?? '', action, ...fields });
    return fetch(panel.dataset.endpoint, { method: 'POST', body, keepalive }).then(async (res) => {
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Smart Patrol could not update.');
      return data;
    });
  }

  function render() {
    panel.dataset.patrolState = state.state;
    let tone = 'neutral';
    let label = 'Location sharing off';
    if (state.state === 'active') {
      if (state.simulated) label = 'Simulated patrol is active';
      else if (!running) label = 'Open patrol · Return to the recording tab or finish here';
      else if (state.mode === 'manual') label = 'Patrol active · GPS off';
      else {
        label = state.sharing ? 'Sharing work location' : 'Waiting for a reliable location reading';
        tone = state.sharing ? 'success' : 'warning';
      }
    } else if (state.state === 'paused') {
      label = 'Patrol paused · Sharing off';
      tone = 'warning';
    } else if (state.state === 'finished') label = 'Patrol finished · Sharing off';
    else if (!state.eligible && !attendanceNotice) label = 'Check My Attendance to continue';
    status.dataset.tone = tone;
    if (attendanceNotice) attendanceNotice.hidden = state.eligible;
    if (status.textContent !== label) status.textContent = label;
    stats.textContent = state.id ? `Duration ${Math.floor(state.seconds / 60)} min · Estimated distance ${state.metres} m` : '';
    stats.hidden = !state.id;
    modeButtons.forEach((button) => {
      const gps = button.dataset.patrolMode === 'gps';
      button.hidden = state.state === 'active';
      button.disabled = busy || !state.eligible || (gps && !geo);
      button.textContent = state.state === 'paused'
        ? (gps ? 'Resume and share location' : 'Resume without GPS')
        : (gps ? 'Share work location' : 'Continue without GPS');
    });
    pause.hidden = !running;
    finish.hidden = !state.id || state.state === 'finished';
    form.hidden = !running;
    for (const button of controls.filter((b) => !modeButtons.includes(b))) button.disabled = busy;
  }

  function stopCapture() {
    running = false;
    clearInterval(timer);
    clearTimeout(leaseTimer);
    if (watch !== undefined) geo.clearWatch(watch);
    watch = undefined;
    latest = null;
  }

  async function stop(action) {
    stopCapture();
    if (state.id) state = { ...state, state: 'paused', sharing: false };
    render();
    try {
      state = await request(action, {}, true);
    } catch (error) {
      feedback.textContent = error.message;
    }
    render();
  }

  async function tick() {
    if (!running || document.hidden) return;
    try {
      const data = await request('tick', latest || {});
      if (!running) return;
      state = data;
      clearTimeout(leaseTimer);
      leaseTimer = setTimeout(() => void stop('pause'), state.lease * 1000);
      if (state.state !== 'active') stopCapture();
      render();
    } catch (error) {
      feedback.textContent = error.message;
      await stop('pause');
    }
  }

  async function start(mode) {
    if (busy || document.hidden) return;
    busy = true;
    render();
    feedback.textContent = '';
    try {
      state = await request(state.state === 'paused' ? 'resume' : 'start', { mode });
      running = state.state === 'active';
      if (document.hidden) {
        await stop('pause');
        return;
      }
      leaseTimer = setTimeout(() => void stop('pause'), state.lease * 1000);
      if (mode === 'gps') {
        watch = geo.watchPosition(({ coords, timestamp }) => {
          if (!running || document.hidden) return;
          latest = { lat: coords.latitude, lng: coords.longitude, accuracy: coords.accuracy, captured_at: Math.floor(timestamp / 1000) };
        }, () => {
          feedback.textContent = 'Location unavailable. Resume without GPS to continue recording inspections.';
          if (running) void stop('pause');
        }, { enableHighAccuracy: true, maximumAge: 0, timeout: 14000 });
      }
      timer = setInterval(tick, 10000);
    } catch (error) {
      feedback.textContent = error.message;
      if (running) await stop('pause');
    } finally {
      busy = false;
      render();
    }
  }

  modeButtons.forEach((button) => button.addEventListener('click', () => void start(button.dataset.patrolMode)));
  pause.addEventListener('click', () => void stop('pause'));
  finish.addEventListener('click', async () => {
    await stop('finish');
    if (!state.id) location.reload();
  });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      if (!running && !busy) request('status').then((result) => { if (!running && !busy) { state = result; render(); } }).catch(() => {});
    } else if (running) void stop('pause');
  });
  window.addEventListener('pagehide', () => { if (running) void stop('pause'); });
  navigator.permissions?.query({ name: 'geolocation' }).then((permission) => {
    permission.addEventListener('change', () => {
      if (permission.state !== 'granted' && state.mode === 'gps' && running) void stop('pause');
    });
  }).catch(() => {});
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy || !running || document.hidden) return;
    busy = true;
    render();
    try {
      const plate = new FormData(form).get('plate');
      const requestKey = crypto.randomUUID().replaceAll('-', '');
      const result = await request('inspect', { plate, request: requestKey });
      feedback.textContent = result.inspection;
      form.reset();
    } catch (error) {
      feedback.textContent = error.message;
    } finally {
      busy = false;
      render();
    }
  });
  render();
  request('status').then((result) => { if (!running && !busy) { state = result; render(); } }).catch((error) => { feedback.textContent = error.message; });
});
