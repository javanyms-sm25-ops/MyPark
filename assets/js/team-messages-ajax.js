/* Message-page navigation and writes use the existing authenticated PHP handlers. */
(() => {
  'use strict';
  let root = document.querySelector('[data-team-messages-page]');
  if (!root || !window.fetch || !window.AbortController) return;
  const endpoint = new URL(root.dataset.messagesUrl, document.baseURI);
  const initialPath = location.pathname;
  const translate = window.MyParkLocale?.text ?? (message => message);
  const drafts = new Map();
  const positions = new Map();
  const selector = '[data-team-messages-page]';
  const isPage = url => url.origin === endpoint.origin && [endpoint.pathname, initialPath].includes(url.pathname);
  const filters = () => root.querySelector('.team-messages__filters');
  const chat = () => root.querySelector('[data-team-chat]');
  const reply = () => root.querySelector('#team-message-reply');
  let request;
  let polling;
  let stopped = false;
  let restoreAfterWrite = false;

  function draftKey(form) {
    if (form?.id === 'team-message-reply') return 'reply:' + form.elements.namedItem('thread_id').value;
    if (form?.closest('#team-message-compose')) return 'compose';
    return null;
  }
  function rememberDrafts() {
    for (const form of root.querySelectorAll('#team-message-reply, #team-message-compose form')) {
      const names = draftKey(form) === 'compose' ? ['recipient', 'subject', 'location', 'body', 'submission'] : ['body', 'submission'];
      drafts.set(draftKey(form), Object.fromEntries(names.map(name => [name, form.elements.namedItem(name)?.value ?? ''])));
    }
    const posts = chat();
    if (posts) positions.set(root.dataset.threadId, { top: posts.scrollTop, bottom: posts.scrollHeight - posts.scrollTop - posts.clientHeight < 64 });
  }
  function restoreDrafts() {
    for (const form of root.querySelectorAll('#team-message-reply, #team-message-compose form')) {
      const values = drafts.get(draftKey(form));
      if (!values) continue;
      for (const [name, value] of Object.entries(values)) {
        const control = form.elements.namedItem(name);
        if (control && (!(control instanceof HTMLSelectElement) || [...control.options].some(option => option.value === value))) control.value = value;
      }
    }
  }
  function filterValues() {
    return Object.fromEntries(['q', 'location', 'city'].map(name => [name, filters()?.elements.namedItem(name)?.value ?? '']));
  }
  function showError(message) {
    const notice = root.querySelector('[data-team-messages-error]');
    notice.textContent = message;
    notice.hidden = false;
  }
  function setBusy(busy, writing = false) {
    root.setAttribute('aria-busy', String(busy));
    root.inert = busy && writing;
    const status = root.querySelector('[data-team-messages-loading]');
    status.textContent = translate(writing ? 'Saving…' : 'Refreshing records…');
    status.hidden = !busy;
  }
  function replaceSection(next, { savedKey = null, action = '', background = false, changedFilters = null } = {}) {
    rememberDrafts();
    if (savedKey) drafts.delete(savedKey);
    root.dispatchEvent(new Event('mypark:messages-replacing'));
    root.replaceWith(next);
    root = next;
    root.setAttribute('data-messages-enhanced', '');
    restoreDrafts();
    if (changedFilters) {
      for (const [name, value] of Object.entries(changedFilters)) {
        const control = filters()?.elements.namedItem(name);
        if (control) control.value = value;
      }
    }
    document.dispatchEvent(new CustomEvent('mypark:messages-updated', { detail: { root } }));
    const posts = chat();
    const position = positions.get(root.dataset.threadId);
    if (posts && position && !position.bottom && action !== 'reply') posts.scrollTop = position.top;
    const flash = root.querySelector('.flash');
    if (flash && window.MyParkToast) {
      window.MyParkToast.show(flash.textContent.trim(), flash.dataset.toastType || 'success', { title: flash.dataset.toastTitle });
      flash.hidden = true;
    }
    if (!background && !root.querySelector('dialog[open]')) {
      const target = action === 'reply' ? reply()?.elements.namedItem('body') : root.querySelector('#team-message-detail-title, h1');
      if (target) { if (!target.matches('textarea')) target.tabIndex = -1; target.focus({ preventScroll: true }); }
    }
  }
  function replacePart(next, name) {
    const current = root.querySelector(name);
    const replacement = next.querySelector(name);
    if (current && replacement && current.outerHTML !== replacement.outerHTML) {
      const scroll = current.scrollTop;
      current.replaceWith(replacement);
      replacement.scrollTop = scroll;
    }
  }
  function refreshConversation(next) {
    const sameThread = root.dataset.threadId === next.dataset.threadId;
    const currentChat = chat();
    const nextChat = next.querySelector('[data-team-chat]');
    const missingAccess = root.dataset.threadId && !next.dataset.threadId;
    const changedReply = sameThread && Boolean(reply()) !== Boolean(next.querySelector('#team-message-reply'));
    if (missingAccess || changedReply || (sameThread && currentChat && nextChat && currentChat.dataset.readReady !== nextChat.dataset.readReady)) {
      replaceSection(next, { background: true, changedFilters: filterValues() });
      return;
    }
    replacePart(next, '.team-messages__tabs');
    replacePart(next, '.team-messages__list');
    if (!sameThread || !currentChat || !nextChat) return;
    const oldPosts = new Map([...currentChat.querySelectorAll('[data-post-id]')].map(node => [node.dataset.postId, node]));
    const newPosts = [...nextChat.querySelectorAll('[data-post-id]')];
    if ([...oldPosts.keys()].some(id => !newPosts.some(node => node.dataset.postId === id))) {
      replaceSection(next, { background: true, changedFilters: filterValues() });
      return;
    }
    const follow = currentChat.scrollHeight - currentChat.scrollTop - currentChat.clientHeight < 64;
    const top = currentChat.scrollTop;
    for (const post of newPosts) {
      const previous = oldPosts.get(post.dataset.postId);
      if (!previous) currentChat.append(post);
      else {
        const seen = post.querySelector('[data-message-state].is-seen');
        const state = previous.querySelector('[data-message-state]');
        if (seen && state && !state.classList.contains('is-seen')) state.replaceWith(seen);
      }
    }
    currentChat.scrollTop = follow ? currentChat.scrollHeight : top;
    replacePart(next, '.team-messages__detail-heading');
    replacePart(next, '.team-messages__detail > .team-messages__actions');
  }

  async function load(url, { data = null, submittedForm = null, background = false, restoring = false } = {}) {
    if (request?.writing || (background && request)) return;
    request?.controller.abort();
    const current = { controller: new AbortController(), writing: data !== null };
    request = current;
    const action = data?.get('action') || '';
    const submittedKey = draftKey(submittedForm);
    const beforeFilters = filterValues();
    const timeout = setTimeout(() => current.controller.abort(), 15000);
    if (!background) {
      root.querySelector('[data-team-messages-error]').hidden = true;
      setBusy(true, current.writing);
    }
    try {
      const response = await fetch(url, {
        headers: { 'X-MyPark-Page': 'team-messages' }, credentials: 'same-origin', cache: 'no-store', signal: current.controller.signal,
        ...(current.writing ? { method: 'POST', body: data } : {}),
      });
      if (request !== current) return;
      if (response.redirected) {
        const destination = new URL(response.url);
        if (!isPage(destination)) {
          if (destination.origin !== endpoint.origin) throw new Error('Invalid message redirect');
          if (background) { stopped = true; showError(translate('Session expired. Refresh the page and try again.')); }
          else location.assign(destination.href);
          return;
        }
        url = destination;
      }
      if (response.status >= 500 || response.headers.get('X-MyPark-Page') !== 'team-messages') throw new Error('Invalid message response');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector(selector);
      if (request !== current || restoreAfterWrite) return;
      if (!next || !isPage(new URL(next.dataset.messagesUrl, endpoint))) throw new Error('Missing message page');
      if (background) refreshConversation(next);
      else {
        const liveFilters = filterValues();
        const changedFilters = JSON.stringify(liveFilters) !== JSON.stringify(beforeFilters) ? liveFilters : null;
        const saved = current.writing && response.redirected && response.ok;
        replaceSection(next, { savedKey: saved ? submittedKey : null, action: saved ? action : '', changedFilters });
        if ((!current.writing || response.redirected) && !restoring && url.href !== location.href) history.pushState(history.state, '', url);
      }
    } catch (_) {
      if (request !== current) return;
      if (!background) showError(translate(current.writing
        ? 'Could not confirm the save. Reload this page before trying again.'
        : 'Could not load this page. Please try again.'));
    } finally {
      clearTimeout(timeout);
      if (request === current) {
        request = null;
        if (!background) setBusy(false);
        if (restoreAfterWrite) { restoreAfterWrite = false; load(new URL(location.href), { restoring: true }); }
      }
    }
  }

  document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[href]');
    if (!root.contains(link) || link.matches('[data-open-team-compose], [data-close-team-compose]') || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
    const url = new URL(link.href);
    if (!isPage(url)) return;
    event.preventDefault();
    load(url);
  });
  // Capture before the native submit-once guard; this request owns its own write lock.
  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !root.contains(form) || !form.matches('form')) return;
    const submitter = event.submitter;
    const method = (submitter?.getAttribute('formmethod') ?? form.method).toLowerCase();
    const target = submitter?.getAttribute('formtarget') ?? form.target;
    const url = new URL(submitter?.getAttribute('formaction') ?? form.getAttribute('action') ?? location.href, document.baseURI);
    if (!['get', 'post'].includes(method) || (target && target !== '_self') || !isPage(url)) return;
    event.preventDefault();
    if (request?.writing) return;
    const data = submitter ? new FormData(form, submitter) : new FormData(form);
    if (method === 'get') url.search = new URLSearchParams(data).toString();
    load(url, { data: method === 'post' ? data : null, submittedForm: form });
  }, true);

  function poll() {
    if (stopped || document.visibilityState !== 'visible' || !root.isConnected || root.querySelector('dialog[open]')) return;
    const url = new URL(location.href);
    if (!isPage(url)) return;
    url.searchParams.delete('compose');
    if (root.dataset.threadId) url.searchParams.set('thread', root.dataset.threadId);
    load(url, { background: true });
  }
  function startPolling() { clearInterval(polling); polling = setInterval(poll, 5000); }
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') poll(); });
  window.addEventListener('focus', poll);
  window.addEventListener('pagehide', () => {
    clearInterval(polling);
    if (!request?.writing) request?.controller.abort();
  });
  window.addEventListener('pageshow', event => { if (event.persisted) { startPolling(); poll(); } });
  window.addEventListener('popstate', () => {
    if (request?.writing) { restoreAfterWrite = true; return; }
    load(new URL(location.href), { restoring: true });
  });
  root.setAttribute('data-messages-enhanced', '');
  startPolling();
})();
