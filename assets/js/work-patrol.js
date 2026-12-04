'use strict';

document.querySelectorAll('[data-patrol-route]').forEach((route) => {
  const button = route.querySelector('[data-patrol-replay]');
  if (!button) return;
  const points = JSON.parse(route.querySelector('[data-replay-points]').textContent);
  const dot = route.querySelector('[data-replay-position]');
  let index = 0;
  let playback;
  function step() {
    const [x, y] = points[index++];
    dot.setAttribute('cx', x);
    dot.setAttribute('cy', y);
    dot.removeAttribute('hidden');
    if (index === points.length) {
      clearInterval(playback);
      playback = null;
      index = 0;
      button.textContent = 'Play simulated route';
    }
  }
  button.addEventListener('click', () => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
      step();
      button.textContent = index ? 'Next route point' : 'Play simulated route';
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
