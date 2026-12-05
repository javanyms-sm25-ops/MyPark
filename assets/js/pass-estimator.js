(() => {
  const form = document.querySelector('[data-pass-estimator]');
  if (!form) return;
  const note = document.querySelector('[data-estimate-note]');
  const message = note.querySelector('[data-estimate-message]');
  const money = cents => 'RM ' + (cents / 100).toFixed(2);
  function update() {
    const visits = form.querySelector('[data-visits]');
    const hours = form.querySelector('[data-hours]');
    const valid = visits.value && hours.value && visits.validity.valid && hours.validity.valid;
    const rate = form.querySelector('option:checked').dataset;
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
  form.addEventListener('input', update);
  update();
})();
