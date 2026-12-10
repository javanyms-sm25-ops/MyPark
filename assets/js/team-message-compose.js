/* Present the existing message form in a modal; keep its native POST and validation. */
(() => {
  'use strict';
  const compose = document.getElementById('team-message-compose');
  const opener = document.querySelector('[data-open-team-compose]');
  if (!compose || !opener) return;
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
  dialog.addEventListener('close', () => opener.focus({ preventScroll: true }));
  if (startOpen) open();
})();
