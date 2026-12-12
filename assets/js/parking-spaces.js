/* Shared booking and operations view. The server owns bay availability. */
(() => {
  'use strict';

  const text = window.MyParkLocale?.text ?? ((message, values = {}) =>
    message.replace(/\{(\w+)\}/g, (placeholder, key) => values[key] ?? placeholder));
  const statuses = { available: 'Available', occupied: 'Occupied', reserved: 'Reserved', held: 'Checkout hold', unavailable: 'Unavailable' };
  const periodFields = ['start_mode', 'parking_date', 'parking_time', 'hours'];

  const clock = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Kuala_Lumpur'
  });

  function element(tag, className = '', label = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (label) node.textContent = label;
    return node;
  }

  function mount(panel) {
    const lifecycle = new AbortController();
    const { signal } = lifecycle;
    const page = panel.closest('[data-ajax-page]');
    const find = selector => panel.querySelector(selector);
    const initial = JSON.parse(find('[data-space-initial]').textContent);
    const monitor = panel.dataset.mode === 'monitor';
    const preview = panel.dataset.mode === 'preview';
    const booking = panel.dataset.mode === 'booking';
    const canChooseOku = panel.dataset.oku === 'true';
    const form = panel.closest('#bookForm');
    const location = form?.querySelector('#lot_id');
    const oku = form?.querySelector('#bay_type');
    const select = find('#parking-space-select');
    const search = find('[data-space-search]');
    const error = find('#parking-space-error');
    const clear = find('[data-space-clear]');
    const body = find('[data-space-body]');
    const tools = find('[data-space-tools]');
    const zoomTools = find('[data-space-zoom]');
    const zoomButtons = zoomTools.querySelectorAll('[data-space-scale]');
    const filters = find('[data-space-filters]');
    const row = find('[data-space-row]');
    const status = find('[data-space-status]');
    const type = find('[data-space-type]');
    const viewport = find('[data-space-viewport]');
    const scene = find('[data-space-scene]');
    const surface = find('[data-space-surface]');
    const detail = find('[data-space-detail]');
    const noMatches = find('[data-space-no-matches]');
    const noLayout = find('[data-space-no-layout]');
    const notice = find('[data-space-notice]');
    const count = find('[data-space-count]');
    const checked = find('[data-space-checked]');
    let lotId = panel.dataset.lot;
    let layout = initial.layout;
    let layoutKey = JSON.stringify(layout);
    let selectedId = select?.value || '';
    let zoom = 1;
    let knownLayout = !form || initial.period !== null || new FormData(form).get('start_mode') !== 'scheduled';
    let pendingRequest;
    let refreshTimer;
    let syncingType = false;
    let drag;
    let lastPeriod = periodQuery();
    page?.addEventListener('mypark:page-replacing', () => {
      lifecycle.abort();
      pendingRequest?.abort();
      pendingRequest = undefined;
      window.clearInterval(refreshTimer);
    }, { once: true });

    const bays = () => layout?.bays ?? [];
    const selected = () => bays().find(bay => bay.id === selectedId);
    const stateLabel = bay => text(bay.held_by_you ? 'Held for you' : statuses[bay.status] ?? 'Unavailable');
    const normalizeSearch = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
    const searchTerms = () => normalizeSearch(search?.value ?? '').split(/\s+/).filter(Boolean);
    const optionLabel = bay => [bay.id, initial.types[bay.type], stateLabel(bay),
      bay.id === selectedId ? text('Selected') : null].filter(Boolean).join(' · ');
    const matchesSearch = (bay, terms) => terms.every(term => normalizeSearch(optionLabel(bay)).includes(term));
    const pickable = bay => Boolean(bay && (monitor ||
      ((bay.status === 'available' || bay.held_by_you) && (bay.type !== 'oku' || canChooseOku))));

    function periodQuery() {
      const params = new URLSearchParams();
      if (form) {
        const values = new FormData(form);
        for (const key of periodFields) {
          const value = values.get(key);
          if (typeof value === 'string' && value !== '') params.set(key, value);
        }
        if (params.get('start_mode') !== 'scheduled') {
          params.delete('parking_date');
          params.delete('parking_time');
        }
      }
      return params.toString();
    }

    function announce(name, value) {
      if (preview) return;
      panel.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: value }));
    }

    function showNotice(message = '') {
      if (notice.textContent !== message) notice.textContent = message;
      notice.hidden = !message;
    }

    function showError(message = '') {
      if (!error) return;
      if (error.textContent !== message) error.textContent = message;
      error.hidden = !message;
      if (message) select.setAttribute('aria-invalid', 'true');
      else select.removeAttribute('aria-invalid');
    }

    function checkSelection() {
      if (!selectedId || pickable(selected())) return '';
      if (!layout) return text('Numbered bays have not been configured for this location.');
      if (selected()?.type === 'oku' && !canChooseOku) return text('Approval is required to book OKU parking.');
      return text('Bay {bay} is no longer available. Choose another bay.', { bay: selectedId });
    }

    function updateTimestamp(value) {
      const instant = new Date(value);
      if (value && Number.isFinite(instant.getTime())) {
        checked.dateTime = instant.toISOString();
        checked.textContent = text('Checked at {time} MYT', { time: clock.format(instant) });
        checked.hidden = false;
      }
    }

    function syncSelect() {
      if (!select) return;
      select.disabled = !layout;
      select.required = Boolean(layout);
      const previous = select.value;
      const choices = [new Option(text('Select a bay'), '')];
      const terms = searchTerms();
      for (const bay of bays()) {
        if (bay.id !== selectedId && !matchesSearch(bay, terms)) continue;
        const choice = new Option(optionLabel(bay), bay.id);
        // Keep a changed bay in the form until the driver chooses a replacement.
        choice.disabled = !pickable(bay) && bay.id !== selectedId;
        choices.push(choice);
      }
      if (selectedId && !selected()) {
        choices.push(new Option(`${selectedId} · ${text('Unavailable')}`, selectedId));
      }
      select.replaceChildren(...choices);
      select.value = selectedId;
      if (previous !== select.value) select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function updateRows() {
      if (!row) return;
      const previous = row.value;
      const rows = [...new Set(bays().map(bay => bay.row))].sort((left, right) => left.localeCompare(right, undefined, { numeric: true }));
      row.replaceChildren(new Option(text('All rows'), ''), ...rows.map(name => new Option(name, name)));
      if (rows.includes(previous)) row.value = previous;
    }

    function visibleBays() {
      const terms = searchTerms();
      return bays().filter(bay => (!row?.value || row.value === bay.row)
        && (!status?.value || status.value === bay.status)
        && (!type?.value || type.value === bay.type)
        && matchesSearch(bay, terms));
    }

    function renderDetail() {
      const bay = selected();
      if (!bay) {
        detail.hidden = true;
        detail.replaceChildren();
        return;
      }
      const heading = element('div', 'parking-space-detail-heading');
      const indicator = element('span', 'parking-space-state');
      const dot = element('span');
      dot.dataset.spaceColor = bay.status;
      dot.setAttribute('aria-hidden', 'true');
      indicator.append(dot, stateLabel(bay));
      heading.append(element('strong', '', text(monitor ? 'Bay {bay}' : 'Selected bay {bay}', { bay: bay.id })), indicator);
      const context = [text('Row {row}', { row: bay.row }), initial.types[bay.type], initial.rates[bay.type]].filter(Boolean);
      detail.replaceChildren(heading, element('p', 'parking-space-detail-context', context.join(' · ')));
      detail.hidden = false;
    }

    function makeBayButton(bay) {
      const button = element('button', 'parking-space-map-bay');
      const label = [text('Bay {bay}', { bay: bay.id }), text('Row {row}', { row: bay.row }),
        initial.types[bay.type], stateLabel(bay)].join(' · ');
      button.type = 'button';
      button.dataset.spaceButton = bay.id;
      button.dataset.state = bay.status;
      button.dataset.bayType = bay.type;
      button.setAttribute('aria-label', label);
      button.setAttribute('aria-pressed', String(bay.id === selectedId));
      if (!pickable(bay)) button.setAttribute('aria-disabled', 'true');
      button.title = label;
      button.append(element('span', 'parking-space-map-id', bay.id));
      if (bay.type === 'oku') {
        const symbol = element('span', 'parking-space-oku parking-space-map-oku', '♿︎');
        symbol.setAttribute('aria-hidden', 'true');
        button.append(symbol);
      }
      if (bay.status === 'occupied') button.append(element('span', 'parking-space-car'));
      if (booking && bay.id === selectedId && pickable(bay)) {
        const check = element('span', 'parking-space-map-check', '✓');
        const caption = element('span', 'parking-space-map-selected', text('Selected'));
        check.setAttribute('aria-hidden', 'true');
        caption.setAttribute('aria-hidden', 'true');
        button.append(check, caption);
      }
      return button;
    }

    function mapGeometry() {
      const geometry = bays().map(bay => {
        const angle = bay.rotation * Math.PI / 180;
        const halfWidth = (Math.abs(Math.cos(angle)) * bay.width + Math.abs(Math.sin(angle)) * bay.depth) / 2;
        const halfHeight = (Math.abs(Math.sin(angle)) * bay.width + Math.abs(Math.cos(angle)) * bay.depth) / 2;
        const x = bay.x + bay.width / 2;
        const y = bay.y + bay.depth / 2;
        return { row: bay.row, left: x - halfWidth, right: x + halfWidth, top: y - halfHeight, bottom: y + halfHeight };
      });
      const left = Math.min(...geometry.map(bounds => bounds.left));
      const right = Math.max(...geometry.map(bounds => bounds.right));
      const top = Math.min(...geometry.map(bounds => bounds.top));
      const bottom = Math.max(...geometry.map(bounds => bounds.bottom));
      const width = Math.max(400, right - left + 90);
      const height = Math.max(190, bottom - top + 72);
      const rowBounds = new Map();
      if (booking) {
        for (const rect of geometry) {
          const group = rowBounds.get(rect.row);
          rowBounds.set(rect.row, group ? {
            row: rect.row,
            left: Math.min(group.left, rect.left), right: Math.max(group.right, rect.right),
            top: Math.min(group.top, rect.top), bottom: Math.max(group.bottom, rect.bottom),
          } : rect);
        }
      }
      const rows = [...rowBounds.values()].sort((first, second) => first.top - second.top);
      // Mark aisles only when the published layout has separate, horizontal rows.
      const stacked = rows.every(({ left, right, top, bottom }, index) =>
        right - left >= 1.5 * (bottom - top) && (index === 0 || top > rows[index - 1].bottom));
      return { x: (left + right - width) / 2, y: (top + bottom - height) / 2, width, height, rows: stacked ? rows : [] };
    }

    function mapMarkings(bounds, scale) {
      const markers = [];
      bounds.rows.forEach((row, index) => {
        const frame = element('div', 'parking-space-row-frame');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.left = `${(row.left - bounds.x) * scale - 6}px`;
        frame.style.top = `${(row.top - bounds.y) * scale - 5}px`;
        frame.style.width = `${(row.right - row.left) * scale + 12}px`;
        frame.style.height = `${(row.bottom - row.top) * scale + 10}px`;
        frame.append(element('span', 'parking-space-row-marker', `${text('Row {row}', { row: row.row })} →`));
        markers.push(frame);

        const previous = bounds.rows[index - 1];
        if (!previous || (row.top - previous.bottom) * scale < 34) return;
        const left = Math.max(previous.left, row.left);
        const right = Math.min(previous.right, row.right);
        if (right <= left) return;
        const lane = element('div', 'parking-space-lane');
        lane.setAttribute('aria-hidden', 'true');
        lane.style.left = `${((left + right) / 2 - bounds.x) * scale}px`;
        lane.style.top = `${((previous.bottom + row.top) / 2 - bounds.y) * scale}px`;
        lane.append(element('span', '', '⟵'), element('span', '', '⟶'));
        markers.push(lane);
      });
      return markers;
    }

    function renderMap(visible) {
      if (!bays().length) {
        surface.replaceChildren();
        return;
      }
      const bounds = mapGeometry();
      const gutter = bounds.rows.length ? 78 : 0;
      const baseWidth = Math.max(410, Math.min(1050, viewport.clientWidth - 70) - gutter);
      const scale = zoom * Math.min(baseWidth / bounds.width, 470 / bounds.height);
      const width = bounds.width * scale;
      const height = bounds.height * scale;
      scene.style.setProperty('--parking-map-width', `${width + 68 + gutter}px`);
      scene.style.setProperty('--parking-map-height', `${height + 46}px`);
      surface.style.setProperty('--parking-surface-width', `${width}px`);
      surface.style.setProperty('--parking-surface-height', `${height}px`);
      surface.style.setProperty('--parking-row-gutter', `${gutter}px`);
      surface.replaceChildren(...mapMarkings(bounds, scale), ...visible.map(bay => {
        const button = makeBayButton(bay);
        button.style.setProperty('--bay-x', `${(bay.x - bounds.x) * scale}px`);
        button.style.setProperty('--bay-y', `${(bay.y - bounds.y) * scale}px`);
        button.style.setProperty('--bay-width', `${bay.width * scale}px`);
        button.style.setProperty('--bay-depth', `${bay.depth * scale}px`);
        button.style.setProperty('--bay-rotation', `${bay.rotation}deg`);
        return button;
      }));
    }

    function renderBays() {
      const focused = surface.contains(document.activeElement) ? document.activeElement.dataset.spaceButton : null;
      const visible = visibleBays();
      viewport.hidden = !visible.length;
      noMatches.hidden = Boolean(visible.length);
      zoomTools.hidden = viewport.hidden;
      renderMap(visible);
      zoomButtons.forEach(button => {
        const action = button.dataset.spaceScale;
        button.disabled = (action === 'out' && zoom <= .75) || (action === 'in' && zoom >= 2.25);
      });
      if (focused) {
        Array.from(surface.querySelectorAll('[data-space-button]'))
          .find(button => button.dataset.spaceButton === focused)?.focus({ preventScroll: true });
      }
    }

    function applyLayout() {
      panel.dataset.hasLayout = String(Boolean(layout));
      body.hidden = !layout;
      noLayout.hidden = !monitor || Boolean(layout) || !knownLayout || !lotId;
      if (!monitor && !preview) panel.hidden = !layout && knownLayout && error.hidden && notice.hidden;
      if (clear) clear.hidden = Boolean(layout) || !selectedId || !knownLayout;
      if (select) syncSelect();
      if (layout) {
        count.textContent = monitor
          ? text('{count} available', { count: bays().filter(bay => bay.status === 'available').length })
          : text('{count} you can book', { count: bays().filter(pickable).length });
        count.hidden = !knownLayout;
        filters.hidden = !monitor && bays().length <= 18;
        updateRows();
        renderDetail();
        renderBays();
      }
      announce('parking:layout', { hasLayout: Boolean(layout), lotId });
    }

    function choose(id) {
      if (!monitor && !knownLayout) {
        showError(text('Check parking availability before continuing.'));
        return;
      }
      const next = bays().find(bay => bay.id === id);
      if (id && !pickable(next)) {
        showError(next?.type === 'oku' && !canChooseOku
          ? text('Approval is required to book OKU parking.')
          : text('Bay {bay} is unavailable. Choose another bay.', { bay: id }));
        return;
      }
      selectedId = id;
      showError();
      syncSelect();
      if (oku && next && (next.type === 'oku') !== oku.checked) {
        syncingType = true;
        oku.checked = next.type === 'oku';
        oku.dispatchEvent(new Event('change', { bubbles: true }));
        syncingType = false;
      }
      renderDetail();
      renderBays();
      announce('parking:space', { spaceId: selectedId, bay: next ?? null });
    }

    async function loadAvailability() {
      if (signal.aborted || !lotId || pendingRequest) return;
      const period = new URLSearchParams(lastPeriod);
      if (period.get('start_mode') === 'scheduled' && (!period.get('parking_date') || !period.get('parking_time'))) {
        showNotice(text('Choose a date and start time to check availability.'));
        return;
      }
      const controller = new AbortController();
      pendingRequest = controller;
      const timer = window.setTimeout(() => controller.abort(), 9000);
      const endpoint = new URL(panel.dataset.endpoint, document.baseURI);
      endpoint.searchParams.set('lot_id', lotId);
      period.forEach((value, field) => endpoint.searchParams.set(field, value));
      let httpStatus;
      try {
        const response = await fetch(endpoint, {
          cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: controller.signal
        });
        httpStatus = response.status;
        const result = await response.json();
        if (pendingRequest !== controller) return;
        if (httpStatus === 422 && typeof result.error === 'string' && !monitor) {
          knownLayout = false;
          count.hidden = true;
          showNotice(text(result.error));
          return;
        }
        if (!response.ok) throw new Error('Availability request failed');
        const nextLayout = Object.hasOwn(result, 'layout') ? result.layout : result.location?.layout;
        if (nextLayout === undefined || (nextLayout !== null && !Array.isArray(nextLayout.bays))) {
          throw new Error('Availability response did not include the layout');
        }
        const nextKey = JSON.stringify(nextLayout);
        const wasUnknown = !knownLayout;
        const rerender = wasUnknown || layoutKey !== nextKey || !notice.hidden;
        knownLayout = true;
        layoutKey = nextKey;
        layout = nextLayout;
        showNotice();
        if (rerender) {
          if (!monitor && (selectedId || wasUnknown)) showError(checkSelection());
          applyLayout();
        }
        updateTimestamp(result.checkedAt);
        announce('parking:availability', result);
        if (rerender && selectedId) announce('parking:space', { spaceId: selectedId, bay: selected() ?? null });
      } catch {
        if (pendingRequest !== controller) return;
        panel.hidden = false;
        showNotice(text(checked.hidden
          ? 'Parking availability could not be loaded. Retrying automatically.'
          : 'Live updates paused. Showing the last checked availability.'));
        announce('parking:availability-error', { httpStatus });
      } finally {
        window.clearTimeout(timer);
        if (pendingRequest === controller) pendingRequest = undefined;
      }
    }

    function handleLocationChange() {
      if (lotId === location.value) return;
      pendingRequest?.abort();
      pendingRequest = undefined;
      lotId = location.value;
      selectedId = '';
      layout = null;
      layoutKey = 'null';
      lastPeriod = periodQuery();
      checked.hidden = true;
      knownLayout = !lotId;
      zoom = 1;
      [row, status, type].forEach(filter => { filter.value = ''; });
      if (search) search.value = '';
      showError();
      showNotice(lotId ? text('Checking parking bays…') : '');
      if (lotId) panel.hidden = false;
      applyLayout();
      loadAvailability();
    }

    function handlePeriodChange() {
      const next = periodQuery();
      if (!lotId || next === lastPeriod) return;
      lastPeriod = next;
      pendingRequest?.abort();
      pendingRequest = undefined;
      knownLayout = false;
      checked.hidden = true;
      count.hidden = true;
      showError();
      showNotice(text('Checking parking bays…'));
      if (layout) panel.hidden = false;
      loadAvailability();
    }

    tools.hidden = false;
    applyLayout();

    zoomButtons.forEach(button => button.addEventListener('click', () => {
      const action = button.dataset.spaceScale;
      const centerX = (viewport.scrollLeft + viewport.clientWidth / 2) / scene.offsetWidth;
      const centerY = (viewport.scrollTop + viewport.clientHeight / 2) / scene.offsetHeight;
      zoom = action === 'reset' ? 1 : Math.max(.75, Math.min(2.25, zoom + (action === 'in' ? .25 : -.25)));
      renderBays();
      viewport.scrollTo({
        left: action === 'reset' ? 0 : centerX * scene.offsetWidth - viewport.clientWidth / 2,
        top: action === 'reset' ? 0 : centerY * scene.offsetHeight - viewport.clientHeight / 2
      });
    }));
    filters.addEventListener('change', renderBays);
    if (search) {
      find('[data-space-search-field]').hidden = false;
      search.addEventListener('input', () => {
        syncSelect();
        renderBays();
      });
      search.addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
      });
    }
    panel.addEventListener('click', event => {
      const button = event.target.closest('[data-space-button]');
      if (button?.closest('[data-parking-space-map]') === panel) choose(button.dataset.spaceButton);
    });
    viewport.addEventListener('pointerdown', event => {
      if (event.pointerType !== 'mouse' || event.button !== 0 || event.target.closest('[data-space-button]')) return;
      drag = { id: event.pointerId, x: event.clientX + viewport.scrollLeft, y: event.clientY + viewport.scrollTop };
      viewport.setPointerCapture(event.pointerId);
      viewport.classList.add('is-dragging');
    });
    viewport.addEventListener('pointermove', event => {
      if (!drag || event.pointerId !== drag.id) return;
      viewport.scrollLeft = drag.x - event.clientX;
      viewport.scrollTop = drag.y - event.clientY;
    });
    viewport.addEventListener('lostpointercapture', () => {
      drag = undefined;
      viewport.classList.remove('is-dragging');
    });
    if ('ResizeObserver' in window) {
      let measuredWidth;
      const observer = new ResizeObserver(() => {
        if (measuredWidth === viewport.clientWidth) return;
        measuredWidth = viewport.clientWidth;
        if (measuredWidth && layout) renderBays();
      });
      observer.observe(viewport);
      signal.addEventListener('abort', () => observer.disconnect(), { once: true });
    }

    select?.addEventListener('change', () => {
      if (select.value !== selectedId) choose(select.value);
    });
    clear?.addEventListener('click', () => {
      selectedId = '';
      showError();
      applyLayout();
      (form.querySelector('#chooseBookingVehicle:not([hidden])') ?? location).focus();
    });
    oku?.addEventListener('change', () => {
      if (!syncingType && selected() && (selected().type === 'oku') !== oku.checked) choose('');
    });
    form?.addEventListener('change', event => {
      if (event.target === location) handleLocationChange();
      else if (periodFields.includes(event.target.name)) handlePeriodChange();
    });
    form?.addEventListener('parking:period-changed', handlePeriodChange);
    form?.addEventListener('submit', event => {
      let problem = !knownLayout ? text('Check parking availability before continuing.') : checkSelection();
      if (!problem && layout && !selectedId) problem = text('Select a bay to continue.');
      if (!problem) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      showError(problem);
      const target = knownLayout ? (layout ? select : clear) : error;
      (target?.offsetParent ? target : form.elements.namedItem('hours'))?.focus();
    });
    if (preview) {
      panel.addEventListener('mypark:layout-preview', event => {
        layout = event.detail;
        selectedId = '';
        zoom = 1;
        for (const filter of [row, status, type]) if (filter) filter.value = '';
        applyLayout();
      });
      return;
    }
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) loadAvailability();
    }, { signal });
    window.addEventListener('online', loadAvailability, { signal });
    window.addEventListener('pageshow', event => {
      if (event.persisted) loadAvailability();
    }, { signal });
    refreshTimer = window.setInterval(() => {
      if (!document.hidden) loadAvailability();
    }, monitor ? 5000 : 20000);
    loadAvailability();
  }

  const mountAll = root => root.querySelectorAll('[data-parking-space-map]').forEach(mount);
  mountAll(document);
  document.addEventListener('mypark:page-updated', event => {
    if (event.detail.root.matches('[data-parking-monitor]')) mountAll(event.detail.root);
  });
})();
