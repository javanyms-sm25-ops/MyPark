/* Report received messages only while visible in the active page. */
(() => {
  'use strict';
  function mount(root = document) {
  const chat = root.querySelector('[data-team-chat]');
  const reply = root.querySelector('[data-chat-reply]');
  if (reply) {
    const resize = () => { reply.style.height = 'auto'; reply.style.height = `${Math.min(140, Math.max(50, reply.scrollHeight))}px`; };
    reply.addEventListener('input', resize);
    resize();
  }
  if (!chat || chat.dataset.readReady !== '1' || !('IntersectionObserver' in window)) return;
  if (chat.dataset.readEnhanced === 'true') return;
  chat.dataset.readEnhanced = 'true';
  const lifecycle = new AbortController();
  const endpoint = new URL(chat.dataset.readEndpoint, document.baseURI);
  if (endpoint.origin !== location.origin) return;
  const incoming = new Map();
  chat.scrollTop = chat.scrollHeight;
  const pending = new Set();
  const acknowledged = new Set();
  let sending = false;
  let active = true;
  let timeout;
  function visible(message) {
    if (!message.isConnected || document.visibilityState !== 'visible' || document.querySelector('dialog[open]')) return false;
    const box = message.getBoundingClientRect();
    const parent = chat.getBoundingClientRect();
    const height = Math.min(box.bottom, parent.bottom, innerHeight) - Math.max(box.top, parent.top, 0);
    const width = Math.min(box.right, parent.right, innerWidth) - Math.max(box.left, parent.left, 0);
    return box.height > 0 && width > 0 && height >= Math.min(box.height * .5, 80);
  }
  function update(data) {
    if (!data.ok) return;
    for (const node of chat.querySelectorAll('[data-own-message]')) {
      if (!(Number(data.seen?.[node.dataset.postId]) > 0)) continue;
      const state = node.querySelector('[data-message-state]');
      if (state.classList.contains('is-seen')) continue;
      state.classList.add('is-seen');
      state.querySelector('[aria-hidden]').textContent = '✓✓';
      state.querySelector('[data-message-state-label]').textContent = chat.dataset.seenLabel;
    }
  }
  function queueVisible() {
    if (!active) return;
    for (const node of incoming.values()) if (!acknowledged.has(node.dataset.postId) && visible(node)) pending.add(node.dataset.postId);
    clearTimeout(timeout);
    timeout = setTimeout(sendSeen, 600);
  }
  async function sendSeen() {
    if (!active || sending || document.visibilityState !== 'visible') return;
    const ids = [...pending].filter(id => {
      const node = incoming.get(id);
      return node && visible(node);
    }).slice(0, 100);
    if (!ids.length) return;
    sending = true;
    const body = new URLSearchParams({ csrf: chat.dataset.csrf, thread_id: chat.dataset.threadId });
    ids.forEach(id => body.append('post_ids[]', id));
    try {
      const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', body, signal: AbortSignal.timeout(10000) });
      if (!response.ok) return;
      const data = await response.json();
      if (active && data.ok) { ids.forEach(id => { acknowledged.add(id); pending.delete(id); }); update(data); }
    } catch { /* Retry unacknowledged messages on the next visible-page refresh. */ }
    finally { sending = false; }
  }
  async function poll() {
    if (!active || document.visibilityState !== 'visible') return;
    queueVisible();
    const url = new URL(endpoint);
    url.searchParams.set('thread_id', chat.dataset.threadId);
    try {
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(10000) });
      if (response.ok && active) update(await response.json());
    } catch { /* Keep the last confirmed receipt. */ }
  }
  const observer = new IntersectionObserver(queueVisible, { root: chat, threshold: [0, .5, 1] });
  function observeIncoming() {
    for (const node of chat.querySelectorAll('[data-post-id]:not([data-own-message])')) {
      if (incoming.get(node.dataset.postId) === node) continue;
      incoming.set(node.dataset.postId, node);
      observer.observe(node);
    }
  }
  observeIncoming();
  const additions = new MutationObserver(() => { observeIncoming(); queueVisible(); });
  additions.observe(chat, { childList: true });
  document.addEventListener('visibilitychange', poll, { signal: lifecycle.signal });
  document.addEventListener('focusin', queueVisible, { signal: lifecycle.signal });
  chat.addEventListener('scroll', queueVisible, { passive: true });
  let refresh = setInterval(poll, 10000);
  window.addEventListener('resize', queueVisible, { signal: lifecycle.signal });
  const stop = () => { active = false; observer.disconnect(); additions.disconnect(); clearInterval(refresh); clearTimeout(timeout); };
  chat.closest('[data-team-messages-page]')?.addEventListener('mypark:messages-replacing', () => { stop(); lifecycle.abort(); }, { once: true });
  window.addEventListener('pagehide', stop, { signal: lifecycle.signal });
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    active = true;
    incoming.forEach(node => observer.observe(node));
    additions.observe(chat, { childList: true });
    refresh = setInterval(poll, 10000);
    poll();
  }, { signal: lifecycle.signal });
  queueVisible();
  }
  mount();
  document.addEventListener('mypark:messages-updated', event => mount(event.detail.root));
})();
