(() => {
  'use strict';

  async function photoType(file) {
    const header = String.fromCharCode(...new Uint8Array(await file.slice(0, 12).arrayBuffer()));
    if (header.startsWith('\x89PNG\r\n\x1a\n')) return 'image/png';
    if (header.startsWith('\xff\xd8\xff')) return 'image/jpeg';
    if (header.startsWith('RIFF') && header.slice(8) === 'WEBP') return 'image/webp';
    return null;
  }

  function mount(root) {
    if (!root?.querySelector('[data-layout-editor]')) return;
    const lifecycle = new AbortController();
    const { signal } = lifecycle;
    const find = selector => root.querySelector(selector);
    const editor = find('[data-layout-editor]');
    const form = find('[data-layout-form]');
    const config = JSON.parse(find('[data-layout-data]').textContent);
    const csv = form.elements.layout_csv;
    const upload = form.elements.layout_photo;
    const canvas = find('[data-layout-canvas]');
    const board = find('[data-layout-board]');
    const viewport = find('[data-layout-viewport]');
    const photo = find('[data-layout-photo]');
    const bayLayer = find('[data-layout-bays]');
    const overlay = find('[data-layout-overlay]');
    const validation = find('[data-layout-validation]');
    const message = find('[data-layout-message]');
    const photoError = find('[data-layout-photo-error]');
    const picker = find('[data-layout-select]');
    const properties = find('[data-layout-properties]');
    const fields = [...root.querySelectorAll('[data-bay-field]')];
    const generator = find('[data-layout-generate]');
    const generateForm = find('[data-generate-form]');
    const driver = find('[data-layout-driver]');
    const showPhoto = find('[data-layout-show-photo]');
    const lockPhoto = find('[data-layout-lock-photo]');
    const size = 1000;
    const bayOffset = 20;
    const header = 'Bay,Row,Type,X,Y,Width,Depth,Rotation';
    const keys = ['id', 'row', 'type', 'x', 'y', 'width', 'depth', 'rotation'];
    const text = window.MyParkLocale?.text ?? ((label, args = {}) =>
      label.replace(/\{(\w+)\}/g, (match, key) => args[key] ?? match));
    const clamp = (number, min, max) => Math.max(min, Math.min(max, number));
    const angle = degrees => (Math.round(degrees) + 540) % 360 - 180;
    const idPattern = /^[A-Z0-9-]{1,16}$/;
    const rowPattern = /^[\p{L}\p{N}][\p{L}\p{N}\p{Zs}._-]{0,23}$/u;
    const photoFiles = new Map();
    let nextKey = 0;
    let zoom = 1;
    let trace = null;
    let gesture = null;
    let frameRequest = 0;
    let selection = new Set();
    let guides = [];
    let pendingEdit = null;
    let needsLayoutReset = false;
    let attempted = false;
    let photoPending = false;
    let replacementRequired = config.retry?.frame?.source === 'upload';
    let fileRequest = 0;
    let submitted = false;
    const undo = [];
    const redo = [];
    const svg = (tag, attributes, value) => {
      const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
      for (const [key, attr] of Object.entries(attributes)) node.setAttribute(key, attr);
      if (value !== undefined) node.textContent = value;
      return node;
    };
    const command = name => find('[data-layout-command="' + name + '"]');
    const tell = (label = '', values) => { message.textContent = text(label, values); };
    const showPhotoError = (label = '') => {
      photoError.textContent = text(label);
      photoError.hidden = !label;
    };
    const frame = { x: 0, y: 0, scale: 100, opacity: 75 };

    function parseCsv(input, points) {
      const outlines = new Map(Object.entries(points ?? {}));
      const parsed = [];
      for (const [index, line] of input.trim().split(/\r\n|\r|\n/).entries()) {
        if (!line.trim() || (index === 0 && line.trim() === header)) continue;
        const cells = [];
        const cell = /(?:^|,)\s*(?:"((?:[^"]|"")*)"|([^,"]*))\s*(?=,|$)/gy;
        let end = 0;
        for (const match of line.trim().matchAll(cell)) {
          cells.push((match[1]?.replace(/""/g, '"') ?? match[2]).trim());
          end = match.index + match[0].length;
        }
        if (cells.length !== 8 || end !== line.trim().length) {
          throw Error(text('CSV line {line} needs a bay number, row, type, X, Y, width, height and rotation.', { line: index + 1 }));
        }
        const [number, row, type, ...values] = cells;
        const id = number.toUpperCase();
        const bay = { key: ++nextKey, id, row, type };
        keys.slice(3).forEach((key, position) => {
          const value = values[position];
          bay[key] = /^-?\d+$/.test(value) && Number.isSafeInteger(Number(value)) ? Number(value) : value;
        });
        const outline = outlines.get('@' + parsed.length) ?? outlines.get(id);
        if (Array.isArray(outline) && outline.length === 4
            && outline.every(point => Array.isArray(point) && point.length === 2 && point.every(Number.isFinite))) {
          bay.polygon = outline;
        }
        parsed.push(bay);
        if (parsed.length > config.limit) throw Error(text('The layout has too many parking bays.'));
      }
      return parsed;
    }

    function background(source, layout) {
      const data = layout?.background;
      return data ? { ...frame, ...data.frame, url: data.url, width: data.width, height: data.height, source,
        uploaded: layout.uploadedBackground } : null;
    }

    const published = {
      bays: parseCsv(config.published.csv, config.published.points),
      photo: background('published', config.published),
      revision: config.revision,
    };
    const draftPhoto = background('draft', config.draft);
    let state = published;
    const initial = config.retry ?? config.draft;
    if (initial) {
      const source = config.retry?.frame?.source;
      let initialPhoto = config.draft ? draftPhoto : published.photo;
      if (source === 'none') initialPhoto = null;
      if (source === 'published') initialPhoto = published.photo;
      if (source === 'draft') initialPhoto = draftPhoto;
      if (config.retry?.frame && initialPhoto && source !== 'upload') {
        const { x, y, scale, opacity } = config.retry.frame;
        initialPhoto = { ...initialPhoto, x, y, scale, opacity };
      }
      try {
        state = { bays: parseCsv(initial.csv, initial.points), photo: initialPhoto, revision: initial.revision };
      } catch {
        state = { ...published, photo: initialPhoto, revision: initial.revision };
        needsLayoutReset = true;
        tell('The saved layout could not be loaded. Reset changes before saving.');
      }
      if (source === 'upload') tell('Choose the replacement photo again before saving the layout.');
    }
    function usable(bay) {
      return keys.slice(3).every(key => Number.isInteger(bay[key])) && bay.width > 0 && bay.depth > 0;
    }

    function rotate(x, y, degrees) {
      const radians = degrees * Math.PI / 180;
      return [x * Math.cos(radians) - y * Math.sin(radians), x * Math.sin(radians) + y * Math.cos(radians)];
    }

    const centre = bay => [bay.x + bay.width / 2, bay.y + bay.depth / 2];
    function shape(bay) {
      const [cx, cy] = centre(bay);
      return [[-1,-1], [1,-1], [1,1], [-1,1]].map(([x, y]) => {
        const [dx, dy] = rotate(x * bay.width / 2, y * bay.depth / 2, bay.rotation);
        return [cx + dx, cy + dy];
      });
    }

    function bounds(points) {
      const x = points.map(point => point[0]);
      const y = points.map(point => point[1]);
      return { left: Math.min(...x), right: Math.max(...x), top: Math.min(...y), bottom: Math.max(...y) };
    }

    const visualShape = bay => state.photo && bay.polygon ? bay.polygon : shape(bay);
    const pointsData = points => points.map(point => point.join(',')).join(' ');
    const average = points => [0, 1].map(axis => points.reduce((sum, point) => sum + point[axis], 0) / points.length);
    function outlineData(byRow = false) {
      return Object.fromEntries(state.bays.flatMap((bay, index) => bay.polygon ? [[byRow ? '@' + index : bay.id, bay.polygon]] : []));
    }
    const inCanvas = ({left, right, top, bottom}) => left >= -1e-6 && top >= -1e-6 && right <= size + 1e-6 && bottom <= size + 1e-6;

    function changeOutline(before, after) {
      const [cx, cy] = average(before.polygon);
      const [oldX, oldY] = centre(before);
      const [newX, newY] = centre(after);
      return before.polygon.map(([x, y]) => {
        const [localX, localY] = rotate(x - cx, y - cy, -before.rotation);
        const [dx, dy] = rotate(localX * after.width / before.width, localY * after.depth / before.depth, after.rotation);
        return [Math.round(cx + newX - oldX + dx), Math.round(cy + newY - oldY + dy)];
      });
    }

    function changeBay(bay, changes) {
      const updated = { ...bay, ...changes };
      if (bay.polygon && usable(bay) && usable(updated)) updated.polygon = changeOutline(bay, updated);
      return updated;
    }

    function convex(points) {
      if (points.length !== 4) return false;
      const turns = points.map(([x, y], i) => {
        const [bx, by] = points[(i + 1) % 4];
        const [cx, cy] = points[(i + 2) % 4];
        return (bx - x) * (cy - by) - (by - y) * (cx - bx);
      });
      return turns.every(turn => turn > 0) || turns.every(turn => turn < 0);
    }

    function overlaps(a, b) {
      return [a, b].every(points => points.every(([x, y], index) => {
        const [nx, ny] = points[(index + 1) % 4];
        const project = ([px, py]) => px * (ny - y) - py * (nx - x);
        const left = a.map(project);
        const right = b.map(project);
        return Math.max(...left) > Math.min(...right) + 1e-6 && Math.max(...right) > Math.min(...left) + 1e-6;
      }));
    }

    function layoutIssues(publishing = true) {
      const issues = [];
      const report = (label, values) => {
        if (issues.length < 18) issues.push(text(label, values));
      };
      const ids = new Set();
      let oku = 0;
      const diagram = [];
      const outlines = [];
      if (!state.bays.length) report('Enter at least one bay to publish a layout.');
      if (publishing && state.bays.length !== config.capacity) report('This location needs {count} bays. The layout has {actual}.', { count: config.capacity ?? '—', actual: state.bays.length });
      for (const bay of state.bays) {
        const values = { bay: bay.id || '—' };
        if (!idPattern.test(bay.id) || !rowPattern.test(bay.row)) report('Check the bay number and row name for {bay}.', values);
        if (ids.has(bay.id)) report('Bay number {bay} is used more than once.', values);
        ids.add(bay.id);
        if (bay.type === 'oku') oku++;
        else if (!Object.hasOwn(config.types, bay.type)) report('Choose a valid parking bay type for {bay}.', values);
        else if (publishing && bay.type !== config.zone) report('Bay {bay} must use the location’s paid zone or OKU.', values);
        if (!usable(bay) || Math.abs(bay.rotation) > 180
            || !inCanvas({ left: bay.x, right: bay.x + bay.width, top: bay.y, bottom: bay.y + bay.depth })
            || !inCanvas(bounds(shape(bay)))) {
          report('Check the dimensions, position and rotation of bay {bay}. Keep it inside the canvas.', values);
        } else {
          diagram.push({ bay, points: shape(bay) });
        }
        if (bay.polygon && (!convex(bay.polygon) || !inCanvas(bounds(bay.polygon)))) {
          report('Bay {bay} needs four corners in order inside the canvas.', values);
        } else if (state.photo && usable(bay)) {
          const points = bay.polygon ?? roundedShape(bay);
          if (convex(points)) outlines.push({ bay, points });
          else report('Bay {bay} needs four corners in order inside the canvas.', values);
        }
      }
      if (publishing && oku !== config.oku) report('This location needs {count} OKU bays. The layout has {actual}.', { count: config.oku, actual: oku });
      for (const shapes of [diagram, outlines]) {
        const ordered = shapes.map(entry => ({ ...entry, ...bounds(entry.points) })).sort((a, b) => a.left - b.left);
        for (const [i, a] of ordered.entries()) {
          for (let j = i + 1; j < ordered.length && ordered[j].left < a.right && issues.length < 18; j++) {
            const b = ordered[j];
            if (a.top < b.bottom && a.bottom > b.top && overlaps(a.points, b.points)) {
              const issue = text('Bays {first} and {second} overlap.', { first: a.bay.id, second: b.bay.id });
              if (!issues.includes(issue)) issues.push(issue);
            }
          }
        }
      }
      return issues;
    }

    function showIssues(issues, focus = false) {
      validation.hidden = !issues.length;
      validation.querySelector('ul').replaceChildren(...issues.map(issue => {
        const item = document.createElement('li');
        item.textContent = issue;
        return item;
      }));
      if (issues.length && focus) validation.focus();
    }

    function remember(before) {
      if (before === state) return;
      undo.push(before);
      if (undo.length > 40) undo.shift();
      redo.length = 0;
    }

    function replace(next) {
      const before = state;
      state = next;
      remember(before);
      refresh();
    }

    function restore(from, to) {
      if (!from.length) return;
      to.push(state);
      state = from.pop();
      selection.clear();
      trace = null;
      refresh();
    }

    const chosen = () => state.bays.filter(bay => selection.has(bay.key));
    const single = () => selection.size === 1 ? chosen()[0] : undefined;
    function select(ids) {
      selection = new Set(ids);
      trace = null;
      updateSidebar();
      draw();
    }

    function updateSidebar() {
      const selected = single();
      picker.value = selected ? String(selected.key) : '';
      picker.dispatchEvent(new Event('mypark:select-refresh'));
      properties.hidden = !selected;
      for (const input of fields) {
        if (document.activeElement !== input) input.value = selected?.[input.dataset.bayField] ?? '';
      }
      for (const action of ['duplicate', 'delete']) command(action).disabled = selection.size === 0;
      command('trace').disabled = !selected || !usable(selected);
      command('reset-corners').hidden = !selected?.polygon;
      command('cancel-trace').hidden = !trace;
      command('undo').disabled = !undo.length;
      command('redo').disabled = !redo.length;
    }

    const photoGuideVisible = () => Boolean(state.photo && showPhoto.checked);
    const canvasRatio = () => photoGuideVisible() ? state.photo.width / state.photo.height : 1.45;

    function fit() {
      if (!viewport.clientWidth) return;
      const ratio = canvasRatio();
      const photoFrame = photoGuideVisible();
      const fullscreen = document.fullscreenElement === board || board.hasAttribute('data-expanded');
      viewport.toggleAttribute('data-photo-frame', photoFrame);
      const limit = fullscreen
        ? Math.max(220, viewport.clientHeight) : Math.min(600, Math.max(310, window.innerHeight * .61));
      const availableWidth = fullscreen ? viewport.offsetWidth : board.clientWidth;
      const width = Math.round(Math.min(availableWidth - (photoFrame ? 0 : 18), limit * ratio) * zoom);
      viewport.style.maxWidth = photoFrame && !fullscreen && zoom <= 1 ? width + 'px' : '';
      canvas.style.width = width + 'px';
      canvas.style.height = Math.round(width / ratio) + 'px';
      find('[data-layout-zoom]').value = Math.round(zoom * 100) + '%';
      command('zoom-in').disabled = zoom >= 5;
      command('zoom-out').disabled = zoom <= .5;
    }

    function draw() {
      const ratio = canvasRatio();
      const showGuide = photoGuideVisible();
      const background = state.photo;
      canvas.toggleAttribute('data-photo-guide', showGuide);
      photo.toggleAttribute('hidden', !showGuide);
      if (showGuide) {
        for (const [key, value] of Object.entries({ href: background.url, x: background.x, y: background.y,
          width: size * background.scale / 100, height: size * background.scale / 100, opacity: background.opacity / 100 })) {
          if (photo.getAttribute(key) !== String(value)) photo.setAttribute(key, value);
        }
      } else photo.removeAttribute('href');
      canvas.toggleAttribute('data-unlocked', showGuide && !lockPhoto.checked);
      canvas.toggleAttribute('data-tracing', trace !== null);
      const bays = [];
      for (const bay of state.bays) {
        if (!usable(bay)) continue;
        const points = visualShape(bay);
        const [x, y] = average(points);
        const box = bounds(points);
        const group = svg('g', { 'data-key': bay.key, 'data-type': bay.type });
        if (selection.has(bay.key)) group.setAttribute('data-selected', '');
        const font = Math.max(6, Math.min(31, (box.right - box.left) * ratio / Math.max(2.8, bay.id.length * .72), (box.bottom - box.top) / 3));
        const label = (value, vertical, fontSize) => svg('text', {
          transform: 'translate(' + x + ' ' + vertical + ') scale(' + 1 / ratio + ' 1)',
          'font-size': fontSize,
        }, value);
        group.append(svg('title', {}, bay.id + ' · ' + (config.types[bay.type] ?? bay.type)), svg('polygon', { points: pointsData(points) }));
        if (showGuide && bay.type === 'oku' && font >= 12) group.append(label('♿︎', y - font, font * .65));
        group.append(label(bay.id, y, font));
        bays.push(group);
      }
      bayLayer.replaceChildren(...bays);
      const marks = [];
      for (const [axis, coordinate] of guides) {
        marks.push(svg('line', axis === 'x' ? { x1: coordinate, x2: coordinate, y1: 0, y2: size }
          : { x1: 0, x2: size, y1: coordinate, y2: coordinate }));
      }
      const selected = single();
      const unit = size / Math.max(1, canvas.clientWidth);
      function handle(name, [x, y], label) {
        const node = svg('circle', { 'data-handle': name, cx: x, cy: y, r: 5 * unit });
        node.append(svg('title', {}, text(label)));
        return node;
      }
      if (selected && usable(selected) && !trace) {
        const points = visualShape(selected);
        const box = bounds(points);
        const middle = (box.left + box.right) / 2;
        const rotateY = box.top - 22 * unit;
        marks.push(svg('line', { class: 'bay-editor-stem', x1: middle, x2: middle, y1: box.top, y2: rotateY }),
          handle('rotate', [middle, rotateY], 'Rotate bay'), handle('resize', points[2], 'Resize bay'));
      }
      if (trace?.points.length) {
        const points = trace.points;
        marks.push(svg('polyline', { points: pointsData(points) }));
        for (const [x, y] of points) marks.push(svg('circle', { cx: x, cy: y, r: 4 * unit }));
      }
      if (gesture?.kind === 'marquee' && gesture.end) {
        const box = bounds([gesture.start, gesture.end]);
        marks.push(svg('rect', { class: 'bay-editor-marquee', x: box.left, y: box.top,
          width: box.right - box.left, height: box.bottom - box.top }));
      }
      overlay.replaceChildren(...marks);
    }

    function queueDraw() {
      if (!frameRequest) frameRequest = requestAnimationFrame(() => { frameRequest = 0; draw(); });
    }

    function writeCsv() {
      const quote = value => /[",\s]/.test(String(value)) ? '"' + String(value).replace(/"/g, '""') + '"' : String(value);
      csv.value = [header, ...state.bays.map(bay => keys.map(key => quote(bay[key])).join(','))].join('\n');
    }

    function refresh() {
      selection = new Set(state.bays.filter(bay => selection.has(bay.key)).map(bay => bay.key));
      picker.replaceChildren(new Option(text('Select a bay'), ''), ...state.bays.map(bay => new Option(bay.id || '—', bay.key)));
      const types = Object.fromEntries(Object.keys(config.types).map(type => [type, 0]));
      for (const bay of state.bays) if (Object.hasOwn(types, bay.type)) types[bay.type]++;
      types.total = state.bays.length;
      for (const [type, count] of Object.entries(types)) find('[data-layout-count="' + type + '"]').textContent = count;
      const pending = state !== published;
      const badge = find('[data-layout-status]');
      badge.dataset.status = pending ? 'draft' : state.bays.length ? 'published' : 'new';
      badge.textContent = config.status[badge.dataset.status];
      find('[data-layout-photo-settings]').hidden = !state.photo;
      for (const input of root.querySelectorAll('[data-photo-field]')) {
        if (document.activeElement !== input) input.value = state.photo?.[input.dataset.photoField] ?? '';
      }
      writeCsv();
      form.elements.layout_points.value = JSON.stringify(outlineData());
      fit();
      updateSidebar();
      draw();
      if (attempted) showIssues(layoutIssues());
    }

    function coordinate(event) {
      const matrix = canvas.getScreenCTM();
      const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix.inverse());
      return [point.x, point.y];
    }

    function nearestAlignment(moving, stationary, axis, delta) {
      const sides = axis === 'x' ? ['left', 'right'] : ['top', 'bottom'];
      const edges = box => [box[sides[0]], box[sides[1]], (box[sides[0]] + box[sides[1]]) / 2];
      let best = null;
      const threshold = 6 * size / Math.max(1, axis === 'x' ? canvas.clientWidth : canvas.clientHeight);
      for (const box of stationary) {
        for (const edge of edges(box)) for (const start of edges(moving)) {
          const distance = edge - start - delta;
          if (Math.abs(distance) < (best ? Math.abs(best.distance) : threshold)) best = { distance, edge };
        }
      }
      if (best) guides.push([axis, best.edge]);
      return Math.round(best ? delta + best.distance : delta);
    }

    function moveBays(base, ids, dx, dy) {
      return base.map(bay => ids.has(bay.key) && usable(bay) ? changeBay(bay, { x: bay.x + dx, y: bay.y + dy }) : bay);
    }

    function saveCorners(points) {
      const bay = single();
      if (!bay || !usable(bay) || !convex(points) || !inCanvas(bounds(points))) {
        tell('Mark four corners in order around the bay without crossing the edges.');
        return false;
      }
      trace = null;
      replace({ ...state, bays: state.bays.map(item => item.key === bay.key ? { ...item, polygon: points } : item) });
      tell('Bay outline updated.');
      return true;
    }

    canvas.addEventListener('pointerdown', event => {
      if (event.button !== 0 || gesture) return;
      event.preventDefault();
      canvas.focus({ preventScroll: true });
      const start = coordinate(event);
      if (trace) {
        const point = start.map(value => clamp(Math.round(value), 0, size));
        const points = [...trace.points, point];
        if (points.length === 4) {
          if (!saveCorners(points)) draw();
        } else {
          trace.points = points;
          tell('{bay} · Corner {number} of 4', { bay: single().id, number: points.length + 1 });
          draw();
        }
        return;
      }
      const handle = event.target.closest('[data-handle]')?.dataset.handle;
      const key = Number(event.target.closest('[data-key]')?.dataset.key);
      const multi = event.shiftKey || event.ctrlKey || event.metaKey;
      let kind = 'marquee';
      if (handle && single()) kind = handle;
      else if (key) {
        if (multi && selection.has(key)) {
          select([...selection].filter(id => id !== key));
          return;
        }
        if (!selection.has(key)) select(multi ? [...selection, key] : [key]);
        kind = 'move';
      } else if (event.target === photo && !lockPhoto.checked) kind = 'photo';
      else if (!multi) select([]);
      const selected = state.bays.filter(bay => selection.has(bay.key) && usable(bay));
      gesture = { id: event.pointerId, kind, start, before: state, selected: single() };
      if (kind === 'move') {
        gesture.bounds = bounds(selected.flatMap(visualShape));
        gesture.limit = bounds(selected.flatMap(bay => [...shape(bay), [bay.x, bay.y], [bay.x + bay.width, bay.y + bay.depth], ...(bay.polygon ?? [])]));
        gesture.stationary = state.bays.filter(bay => !selection.has(bay.key) && usable(bay)).map(bay => bounds(visualShape(bay)));
      }
      canvas.setPointerCapture(event.pointerId);
    });

    canvas.addEventListener('pointermove', event => {
      if (gesture?.id !== event.pointerId) return;
      const { before, start, kind, selected } = gesture;
      const end = coordinate(event);
      const dx = end[0] - start[0];
      const dy = end[1] - start[1];
      if (!gesture.end && Math.hypot(dx * canvas.clientWidth / size, dy * canvas.clientHeight / size) < 2) return;
      gesture.end = end;
      guides = [];
      if (kind === 'move') {
        const box = gesture.limit;
        const moveX = clamp(nearestAlignment(gesture.bounds, gesture.stationary, 'x', dx), Math.ceil(-box.left - 1e-6), Math.floor(size - box.right + 1e-6));
        const moveY = clamp(nearestAlignment(gesture.bounds, gesture.stationary, 'y', dy), Math.ceil(-box.top - 1e-6), Math.floor(size - box.bottom + 1e-6));
        state = { ...before, bays: moveBays(before.bays, selection, moveX, moveY) };
      } else if (kind === 'photo') {
        state = { ...before, photo: { ...before.photo, x: clamp(Math.round(before.photo.x + dx), -size, size),
          y: clamp(Math.round(before.photo.y + dy), -size, size) } };
      } else if (kind === 'rotate' || kind === 'resize') {
        const [cx, cy] = average(visualShape(selected));
        const changes = {};
        if (kind === 'rotate') {
          const turn = (Math.atan2(end[1] - cy, end[0] - cx) - Math.atan2(start[1] - cy, start[0] - cx)) * 180 / Math.PI;
          changes.rotation = angle(selected.rotation + turn);
        } else {
          const origin = rotate(start[0] - cx, start[1] - cy, -selected.rotation);
          const cursor = rotate(end[0] - cx, end[1] - cy, -selected.rotation);
          changes.width = clamp(Math.round(selected.width * Math.abs(cursor[0] / (origin[0] || 1))), 4, size);
          changes.depth = clamp(Math.round(selected.depth * Math.abs(cursor[1] / (origin[1] || 1))), 4, size);
          changes.x = Math.round(selected.x + (selected.width - changes.width) / 2);
          changes.y = Math.round(selected.y + (selected.depth - changes.depth) / 2);
        }
        state = { ...before, bays: before.bays.map(bay => bay.key === selected.key ? changeBay(bay, changes) : bay) };
      }
      queueDraw();
    });

    function finishGesture(cancelled) {
      if (!gesture) return;
      const { kind, start, end, before } = gesture;
      gesture = null;
      guides = [];
      if (cancelled) state = before;
      else if (kind === 'marquee' && end) {
        const box = bounds([start, end]);
        for (const bay of state.bays.filter(usable)) {
          const area = bounds(visualShape(bay));
          if (area.left < box.right && area.right > box.left && area.top < box.bottom && area.bottom > box.top) selection.add(bay.key);
        }
      } else remember(before);
      refresh();
    }

    canvas.addEventListener('pointerup', () => finishGesture(false));
    canvas.addEventListener('pointercancel', () => finishGesture(true));
    canvas.addEventListener('lostpointercapture', () => finishGesture(true));

    function nextNumber(used) {
      let number = 1;
      while (used.has('A' + String(number).padStart(2, '0'))) number++;
      const id = 'A' + String(number).padStart(2, '0');
      used.add(id);
      return id;
    }

    function addBays(duplicate) {
      const selected = duplicate ? chosen() : [];
      if (state.bays.length + (duplicate ? selected.length : 1) > config.limit) {
        tell('The layout has too many parking bays.');
        return;
      }
      const used = new Set(state.bays.map(bay => bay.id));
      const taken = state.bays.filter(usable).map(visualShape);
      const newBay = { key: ++nextKey, id: '', row: 'A', type: config.zone, x: 20, y: 20, width: 65, depth: 100, rotation: 0 };
      const copies = duplicate ? selected.map(bay => {
        let moved = { ...bay };
        if (usable(bay)) {
          const box = bounds([...shape(bay), ...(bay.polygon ?? [])]);
          const x = box.right < size - bayOffset ? bayOffset : -bayOffset;
          const y = box.bottom < size - bayOffset ? bayOffset : -bayOffset;
          moved = changeBay(bay, { x: bay.x + x, y: bay.y + y });
        }
        return { ...moved, key: ++nextKey, id: nextNumber(used) };
      }) : [{ ...newBay, id: nextNumber(used) }];
      if (!duplicate) {
        const bay = copies[0];
        outer: for (let y = bayOffset; y + bay.depth <= size; y += 120) {
          for (let x = bayOffset; x + bay.width <= size; x += 80) {
            const points = shape({ ...bay, x, y });
            if (taken.every(other => !overlaps(points, other))) { Object.assign(bay, {x, y}); break outer; }
          }
        }
      }
      selection = new Set(copies.map(bay => bay.key));
      trace = null;
      replace({ ...state, bays: [...state.bays, ...copies] });
    }

    function openGenerator() {
      const count = Math.max(1, config.capacity ?? 1);
      const suggested = Math.ceil(Math.sqrt(count * 1.5));
      let columns = suggested;
      while (count % columns !== 0 && columns > suggested / 2) columns--;
      if (count % columns !== 0 || (columns === 1 && count > 4)) columns = suggested;
      const rows = Math.ceil(count / columns);
      const gapX = Math.min(20, Math.floor(180 / columns));
      const gapY = Math.min(40, Math.floor(180 / rows));
      const values = { rows, columns, start: 1, prefix: 'A', oku: config.oku, type: config.zone,
        width: Math.min(135, Math.max(1, Math.floor(920 / columns) - gapX)),
        depth: Math.min(190, Math.max(1, Math.floor(920 / rows) - gapY)), gapX, gapY };
      for (const [key, value] of Object.entries(values)) generateForm.elements.namedItem(key).value = value;
      find('[data-generate-error]').hidden = true;
      generator.showModal();
    }

    generateForm.addEventListener('submit', event => {
      event.preventDefault();
      const value = new FormData(generateForm);
      const [rows, columns, width, depth, gapX, gapY, start, oku] =
        ['rows','columns','width','depth','gapX','gapY','start','oku'].map(key => Number(value.get(key)));
      const type = value.get('type');
      const prefix = value.get('prefix').trim().toUpperCase();
      const total = rows * columns;
      const spanX = columns * width + (columns - 1) * gapX;
      const spanY = rows * depth + (rows - 1) * gapY;
      const error = find('[data-generate-error]');
      const issue = total > config.limit ? 'The layout has too many parking bays.'
        : oku > total ? 'The OKU bay count cannot exceed the number of generated bays.'
        : spanX > size || spanY > size ? 'This grid does not fit. Reduce the rows, sizes or spacing.' : '';
      if (issue) { error.hidden = false; error.textContent = text(issue); return; }
      const startX = Math.floor((size - spanX) / 2);
      const startY = Math.floor((size - spanY) / 2);
      const bays = Array.from({ length: total }, (_, index) => ({
        key: ++nextKey, id: prefix + String(start + index).padStart(2, '0'), row: String(Math.floor(index / columns) + 1),
        type: index >= total - oku ? 'oku' : type, x: startX + (index % columns) * (width + gapX),
        y: startY + Math.floor(index / columns) * (depth + gapY), width, depth, rotation: 0,
      }));
      trace = null;
      selection.clear();
      replace({ ...state, bays });
      generator.close();
      tell('Generated {count} parking bays.', { count: bays.length });
    });

    function editField(input, current) {
      const key = input.dataset.bayField;
      const value = input.type === 'number' ? input.value === '' ? '' : input.valueAsNumber
        : key === 'id' ? input.value.toUpperCase() : input.value;
      const bay = changeBay(current, { [key]: value });
      state = { ...state, bays: state.bays.map(item => item.key === bay.key ? bay : item) };
      draw();
    }

    for (const input of fields) {
      input.addEventListener('input', () => {
        if (!single()) return;
        pendingEdit ??= state;
        const base = pendingEdit.bays.find(bay => bay.key === single().key);
        editField(input, base);
      });
      input.addEventListener('change', () => {
        if (!pendingEdit) return;
        remember(pendingEdit);
        pendingEdit = null;
        refresh();
      });
    }
    picker.addEventListener('change', () => select(picker.value ? [Number(picker.value)] : []));
    showPhoto.addEventListener('change', () => zoomTo(zoom));
    lockPhoto.addEventListener('change', draw);
    for (const input of root.querySelectorAll('[data-photo-field]')) {
      input.addEventListener('input', () => {
        if (!state.photo) return;
        pendingEdit ??= state;
        state = { ...state, photo: { ...state.photo, [input.dataset.photoField]: input.valueAsNumber } };
        draw();
      });
      input.addEventListener('change', () => {
        if (pendingEdit) remember(pendingEdit);
        pendingEdit = null;
        refresh();
      });
    }

    upload.addEventListener('change', async () => {
      const file = upload.files[0];
      upload.value = '';
      if (!file) return;
      const request = ++fileRequest;
      photoPending = true;
      showPhotoError();
      tell();
      let url;
      try {
        const type = await photoType(file);
        if (request !== fileRequest) return;
        if (!type) {
          showPhotoError('Use a valid JPG, PNG or WebP image.');
          return;
        }
        if (file.size > (type === 'image/png' ? config.pngLimit : config.photoLimit)) {
          showPhotoError('Use a PNG up to 8 MB or a JPG or WebP up to 2 MB.');
          return;
        }
        const photoFile = type === file.type ? file : new File([file], file.name, { type, lastModified: file.lastModified });
        url = URL.createObjectURL(photoFile);
        const image = new Image();
        image.src = url;
        await image.decode();
        if (request !== fileRequest) return;
        if (image.naturalWidth * image.naturalHeight > config.photoMaxPixels) {
          showPhotoError('Photo resolution must be 32 megapixels or less.');
          return;
        }
        replacementRequired = false;
        photoFiles.set(url, photoFile);
        showPhoto.checked = true;
        lockPhoto.checked = true;
        replace({ ...state, photo: { ...frame, source: 'upload', url, width: image.naturalWidth, height: image.naturalHeight } });
        find('[data-layout-photo-settings]').open = true;
        tell('Photo added to the layout.');
      } catch {
        if (request === fileRequest) showPhotoError('Use a valid JPG, PNG or WebP image.');
      } finally {
        if (url && !photoFiles.has(url)) URL.revokeObjectURL(url);
        if (request === fileRequest) photoPending = false;
      }
    });

    function toggleFullscreen() {
      if (document.fullscreenElement === board) document.exitFullscreen();
      else if (board.hasAttribute('data-expanded')) board.removeAttribute('data-expanded');
      else if (board.requestFullscreen) board.requestFullscreen().catch(() => { board.setAttribute('data-expanded', ''); updateFullscreen(); });
      else board.setAttribute('data-expanded', '');
      requestAnimationFrame(updateFullscreen);
    }

    function updateFullscreen() {
      command('fullscreen').setAttribute('aria-pressed', String(document.fullscreenElement === board || board.hasAttribute('data-expanded')));
      fit();
      draw();
    }

    const roundedShape = bay => shape(bay).map(point => point.map(Math.round));

    function preview() {
      const issues = layoutIssues(false);
      if (issues.length) { attempted = true; showIssues(issues, true); return; }
      driver.showModal();
      const bays = state.bays.map(bay => ({ ...bay, status: 'available' }));
      driver.querySelector('[data-parking-space-map]').dispatchEvent(new CustomEvent('mypark:layout-preview', {
        detail: { bays },
      }));
    }

    const commands = {
      add: () => addBays(false),
      generate: openGenerator,
      upload: () => upload.click(),
      duplicate: () => addBays(true),
      delete: () => {
        trace = null;
        replace({ ...state, bays: state.bays.filter(bay => !selection.has(bay.key)) });
      },
      undo: () => restore(undo, redo),
      redo: () => restore(redo, undo),
      'zoom-in': () => zoomTo(zoom + .25),
      'zoom-out': () => zoomTo(zoom - .25),
      fit: () => { zoomTo(1); viewport.scrollTo(0, 0); },
      fullscreen: toggleFullscreen,
      trace: () => {
        if (!single() || !usable(single())) return;
        trace = { points: [] };
        tell('{bay} · Corner {number} of 4', { bay: single().id, number: 1 });
        updateSidebar();
        canvas.focus({ preventScroll: true });
        zoomTo(zoom);
      },
      'cancel-trace': () => { trace = null; tell(); updateSidebar(); draw(); },
      'reset-corners': () => {
        const selected = single();
        if (!selected?.polygon) return;
        const bay = { ...selected };
        delete bay.polygon;
        trace = null;
        replace({ ...state, bays: state.bays.map(item => item.key === bay.key ? bay : item) });
      },
      'remove-photo': () => {
        replacementRequired = false;
        replace({ ...state, photo: null });
      },
      reset: () => {
        needsLayoutReset = false;
        replacementRequired = false;
        selection.clear();
        trace = null;
        replace(published);
        tell('Published layout restored in the editor.');
      },
      preview,
    };

    function zoomTo(value) {
      zoom = clamp(value, .5, 5);
      fit();
      draw();
    }

    root.addEventListener('click', event => {
      const button = event.target.closest('[data-layout-command]');
      if (button) commands[button.dataset.layoutCommand]();
      if (event.target.closest('[data-layout-close]')) generator.close();
    });
    canvas.addEventListener('keydown', event => {
      if (event.key === 'Escape') { commands['cancel-trace'](); board.removeAttribute('data-expanded'); updateFullscreen(); return; }
      if ((event.ctrlKey || event.metaKey) && ['z','y','a','d'].includes(event.key.toLowerCase())) {
        event.preventDefault();
        const key = event.key.toLowerCase();
        if (key === 'a') select(state.bays.map(bay => bay.key));
        else if (key === 'd') { if (selection.size) commands.duplicate(); }
        else if (key === 'y' || event.shiftKey) commands.redo();
        else commands.undo();
        return;
      }
      if (event.key === 'Delete' && selection.size) { event.preventDefault(); commands.delete(); return; }
      const directions = { ArrowUp: [0,-1], ArrowDown: [0,1], ArrowLeft: [-1,0], ArrowRight: [1,0] };
      if (selection.size && directions[event.key]) {
        event.preventDefault();
        const [x, y] = directions[event.key];
        const bays = moveBays(state.bays, selection, x, y);
        if (bays.filter(bay => selection.has(bay.key) && usable(bay)).every(bay => inCanvas(bounds(shape(bay))) &&
            (!bay.polygon || inCanvas(bounds(bay.polygon))))) replace({ ...state, bays });
      }
    });
    document.addEventListener('fullscreenchange', updateFullscreen, { signal });
    if ('ResizeObserver' in window) {
      const observer = new ResizeObserver(() => { fit(); queueDraw(); });
      observer.observe(viewport);
      signal.addEventListener('abort', () => observer.disconnect(), { once: true });
    }
    const map = root.closest('[data-parking-space-map]');
    const toggleEditor = map?.querySelector('[data-toggle-layout-editor]');
    if (toggleEditor) {
      const liveContent = map.querySelector('[data-layout-live-content]');
      const liveHeading = map.querySelector('[data-layout-live-heading]');
      toggleEditor.addEventListener('click', () => {
        const editing = root.hidden;
        root.hidden = !editing;
        liveContent.hidden = liveHeading.hidden = editing;
        map.toggleAttribute('data-editing-layout', editing);
        toggleEditor.setAttribute('aria-expanded', String(editing));
        toggleEditor.textContent = editing ? toggleEditor.dataset.mapLabel : toggleEditor.dataset.editLabel;
        if (editing) { fit(); draw(); }
      });
    }

    form.addEventListener('submit', event => {
      if (submitted) { event.preventDefault(); return; }
      const publishing = event.submitter?.value !== 'save_layout_draft';
      const issues = publishing ? layoutIssues() : [];
      if (state.revision !== config.revision) issues.unshift(text('The published layout changed. Reset from the published layout before saving.'));
      if (needsLayoutReset) issues.unshift(text('The saved layout could not be loaded. Reset changes before saving.'));
      if (photoPending) issues.push(text('Wait for the parking layout photo to finish loading.'));
      if (replacementRequired) issues.push(text('Choose the replacement photo again before saving the layout.'));
      if (trace) issues.push(text('Finish or cancel tracing before saving the layout.'));
      if (issues.length) {
        event.preventDefault();
        attempted = publishing;
        showIssues(issues, true);
        return;
      }
      const points = outlineData(!publishing);
      writeCsv();
      if (publishing && state.photo) {
        for (const bay of state.bays) points[bay.id] ??= roundedShape(bay);
      }
      form.elements.layout_points.value = JSON.stringify(points);
      const { source, x, y, scale, opacity } = state.photo ?? {source: 'none'};
      form.elements.layout_background.value = JSON.stringify({ source, x, y, scale, opacity });
      form.elements.layout_background.disabled = false;
      form.elements.revision.value = state.revision;
      submitted = !root.closest('[data-page-enhanced]');
    });
    form.addEventListener('formdata', event => {
      if (state.photo?.source === 'upload') event.formData.set('layout_photo', photoFiles.get(state.photo.url));
      else event.formData.delete('layout_photo');
    });
    window.addEventListener('pageshow', () => { submitted = false; }, { signal });
    root.closest('[data-ajax-page]')?.addEventListener('mypark:page-replacing', () => {
      lifecycle.abort();
      fileRequest++;
      cancelAnimationFrame(frameRequest);
      for (const url of photoFiles.keys()) URL.revokeObjectURL(url);
    }, { once: true });

    editor.hidden = find('[data-layout-footer]').hidden = false;
    showPhoto.checked = Boolean(state.photo?.uploaded);
    if (state.revision !== config.revision) tell('The published layout changed. Reset from the published layout before saving.');
    refresh();
  }

  mount(document.getElementById('manage-layout'));
  document.addEventListener('mypark:page-updated', event => mount(event.detail.root.querySelector('#manage-layout')));
})();
