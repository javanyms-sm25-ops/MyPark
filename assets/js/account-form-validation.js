/* Account form validation: live password checks and inline errors on submit. */
(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);

  function guardSubmit(form, button) {
    const label = button.textContent;
    form.addEventListener('submit', function (event) {
      if (button.disabled) event.preventDefault();
      if (event.defaultPrevented) return;
      button.disabled = true;
      button.textContent = translate('Sending verification link…');
      form.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', function (event) {
      if (!event.persisted || !form.hasAttribute('aria-busy')) return;
      button.disabled = false;
      button.textContent = label;
      form.removeAttribute('aria-busy');
    });
  }

  const resendForm = document.getElementById('registration-resend');
  if (resendForm) {
    const button = resendForm.querySelector('button[type="submit"]');
    const readyLabel = button.textContent;
    const deadline = Date.now() + Number(resendForm.dataset.resendSeconds) * 1000;
    function updateResend() {
      const seconds = Math.ceil((deadline - Date.now()) / 1000);
      button.disabled = seconds > 0;
      button.textContent = seconds > 0 ? translate('Resend email in {seconds}s').replace('{seconds}', seconds) : readyLabel;
      if (seconds > 0) window.setTimeout(updateResend, 1000);
    }
    guardSubmit(resendForm, button);
    updateResend();
  }

  const form = document.querySelector('[data-password-validation]');
  if (!form) return;
  const prefix = form.dataset.passwordValidation;
  const registration = prefix === 'register';
  const matchOnly = form.hasAttribute('data-password-match-only');
  const keys = registration ? ['name', 'email', 'phone', 'birth_date', 'password', 'confirm'] : ['password', 'confirm'];
  const fields = Object.fromEntries(keys.map(key => [key, form.elements.namedItem(key)]));
  const match = document.getElementById(prefix + '-password-match');
  const passwordRules = Array.from(form.querySelectorAll('[data-password-rule]'), row => ({
    row,
    pattern: new RegExp(row.dataset.passwordRule, 'us'),
    status: row.querySelector('[data-rule-status]'),
  }));
  const reported = new Set(Object.keys(fields).filter(key => fields[key].getAttribute('aria-invalid') === 'true'));
  const takenEmail = fields.email?.dataset.emailTaken === 'true' ? fields.email.value.trim().toLowerCase() : null;

  function validate(key) {
    const value = fields[key].value;
    if (key === 'name') {
      if (!value.trim()) return translate('Please enter your name.');
      if (Array.from(value.trim()).length < 2) return translate('Name must be at least 2 characters.');
    }
    if (key === 'email') {
      if (!value.trim() || fields.email.validity.typeMismatch || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim())) return translate('Enter an email address like name@example.com.');
      if (takenEmail === value.trim().toLowerCase()) return translate('Email already registered.');
    }
    if (key === 'phone' && new TextEncoder().encode(value).length > 50) {
      return translate('Enter a phone number of up to 50 characters.');
    }
    if (key === 'phone' && value !== '' && /[^0-9]/.test(value)) {
      return translate('Use digits 0-9 only. Remove letters, spaces and symbols from your phone number.');
    }
    if (key === 'birth_date' && (fields.birth_date.validity.badInput
      || (value && value < fields.birth_date.min))) {
      return translate('Enter a valid date of birth.');
    }
    if (key === 'birth_date' && value && value > fields.birth_date.max) {
      return translate('You must be at least 18 years old.');
    }
    if (key === 'password') {
      if (new TextEncoder().encode(value).length > 72) return translate('Password must be no more than 72 bytes (some characters use more than one byte).');
      if (passwordRules.some(({ pattern }) => !pattern.test(value))) return fields.password.dataset.requirementsError;
    }
    if (key === 'confirm') {
      if (!value) return translate('Please confirm your password.');
      if (value !== fields.password.value) return translate('Passwords do not match.');
    }
    return '';
  }

  function renderError(key, message) {
    const feedback = document.getElementById(prefix + '-' + key + '-error');
    const errorText = feedback.querySelector('[data-error-text]');
    fields[key].setAttribute('aria-invalid', message ? 'true' : 'false');
    if (key === 'birth_date') {
      form.querySelectorAll('[data-birth-part]').forEach(part => part.setAttribute('aria-invalid', message ? 'true' : 'false'));
    }
    feedback.hidden = !message;
    if (errorText.textContent !== message) errorText.textContent = message;
  }

  function showError(key) {
    const message = validate(key);
    renderError(key, message);
    if (!message) reported.delete(key);
    else reported.add(key);
    return !!message;
  }

  function updateHints() {
    const password = fields.password.value;
    const hasPassword = password !== '';
    for (const rule of passwordRules) {
      const met = hasPassword && rule.pattern.test(password);
      rule.row.classList.toggle('is-met', met);
      rule.row.classList.toggle('is-unmet', hasPassword && !met);
      const status = hasPassword ? translate(met ? ' — met' : ' — not met') : '';
      if (rule.status.textContent !== status) rule.status.textContent = status;
    }
    if (match) {
      const text = fields.confirm.value && password === fields.confirm.value ? translate('Passwords match.') : '';
      if (match.textContent !== text) match.textContent = text;
    }
  }

  Object.keys(fields).forEach(function (key) {
    fields[key].addEventListener('input', function () {
      if (key !== 'confirm' && reported.has(key)) showError(key);
      if (key === 'password' || key === 'confirm') {
        if (reported.has('confirm')) showError('confirm');
        else renderError('confirm', fields.confirm.value ? validate('confirm') : '');
        updateHints();
      }
    });
  });

  if (!matchOnly) {
    form.addEventListener('submit', function (event) {
      const invalidFields = Object.keys(fields).filter(showError);
      updateHints();
      if (invalidFields.length) {
        event.preventDefault();
        const first = invalidFields[0] === 'birth_date' ? form.querySelector('[data-birth-part]') : fields[invalidFields[0]];
        first.focus();
      }
    });
  }
  if (registration) guardSubmit(form, form.querySelector('button[type="submit"]'));
  updateHints();
}());
