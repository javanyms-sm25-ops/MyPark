/* Match registration's optional phone rules without rewriting the entered value. */
(() => {
  'use strict';
  const input = document.getElementById('profile-phone');
  const feedback = document.getElementById('profile-phone-error');
  if (!input?.form || !feedback) return;
  const translate = window.MyParkLocale?.text ?? (message => message);
  let reported = input.getAttribute('aria-invalid') === 'true';

  function validate() {
    const value = input.value;
    const message = new TextEncoder().encode(value).length > 50
      ? 'Enter a phone number of up to 50 characters.'
      : value !== '' && /[^0-9]/.test(value)
        ? 'Use digits 0-9 only. Remove letters, spaces and symbols from your phone number.'
        : '';
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
    feedback.textContent = translate(message);
    feedback.hidden = !message;
    return message !== '';
  }

  input.form.addEventListener('submit', event => {
    reported = true;
    if (validate()) {
      event.preventDefault();
      input.focus();
    }
  });
  input.addEventListener('input', () => { if (reported) validate(); });
})();
