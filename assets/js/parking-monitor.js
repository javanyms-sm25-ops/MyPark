(() => {
  function mountLocationPicker(form) {
    if (!form) return () => {};

    const select = form.elements.lot_id;
    const toggle = form.querySelector('#monitor-location-toggle');
    const popup = form.querySelector('#monitor-location-options');
    const search = form.querySelector('[data-location-search]');
    const list = form.querySelector('[data-location-list]');
    const empty = form.querySelector('.parking-monitor-location-empty');
    const current = select.value;
    const searchable = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

    function render() {
      const terms = searchable(search.value).trim().split(/\s+/);
      const matches = [...select.options].filter(option => {
        const keywords = searchable(option.text + ' ' + option.dataset.city);
        return terms.every(term => keywords.includes(term));
      });
      list.replaceChildren(...matches.map(option => {
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.locationId = option.value;
        const label = document.createElement('span');
        label.textContent = option.text;
        if (option.dataset.city && option.dataset.city !== option.text) {
          const city = document.createElement('small');
          city.textContent = option.dataset.city;
          label.append(city);
        }
        button.append(label);
        if (option.value === current) button.setAttribute('aria-current', 'true');
        item.append(button);
        return item;
      }));
      list.hidden = matches.length === 0;
      empty.hidden = matches.length > 0;
      list.scrollTop = 0;
    }

    function setOpen(open) {
      if (open === !popup.hidden) return;
      if (open) {
        search.value = '';
        render();
      }
      popup.hidden = !open;
      toggle.setAttribute('aria-expanded', String(open));
    }

    function choose(button) {
      const id = button.dataset.locationId;
      toggle.focus({ preventScroll: true });
      setOpen(false);
      if (id === current) return;
      select.value = id;
      form.requestSubmit();
    }

    select.hidden = true;
    form.querySelector('[data-location-fallback]').hidden = true;
    form.querySelector('label').htmlFor = toggle.id;
    toggle.hidden = false;

    form.addEventListener('pointerenter', event => {
      if (event.pointerType === 'mouse') setOpen(true);
    });
    form.addEventListener('pointerleave', event => {
      if (event.pointerType === 'mouse' && !popup.contains(document.activeElement)) setOpen(false);
    });
    form.addEventListener('focusout', event => {
      if (!form.contains(event.relatedTarget)) setOpen(false);
    });
    toggle.addEventListener('click', () => {
      setOpen(true);
      search.focus();
    });
    search.addEventListener('input', render);
    list.addEventListener('click', event => {
      const button = event.target.closest('[data-location-id]');
      if (button) choose(button);
    });
    form.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (event.key === 'Escape' && !popup.hidden) {
        event.preventDefault();
        toggle.focus();
        setOpen(false);
      } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        setOpen(true);
        const buttons = [...list.querySelectorAll('button')];
        const index = buttons.indexOf(event.target);
        const next = event.key === 'ArrowDown' ? index + 1 : (index === -1 ? buttons.length - 1 : index - 1);
        (buttons[next] ?? search).focus();
      } else if (event.key === 'Enter' && event.target === search) {
        event.preventDefault();
        const first = list.querySelector('button');
        if (first) choose(first);
      }
    });

    return rows => {
      const options = [...select.options];
      if (rows.length === options.length && rows.every((site, index) =>
        String(site.id) === options[index].value && site.name === options[index].text && site.city === options[index].dataset.city
      )) return;

      const focused = document.activeElement?.dataset.locationId;
      select.replaceChildren(...rows.map(site => {
        const value = String(site.id);
        const option = new Option(site.name, value, value === current, value === current);
        option.dataset.city = site.city;
        return option;
      }));
      const name = select.selectedOptions[0]?.text;
      if (name) toggle.querySelector('span').textContent = name;
      if (!popup.hidden) {
        render();
        if (focused) {
          const replacement = [...list.querySelectorAll('button')].find(button => button.dataset.locationId === focused);
          (replacement ?? search).focus({ preventScroll: true });
        }
      }
    };
  }

  function mount(monitor) {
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
    const placeText = (selector, value) => {
      const element = monitor.querySelector(selector);
      if (element) element.textContent = value;
    };
    const setHidden = (selector, hidden) => {
      const element = monitor.querySelector(selector);
      if (element) element.hidden = hidden;
    };

    let currentBay = null;
    let baySessions = {};
    let bayReservations = {};
    let blockedBays = new Set();
    let lastSessionRows;
    let layout = null;
    let hasLiveData = false;
    let liveUnavailable = false;
    const updateLocationOptions = mountLocationPicker(monitor.querySelector('.parking-monitor-location'));
    const occupancy = monitor.querySelector('[data-monitor-occupancy]');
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
      maintenanceHint.textContent = text(liveUnavailable ? 'Wait for live availability to update before changing a bay.' : stale ? layoutChanged : unavailableHint);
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

    function renderSessions(rows, count) {
      placeText('[data-monitor-session-count]', String(count));
      setHidden('[data-monitor-empty]', count !== 0);
      setHidden('[data-monitor-limit]', count <= rows.length);
      setHidden('[data-monitor-table]', !rows.length);
      const fingerprint = JSON.stringify(rows);
      if (fingerprint === lastSessionRows) return;
      lastSessionRows = fingerprint;
      const body = monitor.querySelector('[data-monitor-sessions]');
      body.replaceChildren(...rows.map(row => {
        const line = document.createElement('tr');
        const bay = document.createElement('th');
        bay.scope = 'row';
        bay.append(row.spaceId ?? '—');
        const type = document.createElement('small');
        type.textContent = text(bayTypes[row.type] ?? 'Parking bay');
        bay.append(type);
        line.append(bay);
        [row.plate, formatTime(row.endsAt), '#' + row.id].forEach(value => {
          const cell = document.createElement('td');
          cell.textContent = value;
          line.append(cell);
        });
        return line;
      }));
    }

    monitor.addEventListener('parking:availability', event => {
      const { operations, location } = event.detail ?? {};
      if (!operations || !location) return;
      const wasInitial = !hasLiveData;
      hasLiveData = true;
      liveUnavailable = false;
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
      setHidden('[data-monitor-inspection]', layout === null);
      monitor.querySelector('.parking-monitor-stage').classList.toggle('parking-monitor-stage--summary', layout === null);
      updateLocationOptions(operations.locations);
      renderSessions(operations.sessions, operations.sessionCount);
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
      updateMaintenance();
      const status = event.detail?.httpStatus;
      if (![401, 403, 404].includes(status)) return;
      setHidden('[data-monitor-data]', true);
      setHidden('[data-monitor-rechecking]', status === 401);
      setHidden('[data-monitor-session-ended]', status !== 401);
      setHidden('[data-monitor-restricted]', false);
      if (status !== 401) monitor.dispatchEvent(new Event('mypark:page-recheck', { bubbles: true }));
    });

  }

  mount(document.querySelector('[data-parking-monitor]'));
  document.addEventListener('mypark:page-updated', event => {
    if (event.detail.root.matches('[data-parking-monitor]')) mount(event.detail.root);
  });
})();
