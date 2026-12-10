(() => {
  'use strict';

  let root = document.getElementById('employee-attendance');
  if (!root || !window.fetch || !window.AbortController) return;
  const endpoint = new URL(location.href);
  const matchesEndpoint = url => url.origin === endpoint.origin && url.pathname === endpoint.pathname;
  const isDownload = url => url.searchParams.has('export') || url.searchParams.get('generate') === 'download';
  const translate = window.MyParkLocale?.text ?? (message => message);
  const loading = document.querySelector('[data-attendance-loading]');
  const error = document.querySelector('[data-attendance-request-error]');
  const fragmentHeader = 'X-MyPark-Attendance';
  const redirectHeader = 'X-MyPark-Attendance-Redirect';
  const shiftDialog = document.getElementById('roster-shift-dialog');
  const shiftContent = shiftDialog?.querySelector('[data-roster-shift-content]');
  const shiftClose = shiftDialog?.querySelector('button');
  let shiftOpener;
  shiftDialog?.addEventListener('close', () => {
    shiftContent.replaceChildren();
    if (shiftOpener?.isConnected) shiftOpener.focus({ preventScroll: true });
    shiftOpener = null;
  });
  shiftDialog?.addEventListener('cancel', event => {
    if (current?.writing) event.preventDefault();
  });

  let renderedQuery = location.search;
  let current;

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  function mountRecordPeriods(previousIndex = -1) {
    const control = root.querySelector('[data-record-periods]');
    if (!control) return;
    const index = [...control.children].findIndex(link => link.hasAttribute('aria-current'));
    if (index < 0) return;
    const indicator = document.createElement('span');
    indicator.className = 'attendance-record-indicator';
    indicator.setAttribute('aria-hidden', 'true');
    indicator.style.setProperty('--period-index', index);
    control.append(indicator);
    control.setAttribute('data-sliding', '');
    if (previousIndex >= 0 && previousIndex !== index && !reduceMotion.matches) {
      indicator.animate(
        [{ transform: 'translateX(' + previousIndex * 100 + '%)' }, { transform: 'translateX(' + index * 100 + '%)' }],
        { duration: 220, easing: 'cubic-bezier(.2,.75,.3,1)' }
      );
    }
  }
  mountRecordPeriods();

  function setBusy(busy, writing = false) {
    root.setAttribute('aria-busy', String(busy));
    root.inert = busy && writing;
    loading.hidden = !busy;
    loading.toggleAttribute('data-filtering', busy);
    loading.textContent = busy ? translate(writing ? 'Saving…' : 'Refreshing records…') : '';
  }

  function focusResult(url) {
    const anchor = url.hash.slice(1);
    let section;
    try { section = document.getElementById(decodeURIComponent(anchor)); } catch (_) { /* Invalid fragment. */ }
    if (!root.contains(section)) section = null;
    const notice = root.querySelector('[role="alert"]:not([hidden])');
    const target = notice ?? section?.querySelector('h2, summary, h3, #calendar-day-heading, #calendar-month-heading') ?? section ?? root.querySelector('h1');
    if (!target) return;
    if (section instanceof HTMLDetailsElement) section.open = true;
    target.tabIndex = -1;
    target.focus({ preventScroll: true });
    (notice ?? section ?? root).scrollIntoView();
  }

  async function load(url, { data = null, historyMode = 'push', focusName = '', rosterShift = false } = {}) {
    if (current?.writing) return;
    current?.controller.abort();
    const task = { controller: new AbortController(), writing: data !== null };
    current = task;
    const options = { headers: { [fragmentHeader]: '1' }, credentials: 'same-origin', cache: 'no-store', signal: task.controller.signal };
    const timeout = window.setTimeout(() => task.controller.abort(), 20000);
    error.hidden = true;
    setBusy(true, task.writing);
    if (rosterShift && task.writing) {
      shiftClose.disabled = true;
      shiftContent.inert = true;
    }

    try {
      let response = await fetch(url, data ? { ...options, method: 'POST', body: data } : options);
      if (current !== task) return;
      const redirect = response.headers.get(redirectHeader);
      if (task.writing && response.status === 204 && redirect) {
        url = new URL(redirect, url);
        if (!matchesEndpoint(url) || isDownload(url)) throw new Error('Invalid attendance redirect.');
        response = await fetch(url, options);
      }
      if (current !== task) return;
      if (response.redirected) {
        const redirectedUrl = new URL(response.url);
        if (redirectedUrl.origin === endpoint.origin && !matchesEndpoint(redirectedUrl)) {
          location.assign(redirectedUrl);
          return;
        }
      }
      if (response.status >= 500 || response.headers.get(fragmentHeader) !== '1') throw new Error('Invalid attendance response.');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('employee-attendance');
      if (current !== task) return;
      if (!next) throw new Error('Missing attendance content.');
      if (rosterShift) {
        const record = next.querySelector('#record');
        const notice = next.querySelector('#attendance-form-error, .flash');
        if (!record && !notice) throw new Error('Missing shift details.');
        record?.querySelector('.attendance-back')?.remove();
        shiftContent.replaceChildren(...[notice, record].filter(Boolean));
        shiftDialog.scrollTop = 0;
        if (!shiftDialog.open) shiftDialog.showModal();
        return;
      }
      const periods = root.querySelector('[data-record-periods]');
      const previousIndex = periods ? [...periods.children].findIndex(link => link.hasAttribute('aria-current')) : -1;
      root.replaceWith(next);
      const previousRoster = root.querySelector('#weekly-roster');
      root = next;
      mountRecordPeriods(previousIndex);
      const updatedRoster = root.querySelector('#weekly-roster');
      if (updatedRoster && (!previousRoster
        || previousRoster.querySelector('.roster-week-range')?.textContent !== updatedRoster.querySelector('.roster-week-range')?.textContent
        || previousRoster.querySelector('.roster-title p')?.textContent !== updatedRoster.querySelector('.roster-title p')?.textContent)) {
        updatedRoster.querySelector('.roster-day-grid, .roster-month-grid')?.setAttribute('data-roster-refreshed', '');
      }
      renderedQuery = url.search;
      if (historyMode === 'push' && url.href !== location.href) {
        if (task.writing && url.search === location.search) history.replaceState(history.state, '', url);
        else history.pushState(history.state, '', url);
      }
      document.dispatchEvent(new CustomEvent('mypark:attendance-updated', { detail: { root } }));
      if (task.writing) document.dispatchEvent(new Event('mypark:attendance-write-complete'));
      const flash = root.querySelector('.flash');
      if (flash && window.MyParkToast) {
        window.MyParkToast.show(flash.textContent.trim(), flash.dataset.toastType || 'success', { title: flash.dataset.toastTitle });
        flash.hidden = true;
      }
      const nextControl = focusName && root.querySelector('[data-record-filters] [name="' + CSS.escape(focusName) + '"]');
      if (nextControl) nextControl.focus({ preventScroll: true });
      else focusResult(url);
    } catch (_) {
      if (current !== task) return;
      if (historyMode === 'pop') {
        location.reload();
        return;
      }
      if (rosterShift) {
        const notice = document.createElement('p');
        notice.className = 'attendance-notice';
        notice.setAttribute('role', 'alert');
        notice.textContent = translate(task.writing
          ? 'Could not confirm the save. Reload Attendance before trying again.'
          : 'Could not load shift details. Please try again.');
        shiftContent.replaceChildren(notice);
        if (!shiftDialog.open) shiftDialog.showModal();
        return;
      }
      error.textContent = translate(task.writing
        ? 'Could not confirm the save. Reload Attendance before trying again.'
        : 'Could not update Attendance. Please try again.');
      error.hidden = false;
      if (task.writing) document.dispatchEvent(new Event('mypark:attendance-write-complete'));
    } finally {
      window.clearTimeout(timeout);
      if (rosterShift && task.writing) {
        shiftClose.disabled = false;
        shiftContent.inert = false;
        if (shiftDialog.open) shiftClose.focus({ preventScroll: true });
      }
      if (current === task) {
        current = null;
        setBusy(false);
      }
    }
  }

  document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[href]');
    if (!root.contains(link) || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
    const url = new URL(link.href);
    if (!matchesEndpoint(url) || isDownload(url)) return;
    if (link.hasAttribute('data-roster-view-shift') && typeof shiftDialog?.showModal === 'function') {
      event.preventDefault();
      if (current?.writing) return;
      shiftOpener = link;
      load(url, { rosterShift: true });
      return;
    }
    if (url.search === location.search && url.hash && url.hash !== location.hash) return;
    event.preventDefault();
    load(url);
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    const rosterShift = Boolean(shiftContent?.contains(form));
    if (event.defaultPrevented || (!root.contains(form) && !rosterShift)) return;
    const submitter = event.submitter;
    const target = submitter?.getAttribute('formtarget') ?? form.target;
    if (target && target !== '_self') return;
    const method = submitter?.getAttribute('formmethod')?.toLowerCase() ?? form.method;
    if (!['get', 'post'].includes(method)) return;
    const action = submitter?.getAttribute('formaction') ?? form.getAttribute('action');
    const url = action ? new URL(action, document.baseURI) : new URL(location.href);
    if (!matchesEndpoint(url) || isDownload(url) || (submitter?.name === 'generate' && submitter.value === 'download')) return;
    const data = new FormData(form);
    if (submitter?.name) data.append(submitter.name, submitter.value);
    if (method === 'get') {
      url.search = new URLSearchParams(data).toString();
      if (isDownload(url)) return;
    }
    event.preventDefault();
    const focusedControl = form.matches('[data-record-filters]') && document.activeElement?.matches('[data-record-auto]')
      ? document.activeElement.name : '';
    load(url, { data: method === 'post' ? data : null, focusName: focusedControl, rosterShift });
  });

  document.addEventListener('change', event => {
    const control = event.target;
    if (root.contains(control) && control.matches('[data-record-auto]')) control.form.requestSubmit();
  });

  document.addEventListener('click', event => {
    const segment = event.target.closest('.staff-chart-segment button');
    if (root.contains(segment)) segment.focus({ preventScroll: true });
  });

  // Keep the toolbar, chart and shift table on the same URL after records AJAX updates.
  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || form.id !== 'filter-attendance-shifts'
        || !root.classList.contains('employee-attendance--records') || !root.contains(form)) return;
    const url = new URL(location.href);
    url.hash = 'report-rows';
    url.searchParams.delete('attendance-shifts_page');
    url.searchParams.delete('attendance-shifts_sort');
    const sort = event.submitter?.dataset.tableSort;
    if (sort) url.searchParams.set('attendance-shifts_order', event.submitter.value);
    const size = new FormData(form).get('attendance-shifts_size');
    if (size) url.searchParams.set('attendance-shifts_size', size);
    event.preventDefault();
    event.stopPropagation();
    load(url);
  }, true);

  document.addEventListener('change', event => {
    const size = event.target;
    if (!root.classList.contains('employee-attendance--records') || !root.contains(size)
        || !size.matches('[data-table-size]') || size.form?.id !== 'filter-attendance-shifts') return;
    event.stopPropagation();
    size.form.requestSubmit();
  }, true);

  document.addEventListener('click', event => {
    const link = event.target.closest('#report-rows [data-table-page]');
    if (event.defaultPrevented || !link || !root.contains(link) || !root.classList.contains('employee-attendance--records')
        || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const next = new URL(location.href);
    const page = new URL(link.href).searchParams.get('attendance-shifts_page');
    if (!page) return;
    next.searchParams.set('attendance-shifts_page', page);
    next.hash = 'report-rows';
    event.preventDefault();
    event.stopPropagation();
    load(next);
  }, true);

  document.addEventListener('mypark:table-updated', event => {
    if (root.contains(event.target)) renderedQuery = location.search;
  });

  window.addEventListener('popstate', () => {
    if (current?.writing) {
      location.reload();
      return;
    }
    if (location.search === renderedQuery) {
      current?.controller.abort();
      current = null;
      setBusy(false);
      return;
    }
    load(new URL(location.href), { historyMode: 'pop' });
  });
})();
