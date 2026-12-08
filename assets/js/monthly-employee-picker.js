(() => {
  'use strict';

  function mount(root) {
    const picker = root.querySelector('[data-monthly-employee-picker]');
    if (!picker) return;

    const input = picker.querySelector('[data-monthly-search]');
    const toggle = picker.querySelector('.monthly-employee-toggle');
    const popup = picker.querySelector('.monthly-employee-popup');
    const list = popup.querySelector('[role="listbox"]');
    const empty = popup.querySelector('.monthly-employee-empty');
    const options = [...picker.querySelector('datalist').options].map((option, index) => {
      const item = document.createElement('li');
      const name = document.createElement('span');
      item.id = `${list.id}-${index}`;
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', 'false');
      item.dataset.value = option.value;
      name.textContent = option.dataset.name;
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
      if (!open) highlight(-1);
    }

    function show(query = '') {
      highlight(-1);
      const search = query.trim().toLowerCase();
      visible = options.filter(option => option.textContent.toLowerCase().includes(search) || option.dataset.value.toLowerCase().includes(search));
      list.replaceChildren(...visible);
      list.hidden = visible.length === 0;
      empty.hidden = visible.length > 0;
      list.scrollTop = 0;
      setOpen(true);
    }

    function select(option) {
      input.value = option.dataset.value;
      setOpen(false);
    }

    input.removeAttribute('list');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    toggle.setAttribute('aria-controls', list.id);
    toggle.hidden = false;
    setOpen(false);

    input.addEventListener('focus', () => show());
    input.addEventListener('click', () => { if (popup.hidden) show(); });
    input.addEventListener('input', () => show(input.value));
    input.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (popup.hidden) show();
        if (!visible.length) return;
        const step = event.key === 'ArrowDown' ? 1 : -1;
        const next = active === -1 && step === -1 ? visible.length - 1 : active + step;
        highlight((next + visible.length) % visible.length);
      } else if (event.key === 'Enter' && visible[active]) {
        event.preventDefault();
        select(visible[active]);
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

  mount(document);
  document.addEventListener('mypark:attendance-updated', event => mount(event.detail.root));
})();
