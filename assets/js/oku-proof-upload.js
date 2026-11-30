(() => {
  'use strict';

  const dropZone = document.querySelector('[data-oku-proof-drop]');
  if (!dropZone) return;

  const input = document.getElementById('oku-proof');
  const hint = document.getElementById('oku-proof-drag');
  const feedback = document.getElementById('oku-proof-error');
  const allowedTypes = input.accept.split(',');
  const maxBytes = Number(dropZone.dataset.maxBytes);

  function fileError(files) {
    if (files.length > 1) return dropZone.dataset.singleFile;
    const file = files[0];
    if (!file) return '';
    if (file.size > maxBytes) return dropZone.dataset.tooLarge;

    const allowedType = file.type
      ? allowedTypes.includes(file.type)
      : /\.(jpe?g|png|webp)$/i.test(file.name);
    return allowedType && file.size > 0 ? '' : dropZone.dataset.invalidType;
  }

  function showError(message) {
    if (message) {
      input.value = '';
      input.setAttribute('aria-invalid', 'true');
    } else {
      input.removeAttribute('aria-invalid');
    }
    feedback.textContent = message;
  }

  input.addEventListener('change', () => showError(fileError(input.files)));
  if (!('draggable' in dropZone)) return;

  hint.hidden = false;
  input.setAttribute('aria-describedby', `${hint.id} ${input.getAttribute('aria-describedby')}`);

  dropZone.addEventListener('dragover', event => {
    if (!event.dataTransfer?.types.includes('Files')) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = 'copy';
    dropZone.classList.add('is-dragover');
  });

  dropZone.addEventListener('dragleave', event => {
    if (!dropZone.contains(event.relatedTarget)) dropZone.classList.remove('is-dragover');
  });

  dropZone.addEventListener('drop', event => {
    event.preventDefault();
    dropZone.classList.remove('is-dragover');
    const files = event.dataTransfer?.files;
    if (!files?.length) return;

    const error = fileError(files);
    if (error) {
      showError(error);
      return;
    }

    try {
      input.files = files;
    } catch {
      showError(dropZone.dataset.dropFailed);
      return;
    }
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
})();
