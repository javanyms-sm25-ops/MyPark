(() => {
  'use strict';

  const dialog = document.querySelector('dialog#faq-editor');
  const trigger = document.querySelector('[data-open-faq-editor]');
  if (!trigger || typeof dialog?.showModal !== 'function') return;

  function openEditor() {
    if (!dialog.open) dialog.showModal();
    dialog.querySelector('[data-faq-form-error], #faq-question-en')?.focus({ preventScroll: true });
  }

  trigger.addEventListener('click', event => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openEditor();
  });
  dialog.querySelectorAll('[data-close-faq-editor]').forEach(link => {
    link.addEventListener('click', event => {
      if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      dialog.close();
    });
  });
  dialog.addEventListener('close', () => {
    if (dialog.open) return;
    const url = new URL(location.href);
    if (url.searchParams.get('edit') === 'new') {
      url.searchParams.delete('edit');
      if (url.hash === '#faq-editor') url.hash = '';
      history.replaceState(history.state, '', url);
    }
    trigger.focus({ preventScroll: true });
  });

  if (dialog.open) {
    dialog.close();
    openEditor();
  }
})();
