/* Filter native dropdowns while keeping their submitted values and change handlers. */
(() => {
  'use strict';

  const translate = window.MyParkLocale?.text ?? (message => message);
  const mounted = new WeakMap();
  const normalize = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
  let nextId = 0;

  function enhance(select) {
    const existing = mounted.get(select);
    if (existing) {
      existing.update();
      return;
    }
    if (select.multiple || select.size > 1 || select.hidden
        || select.matches('#monitor-location-select, #price-scope, #pass-estimator-lot, #bookingEndTimeSelect, [data-select-search="off"]')
        || select.closest('[data-recipient-picker], [data-monthly-employee-picker]')) return;

    const locationField = /(?:location|lot|city|site|scope)/i.test(select.name + ' ' + select.id);
    if (!locationField && select.options.length < 8 && !select.hasAttribute('data-select-search-inline')) return;

    const field = document.createElement('div');
    field.className = 'select-search-field';
    const search = document.createElement('input');
    search.type = 'search';
    search.autocomplete = 'off';
    search.maxLength = 120;
    search.placeholder = select.dataset.selectSearchPlaceholder || translate(locationField ? 'Search parking locations' : 'Search options');
    search.setAttribute('aria-label', search.placeholder);
    select.id ||= 'searchable-select-' + (++nextId);
    search.setAttribute('aria-controls', select.id);
    const status = document.createElement('span');
    status.className = 'select-search-status';
    status.setAttribute('role', 'status');
    status.hidden = true;
    field.append(search, status);
    if (select.hasAttribute('data-select-search-inline')) {
      field.classList.add('select-search-field--inline');
      (select.closest('label') ?? select).after(field);
      const open = document.createElement('button');
      open.type = 'button';
      open.className = 'select-search-open';
      open.setAttribute('aria-label', translate('Sort order'));
      open.setAttribute('aria-controls', select.id);
      open.addEventListener('click', () => {
        select.focus();
        try { select.showPicker?.(); } catch { /* Native keyboard selection remains available. */ }
      });
      field.append(open);
    } else select.before(field);

    const originalVisibility = new WeakMap();
    function update() {
      search.disabled = select.disabled;
      const terms = normalize(search.value).split(/\s+/).filter(Boolean);
      let matches = 0;
      let onlyMatch;
      for (const option of select.options) {
        if (!originalVisibility.has(option)) originalVisibility.set(option, option.hidden);
        const group = option.parentElement.tagName === 'OPTGROUP' ? option.parentElement.label : '';
        const label = normalize(option.text);
        const text = [label, normalize(group), normalize(option.dataset.city ?? ''), normalize(option.dataset.area ?? '')].join(' ');
        // Allow joined names such as "tarumt" for "TAR UMT Sabah" without joining unrelated fields.
        const joinedName = locationField ? label.replace(/\s+/g, '') : '';
        const match = terms.every(term => text.includes(term) || joinedName.includes(term));
        const hidden = originalVisibility.get(option) || (terms.length > 0 && !match);
        if (option.hidden !== hidden) option.hidden = hidden;
        if (!hidden && !option.disabled && option.value !== '' && !option.closest('optgroup:disabled')) {
          matches++;
          onlyMatch = option;
        }
      }
      const suggest = select.id === 'financial-scope' && matches === 1;
      status.hidden = terms.length === 0 || select.disabled || (matches > 0 && !suggest);
      status.replaceChildren();
      if (status.hidden) return;
      if (!matches) {
        status.textContent = translate('No matching options.');
        return;
      }
      const choice = document.createElement('button');
      choice.type = 'button';
      choice.className = 'btn btn-secondary';
      choice.textContent = onlyMatch.text;
      choice.addEventListener('click', () => {
        const changed = !onlyMatch.selected;
        onlyMatch.selected = true;
        search.value = '';
        update();
        select.focus();
        if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
      });
      status.append(choice);
    }
    mounted.set(select, { update });
    search.addEventListener('input', event => {
      event.stopPropagation();
      update();
    });
    search.addEventListener('change', event => event.stopPropagation());
    search.addEventListener('keydown', event => {
      if (event.key === 'Enter' && !event.isComposing) {
        event.preventDefault();
        const choice = status.querySelector('button');
        if (choice) choice.click();
        else select.focus();
      }
    });
    select.form?.addEventListener('reset', () => queueMicrotask(() => {
      search.value = '';
      update();
    }));
    update();
  }

  function mount(root) {
    if (!(root instanceof Element) && root !== document) return;
    if (root.matches?.('select')) enhance(root);
    root.querySelectorAll('select').forEach(enhance);
  }
  mount(document);
  new MutationObserver(records => {
    const changed = new Set();
    for (const record of records) {
      const select = record.target.closest?.('select');
      if (select?.isConnected) changed.add(select);
      record.addedNodes.forEach(node => mount(node));
    }
    changed.forEach(enhance);
  }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
})();
