(() => {
  const t = window.MyParkLocale?.text ?? (key => key);
  const el = (tag, text, className) => {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
  };
  const money = new Intl.NumberFormat('en-MY', { style: 'currency', currency: 'MYR' });
  const date = new Intl.DateTimeFormat(document.documentElement.lang || 'en-MY', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kuala_Lumpur',
  });
  const durationLabels = {
    1: '24 hours', 3: '3 days', 7: '7 days', 14: '14 days', 30: '30 days',
    custom: 'Custom date and time (MYT)', settlement: 'Until outstanding amount is fully settled', manual: 'Until manually unblocked',
  };
  const financial = new Set(['unpaid', 'overdue', 'payments']);
  const timestamp = value => value ? date.format(value * 1000) + ' MYT' : t('Not recorded');
  const duration = item => item.until ? timestamp(item.until) : t(durationLabels[item.duration] ?? durationLabels.manual);

  function assessment(panel, account, data) {
    const profile = el('div', '', 'restriction-profile');
    if (account.avatar_url) {
      const photo = el('img');
      photo.src = account.avatar_url;
      photo.alt = '';
      profile.append(photo);
    }
    const identity = el('div');
    const status = account.status[0].toUpperCase() + account.status.slice(1);
    identity.append(el('strong', account.name), el('span', account.email), el('span', t(account.role_label) + ' · ' + t(status)));
    profile.append(identity);
    panel.append(profile, el('h3', t('Account assessment')));
    const compounds = data.compounds;
    const total = compounds.reduce((sum, item) => sum + item.amount, 0);
    const overdue = compounds.filter(item => item.overdue).length;
    const metrics = el('dl', '', 'restriction-metrics');
    for (const [label, value] of [
      ['Unpaid compounds', compounds.length], ['Overdue parking compounds', overdue],
      ['Outstanding parking payments', money.format(0)], ['Total outstanding', money.format(total / 100)],
    ]) {
      const metric = el('div');
      metric.append(el('dt', t(label)), el('dd', String(value)));
      metrics.append(metric);
    }
    panel.append(metrics);
    if (!compounds.length) {
      panel.append(el('p', t('No outstanding compounds or parking payments.')));
    } else {
      panel.append(el('p', t('Compound matches use the member’s saved plates. Verify the records before restricting access.')));
      const container = el('div', '', 'restriction-table');
      const table = el('table');
      table.setAttribute('aria-label', t('Related compound records'));
      const heading = table.createTHead().insertRow();
      for (const key of ['Compound number', 'Amount', 'Due date', 'Status']) {
        const th = el('th', t(key));
        th.scope = 'col';
        heading.append(th);
      }
      const body = table.createTBody();
      compounds.forEach((compound, index) => {
        const row = body.insertRow();
        row.hidden = index >= 3;
        for (const value of [compound.code, money.format(compound.amount / 100), timestamp(compound.due), t(compound.overdue ? 'Overdue' : 'Unpaid')]) {
          row.insertCell().textContent = value;
        }
      });
      container.append(table);
      panel.append(container);
      if (compounds.length > 3) {
        const all = el('button', t('View all'), 'btn-secondary');
        all.type = 'button';
        all.addEventListener('click', () => {
          Array.from(body.rows).forEach(row => { row.hidden = false; });
          all.hidden = true;
        });
        panel.append(all);
      }
    }
    for (const item of data.restrictions) {
      const detail = el('p');
      detail.textContent = [item.reason, item.remarks, timestamp(item.started), duration(item),
        item.compounds?.length ? money.format(item.outstanding / 100) : ''].filter(Boolean).join(' · ');
      panel.append(detail);
    }
    if (data.history?.length) {
      const history = el('details');
      history.append(el('summary', t('Change history')));
      for (const item of data.history) {
        history.append(el('p', [timestamp(item.recorded_at), item.action, item.restriction.reason,
          item.previous + ' / ' + item.status, item.explanation].filter(Boolean).join(' · ')));
      }
      panel.append(history);
    }
  }

  function formFields(panel, data, removing, status) {
    const remarks = el('textarea');
    remarks.name = 'reason';
    remarks.maxLength = 500;
    remarks.rows = 2;
    let sync = () => {};
    if (removing) {
      const label = el('label', t('Restriction to remove'));
      const select = el('select');
      select.name = 'restriction_id';
      const items = data.restrictions.filter(item => status === 'blocked' ? item.id === 'login' : item.id !== 'login');
      for (const item of items) {
        const option = el('option', item.reason + ' · ' + timestamp(item.started));
        option.value = item.id;
        option.disabled = item.outstanding > 0;
        select.append(option);
      }
      label.append(select);
      panel.append(label);
      if (!items.some(item => item.outstanding === 0)) {
        panel.append(el('p', t('Settle the linked compounds before removing this restriction.')));
        return null;
      }
      remarks.required = true;
      remarks.minLength = 5;
    } else {
      const group = el('fieldset', '', 'restriction-reasons');
      group.append(el('legend', t('Reason for restriction')));
      const overdue = data.compounds.some(item => item.overdue);
      const suggested = overdue ? 'overdue' : data.compounds.length ? 'unpaid' : '';
      const durationLabel = el('label', t('Restriction duration'), 'restriction-duration-field');
      const select = el('select');
      select.name = 'duration';
      select.dataset.selectSearch = 'off';
      for (const [value, label] of Object.entries(durationLabels)) {
        const option = el('option', t(label));
        option.value = value;
        select.append(option);
      }
      durationLabel.append(select);
      const settlementOption = select.querySelector('[value="settlement"]');
      const customLabel = el('label', t('Effective until (MYT)'), 'restriction-duration-field');
      const custom = el('input');
      custom.type = 'datetime-local';
      custom.name = 'until';
      customLabel.append(custom);
      const info = el('p', t('Access is restored after linked payments are verified.'), 'restriction-restoration');
      for (const [key, [name, description]] of Object.entries(data.reasons)) {
        const card = el('label', '', 'restriction-reason');
        const radio = el('input');
        radio.type = 'radio';
        radio.name = 'reason_code';
        radio.value = key;
        radio.disabled = key === 'payments' || (key === 'overdue' && !overdue) || (key === 'unpaid' && !data.compounds.length);
        radio.checked = key === suggested;
        radio.required = true;
        const copy = el('span');
        copy.append(el('strong', name), el('small', description));
        if (key === suggested) copy.append(el('small', t('Suggested from recorded compounds')));
        card.append(radio, copy);
        group.append(card);
      }
      const update = (recommend = false) => {
        const reason = group.querySelector(':checked')?.value;
        const allowSettlement = financial.has(reason);
        settlementOption.disabled = !allowSettlement;
        settlementOption.hidden = !allowSettlement;
        if (recommend || (!allowSettlement && select.value === 'settlement')) select.value = allowSettlement ? 'settlement' : '1';
        customLabel.hidden = select.value !== 'custom';
        custom.disabled = customLabel.hidden;
        custom.required = !custom.disabled;
        info.hidden = select.value !== 'settlement';
        remarks.required = reason === 'other';
        remarks.minLength = remarks.required ? 5 : 0;
      };
      group.addEventListener('change', () => update(true));
      select.addEventListener('change', () => update());
      panel.append(group, durationLabel, customLabel, info);
      sync = () => update(true);
    }
    const label = el('label', t(removing ? 'Reason for manual unblocking' : 'Additional remarks visible to the account holder'));
    label.append(remarks);
    panel.append(label);
    sync();
    return panel;
  }

  window.MyParkAccountRestriction = async function (account, removing, origin, load, save) {
    const dialog = el('dialog', '', 'ops-dialog restriction-dialog');
    const heading = el('h2', t(removing ? 'Unblock account' : 'Restrict account'));
    heading.id = 'restriction-dialog-title';
    dialog.setAttribute('aria-labelledby', heading.id);
    const form = el('form');
    const status = el('p', t('Loading account assessment…'));
    status.setAttribute('role', 'status');
    const body = el('div', '', 'restriction-grid');
    const left = el('section');
    const right = el('section');
    body.append(left, right);
    const footer = el('footer', '', 'restriction-footer');
    const cancel = el('button', t('Cancel'), 'btn-secondary');
    cancel.type = 'button';
    cancel.addEventListener('click', () => dialog.close());
    const submit = el('button', t(removing ? 'Confirm unblock' : 'Confirm restriction'), 'btn');
    submit.type = 'submit';
    submit.disabled = true;
    footer.append(cancel, submit);
    form.append(heading, status, body, footer);
    dialog.append(form);
    document.body.append(dialog);
    dialog.showModal();
    cancel.focus();
    const controller = new AbortController();
    dialog.addEventListener('close', () => { controller.abort(); dialog.remove(); (origin.isConnected ? origin : document.querySelector('[data-record-action="' + account.id + '"]') ?? document.querySelector('.ops-search input'))?.focus(); }, { once: true });
    let assessmentVersion = '';
    try {
      const data = await load(controller.signal);
      if (!dialog.open) return;
      assessmentVersion = data.assessment_version;
      assessment(left, account, data);
      submit.disabled = !formFields(right, data, removing, account.status);
      status.hidden = true;
    } catch (error) {
      if (!dialog.open) return;
      status.setAttribute('role', 'alert');
      status.textContent = error.message;
    }
    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      const values = Object.fromEntries(new FormData(form));
      try {
        await save({ ...values, assessment_version: assessmentVersion });
        dialog.close();
      } catch (error) {
        status.hidden = false;
        status.setAttribute('role', 'alert');
        status.textContent = error.message;
        submit.disabled = false;
      }
    });
  };
})();
