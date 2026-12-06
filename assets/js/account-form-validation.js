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
    const notice = document.getElementById('registration-resend-status');
    const deadline = Date.now() + Number(notice.dataset.resendSeconds) * 1000;
    function updateResend() {
      const seconds = Math.ceil((deadline - Date.now()) / 1000);
      notice.hidden = seconds <= 0;
      button.disabled = seconds > 0;
      if (seconds > 0) {
        notice.textContent = translate('You can resend the link in {seconds}s.').replace('{seconds}', seconds);
        window.setTimeout(updateResend, 1000);
      }
    }
    updateResend();
    guardSubmit(resendForm, button);
  }

  const form = document.querySelector('[data-password-validation]');
  if (!form) return;
  const prefix = form.dataset.passwordValidation;
  const registration = prefix === 'register';
  const keys = registration ? ['name', 'email', 'password', 'confirm'] : ['password', 'confirm'];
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

  function showError(key) {
    const message = validate(key);
    const feedback = document.getElementById(prefix + '-' + key + '-error');
    fields[key].setAttribute('aria-invalid', message ? 'true' : 'false');
    feedback.querySelector('[data-error-text]').textContent = message;
    feedback.hidden = !message;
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
    const text = fields.confirm.value && password === fields.confirm.value ? translate('Passwords match.') : '';
    if (match.textContent !== text) match.textContent = text;
  }

  Object.keys(fields).forEach(function (key) {
    fields[key].addEventListener('input', function () {
      if (reported.has(key)) showError(key);
      if (key === 'password' && reported.has('confirm')) showError('confirm');
      if (key === 'password' || key === 'confirm') updateHints();
    });
  });

  form.addEventListener('submit', function (event) {
    const invalidFields = Object.keys(fields).filter(showError);
    updateHints();
    if (invalidFields.length) {
      event.preventDefault();
      fields[invalidFields[0]].focus();
    }
  });
  if (registration) guardSubmit(form, form.querySelector('button[type="submit"]'));
  updateHints();
}());
