(() => {
  const editor = document.querySelector('[data-layout-editor]');
  if (!editor) return;

  const form = editor.closest('form');
  const text = window.MyParkLocale?.text ?? (message => message);
  const csv = form.elements.layout_csv;
  const saved = form.elements.layout_points;
  const expectPhoto = form.elements.layout_photo_expected;
  const upload = form.elements.layout_photo;
  const remove = form.elements.remove_layout_photo;
  const preview = editor.querySelector('[data-layout-image-edit]');
  const photo = editor.querySelector('[data-layout-photo]');
  const canvas = editor.querySelector('[data-layout-preview]');
  const overlay = editor.querySelector('[data-layout-points]');
  const tracingTools = editor.querySelector('[data-layout-tracing-tools]');
  const bayList = editor.querySelector('[data-layout-edit-bay]');
  const trace = editor.querySelector('[data-layout-trace]');
  const undo = editor.querySelector('[data-layout-undo]');
  const stop = editor.querySelector('[data-layout-stop]');
  const next = editor.querySelector('[data-layout-next]');
  const manual = editor.querySelector('[data-layout-manual]');
  const fields = [...manual.querySelectorAll('[data-layout-coordinate]')];
  const progress = editor.querySelector('[data-layout-progress]');
  const message = editor.querySelector('[data-layout-message]');
  const zoomButtons = [...editor.querySelectorAll('[data-layout-zoom]')];
  const svgNamespace = 'http://www.w3.org/2000/svg';
  const invalidCorners = 'Mark four corners in order around the bay without crossing the edges.';
  const selectAgain = 'Choose the replacement photo again before publishing.';

  let bays = [];
  let draft = null;
  let photoReady = false;
  let photoError = '';
  let objectUrl = '';
  let zoom = 1;
  let refreshTimer;
  const outlines = new Map();
  try {
    for (const [bay, corners] of Object.entries(JSON.parse(saved.value))) {
      if (validOutline(corners)) outlines.set(bay, corners);
    }
  } catch {
    // The server has returned a validation error. Editing starts with an empty set of outlines.
  }

  function validOutline(corners) {
    if (!Array.isArray(corners) || corners.length !== 4 || corners.some(point => !Array.isArray(point)
      || point.length !== 2 || !point.every(value => Number.isInteger(value) && value >= 0 && value <= 1000))) return false;
    const turns = corners.map(([ax, ay], index) => {
      const [bx, by] = corners[(index + 1) % 4];
      const [cx, cy] = corners[(index + 2) % 4];
      return (bx - ax) * (cy - ay) - (by - ay) * (cx - ax);
    });
    return turns.every(turn => turn > 0) || turns.every(turn => turn < 0);
  }

  function element(name, attributes) {
    const node = document.createElementNS(svgNamespace, name);
    for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, value);
    return node;
  }

  function readGrid() {
    return csv.value.split(/\r?\n/u).flatMap(line => {
      const [id, , type, x, y, width, depth, rotation] = line.split(',').map(field => field.trim().replace(/^"|"$/gu, ''));
      if (!/^[a-z0-9][a-z0-9-]{0,15}$/iu.test(id) || !['regular', 'zone_b', 'oku'].includes(type)) return [];
      if (![x, y, width, depth, rotation].every(value => /^-?\d+$/u.test(value))) return [];
      return [{ id: id.toUpperCase(), type, x: Number(x), y: Number(y), width: Number(width), depth: Number(depth), rotation: Number(rotation) }];
    });
  }

  function updateBayList() {
    const selected = bayList.value;
    bays = readGrid();
    bayList.replaceChildren(...bays.map(bay => new Option(bay.type === 'oku' ? `${bay.id} · ${text('OKU parking')}` : bay.id, bay.id)));
    if (bays.some(bay => bay.id === selected)) bayList.value = selected;
    else draft = null;
  }

  function synchronizeCoordinates() {
    const corners = outlines.get(bayList.value) ?? [];
    fields.forEach((field, index) => { field.value = corners[Math.floor(index / 2)]?.[index % 2] ?? ''; });
  }

  function setMessage(label = '') {
    message.textContent = label ? text(label) : '';
    message.hidden = !label;
  }

  function render() {
    preview.hidden = bays.length === 0 && !photoReady;
    tracingTools.hidden = manual.hidden = !photoReady;
    photo.hidden = !photoReady;
    canvas.toggleAttribute('data-photo', photoReady);
    canvas.toggleAttribute('data-tracing', draft !== null);
    outlinePicture();

    const mapped = bays.reduce((total, bay) => total + Number(outlines.has(bay.id)), 0);
    if (!bays.length) progress.textContent = text('Add bay numbers to start tracing the layout.');
    else if (draft) progress.textContent = text('{bay} · Corner {number} of 4', { bay: bayList.value, number: draft.length + 1 });
    else if (photoReady) progress.textContent = text('{count} of {total} bays outlined', { count: mapped, total: bays.length });
    else progress.textContent = text('Grid preview');

    trace.disabled = !bayList.value;
    trace.hidden = draft !== null;
    stop.hidden = undo.hidden = draft === null;
    undo.disabled = !draft?.length;
    next.disabled = mapped === bays.length;
  }

  function outlinePicture() {
    const picture = document.createDocumentFragment();
    for (const bay of bays) {
      const selected = photoReady && bayList.value === bay.id;
      const corners = outlines.get(bay.id);
      if (photoReady && (!corners || (selected && draft))) continue;
      const group = element('g', { 'data-layout-bay': bay.id, ...(selected ? { 'data-selected': '' } : {}), 'data-type': bay.type });
      let x = bay.x + bay.width / 2;
      let y = bay.y + bay.depth / 2;
      if (photoReady) {
        group.append(element('polygon', { points: corners.map(point => point.join(',')).join(' ') }));
        x = corners.reduce((total, point) => total + point[0], 0) / corners.length;
        y = corners.reduce((total, point) => total + point[1], 0) / corners.length;
      } else {
        group.setAttribute('transform', `rotate(${bay.rotation},${x},${y})`);
        group.append(element('rect', { x: bay.x, y: bay.y, width: bay.width, height: bay.depth }));
      }
      const label = element('text', { x, y, 'text-anchor': 'middle', 'dominant-baseline': 'central' });
      label.textContent = bay.id;
      group.append(label);
      picture.append(group);
    }
    if (draft?.length) {
      picture.append(element('polyline', { points: draft.map(point => point.join(',')).join(' '), class: 'parking-layout-trace' }));
      for (const [cx, cy] of draft) picture.append(element('circle', { cx, cy, r: 5, class: 'parking-layout-corner' }));
    }
    overlay.replaceChildren(picture);
  }

  function changePhoto() {
    photoReady = false;
    photoError = '';
    draft = null;
    setMessage();
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = '';
    const file = upload.files[0];
    let url = '';
    if (file) {
      if (file.size > 2_000_000) photoError = 'Photo must be under 2 MB.';
      else if (file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) photoError = 'Use a valid JPG, PNG or WebP image.';
      else url = objectUrl = URL.createObjectURL(file);
    } else if (!remove?.checked) {
      if (expectPhoto.value === '1') photoError = selectAgain;
      else url = photo.dataset.publishedUrl;
    }
    if (url) {
      if (photo.getAttribute('src') !== url) photo.src = url;
      if (photo.complete && photo.naturalWidth > 0) photoReady = true;
      if (!photoReady) setMessage('Loading parking layout photo…');
    } else {
      photo.removeAttribute('src');
    }
    if (photoError) setMessage(photoError);
    render();
  }

  function saveOutline(corners) {
    if (!bayList.value || !validOutline(corners)) {
      setMessage(invalidCorners);
      return false;
    }
    outlines.set(bayList.value, corners);
    draft = null;
    synchronizeCoordinates();
    setMessage();
    render();
    return true;
  }

  function chooseBay(id) {
    bayList.value = id;
    draft = null;
    synchronizeCoordinates();
    setMessage();
    render();
  }

  function setZoom(value) {
    zoom = Math.max(1, Math.min(2.5, value));
    canvas.style.inlineSize = `${Math.round(zoom * 100)}%`;
    for (const control of zoomButtons) {
      const action = control.dataset.layoutZoom;
      control.disabled = (action === 'in' && zoom === 2.5) || (action !== 'in' && zoom === 1);
    }
  }

  upload.addEventListener('change', () => {
    expectPhoto.value = upload.files.length ? '1' : '0';
    if (upload.files.length && remove) remove.checked = false;
    changePhoto();
  });
  remove?.addEventListener('change', () => {
    if (remove.checked) {
      upload.value = '';
      expectPhoto.value = '0';
    }
    changePhoto();
  });
  photo.addEventListener('load', () => {
    photoReady = true;
    photoError = '';
    setMessage();
    render();
  });
  photo.addEventListener('error', () => {
    if (!photo.hasAttribute('src')) return;
    photoReady = false;
    photoError = 'The parking layout photo could not load. Choose the file again.';
    setMessage(photoError);
    render();
  });
  bayList.addEventListener('change', () => chooseBay(bayList.value));
  csv.addEventListener('input', () => {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => {
      updateBayList();
      synchronizeCoordinates();
      render();
    }, 120);
  });
  trace.addEventListener('click', () => {
    draft = [];
    setMessage();
    render();
    stop.focus();
  });
  undo.addEventListener('click', () => {
    draft.pop();
    setMessage();
    render();
    if (undo.disabled) stop.focus();
  });
  stop.addEventListener('click', () => {
    chooseBay(bayList.value);
    trace.focus();
  });
  next.addEventListener('click', () => {
    const first = bays.find(bay => !outlines.has(bay.id));
    if (first) chooseBay(first.id);
    trace.focus();
  });
  canvas.addEventListener('click', event => {
    if (!photoReady) return;
    if (!draft) {
      const hit = event.target.closest('[data-layout-bay]');
      if (hit) chooseBay(hit.dataset.layoutBay);
      return;
    }
    const box = canvas.getBoundingClientRect();
    const coordinate = value => Math.min(1000, Math.max(0, Math.round(value * 1000)));
    draft.push([coordinate((event.clientX - box.left) / box.width), coordinate((event.clientY - box.top) / box.height)]);
    if (draft.length < 4) render();
    else if (!saveOutline(draft)) {
      draft.pop();
      render();
    } else {
      trace.focus({ preventScroll: true });
    }
  });
  manual.querySelector('[data-layout-save-coordinates]').addEventListener('click', () => {
    const values = fields.map(field => field.valueAsNumber);
    saveOutline([0, 2, 4, 6].map(index => values.slice(index, index + 2)));
  });
  for (const control of zoomButtons) {
    control.addEventListener('click', () => {
      const action = control.dataset.layoutZoom;
      setZoom(action === 'reset' ? 1 : zoom + (action === 'in' ? 0.5 : -0.5));
    });
  }
  form.addEventListener('submit', event => {
    clearTimeout(refreshTimer);
    updateBayList();
    if (!remove?.checked && (photoError || (expectPhoto.value === '1' && !upload.files.length))) {
      event.preventDefault();
      setMessage(photoError || selectAgain);
      upload.focus();
      return;
    }
    if (!remove?.checked && (upload.files.length || photo.dataset.publishedUrl)) {
      if (!photoReady || draft || !bays.length || bays.some(bay => !outlines.has(bay.id))) {
        event.preventDefault();
        setMessage(!photoReady ? 'Wait for the parking layout photo to finish loading.'
          : 'Trace four corners for every bay before publishing a parking photo.');
        render();
        (photoReady && bays.length ? bayList : upload).focus();
        return;
      }
    }
    saved.value = JSON.stringify(Object.fromEntries(bays.filter(bay => outlines.has(bay.id)).map(bay => [bay.id, outlines.get(bay.id)])));
  });

  editor.hidden = false;
  updateBayList();
  synchronizeCoordinates();
  setZoom(1);
  changePhoto();
})();
