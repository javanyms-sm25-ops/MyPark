(() => {
  'use strict';

  let root = document.querySelector('[data-ajax-page]');
  if (!root || !window.fetch || !window.AbortController) return;
  const page = root.dataset.ajaxPage;
  const endpoint = new URL(location.href);
  const loading = document.querySelector('[data-page-loading]');
  const error = document.querySelector('[data-page-error]');
  const header = 'X-MyPark-Page';
  const isPage = url => url.origin === endpoint.origin && url.pathname === endpoint.pathname;
  let renderedQuery = location.search;
  let current;

  function setBusy(busy) {
    root.setAttribute('aria-busy', String(busy));
    loading.hidden = !busy;
    loading.toggleAttribute('data-filtering', busy);
  }

  function focusResult(url) {
    let section;
    try { section = document.getElementById(decodeURIComponent(url.hash.slice(1))); } catch (_) { /* Invalid fragment. */ }
    if (!root.contains(section)) section = null;
    const target = section?.querySelector('h1, h2') ?? section
      ?? root.querySelector('[role="alert"], [data-page-result] h2') ?? root.querySelector('h1');
    if (!target) return;
    target.tabIndex = -1;
    target.focus({ preventScroll: true });
    (section ?? target).scrollIntoView({ block: 'start' });
  }

  async function load(url, restoring = false) {
    current?.abort();
    const request = new AbortController();
    current = request;
    const timeout = setTimeout(() => request.abort(), 15000);
    error.hidden = true;
    setBusy(true);
    try {
      const response = await fetch(url, {
        headers: { [header]: page }, credentials: 'same-origin', cache: 'no-store', signal: request.signal,
      });
      const responseTime = performance.now();
      if (current !== request) return;
      if (response.redirected && new URL(response.url).origin === endpoint.origin) {
        location.assign(response.url);
        return;
      }
      if (response.status >= 500 || response.headers.get(header) !== page) throw new Error('Invalid page response');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-ajax-page]');
      if (current !== request) return;
      if (next?.dataset.ajaxPage !== page) throw new Error('Missing page content');
      root.replaceWith(next);
      root = next;
      renderedQuery = url.search;
      if (!restoring && url.href !== location.href) history.pushState(history.state, '', url);
      document.dispatchEvent(new CustomEvent('mypark:page-updated', { detail: { root, responseTime } }));
      focusResult(url);
    } catch (_) {
      if (current !== request) return;
      if (restoring) location.reload();
      else error.hidden = false;
    } finally {
      clearTimeout(timeout);
      if (current === request) {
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
    if (method !== 'get' || (target && target !== '_self')) return;
    const url = new URL(submitter?.hasAttribute('formaction') ? submitter.formAction : form.action);
    if (!isPage(url)) return;
    url.search = new URLSearchParams(new FormData(form, submitter)).toString();
    event.preventDefault();
    load(url);
  });

  document.addEventListener('mypark:table-updated', event => {
    if (root.contains(event.target)) renderedQuery = location.search;
  });

  window.addEventListener('popstate', () => {
    if (location.search !== renderedQuery) load(new URL(location.href), true);
    else {
      current?.abort();
      current = null;
      setBusy(false);
    }
  });
})();
