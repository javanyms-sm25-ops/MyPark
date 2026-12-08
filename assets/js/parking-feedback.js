(() => {
  'use strict';
  const dialog = document.getElementById('parking-feedback-dialog');
  if (!dialog) return;
  const form = dialog.querySelector('form');
  const submit = form.querySelector('[type="submit"]');
  const close = dialog.querySelector('[data-feedback-close]');
  const error = dialog.querySelector('[role="alert"]');
  const label = submit.textContent;
  const failureMessage = window.MyParkLocale?.text('Could not save your review. Please try again.')
    ?? 'Could not save your review. Please try again.';
  let pending = false;
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
  if (typeof dialog.showModal === 'function') {
    dialog.close();
    dialog.showModal();
  }
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (pending || !form.reportValidity()) return;
    const data = new FormData(form);
    pending = true;
    submit.disabled = close.disabled = true;
    submit.textContent = submit.dataset.busyLabel;
    form.setAttribute('aria-busy', 'true');
    error.hidden = true;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);
    try {
      const response = await fetch(form.getAttribute('action'), {
        method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store',
        headers: { 'X-MyPark-Feedback': '1' }, signal: controller.signal,
      });
      if (!response.headers.get('Content-Type')?.includes('application/json')) throw new Error(failureMessage);
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || failureMessage);
      dialog.close();
      window.MyParkToast?.show?.(result.message, 'success');
    } catch (failure) {
      error.textContent = failure instanceof TypeError || failure.name === 'AbortError' ? failureMessage : failure.message;
      error.hidden = false;
    } finally {
      clearTimeout(timer);
      pending = false;
      submit.disabled = close.disabled = false;
      submit.textContent = label;
      form.removeAttribute('aria-busy');
    }
  });
})();
