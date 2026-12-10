/* Staff tables request filtered and sorted pages from PHP. */
(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);

  const body = document.body;
  if (!body.classList.contains('staff-portal')) return;
  const el = (tag, cls, text) => {
    const item = document.createElement(tag);
    if (cls) item.className = cls;
    if (text != null) item.textContent = text;
    return item;
  };
  function button(text, action, secondary = true) {
    const item = el('button', 'staff-button' + (secondary ? ' staff-secondary' : ''), text);
    item.type = 'button'; item.addEventListener('click', action); return item;
  }
  const sidebar = document.getElementById('staff-sidebar');
  const menu = document.querySelector('.staff-menu-toggle');
  const closeMenu = sidebar.querySelector('.staff-sidebar-close');
  const backdrop = document.getElementById('staff-backdrop');
  const mobile = window.matchMedia('(max-width: 900px)');
  const menuIsOpen = () => body.classList.contains('staff-menu-open');
  let desktopMenuOpen = true;

  function setMenu(open, { moveFocus = false } = {}) {
    const focusWasInside = sidebar.contains(document.activeElement);
    body.classList.toggle('staff-menu-open', open);
    const label = translate(mobile.matches ? 'Menu' : (open ? 'Hide sidebar' : 'Show sidebar'));
    menu.setAttribute('aria-expanded', String(open));
    menu.setAttribute('aria-label', label);
    menu.title = label;
    sidebar.inert = !open;
    backdrop.hidden = !mobile.matches || !open;
    if (!mobile.matches) desktopMenuOpen = open;
    if (open && mobile.matches) closeMenu.focus();
    else if (open && moveFocus) (sidebar.querySelector('[aria-current="page"]') ?? sidebar.querySelector('.staff-brand')).focus();
    else if (!open && (moveFocus || focusWasInside)) menu.focus();
  }

  menu.addEventListener('click', event => setMenu(!menuIsOpen(), { moveFocus: event.detail === 0 }));
  closeMenu.addEventListener('click', () => setMenu(false, { moveFocus: true }));
  backdrop.addEventListener('click', () => setMenu(false, { moveFocus: true }));
  document.addEventListener('keydown', event => {
    if (event.defaultPrevented || !menuIsOpen() || document.querySelector('dialog[open]')) return;
    if (event.key === 'Escape') { event.preventDefault(); setMenu(false, { moveFocus: true }); }
    if (event.key === 'Tab' && mobile.matches) {
      const focusable = [...sidebar.querySelectorAll('a[href], button:not([disabled]), select:not([disabled]), summary')]
        .filter(control => control.getClientRects().length > 0);
      const first = focusable[0], last = focusable.at(-1);
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
  const restoreMenu = () => setMenu(!mobile.matches && desktopMenuOpen);
  mobile.addEventListener('change', restoreMenu);
  body.classList.add('staff-menu-ready');
  restoreMenu();

  const leaveForm = document.querySelector('.staff-leave-form');
  if (leaveForm) {
    const reason = leaveForm.elements.namedItem('reason');
    const feedback = document.getElementById('leave-reason-error');
    const submit = leaveForm.querySelector('button[type="submit"]');

    function validateReason(showError) {
      const value = reason.value.trim();
      let error = '';
      if (!value) error = translate('Please enter a reason for your leave request.');
      else if (Array.from(value).length > reason.maxLength) error = translate('Enter a leave reason of 500 characters or fewer.');

      reason.setCustomValidity(error);
      submit.disabled = error !== '';
      const message = showError ? error : '';
      reason.setAttribute('aria-invalid', String(message !== ''));
      if (feedback.textContent !== message) feedback.textContent = message;
    }

    reason.addEventListener('input', () => validateReason(true));
    reason.addEventListener('blur', () => validateReason(true));
    reason.addEventListener('invalid', event => {
      event.preventDefault();
      validateReason(true);
    });
    validateReason(reason.getAttribute('aria-invalid') === 'true');
  }

  const bootstrap = document.getElementById('staff-data');
  if (!bootstrap) return;
  let data = JSON.parse(bootstrap.textContent);
  const { create: tableRequest, pageLabel, setSearchLoading } = window.MyParkTableRequest;
  const { page, fineMinCents, fineMaxCents, plateMaxLength } = document.getElementById('staff-app').dataset;
  const money = cents => 'RM ' + (Number(cents) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const dateFormat = new Intl.DateTimeFormat(document.documentElement.lang, { timeZone: 'Asia/Kuala_Lumpur', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });
  const dateText = value => { const date = new Date(value); return Number.isNaN(date.getTime()) ? '—' : dateFormat.format(date); };
  const plateKey = value => value.toUpperCase().replace(/[^A-Z0-9]/g, '');
  const tables = [];
  const dialog = document.getElementById('staff-dialog');
  const dialogBody = document.getElementById('staff-dialog-body');
  const closeDialog = document.getElementById('staff-dialog-close');
  let origin, submitting = false;
  closeDialog.addEventListener('click', () => { if (!submitting) dialog.close(); });
  dialog.addEventListener('cancel', event => { if (submitting) event.preventDefault(); });
  dialog.addEventListener('close', () => {
    if (origin?.isConnected) origin.focus();
    else (document.getElementById('staff-new') || document.getElementById('staff-page-title')).focus();
  });
  function openDialog(title, trigger, confirmation = false) {
    origin = trigger || document.activeElement;
    dialog.classList.toggle('confirmation-dialog', confirmation);
    dialog.removeAttribute('data-destructive');
    document.getElementById('staff-dialog-title').textContent = translate(title);
    dialogBody.replaceChildren(); dialog.showModal(); closeDialog.focus();
  }
  function badge(status, kind = 'fine') {
    const label = statuses(kind)[status] || status;
    return el('span', 'staff-badge staff-badge--' + status, translate(label));
  }
  async function readResponse(response) {
    let result;
    try { result = await response.json(); }
    catch (error) {
      if (error.name === 'AbortError') throw error;
      throw new Error(translate('Unexpected server response. Refresh the page or sign in again.'));
    }
    if (!response.ok) {
      const error = new Error(result.error || 'Unable to complete this request.');
      error.fields = result.fields || {}; throw error;
    }
    return result;
  }
  function applyData(next) {
    if (!next || !Array.isArray(next.locations) || !next.summary || !Number.isInteger(next.revision)) throw new Error(translate('Incomplete response. Existing records have been kept.'));
    if (next.revision < data.revision) return;
    data = next;
    tables.forEach(table => table.load());
  }

  const fineColumns = [
        ['code', translate('Compound ID')], ['plate', translate('Vehicle Plate')], ['violation', translate('Violation Type')], ['occurred_ts', translate('Date')],
    ['amount_cents', translate('Amount (RM)'), true], ['status', translate('Status')], ['actions', translate('Actions')]
  ];
  const maintenanceColumns = [['code', translate('Record ID')], ['title', translate('Issue')], ['location', translate('Location')], ['priority', translate('Priority')], ['assignee_name', translate('Assigned to')], ['status', translate('Status')], ['updated_at', translate('Updated')], ['actions', translate('Actions')]];
  const parkingColumns = [['id', translate('Booking ID')], ['plate', translate('Vehicle Plate')], ['location', translate('Location')],
    ['hours', translate('Hours'), true], ['created_at', translate('Created')], ['status', translate('Status')]];
  const tabs = {
    fines: { kind: 'fine', label: 'Compound records', columns: fineColumns, sort: 'occurred_ts', empty: 'No compound records yet.' },
    maintenance: { kind: 'maintenance', label: 'Maintenance records', columns: maintenanceColumns, sort: 'priority', empty: 'No maintenance records yet.' },
    'vehicle-fines': { kind: 'fine', label: 'Related compounds', columns: fineColumns, sort: 'occurred_ts', empty: 'No compound records found for this vehicle.' },
    'vehicle-bookings': { kind: 'booking', label: 'Parking records', columns: parkingColumns, sort: 'created_at', empty: 'No parking records found for this vehicle.' }
  };
  function statuses(kind) {
    if (kind === 'fine') return data.fine_statuses;
    if (kind === 'maintenance') return data.maintenance_statuses;
    return { active: 'Active', completed: 'Completed', cancelled: 'Cancelled' };
  }
  function displayValue(record, key, kind) {
    if (key === 'amount_cents') return money(record.amount_cents);
    if (key === 'occurred_ts') return dateText(record.occurred_ts * 1000);
    if (kind === 'booking' && key === 'id') return '#' + record.id;
    if (kind === 'booking' && key === 'created_at') return record.created_at || '—';
    if (key === 'updated_at' || key === 'created_at') return dateText(record[key]);
    if (key === 'status') return translate(statuses(kind)[record.status] || record.status);
    if (key === 'category') return translate(data.maintenance_categories[record.category] || 'Other issue');
    if (key === 'priority') return translate(data.maintenance_priorities[record.priority] || 'Routine');
    if (key === 'assignee_name') return record.assignee_name || translate('Unassigned');
    if (kind === 'maintenance' && key === 'title' && record.title === data.maintenance_categories[record.category]) return translate(record.title);
    return record[key] ?? '—';
  }
  function rowActions(record, kind) {
    const group = el('div', 'staff-row-actions');
    const view = button(translate('View'), () => viewRecord(record, kind, view)); group.append(view);
    if (kind === 'fine' || !record.can_update_progress) return group;
    const edit = button(translate(record.can_manage ? 'Edit' : 'Update progress'), () => editRecord(kind, record, edit));
    group.append(edit);
    if (!record.can_manage) return group;
    const remove = button(translate('Delete'), () => confirmRecord('maintenance_delete', record, remove));
    remove.classList.add('staff-danger');
    group.append(remove);
    return group;
  }
  function createTable(records, { columns, kind, label }, emptyText) {
    const scroll = el('div', 'staff-table-scroll'); scroll.tabIndex = 0; scroll.setAttribute('role', 'region'); scroll.setAttribute('aria-label', translate(label));
    const table = el('table', 'staff-table'); const head = el('thead'), header = el('tr'), tbody = el('tbody');
    columns.forEach(([key, label, number]) => { const th = el('th', number ? 'staff-number' : '', label); th.scope = 'col'; th.dataset.column = key; header.append(th); }); head.append(header);
    records.forEach(record => {
      const tr = el('tr'); tr.dataset.id = record.id;
      columns.forEach(([key, , number]) => {
        const td = el('td', number ? 'staff-number' : ''); td.dataset.column = key;
        if (key === 'actions') td.append(rowActions(record, kind));
        else if (key === 'status') td.append(badge(record.status, kind));
        else if (key === 'priority') td.append(el('span', 'staff-badge staff-priority--' + record.priority, displayValue(record, key, kind)));
        else { const value = displayValue(record, key, kind); const text = el('span', 'staff-cell-text', value); text.title = String(value); td.append(text); }
        if (kind === 'maintenance' && key === 'updated_at' && record.progress_note) {
          const progress = el('span', 'staff-cell-text staff-maintenance-progress', record.progress_note);
          progress.title = record.progress_note;
          td.append(progress);
        }
        tr.append(td);
      }); tbody.append(tr);
    });
    if (!records.length) { const tr = el('tr'), td = el('td', 'staff-empty', emptyText); td.colSpan = columns.length; tr.append(td); tbody.append(tr); }
    table.append(head, tbody); scroll.append(table); return scroll;
  }

  class RecordTable {
    constructor(host, key, plate = '', query = '') {
      this.key = key; this.config = tabs[key]; this.plate = plate;
      const { kind, sort, label: title } = this.config;
      this.state = { q: query, status: key === 'vehicle-fines' ? 'unpaid' : '', sort, dir: 'desc', page: 1, size: 10 };
      this.request = tableRequest();
      const tools = el('div', 'staff-table-tools');
      const searchLabel = { fine: 'Search Compound ID or Vehicle Plate', maintenance: 'Search ID, issue, location or assignee',
        booking: 'Search parking records' }[kind];
      this.search = el('input'); this.search.type = 'search'; this.search.value = this.state.q; this.search.placeholder = translate(searchLabel);
      this.search.setAttribute('aria-label', this.search.placeholder);
      this.search.addEventListener('input', () => {
        this.state.q = this.search.value;
        this.request.cancel(); this.loadingState(false);
        setSearchLoading(this.search, true);
        clearTimeout(this.timer); this.timer = setTimeout(() => this.resetPage(), 300);
      });
      this.status = el('select'); this.status.setAttribute('aria-label', translate('Filter by status')); this.status.add(new Option(translate('All statuses'), ''));
      Object.entries(statuses(kind)).forEach(([value, label]) => this.status.add(new Option(translate(label), value)));
      this.status.value = this.state.status;
      this.status.addEventListener('change', () => { this.state.status = this.status.value; this.resetPage(true); });
      let maintenanceFocus;
      const clear = button(translate('Clear filters'), () => {
        if (maintenanceFocus) maintenanceFocus.value = this.state.focus = '';
        this.state.q = this.state.status = this.search.value = this.status.value = '';
        this.resetPage(true); this.search.focus();
      });
      const searchField = el('div', 'table-search-field staff-table-search');
      searchField.append(this.search);
      tools.append(searchField, this.status);
      if (kind === 'maintenance') {
        const focus = maintenanceFocus = el('select');
        focus.setAttribute('aria-label', translate('Maintenance follow-up'));
        [['', 'All maintenance records'], ['urgent', 'Urgent open issues'], ['unassigned', 'Unassigned open issues']]
          .forEach(([value,label]) => focus.add(new Option(translate(label), value)));
        const requested = new URLSearchParams(location.search).get('focus');
        focus.value = ['urgent', 'unassigned'].includes(requested) ? requested : '';
        this.state.focus = focus.value;
        focus.addEventListener('change', () => { this.state.focus = focus.value; this.resetPage(true); });
        tools.append(focus);
      }
      this.output = el('div');
      this.loading = el('p', 'staff-request-status table-filter-status'); this.loading.setAttribute('role', 'status'); this.loading.hidden = true;
      tools.append(clear, this.loading);
      this.error = el('div', 'staff-error-banner'); this.error.hidden = true; this.error.setAttribute('role', 'alert');
      const footer = el('div', 'table-footer staff-table-footer'); this.count = el('span', 'staff-muted'); this.count.setAttribute('role', 'status');
      const label = el('label', 'table-page-size', translate('Rows per page')), select = el('select');
      [10, 25, 50].forEach(n => select.add(new Option(String(n), String(n)))); select.addEventListener('change', () => { this.state.size = Number(select.value); this.resetPage(); }); label.append(select);
      this.pages = el('nav', 'pagination'); this.pages.setAttribute('aria-label', translate(title) + ' · ' + translate('Pagination'));
      footer.append(this.count, this.pages, label); host.append(tools, this.error, this.output, footer);
      this.load();
    }
    resetPage(filtering = false) {
      this.state.page = 1;
      this.load(undefined, filtering);
    }
    cancel() {
      clearTimeout(this.timer);
      this.request.cancel();
      this.loadingState(false);
    }
    loadingState(busy, filtering = false) {
      clearTimeout(this.loadingTimer);
      if (!busy) setSearchLoading(this.search, false);
      this.output.setAttribute('aria-busy', String(busy));

      // Keep the GIF visible for fast filters without waiting to render results.
      if (busy && filtering) this.filterVisibleUntil = performance.now() + 400;
      if (!busy && filtering && this.error.hidden) {
        const remaining = this.filterVisibleUntil - performance.now();
        if (remaining > 0) {
          this.loadingTimer = setTimeout(() => this.loadingState(false), remaining);
          return;
        }
      }

      this.loading.toggleAttribute('data-filtering', busy && filtering);
      this.loading.hidden = !busy;
      this.loading.textContent = busy ? translate('Refreshing records…') : '';
    }
    load(focus, filtering = false) {
      clearTimeout(this.timer);
      this.error.hidden = true;
      const { page: rowPage, ...state } = this.state;
      if (filtering || !state.q.trim()) setSearchLoading(this.search, false);
      const params = new URLSearchParams({ page, table: this.key, ...state, row_page: rowPage });
      if (this.plate) params.set('plate', this.plate);
      this.request.run(async signal => {
        const response = await fetch('api/staff.php?' + params, { credentials: 'same-origin', cache: 'no-store', signal });
        const result = await readResponse(response);
        if (!Array.isArray(result.table?.rows)) throw new Error(translate('The table could not be updated.'));
        return result.table;
      }, paged => {
        const restore = this.output.contains(document.activeElement) || this.pages.contains(document.activeElement);
        const slideRows = focus === 'page' && this.paged?.page !== paged.page;
        this.paged = paged;
        this.state.page = paged.page;
        this.render(paged, state, slideRows);
        if (restore && focus) {
          const target = focus === 'page' ? this.pages.querySelector('[aria-current="page"]')
            : this.output.querySelector('th[data-column="' + focus + '"] button');
          (target ?? this.search).focus();
        }
      }, failure => {
        this.error.replaceChildren(el('span', '', translate(failure.message)), button(translate('Retry'), () => this.load(focus, filtering)));
        this.error.hidden = false;
      }, busy => this.loadingState(busy, filtering));
    }
    render(paged, appliedState, slideRows) {
      const state = this.state;
      const empty = translate(paged.unfiltered ? 'No matching records' : this.config.empty);
      const rendered = createTable(paged.rows, this.config, empty);
      if (slideRows) rendered.querySelector('tbody').classList.add('ajax-table-rows-slide-in');
      this.config.columns.forEach(([key, label]) => {
        if (key === 'actions') return;
        const th = rendered.querySelector('th[data-column="' + key + '"]');
        if (appliedState.sort === key) th.setAttribute('aria-sort', appliedState.dir === 'asc' ? 'ascending' : 'descending');
        const nextDirection = state.sort === key && state.dir === 'asc' ? translate('descending') : translate('ascending');
        const sort = button('', () => {
          state.dir = state.sort === key && state.dir === 'asc' ? 'desc' : 'asc';
          state.sort = key; state.page = 1; this.load(key);
        }); sort.className = 'staff-sort';
        sort.setAttribute('aria-label', translate('Sort by {label}, {direction}', { label, direction: nextDirection }));
        const arrow = el('span', 'staff-sort-mark'); arrow.setAttribute('aria-hidden', 'true');
        // Fixed geometry keeps both arrows in place when the direction changes.
        arrow.innerHTML = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path class="staff-sort-up" d="m4 6 4-4 4 4"/><path class="staff-sort-down" d="m4 10 4 4 4-4"/></svg>';
        sort.append(el('span', 'staff-sort-label', label), arrow); th.replaceChildren(sort);
      });
      this.output.replaceChildren(rendered); this.count.textContent = pageLabel(paged);
      const count = document.getElementById('staff-record-count');
      if (count) count.textContent = translate('{count} records', { count: paged.unfiltered });
      window.MyParkTableData.renderPager(this.pages, paged, number => {
        state.page = number;
        this.load('page');
      });
    }
  }

  function formBase(action, record) {
    const form = el('form', 'staff-record-form'); form.noValidate = true;
    const message = el('p', 'staff-form-error'); message.hidden = true; message.setAttribute('role', 'alert'); message.tabIndex = -1;
    const fields = el('fieldset'); fields.className = 'staff-form-fields'; form.append(message, fields);
    const hidden = (name, value) => { const input = el('input'); input.type = 'hidden'; input.name = name; input.value = value; fields.append(input); };
    hidden('action', action);
    if (record) { hidden('id', record.id); hidden('version', record.version); }
    else hidden('request_id', [...crypto.getRandomValues(new Uint8Array(16))].map(n => n.toString(16).padStart(2, '0')).join(''));
    form.addEventListener('submit', event => submitForm(event, form));
    dialogBody.append(form); return { form, fields, message };
  }
  function field(container, name, labelText, options = {}) {
    const group = el('div', 'staff-field'); const label = el('label', '', labelText); label.htmlFor = 'staff-field-' + name;
    const input = el(options.tag || 'input'); input.id = label.htmlFor; input.name = name;
    if (options.tag === 'select') (options.options || []).forEach(([value, text]) => input.add(new Option(name === 'lot_id' && value !== '' ? text : translate(text), String(value))));
    else if (!options.tag) input.type = options.type || 'text';
    input.required = options.required !== false;
    ['maxLength', 'min', 'max', 'step', 'placeholder'].forEach(key => { if (options[key] != null) input[key] = options[key]; });
    input.value = options.value ?? '';
    const error = el('p', 'staff-field-error'); error.id = input.id + '-error'; error.hidden = true;
    input.setAttribute('aria-describedby', error.id); input.setAttribute('aria-invalid', 'false');
    input.addEventListener('input', () => { if (input.getAttribute('aria-invalid') === 'true') setFieldError(input, fieldValidationMessage(input)); });
    group.append(label, input, error); container.append(group); return input;
  }
  function fineAmountField(container, cents = null) {
    const value = cents === null ? '' : (cents / 100).toFixed(2);
    const input = field(container, 'amount', translate('Amount (RM)'), {
      type: 'number', min: Number(fineMinCents) / 100, max: Number(fineMaxCents) / 100, step: '0.01', value,
    });
    input.defaultValue = value;
    return input;
  }
  function fieldValidationMessage(input) {
    const { validity } = input;
    if (input.name === 'amount') {
      if (validity.badInput) return translate('Enter an amount with up to two decimal places');
      if (validity.valueMissing) return translate('Enter a compound amount');
      const isDecimal = /^\d{1,5}(?:\.\d{1,2})?$/.test(input.value);
      if (isDecimal && input.defaultValue !== '' && input.valueAsNumber === Number(input.defaultValue)) return '';
      if (validity.rangeUnderflow) return translate('Minimum compound amount is {amount}', { amount: money(fineMinCents) });
      if (validity.rangeOverflow) return translate('Maximum compound amount is {amount}', { amount: money(fineMaxCents) });
      if (!isDecimal || validity.stepMismatch) return translate('Enter an amount with up to two decimal places');
    }
    if (input.name === 'observation' && input.required && !input.value.trim()) {
      return translate('Enter a reason for the other parking issue.');
    }
    if (input.name === 'photo' && validity.valueMissing && !validity.customError) {
      return translate('Attach a photo showing the vehicle plate and the compound notice.');
    }
    return validity.valid ? '' : input.validationMessage;
  }
  function setFieldError(input, text) {
    input.setAttribute('aria-invalid', text ? 'true' : 'false');
    const error = document.getElementById(input.id + '-error');
    if (error) { error.textContent = text; error.hidden = !text; }
  }
  function formFooter(form, label, onBack) {
    const actions = el('div', 'staff-form-actions');
    const cancel = button(translate(onBack ? 'Back to details' : 'Cancel'), () => {
      if (!submitting) onBack ? onBack() : dialog.close();
    });
    const save = el('button', 'staff-button', label); save.type = 'submit'; save.dataset.label = label; actions.append(cancel, save); form.append(actions);
  }
  function localNow() {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kuala_Lumpur', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date()).map(p => [p.type, p.value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
  }
  function staffPhotoUrl(record, kind) {
    const path = kind === 'fine' ? 'api/fine-photo.php' : 'api/maintenance-photo.php';
    return path + '?' + new URLSearchParams({ id: record.id, v: record.photo_version });
  }
  const staffPhotoTypes = ['image/jpeg', 'image/png', 'image/webp'];
  function staffPhotoError(file) {
    const limit = Number(document.getElementById('staff-app').dataset.photoMaxBytes);
    if (file.size > limit) return translate('Choose a photo up to 5 MB.');
    const supported = file.type
      ? staffPhotoTypes.includes(file.type)
      : /\.(jpe?g|png|webp)$/i.test(file.name);
    return supported && file.size > 0 ? '' : translate('Use a valid JPG, PNG or WebP image.');
  }
  function staffPhotoField(form, fields, kind, record = null) {
    const required = kind === 'fine';
    const input = field(fields, 'photo', translate(required ? 'Compound evidence photo (required)' : 'Attach photo (optional)'),
      { type: 'file', required });
    input.accept = staffPhotoTypes.join(',');
    const group = input.parentElement;
    group.classList.add('staff-maintenance-photo');
    const hint = el('p', 'staff-help', translate('JPG, PNG or WebP, up to 5 MB.'));
    hint.id = 'staff-photo-formats';
    const descriptionIds = [input.getAttribute('aria-describedby')];
    if (required) {
      const reminder = el('p', 'staff-help', translate('Place the compound notice on the vehicle. Take a clear photo showing the vehicle plate and the notice in the same picture.'));
      reminder.id = 'staff-fine-photo-reminder';
      group.insertBefore(reminder, input);
      descriptionIds.push(reminder.id);
    }
    const dropZone = el('div', 'staff-photo-drop');
    const dropHint = el('p', 'staff-photo-drop__hint', translate('Drag and drop a photo here'));
    dropHint.id = 'staff-photo-drop-hint';
    input.before(hint, dropZone);
    dropZone.append(dropHint, input);
    input.setAttribute('aria-describedby', [...descriptionIds, hint.id, dropHint.id].join(' '));
    const preview = el('img', 'staff-maintenance-preview');
    preview.alt = translate(required ? 'Compound evidence photo preview' : 'Maintenance photo preview');
    const video = el('video', 'staff-maintenance-preview');
    video.muted = true; video.playsInline = true; video.hidden = true;
    video.setAttribute('aria-label', translate('Live camera preview'));
    const status = el('p', 'staff-help');
    status.setAttribute('role', 'status');
    status.hidden = true;
    const savedPhoto = record?.photo_version ? staffPhotoUrl(record, kind) : '';
    let camera, captured, objectUrl, attempt = 0;

    function message(text) {
      status.textContent = text ? translate(text) : '';
      status.hidden = !text;
    }
    function renderPreview(file = null) {
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = file ? URL.createObjectURL(file) : '';
      const src = objectUrl || savedPhoto;
      if (src) preview.src = src;
      else preview.removeAttribute('src');
      preview.hidden = !src;
      input.required = required && !captured;
      clear.hidden = !file && !input.files.length && !input.validity.customError;
    }
    function stopCamera() {
      attempt++;
      camera?.getTracks().forEach(track => track.stop());
      camera = null;
      video.srcObject = null;
      video.hidden = true;
      preview.hidden = !preview.hasAttribute('src');
      take.hidden = true;
      cancel.hidden = true;
      open.hidden = false;
    }
    const open = button(translate('Open camera'), async () => {
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        message('Camera unavailable. Attach a saved photo instead.');
        return;
      }
      const current = ++attempt;
      open.hidden = true;
      cancel.hidden = false;
      message('Opening the camera…');
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        if (current !== attempt || !dialog.open) {
          stream.getTracks().forEach(track => track.stop());
          return;
        }
        camera = stream;
        video.srcObject = stream;
        video.hidden = false;
        preview.hidden = true;
        await video.play();
        if (current !== attempt) return;
        take.disabled = false;
        take.hidden = false;
        message('');
        take.focus();
      } catch {
        if (current !== attempt) return;
        stopCamera();
        message('Camera unavailable. Attach a saved photo instead.');
        open.focus();
      }
    });
    const take = button(translate('Take photo'), () => {
      if (!video.videoWidth || !video.videoHeight) return;
      const current = attempt;
      const canvas = document.createElement('canvas');
      const scale = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
      canvas.width = Math.round(video.videoWidth * scale);
      canvas.height = Math.round(video.videoHeight * scale);
      canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
      take.disabled = true;
      canvas.toBlob(photo => {
        if (current !== attempt) return;
        stopCamera();
        if (!photo) {
          message('The camera could not take a photo. Try again or attach one.');
          open.focus();
          return;
        }
        captured = photo;
        input.value = '';
        input.setCustomValidity('');
        setFieldError(input, '');
        renderPreview(photo);
        message('Photo ready to attach.');
        open.focus();
      }, 'image/jpeg', 0.85);
    }, false);
    const cancel = button(translate('Close camera'), () => { stopCamera(); message(''); open.focus(); });
    const clear = button(translate('Clear new photo'), () => {
      input.value = '';
      useFile();
      input.focus();
    });
    stopCamera();
    renderPreview();
    const actions = el('div', 'staff-maintenance-photo-actions');
    actions.append(open, take, cancel, clear);
    group.append(actions, status, video, preview);

    function useFile(dropError = '') {
      stopCamera();
      captured = null;
      const file = input.files[0];
      const error = dropError || (file ? staffPhotoError(file) : '');
      input.setCustomValidity(error);
      renderPreview(error ? null : file);
      setFieldError(input, error);
      message(file && !error ? 'Photo ready to attach.' : '');
    }

    input.addEventListener('change', () => useFile());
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
      if (files.length > 1) {
        input.value = '';
        useFile(translate('Choose one photo at a time.'));
        return;
      }
      try {
        input.files = files;
      } catch {
        input.value = '';
        useFile(translate('The photo could not be uploaded. Choose it again.'));
        return;
      }
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    form.addEventListener('formdata', event => {
      if (captured) event.formData.set('photo', captured, 'evidence.jpg');
    });
    form.addEventListener('submit', event => {
      if (!cancel.hidden) {
        event.preventDefault();
        message('Take a photo or close the camera before saving.');
      }
    }, true);
    dialog.addEventListener('close', () => {
      stopCamera();
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      window.removeEventListener('pagehide', stopCamera);
    }, { once: true });
    window.addEventListener('pagehide', stopCamera);
    return { preview, clear: () => { input.value = ''; useFile(); } };
  }

  function parkingEvidencePanel(evidence) {
    const panel = el('section', 'staff-parking-evidence');
    panel.append(el('h3', '', translate(data.parking_check_labels[evidence.status])));
    const checkedAt = dateText(evidence.checked_at * 1000) + ' MYT';
    panel.append(el('p', 'staff-muted', evidence.plate + ' · ' + evidence.location + ' · ' + checkedAt));
    if (evidence.holiday) panel.append(el('p', '', evidence.holiday));
    if (evidence.session) {
      const session = evidence.session;
      panel.append(el('p', '', translate('Related parking session') + ' #' + session.id + ' · '
        + translate(session.status) + ' · ' + dateText(session.start * 1000) + ' – ' + dateText(session.end * 1000) + ' MYT'));
      if (session.paid_cents != null && !session.covered_by_pass) panel.append(el('p', '', translate('Parking payment recorded') + ' · ' + money(session.paid_cents)));
    }
    if (evidence.status === 'no_active_session') {
      panel.append(el('p', 'staff-muted', translate('Verify the plate, location and any other parking proof before issuing a compound.')));
    }
    if (['active_unconfirmed', 'unverifiable'].includes(evidence.status)) {
      panel.append(el('p', 'staff-lookup-warning', translate('Payment is unverified. Recheck the plate and location or ask a supervisor before issuing a compound.')));
    }
    return panel;
  }

  async function requestParkingCheck(plate, lot, signal) {
    const body = new URLSearchParams({ csrf: data.csrf, plate, lot_id: lot });
    const response = await fetch('api/staff.php?page=' + page + '&action=parking_check', {
      method: 'POST', credentials: 'same-origin', body, signal
    });
    return readResponse(response);
  }

  function newFineFields(form, fields, plateValue, lotValue) {
    const titles = ['Check vehicle', 'Choose reason', 'Add evidence', 'Review compound'];
    const progress = el('ol', 'staff-fine-progress');
    progress.setAttribute('aria-label', translate('Compound creation steps'));
    const items = titles.map(title => el('li', '', translate(title)));
    progress.append(...items);
    const panels = titles.map(title => {
      const panel = el('section', 'staff-fine-step');
      const heading = el('h3', '', translate(title));
      heading.tabIndex = -1;
      panel.append(heading);
      return panel;
    });
    const [vehicle, issue, evidence, review] = panels;
    const plate = field(vehicle, 'plate', translate('Vehicle plate'), { value: plateValue, maxLength: Number(plateMaxLength), placeholder: 'SAB 1234' });
    plate.autocapitalize = 'characters';
    plate.spellcheck = false;
    window.MyParkPlateScanner?.attach(plate);
    const lots = data.locations.filter(location => !location.archived);
    const lot = field(vehicle, 'lot_id', translate('Parking location'),
      { tag: 'select', options: [['', 'Select a location'], ...lots.map(location => [location.id, location.name])], value: lotValue });
    const checkStatus = el('p', 'staff-help');
    checkStatus.setAttribute('role', 'status');
    vehicle.append(checkStatus);
    const result = el('div');
    issue.append(result);
    const reason = field(issue, 'violation_reason', translate('Violation type'), {
      tag: 'select', options: [['', 'Choose a parking violation reason.'], ...Object.entries(data.fine_reasons)]
    });
    const noSession = [...reason.options].find(option => option.value === 'no_active_session');
    const amount = fineAmountField(issue);
    const rateHelp = el('p', 'staff-help');
    rateHelp.id = 'staff-fine-rate-help';
    amount.setAttribute('aria-describedby', amount.getAttribute('aria-describedby') + ' ' + rateHelp.id);
    amount.parentElement.append(rateHelp);
    const observation = field(issue, 'observation', translate('On-site observation (optional)'), { tag: 'textarea', maxLength: 500, required: false,
      placeholder: translate('Add any details that help explain the compound.') });
    const photo = staffPhotoField(form, evidence, 'fine');
    const reviewSummary = el('div', 'staff-fine-review');
    review.append(reviewSummary);
    fields.append(progress, ...panels);

    const actions = el('div', 'staff-form-actions');
    const back = button(translate('Back'), () => show(step - 1));
    const next = el('button', 'staff-button');
    next.type = 'submit';
    actions.append(
      button(translate('Cancel'), () => { if (!submitting) dialog.close(); }),
      back, next
    );
    form.append(actions);

    let step = 0, parkingCheck, request, lastReason = '';
    const nextLabels = ['Check parking', 'Continue to photo', 'Review compound', 'Create compound record'];

    function show(index, focus = true) {
      step = index;
      panels.forEach((panel, i) => {
        panel.hidden = i !== step;
        items[i].removeAttribute('aria-current');
      });
      items[step].setAttribute('aria-current', 'step');
      back.hidden = step === 0;
      next.textContent = next.dataset.label = translate(nextLabels[step]);
      if (focus) panels[step].firstElementChild.focus();
    }

    function updateReason() {
      const rate = data.fine_rates?.[reason.value];
      const fixed = Number.isInteger(rate);
      if (fixed) amount.value = (rate / 100).toFixed(2);
      else if (reason.value !== lastReason) amount.value = '';
      lastReason = reason.value;
      amount.readOnly = fixed;
      rateHelp.textContent = translate(fixed ? 'Approved rate for this violation.' : 'Enter the confirmed amount for this violation.');
      rateHelp.hidden = !reason.value;
      setFieldError(amount, '');
      observation.required = reason.value === 'other';
      observation.labels[0].textContent = translate(observation.required ? 'Reason (required)' : 'On-site observation (optional)');
      setFieldError(observation, '');
    }
    reason.addEventListener('change', updateReason);
    updateReason();

    function validateStep() {
      let invalid;
      for (const input of panels[step].querySelectorAll('input, select, textarea')) {
        const message = fieldValidationMessage(input);
        setFieldError(input, message);
        if (message && !invalid) invalid = input;
      }
      invalid?.focus();
      return !invalid;
    }

    function drawReview() {
      const vehiclePlate = el('strong', 'staff-fine-review-plate', parkingCheck.plate);
      const facts = el('dl', 'staff-detail-grid');
      const rows = [
        ['Parking location', parkingCheck.location],
        ['Violation type', translate(data.fine_reasons[reason.value])],
        ['Amount (RM)', money(Math.round(Number(amount.value) * 100))],
      ];
      if (observation.value.trim()) rows.push(['On-site observation (optional)', observation.value.trim()]);
      rows.forEach(([label, value]) => facts.append(el('dt', '', translate(label)), el('dd', '', value)));
      const image = photo.preview.cloneNode();
      image.hidden = false;
      reviewSummary.replaceChildren(vehiclePlate, facts, image);
    }

    async function checkParking() {
      if (!validateStep()) return;
      form.querySelector('.staff-form-error').hidden = true;
      const current = new AbortController();
      request = current;
      next.disabled = true;
      checkStatus.textContent = translate('Checking MyPark records…');
      try {
        const response = await requestParkingCheck(plate.value, lot.value, current.signal);
        if (current.signal.aborted || !form.isConnected || !dialog.open) return;
        if (parkingCheck && (parkingCheck.plate !== response.check.plate || parkingCheck.lot_id !== response.check.lot_id)) {
          photo.clear();
        }
        parkingCheck = response.check;
        const { unpaid } = response;
        const panel = parkingEvidencePanel(parkingCheck);
        panel.append(el('p', 'staff-unpaid-count', translate('Unpaid compounds for this plate: {count}', { count: unpaid.count })));
        if (unpaid.items.length) {
          const list = el('ul', 'staff-unpaid-list');
          unpaid.items.forEach(fine => list.append(el('li', '', fine.code + ' · ' + translate(fine.violation)
            + ' · ' + money(fine.amount_cents) + ' · ' + dateText(fine.occurred_ts * 1000) + ' MYT')));
          panel.append(list);
        }
        if (unpaid.count > unpaid.items.length) {
          const history = el('a', '', translate('View full compound history'));
          history.href = 'staff/dashboard.php?' + new URLSearchParams({ page: 'vehicles', plate: parkingCheck.plate, lot_id: parkingCheck.lot_id });
          panel.append(history);
        }
        result.replaceChildren(panel);
        noSession.disabled = parkingCheck.status !== 'no_active_session';
        if (noSession.disabled && reason.value === noSession.value) {
          reason.value = '';
          updateReason();
        }
        show(1);
      } catch (error) {
        if (current.signal.aborted) return;
        checkStatus.textContent = translate(error.message);
        let first;
        Object.entries(error.fields || {}).forEach(([name, message]) => {
          const input = form.elements.namedItem(name);
          if (input) { setFieldError(input, translate(message)); first ||= input; }
        });
        first?.focus();
      } finally {
        if (!current.signal.aborted) next.disabled = false;
      }
    }

    for (const input of [plate, lot]) {
      input.addEventListener('input', () => {
        request?.abort();
        next.disabled = false;
        checkStatus.textContent = '';
      });
    }
    dialog.addEventListener('close', () => request?.abort(), { once: true });
    form.addEventListener('submit', event => {
      if (event.defaultPrevented || step === 3) return;
      event.preventDefault();
      if (step === 0) {
        if (!next.disabled) void checkParking();
      } else if (validateStep()) {
        if (step === 2) drawReview();
        show(step + 1);
      }
    }, true);
    form.addEventListener('staff:field-error', event => {
      const { input, server } = event.detail;
      const index = panels.findIndex(panel => panel.contains(input));
      if (index === -1) return;
      if (server && input === reason && reason.value === noSession.value) {
        show(0, false);
        checkStatus.textContent = translate('Parking status changed. Check parking again before issuing the compound.');
        form.querySelector('.staff-form-error').textContent = checkStatus.textContent;
        return;
      }
      show(index, false);
    });
    show(0, false);
  }

  function editRecord(kind, record, trigger, plateValue = '', lotValue = '') {
    if (kind === 'fine' && record && record.status !== 'unpaid') return;
    openDialog(record ? translate('Edit {code}', { code: record.code }) : translate(kind === 'fine' ? 'New Compound' : 'New maintenance record'), trigger);
    const { form, fields } = formBase(kind + (record ? '_update' : '_create'), record);
    if (kind === 'fine' && !record) {
      newFineFields(form, fields, plateValue, lotValue);
      form.elements.namedItem('plate').focus();
      return;
    } else if (kind === 'fine') {
      if (record.parking_evidence) {
        fields.append(parkingEvidencePanel(record.parking_evidence));
        fields.append(el('p', '', translate(record.violation)));
      } else {
        field(fields, 'plate', translate('Vehicle plate'), { value: record.plate, maxLength: Number(plateMaxLength) });
        field(fields, 'violation', translate('Violation type'), { value: record.violation, maxLength: 100 });
        field(fields, 'occurred_at', translate('Date and time (Malaysia)'), { type: 'datetime-local', value: record.occurred_at, max: localNow() });
      }
      fineAmountField(fields, record.amount_cents).readOnly = Number.isInteger(record.approved_rate_cents);
      field(fields, 'notes', translate('Notes (optional)'), { tag: 'textarea', maxLength: 2000, required: false, value: record.notes });
      field(fields, 'reason', translate('Reason for correction'), { tag: 'textarea', maxLength: 500 });
    } else {
      if (!record || record.can_manage) {
        const locations = data.locations.filter(location => !location.archived || location.id === record?.lot_id);
        const category = field(fields, 'category', translate('Issue category'), { tag: 'select',
          options: [['', 'Choose an issue category.'], ...Object.entries(data.maintenance_categories)], value: record?.category });
        const title = field(fields, 'title', translate('Issue title (optional)'), {
          value: record?.title === data.maintenance_categories[record?.category] ? '' : record?.title,
          maxLength: 120, required: false
        });
        const updateTitle = () => {
          title.required = category.value === 'other';
          title.labels[0].textContent = translate(title.required ? 'Issue title' : 'Issue title (optional)');
        };
        category.addEventListener('change', updateTitle);
        updateTitle();
        field(fields, 'lot_id', translate('Parking location'), { tag: 'select', options: [['', 'Select a location'], ...locations.map(l => [l.id, l.name])], value: record?.lot_id });
        field(fields, 'priority', translate('Priority'), { tag: 'select', options: Object.entries(data.maintenance_priorities), value: record?.priority || 'routine' });
        const staff = Object.entries(data.maintenance_staff);
        if (record?.assignee_id && !staff.some(([id]) => id === String(record.assignee_id))) {
          staff.push([record.assignee_id, record.assignee_name]);
        }
        const assignee = field(fields, 'assignee_id', translate('Assigned to'), { tag: 'select',
          options: [['', 'Unassigned'], ...staff], value: record?.assignee_id, required: false });
        staff.forEach(([, name], index) => { assignee.options[index + 1].text = name; });
        field(fields, 'description', translate('Description (optional)'), { tag: 'textarea', maxLength: 2000, value: record?.description, required: false });
        staffPhotoField(form, fields, 'maintenance', record);
      }
      if (record) {
        field(fields, 'status', translate('Status'), { tag: 'select', options: Object.entries(data.maintenance_statuses), value: record.status });
        field(fields, 'progress_note', translate('Progress update (optional)'), { tag: 'textarea', maxLength: 500, required: false });
      }
    }
    formFooter(form, record ? translate('Save changes') : translate('Create record'));
    fields.querySelector('input:not([type="hidden"]),select,textarea')?.focus();
  }
  function confirmRecord(action, record, trigger, fromDetails = false) {
    const payment = action === 'fine_paid', voiding = action === 'fine_void';
    openDialog(translate(payment ? 'Record received payment · {code}' : voiding ? 'Void compound · {code}' : 'Remove maintenance · {code}', { code: record.code }), trigger, true);
    dialog.toggleAttribute('data-destructive', !payment);
    const { form, fields } = formBase(action, record);
    const confirmation = payment
      ? 'Record a received payment of {amount} for {plate}? No payment will be collected by this website.'
      : voiding ? 'Void {code} for {plate}? The original amount, payment evidence and audit history will be retained. Voiding does not process a refund.'
      : 'Remove {code}: {title}? It will leave the active list; its audit history will be retained.';
    fields.append(el('p', 'confirmation-dialog__message', translate(confirmation, { amount: money(record.amount_cents), plate: record.plate, code: record.code, title: record.title })));
    if (payment) {
      field(fields, 'payment_reference', translate('Payment reference'), { maxLength: 120 });
      const input = field(fields, 'confirmed', translate('I confirm this payment has already been received.'), { type: 'checkbox', value: '1' }); input.parentElement.classList.add('staff-checkbox');
    } else field(fields, 'reason', voiding ? translate('Reason for voiding') : translate('Reason for removal'), { tag: 'textarea', maxLength: 500 });
    const back = fromDetails ? () => viewRecord(record, 'fine', trigger) : null;
    formFooter(form, payment ? translate('Confirm received payment') : voiding ? translate('Void compound') : translate('Remove record'), back);
    form.querySelector('.staff-form-actions').classList.add('confirmation-dialog__actions');
    form.querySelector('button[type="submit"]').classList.add('confirmation-dialog__confirm');
  }
  async function submitForm(event, form) {
    if (event.defaultPrevented) return;
    event.preventDefault(); if (submitting) return;
    const inputs = [...form.querySelectorAll('input:not([type="hidden"]),select,textarea')];
    let invalid;
    inputs.forEach(input => {
      const message = fieldValidationMessage(input);
      setFieldError(input, message);
      if (message && !invalid) invalid = input;
    });
    if (invalid) {
      form.dispatchEvent(new CustomEvent('staff:field-error', { detail: { input: invalid } }));
      invalid.focus();
      return;
    }
    const photoInput = form.elements.namedItem('photo');
    const photoError = photoInput?.files[0] ? staffPhotoError(photoInput.files[0]) : '';
    if (photoError) {
      setFieldError(photoInput, photoError);
      form.dispatchEvent(new CustomEvent('staff:field-error', { detail: { input: photoInput } }));
      photoInput.focus();
      return;
    }
    const payload = new FormData(form); payload.set('csrf', data.csrf);
    const message = form.querySelector('.staff-form-error'); message.hidden = true;
    submitting = true; closeDialog.disabled = true; form.setAttribute('aria-busy', 'true'); form.querySelector('fieldset').disabled = true;
    form.querySelectorAll('button').forEach(b => b.disabled = true); const save = form.querySelector('[type="submit"]'); save.textContent = translate('Saving…');
    try {
      const response = await fetch('api/staff.php?page=' + page, { method: 'POST', body: payload, credentials: 'same-origin' });
      const result = await readResponse(response); applyData(result.data); dialog.close();
      window.MyParkToast?.show(result.message, 'success');
    } catch (error) {
      message.textContent = error.fields ? translate(error.message) : translate('The update could not be confirmed. Refresh records before retrying. {message}', { message: translate(error.message) }); message.hidden = false;
      let first;
      Object.entries(error.fields || {}).forEach(([name, text]) => { const input = form.elements.namedItem(name); if (input) { setFieldError(input, translate(text)); first ||= input; } });
      // Restore controls before moving focus to a server-rejected field.
      form.querySelector('fieldset').disabled = false;
      if (first) form.dispatchEvent(new CustomEvent('staff:field-error', { detail: { input: first, server: true } }));
      (first?.closest('[hidden]') ? message : first || message).focus();
    } finally {
      submitting = false; closeDialog.disabled = false; form.setAttribute('aria-busy', 'false'); form.querySelector('fieldset').disabled = false;
      form.querySelectorAll('button').forEach(b => b.disabled = false); save.textContent = save.dataset.label;
    }
  }
  function viewRecord(record, kind, trigger) {
    openDialog(translate('{code} · Details', { code: record.code }), trigger);
    const details = el('dl', 'staff-detail-grid');
    const fields = kind === 'fine' ? [['plate', translate('Vehicle plate')], ['violation', 'Violation type'], ['occurred_ts', translate('Date')], ['amount_cents', translate('Amount')], ['status', translate('Status')], ['notes', translate('Notes')], ['void_reason', translate('Void reason')]]
      : [['title', translate('Issue')], ['location', translate('Location')], ['category', translate('Issue category')], ['priority', translate('Priority')], ['assignee_name', translate('Assigned to')], ['description', translate('Description')], ['status', translate('Status')], ['progress_note', translate('Latest progress')]];
    fields.push(['created_by_name', translate('Created by')], ['created_at', translate('Created')], ['updated_at', translate('Updated')]);
    fields.forEach(([key, label]) => details.append(el('dt', '', label), el('dd', '', displayValue(record, key, kind) || '—')));
    dialogBody.append(details);
    if (kind === 'fine' && record.has_payment_record) {
      const link = el('a', 'staff-button staff-secondary staff-payment-link', translate('View payment record'));
      link.href = 'staff/fine-payment.php?' + new URLSearchParams({ fine: record.code });
      dialogBody.append(link);
    }
    if (kind === 'fine' && record.parking_evidence) {
      const evidence = parkingEvidencePanel(record.parking_evidence);
      if (record.observation) evidence.append(el('h4', '', translate('On-site observation')), el('p', '', record.observation));
      dialogBody.append(evidence);
    }
    if (record.photo_version) {
      const photo = el('section', 'staff-maintenance-photo');
      const link = el('a', 'staff-maintenance-photo-link');
      link.href = staffPhotoUrl(record, kind); link.target = '_blank'; link.rel = 'noopener noreferrer';
      const image = el('img', 'staff-maintenance-preview');
      image.src = link.href; image.alt = translate(kind === 'fine' ? 'Open compound photo in a new tab' : 'Open maintenance photo in a new tab');
      link.append(image);
      photo.append(el('h3', '', translate(kind === 'fine' ? 'Compound evidence photo' : 'Issue photo')), link);
      dialogBody.append(photo);
    }
    if (kind === 'fine' && record.can_manage && record.status !== 'void') {
      const actions = el('section', 'staff-fine-detail-actions');
      actions.append(el('h3', '', translate('Manage this compound')));
      const controls = el('div', 'staff-fine-detail-buttons');
      if (record.status === 'unpaid') {
        controls.append(
          button(translate('Edit compound'), () => editRecord(kind, record, trigger)),
          button(translate('Record payment'), () => confirmRecord('fine_paid', record, trigger, true))
        );
      }
      const voidFine = button(translate('Void compound'), () => confirmRecord('fine_void', record, trigger, true));
      voidFine.classList.add('staff-danger');
      controls.append(voidFine);
      actions.append(controls);
      dialogBody.append(actions);
    }
    if (!record.audit.length) return;
    dialogBody.append(el('h3', '', translate('Audit history')));
    const history = el('ol', 'staff-audit');
    const tracked = { plate: translate('Plate'), violation: translate('Violation'), amount_cents: translate('Amount'), occurred_at: translate('Date'), notes: translate('Notes'), status: translate('Status'), title: translate('Issue'), priority: translate('Priority'), assignee_name: translate('Assigned to'), location: translate('Location'), description: translate('Description'), payment_reference: translate('Payment reference'), deleted_at: 'Removed at' };
    [...record.audit].reverse().forEach(entry => {
      const actorName = entry.actor_id === 4 && entry.actor_name === 'Demo Member' ? 'Parking Member' : entry.actor_name;
      const reason = entry.action === 'paid' && entry.reason === 'MyPark demo wallet payment' ? 'MyPark wallet payment' : entry.reason;
      const item = el('li'); item.append(el('strong', '', ({ created: 'Created', update: 'Updated', paid: 'Payment recorded', void: 'Voided', delete: 'Removed' })[entry.action] || entry.action), el('p', 'staff-muted', dateText(entry.at) + ' · ' + actorName));
      if (reason) item.append(el('p', '', translate(reason)));
      if (entry.before) {
        const changes = el('ul');
        Object.entries(tracked).forEach(([key, label]) => {
          if (entry.before[key] === entry.after[key]) return;
          const format = v => key === 'amount_cents' ? money(v) : (v || '—');
          changes.append(el('li', '', label + ': ' + format(entry.before[key]) + ' → ' + format(entry.after[key])));
        }); item.append(changes);
      }
      history.append(item);
    }); dialogBody.append(history);
  }
  function renderLookup(host, check, unpaid) {
    const card = el('section', 'staff-card staff-lookup-card staff-lookup-result');
    card.dataset.parkingStatus = check.status;
    const header = el('div', 'staff-lookup-result__header');
    const statusGroup = el('div', 'staff-lookup-result__status');
    const statusIcon = el('span', 'staff-lookup-result__badge-icon');
    statusIcon.setAttribute('aria-hidden', 'true');
    const isCovered = ['paid', 'oku', 'parking_pass', 'holiday'].includes(check.status);
    statusIcon.innerHTML = isCovered
      ? '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M20 6 9 17l-5-5"/></svg>'
      : '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><circle cx="12" cy="16" r=".6" fill="currentColor"/></svg>';
    const heading = el('h2', '', translate(data.parking_check_labels[check.status]));
    heading.tabIndex = -1;
    statusGroup.append(statusIcon, heading);
    header.append(statusGroup, el('strong', 'staff-fine-review-plate', check.plate));
    card.append(header);
    const facts = el('dl', 'staff-detail-grid');
    const fields = [
      ['Parking location', check.location],
      ['Checked at', dateText(check.checked_at * 1000) + ' MYT'],
      ['Unpaid compounds', String(unpaid.count)]
    ];
    if (['paid', 'oku', 'parking_pass', 'active_unconfirmed'].includes(check.status) && check.session) {
      if (check.session.space_id) fields.push(['Parking bay', check.session.space_id]);
      if (check.session.paid_cents > 0) fields.push(['Parking payment recorded', money(check.session.paid_cents)]);
      if (check.session.credit_cents > 0) fields.push(['Parking credit', money(check.session.credit_cents)]);
      fields.push(['Parking ends', dateText(check.session.end * 1000) + ' MYT']);
    }
    fields.forEach(([label, value]) => {
      const fact = el('div', 'staff-lookup-fact');
      fact.append(el('dt', '', translate(label)), el('dd', '', value));
      facts.append(fact);
    });
    card.append(facts);
    if (unpaid.items.length) {
      const outstanding = el('ul', 'staff-unpaid-list');
      unpaid.items.forEach(fine => outstanding.append(el('li', '', fine.code + ' · ' + translate(fine.violation) + ' · ' + money(fine.amount_cents))));
      card.append(outstanding);
    }
    if (check.holiday) card.append(el('p', 'staff-help', check.holiday));
    if (check.status === 'no_active_session') {
      card.append(el('p', 'staff-help', translate('Verify the plate, location and any other parking proof before issuing a compound.')));
    }
    const unverified = ['active_unconfirmed', 'unverifiable'].includes(check.status);
    if (unverified) {
      card.append(el('p', 'staff-lookup-warning', translate('Payment is unverified. Recheck the plate and location or ask a supervisor before issuing a compound.')));
    } else {
      const create = button(translate('New Compound'), () => editRecord('fine', null, create, check.plate, check.lot_id), check.status !== 'no_active_session');
      card.append(create);
    }
    host.append(card);
    const history = el('details', 'staff-card staff-lookup-history');
    history.append(el('summary', '', translate('View vehicle history')));
    host.append(history);
    history.addEventListener('toggle', () => {
      if (!history.open || !history.isConnected || tables.length) return;
      for (const key of ['vehicle-fines', 'vehicle-bookings']) {
        const section = el('section', 'staff-card');
        section.append(el('h2', '', translate(tabs[key].label)));
        history.append(section);
        tables.push(new RecordTable(section, key, plateKey(check.plate)));
      }
    });
    heading.focus();
  }
  if (page === 'fines' || page === 'maintenance') {
    const kind = tabs[page].kind;
    const query = page === 'fines' ? new URLSearchParams(location.search).get('q') || '' : '';
    tables.push(new RecordTable(document.getElementById('staff-records'), page, '', query));
    const create = document.getElementById('staff-new'); create.addEventListener('click', () => editRecord(kind, null, create));
    if (location.hash === '#staff-new') create.click();
  }
  if (page === 'vehicles') {
    const form = document.getElementById('staff-lookup');
    const plate = document.getElementById('lookup-plate');
    const lot = document.getElementById('lookup-lot');
    const error = document.getElementById('lookup-error');
    const status = document.getElementById('lookup-status');
    const host = document.getElementById('staff-lookup-results');
    const locationSearch = form.querySelector('[data-location-search]');
    const locationPicker = form.querySelector('[data-staff-location-picker]');
    const locationList = form.querySelector('[data-location-options]');
    const locationChoices = Array.from(lot.options).filter(option => option.value).map(option => ({
      option,
      text: (option.textContent + ' ' + (option.dataset.area || '')).normalize('NFD')
        .replace(/\p{M}/gu, '').toLocaleLowerCase(),
    }));
    const normalizeLocationQuery = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();

    function renderLocationChoices() {
      const terms = normalizeLocationQuery(locationSearch.value).split(/\s+/).filter(Boolean);
      const matches = locationChoices.filter(item => terms.every(term => item.text.includes(term)));
      locationList.replaceChildren();
      for (const item of matches) {
        const row = el('li', 'staff-location-picker__item');
        const choice = el('button', 'staff-location-picker__choice');
        choice.type = 'button';
        choice.setAttribute('role', 'option');
        choice.setAttribute('aria-selected', String(item.option.value === lot.value));
        choice.dataset.value = item.option.value;
        choice.append(el('strong', '', item.option.textContent));
        if (item.option.dataset.area) choice.append(el('small', '', item.option.dataset.area));
        row.append(choice);
        locationList.append(row);
      }
      if (!matches.length) locationList.append(el('li', 'staff-location-picker__empty', translate('No matching parking locations.')));
    }
    function openLocationChoices() {
      renderLocationChoices();
      locationList.hidden = false;
      locationSearch.setAttribute('aria-expanded', 'true');
    }
    function closeLocationChoices() {
      locationList.hidden = true;
      locationSearch.setAttribute('aria-expanded', 'false');
    }
    function chooseLocation(value) {
      const selected = locationChoices.find(item => item.option.value === value);
      if (!selected) return;
      lot.value = selected.option.value;
      locationSearch.value = selected.option.textContent;
      locationSearch.setCustomValidity('');
      locationSearch.removeAttribute('aria-invalid');
      closeLocationChoices();
      lot.dispatchEvent(new Event('input', { bubbles: true }));
      lot.dispatchEvent(new Event('change', { bubbles: true }));
    }
    locationSearch.addEventListener('focus', openLocationChoices);
    locationSearch.addEventListener('input', () => {
      lot.value = '';
      locationSearch.setCustomValidity(translate('Choose a location'));
      openLocationChoices();
    });
    locationSearch.addEventListener('keydown', event => {
      if (event.key === 'Escape') closeLocationChoices();
      if (event.key === 'ArrowDown' && !locationList.hidden) {
        event.preventDefault();
        locationList.querySelector('[role="option"]')?.focus();
      }
      if (event.key === 'Enter' && !locationList.hidden) {
        const first = locationList.querySelector('[role="option"]');
        if (first) { event.preventDefault(); first.click(); }
      }
    });
    locationList.addEventListener('click', event => {
      const choice = event.target.closest('[role="option"]');
      if (choice) chooseLocation(choice.dataset.value);
    });
    locationList.addEventListener('keydown', event => {
      if (event.key === 'Escape') { closeLocationChoices(); locationSearch.focus(); }
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        event.target.closest('[role="option"]')?.parentElement.nextElementSibling?.querySelector('[role="option"]')?.focus();
      }
      if (event.key === 'ArrowUp') {
        event.preventDefault();
        const previous = event.target.closest('[role="option"]')?.parentElement.previousElementSibling;
        if (previous) previous.querySelector('[role="option"]')?.focus();
        else locationSearch.focus();
      }
    });
    document.addEventListener('pointerdown', event => {
      if (!locationPicker.contains(event.target)) closeLocationChoices();
    });
    if (lot.value) locationSearch.setCustomValidity('');
    else locationSearch.setCustomValidity(translate('Choose a location'));
    const submit = form.querySelector('button[type="submit"], button');
    let request;
    function clearLookup() {
      request?.abort();
      setSearchLoading(plate, false);
      submit.disabled = false;
      status.textContent = '';
      error.hidden = true;
      plate.removeAttribute('aria-invalid');
      lot.removeAttribute('aria-invalid');
      locationSearch.removeAttribute('aria-invalid');
      tables.splice(0).forEach(table => table.cancel());
      host.replaceChildren();
    }
    async function lookup(event) {
      event?.preventDefault();
      clearLookup();
      const current = new AbortController();
      request = current;
      submit.disabled = true;
      setSearchLoading(plate, true);
      status.textContent = translate('Checking MyPark records…');
      try {
        const { check, unpaid } = await requestParkingCheck(plate.value, lot.value, current.signal);
        if (current.signal.aborted) return;
        status.textContent = '';
        renderLookup(host, check, unpaid);
      } catch (failure) {
        if (current.signal.aborted) return;
        status.textContent = '';
        const invalid = failure.fields?.plate ? plate : failure.fields?.lot_id ? locationSearch : null;
        if (invalid) {
          invalid.setAttribute('aria-invalid', 'true');
          invalid.focus();
        }
        error.textContent = translate(failure.fields?.[invalid?.name] || failure.fields?.lot_id || 'Parking status could not be verified. Try again.');
        error.hidden = false;
      } finally {
        if (!current.signal.aborted) {
          setSearchLoading(plate, false);
          submit.disabled = false;
        }
      }
    }
    form.addEventListener('submit', lookup);
    form.addEventListener('input', clearLookup);
    if (plate.value.trim() && lot.value) void lookup();
  }
}());
