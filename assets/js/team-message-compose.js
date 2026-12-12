/* Present the existing form in a modal, including after an AJAX page update. */
(() => {
  'use strict';
  function mount(root = document) {
  const compose = root.querySelector('#team-message-compose');
  const opener = root.querySelector('[data-open-team-compose]');
  if (!compose || !opener || compose.closest('dialog')) return;
  const dialog = document.createElement('dialog');
  if (typeof dialog.showModal !== 'function') return;
  dialog.id = 'team-message-compose-dialog';
  dialog.className = 'team-messages__compose-dialog';
  dialog.setAttribute('aria-labelledby', 'team-message-compose-title');
  compose.before(dialog);
  dialog.append(compose);
  const startOpen = compose.hasAttribute('data-compose-open');
  compose.hidden = false;
  compose.querySelector('button[data-close-team-compose]').hidden = false;
  function open() {
    if (dialog.open) return;
    dialog.showModal();
    const invalid = compose.querySelector('[aria-invalid="true"]');
    (invalid ?? compose.querySelector('.team-recipient__trigger') ?? compose.querySelector('[name="subject"]'))?.focus({ preventScroll: true });
  }
  opener.addEventListener('click', event => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    open();
  });
  compose.querySelectorAll('[data-close-team-compose]').forEach(close => close.addEventListener('click', event => {
    event.preventDefault();
    dialog.close();
  }));
  dialog.addEventListener('close', () => { if (opener.isConnected) opener.focus({ preventScroll: true }); });
  compose.closest('[data-team-messages-page]')?.addEventListener('mypark:messages-replacing', () => { if (dialog.open) dialog.close(); }, { once: true });
  if (startOpen) open();
  }
  mount();
  document.addEventListener('mypark:messages-updated', event => mount(event.detail.root));
})();
