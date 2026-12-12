/* Dashboard tables load filtered pages independently of the availability refresh. */
(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);

  const clock = document.querySelector('[data-ops-clock]');
  if (clock) {
    const time = clock.querySelector('.ops-clock__time');
    const date = clock.querySelector('.ops-clock__date');
    const locale = document.documentElement.lang || 'en-MY';
    const timeZone = 'Asia/Kuala_Lumpur';
    const timeFormat = new Intl.DateTimeFormat(locale, {
      timeZone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
    });
    const dateFormat = new Intl.DateTimeFormat(locale, { timeZone, dateStyle: 'full' });

    const updateClock = () => {
      const now = new Date();
      const dateText = dateFormat.format(now);
      time.textContent = timeFormat.format(now);
      if (date.textContent !== dateText) date.textContent = dateText;
      clock.dateTime = now.toISOString();
    };
    updateClock();
    window.setInterval(updateClock, 1000);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) updateClock();
    });
  }

  const payments = document.querySelector('[data-payment-refresh-url]');
  if (payments) {
    const results = payments.querySelector('[data-payment-results]');
    const lastChecked = payments.querySelector('[data-payment-last-checked]');
    const error = payments.querySelector('[data-payment-refresh-error]');
    const paymentHistory = () => results.querySelector('#payment-history');
    const refreshUrl = new URL(payments.dataset.paymentRefreshUrl, document.baseURI);
    payments.querySelector('[data-payment-refresh-status]').hidden = false;
    let pending;
    let inspectedPaymentPoint = null;

    async function refreshPayments(page = null, push = false) {
      const paging = page !== null;
      if (!paging && (pending || document.hidden)) return;
      pending?.abort();
      const controller = new AbortController();
      pending = controller;
      const timeout = window.setTimeout(() => controller.abort(), 10000);
      const url = new URL(refreshUrl);
      if (paging) {
        url.searchParams.set('payment_page', page);
        paymentHistory().querySelector('[data-payment-page-error]').hidden = true;
        payments.setAttribute('aria-busy', 'true');
      }
      try {
        const response = await fetch(url, {
          credentials: 'same-origin', cache: 'no-store', signal: controller.signal
        });
        if (!response.ok) throw new Error('Payment refresh failed.');
        const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updated = fragment.querySelector('[data-payment-results]');
        const nextHistory = updated?.querySelector('#payment-history');
        const nextPage = nextHistory?.querySelector('[data-payment-page-results]');
        if (!updated?.dataset.checkedAt || !nextHistory?.dataset.paymentPage || !nextPage) throw new Error('Missing payment summary.');
        if (pending !== controller) return;

        if (paging || results.innerHTML !== updated.innerHTML) {
          const active = document.activeElement;
          // Keep keyboard focus in the table during background refreshes.
          if (!paging && (results.contains(active) || inspectedPaymentPoint)) return;
          const previousHistory = paymentHistory();
          const previousPage = previousHistory.querySelector('[data-payment-page-results]');
          const restoreFocus = paging && previousPage.contains(active);
          const scrollTop = window.scrollY;
          const scrollLeft = previousPage.querySelector('.ops-payments__table')?.scrollLeft ?? 0;
          if (paging) {
            previousPage.replaceWith(nextPage);
            previousHistory.dataset.paymentPage = nextHistory.dataset.paymentPage;
          } else {
            const chartScrollLeft = results.querySelector('[data-payment-chart-scroll]')?.scrollLeft ?? 0;
            results.replaceChildren(...updated.childNodes);
            const chart = results.querySelector('[data-payment-chart-scroll]');
            if (chart) chart.scrollLeft = chartScrollLeft;
          }
          const table = nextPage.querySelector('.ops-payments__table');
          if (table) table.scrollLeft = scrollLeft;
          if (restoreFocus) (nextPage.querySelector('[aria-current="page"]') ?? table)?.focus({ preventScroll: true });
          if (paging && window.scrollY !== scrollTop) window.scrollTo({ top: scrollTop, behavior: 'instant' });
        }
        refreshUrl.searchParams.set('payment_page', nextHistory.dataset.paymentPage);
        if (push) {
          const destination = new URL(location.href);
          if (nextHistory.dataset.paymentPage === '1') destination.searchParams.delete('payment_page');
          else destination.searchParams.set('payment_page', nextHistory.dataset.paymentPage);
          if (destination.href !== location.href) history.pushState(history.state, '', destination);
        }
        lastChecked.dateTime = updated.dataset.checkedAt;
        lastChecked.textContent = updated.dataset.checkedTime;
        error.hidden = true;
      } catch (_) {
        if (pending !== controller) return;
        (paging ? paymentHistory().querySelector('[data-payment-page-error]') : error).hidden = false;
      } finally {
        window.clearTimeout(timeout);
        if (pending === controller) {
          pending = null;
          payments.removeAttribute('aria-busy');
        }
      }
    }

    function dismissChartPoint() {
      if (!inspectedPaymentPoint) return;
      const chart = inspectedPaymentPoint.closest('[data-payment-chart]');
      const popover = chart.querySelector('[data-payment-chart-popover]');
      inspectedPaymentPoint.setAttribute('aria-expanded', 'false');
      popover.inert = true;
      inspectedPaymentPoint = null;
    }

    function positionChartPopover() {
      const point = inspectedPaymentPoint;
      if (!point) return;
      const chart = point.closest('[data-payment-chart]');
      const scroll = chart.querySelector('[data-payment-chart-scroll]').getBoundingClientRect();
      const popover = chart.querySelector('[data-payment-chart-popover]');
      const bounds = chart.getBoundingClientRect();
      const bar = point.querySelector('.ops-payments__chart-bar').getBoundingClientRect();
      const viewport = window.visualViewport;
      const screenLeft = viewport?.offsetLeft ?? 0;
      const screenRight = screenLeft + (viewport?.width ?? document.documentElement.clientWidth);
      const left = Math.max(bounds.left, screenLeft) + 8;
      const right = Math.min(bounds.right, screenRight) - 8;
      if (bar.right <= Math.max(scroll.left, left) || bar.left >= Math.min(scroll.right, right)) {
        dismissChartPoint();
        return;
      }

      popover.style.maxWidth = Math.max(0, right - left) + 'px';
      const width = popover.offsetWidth;

      const after = bar.right + 8;
      const before = bar.left - width - 8;
      const x = after + width <= right ? after : before >= left ? before
        : Math.max(left, Math.min(right - width, bar.left + (bar.width - width) / 2));
      const screenTop = viewport?.offsetTop ?? 0;
      const screenBottom = screenTop + (viewport?.height ?? document.documentElement.clientHeight);
      const top = Math.max(bounds.top, screenTop) + 8;
      const bottom = Math.min(bounds.bottom, screenBottom) - 8;
      if (bottom <= top) {
        dismissChartPoint();
        return;
      }
      popover.style.maxHeight = (bottom - top) + 'px';
      const height = popover.offsetHeight;
      const preferredTop = x === after || x === before ? bar.top - 12 : bar.top - height - 8;
      const y = Math.max(top, Math.min(bottom - height, preferredTop));
      popover.style.left = x - bounds.left - chart.clientLeft + 'px';
      popover.style.top = y - bounds.top - chart.clientTop + 'px';
    }

    function inspectChartPoint(event) {
      const point = event.target.closest('[data-payment-point]');
      if (!point) return;
      const chart = point.closest('[data-payment-chart]');
      const popover = chart.querySelector('[data-payment-chart-popover]');
      const link = popover.querySelector('[data-payment-chart-link]');
      if (point !== inspectedPaymentPoint) {
        inspectedPaymentPoint?.setAttribute('aria-expanded', 'false');
        inspectedPaymentPoint = point;
        popover.querySelector('[data-payment-chart-period]').textContent = point.dataset.periodLabel;
        popover.querySelector('[data-payment-chart-value]').textContent = point.dataset.amountLabel;
        if (link) link.href = point.dataset.paymentDrilldown;
        positionChartPopover();
        if (!inspectedPaymentPoint) return;
        point.setAttribute('aria-expanded', 'true');
        popover.inert = false;
      }
      if (event.type === 'click' && event.detail === 0) link?.focus({ preventScroll: true });
    }

    results.addEventListener('pointerover', event => {
      if (event.pointerType === 'mouse' && event.target.closest('.ops-payments__chart-bar, .ops-payments__chart-label')) {
        inspectChartPoint(event);
      }
    });
    results.addEventListener('focusin', inspectChartPoint);
    results.addEventListener('click', inspectChartPoint);
    document.addEventListener('pointerdown', event => {
      if (!event.target.closest('[data-payment-chart]')) dismissChartPoint();
    });
    document.addEventListener('keydown', event => {
      if (event.key !== 'Escape' || !inspectedPaymentPoint) return;
      const popover = inspectedPaymentPoint.closest('[data-payment-chart]').querySelector('[data-payment-chart-popover]');
      if (popover.contains(document.activeElement)) inspectedPaymentPoint.focus({ preventScroll: true });
      dismissChartPoint();
    });
    window.addEventListener('scroll', positionChartPopover, { capture: true, passive: true });
    window.addEventListener('resize', positionChartPopover);
    window.visualViewport?.addEventListener('resize', positionChartPopover);
    window.visualViewport?.addEventListener('scroll', positionChartPopover);

    payments.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      const link = event.target.closest('#payment-history a[data-table-page]');
      if (!link) return;
      const page = new URL(link.href).searchParams.get('payment_page');
      if (page === null) return;
      event.preventDefault();
      if (page !== paymentHistory().dataset.paymentPage || pending) refreshPayments(page, true);
    });
    window.addEventListener('popstate', () => {
      const page = new URLSearchParams(location.search).get('payment_page') ?? '1';
      if (page !== paymentHistory().dataset.paymentPage || pending) refreshPayments(page);
    });
    window.setInterval(refreshPayments, 60000);
    document.addEventListener('visibilitychange', () => refreshPayments());
    window.addEventListener('online', () => refreshPayments());
  }

  const accountDialog = document.getElementById('new-account');
  if (typeof accountDialog?.showModal === 'function') {
    const trigger = document.querySelector('.ops-account-create-trigger');
    trigger.addEventListener('click', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      const selectedRole = document.querySelector('[data-account-category][aria-pressed="true"]')?.dataset.accountCategory;
      const role = accountDialog.querySelector('#new-account-role');
      role.value = [...role.options].some(option => option.value === selectedRole)
        ? selectedRole : role.options[0].value;
      accountDialog.showModal();
    });
    accountDialog.querySelectorAll('[data-close-account-create]').forEach(link => {
      link.addEventListener('click', event => {
        event.preventDefault();
        accountDialog.close();
      });
    });
    if (accountDialog.open) {
      accountDialog.close();
      accountDialog.showModal();
    }
    accountDialog.addEventListener('close', () => {
      if (accountDialog.open) return;
      accountDialog.querySelectorAll('input[type="password"]').forEach(input => {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
      });
      trigger.focus({ preventScroll: true });
    });
  }

  const bootstrap = document.getElementById('operations-data');
  if (!bootstrap) return;

  let data = JSON.parse(bootstrap.textContent);
  let parkingAvailability = data.parking_availability;
  const { create: tableRequest, pageLabel } = window.MyParkTableRequest;
  const tables = [], pending = new Set();
  let refreshController, refreshSequence = 0;
  let parkingMap, availabilityPending = false;
  const money = v => 'RM ' + Number(v).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const duration = hours => hours === 0.5 ? translate('30 minutes')
    : translate(hours === 1 ? '{count} hour' : '{count} hours', { count: hours });
  const title = v => translate(v.charAt(0).toUpperCase() + v.slice(1));
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
  const btn = (text, fn, cls = 'ops-button') => { const n = el('button', cls, text); n.type = 'button'; n.addEventListener('click', fn); return n; };
  const toast = (text, type) => window.MyParkToast?.show(text, type);
  const reservationBars = document.querySelector('[data-reservation-bars]');
  const reservationEmpty = document.querySelector('[data-reservation-empty]');
  const reservationTotal = document.querySelector('[data-reservation-total]');
  const chartDates = document.querySelector('[data-reservation-dates]');
  const chartFrom = document.getElementById('chart-created-from');
  const chartTo = document.getElementById('chart-created-to');
  const chartPresets = chartDates?.querySelectorAll('[data-reservation-period]');
  const chartLocale = document.documentElement.lang || 'en-MY';
  const countFormat = new Intl.NumberFormat(chartLocale);
  const shareFormat = new Intl.NumberFormat(chartLocale, { style: 'percent', maximumFractionDigits: 1 });
  const reservationDateFormat = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kuala_Lumpur', year: 'numeric', month: '2-digit', day: '2-digit'
  });

  function reservationPeriods() {
    const parts = Object.fromEntries(reservationDateFormat.formatToParts().map(({ type, value }) => [type, value]));
    const today = parts.year + '-' + parts.month + '-' + parts.day;
    const weekStart = new Date(today + 'T00:00:00Z');
    weekStart.setUTCDate(weekStart.getUTCDate() - 6);
    return { all: ['', ''], today: [today, today], week: [weekStart.toISOString().slice(0, 10), today] };
  }

  function renderReservationChart() {
    if (!reservationBars) return;
    const from = chartFrom.value;
    const to = chartTo.value;
    const filtered = Boolean(from || to);
    let counts = data.summary;
    if (filtered) {
      counts = { scheduled: 0, active: 0, completed: 0, cancelled: 0, reservations: 0 };
      for (const { created_day: day, status } of data.reservations) {
        if (!day || (from && day < from) || (to && day > to)) continue;
        counts.reservations++;
        if (data.reservation_statuses.includes(status)) counts[status]++;
      }
    }

    const total = counts.reservations;
    for (const row of reservationBars.children) {
      const count = counts[row.dataset.reservationStatus];
      const share = total ? count / total : 0;
      row.querySelector('[data-reservation-bar]').style.setProperty('--status-share', (share * 100) + '%');
      row.querySelector('[data-reservation-count]').textContent = countFormat.format(count);
      row.querySelector('[data-reservation-share]').textContent = shareFormat.format(share);
    }

    const formattedTotal = countFormat.format(total);
    if (reservationTotal.textContent !== formattedTotal) reservationTotal.textContent = formattedTotal;
    reservationBars.hidden = total === 0;
    reservationEmpty.textContent = translate(filtered ? 'No parking sessions in this date range.' : 'No parking sessions yet');
    reservationEmpty.hidden = total > 0;

    const periods = reservationPeriods();
    for (const preset of chartPresets) {
      const [start, end] = periods[preset.dataset.reservationPeriod];
      preset.setAttribute('aria-pressed', String(start === from && end === to));
    }
  }

  if (chartDates) {
    const syncChartDates = window.MyParkDateRange?.enhance(chartFrom, chartTo, renderReservationChart);
    function onChartDateChange() {
      if (chartFrom.value && chartTo.value && chartFrom.value > chartTo.value) {
        [chartFrom.value, chartTo.value] = [chartTo.value, chartFrom.value];
        syncChartDates?.();
      }
      renderReservationChart();
    }
    chartFrom.addEventListener('change', onChartDateChange);
    chartTo.addEventListener('change', onChartDateChange);
    for (const preset of chartPresets) {
      preset.addEventListener('click', () => {
        [chartFrom.value, chartTo.value] = reservationPeriods()[preset.dataset.reservationPeriod];
        syncChartDates?.();
        renderReservationChart();
      });
    }
    chartDates.hidden = false;
    renderReservationChart();
  }
  const attention = document.getElementById('needs-attention');
  const attentionList = attention?.querySelector('[data-attention-list]');
  let lastAttention = '';
  function renderAttention() {
    if (!attention) return;
    const rows = [];
    const pendingLeave = data.summary.pending_leave_requests ?? 0;
    if (pendingLeave > 0) rows.push({
      title: translate('Pending leave requests'),
      detail: translate(pendingLeave === 1 ? '1 leave request awaiting review' : '{count} leave requests awaiting review',
        { count: pendingLeave }),
      action: translate('Review leave requests'),
      href: 'admin/attendance.php?leave-review_filter=pending#attendance-management'
    });
    const exceptionCount = data.summary.attendance_exceptions_today ?? 0;
    if (exceptionCount > 0) rows.push({
      title: translate('Attendance exceptions'),
      detail: translate('{count} shifts need attention today', { count: exceptionCount }),
      action: translate('Review today’s exceptions'),
      href: 'admin/employee-attendance.php?tab=exceptions#report-rows'
    });
    const pendingReviews = data.summary.pending_oku_reviews ?? 0;
    if (pendingReviews > 0) {
      rows.push({
        title: translate('OKU Verification'),
        detail: translate(pendingReviews === 1 ? '1 submission awaiting review' : '{count} submissions awaiting review',
          { count: pendingReviews }),
        action: translate('Review pending submissions'),
        href: 'admin/oku-verification.php?oku_status=pending'
      });
    }
    for (const lot of parkingAvailability?.locations ?? []) {
      if (lot.capacity === null) {
        rows.push({
          title: lot.name, detail: translate('Capacity unavailable'), action: translate('Edit parking location'),
          href: 'admin/add-parking-location.php?edit=' + encodeURIComponent(lot.id)
        });
        continue;
      }
      const full = lot.capacity > 0 && lot.available === 0;
      const labels = [['regular', 'Zone A full'], ['zone_b', 'Zone B full'], ['oku', 'OKU bays full']]
        .filter(([kind]) => lot.bays[kind].capacity > 0 && lot.bays[kind].available === 0)
        .map(([, label]) => translate(label));
      if (!full && !labels.length) continue;
      rows.push({
        title: lot.name, detail: full ? translate('Location full') : labels.join(' · '),
        capacityAlert: true,
        action: translate('View active parking sessions'),
        href: 'admin/reservations.php?' + new URLSearchParams({ location: lot.id, status: 'active' })
      });
    }

    const fingerprint = JSON.stringify(rows);
    if (fingerprint === lastAttention) return;
    lastAttention = fingerprint;
    const focused = attentionList.contains(document.activeElement) ? document.activeElement.getAttribute('href') : null;
    let restoreFocus;
    attentionList.replaceChildren(...rows.map(row => {
      const item = el('li', 'ops-attention-item');
      const text = el('div');
      text.append(el('strong', '', row.title), el('span', 'ops-attention-detail', row.detail));
      item.append(text);
      if (row.capacityAlert) {
        const badge = el('span', 'ops-attention-capacity-badge', row.detail);
        badge.setAttribute('aria-hidden', 'true');
        item.append(badge);
      }
      const link = el('a', row.capacityAlert ? 'btn' : 'ops-button', row.action);
      link.href = row.href;
      link.setAttribute('aria-label', row.action + ' · ' + row.title);
      if (row.href === focused) restoreFocus = link;
      item.append(link);
      return item;
    }));
    attentionList.hidden = !rows.length;
    attention.querySelector('[data-attention-empty]').hidden = Boolean(rows.length);
    attention.hidden = false;
    if (focused) {
      const heading = attention.querySelector('h2');
      heading.tabIndex = -1;
      (restoreFocus ?? heading).focus({ preventScroll: true });
    }
  }
  renderAttention();

  function icon(search = false) {
    const n = el('span', 'ops-icon'); n.setAttribute('aria-hidden', 'true');
    // Only static markup; all record values are inserted with textContent.
    n.innerHTML = search ? '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg>' : '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path class="ops-sort-up" d="m4 6 4-4 4 4"/><path class="ops-sort-down" d="m4 10 4 4 4-4"/></svg>';
    return n;
  }
  const dialog = document.getElementById('ops-dialog');
  let dialogOrigin, dialogFallback;
  dialog?.querySelector('[data-dialog-cancel]').addEventListener('click', () => dialog.close());
  dialog?.addEventListener('close', () => {
    if (dialogOrigin?.isConnected) dialogOrigin.focus();
    else if (dialogFallback?.isConnected) dialogFallback.focus();
  });
  function openDetailsDialog(heading, content, origin) {
    dialogOrigin = origin;
    dialogFallback = origin?.closest('.ops-panel')?.querySelector('.ops-search input');
    dialog.querySelector('#ops-dialog-title').textContent = heading;
    dialog.querySelector('[data-dialog-body]').replaceChildren(content);
    dialog.showModal();
    dialog.querySelector('[data-dialog-cancel]').focus();
  }
  const photoPreview = document.getElementById('account-photo-preview');
  function accountAvatar(record) {
    const avatar = el('span', 'ops-account-avatar', record.avatar_initial);
    avatar.setAttribute('aria-hidden', 'true');
    if (record.avatar_url) {
      const photo = el('img');
      photo.alt = '';
      photo.width = 40;
      photo.height = 40;
      photo.loading = 'lazy';
      photo.setAttribute('data-loading', '');
      photo.addEventListener('load', () => {
        photo.removeAttribute('data-loading');
        avatar.classList.add('has-photo');
        if (typeof photoPreview?.showModal !== 'function' || !avatar.parentNode) return;
        const trigger = el('button', 'ops-account-avatar-trigger');
        trigger.type = 'button';
        trigger.dataset.accountPhotoPreview = translate('Profile picture of {name}', { name: record.name });
        trigger.setAttribute('aria-label', translate('Preview profile picture for {name}', { name: record.name }));
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-controls', photoPreview.id);
        avatar.replaceWith(trigger);
        trigger.append(avatar);
      }, { once: true });
      photo.addEventListener('error', () => photo.remove(), { once: true });
      photo.src = record.avatar_url;
      avatar.append(photo);
    }
    return avatar;
  }
  const activityTimeFormat = new Intl.DateTimeFormat(document.documentElement.lang || 'en-MY', {
    timeZone: 'Asia/Kuala_Lumpur', year: 'numeric', month: 'short', day: 'numeric',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
  });
  const columns = {
    accounts: [
      { key: 'profile_picture', label: translate('Profile picture'), sortable: false, tableOnly: true },
      { key: 'name', label: translate('Name'), wide: true }, { key: 'email', label: translate('Email'), wide: true },
      { key: 'role_label', label: translate('Role') }, { key: 'status', label: translate('Status') },
      { key: 'last_online_ts', label: translate('Last online'), tableOnly: true }, { key: 'actions', label: translate('Actions') }
    ],
    reservations: [
      { key: 'id', label: translate('ID'), number: true }, { key: 'user', label: translate('Member'), wide: true },
      { key: 'lot', label: translate('Location'), wide: true }, { key: 'plate', label: translate('Plate') },
      { key: 'hours', label: translate('Duration'), number: true }, { key: 'fee', label: translate('Fee'), number: true },
      { key: 'status', label: translate('Status') }, { key: 'created_ts', label: translate('Created'), detailOnly: true },
      { key: 'actions', label: translate('Actions') }
    ]
  };
  class ManagementTable {
    constructor(host, kind) {
      this.host = host; this.kind = kind; this.panel = host.closest('.ops-panel'); this.columns = columns[kind];
      this.heading = kind === 'accounts' ? translate('Account Management') : translate('Parking sessions');
      this.storageKey = 'MyPark:operations:preferences:' + data.actor_id + ':' + kind;
      let prefs = {}; try { prefs = JSON.parse(localStorage.getItem(this.storageKey) || '{}') || {}; } catch (_) { /* Optional storage. */ }
      const location = host.dataset.initialLocation || '';
      this.state = { q: '', status: host.dataset.initialStatus || '', role: '', location, payment: host.dataset.initialPayment || '', from: '', to: '', sort: 'id', dir: kind === 'accounts' ? 'asc' : 'desc', page: 1, size: [10, 25, 50].includes(prefs.size) ? prefs.size : 10 };
      this.request = tableRequest();
      this.build(); this.updateOptions(); this.load();
    }
    buildAccountCategories() {
      const categories = [
        ['', 'Total Accounts', 'All Accounts', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-4m-3-7a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm-8 0a3 3 0 1 0 0 6'],
        ['driver', 'Members', 'Members', 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z'],
        ['staff', 'Staff', 'Staff', 'M4 7h16v14H4zM9 7V3h6v4M8 12h1m4 0h3m-8 4h1m4 0h3'],
        ['admin', 'Operations Admins', 'Operations Admins', 'm12 3 8 3v6c0 5-5 8-8 9-3-1-8-4-8-9V6l8-3Zm-3 9 2 2 4-4'],
        ['superadmin', 'Management', 'Management', 'm12 3 8 3v6c0 5-5 8-8 9-3-1-8-4-8-9V6l8-3Zm0 5 1 2 2 .3-1.5 1.5.4 2.2-1.9-1-1.9 1 .4-2.2L9 10.3l2-.3 1-2Z'],
      ];
      const cards = el('div', 'ops-account-cards');
      const strip = el('div', 'ops-account-category-scroll');
      const tabs = el('div', 'ops-account-categories');
      tabs.setAttribute('role', 'group');
      tabs.setAttribute('aria-label', translate('Account categories'));
      tabs.append(el('span', 'ops-account-indicator'));
      strip.append(tabs);
      const getIcon = path => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        [[ 'viewBox', '0 0 24 24' ], ['fill', 'none'], ['stroke', 'currentColor'],
          ['stroke-width', '1.7'], ['stroke-linecap', 'round'], ['stroke-linejoin', 'round'],
          ['aria-hidden', 'true']].forEach(([key, value]) => svg.setAttribute(key, value));
        const line = document.createElementNS(svg.namespaceURI, 'path');
        line.setAttribute('d', path);
        svg.append(line);
        return svg;
      };
      const summaries = [
        ['all', 'Total Accounts', categories[0][3]], ['active', 'Active', categories[1][3]],
        ['restricted', 'Restricted', categories[3][3]], ['blocked', 'Blocked', 'M7 10V7a5 5 0 0 1 10 0v3M5 10h14v11H5z'],
        ['superadmin', 'Management', categories[4][3]],
      ];
      this.accountSummary = summaries.map(([key, caption, path]) => {
        const card = el('div', 'ops-account-card');
        card.dataset.accountAccent = key;
        const count = el('strong', 'ops-account-card-count');
        const badge = el('span', 'ops-account-card-icon');
        badge.append(getIcon(path));
        const name = el('span', 'ops-account-card-label', translate(caption));
        name.append(count);
        card.append(badge, name);
        cards.append(card);
        return {key, count};
      });
      this.accountTabs = categories.map(([role, , tabLabel, path], index) => {
        const tab = btn('', () => select(index), 'ops-account-tab');
        tab.dataset.accountCategory = role;
        tab.append(getIcon(path), el('span', '', translate(tabLabel)));
        tabs.append(tab);
        return {role, tab};
      });
      const select = (index, focus = false) => {
        const next = this.accountTabs[index];
        if (!next) return;
        const current = this.accountTabs.findIndex(item => item.role === this.state.role);
        if (index !== current) {
          this.state.role = next.role;
          this.categorySlide = index > current ? 1 : -1;
          this.paged = null;
          this.tbody.replaceChildren();
          this.counter.textContent = '';
          this.pager.replaceChildren();
          this.syncAccountCategories();
          this.changed(true);
        }
        const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth';
        strip.scrollTo({left: next.tab.offsetLeft - (strip.clientWidth - next.tab.offsetWidth) / 2, behavior});
        if (focus) next.tab.focus({preventScroll: true});
      };
      tabs.addEventListener('keydown', event => {
        const index = this.accountTabs.findIndex(item => item.tab === event.target);
        if (index < 0) return;
        const last = this.accountTabs.length - 1;
        const destination = {ArrowRight: (index + 1) % (last + 1), ArrowLeft: (index + last) % (last + 1), Home: 0, End: last}[event.key];
        if (destination === undefined) return;
        event.preventDefault();
        select(destination, true);
      });
      let touchStart;
      tabs.addEventListener('touchstart', event => {
        touchStart = event.touches.length === 1 ? event.touches[0] : null;
      }, {passive: true});
      tabs.addEventListener('touchend', event => {
        if (!touchStart) return;
        const touch = event.changedTouches[0];
        const dx = touch.clientX - touchStart.clientX;
        const dy = touch.clientY - touchStart.clientY;
        touchStart = null;
        if (Math.abs(dx) < 45 || Math.abs(dx) <= Math.abs(dy)) return;
        if (event.cancelable) event.preventDefault();
        const index = this.accountTabs.findIndex(item => item.role === this.state.role);
        select(index + (dx < 0 ? 1 : -1));
      });
      this.accountCategories = tabs;
      this.host.prepend(cards, strip);
    }
    syncAccountCategories() {
      const counts = new Map();
      for (const account of data.accounts) {
        counts.set(account.role, (counts.get(account.role) ?? 0) + 1);
        counts.set(account.status, (counts.get(account.status) ?? 0) + 1);
      }
      this.accountSummary.forEach(({key, count}) => {
        count.textContent = (key === 'all' ? data.accounts.length : (counts.get(key) ?? 0)).toLocaleString();
      });
      this.accountTabs.forEach(({role, tab}, index) => {
        const selected = role === this.state.role;
        tab.setAttribute('aria-pressed', String(selected));
        tab.tabIndex = selected ? 0 : -1;
        if (selected) this.accountCategories.style.setProperty('--account-category', index);
      });
    }
    save() {
      try { localStorage.setItem(this.storageKey, JSON.stringify({ size: this.state.size })); } catch (_) { /* Optional storage. */ }
    }
    changed(filtering = false) {
      this.state.page = 1;
      this.load(undefined, false, filtering);
    }
    load(focus, background = false, filtering = false) {
      clearTimeout(this.debounce);
      this.debounce = null;
      this.notice.hidden = true;
      const { page, ...state } = this.state;
      if (filtering || !state.q.trim()) this.searchWrap.removeAttribute('data-searching');
      const params = new URLSearchParams({ table: this.kind, ...state, row_page: page });
      if (background) params.set('background', '1');
      if (!background) this.renderTags();
      return this.request.run(async signal => {
        const response = await fetch('api/dashboard.php?' + params, { credentials: 'same-origin', cache: 'no-store', signal });
        const result = await readResponse(response);
        if (!Array.isArray(result.table?.rows)) throw new Error(translate('The table could not be updated.'));
        return result.table;
      }, pageData => {
        if (background && (pending.size || document.querySelector('dialog[open]'))) return;
        const slideRows = focus === 'page' && this.paged?.page !== pageData.page;
        this.paged = pageData;
        this.state.page = pageData.page;
        this.appliedSort = state.sort;
        this.appliedDirection = state.dir;
        const active = document.activeElement;
        const inPager = this.pager.contains(active);
        const restoreFocus = this.table.contains(active) || inPager;
        const focusKey = focus ?? (inPager ? 'page' : active?.closest('th')?.dataset.column);
        this.render(background, slideRows);
        if (!background) this.animateAccountRows();
        if (restoreFocus && (focus || background)) {
          const target = focusKey === 'page' ? this.pager.querySelector('[aria-current="page"]')
            : this.thead.querySelector('[data-column="' + focusKey + '"] button');
          (target ?? this.search).focus();
        }
      }, error => this.error(error.message, () => this.load(focus, false, filtering)), busy => {
        this.pageBusy = busy;
        this.loading.toggleAttribute('data-filtering', busy && filtering);
        if (!busy) this.searchWrap.removeAttribute('data-searching');
        if (!background) this.updateLoading();
      });
    }
    build() {
      const toolbar = el('div', 'ops-toolbar');
      this.searchWrap = el('div', 'ops-search');
      this.host.replaceChildren(toolbar);
      this.search = el('input'); this.search.type = 'search'; this.search.placeholder = this.kind === 'accounts' ? translate('Search name or email') : translate('Search member, plate or location'); this.search.setAttribute('aria-label', this.search.placeholder);
      this.search.addEventListener('input', () => {
        this.state.q = this.search.value;
        this.request.cancel(); this.loadingState(false);
        this.searchWrap.toggleAttribute('data-searching', this.state.q.trim() !== '');
        this.clearSearch.hidden = !this.search.value;
        clearTimeout(this.debounce); this.debounce = setTimeout(() => this.changed(), 300);
      });
      this.clearSearch = btn(translate('Clear'), () => { this.state.q = ''; this.search.value = ''; this.changed(); this.search.focus(); }, 'ops-search-clear');
      this.clearSearch.setAttribute('aria-label', translate('Clear search')); this.searchWrap.append(icon(true), this.search, this.clearSearch); toolbar.append(this.searchWrap);
      this.filters = {};
      const filters = this.kind === 'accounts' ? [['status', translate('Status')]] : [['status', translate('Status')], ['location', translate('Location')]];
      if (this.kind === 'reservations' && data.can_export) filters.push(['payment', translate('Payment status')]);
      filters.forEach(([key, label]) => {
        const input = el('select'); input.setAttribute('aria-label', label);
        input.addEventListener('change', () => { this.state[key] = input.value; this.changed(true); });
        this.filters[key] = input; toolbar.append(input);
      });
      if (data.can_export) {
        this.export = btn(translate('Export Report'), () => this.exportRows(), 'ops-button ops-export-button');
        toolbar.append(this.export);
      }
      if (this.kind === 'reservations') {
        this.dateGroup = el('div', 'ops-dates');
        const updateDates = () => {
          const { from, to } = this.filters;
          this.state.from = from.value;
          this.state.to = to.value;
          from.max = to.value;
          to.min = from.value;
          this.changed(true);
        };
        [['from', translate('Created from')], ['to', translate('Created to')]].forEach(([key, text]) => {
          const field = el('div'), label = el('label', '', text), input = el('input');
          input.id = 'reservation-created-' + key;
          input.type = 'date';
          label.htmlFor = input.id;
          input.addEventListener('change', updateDates);
          this.filters[key] = input;
          field.append(label, input);
          this.dateGroup.append(field);
        });
        toolbar.append(this.dateGroup);
        this.syncDateRange = window.MyParkDateRange?.enhance(this.filters.from, this.filters.to, updateDates);
      }
      this.tags = el('div', 'ops-filter-tags'); this.notice = el('div', 'ops-notice'); this.notice.hidden = true; this.notice.setAttribute('role', 'alert');
      this.loading = el('p', 'ops-loading table-filter-status'); this.loading.hidden = true; this.loading.setAttribute('role', 'status');
      this.scroll = el('div', 'ops-table-scroll'); this.scroll.tabIndex = 0; this.scroll.setAttribute('role', 'region'); this.scroll.setAttribute('aria-label', this.heading + ', scroll for more columns');
      this.table = el('table', 'ops-table'); this.table.setAttribute('aria-label', this.heading);
      this.thead = el('thead'); this.tbody = el('tbody'); this.table.append(this.thead, this.tbody); this.scroll.append(this.table);
      const footer = el('div', 'table-footer ops-table-footer'); this.counter = el('p', 'ops-result-count'); this.counter.setAttribute('role', 'status');
      const label = el('label', 'table-page-size', translate('Rows per page')), size = el('select');
      [10, 25, 50].forEach(n => size.add(new Option(String(n), String(n)))); size.value = String(this.state.size);
      size.addEventListener('change', () => { this.state.size = Number(size.value); this.save(); this.changed(); }); label.append(size);
      this.pager = el('nav', 'pagination'); this.pager.setAttribute('aria-label', this.heading + ' · ' + translate('Pagination')); footer.append(this.counter, this.pager, label);
      const scrollHint = el('p', 'ops-mobile-table-hint', translate('Swipe the table to see more columns.'));
      this.host.append(this.tags, this.notice, this.loading, scrollHint, this.scroll, footer);
      if (this.kind === 'accounts') {
        this.buildAccountCategories();
        this.scroll.addEventListener('scroll', () => {
          if (CSS.supports('selector(:popover-open)')) this.scroll.querySelector(':popover-open')?.hidePopover();
        }, {passive: true});
      }
    }
    updateOptions() {
      const values = this.kind === 'accounts'
        ? { status: data.account_statuses.map(v => [v, title(v)]) }
        : {
            status: data.reservation_statuses.filter(v => v !== 'scheduled').map(v => [v, title(v)]),
            location: [...new Map([
              ...data.reservations.map(r => [String(r.lot_id), r.lot]),
              ...(parkingAvailability?.locations ?? []).map(lot => [String(lot.id), lot.name])
            ])]
          };
      if (this.filters.payment) values.payment = [['paid', translate('Paid')]];
      Object.entries(values).forEach(([key, options]) => {
        const control = this.filters[key], current = this.state[key];
        const emptyOption = { status: 'All statuses', role: 'All roles', location: 'All locations', payment: 'All payments' }[key];
        control.replaceChildren(new Option(translate(emptyOption), ''));
        options.forEach(([v, t]) => control.add(new Option(key === 'role' ? translate(t) : t, v)));
        if (current && !options.some(([v]) => v === current)) control.add(new Option(current + ' (unavailable)', current)); control.value = current;
      });
      if (this.accountTabs) this.syncAccountCategories();
      if (this.dateGroup) this.dateGroup.hidden = !data.reservations.some(r => r.created_ts != null) && !this.state.from && !this.state.to;
    }
    clear() {
      this.state.q = ''; this.search.value = '';
      Object.entries(this.filters).forEach(([key, input]) => { this.state[key] = ''; input.value = ''; if (input.type === 'date') { input.min = ''; input.max = ''; } }); this.changed(true);
    }
    renderTags() {
      this.syncDateRange?.();
      this.tags.replaceChildren();
      const labels = { q: translate('Search'), role: translate('Role'), status: translate('Status'), location: translate('Location'), payment: translate('Payment status'), from: translate('Created from'), to: translate('Created to') };
      Object.keys(labels).forEach(key => {
        if (!this.state[key].trim() || (key === 'role' && this.accountTabs)) return;
        const control = this.filters[key], value = control?.selectedOptions ? control.selectedOptions[0]?.textContent : this.state[key].trim();
        const chip = btn(labels[key] + ': ' + value + ' ×', () => {
          this.state[key] = ''; if (key === 'q') this.search.value = ''; else control.value = '';
          if (this.filters.from) { this.filters.from.max = this.state.to; this.filters.to.min = this.state.from; }
          this.changed(key !== 'q'); this.search.focus();
        }, 'ops-filter-tag'); chip.setAttribute('aria-label', 'Remove ' + labels[key] + ' filter: ' + value); this.tags.append(chip);
      });
      if (this.tags.childElementCount) this.tags.append(btn(translate('Clear filters'), () => { this.clear(); this.search.focus(); }, 'ops-link-button'));
      this.tags.hidden = !this.tags.childElementCount; this.clearSearch.hidden = !this.search.value;
    }
    render(background = false, slideRows = false) {
      const page = this.paged;
      if (!page) return;
      const totalBadge = this.panel.querySelector('[data-total]');
      if (totalBadge) totalBadge.textContent = translate('{count} records', { count: data[this.kind].length });
      if (!background) this.renderTags();
      const visible = this.columns.filter(c => !c.detailOnly), header = el('tr');
      visible.forEach(c => {
        const th = el('th', (c.number ? 'ops-number ' : '') + (c.wide ? 'ops-wide' : '')); th.scope = 'col'; th.dataset.column = c.key;
        if (c.key === 'actions' || c.sortable === false) th.textContent = c.label;
        else {
          if (this.appliedSort === c.key) th.setAttribute('aria-sort', this.appliedDirection === 'asc' ? 'ascending' : 'descending');
          const nextDirection = this.state.sort === c.key && this.state.dir === 'asc' ? translate('descending') : translate('ascending');
          const sort = btn('', () => {
            this.state.dir = this.state.sort === c.key && this.state.dir === 'asc' ? 'desc' : 'asc';
            this.state.sort = c.key; this.state.page = 1; this.load(c.key);
          }, 'ops-sort'); sort.setAttribute('aria-label', translate('Sort by {label}, {direction}', { label: c.label, direction: nextDirection })); sort.append(el('span', 'ops-sort-label', c.label), icon()); th.append(sort);
        } header.append(th);
      }); this.thead.replaceChildren(header);
      const body = el('tbody', slideRows ? 'ajax-table-rows-slide-in' : '');
      page.rows.forEach(record => {
        const tr = el('tr'); visible.forEach(c => {
          const td = el('td', c.number ? 'ops-number' : ''); td.dataset.column = c.key;
          if (c.key === 'actions') td.append(this.actions(record));
          else if (c.key === 'profile_picture') td.append(accountAvatar(record));
          else if (this.kind === 'accounts' && c.key === 'role_label') {
            td.append(el('span', 'ops-account-role', translate(record.role_label)));
          }
          else if (c.key === 'status') td.append(el('span', 'ops-badge ops-badge--' + record.status, title(record.status)));
          else if (c.key === 'last_online_ts') {
            if (record.last_online_ts) {
              const date = new Date(record.last_online_ts * 1000);
              const time = el('time', '', activityTimeFormat.format(date) + ' MYT');
              time.dateTime = date.toISOString();
              td.append(time);
            } else {
              td.textContent = translate('No activity recorded');
            }
          }
          else { const value = c.key === 'fee' ? money(record.fee) : c.key === 'hours' ? duration(record.hours) : c.key === 'created_ts' ? record.created_at || '—' : c.key === 'role_label' ? translate(record[c.key]) : record[c.key]; const text = el('span', 'ops-cell-text', value); text.title = String(value); td.append(text); }
          tr.append(td);
        }); body.append(tr);
      });
      if (!page.total) {
        const tr = el('tr'), td = el('td', 'ops-empty'); td.colSpan = visible.length;
        const emptyText = data[this.kind].length
          ? (this.kind === 'reservations' ? translate('No matching parking sessions') : translate('No matching accounts'))
          : (this.kind === 'reservations' ? translate('No parking sessions yet') : translate('No accounts yet'));
        td.append(el('strong', '', translate(emptyText)));
        if (data[this.kind].length && (!this.accountTabs || this.state.q || this.state.status)) td.append(btn(translate('Clear filters'), () => { this.clear(); this.search.focus(); })); tr.append(td); body.append(tr);
      }
      this.tbody.replaceWith(body);
      this.tbody = body;
      this.counter.textContent = pageLabel(page);
      window.MyParkTableData.renderPager(this.pager, page, number => {
        this.state.page = number;
        this.load('page');
      });
    }
    animateAccountRows() {
      if (!this.categorySlide) return;
      const offset = this.categorySlide * 16;
      this.categorySlide = 0;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      this.tbody.animate([{ opacity: .45, transform: 'translateX(' + offset + 'px)' },
        { opacity: 1, transform: 'translateX(0)' }], { duration: 240, easing: 'ease-out' });
    }
    actions(record) {
      const group = el('div', 'ops-row-actions'), key = this.kind + ':' + record.id;
      const view = btn(translate('View details'), () => this.details(record, view));
      view.setAttribute('aria-label', this.kind === 'accounts'
        ? translate('View details for {name}', { name: record.name })
        : translate('View details for parking session {id}', { id: record.id }));
      group.append(view);
      if (this.kind === 'accounts') {
        const block = record.status === 'active';
        const reason = record.id === data.actor_id ? 'You cannot block your own account.'
          : record.role === 'superadmin' ? 'This account is protected by role-based access control.'
          : !data.can_manage_accounts ? 'Only Management can block or unblock accounts.' : '';
        const action = btn('', () => {
          if (!reason && !pending.has(key)) this.restrictAccount(record, !block, action);
        });
        action.classList.add('ops-restriction-action', block ? 'is-block' : 'is-unblock');
        action.dataset.recordAction = record.id;
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(icon.namespaceURI, 'path');
        path.setAttribute('d', block ? 'M7 10V7a5 5 0 0 1 10 0v3M5 10h14v11H5z' : 'M7 10V7a5 5 0 0 1 9-3M5 10h14v11H5z');
        icon.append(path);
        action.append(icon, el('span', '', translate(block ? 'Block' : 'Unblock')));
        if (reason) {
          action.setAttribute('aria-disabled', 'true');
          action.title = translate(reason);
          action.setAttribute('aria-label', translate(block ? 'Block' : 'Unblock') + '. ' + translate(reason));
        }
        if (pending.has(key)) action.disabled = true;
        group.append(action);
      }
      return group;
    }
    restrictAccount(record, removing, origin) {
      window.MyParkAccountRestriction?.(record, removing, origin,
        async signal => readResponse(await fetch('api/dashboard.php?' + new URLSearchParams({ assess_account: record.id }), {
          signal, credentials: 'same-origin', cache: 'no-store',
        })),
        values => mutateAccount(this, record, removing, values));
    }
    details(record, origin) {
      const isAccount = this.kind === 'accounts';
      const dl = el('dl', isAccount ? 'ops-details ops-details--account' : 'ops-details');
      const fields = this.columns.filter(c => c.key !== 'actions' && !c.tableOnly);
      function addDetail(label, value) {
        const row = isAccount ? el('div', 'ops-details__row') : dl;
        row.append(el('dt', '', label), el('dd', '', value));
        if (isAccount) dl.append(row);
      }
      if (this.kind === 'reservations') fields.push({ key: 'city', label: 'City' }, { key: 'slot', label: 'Space' },
        { key: 'bay_label', label: translate('Parking bay type') });
      fields.forEach(c => {
        let value = record[c.key];
        if (c.key === 'fee') value = money(record.fee);
        else if (c.key === 'hours') value = duration(record.hours);
        else if (c.key === 'created_ts') value = record.created_at;
        else if (isAccount && c.key === 'status' && value) value = title(value);
        addDetail(c.label, value == null || value === '' ? '—' : value);
        if (isAccount && c.key === 'email' && data.can_export) {
          addDetail(translate('Phone'), record.phone || '—');
        }
      });
      if (this.kind === 'reservations' && data.can_export) {
        addDetail(translate('Amount paid'), money(record.paid_amount));
      }
      if (isAccount && data.can_manage_accounts) {
        if (record.status === 'blocked') {
          const expiry = record.blocked_until === null
            ? translate('Until manually unblocked')
            : new Intl.DateTimeFormat(document.documentElement.lang || 'en-MY', {
                dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kuala_Lumpur',
              }).format(new Date(record.blocked_until * 1000)) + ' MYT';
          addDetail(translate('Block duration'), expiry);
        }
        if (record.block_reason) {
          addDetail(translate('Reason for blocking'), record.block_reason);
        }
        const locations = record.role === 'superadmin' ? translate('All locations')
          : (record.attendance_locations || []).join(', ') || translate('No assigned locations');
        addDetail(translate('OKU review access'), translate(record.oku_review_access ? 'Granted' : 'No access'));
        addDetail(translate('Attendance locations'), locations);
        if (record.role === 'admin') {
          const link = el('a', '', translate('Manage admin permissions'));
          link.href = 'superadmin/admin-permissions.php?' + new URLSearchParams({ subject: record.id });
          const row = el('div', 'ops-details__row');
          const value = el('dd');
          value.append(link);
          row.append(el('dt', '', translate('Admin permissions')), value);
          dl.append(row);
        }
      }
      if (isAccount && data.can_manage_accounts && record.status === 'restricted') {
        const extra = btn(translate('Add restriction'), () => {
          dialog.close();
          this.restrictAccount(record, false, origin);
        });
        const row = el('div', 'ops-details__row');
        const value = el('dd');
        value.append(extra);
        row.append(el('dt', '', translate('Parking access restricted')), value);
        dl.append(row);
      }
      openDetailsDialog(isAccount ? translate('Account details') : translate('Parking session #{id}', { id: record.id }), dl, origin);
    }
    loadingState(value) {
      this.pageBusy = value;
      if (!value) this.loading.removeAttribute('data-filtering');
      this.updateLoading();
    }
    updateLoading() {
      const busy = Boolean(this.pageBusy || this.snapshotBusy);
      this.loading.hidden = !busy;
      this.loading.classList.toggle('ops-loading-animation', busy);
      this.loading.replaceChildren(...(busy
        ? [el('span', '', translate('Refreshing…'))]
        : []));
      this.table.setAttribute('aria-busy', String(busy));
    }
    error(message, retry) { this.notice.replaceChildren(el('span', '', message)); if (retry) this.notice.append(btn('Retry', retry)); this.notice.hidden = false; }
    async exportRows() {
      this.export.disabled = true; this.export.textContent = translate('Exporting…');
      const params = new URLSearchParams({ table: this.kind }); ['q', 'role', 'status', 'location', 'payment', 'from', 'to', 'sort', 'dir'].forEach(k => params.set(k, this.state[k]));
      try {
        const response = await fetch('api/export.php?' + params, { credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) throw new Error((await response.text()).slice(0, 240) || translate('Export failed.'));
        if (!response.headers.get('Content-Type')?.includes('text/csv')) throw new Error(translate('Unable to export. Please sign in again.'));
        const url = URL.createObjectURL(await response.blob()), link = el('a'); link.href = url; link.download = 'mypark-' + this.kind + '.csv'; document.body.append(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(url), 1000);
        toast('Filtered ' + this.kind + ' exported.', 'success');
      } catch (error) { this.error(error.message, () => this.exportRows()); }
      finally { this.export.disabled = false; this.export.textContent = translate('Export Report'); }
    }
  }
  function applySnapshot(next, background = false) {
    if (!next || !Array.isArray(next.accounts) || !Array.isArray(next.reservations) || !next.summary || !Number.isInteger(next.revision)) throw new Error(translate('The server returned incomplete table data. Existing records have been kept.'));
    if (next.revision < data.revision) return;
    data = next;
    if (!parkingMap) parkingAvailability = next.parking_availability;
    renderAttention();
    tables.forEach(t => { t.updateOptions(); t.load(undefined, background); });
    document.querySelectorAll('[data-ops-stat]').forEach(n => { const key = n.dataset.opsStat; n.textContent = key === 'revenue' ? money(data.summary[key]) : data.summary[key]; });
    renderReservationChart();
  }
  async function readResponse(response) {
    let result; try { result = await response.json(); } catch (error) {
      if (error.name === 'AbortError') throw error;
      throw new Error(translate('The server returned an unexpected response. Please refresh or sign in again.'));
    }
    if (!response.ok) throw new Error(translate(result?.error || 'The request could not be completed.')); return result;
  }
  function dashboardIsBusy() {
    return document.hidden || pending.size || document.querySelector('dialog[open]')
      || tables.some(table => table.pageBusy || table.debounce);
  }
  async function refresh(table, background = false) {
    if (background && (refreshController || dashboardIsBusy())) return;
    refreshController?.abort(); const sequence = ++refreshSequence; refreshController = new AbortController();
    const controller = refreshController;
    const timeout = window.setTimeout(() => controller.abort(), 8000);
    if (!background) { setRefreshing(table); table.notice.hidden = true; }
    try {
      const url = background ? 'api/dashboard.php?background=1' : 'api/dashboard.php';
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      const result = await readResponse(response);
      if (sequence === refreshSequence && (!background || !dashboardIsBusy())) applySnapshot(result.data, background);
    } catch (error) {
      if (table && sequence === refreshSequence && error.name !== 'AbortError') {
        table.error('Refresh failed. Existing records have been kept. ' + error.message, () => refresh(table));
      }
    } finally {
      window.clearTimeout(timeout);
      if (sequence === refreshSequence) {
        refreshController = null;
        if (!background) setRefreshing();
      }
    }
  }

  async function refreshAvailability() {
    if (document.hidden || availabilityPending) return;
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 8000);
    availabilityPending = true;

    try {
      const response = await fetch('api/availability.php?view=dashboard', {
        credentials: 'same-origin', cache: 'no-store', signal: controller.signal
      });
      const snapshot = await readResponse(response);
      if (!Array.isArray(snapshot.locations) || !Number.isFinite(Date.parse(snapshot.refreshed_at))) {
        throw new Error('Invalid availability snapshot.');
      }
      parkingAvailability = snapshot;
      renderAttention();
      parkingMap.update(snapshot);
    } catch (_) {
      parkingMap.showRefreshError();
    } finally {
      window.clearTimeout(timeout);
      availabilityPending = false;
    }
  }

  function setRefreshing(table = null) {
    tables.forEach(item => { item.snapshotBusy = item === table; item.updateLoading(); });
  }
  async function mutateAccount(table, record, removing, restriction) {
    const key = table.kind + ':' + record.id;
    if (pending.has(key)) throw new Error(translate('Saving…'));
    refreshController?.abort();
    refreshController = null;
    ++refreshSequence;
    setRefreshing();
    pending.add(key);
    const payload = new FormData();
    Object.entries({
      action: 'toggle_user', id: record.id, status: removing ? 'active' : 'blocked',
      block_reason: restriction.reason ?? '', block_duration: restriction.duration ?? '',
      reason_code: restriction.reason_code ?? '', block_until: restriction.until ?? '',
      restriction_id: restriction.restriction_id ?? '', assessment_version: restriction.assessment_version ?? '', expected_status: record.status, csrf: data.csrf,
    }).forEach(([name, value]) => payload.set(name, String(value)));
    try {
      const result = await readResponse(await fetch('api/dashboard.php', { method: 'POST', body: payload, credentials: 'same-origin' }));
      applySnapshot(result.data);
      toast(translate(result.message), 'success');
    } finally {
      pending.delete(key);
      table.render();
    }
  }
  document.querySelectorAll('[data-table-host]').forEach(host => tables.push(new ManagementTable(host, host.dataset.tableHost)));
  const mapPanel = document.getElementById('parking-availability');
  if (mapPanel && window.MyParkParkingMap) {
    parkingMap = window.MyParkParkingMap.mount(mapPanel);
    parkingMap.update(parkingAvailability);
    refreshAvailability();
    window.setInterval(refreshAvailability, 20000);
    document.addEventListener('visibilitychange', refreshAvailability);
    window.addEventListener('online', refreshAvailability);
  }
  if ((parkingAvailability && (tables.length || reservationBars)) || tables.some(table => table.kind === 'accounts')) {
    const refreshRecords = () => refresh(tables[0], true);
    window.setInterval(refreshRecords, 60000);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) refreshRecords();
    });
  }
}());
