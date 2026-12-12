/* Searchable recipient picker; the original select remains the submitted value. */
(() => {
  'use strict';
  const normalize = text => text.normalize('NFKC').toLocaleLowerCase().trim();

  function mount(scope = document) {
  for (const root of scope.querySelectorAll('[data-recipient-picker]')) {
    if (root.dataset.recipientEnhanced === 'true') continue;
    const select = root.querySelector('select[name="recipient"]');
    if (!select) continue;
    root.dataset.recipientEnhanced = 'true';
    const lifecycle = new AbortController();
    root.closest('[data-team-messages-page]')?.addEventListener('mypark:messages-replacing', () => lifecycle.abort(), { once: true });
    const label = root.querySelector('label');
    const trigger = document.createElement('button');
    trigger.id = 'team-recipient-trigger';
    trigger.type = 'button';
    trigger.className = 'team-recipient__trigger';
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', 'team-recipient-menu');
    const selectedText = document.createElement('span');
    const chevron = document.createElement('span');
    chevron.className = 'team-recipient__chevron';
    chevron.setAttribute('aria-hidden', 'true');
    trigger.append(selectedText, chevron);

    const menu = document.createElement('div');
    menu.id = 'team-recipient-menu';
    menu.className = 'team-recipient__menu';
    menu.setAttribute('role', 'dialog');
    menu.setAttribute('aria-labelledby', label.id);
    menu.hidden = true;

    const searchBox = document.createElement('div');
    searchBox.className = 'team-recipient__search';
    const searchIcon = document.createElement('span');
    searchIcon.setAttribute('aria-hidden', 'true');
    searchIcon.className = 'team-recipient__search-icon';
    const search = document.createElement('input');
    search.type = 'search';
    search.autocomplete = 'off';
    search.placeholder = root.dataset.search;
    search.setAttribute('aria-label', root.dataset.search);
    search.setAttribute('aria-controls', 'team-recipient-options');
    searchBox.append(searchIcon, search);

    const list = document.createElement('div');
    list.id = 'team-recipient-options';
    list.className = 'team-recipient__options';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-labelledby', label.id);
    const empty = document.createElement('p');
    empty.className = 'team-recipient__empty';
    empty.setAttribute('role', 'status');
    empty.textContent = root.dataset.empty;
    empty.hidden = true;
    const rows = [];
    const groups = [];

    for (const [kind, heading] of [['everyone', root.dataset.everyone], ['groups', root.dataset.groups], ['people', root.dataset.people]]) {
      const section = document.createElement('div');
      section.className = 'team-recipient__group';
      section.setAttribute('role', 'group');
      section.setAttribute('aria-label', heading);
      const title = document.createElement('div');
      title.className = 'team-recipient__heading';
      title.textContent = heading;
      title.setAttribute('aria-hidden', 'true');
      section.append(title);
      const members = [];
      for (const option of select.options) {
        if (!option.value || option.disabled) continue;
        const optionKind = option.dataset.name ? 'people' : (option.value === 'team' ? 'everyone' : 'groups');
        if (optionKind !== kind) continue;
        const button = document.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.className = 'team-recipient__option';
        button.setAttribute('role', 'option');
        button.dataset.value = option.value;
        const person = document.createElement('span');
        person.className = 'team-recipient__person';
        const name = document.createElement('span');
        name.className = 'team-recipient__name';
        name.textContent = option.dataset.name || option.textContent;
        person.append(name);
        if (option.dataset.email) {
          const email = document.createElement('span');
          email.className = 'team-recipient__email';
          email.textContent = option.dataset.email;
          person.append(email);
        }
        button.append(person);
        if (option.dataset.role) {
          const role = document.createElement('span');
          role.className = 'team-recipient__role';
          role.textContent = option.dataset.role;
          button.append(role);
        }
        const check = document.createElement('span');
        check.className = 'team-recipient__check';
        check.setAttribute('aria-hidden', 'true');
        button.append(check);
        button.addEventListener('click', () => {
          select.value = option.value;
          select.dispatchEvent(new Event('input', { bubbles: true }));
          select.dispatchEvent(new Event('change', { bubbles: true }));
          close(true);
        });
        const row = { button, option, text: normalize(option.textContent + ' ' + option.value + ' ' + (option.dataset.role || '')) };
        rows.push(row);
        members.push(row);
        section.append(button);
      }
      if (members.length) {
        groups.push({ section, members });
        list.append(section);
      }
    }
    list.append(empty);
    menu.append(searchBox, list);
    root.append(trigger, menu);
    select.hidden = true;
    label.htmlFor = trigger.id;

    function sync() {
      const option = select.selectedOptions[0];
      selectedText.textContent = option?.dataset.name || option?.textContent || '';
      trigger.title = option?.textContent || '';
      trigger.classList.toggle('is-placeholder', !select.value);
      trigger.disabled = select.disabled;
      if (select.value) trigger.removeAttribute('aria-invalid');
      for (const row of rows) row.button.setAttribute('aria-selected', String(row.option.selected));
    }
    function filter() {
      const terms = normalize(search.value).split(/\s+/);
      let count = 0;
      for (const row of rows) {
        row.button.hidden = !terms.every(term => row.text.includes(term));
        if (!row.button.hidden) count++;
      }
      for (const group of groups) group.section.hidden = group.members.every(row => row.button.hidden);
      empty.hidden = count !== 0;
      list.scrollTop = 0;
    }
    function open() {
      if (trigger.disabled) return;
      search.value = '';
      filter();
      menu.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      search.focus({ preventScroll: true });
    }
    function close(focus) {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      if (focus) trigger.focus({ preventScroll: true });
    }
    function focusRow(button) {
      button.focus({ preventScroll: true });
      const view = list.getBoundingClientRect();
      const row = button.getBoundingClientRect();
      if (row.top < view.top) list.scrollTop -= view.top - row.top;
      else if (row.bottom > view.bottom) list.scrollTop += row.bottom - view.bottom;
    }

    trigger.addEventListener('click', () => menu.hidden ? open() : close(false));
    trigger.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        open();
      }
    });
    search.addEventListener('input', filter);
    menu.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        close(true);
        return;
      }
      const visible = rows.filter(row => !row.button.hidden).map(row => row.button);
      const current = visible.indexOf(document.activeElement);
      let next;
      if (event.key === 'ArrowDown') next = (current + 1) % visible.length;
      else if (event.key === 'ArrowUp') next = current <= 0 ? visible.length - 1 : current - 1;
      else if (current >= 0 && event.key === 'Home') next = 0;
      else if (current >= 0 && event.key === 'End') next = visible.length - 1;
      else if (event.key === 'Enter' && event.target === search) {
        event.preventDefault();
        visible[0]?.click();
        return;
      } else return;
      event.preventDefault();
      if (visible[next]) focusRow(visible[next]);
    });
    list.addEventListener('wheel', event => {
      if ((event.deltaY < 0 && list.scrollTop <= 0)
          || (event.deltaY > 0 && list.scrollTop + list.clientHeight >= list.scrollHeight)) event.preventDefault();
    }, { passive: false });
    root.addEventListener('focusout', event => {
      if (event.relatedTarget && !root.contains(event.relatedTarget)) close(false);
    });
    document.addEventListener('pointerdown', event => {
      if (!root.contains(event.target)) close(false);
    }, { signal: lifecycle.signal });
    select.addEventListener('change', sync);
    select.addEventListener('invalid', event => {
      event.preventDefault();
      trigger.setAttribute('aria-invalid', 'true');
      open();
    });
    select.form?.addEventListener('reset', () => queueMicrotask(sync));
    sync();
  }
  }
  mount();
  document.addEventListener('mypark:messages-updated', event => mount(event.detail.root));
})();
