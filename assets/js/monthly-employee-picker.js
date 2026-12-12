(() => {
  'use strict';

  const mounted = new WeakSet();
  const searchText = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  const compact = value => value.replace(/[^\p{L}\p{N}]/gu, '');

  function mountPicker(picker) {
    if (mounted.has(picker)) return;
    mounted.add(picker);
    const businessLocation = picker.hasAttribute('data-business-location-picker');
    const native = picker.querySelector('select');
    const input = picker.querySelector('[data-monthly-search]');
    const toggle = picker.querySelector('.monthly-employee-toggle');
    const popup = picker.querySelector('.monthly-employee-popup');
    const list = popup.querySelector('[role="listbox"]');
    const empty = popup.querySelector('.monthly-employee-empty');
    const options = [...(native ?? picker.querySelector('datalist')).options].map((option, index) => {
      const item = document.createElement('li');
      const name = document.createElement('span');
      item.id = `${list.id}-${index}`;
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', 'false');
      item.dataset.value = option.value;
      name.textContent = native ? option.text : option.dataset.name;
      item.dataset.search = [name.textContent, option.dataset.staffId, option.dataset.city, option.dataset.state, native ? '' : option.value]
        .join(' ').toLowerCase();
      if (businessLocation) {
        item.dataset.search = searchText(item.dataset.search);
        item.dataset.compactName = compact(searchText(name.textContent));
      }
      item.append(name);
      if (option.dataset.staffId) {
        const staffId = document.createElement('small');
        staffId.textContent = option.dataset.staffId;
        item.append(staffId);
      }
      return item;
    });
    let visible = [];
    let active = -1;

    function restoreLocation() {
      if (native) input.value = native.selectedOptions[0]?.text ?? '';
    }

    function highlight(index) {
      visible[active]?.setAttribute('aria-selected', 'false');
      active = index;
      const option = visible[active];
      if (option) {
        option.setAttribute('aria-selected', 'true');
        input.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({ block: 'nearest' });
      } else {
        input.removeAttribute('aria-activedescendant');
      }
    }

    function setOpen(open) {
      popup.hidden = !open;
      input.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-expanded', String(open));
      if (!open) {
        highlight(-1);
        restoreLocation();
      }
    }

    function show(query = '') {
      highlight(-1);
      const terms = (businessLocation ? searchText(query) : query.toLowerCase()).trim().split(/\s+/).filter(Boolean);
      const compactTerms = businessLocation ? terms.map(compact) : [];
      visible = options.filter(option => terms.every((term, index) => option.dataset.search.includes(term)
        || (compactTerms[index] && option.dataset.compactName.includes(compactTerms[index]))));
      list.replaceChildren(...visible);
      list.hidden = visible.length === 0;
      empty.hidden = visible.length > 0;
      list.scrollTop = 0;
      setOpen(true);
    }

    function select(option) {
      if (native) {
        native.value = option.dataset.value;
        native.dispatchEvent(new Event('change', { bubbles: true }));
      } else {
        input.value = option.dataset.value;
      }
      setOpen(false);
    }

    if (native) {
      picker.querySelector('label').htmlFor = input.id;
      native.hidden = true;
      input.parentElement.hidden = false;
    }
    input.removeAttribute('list');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    toggle.setAttribute('aria-controls', list.id);
    toggle.hidden = false;
    setOpen(false);

    input.addEventListener('focus', () => {
      if (businessLocation) input.select();
      else show();
    });
    input.addEventListener('click', () => {
      if (native && input.value === native.selectedOptions[0]?.text) input.select();
      if (popup.hidden) show();
    });
    input.addEventListener('input', () => show(input.value));
    input.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (native && event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey
          && input.value === native.selectedOptions[0]?.text) {
        input.select();
      }
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (popup.hidden) show();
        if (!visible.length) return;
        const step = event.key === 'ArrowDown' ? 1 : -1;
        const next = active === -1 && step === -1 ? visible.length - 1 : active + step;
        highlight((next + visible.length) % visible.length);
      } else if (event.key === 'Enter' && (visible[active] || (native && !popup.hidden))) {
        event.preventDefault();
        const option = visible[active] ?? (visible.length === 1 ? visible[0] : null);
        if (option) select(option);
      } else if (event.key === 'Escape' && !popup.hidden) {
        event.preventDefault();
        setOpen(false);
      }
    });

    toggle.addEventListener('mousedown', event => event.preventDefault());
    toggle.addEventListener('click', () => {
      if (popup.hidden) {
        input.focus();
        if (popup.hidden) show();
      } else {
        setOpen(false);
      }
    });
    list.addEventListener('mousedown', event => {
      if (event.target.closest('[role="option"]')) event.preventDefault();
    });
    list.addEventListener('click', event => {
      const option = event.target.closest('[role="option"]');
      if (option) select(option);
    });
    picker.addEventListener('focusout', event => {
      if (!picker.contains(event.relatedTarget)) setOpen(false);
    });
    input.form.addEventListener('submit', () => setOpen(false));
  }

  function mount(root) {
    root.querySelectorAll('[data-monthly-employee-picker], [data-roster-location-picker], [data-business-location-picker]').forEach(mountPicker);
  }

  mount(document);
  document.addEventListener('mypark:attendance-updated', event => mount(event.detail.root));
  document.addEventListener('mypark:page-updated', event => mount(event.detail.root));
})();
