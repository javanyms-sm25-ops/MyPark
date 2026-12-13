/* Filter native dropdowns while keeping their submitted values and change handlers. */
(() => {
  'use strict';

  const translate = window.MyParkLocale?.text ?? (message => message);
  const mounted = new WeakMap();
  const normalize = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
  const compact = text => text.replace(/[^\p{L}\p{N}]/gu, '');
  let nextId = 0;

  function compactSelect(select) {
    const field = document.createElement('div');
    field.className = 'report-select';
    const search = document.createElement('input');
    search.type = 'search';
    search.autocomplete = 'off';
    const label = select.labels[0];
    if (label) {
      search.id = 'report-search-' + (nextId + 1);
      search.setAttribute('aria-label', label.firstChild?.textContent.trim() || label.textContent.trim());
    }
    const menu = document.createElement('div');
    menu.className = 'report-select-menu';
    menu.setAttribute('role', 'listbox');
    menu.id = 'report-options-' + (++nextId);
    menu.hidden = true;
    search.setAttribute('role', 'combobox');
    search.setAttribute('aria-controls', menu.id);
    search.setAttribute('aria-expanded', 'false');
    search.setAttribute('aria-autocomplete', 'list');
    const close = () => {
      menu.hidden = true;
      search.value = '';
      search.setAttribute('aria-expanded', 'false');
    };
    function update() {
      search.disabled = select.disabled;
      search.placeholder = select.selectedOptions[0]?.textContent.trim() || '';
      if (select.validity.valid) search.removeAttribute('aria-invalid');
    }
    function open() {
      const terms = normalize(search.value);
      menu.replaceChildren(...[...select.options].filter(option => !option.hidden && normalize(option.text).includes(terms)).map(option => {
        const button = document.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.textContent = option.text;
        button.disabled = option.disabled;
        button.setAttribute('role', 'option');
        button.setAttribute('aria-selected', String(option.selected));
        button.addEventListener('click', () => {
          select.value = option.value;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          search.focus();
          close();
        });
        return button;
      }));
      if (!menu.childElementCount) {
        const empty = document.createElement('p');
        empty.setAttribute('role', 'status');
        empty.textContent = translate('No matching options.');
        menu.append(empty);
      }
      menu.hidden = false;
      search.setAttribute('aria-expanded', 'true');
    }
    search.addEventListener('focus', open);
    search.addEventListener('click', open);
    search.addEventListener('input', event => { event.stopPropagation(); open(); });
    search.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown') { event.preventDefault(); open(); menu.querySelector('button:not(:disabled)')?.focus(); }
      if (event.key === 'Escape') { event.preventDefault(); close(); }
      if (event.key === 'Enter') { event.preventDefault(); if (!menu.hidden) menu.querySelector('button:not(:disabled)')?.click(); }
    });
    menu.addEventListener('keydown', event => {
      if (event.key === 'Escape') { event.preventDefault(); search.focus(); close(); }
      if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
      event.preventDefault();
      const choices = [...menu.querySelectorAll('button:not(:disabled)')];
      choices[(choices.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : choices.length - 1)) % choices.length]?.focus();
    });
    field.addEventListener('focusout', event => { if (!field.contains(event.relatedTarget)) close(); });
    select.addEventListener('change', update);
    select.addEventListener('mypark:select-refresh', update);
    select.addEventListener('invalid', event => { event.preventDefault(); search.setAttribute('aria-invalid', 'true'); search.focus(); });
    select.form?.addEventListener('reset', () => queueMicrotask(() => { search.value = ''; update(); close(); }));
    field.append(search, menu);
    select.after(field);
    if (label) label.htmlFor = search.id;
    select.hidden = true;
    mounted.set(select, { update });
    update();
  }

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
    if (select.closest('[data-compact-selects]')) {
      compactSelect(select);
      return;
    }
    if (!locationField && select.options.length < 8 && !select.matches('[data-select-search="on"], [data-select-search-inline]')) return;
    if (select.closest('[data-report-builder]')) { compactSelect(select); return; }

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
      const compactTerms = locationField ? terms.map(compact) : [];
      let matches = 0;
      for (const option of select.options) {
        if (!originalVisibility.has(option)) originalVisibility.set(option, option.hidden);
        const group = option.parentElement.tagName === 'OPTGROUP' ? option.parentElement.label : '';
        const text = normalize([option.text, group, option.dataset.city ?? '', option.dataset.area ?? ''].join(' '));
        const compactName = compactTerms.length ? compact(normalize(option.text)) : '';
        const match = terms.every((term, index) => text.includes(term)
          || (compactTerms[index] && compactName.includes(compactTerms[index])));
        const hidden = originalVisibility.get(option) || (terms.length > 0 && !match);
        if (option.hidden !== hidden) option.hidden = hidden;
        if (!hidden && !option.disabled && option.value !== '') matches++;
      }
      status.hidden = terms.length === 0 || matches > 0 || select.disabled;
      status.textContent = status.hidden ? '' : translate('No matching options.');
    }
    mounted.set(select, { update });
    search.addEventListener('input', event => {
      event.stopPropagation();
      update();
    });
    search.addEventListener('change', event => event.stopPropagation());
    search.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        select.focus();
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
