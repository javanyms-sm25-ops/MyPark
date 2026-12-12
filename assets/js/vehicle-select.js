/* Enhance explicitly marked vehicle and location selects; native form values remain authoritative. */
(() => {
  'use strict';
  let closeCurrent = () => {};
  for (const select of document.querySelectorAll('select[data-vehicle-select], select[data-location-select], select[data-birth-part]')) {
    if (select.closest('.pass-vehicle-picker')) continue;
    const root = document.createElement('div');
    root.className = 'pass-vehicle-picker';
    if (select.hasAttribute('data-location-select')) root.classList.add('booking-location-picker');
    if (select.hasAttribute('data-birth-part')) root.classList.add('registration-birth-picker');
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = `${select.id}-trigger`;
    trigger.className = 'pass-vehicle-picker__trigger';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-required', String(select.required));
    if (select.hasAttribute('aria-describedby')) trigger.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
    const label = document.querySelector(`label[for="${select.id}"]`);
    const value = document.createElement('span');
    value.id = `${select.id}-value`;
    if (label) {
      label.id ||= `${select.id}-label`;
      label.htmlFor = trigger.id;
      trigger.setAttribute('aria-labelledby', `${label.id} ${value.id}`);
    } else trigger.setAttribute('aria-label', select.getAttribute('aria-label') || '');
    const chevron = document.createElement('span');
    chevron.className = 'pass-vehicle-picker__chevron';
    chevron.setAttribute('aria-hidden', 'true');
    trigger.append(value, chevron);
    const menu = document.createElement('div');
    menu.id = `${select.id}-options`;
    menu.className = 'pass-vehicle-picker__options';
    menu.setAttribute('role', 'listbox');
    if (label) menu.setAttribute('aria-labelledby', label.id);
    menu.hidden = true;
    trigger.setAttribute('aria-controls', menu.id);
    select.before(root);
    root.append(select, trigger, menu);
    select.classList.add('pass-vehicle-picker__native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    let rows = [];
    let active = -1;
    let typed = '';
    let typingTimer;

    function close() {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      trigger.removeAttribute('aria-activedescendant');
    }
    function highlight(index) {
      rows[active]?.node.removeAttribute('data-active');
      active = index;
      const node = rows[active]?.node;
      if (!node || menu.hidden) return;
      node.setAttribute('data-active', '');
      trigger.setAttribute('aria-activedescendant', node.id);
      if (node.offsetTop < menu.scrollTop) menu.scrollTop = node.offsetTop;
      else if (node.offsetTop + node.offsetHeight > menu.scrollTop + menu.clientHeight) menu.scrollTop = node.offsetTop + node.offsetHeight - menu.clientHeight;
    }
    function choose(row) {
      if (!row || row.disabled) return;
      close();
      select.selectedIndex = row.option.index;
      select.dispatchEvent(new Event('input', { bubbles: true }));
      select.dispatchEvent(new Event('change', { bubbles: true }));
      trigger.focus({ preventScroll: true });
    }
    function vehicleText(option) {
      if (!option) return '';
      if (option.hasAttribute('data-plate')) {
        return option.dataset.plate + (option.dataset.vehicleName ? ` · ${option.dataset.vehicleName}` : '');
      }
      return option.textContent.trim();
    }
    function sync() {
      value.textContent = select.dataset.triggerLabel || vehicleText(select.selectedOptions[0]);
      trigger.disabled = select.disabled;
      if (select.hasAttribute('aria-invalid')) trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid'));
      else trigger.removeAttribute('aria-invalid');
      rows = [...select.options].filter(option => !option.hidden && !option.parentElement.hidden).map((option, index) => {
        const node = document.createElement('div');
        const disabled = option.disabled || Boolean(option.closest('optgroup')?.disabled);
        node.id = `${menu.id}-${index}`;
        node.className = 'pass-vehicle-picker__option';
        if (select.hasAttribute('data-location-select') && option.value === '') node.setAttribute('data-placeholder', '');
        node.setAttribute('role', 'option');
        node.setAttribute('aria-selected', String(option.selected));
        node.setAttribute('aria-disabled', String(disabled));
        const text = document.createElement('span');
        text.className = 'pass-vehicle-picker__text';
        text.textContent = vehicleText(option);
        node.append(text);
        if (option.hasAttribute('data-default-vehicle')) {
          const badge = document.createElement('span');
          badge.className = 'pass-vehicle-picker__default';
          badge.textContent = select.dataset.defaultLabel || 'Default';
          node.append(badge);
        }
        const row = { option, node, disabled };
        node.addEventListener('click', () => choose(row));
        return row;
      });
      menu.replaceChildren(...rows.map(row => row.node));
      active = -1;
      if (!menu.hidden) highlight(rows.findIndex(row => row.option.selected));
      if (select.disabled) close();
    }
    function open() {
      if (select.disabled) return;
      closeCurrent();
      sync();
      menu.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      closeCurrent = close;
      const selected = rows.findIndex(row => row.option.selected && !row.disabled);
      highlight(selected >= 0 ? selected : rows.findIndex(row => !row.disabled));
    }
    trigger.addEventListener('click', () => menu.hidden ? open() : close());
    trigger.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
        event.preventDefault();
        const wasClosed = menu.hidden;
        if (wasClosed) open();
        const enabled = rows.map((row, index) => row.disabled ? -1 : index).filter(index => index >= 0);
        if (!enabled.length) return;
        if (event.key === 'Home') highlight(enabled[0]);
        else if (event.key === 'End') highlight(enabled[enabled.length - 1]);
        else if (!wasClosed) highlight(enabled[Math.max(0, Math.min(enabled.length - 1, enabled.indexOf(active) + (event.key === 'ArrowDown' ? 1 : -1)))]);
      } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        if (menu.hidden) open(); else choose(rows[active]);
      } else if (event.key === 'Escape') {
        if (!menu.hidden) event.preventDefault();
        close();
      } else if (event.key === 'Tab') close();
      else if (event.key.length === 1 && !event.ctrlKey && !event.altKey && !event.metaKey) {
        event.preventDefault();
        if (menu.hidden) open();
        typed += event.key.toLocaleLowerCase();
        window.clearTimeout(typingTimer);
        typingTimer = window.setTimeout(() => { typed = ''; }, 700);
        const index = rows.findIndex(row => !row.disabled && row.option.textContent.trim().toLocaleLowerCase().startsWith(typed));
        if (index >= 0) highlight(index);
      }
    });
    menu.addEventListener('mousedown', event => event.preventDefault());
    root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) close(); });
    document.addEventListener('pointerdown', event => { if (!root.contains(event.target)) close(); });
    select.addEventListener('focus', () => trigger.focus({ preventScroll: true }));
    select.addEventListener('invalid', event => { event.preventDefault(); trigger.setAttribute('aria-invalid', 'true'); trigger.focus(); });
    select.addEventListener('input', sync);
    select.addEventListener('change', sync);
    select.form?.addEventListener('submit', close);
    select.form?.addEventListener('reset', () => queueMicrotask(() => { close(); sync(); }));
    new MutationObserver(sync).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'hidden', 'selected', 'aria-invalid'] });
    sync();
  }
})();
