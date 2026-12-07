(() => {
  'use strict';

  const dialog = document.getElementById('mypark-confirmation');
  const title = dialog.querySelector('#confirmation-title');
  const description = dialog.querySelector('#confirmation-message');
  const confirm = dialog.querySelector('[value="confirm"]');
  const reasonField = dialog.querySelector('.confirmation-dialog__reason');
  const reason = reasonField.querySelector('textarea');
  const reasonError = dialog.querySelector('#confirmation-reason-error');
  const duration = dialog.querySelector('#confirmation-duration');
  const durationError = dialog.querySelector('#confirmation-duration-error');
  duration.addEventListener('change', () => {
    durationError.hidden = true;
    duration.removeAttribute('aria-invalid');
  });
  const warning = dialog.querySelector('.confirmation-dialog__warning');

  function setReasonError(invalid) {
    reasonError.hidden = !invalid;
    reason.setAttribute('aria-invalid', String(invalid));
  }

  reason.addEventListener('input', () => {
    if (reason.value.trim()) setReasonError(false);
  });

  const defaultLabel = confirm.textContent;
  const translate = window.MyParkLocale?.text ?? (message => message);
  let closePending = false;

  window.MyParkConfirm = {
    ask(message, { heading, label = defaultLabel, destructive = false, requireReason = false, origin = document.activeElement } = {}) {
      if (closePending) return Promise.resolve(false);
      if (typeof dialog.showModal !== 'function') {
        return Promise.resolve(requireReason ? false : window.confirm(message));
      }

      title.textContent = heading || translate('Confirm action');
      description.textContent = message;
      confirm.textContent = label;
      dialog.toggleAttribute('data-destructive', destructive);
      warning.hidden = !requireReason;
      reasonField.hidden = !requireReason;
      reason.disabled = !requireReason;
      reason.required = requireReason;
      reason.value = '';
      duration.disabled = !requireReason;
      duration.required = requireReason;
      duration.value = '';
      durationError.hidden = true;
      duration.removeAttribute('aria-invalid');
      setReasonError(false);
      dialog.returnValue = '';
      dialog.showModal();
      closePending = true;

      return new Promise(resolve => {
        dialog.addEventListener('close', () => {
          closePending = false;
          if (origin?.isConnected) origin.focus({ preventScroll: true });
          const accepted = dialog.returnValue === 'confirm';
          resolve(accepted && (requireReason ? { reason: reason.value.trim(), duration: duration.value } : true));
        }, { once: true });
      });
    },
  };

  dialog.querySelector('form').addEventListener('submit', event => {
    if (event.submitter !== confirm || reason.disabled) return;
    const missingDuration = !duration.value;
    const missingReason = !reason.value.trim();
    if (!missingDuration && !missingReason) return;
    event.preventDefault();
    durationError.hidden = !missingDuration;
    duration.setAttribute('aria-invalid', String(missingDuration));
    setReasonError(missingReason);
    (missingDuration ? duration : reason).focus();
  });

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
