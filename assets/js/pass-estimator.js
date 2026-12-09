(() => {
  const form = document.querySelector('[data-pass-estimator]');
  if (!form) return;
  const note = document.querySelector('[data-estimate-note]');
  const message = note.querySelector('[data-estimate-message]');
  const location = form.querySelector('[data-lot]');
  const search = form.querySelector('[data-lot-search]');
  const list = form.querySelector('[data-lot-options]');
  const status = form.querySelector('[data-lot-search-status]');
  const normalize = text => text.normalize('NFKC').toLocaleLowerCase().trim();
  const locations = Array.from(location.options).filter(option => option.value).map(option => ({
    option,
    text: normalize(option.text + ' ' + option.dataset.area),
    name: option.text,
    area: option.dataset.area,
  }));
  const money = cents => 'RM ' + (cents / 100).toFixed(2);

  function renderOptions() {
    const words = normalize(search.value).split(/\s+/).filter(Boolean);
    const matches = locations.filter(item => words.every(word => item.text.includes(word)));
    list.replaceChildren();
    for (const item of matches) {
      const button = document.createElement('button');
      button.type = 'button';
      button.setAttribute('role', 'option');
      button.setAttribute('aria-selected', String(item.option.value === location.value));
      button.dataset.value = item.option.value;
      const name = document.createElement('strong');
      const area = document.createElement('small');
      name.textContent = item.name;
      area.textContent = item.area;
      button.append(name, area);
      list.append(button);
    }
    if (!matches.length) {
      const empty = document.createElement('li');
      empty.className = 'pass-estimator__location-empty';
      empty.textContent = status.dataset.noMatch;
      list.append(empty);
    }
  }

  function closeList() {
    list.hidden = true;
    search.setAttribute('aria-expanded', 'false');
  }

  function choose(value) {
    const selected = locations.find(item => item.option.value === value);
    if (!selected) return;
    location.disabled = false;
    location.value = selected.option.value;
    search.value = selected.name;
    closeList();
    update();
  }

  function update() {
    const visits = form.querySelector('[data-visits]');
    const hours = form.querySelector('[data-hours]');
    if (location.disabled || !location.value) {
      for (const result of document.querySelectorAll('.pass-estimator__results [data-result]')) result.textContent = '—';
      delete note.dataset.outcome;
      message.textContent = '';
      return;
    }
    const valid = visits.value && hours.value && visits.validity.valid && hours.validity.valid;
    const rate = location.selectedOptions[0].dataset;
    const day = Math.min(Math.round(hours.valueAsNumber * +rate.hourly), +rate.cap);
    const cost = visits.valueAsNumber * day;
    const price = +form.dataset.price;
    const difference = Math.max(0, cost - price);
    const days = day ? Math.ceil(price / day) : Infinity;
    const values = {ordinary: money(cost), price: money(price), saving: money(difference) + ' (' + (cost ? difference / cost * 100 : 0).toFixed(1) + '%)',
      break: days <= +form.dataset.days ? days : note.dataset.beyond};
    for (const [key, value] of Object.entries(values)) document.querySelector('[data-result="'+key+'"]').textContent = valid ? value : '—';
    const outcome = !valid ? 'invalid' : cost === price ? 'equal' : cost < price ? 'less' : 'save';
    note.dataset.outcome = outcome;
    message.textContent = note.dataset[outcome];
  }
  search.value = locations.find(item => item.option.value === location.value)?.name ?? '';
  search.addEventListener('focus', () => { renderOptions(); list.hidden = false; search.setAttribute('aria-expanded', 'true'); });
  search.addEventListener('input', () => {
    location.disabled = true;
    renderOptions();
    list.hidden = false;
    search.setAttribute('aria-expanded', 'true');
    update();
  });
  list.addEventListener('click', event => {
    const option = event.target.closest('[role="option"]');
    if (option) choose(option.dataset.value);
  });
  search.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeList();
    if (event.key === 'ArrowDown' && !list.hidden) { event.preventDefault(); list.querySelector('[role="option"]')?.focus(); }
  });
  list.addEventListener('keydown', event => {
    if (event.key === 'Escape') { closeList(); search.focus(); }
    if (event.key === 'ArrowDown') { event.preventDefault(); event.target.closest('[role="option"]')?.nextElementSibling?.focus(); }
    if (event.key === 'ArrowUp') {
      event.preventDefault();
      const previous = event.target.closest('[role="option"]')?.previousElementSibling;
      if (previous) previous.focus(); else search.focus();
    }
  });
  document.addEventListener('pointerdown', event => { if (!form.querySelector('[data-lot-picker]').contains(event.target)) closeList(); });
  form.addEventListener('input', update);
  update();
})();
