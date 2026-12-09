(() => {
  'use strict';

  const methods = document.getElementById('checkout-methods');
  if (!methods) return;

  const panels = document.querySelectorAll('[data-payment-panel]');
  const bank = document.getElementById('checkout-fpx-bank');
  const status = document.getElementById('checkout-simulation-status');
  const result = document.querySelector('.checkout-simulation-result');
  const message = status.querySelector('[data-simulation-message]');
  const qr = document.getElementById('checkout-sample-qr');
  const cardForm = document.getElementById('checkout-card-simulation');
  const cardSubmit = document.getElementById('checkout-card-submit');
  const cardNumber = document.getElementById('checkout-card-number');
  const cardExpiry = document.getElementById('checkout-card-expiry');
  const expiryClock = new Intl.DateTimeFormat('en-MY', {
    timeZone: 'Asia/Kuala_Lumpur', year: 'numeric', month: 'numeric',
  });
  const cardFields = Array.from(cardForm?.querySelectorAll('textarea') ?? [], field => ({
    field,
    format: field.dataset.format ? new RegExp(`^(?:${field.dataset.format})$`) : null,
  }));
  const fpxButton = document.querySelector('[data-payment-panel="fpx"] [data-simulate-payment]');

  function formatCardField(field, inputType) {
    const isNumber = field === cardNumber;
    const raw = field.value;
    const digits = raw.replace(isNumber ? /[ -]/g : /\//g, '');
    if (/[^0-9]/.test(digits) || digits.length > (isNumber ? 16 : 4)) return;

    const formatted = isNumber
      ? digits.replace(/([0-9]{4})(?=[0-9])/g, '$1 ')
      : digits.replace(/^([0-9]{2})(?=[0-9])/, '$1/');
    if (formatted === raw) return;

    // Preserve the caret's position relative to the digits when separators move.
    let remaining = raw.slice(0, field.selectionStart).replace(/[^0-9]/g, '').length;
    let caret = 0;
    while (remaining > 0 && caret < formatted.length) {
      if (/[0-9]/.test(formatted[caret])) remaining--;
      caret++;
    }
    if (inputType === 'deleteContentForward' && (formatted[caret] === ' ' || formatted[caret] === '/')) caret++;
    field.value = formatted;
    field.setSelectionRange(caret, caret);
  }

  function cardHasExpired(value) {
    const today = Object.fromEntries(expiryClock.formatToParts(new Date()).map(({ type, value }) => [type, Number(value)]));
    const month = Number(value.slice(0, 2));
    const year = 2000 + Number(value.slice(-2));
    return year * 12 + month < today.year * 12 + today.month;
  }

  function selectMethod() {
    const selected = methods.querySelector('input:checked').value;
    for (const panel of panels) panel.hidden = panel.dataset.paymentPanel !== selected;
    clearResult();
    if (selected === 'qr' && !qr.hasChildNodes() && window.QRCode) {
      new window.QRCode(qr, {
        text: qr.dataset.qrText,
        width: 160,
        height: 160,
        colorDark: '#d41453',
        colorLight: '#ffffff',
      });
    }
  }

  function updateBank() {
    fpxButton.disabled = bank.value === '';
    clearResult();
  }

  function clearResult() {
    message.textContent = '';
    result.hidden = true;
  }

  methods.addEventListener('change', selectMethod);
  bank.addEventListener('change', updateBank);
  cardForm?.addEventListener('submit', event => {
    if (cardSubmit.disabled) {
      event.preventDefault();
      return;
    }
    for (const { field, format } of cardFields) {
      field.value = field.value.trim();
      let message = '';
      if (field.value && format && !format.test(field.value)) {
        message = field.dataset.invalid;
      } else if (field === cardExpiry && field.value && cardHasExpired(field.value)) {
        message = field.dataset.expired;
      }
      field.setCustomValidity(message);
    }
    if (!cardForm.reportValidity()) {
      event.preventDefault();
      return;
    }
    event.preventDefault();
    window.MyParkPayment.submit(cardForm, cardSubmit, { controls: [methods] })
      .catch(error => console.error('Card payment submission failed.', error));
  });
  cardForm?.addEventListener('input', ({ target: field, inputType, isComposing }) => {
    if (isComposing) return;
    if (field.value.includes('\n')) field.value = field.value.replace(/\n/g, ' ');
    if (field === cardNumber || field === cardExpiry) formatCardField(field, inputType);
    field.setCustomValidity('');
    clearResult();
  });
  cardForm?.addEventListener('keydown', event => {
    if (event.key !== 'Enter' || event.isComposing || !event.target.matches('textarea')) return;
    event.preventDefault();
    cardForm.requestSubmit(cardSubmit);
  });
  if (cardSubmit) {
    cardSubmit.disabled = false;
    window.addEventListener('pageshow', event => {
      if (event.persisted) cardSubmit.disabled = false;
    });
  }
  for (const button of document.querySelectorAll('[data-simulate-payment]')) {
    button.addEventListener('click', () => {
      clearResult();
      window.MyParkPayment.run(button, () => {
        result.hidden = false;
        message.textContent = status.dataset.complete;
      }, { region: button.closest('[data-payment-panel]'), controls: [methods, bank] });
    });
  }
  document.querySelector('[data-back-payment-methods]').addEventListener('click', () => {
    clearResult();
    methods.querySelector('input:checked').focus({ preventScroll: true });
  });
  updateBank();
  selectMethod();
})();
