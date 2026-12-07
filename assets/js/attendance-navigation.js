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
  let renderedQuery = location.search;
  let current;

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

  async function load(url, { data = null, historyMode = 'push' } = {}) {
    if (current?.writing) return;
    current?.controller.abort();
    const task = { controller: new AbortController(), writing: data !== null };
    current = task;
    const options = { headers: { [fragmentHeader]: '1' }, credentials: 'same-origin', cache: 'no-store', signal: task.controller.signal };
    const timeout = window.setTimeout(() => task.controller.abort(), 20000);
    error.hidden = true;
    setBusy(true, task.writing);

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
      root.replaceWith(next);
      const previousRoster = root.querySelector('#weekly-roster');
      root = next;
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
      focusResult(url);
    } catch (_) {
      if (current !== task) return;
      if (historyMode === 'pop') {
        location.reload();
        return;
      }
      error.textContent = translate(task.writing
        ? 'Could not confirm the save. Reload Attendance before trying again.'
        : 'Could not update Attendance. Please try again.');
      error.hidden = false;
      if (task.writing) document.dispatchEvent(new Event('mypark:attendance-write-complete'));
    } finally {
      window.clearTimeout(timeout);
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
    if (url.search === location.search && url.hash && url.hash !== location.hash) return;
    event.preventDefault();
    load(url);
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !root.contains(form)) return;
    const submitter = event.submitter;
    const target = submitter?.getAttribute('formtarget') ?? form.target;
    if (target && target !== '_self') return;
    const method = submitter?.getAttribute('formmethod')?.toLowerCase() ?? form.method;
    if (!['get', 'post'].includes(method)) return;
    const url = new URL(submitter?.hasAttribute('formaction') ? submitter.formAction : form.action);
    if (!matchesEndpoint(url) || isDownload(url) || (submitter?.name === 'generate' && submitter.value === 'download')) return;
    const data = new FormData(form);
    if (submitter?.name) data.append(submitter.name, submitter.value);
    if (method === 'get') {
      url.search = new URLSearchParams(data).toString();
      if (isDownload(url)) return;
    }
    event.preventDefault();
    load(url, { data: method === 'post' ? data : null });
  });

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
