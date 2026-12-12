/* Optional registration photo preview; the server validates the uploaded bytes. */
(function () {
  'use strict';
  const form = document.getElementById('registration-form');
  const field = form?.querySelector('[data-registration-photo]');
  if (!field) return;
  const input = field.querySelector('input[type="file"]');
  const preview = field.querySelector('[data-register-photo-preview]');
  const initial = field.querySelector('[data-register-photo-initial]');
  const remove = field.querySelector('[data-register-photo-remove]');
  const feedback = document.getElementById('register-photo-error');
  let previewUrl = '';

  function showError(message) {
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
    feedback.hidden = !message;
    feedback.querySelector('[data-error-text]').textContent = message;
  }
  function validationError() {
    const file = input.files[0];
    if (!file) return '';
    if (file.size > 2000000) return input.dataset.sizeError;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return input.dataset.typeError;
    return '';
  }
  function updatePreview() {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = '';
    const file = input.files[0];
    const error = validationError();
    showError(error);
    if (file && !error) previewUrl = URL.createObjectURL(file);
    preview.hidden = !previewUrl;
    initial.hidden = !!previewUrl;
    remove.hidden = !file;
    if (previewUrl) preview.src = previewUrl;
    else preview.removeAttribute('src');
  }
  input.addEventListener('change', updatePreview);
  remove.addEventListener('click', function () {
    input.value = '';
    updatePreview();
    input.focus();
  });
  form.elements.name.addEventListener('input', function () {
    initial.textContent = Array.from(this.value.trim())[0]?.toUpperCase() || 'P';
  });
  form.addEventListener('submit', function (event) {
    const message = validationError();
    showError(message);
    if (message) {
      event.preventDefault();
      input.focus();
    }
  });
  window.addEventListener('pagehide', function () {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
  });
}());
