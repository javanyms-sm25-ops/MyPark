(() => {
  function mountShiftPlanner(root) {
    const form = root.querySelector('[data-shift-planner]');
    if (!form) return;

    const fields = form.elements;
    const translate = window.MyParkLocale?.text ?? (message => message);
    form.noValidate = true;
    const preset = fields.namedItem('preset');
    form.querySelector('[data-shift-template]').hidden = false;
    const timeNames = ['start_time', 'end_time', 'break_start', 'break_end'];
    const duration = form.querySelector('[data-shift-duration]');
    const hoursSummary = form.querySelector('[data-shift-hours-summary]');
    const selectedNames = form.querySelector('[data-shift-selected-names]');
    const checkboxes = [...form.querySelectorAll('input[name="days[]"]')];
    const employees = [...form.querySelectorAll('[data-shift-employee]')];
    const search = form.querySelector('[data-shift-employee-search]');
    const selected = form.querySelector('[data-shift-selected]');
    const noMatches = form.querySelector('[data-shift-search-empty]');
    const confirm = root.querySelector('[data-confirm-shifts]');
    const stale = root.querySelector('[data-stale-preview]');

    function invalidatePreview() {
      if (!confirm) return;
      confirm.hidden = true;
      stale.hidden = false;
    }

    form.addEventListener('input', event => {
      if (event.target.name) invalidatePreview();
    });
    form.addEventListener('change', event => {
      if (event.target.name) invalidatePreview();
    });

    function minutes(value) {
      if (!value) return null;
      const [hour, minute] = value.split(':').map(Number);
      return hour * 60 + minute;
    }

    function updateDuration() {
      const [startText, endText, lunchStart, lunchEnd] = timeNames.map(name => fields.namedItem(name).value);
      const [start, finish, breakStart, breakEnd] = [startText, endText, lunchStart, lunchEnd].map(minutes);
      const chosenDays = checkboxes.filter(input => input.checked);
      const weekdays = chosenDays.map(input => input.dataset.dayLabel).join(', ');
      const standard = preset.value !== 'custom' && preset.selectedOptions[0];
      const lunch = lunchStart && lunchEnd ? ' · ' + hoursSummary.dataset.lunch + ' ' + lunchStart + '–' + lunchEnd : '';
      hoursSummary.textContent = standard ? standard.textContent.trim() + ' · MYT'
        : weekdays + ' · ' + (startText || '—') + '–' + (endText || '—') + lunch + ' · MYT';
      const shiftEnd = finish < start ? finish + 1440 : finish;
      const from = breakStart < start ? breakStart + 1440 : breakStart;
      const to = breakEnd < start ? breakEnd + 1440 : breakEnd;
      duration.hidden = start === null || finish === null || shiftEnd <= start
        || ((breakStart !== null || breakEnd !== null)
          && (breakStart === null || breakEnd === null || from <= start || to <= from || to >= shiftEnd));
      if (duration.hidden) return;
      const net = shiftEnd - start - (breakStart === null ? 0 : to - from);
      duration.textContent = duration.dataset.hours.replace('{hours}', Math.floor(net / 60)).replace('{minutes}', net % 60)
        + (finish < start ? ' · ' + duration.dataset.overnight : '');
    }

    preset.addEventListener('change', () => {
      if (preset.value === 'custom') return;
      const { start, end, breakStart, breakEnd, days } = preset.selectedOptions[0].dataset;
      [start, end, breakStart, breakEnd].forEach((value, index) => { fields.namedItem(timeNames[index]).value = value; });
      checkboxes.forEach(input => { input.checked = days.split(',').includes(input.value); });
      updateDuration();
    });
    timeNames.forEach(name => fields.namedItem(name).addEventListener('input', () => {
      preset.value = 'custom';
      updateDuration();
    }));
    checkboxes.forEach(input => input.addEventListener('change', () => {
      preset.value = 'custom';
      updateDuration();
    }));

    function updateCount() {
      const chosen = employees.filter(row => row.querySelector('input').checked);
      selected.textContent = selected.dataset.label.replace('{count}', chosen.length);
      selectedNames.replaceChildren(...chosen.map(row => {
        const name = document.createElement('li');
        name.textContent = row.dataset.employeeName;
        return name;
      }));
      selectedNames.hidden = !chosen.length;
    }
    form.addEventListener('change', updateCount);
    search.addEventListener('input', () => {
      const term = search.value.trim().toLocaleLowerCase();
      employees.forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase().includes(term); });
      noMatches.hidden = employees.some(row => !row.hidden);
    });
    form.querySelector('[data-select-visible]').addEventListener('click', () => {
      employees.filter(row => !row.hidden).forEach(row => { row.querySelector('input').checked = true; });
      updateCount();
      invalidatePreview();
    });
    form.querySelector('[data-clear-staff]').addEventListener('click', () => {
      employees.forEach(row => { row.querySelector('input').checked = false; });
      updateCount();
      invalidatePreview();
    });

    const feedback = document.createElement('p');
    feedback.className = 'shift-field-error';
    feedback.id = 'shift-field-error';
    feedback.hidden = true;
    feedback.setAttribute('role', 'alert');
    form.append(feedback);
    let highlighted;

    function clearError() {
      if (!highlighted) return;
      highlighted.control.classList.remove('shift-invalid');
      if (highlighted.describedBy) highlighted.control.setAttribute('aria-describedby', highlighted.describedBy);
      else highlighted.control.removeAttribute('aria-describedby');
      highlighted.control.removeAttribute('aria-invalid');
      feedback.hidden = true;
      highlighted = null;
    }

    function showError(field, message, focus = false) {
      clearError();
      const control = document.getElementById(field.id + '-trigger') || field;
      highlighted = { control, describedBy: control.getAttribute('aria-describedby') };
      const group = control === search || checkboxes.includes(control);
      const container = control.closest(group ? 'fieldset' : 'label');
      if (container && !group) container.append(feedback);
      else (container ?? control).after(feedback);
      control.classList.add('shift-invalid');
      control.setAttribute('aria-invalid', 'true');
      control.setAttribute('aria-describedby', [highlighted.describedBy, feedback.id].filter(Boolean).join(' '));
      if (focus) {
        const hours = control.closest('[data-shift-hours]');
        if (hours) hours.open = true;
        control.focus();
      }
      feedback.hidden = false;
      feedback.textContent = translate(message);
    }

    const get = name => fields.namedItem(name);
    function firstError() {
      const from = get('date_from');
      const to = get('date_to');
      if (!get('lot_id').value) return [get('lot_id'), 'Choose a parking location'];
      if (!from.value || from.value < form.dataset.today) return [from, 'Choose a start date of today or later.'];
      if (!to.value || to.value < from.value) return [to, 'Choose an end date on or after the start date.'];
      const days = (to.valueAsNumber - from.valueAsNumber) / 86400000 + 1;
      if (days > 31) return [to, 'Choose a date range of no more than 31 days.'];
      const weekdays = new Set(checkboxes.filter(input => input.checked).map(input => Number(input.value) % 7));
      if (!weekdays.size) return [checkboxes[0], 'Select at least one working day.'];
      const start = get('start_time');
      const end = get('end_time');
      if (!start.value) return [start, 'Enter the shift start time.'];
      if (!end.value || start.value === end.value) return [end, 'Enter a shift end time different from the start time.'];
      const matchingDates = [];
      for (let day = from.valueAsNumber; day <= to.valueAsNumber; day += 86400000) {
        if (weekdays.has(new Date(day).getUTCDay())) matchingDates.push(day);
      }
      if (!matchingDates.length) return [checkboxes[0], 'No selected working days fall within this date range.'];
      const breakFrom = get('break_start');
      const breakTo = get('break_end');
      if (breakFrom.value && !breakTo.value) return [breakTo, 'Enter both lunch break times.'];
      if (breakTo.value && !breakFrom.value) return [breakFrom, 'Enter both lunch break times.'];
      if (breakFrom.value && duration.hidden) return [breakTo, 'Lunch break must start and end within the shift.'];
      const count = employees.filter(row => row.querySelector('input').checked).length;
      if (!count) return [search, 'Select at least one employee.'];
      if (count * matchingDates.length > 500) return [search, 'Review up to 500 shifts at a time.'];
      return null;
    }

    form.addEventListener('submit', event => {
      const error = firstError();
      if (error) {
        event.preventDefault();
        showError(...error, true);
      }
    });
    function refreshError() {
      if (!highlighted) return;
      const error = firstError();
      if (error) showError(...error);
      else clearError();
    }
    form.addEventListener('change', refreshError);
    form.querySelector('[data-select-visible]').addEventListener('click', refreshError);
    form.querySelector('[data-clear-staff]').addEventListener('click', refreshError);
    form.addEventListener('focusout', event => {
      const field = event.target;
      if (!timeNames.includes(field.name)) return;
      const error = firstError();
      if (error?.[0] === field) showError(...error);
    });

    updateDuration();
    updateCount();
    const replacement = root.querySelector('#shift-replacement');
    root.querySelectorAll('[data-replace-shift]').forEach(link => {
      link.addEventListener('click', event => {
        event.preventDefault();
        replacement.elements.replace_key.value = link.dataset.replaceShift;
        replacement.elements.replacement.focus();
      });
    });
    if (location.hash === '#shift-plan-preview') {
      const feedback = root.querySelector('[data-preview-error]') || root.querySelector('#shift-plan-title') || root.querySelector('#attendance-form-error');
      feedback?.focus();
    }
  }
  mountShiftPlanner(document);
  document.addEventListener('mypark:attendance-updated', event => mountShiftPlanner(event.detail.root));
})();
