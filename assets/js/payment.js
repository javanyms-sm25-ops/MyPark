/* Keep final payment actions pending for two seconds before sending them. */
(() => {
  'use strict';
  const pending = new Map();
  const regions = new Set();
  const timers = new Map();
  const translate = message => window.MyParkLocale?.text(message) ?? message;

  function wait() {
    return new Promise(resolve => {
      const timer = window.setTimeout(() => {
        timers.delete(timer);
        resolve(true);
      }, 2000);
      timers.set(timer, resolve);
    });
  }

  function restore(button, state) {
    button.replaceChildren(...state.children);
    button.disabled = state.disabled;
    button.style.minInlineSize = state.width;
    button.style.minBlockSize = state.height;
    button.classList.remove('payment-processing');
    button.removeAttribute('aria-busy');
    state.region.removeAttribute('aria-busy');
    for (const [control, disabled] of state.controls) control.disabled = disabled;
    for (const [field, readOnly] of state.fields) field.readOnly = readOnly;
    regions.delete(state.region);
    pending.delete(button);
  }

  async function run(button, action, { region = button, controls = [], retain = false } = {}) {
    if (pending.has(button) || regions.has(region)) return false;
    const rect = button.getBoundingClientRect();
    const state = {
      region, children: [...button.childNodes], disabled: button.disabled,
      width: button.style.minInlineSize, height: button.style.minBlockSize,
      controls: controls.map(control => [control, control.disabled]),
      fields: [...(region instanceof HTMLFormElement ? region.elements : region.querySelectorAll('input, textarea'))]
        .filter(field => 'readOnly' in field).map(field => [field, field.readOnly]),
    };
    pending.set(button, state);
    regions.add(region);
    button.style.minInlineSize = rect.width + 'px';
    button.style.minBlockSize = rect.height + 'px';
    button.disabled = true;
    button.classList.add('payment-processing');
    button.setAttribute('aria-busy', 'true');
    region.setAttribute('aria-busy', 'true');
    for (const [control] of state.controls) control.disabled = true;
    for (const [field] of state.fields) field.readOnly = true;
    const spinner = document.createElement('span');
    spinner.className = 'payment-spinner';
    spinner.setAttribute('aria-hidden', 'true');
    const label = document.createElement('span');
    label.textContent = translate('Processing payment…');
    button.replaceChildren(spinner, label);
    let completed = false;
    try {
      if (!await wait()) return false;
      await action();
      completed = true;
      return true;
    } finally {
      if (!completed || !retain) restore(button, state);
    }
  }

  function submit(form, button, options = {}) {
    const controls = [...new Set([
      ...form.querySelectorAll('button'),
      ...(button.closest('dialog')?.querySelectorAll('button') ?? []),
      ...(options.controls ?? []),
    ])].filter(control => control !== button);
    return run(button, () => {
      // A disabled submitter is omitted by native form submission.
      if (button.name) {
        const value = document.createElement('input');
        value.type = 'hidden';
        value.name = button.name;
        value.value = button.value;
        form.append(value);
      }
      HTMLFormElement.prototype.submit.call(form);
    }, { region: form, ...options, controls, retain: true });
  }

  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !form.matches('[data-payment-submit]')) return;
    event.preventDefault();
    const button = event.submitter ?? form.querySelector('button:not([type="button"])');
    if (button) submit(form, button).catch(error => console.error('Payment submission failed.', error));
  });

  window.addEventListener('pagehide', () => {
    for (const [timer, resolve] of timers) {
      clearTimeout(timer);
      resolve(false);
    }
    timers.clear();
  });
  window.addEventListener('pageshow', () => {
    for (const [button, state] of pending) restore(button, state);
  });

  window.MyParkPayment = { run, submit, wait };
})();
