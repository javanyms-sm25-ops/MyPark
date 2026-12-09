(() => {
  const form = document.querySelector('[data-pass-estimator]');
  if (!form) return;
  const note = document.querySelector('[data-estimate-note]');
  const message = note.querySelector('[data-estimate-message]');
  const location = form.querySelector('[data-lot]');
  const search = form.querySelector('[data-lot-search]');
  const status = form.querySelector('[data-lot-search-status]');
  const noMatch = new Option(status.dataset.noMatch, '');
  const normalize = text => text.normalize('NFKC').toLocaleLowerCase().trim();
  const locations = Array.from(location.options, option => ({
    option,
    text: normalize(option.text + ' ' + option.dataset.area),
  }));
  let preferredLocation = location.value;
  const money = cents => 'RM ' + (cents / 100).toFixed(2);
  function update() {
    const visits = form.querySelector('[data-visits]');
    const hours = form.querySelector('[data-hours]');
    if (location.disabled) {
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
  search.addEventListener('input', () => {
    const words = normalize(search.value).split(/\s+/).filter(Boolean);
    const matches = locations.filter(({text}) => words.every(word => text.includes(word))).map(({option}) => option);
    location.disabled = matches.length === 0;
    location.replaceChildren(...(matches.length ? matches : [noMatch]));
    location.value = matches.find(option => option.value === preferredLocation)?.value ?? matches[0]?.value ?? '';
    status.textContent = location.disabled ? status.dataset.noMatch : '';
  });
  location.addEventListener('change', () => { preferredLocation = location.value; });
  form.addEventListener('input', update);
  search.closest('label').hidden = false;
  update();
})();
