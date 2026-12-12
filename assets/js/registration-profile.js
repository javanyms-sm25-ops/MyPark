/* Optional registration photo preview; the server validates the uploaded bytes. */
(function () {
  'use strict';
  const form = document.getElementById('registration-form');
  const field = form?.querySelector('[data-registration-photo]');
  if (!field) return;
  const birthInput = form.elements.namedItem('birth_date');
  const birthParts = Object.fromEntries(Array.from(form.querySelectorAll('[data-birth-part]'), part => [part.dataset.birthPart, part]));
  if (birthInput && birthParts.month && birthParts.day && birthParts.year) {
    function syncBirthDate(notify) {
      const [maxYear, maxMonth, maxDay] = birthInput.max.split('-').map(Number);
      const selectedYear = Number(birthParts.year.value);
      for (const option of birthParts.month.options) {
        option.disabled = !!option.value && selectedYear === maxYear && Number(option.value) > maxMonth;
        option.hidden = option.disabled;
      }
      if (birthParts.month.selectedOptions[0]?.disabled) birthParts.month.value = '';
      const selectedMonth = Number(birthParts.month.value);
      let days = selectedMonth ? new Date(Date.UTC(selectedYear || 2000, selectedMonth, 0)).getUTCDate() : 31;
      if (selectedYear === maxYear && selectedMonth === maxMonth) days = Math.min(days, maxDay);
      for (const option of birthParts.day.options) {
        option.disabled = !!option.value && Number(option.value) > days;
        option.hidden = option.disabled;
      }
      if (birthParts.day.selectedOptions[0]?.disabled) birthParts.day.value = '';
      const values = ['year', 'month', 'day'].map(part => birthParts[part].value);
      const complete = values.every(Boolean);
      birthInput.value = complete ? `${values[0]}-${values[1].padStart(2, '0')}-${values[2].padStart(2, '0')}` : '';
      birthInput.dataset.incomplete = String(values.some(Boolean) && !complete);
      if (notify) birthInput.dispatchEvent(new Event('input', { bubbles: true }));
    }
    Object.values(birthParts).forEach(part => part.addEventListener('change', () => syncBirthDate(true)));
    syncBirthDate(false);
  }
  const input = field.querySelector('input[type="file"]');
  const dropzone = field.querySelector('[data-registration-dropzone]');
  const preview = field.querySelector('[data-register-photo-preview]');
  const initial = field.querySelector('[data-register-photo-initial]');
  const remove = field.querySelector('[data-register-photo-remove]');
  const feedback = document.getElementById('register-photo-error');
  let previewUrl = '';
  let dropError = '';

  function showError(message) {
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
    feedback.hidden = !message;
    feedback.querySelector('[data-error-text]').textContent = message;
  }
  function fileError(file) {
    if (!file) return '';
    if (file.size > 2000000) return input.dataset.sizeError;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return input.dataset.typeError;
    return '';
  }
  function validationError() { return dropError || fileError(input.files[0]); }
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
  input.addEventListener('change', function () { dropError = ''; updatePreview(); });
  if (dropzone) {
    let dragDepth = 0;
    function fileDrag(event) { return Array.from(event.dataTransfer?.types || []).includes('Files'); }
    dropzone.addEventListener('dragenter', function (event) {
      if (!fileDrag(event)) return;
      event.preventDefault();
      dragDepth++;
      dropzone.classList.add('is-dragover');
    });
    dropzone.addEventListener('dragover', function (event) {
      if (!fileDrag(event)) return;
      event.preventDefault();
      event.dataTransfer.dropEffect = 'copy';
    });
    dropzone.addEventListener('dragleave', function (event) {
      if (dragDepth && --dragDepth === 0) dropzone.classList.remove('is-dragover');
    });
    dropzone.addEventListener('drop', function (event) {
      const files = event.dataTransfer?.files || [];
      if (!fileDrag(event) && !files.length) return;
      event.preventDefault();
      dragDepth = 0;
      dropzone.classList.remove('is-dragover');
      const translate = window.MyParkLocale?.text ?? (message => message);
      dropError = files.length === 1 ? fileError(files[0]) : translate('Choose one profile photo.');
      if (dropError) { showError(dropError); remove.hidden = false; return; }
      try {
        input.files = files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      } catch {
        dropError = translate('Please use Choose File to select your photo.');
        showError(dropError);
        remove.hidden = false;
      }
    });
  }
  remove.addEventListener('click', function () {
    dropError = '';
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
