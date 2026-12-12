(function () {
  'use strict';

  const editor = document.querySelector('[data-profile-photo-editor]');
  const dialog = document.querySelector('.profile-crop-dialog');
  if (!editor || !dialog?.showModal || typeof DataTransfer !== 'function' || !HTMLCanvasElement.prototype.toBlob) return;

  const translate = window.MyParkLocale?.text ?? (message => message);
  const input = editor.querySelector('#profilePhoto');
  const preview = editor.querySelector('[data-photo-preview]');
  const initial = editor.querySelector('[data-photo-initial]');
  const filename = editor.querySelector('[data-photo-filename]');
  const feedback = editor.querySelector('#profilePhotoFeedback');
  const open = editor.querySelector('[data-open-photo-crop]');
  const choose = editor.querySelector('[data-choose-profile-photo]');
  const edit = editor.querySelector('[data-edit-profile-photo]');
  const remove = editor.querySelector('[data-remove-profile-photo]');
  const removal = editor.querySelector('[name="remove_photo"]');
  const stage = dialog.querySelector('[data-crop-stage]');
  const photo = dialog.querySelector('[data-crop-photo]');
  const ring = dialog.querySelector('[data-crop-ring]');
  const cropFeedback = dialog.querySelector('[data-crop-feedback]');
  const replacement = dialog.querySelector('[data-crop-replacement]');
  const confirm = dialog.querySelector('[data-crop-confirm]');
  const zoomIn = dialog.querySelector('[data-crop-in]');
  const zoomOut = dialog.querySelector('[data-crop-out]');
  const maxZoom = 4;
  const defaultCrop = { zoom: 1, x: 0, y: 0, rotation: 0 };
  const allowedTypes = input.accept.split(',');
  const savedSource = preview.getAttribute('src');
  const hasSavedPhoto = Boolean(savedSource) || removal.value === '1';
  let selected = savedSource ? { ...defaultCrop, source: savedSource } : null;
  let confirmedFile = null;
  let previewUrl = null;
  let draft = null;
  let restoreFocus = null;
  let drag = null;
  let revision = 0;
  let removalPending = false;
  remove.setAttribute('aria-haspopup', 'dialog');
  updatePhotoActions();

  function updatePhotoActions() {
    const hasPhoto = Boolean(selected);
    choose.hidden = hasPhoto;
    open.hidden = edit.hidden = remove.hidden = !hasPhoto;
    input.tabIndex = hasPhoto ? -1 : 0;
  }

  function setFormPhoto(file) {
    if (!file) {
      input.value = '';
      return;
    }
    const files = new DataTransfer();
    files.items.add(file);
    input.files = files.files;
  }

  function render() {
    if (!draft || !dialog.open) return;
    const { image, zoom, rotation } = draft;
    const rotated = rotation % 180 !== 0;
    const baseSize = Math.min(image.naturalWidth, image.naturalHeight);
    const width = image.naturalWidth * zoom / baseSize;
    const height = image.naturalHeight * zoom / baseSize;
    const maxX = ((rotated ? height : width) - 1) / 2;
    const maxY = ((rotated ? width : height) - 1) / 2;
    draft.x = Math.max(-maxX, Math.min(maxX, draft.x));
    draft.y = Math.max(-maxY, Math.min(maxY, draft.y));

    const size = ring.getBoundingClientRect().width;
    image.style.width = width * size + 'px';
    image.style.height = height * size + 'px';
    image.style.left = ring.offsetLeft + draft.x * size + 'px';
    image.style.top = ring.offsetTop + draft.y * size + 'px';
    image.style.transform = 'translate(-50%, -50%) rotate(' + rotation + 'deg)';
    zoomIn.disabled = zoom >= maxZoom;
    zoomOut.disabled = zoom <= 1;
  }

  function clearDrag() {
    drag = null;
    stage.classList.remove('is-dragging');
  }

  function discardDraft() {
    if (draft?.url) URL.revokeObjectURL(draft.url);
    draft = null;
    photo.replaceChildren();
    clearDrag();
  }

  async function showCrop(crop, opener) {
    const request = ++revision;
    feedback.textContent = '';
    cropFeedback.textContent = '';
    confirm.disabled = true;
    const url = crop.source instanceof File ? URL.createObjectURL(crop.source) : null;
    const image = new Image();
    image.alt = '';
    image.draggable = false;
    image.src = url ?? crop.source;

    try {
      await image.decode();
    } catch {
      if (url) URL.revokeObjectURL(url);
      if (request === revision) {
        const message = dialog.open ? cropFeedback : feedback;
        message.textContent = translate('Use a valid JPG, PNG or WebP image.');
        confirm.disabled = false;
      }
      return;
    }

    if (request !== revision) {
      if (url) URL.revokeObjectURL(url);
      return;
    }

    discardDraft();
    draft = { ...crop, image, url };
    const surround = image.cloneNode();
    surround.className = 'profile-crop-surround';
    photo.append(surround, image);
    if (!dialog.open) {
      restoreFocus = opener;
      dialog.showModal();
    }
    render();
    confirm.disabled = false;
  }

  function choosePhoto(files, opener) {
    const file = files[0];
    if (!file) return;
    const message = dialog.open ? cropFeedback : feedback;
    if (files.length > 1) {
      message.textContent = translate('Choose one photo at a time.');
      return;
    }
    if (file.size > 2000000) {
      message.textContent = translate('Photo must be under 2 MB.');
      return;
    }
    const validType = file.type ? allowedTypes.includes(file.type) : /\.(jpe?g|png|webp)$/i.test(file.name);
    if (!validType || !file.size) {
      message.textContent = translate('Use a valid JPG, PNG or WebP image.');
      return;
    }
    showCrop({ ...defaultCrop, source: file }, opener);
  }

  function closeCrop() {
    revision++;
    dialog.close();
    discardDraft();
    const target = restoreFocus === input && selected ? edit : restoreFocus;
    target?.focus({ preventScroll: true });
  }

  input.addEventListener('change', () => {
    const files = Array.from(input.files);
    setFormPhoto(confirmedFile);
    choosePhoto(files, input);
  });
  editor.addEventListener('dragover', event => {
    if (!event.dataTransfer?.types.includes('Files')) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = 'copy';
    editor.classList.add('is-dragover');
  });
  editor.addEventListener('dragleave', event => {
    if (!editor.contains(event.relatedTarget)) editor.classList.remove('is-dragover');
  });
  editor.addEventListener('drop', event => {
    if (!event.dataTransfer?.types.includes('Files')) return;
    event.preventDefault();
    editor.classList.remove('is-dragover');
    choosePhoto(event.dataTransfer.files, input);
  });
  open.addEventListener('click', () => showCrop(selected, open));
  edit.addEventListener('click', () => showCrop(selected, edit));
  remove.addEventListener('click', async () => {
    if (removalPending || !selected) return;
    removalPending = true;
    const photoToRemove = selected;
    const removalRevision = revision;
    let accepted;
    try {
      const message = translate('Remove your profile photo? This change will take effect when you save your profile.');
      accepted = await (window.MyParkConfirm?.ask(message, {
        heading: translate('Remove profile photo'), label: translate('Remove'), destructive: true, origin: remove,
      }) ?? window.confirm(message));
    } finally {
      removalPending = false;
    }
    if (!accepted || !editor.isConnected || selected !== photoToRemove || revision !== removalRevision) return;
    revision++;
    selected = confirmedFile = null;
    setFormPhoto(null);
    removal.value = hasSavedPhoto ? '1' : '0';
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = null;
    preview.removeAttribute('src');
    preview.hidden = true;
    initial.hidden = false;
    feedback.textContent = '';
    filename.textContent = hasSavedPhoto ? translate('Profile photo will be removed when you save.') : '';
    updatePhotoActions();
    input.focus({ preventScroll: true });
  });
  dialog.querySelector('[data-crop-reselect]').addEventListener('click', () => replacement.click());
  replacement.addEventListener('change', () => {
    choosePhoto(replacement.files, restoreFocus);
    replacement.value = '';
  });
  dialog.querySelector('[data-crop-close]').addEventListener('click', closeCrop);
  dialog.addEventListener('cancel', event => {
    event.preventDefault();
    closeCrop();
  });

  function changeZoom(amount) {
    draft.zoom = Math.max(1, Math.min(maxZoom, draft.zoom + amount));
    render();
  }

  zoomIn.addEventListener('click', () => changeZoom(.25));
  zoomOut.addEventListener('click', () => changeZoom(-.25));
  dialog.querySelector('[data-crop-rotate]').addEventListener('click', () => {
    const { x, y, rotation } = draft;
    draft.x = -y;
    draft.y = x;
    draft.rotation = (rotation + 90) % 360;
    render();
  });
  dialog.querySelector('[data-crop-reset]').addEventListener('click', () => {
    Object.assign(draft, defaultCrop);
    render();
  });
  stage.addEventListener('pointerdown', event => {
    if (!draft || drag || event.button !== 0 || event.target.closest('button')) return;
    drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
    stage.setPointerCapture(drag.id);
    stage.classList.add('is-dragging');
  });
  stage.addEventListener('pointermove', event => {
    if (event.pointerId !== drag?.id) return;
    const size = ring.getBoundingClientRect().width;
    draft.x += (event.clientX - drag.x) / size;
    draft.y += (event.clientY - drag.y) / size;
    drag.x = event.clientX;
    drag.y = event.clientY;
    render();
  });
  stage.addEventListener('lostpointercapture', event => {
    if (event.pointerId === drag?.id) clearDrag();
  });
  stage.addEventListener('keydown', event => {
    if (event.target !== stage || !draft) return;
    const step = .05;
    switch (event.key) {
      case 'ArrowLeft': draft.x -= step; break;
      case 'ArrowRight': draft.x += step; break;
      case 'ArrowUp': draft.y -= step; break;
      case 'ArrowDown': draft.y += step; break;
      default: return;
    }
    event.preventDefault();
    render();
  });
  new ResizeObserver(render).observe(stage);

  confirm.addEventListener('click', () => {
    if (!draft) return;
    const request = ++revision;
    const { image, source, zoom, x, y, rotation } = draft;
    const canvas = document.createElement('canvas');
    const size = 512;
    canvas.width = canvas.height = size;
    const context = canvas.getContext('2d');
    const width = image.naturalWidth;
    const height = image.naturalHeight;
    const scale = size * zoom / Math.min(width, height);
    confirm.disabled = true;
    cropFeedback.textContent = '';

    function reportFailure() {
      cropFeedback.textContent = translate('Photo upload failed. Please choose the file again.');
      confirm.disabled = false;
    }

    try {
      context.translate(size * (.5 + x), size * (.5 + y));
      context.rotate(rotation * Math.PI / 180);
      context.drawImage(image, -width * scale / 2, -height * scale / 2, width * scale, height * scale);
      canvas.toBlob(blob => {
        if (request !== revision) return;
        if (!blob) {
          reportFailure();
          return;
        }
        const name = source instanceof File ? source.name.replace(/\.[^.]+$/, '') : 'profile-photo';
        confirmedFile = new File([blob], name + '.png', { type: 'image/png' });
        setFormPhoto(confirmedFile);
        removal.value = '0';
        selected = { source, zoom, x, y, rotation };
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(confirmedFile);
        preview.src = previewUrl;
        preview.hidden = false;
        initial.hidden = true;
        updatePhotoActions();
        filename.textContent = source instanceof File ? source.name : confirmedFile.name;
        closeCrop();
      }, 'image/png');
    } catch {
      reportFailure();
    }
  });
})();
