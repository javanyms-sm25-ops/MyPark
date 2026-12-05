(() => {
  'use strict';

  const dialog = document.getElementById('mypark-confirmation');
  const title = dialog.querySelector('#confirmation-title');
  const description = dialog.querySelector('#confirmation-message');
  const confirm = dialog.querySelector('[value="confirm"]');
  const defaultLabel = confirm.textContent;
  const translate = window.MyParkLocale?.text ?? (message => message);
  let closePending = false;

  window.MyParkConfirm = {
    ask(message, { heading, label = defaultLabel, destructive = false, origin = document.activeElement } = {}) {
      if (closePending) return Promise.resolve(false);
      if (typeof dialog.showModal !== 'function') return Promise.resolve(window.confirm(message));

      title.textContent = heading || translate('Confirm action');
      description.textContent = message;
      confirm.textContent = label;
      dialog.toggleAttribute('data-destructive', destructive);
      dialog.returnValue = '';
      dialog.showModal();
      closePending = true;

      return new Promise(resolve => {
        dialog.addEventListener('close', () => {
          closePending = false;
          if (origin?.isConnected) origin.focus({ preventScroll: true });
          resolve(dialog.returnValue === 'confirm');
        }, { once: true });
      });
    },
  };

  let confirmedSubmitter;
  document.addEventListener('submit', async event => {
    const form = event.target;
    const button = event.submitter;
    if (event.defaultPrevented || !button?.hasAttribute('data-confirm') || button === confirmedSubmitter) return;
    event.preventDefault();

    const accepted = await window.MyParkConfirm.ask(button.dataset.confirm, {
      heading: button.dataset.confirmTitle,
      label: button.textContent.trim() || defaultLabel,
      destructive: button.classList.contains('danger'),
      origin: button,
    });
    if (!accepted || !button.isConnected || button.form !== form || button.disabled) return;

    confirmedSubmitter = button;
    try {
      form.requestSubmit(button);
    } finally {
      confirmedSubmitter = null;
    }
  }, true);
})();
