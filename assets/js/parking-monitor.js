(() => {
  const monitor = document.querySelector('[data-parking-monitor]');
  if (!monitor) return;

  const text = window.MyParkLocale?.text ?? (message => message);
  const statusLabels = { available: 'Available', occupied: 'Occupied', reserved: 'Reserved', held: 'Checkout hold', unavailable: 'Unavailable' };
  const bayTypes = { regular: 'Zone A (uncovered)', zone_b: 'Zone B (covered)', oku: 'OKU parking' };
  const unavailableHint = 'This bay has an active session or reservation. Wait for it to end.';
  const layoutChanged = 'The parking layout changed. Reload it before saving.';
  const dateFormat = new Intl.DateTimeFormat(document.documentElement.lang || 'en-MY', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kuala_Lumpur', hour12: false
  });
  const formatTime = value => value ? dateFormat.format(new Date(value)) + ' MYT' : '—';
  const placeText = (selector, value, within = monitor) => {
    const element = within.querySelector(selector);
    if (element) element.textContent = value;
  };
  const setHidden = (selector, hidden, within = monitor) => {
    const element = within.querySelector(selector);
    if (element) element.hidden = hidden;
  };

  let currentBay = null;
  let baySessions = {};
  let bayReservations = {};
  let blockedBays = new Set();
  const lastRows = new Map();
  let layout = null;
  let hasLiveData = false;
  let liveUnavailable = false;
  const refresh = monitor.querySelector('[data-monitor-refresh]');
  const freshness = monitor.querySelector('[data-monitor-freshness]');
  const occupancy = monitor.querySelector('[data-monitor-occupancy]');
  const freshLabel = freshness?.textContent;
  if (refresh) {
    refresh.hidden = false;
    refresh.addEventListener('click', () => monitor.querySelector('[data-space-refresh]')?.click());
  }
  const maintenance = monitor.querySelector('[data-monitor-maintenance]');
  const choice = maintenance?.elements.space_id;
  const condition = maintenance?.elements.state;
  const maintenanceButton = maintenance?.querySelector('button');
  const maintenanceHint = maintenance?.querySelector('[data-monitor-maintenance-hint]');

  function updateMaintenance(adjustTargetStatus = false) {
    if (!choice) return;
    const bay = layout?.bays.find(item => item.id === choice.value);
    if (adjustTargetStatus && bay) condition.value = bay.status === 'unavailable' ? 'available' : 'unavailable';
    const busy = bay && (bay.status === 'occupied' || bay.status === 'held' || blockedBays.has(bay.id));
    const stale = hasLiveData && Number(maintenance.elements.revision.value) !== layout?.revision;
    maintenanceHint.textContent = text(liveUnavailable ? 'Refresh availability before changing a bay.' : stale ? layoutChanged : unavailableHint);
    maintenanceHint.hidden = !busy && !stale && !liveUnavailable;
    maintenanceButton.disabled = busy || stale || liveUnavailable;
  }

  choice?.addEventListener('change', () => updateMaintenance(true));

  function inspect(bay) {
    setHidden('[data-inspect-empty]', !!bay);
    setHidden('[data-inspect-detail]', !bay);
    if (!bay) return;
    const info = baySessions[bay.id];
    const next = bayReservations[bay.id];
    const badge = monitor.querySelector('[data-inspect-status]');
    badge.textContent = text(statusLabels[bay.status] ?? 'Unavailable');
    badge.dataset.monitorStatus = bay.status;
    placeText('[data-inspect-id]', bay.id);
    placeText('[data-inspect-row]', bay.row);
    placeText('[data-inspect-type]', text(bayTypes[bay.type] ?? 'Parking bay'));
    monitor.querySelectorAll('[data-inspect-session]').forEach(node => { node.hidden = !info; });
    placeText('[data-inspect-plate]', info?.plate ?? '—');
    const lookup = monitor.querySelector('[data-inspect-lookup]');
    if (lookup) {
      lookup.hidden = !info?.plate;
      if (info?.plate) lookup.href = 'staff/dashboard.php?' + new URLSearchParams({
        page: 'vehicles', plate: info.plate, lot_id: monitor.querySelector('[data-parking-space-map]').dataset.lot,
      });
    }
    placeText('[data-inspect-end]', formatTime(info?.endsAt));
    placeText('[data-inspect-reference]', info ? '#' + info.id : '—');
    setHidden('[data-inspect-upcoming]', !next);
    placeText('[data-inspect-next-reservation]', next ? formatTime(next.startsAt) : '—');
    setHidden('[data-monitor-maintenance-link]', !maintenance || bay.status === 'occupied' || bay.status === 'held' || blockedBays.has(bay.id));
  }

  monitor.addEventListener('parking:space', event => {
    currentBay = event.detail?.bay ?? null;
    inspect(currentBay);
    if (currentBay && choice && [...choice.options].some(option => option.value === currentBay.id) && choice.value !== currentBay.id) {
      choice.value = currentBay.id;
      updateMaintenance(true);
    }
  });
  monitor.querySelector('[data-monitor-maintenance-link]')?.addEventListener('click', event => {
    if (event.currentTarget.hidden) return;
    const disclosure = monitor.querySelector('#manage-bay');
    disclosure.open = true;
  });

  function renderSessions(rows, count, upcoming = false) {
    const kind = upcoming ? 'upcoming' : 'session';
    const prefix = upcoming ? 'upcoming-' : '';
    placeText(`[data-monitor-${kind}-count]`, String(count));
    setHidden(`[data-monitor-${prefix}empty]`, count !== 0);
    setHidden(`[data-monitor-${prefix}limit]`, count <= rows.length);
    setHidden(`[data-monitor-${prefix}table]`, !rows.length);
    const fingerprint = JSON.stringify(rows);
    if (fingerprint === lastRows.get(kind)) return;
    lastRows.set(kind, fingerprint);
    const body = monitor.querySelector(upcoming ? '[data-monitor-upcoming]' : '[data-monitor-sessions]');
    body.replaceChildren(...rows.map(row => {
      const line = document.createElement('tr');
      const bay = document.createElement('th');
      bay.scope = 'row';
      bay.append(row.spaceId ?? '—');
      const type = document.createElement('small');
      type.textContent = text(bayTypes[row.type] ?? 'Parking bay');
      bay.append(type);
      line.append(bay);
      const times = upcoming ? [formatTime(row.startsAt), formatTime(row.endsAt)] : [formatTime(row.endsAt)];
      [row.plate, ...times, '#' + row.id].forEach(value => {
        const cell = document.createElement('td');
        cell.textContent = value;
        line.append(cell);
      });
      return line;
    }));
  }

  function renderPortfolio(rows) {
    const select = monitor.querySelector('.parking-monitor-location select');
    const previous = select.value;
    if (rows.length !== select.options.length || rows.some((site, i) => String(site.id) !== select.options[i]?.value)) {
      select.replaceChildren(...rows.map(site => new Option(site.name, String(site.id))));
      if ([...select.options].some(option => option.value === previous)) select.value = previous;
    }
    const sites = new Map(rows.map(site => [String(site.id), site]));
    monitor.querySelectorAll('[data-monitor-site]').forEach(link => {
      const site = sites.get(link.dataset.monitorSite);
      link.closest('li').hidden = !site;
      if (!site) return;
      placeText('[data-site-usage]', site.usage === null ? '—' : site.usage + '%', link);
      placeText('[data-site-available]', site.available ?? '—', link);
      setHidden('[data-site-busy]', (site.usage ?? 0) < 85, link);
    });
  }

  monitor.addEventListener('parking:availability', event => {
    const { operations, location } = event.detail ?? {};
    if (!operations || !location) return;
    const wasInitial = !hasLiveData;
    hasLiveData = true;
    liveUnavailable = false;
    const checkedAt = event.detail.checkedAt;
    const checked = monitor.querySelector('[data-monitor-checked]');
    if (checked && checkedAt && Number.isFinite(Date.parse(checkedAt))) {
      checked.dateTime = checkedAt;
      checked.textContent = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {
        timeStyle: 'medium', timeZone: 'Asia/Kuala_Lumpur', hour12: false,
      }).format(new Date(checkedAt)) + ' MYT';
    }
    if (freshness.textContent !== freshLabel) freshness.textContent = freshLabel;
    placeText('[data-monitor-upcoming-hour]', operations.upcomingNextHour ?? 0);
    layout = event.detail.layout;
    baySessions = operations.baySessions ?? {};
    bayReservations = operations.bayReservations ?? {};
    blockedBays = new Set(operations.blockedBays ?? []);
    setHidden('[data-monitor-data]', false);
    setHidden('[data-monitor-restricted]', true);
    ['available', 'occupied', 'held', 'unavailable'].forEach(metric => {
      placeText('[data-monitor-metric="' + metric + '"]', location[metric] ?? '—');
    });
    placeText('[data-monitor-metric="usage"]', location.usage === null ? '—' : location.usage + '%');
    if (occupancy) {
      occupancy.hidden = location.usage === null;
      occupancy.value = location.usage ?? 0;
    }
    placeText('[data-monitor-overall]', operations.overallUsage === null ? '—' : operations.overallUsage + '%');
    setHidden('[data-monitor-partial-capacity]', !operations.missingCapacity);
    setHidden('[data-monitor-inspection]', layout === null);
    monitor.querySelector('.parking-monitor-stage').classList.toggle('parking-monitor-stage--summary', layout === null);
    renderPortfolio(operations.locations);
    renderSessions(operations.sessions, operations.sessionCount);
    renderSessions(operations.upcoming ?? [], operations.upcomingCount ?? 0, true);
    if (currentBay) {
      currentBay = layout?.bays.find(item => item.id === currentBay.id) ?? null;
      inspect(currentBay);
    }
    if (choice) {
      const latest = new Map(layout?.bays.map(bay => [bay.id, bay.status]) ?? []);
      [...choice.options].slice(1).forEach(option => {
        if (!latest.has(option.value)) return;
        option.textContent = option.value + ' · ' + text(statusLabels[latest.get(option.value)]);
      });
      updateMaintenance(wasInitial && !condition.value);
    }
  });
  monitor.addEventListener('parking:availability-error', event => {
    liveUnavailable = true;
    if (freshness) freshness.textContent = text('Live updates paused. Showing the last checked availability.');
    updateMaintenance();
    if (![401, 403, 404].includes(event.detail?.httpStatus)) return;
    setHidden('[data-monitor-data]', true);
    setHidden('[data-monitor-restricted]', false);
  });

  const generate = monitor.querySelector('[data-monitor-template]');
  if (generate) {
    generate.hidden = false;
    generate.addEventListener('click', () => {
      const field = monitor.querySelector('#parking-layout-csv');
      if (field.value.trim() !== '') {
        field.focus();
        return;
      }
      const capacity = Number(generate.dataset.capacity);
      const oku = Number(generate.dataset.oku);
      const columns = Math.ceil(Math.sqrt(capacity * 1.4));
      const rows = Math.ceil(capacity / columns);
      const pitchX = 940 / columns;
      const pitchY = 940 / rows;
      const lines = ['Bay,Row,Type,X,Y,Width,Depth,Rotation'];
      for (let i = 0; i < capacity; i++) {
        const index = i + 1;
        const row = Math.floor(i / columns);
        const isOku = index > capacity - oku;
        const id = isOku ? 'OKU-' + (index - capacity + oku) : 'A' + String(index).padStart(2, '0');
        const x = Math.floor(30 + i % columns * pitchX);
        const y = Math.floor(30 + row * pitchY);
        const width = Math.floor(pitchX * 0.83);
        const depth = Math.floor(pitchY * 0.6);
        lines.push([id, 'Row ' + (row + 1), isOku ? 'oku' : generate.dataset.zone, x, y, width, depth, 0].join(','));
      }
      field.value = lines.join('\n');
      field.dispatchEvent(new Event('input', { bubbles: true }));
      setHidden('[data-monitor-template-note]', false);
      monitor.querySelector('[data-layout-editor] input[type="file"]').focus();
    });
  }
})();
