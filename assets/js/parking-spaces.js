/* Shared booking and operations view. The server owns bay availability. */
(() => {
  'use strict';

  const text = window.MyParkLocale?.text ?? ((message, values = {}) =>
    message.replace(/\{(\w+)\}/g, (placeholder, key) => values[key] ?? placeholder));
  const statuses = { available: 'Available', occupied: 'Occupied', reserved: 'Reserved', held: 'Checkout hold', unavailable: 'Unavailable' };
  const statusMarks = { available: '○', occupied: '×', reserved: '×', held: '◷', unavailable: '–' };
  const periodFields = ['start_mode', 'parking_date', 'parking_time', 'hours'];
  const coordinateSize = 1000;
  const pageSize = 24;
  const clock = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Kuala_Lumpur'
  });

  function element(tag, className = '', label = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (label) node.textContent = label;
    return node;
  }

  function svgElement(tag, attributes = {}, label = '') {
    const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, value);
    if (label) node.textContent = label;
    return node;
  }

  document.querySelectorAll('[data-parking-space-map]').forEach(panel => {
    const find = selector => panel.querySelector(selector);
    const initial = JSON.parse(find('[data-space-initial]').textContent);
    const monitor = panel.dataset.mode === 'monitor';
    const canChooseOku = panel.dataset.oku === 'true';
    const form = panel.closest('#bookForm');
    const location = form?.querySelector('#lot_id');
    const oku = form?.querySelector('#bay_type');
    const select = find('#parking-space-select');
    const error = find('#parking-space-error');
    const clear = find('[data-space-clear]');
    const body = find('[data-space-body]');
    const tools = find('[data-space-tools]');
    const zoomTools = find('[data-space-zoom]');
    const modeButtons = panel.querySelectorAll('[data-space-mode]');
    const zoomButtons = panel.querySelectorAll('[data-space-scale]');
    const filters = find('[data-space-filters]');
    const row = find('[data-space-row]');
    const status = find('[data-space-status]');
    const type = find('[data-space-type]');
    const viewport = find('[data-space-viewport]');
    const scene = find('[data-space-scene]');
    const surface = find('[data-space-surface]');
    const list = find('[data-space-list]');
    const pagination = find('[data-space-pagination]');
    const range = find('[data-space-range]');
    const previousPage = find('[data-space-page="previous"]');
    const nextPage = find('[data-space-page="next"]');
    const detail = find('[data-space-detail]');
    const noMatches = find('[data-space-no-matches]');
    const noLayout = find('[data-space-no-layout]');
    const notice = find('[data-space-notice]');
    const imageNotice = find('[data-space-image-notice]');
    const count = find('[data-space-count]');
    const checked = find('[data-space-checked]');
    const refresh = find('[data-space-refresh]');
    let lotId = panel.dataset.lot;
    let layout = initial.layout;
    let layoutKey = JSON.stringify(layout);
    let selectedId = select?.value || '';
    const compact = window.matchMedia('(max-width: 640px)').matches;
    const defaultMode = () => compact ? 'list' : 'isometric';
    let mode = defaultMode();
    let modeChosen = false;
    let zoom = 1;
    let page = 0;
    let knownLayout = !form || initial.period !== null || new FormData(form).get('start_mode') !== 'scheduled';
    let pendingRequest;
    let syncingType = false;
    let drag;
    let lastPeriod = periodQuery();
    let failedImage;

    const bays = () => layout?.bays ?? [];
    const selected = () => bays().find(bay => bay.id === selectedId);
    const stateLabel = bay => text(bay.held_by_you ? 'Held for you' : statuses[bay.status] ?? 'Unavailable');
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
      bays().forEach(bay => {
        const label = `${bay.id} · ${initial.types[bay.type]} · ${stateLabel(bay)}`;
        const choice = new Option(label, bay.id);
        // Keep a changed bay in the form until the driver chooses a replacement.
        choice.disabled = !pickable(bay) && bay.id !== selectedId;
        choices.push(choice);
      });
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
      return bays().filter(bay => (!row?.value || row.value === bay.row)
        && (!status?.value || status.value === bay.status)
        && (!type?.value || type.value === bay.type));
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

    function makeBayButton(bay, flatCard) {
      const button = element('button', flatCard ? 'parking-space-list-bay' : 'parking-space-map-bay');
      const info = `${initial.types[bay.type]} · ${stateLabel(bay)}`;
      const label = `${text('Bay {bay}', { bay: bay.id })} · ${text('Row {row}', { row: bay.row })} · ${info}`;
      button.type = 'button';
      button.dataset.spaceButton = bay.id;
      button.dataset.state = bay.status;
      button.dataset.bayType = bay.type;
      button.setAttribute('aria-label', label);
      button.setAttribute('aria-pressed', String(bay.id === selectedId));
      if (!pickable(bay)) button.setAttribute('aria-disabled', 'true');
      button.title = label;
      const id = element(flatCard ? 'strong' : 'span', flatCard ? '' : 'parking-space-map-id', bay.id);
      button.append(id);
      if (bay.type === 'oku') {
        const symbol = element('span', flatCard ? 'parking-space-oku' : 'parking-space-oku parking-space-map-oku', '♿︎');
        symbol.setAttribute('aria-hidden', 'true');
        if (flatCard) id.append(' ', symbol);
        else button.append(symbol);
      }
      if (flatCard) button.append(element('small', '', info));
      else if (bay.status === 'occupied') button.append(element('span', 'parking-space-car'));
      return button;
    }

    function renderPhoto(visible, background) {
      const ratio = background.height / background.width;
      const width = Math.max(250, viewport.clientWidth) * zoom;
      const height = width * ratio;
      scene.style.setProperty('--parking-map-width', `${width}px`);
      scene.style.setProperty('--parking-map-height', `${height}px`);
      surface.style.setProperty('--parking-surface-width', `${width}px`);
      surface.style.setProperty('--parking-surface-height', `${height}px`);
      viewport.dataset.photo = 'true';

      let photo = surface.querySelector('img');
      let overlay = surface.querySelector('svg');
      if (!photo || photo.getAttribute('src') !== background.url) {
        photo = element('img', 'parking-space-photo');
        photo.alt = '';
        photo.draggable = false;
        photo.addEventListener('error', () => {
          if (!surface.contains(photo)) return;
          failedImage = background.url;
          renderBays();
        });
        overlay = svgElement('svg', { class: 'parking-space-photo-overlay', role: 'group', 'aria-label': text('Parking bay map') });
        surface.replaceChildren(photo, overlay);
        photo.src = background.url;
      }
      const heightUnits = coordinateSize * ratio;
      overlay.setAttribute('viewBox', `0 0 ${coordinateSize} ${heightUnits}`);
      overlay.replaceChildren(...visible.map(bay => makePhotoBay(bay, ratio)));
    }

    function makePhotoBay(bay, ratio) {
      const isSelected = bay.id === selectedId;
      const props = {
        class: 'parking-space-photo-bay', role: 'button', tabindex: '0',
        'data-space-button': bay.id, 'data-state': bay.status, 'data-bay-type': bay.type,
        'aria-label': [text('Bay {bay}', { bay: bay.id }), text('Row {row}', { row: bay.row }),
          initial.types[bay.type], stateLabel(bay)].join(' · '),
        'aria-pressed': String(isSelected), 'aria-disabled': String(!pickable(bay)),
      };
      const button = svgElement('g', props);
      const points = bay.polygon.map(([x, y]) => [x, y * ratio]);
      const centreX = points.reduce((sum, point) => sum + point[0], 0) / points.length;
      const centreY = points.reduce((sum, point) => sum + point[1], 0) / points.length;
      const xs = points.map(([x]) => x);
      const ys = points.map(([, y]) => y);
      const spanX = Math.max(...xs) - Math.min(...xs);
      const spanY = Math.max(...ys) - Math.min(...ys);
      const readableSize = Math.max(18, 11200 / viewport.clientWidth);
      const fontSize = Math.min(readableSize, spanX / Math.max(3.2, bay.id.length * .69), spanY * .37);
      const shape = svgElement('polygon', { points: points.map(point => point.join(',')).join(' ') });
      const label = svgElement('text', { x: centreX, y: centreY, class: 'parking-space-photo-id', 'font-size': fontSize }, bay.id);
      const mark = svgElement('text', {
        x: centreX, y: centreY + fontSize * 1.14, class: 'parking-space-photo-mark', 'font-size': fontSize * .84,
      }, isSelected && pickable(bay) ? '✓' : statusMarks[bay.status]);
      button.append(svgElement('title', {}, props['aria-label']), shape, label, mark);
      if (bay.type === 'oku') {
        button.append(svgElement('text', {
          x: centreX, y: centreY - fontSize * 1.14, class: 'parking-space-photo-oku', 'font-size': fontSize * .9,
        }, '♿︎'));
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
        return { left: x - halfWidth, right: x + halfWidth, top: y - halfHeight, bottom: y + halfHeight };
      });
      const left = Math.min(...geometry.map(bounds => bounds.left));
      const right = Math.max(...geometry.map(bounds => bounds.right));
      const top = Math.min(...geometry.map(bounds => bounds.top));
      const bottom = Math.max(...geometry.map(bounds => bounds.bottom));
      const width = Math.max(400, right - left + 90);
      const height = Math.max(190, bottom - top + 72);
      return { x: (left + right - width) / 2, y: (top + bottom - height) / 2, width, height };
    }

    function renderMap(visible) {
      if (!bays().length) {
        surface.replaceChildren();
        return;
      }
      const background = layout.background;
      const usePhoto = mode === 'isometric' && background?.url && background.url !== failedImage
        && background.width > 0 && background.height > 0 && bays().every(bay => bay.polygon?.length === 4);
      imageNotice.hidden = !background || background.url !== failedImage || mode !== 'isometric';
      if (usePhoto) {
        renderPhoto(visible, background);
        return;
      }
      delete viewport.dataset.photo;
      const bounds = mapGeometry();
      const baseWidth = Math.max(410, Math.min(1050, viewport.clientWidth - 70));
      const scale = zoom * Math.min(baseWidth / bounds.width, 470 / bounds.height);
      const width = bounds.width * scale;
      const height = bounds.height * scale;
      scene.style.setProperty('--parking-map-width', `${width + 68}px`);
      scene.style.setProperty('--parking-map-height', `${height + 46}px`);
      surface.style.setProperty('--parking-surface-width', `${width}px`);
      surface.style.setProperty('--parking-surface-height', `${height}px`);
      surface.replaceChildren(...visible.map(bay => {
        const button = makeBayButton(bay, false);
        button.style.setProperty('--bay-x', `${(bay.x - bounds.x) * scale}px`);
        button.style.setProperty('--bay-y', `${(bay.y - bounds.y) * scale}px`);
        button.style.setProperty('--bay-width', `${bay.width * scale}px`);
        button.style.setProperty('--bay-depth', `${bay.depth * scale}px`);
        button.style.setProperty('--bay-rotation', `${bay.rotation}deg`);
        return button;
      }));
    }

    function renderBays() {
      const focused = document.activeElement?.dataset?.spaceButton;
      const visible = visibleBays();
      const flatCard = mode === 'list';
      viewport.dataset.view = mode;
      viewport.hidden = flatCard || !visible.length;
      list.hidden = !flatCard || !visible.length;
      pagination.hidden = !flatCard || visible.length <= pageSize;
      noMatches.hidden = Boolean(visible.length);
      zoomTools.hidden = viewport.hidden;
      if (flatCard) imageNotice.hidden = true;
      if (flatCard) {
        const lastPage = Math.max(0, Math.ceil(visible.length / pageSize) - 1);
        page = Math.min(page, lastPage);
        const first = page * pageSize;
        const last = Math.min(first + pageSize, visible.length);
        surface.replaceChildren();
        list.replaceChildren(...visible.slice(first, last).map(bay => makeBayButton(bay, true)));
        range.textContent = text('Bays {first}–{last} of {total}', { first: first + 1, last, total: visible.length });
        previousPage.disabled = page === 0;
        nextPage.disabled = page === lastPage;
      } else {
        list.replaceChildren();
        renderMap(visible);
      }
      modeButtons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.spaceMode === mode)));
      zoomButtons.forEach(button => {
        const action = button.dataset.spaceScale;
        button.disabled = (action === 'out' && zoom <= .75) || (action === 'in' && zoom >= 2.25);
      });
      if (focused) {
        const container = flatCard ? list : surface;
        Array.from(container.querySelectorAll('[data-space-button]'))
          .find(button => button.dataset.spaceButton === focused)?.focus({ preventScroll: true });
      }
    }

    function applyLayout() {
      panel.dataset.hasLayout = String(Boolean(layout));
      body.hidden = !layout;
      noLayout.hidden = !monitor || Boolean(layout) || !knownLayout || !lotId;
      if (!monitor) panel.hidden = !layout && knownLayout && error.hidden && notice.hidden;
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
      if (select && select.value !== id) {
        select.value = id;
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (oku && next && (next.type === 'oku') !== oku.checked) {
        syncingType = true;
        oku.checked = next.type === 'oku';
        oku.dispatchEvent(new Event('change', { bubbles: true }));
        syncingType = false;
      }
      const index = visibleBays().findIndex(bay => bay.id === id);
      if (index >= 0) page = Math.floor(index / pageSize);
      renderDetail();
      renderBays();
      announce('parking:space', { spaceId: selectedId, bay: next ?? null });
    }

    async function loadAvailability() {
      if (!lotId || pendingRequest) return;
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
      refresh.setAttribute('aria-busy', 'true');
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
        if (!modeChosen) mode = defaultMode();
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
          ? 'Parking availability could not be loaded. Refresh to try again.'
          : 'Live updates paused. Showing the last checked availability.'));
        announce('parking:availability-error', { httpStatus });
      } finally {
        window.clearTimeout(timer);
        if (pendingRequest === controller) {
          pendingRequest = undefined;
          refresh.removeAttribute('aria-busy');
        }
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
      imageNotice.hidden = true;
      knownLayout = !lotId;
      zoom = 1;
      page = 0;
      [row, status, type].forEach(filter => { filter.value = ''; });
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
      refresh.removeAttribute('aria-busy');
      knownLayout = false;
      checked.hidden = true;
      count.hidden = true;
      showError();
      showNotice(text('Checking parking bays…'));
      if (layout) panel.hidden = false;
      loadAvailability();
    }

    tools.hidden = false;
    refresh.hidden = false;
    applyLayout();

    modeButtons.forEach(button => button.addEventListener('click', () => {
      modeChosen = true;
      mode = button.dataset.spaceMode;
      renderBays();
    }));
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
    filters.addEventListener('change', () => {
      page = 0;
      renderBays();
    });
    [previousPage, nextPage].forEach(button => button.addEventListener('click', () => {
      page += button === previousPage ? -1 : 1;
      list.scrollTop = 0;
      renderBays();
      list.firstElementChild?.focus({ preventScroll: true });
    }));
    panel.addEventListener('click', event => {
      const button = event.target.closest('[data-space-button]');
      if (button) choose(button.dataset.spaceButton);
    });
    for (const keyEvent of ['keydown', 'keyup']) {
      viewport.addEventListener(keyEvent, event => {
        const button = event.target.closest('.parking-space-photo-bay');
        if (!button || ![' ', 'Enter'].includes(event.key)) return;
        event.preventDefault();
        if (!event.repeat && ((event.key === 'Enter' && keyEvent === 'keydown') || (event.key === ' ' && keyEvent === 'keyup'))) {
          choose(button.dataset.spaceButton);
        }
      });
    }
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
        if (measuredWidth === panel.clientWidth) return;
        measuredWidth = panel.clientWidth;
        if (!viewport.hidden && layout) renderBays();
      });
      observer.observe(panel);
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
      (knownLayout ? (layout ? select : clear) : (refresh.offsetParent ? refresh : form.elements.namedItem('hours')))?.focus();
    });
    refresh.addEventListener('click', loadAvailability);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) loadAvailability();
    });
    window.addEventListener('online', loadAvailability);
    window.setInterval(() => {
      if (!document.hidden) loadAvailability();
    }, 20000);
    loadAvailability();
  });
})();
