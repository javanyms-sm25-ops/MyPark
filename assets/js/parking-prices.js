(() => {
  'use strict';

  const translate = window.MyParkLocale?.text ?? (message => message);
  let isDirty = () => false;

  function mount(root) {
    isDirty = () => false;
    const selector = root.querySelector('[data-pricing-selector]');
    if (!selector || !window.fetch) return;

    const form = root.querySelector('[data-pricing-form]');
    const scope = selector.elements.scope;
    const radios = [...selector.querySelectorAll('input[name="subject"]')];
    const originalScope = scope.value;
    let deciding = false;
    let allowNavigation = false;
    let navigationPending = false;

    async function canLeave() {
      if (deciding || navigationPending) return false;
      if (!isDirty()) return true;
      deciding = true;
      try {
        const message = translate('Discard your unsaved pricing changes?');
        return await (window.MyParkConfirm?.ask(message) ?? window.confirm(message));
      } finally {
        deciding = false;
      }
    }

    async function changeSelection(change, restore) {
      if (!await canLeave()) {
        restore?.();
        return;
      }
      change?.();
      allowNavigation = true;
      navigationPending = true;
      if (form && root.closest('[data-page-enhanced]')) {
        form.inert = true;
        const requestState = new MutationObserver(() => {
          if (root.getAttribute('aria-busy') !== 'false') return;
          requestState.disconnect();
          form.inert = false;
          navigationPending = false;
          allowNavigation = false;
          scope.value = originalScope;
          radios.forEach(radio => { radio.checked = radio.defaultChecked; });
        });
        requestState.observe(root, { attributes: true, attributeFilter: ['aria-busy'] });
        root.addEventListener('mypark:page-replacing', () => requestState.disconnect(), { once: true });
      }
      selector.requestSubmit();
    }

    selector.querySelector('[data-pricing-show]').hidden = true;
    // Keep the shared AJAX submission and focus behavior, with a guard before native select changes bubble.
    scope.addEventListener('change', event => {
      event.stopPropagation();
      changeSelection(null, () => { scope.value = originalScope; });
    });
    radios.forEach(radio => radio.addEventListener('change', () => {
      changeSelection(null, () => radios.forEach(option => { option.checked = option.defaultChecked; }));
    }));

    const dialog = root.querySelector('#pricing-location-dialog');
    const trigger = root.querySelector('[data-location-trigger]');
    if (typeof dialog.showModal === 'function') {
      const search = dialog.querySelector('input');
      const list = dialog.querySelector('[data-location-options]');
      const empty = dialog.querySelector('[data-location-empty]');
      const options = [...scope.options].map(option => {
        const row = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = option.textContent.trim();
        if (option.selected) button.setAttribute('aria-current', 'true');
        button.addEventListener('click', () => {
          dialog.close();
          if (option.value !== scope.value) changeSelection(() => { scope.value = option.value; });
        });
        row.append(button);
        return row;
      });
      list.replaceChildren(...options);
      scope.hidden = true;
      trigger.hidden = false;
      scope.labels[0].htmlFor = trigger.id;
      trigger.addEventListener('click', () => {
        search.value = '';
        options.forEach(row => { row.hidden = false; });
        empty.hidden = options.length > 0;
        list.scrollTop = 0;
        dialog.showModal();
      });
      dialog.querySelector('[data-location-close]').addEventListener('click', () => dialog.close());
      search.addEventListener('input', () => {
        const term = search.value.trim().toLocaleLowerCase();
        for (const row of options) row.hidden = !row.textContent.toLocaleLowerCase().includes(term);
        empty.hidden = options.some(row => !row.hidden);
      });
      search.addEventListener('keydown', event => {
        const first = list.querySelector('li:not([hidden]) button');
        if (!first || event.isComposing) return;
        if (event.key === 'ArrowDown') {
          event.preventDefault();
          first.focus();
        } else if (event.key === 'Enter') {
          event.preventDefault();
          first.click();
        }
      });
    }

    if (!form) return;
    const { hourly, daily, effective, enabled, reason } = form.elements;
    const savedActive = form.dataset.savedActive === '1';
    const dirtyState = form.querySelector('[data-pricing-dirty]');
    const reset = form.querySelector('[data-price-reset]');
    const counter = form.querySelector('[data-price-counter]');
    const previewRows = form.querySelector('[data-preview-rows]');
    const previewMessage = form.querySelector('[data-preview-message]');
    const rows = [...previewRows.querySelectorAll('[data-preview-hour]')];
    const fields = [hourly, daily].map(input => ({
      input,
      error: form.querySelector('[data-price-error="' + input.name + '"]'),
      summary: form.querySelector('[data-summary-price="' + input.name + '"]'),
    }));
    const formatter = new Intl.NumberFormat(document.documentElement.lang || 'en-MY', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
    let previewRequest;
    let previewTimer;

    isDirty = () => !allowNavigation && (hourly.value !== hourly.dataset.saved || daily.value !== daily.dataset.saved
      || enabled.checked !== savedActive || effective.value !== '' || reason.value !== '');

    function showMessage(message) {
      previewMessage.textContent = translate(message);
      previewMessage.hidden = !message;
      previewRows.hidden = Boolean(message);
    }

    function updatePreview() {
      clearTimeout(previewTimer);
      previewRequest?.abort();
      const amounts = fields.map(({ input }) => /^\d{1,9}(\.\d{1,2})?$/.test(input.value)
        ? Math.round(Number(input.value) * 100) : null);
      const valid = fields.map(({ input }, index) => amounts[index] !== null && amounts[index] <= Number(input.dataset.limit));
      const capTooLow = valid.every(Boolean) && amounts[1] < amounts[0];
      fields.forEach(({ input, error, summary }, index) => {
        const tooLow = index === 1 && capTooLow;
        const message = tooLow ? 'The daily maximum must cover at least one hour.'
          : !valid[index] ? 'Enter an amount within the allowed range, with up to two decimal places.' : '';
        input.setCustomValidity(translate(message));
        error.textContent = translate(message);
        error.hidden = !message;
        input.setAttribute('aria-invalid', String(Boolean(message)));
        summary.textContent = valid[index] && !tooLow ? 'RM ' + formatter.format(amounts[index] / 100) : '—';
      });
      if (!valid.every(Boolean) || capTooLow) {
        showMessage('Enter valid rates to see estimated fees.');
        return;
      }
      if (!enabled.checked) {
        showMessage('Inactive rules use the applicable default rate.');
        return;
      }
      showMessage('Updating price preview…');
      previewTimer = setTimeout(async () => {
        const controller = new AbortController();
        previewRequest = controller;
        const url = new URL(location.pathname, location.origin);
        url.search = new URLSearchParams({
          tab: 'pricing', price_preview: '1', scope: form.elements.scope.value,
          subject: form.elements.subject.value, hourly: hourly.value, daily: daily.value,
        });
        try {
          const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } });
          if (!response.ok) throw new Error('Price preview unavailable');
          const samples = await response.json();
          if (controller.signal.aborted) return;
          for (const row of rows) {
            const sample = samples[row.dataset.previewHour];
            row.querySelector('strong').textContent = sample.amount;
            row.querySelector('small').hidden = !sample.capped;
          }
          showMessage('');
        } catch (error) {
          if (!controller.signal.aborted) showMessage('Price preview could not be loaded.');
        }
      }, 180);
    }

    function syncActions() {
      const dirty = isDirty();
      dirtyState.textContent = translate(dirty ? 'Unsaved changes' : 'No unsaved changes');
      reset.disabled = !dirty;
      counter.textContent = reason.value.length + ' / ' + reason.maxLength;
    }
    reset.hidden = false;
    dirtyState.hidden = false;
    counter.hidden = false;
    syncActions();
    if (isDirty()) updatePreview();
    form.addEventListener('input', event => {
      syncActions();
      if ([hourly, daily, enabled].includes(event.target)) updatePreview();
    });
    form.addEventListener('change', syncActions);
    reset.addEventListener('click', event => {
      event.preventDefault();
      hourly.value = hourly.dataset.saved;
      daily.value = daily.dataset.saved;
      enabled.checked = savedActive;
      reason.value = '';
      effective.value = '';
      // The date picker also listens for form resets to refresh its trigger label.
      form.dispatchEvent(new Event('reset'));
      syncActions();
      updatePreview();
    });
    root.addEventListener('mypark:page-replacing', () => {
      clearTimeout(previewTimer);
      previewRequest?.abort();
    }, { once: true });

    root.addEventListener('click', async event => {
      const link = event.target.closest('.business-tabs a');
      if (!link || !isDirty() || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      if (!await canLeave()) return;
      allowNavigation = true;
      link.click();
      allowNavigation = false;
    });
    root.querySelector('.business-section-picker')?.addEventListener('submit', async event => {
      if (!isDirty()) return;
      event.preventDefault();
      if (!await canLeave()) return;
      allowNavigation = true;
      event.target.requestSubmit(event.submitter);
      allowNavigation = false;
    });
  }

  mount(document.querySelector('[data-ajax-page="business"]') ?? document);
  document.addEventListener('mypark:page-updated', event => mount(event.detail.root));
  window.addEventListener('beforeunload', event => {
    if (!isDirty()) return;
    event.preventDefault();
    event.returnValue = '';
  });
})();
