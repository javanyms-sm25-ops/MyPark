(() => {
  'use strict';

  let root = document.querySelector('[data-ajax-page]');
  if (!root || !window.fetch || !window.AbortController) return;
  const page = root.dataset.ajaxPage;
  const supportsPost = root.hasAttribute('data-ajax-post');
  const endpoint = new URL(location.href);
  const loading = document.querySelector('[data-page-loading]');
  const error = document.querySelector('[data-page-error]');
  const refreshMessage = loading.textContent;
  const loadError = error.textContent;
  const translate = window.MyParkLocale?.text ?? (message => message);
  const header = 'X-MyPark-Page';
  const autoSubmit = '[data-page-auto-submit]';
  const isPage = url => url.origin === endpoint.origin && url.pathname === endpoint.pathname;
  let renderedQuery = location.search;
  let current;
  let restoreAfterWrite = false;

  function setBusy(busy, writing = false) {
    root.setAttribute('aria-busy', String(busy));
    root.inert = busy && writing;
    loading.textContent = writing ? translate('Saving…') : refreshMessage;
    loading.hidden = !busy;
    loading.toggleAttribute('data-filtering', busy);
  }

  function focusResult(url) {
    let section;
    try { section = document.getElementById(decodeURIComponent(url.hash.slice(1))); } catch (_) { /* Invalid fragment. */ }
    if (!root.contains(section)) section = null;
    section ??= root.querySelector('[data-page-focus]');
    const target = section?.querySelector('h1, h2') ?? section
      ?? root.querySelector('[role="alert"], [data-page-result] h2') ?? root.querySelector('h1');
    if (!target) return;
    target.tabIndex = -1;
    target.focus({ preventScroll: true });
    (section ?? target).scrollIntoView({ block: 'start' });
  }

  async function load(url, { restoring = false, data = null, filter = null, background = false } = {}) {
    if (current?.writing || (background && current)) return;
    current?.controller.abort();
    const request = { controller: new AbortController(), writing: data !== null };
    current = request;
    const timeout = setTimeout(() => request.controller.abort(), 15000);
    if (!background) {
      error.hidden = true;
      setBusy(true, request.writing);
    }
    try {
      const response = await fetch(url, {
        headers: { [header]: page }, credentials: 'same-origin', cache: 'no-store', signal: request.controller.signal,
        ...(request.writing ? { method: 'POST', body: data } : {}),
      });
      const responseTime = performance.now();
      if (current !== request) return;
      if (response.redirected) {
        if (background) return;
        const destination = new URL(response.url);
        if (destination.origin !== endpoint.origin) throw new Error('Invalid page redirect');
        if (!request.writing || !isPage(destination)) {
          location.assign(destination.href);
          return;
        }
        url = destination;
      }
      if (response.status >= 500 || response.headers.get(header) !== page) throw new Error('Invalid page response');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-ajax-page]');
      if (current !== request || restoreAfterWrite) return;
      if (next?.dataset.ajaxPage !== page) throw new Error('Missing page content');
      const active = document.activeElement;
      const focusedFilter = filter && active?.closest(autoSubmit) === filter ? active.id : '';
      next.setAttribute('data-page-enhanced', '');
      root.dispatchEvent(new Event('mypark:page-replacing'));
      root.replaceWith(next);
      root = next;
      const navigated = !request.writing || response.redirected;
      renderedQuery = navigated ? url.search : null;
      if (navigated && !restoring && url.href !== location.href) {
        if (background) history.replaceState(history.state, '', url);
        else history.pushState(history.state, '', url);
      }
      document.dispatchEvent(new CustomEvent('mypark:page-updated', { detail: { root, responseTime } }));
      const flash = root.querySelector('.flash');
      if (request.writing && flash && window.MyParkToast) {
        window.MyParkToast.show(flash.textContent.trim(), flash.dataset.toastType || 'success', { title: flash.dataset.toastTitle });
        flash.hidden = true;
      }
      if (filter) {
        if (focusedFilter) document.getElementById(focusedFilter)?.focus({ preventScroll: true });
      } else if (!background) {
        focusResult(url);
      }
    } catch (_) {
      if (current !== request) return;
      if (restoring) location.reload();
      else if (!background) {
        filter?.reset();
        error.textContent = request.writing ? translate('Could not confirm the save. Reload this page before trying again.') : loadError;
        error.hidden = false;
      }
    } finally {
      clearTimeout(timeout);
      if (current === request) {
        current = null;
        if (!background) setBusy(false);
        if (restoreAfterWrite) {
          restoreAfterWrite = false;
          load(new URL(location.href), { restoring: true });
        }
      }
    }
  }

  document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[href]');
    if (!root.contains(link) || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
    const url = new URL(link.href);
    if (!isPage(url) || (url.search === location.search && url.hash !== location.hash)) return;
    event.preventDefault();
    load(url);
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !root.contains(form)) return;
    const submitter = event.submitter;
    const target = submitter?.getAttribute('formtarget') ?? form.target;
    const method = submitter?.getAttribute('formmethod')?.toLowerCase() ?? form.method;
    if ((method !== 'get' && !(supportsPost && method === 'post')) || (target && target !== '_self')) return;
    const action = submitter?.getAttribute('formaction') ?? form.getAttribute('action');
    const url = new URL(action || location.href, document.baseURI);
    if (!isPage(url)) return;
    const data = submitter ? new FormData(form, submitter) : new FormData(form);
    if (method === 'get') url.search = new URLSearchParams(data).toString();
    event.preventDefault();
    load(url, { data: method === 'post' ? data : null, filter: form.matches(autoSubmit) ? form : null });
  }, { capture: supportsPost && !root.hasAttribute('data-page-validate-first') });

  document.addEventListener('change', event => {
    const control = event.target;
    if (!control.matches?.('select, input[data-page-filter-date]') || !root.contains(control)) return;
    if (control.form?.matches(autoSubmit)) control.form.requestSubmit();
  });
  root.setAttribute('data-page-enhanced', '');

  document.addEventListener('mypark:table-updated', event => {
    if (root.contains(event.target)) renderedQuery = location.search;
  });

  document.addEventListener('mypark:page-recheck', event => {
    if (event.target !== root || page !== 'live-parking') return;
    load(new URL(endpoint.pathname, endpoint), { background: true });
  });

  window.addEventListener('popstate', () => {
    if (current?.writing) {
      restoreAfterWrite = true;
      return;
    }
    if (location.search !== renderedQuery) load(new URL(location.href), { restoring: true });
    else {
      current?.controller.abort();
      current = null;
      setBusy(false);
    }
  });
})();
