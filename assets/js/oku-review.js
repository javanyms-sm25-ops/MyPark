(() => {
  'use strict';

  const queue = document.getElementById('oku-verification');
  const panel = document.getElementById('oku-rejection-panel');
  if (!queue || !panel) return;

  const form = panel.querySelector('form');
  const reason = form.elements.namedItem('reason_code');
  const details = form.elements.namedItem('reason_details');
  const submission = form.elements.namedItem('submission_id');
  const status = form.elements.namedItem('oku_status');
  const member = panel.querySelector('[data-oku-rejection-member]');
  const empty = panel.querySelector('[data-oku-rejection-empty]');
  const fields = panel.querySelector('.ops-oku-rejection-fields');
  const actions = panel.querySelector('.ops-oku-rejection-actions');
  const optionalLabel = panel.querySelector('[data-oku-details-optional]');
  const requiredLabel = panel.querySelector('[data-oku-details-required]');
  const confirm = panel.querySelector('.ops-oku-rejection-confirm');
  const translate = window.MyParkLocale?.text ?? (message => message);

  function validateDetails() {
    const custom = reason.value === 'other';
    details.required = custom;
    optionalLabel.hidden = custom;
    requiredLabel.hidden = !custom;
    const notes = details.value.trim();
    const prefix = custom ? '' : reason.selectedOptions[0].textContent.trim();
    const tooLong = notes && reason.value && [...prefix, ...notes].length + Number(!custom) > 500;
    details.setCustomValidity(tooLong || (custom && !notes)
      ? translate('Enter a rejection reason of 1 to 500 characters.')
      : '');
  }

  function clearReason() {
    reason.value = '';
    details.value = '';
  }

  function selectReview(row) {
    const id = row?.elements.namedItem('submission_id').value ?? '';
    if (submission.value !== id) {
      clearReason();
      submission.value = id;
    }
    queue.querySelector('.ops-oku-decision button[aria-current]')?.removeAttribute('aria-current');
    row?.querySelector('button[value="rejected"]').setAttribute('aria-current', 'true');
    status.value = queue.querySelector('select[name="oku-reviews_filter"]').value || 'all';
    member.textContent = row?.dataset.okuMember ?? '';
    member.hidden = !row;
    empty.hidden = Boolean(row);
    fields.hidden = actions.hidden = !row;
    reason.disabled = details.disabled = confirm.disabled = !row;
    validateDetails();
  }

  queue.addEventListener('submit', event => {
    if (!event.target.matches('.ops-oku-decision') || event.submitter?.value !== 'rejected') return;
    event.preventDefault();
    selectReview(event.target);
    reason.focus();
  });

  function syncSelection() {
    const rows = [...queue.querySelectorAll('.ops-oku-decision')];
    const currentRow = rows.find(row => row.elements.namedItem('submission_id').value === submission.value);
    selectReview(currentRow ?? rows[0]);
  }

  queue.addEventListener('mypark:table-updated', syncSelection);
  reason.addEventListener('change', validateDetails);
  details.addEventListener('input', validateDetails);
  queue.setAttribute('data-oku-rejection-enhanced', '');
  syncSelection();
})();
