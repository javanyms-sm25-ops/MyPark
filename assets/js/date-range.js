/* UTC arithmetic keeps the dates unchanged across browser time zones. */
(() => {
  'use strict';

  const dialog = document.getElementById('date-range-picker');
  const template = document.getElementById('date-range-trigger-template');
  if (!template || typeof dialog?.showModal !== 'function') return;

  const translate = window.MyParkLocale?.text ?? (message => message);
  const days = dialog.querySelector('[data-calendar-days]');
  const weekdays = dialog.querySelector('[data-calendar-week]');
  const monthLabel = dialog.querySelector('#date-range-month');
  const monthButton = dialog.querySelector('[data-calendar-month]');
  const yearButton = dialog.querySelector('[data-calendar-year]');
  const title = dialog.querySelector('#date-range-title');
  const calendarTitle = title.textContent;
  const periodView = dialog.querySelector('#date-range-period-picker');
  const periodChoices = dialog.querySelector('[data-period-choices]');
  const periodTrack = dialog.querySelector('[data-period-track]');
  const periodWindow = 12;
  const previous = dialog.querySelector('[data-calendar-prev]');
  const next = dialog.querySelector('[data-calendar-next]');
  const selection = dialog.querySelector('[data-range-selection]');
  const instruction = dialog.querySelector('[data-range-instruction]');
  const clear = dialog.querySelector('[data-range-clear]');
  const apply = dialog.querySelector('[data-range-apply]');
  const rangeApplyLabel = apply.textContent;
  const rangeClearLabel = clear.textContent;
  const timeField = dialog.querySelector('[data-calendar-time-field]');
  const timeInput = dialog.querySelector('[data-calendar-time]');
  const timeButton = dialog.querySelector('[data-calendar-time-open]');
  const datePart = value => parseDay(value.split('T')[0]);
  const dayLength = 86400000;
  function parseDay(value) {
    const day = Date.parse(value + 'T00:00:00Z');
    return Number.isFinite(day) ? day : null;
  }
  const isoDay = day => day === null ? '' : new Date(day).toISOString().slice(0, 10);
  const today = parseDay(dialog.dataset.today);
  const locale = document.documentElement.lang || 'en-MY';
  const formatter = options => new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' });
  const dateLabel = formatter({ day: 'numeric', month: 'short', year: 'numeric' });
  const fullDateLabel = formatter({ dateStyle: 'full' });
  const monthAndYear = formatter({ month: 'long', year: 'numeric' });
  const monthName = formatter({ month: 'long' });
  const yearNumber = new Intl.NumberFormat(locale, { useGrouping: false });
  const weekdayName = formatter({ weekday: 'short' });
  let view;
  let opener;
  let start;
  let end;
  let choosingEnd;
  let displayedMonth;
  let periodOpener;
  let periodWheel;
  let periodScrollTimer;
  let periodOpenedByHover = false;
  let periodHoverTimer;

  function monthStart(day, offset = 0) {
    const date = new Date(day);
    date.setUTCDate(1);
    date.setUTCMonth(date.getUTCMonth() + offset);
    return date.getTime();
  }

  if (monthAndYear.formatToParts(today).find(part => part.type === 'month' || part.type === 'year').type === 'year') {
    monthButton.parentElement.before(yearButton.parentElement);
  }

  function periodValue(day, byYear) {
    const date = new Date(day);
    const year = date.getUTCFullYear();
    return byYear ? year : year * 12 + date.getUTCMonth();
  }

  function periodMonth(value, byYear) {
    const date = new Date(displayedMonth);
    if (byYear) date.setUTCFullYear(value);
    else date.setUTCMonth(date.getUTCMonth() + value - periodValue(displayedMonth, false));
    return Math.max(view.earliest, Math.min(date.getTime(), view.latest));
  }

  function preparePeriodWheel() {
    const byYear = periodOpener === yearButton;
    const earliest = periodValue(view.earliest, byYear);
    const latest = periodValue(view.latest, byYear);
    const rowHeight = parseFloat(getComputedStyle(periodChoices).getPropertyValue('--period-row-height'));
    const padding = (periodChoices.clientHeight - rowHeight) / 2;
    periodWheel = { byYear, earliest, latest, rowHeight, padding, firstRow: Infinity, lastRow: -Infinity };
    periodTrack.style.height = (latest - earliest) * rowHeight + periodChoices.clientHeight + 'px';
  }

  function renderPeriodRows(selected) {
    const wheel = periodWheel;
    const first = Math.max(wheel.earliest, selected - 3);
    const last = Math.min(wheel.latest, selected + 3);
    let restoreFocus = false;
    // Keep the full scroll height while drawing only the rows near the viewport.
    if (first < wheel.firstRow || last > wheel.lastRow) {
      restoreFocus = periodTrack.contains(document.activeElement);
      wheel.firstRow = Math.max(wheel.earliest, selected - 8);
      wheel.lastRow = Math.min(wheel.latest, selected + 8);
      const rows = document.createDocumentFragment();
      for (let value = wheel.firstRow; value <= wheel.lastRow; value++) {
        const row = document.createElement('button');
        row.type = 'button';
        row.dataset.periodValue = value;
        row.tabIndex = -1;
        row.style.insetBlockStart = wheel.padding + (value - wheel.earliest) * wheel.rowHeight + 'px';
        if (wheel.byYear) {
          row.textContent = yearNumber.format(value);
        } else {
          const month = periodMonth(value, false);
          row.textContent = monthName.format(month);
          row.setAttribute('aria-label', monthAndYear.format(month));
        }
        rows.append(row);
      }
      periodTrack.replaceChildren(rows);
      wheel.current = null;
    }

    const current = periodTrack.children[selected - wheel.firstRow];
    if (wheel.current !== current) {
      if (wheel.current) {
        wheel.current.removeAttribute('aria-current');
        wheel.current.tabIndex = -1;
      }
      current.setAttribute('aria-current', 'true');
      current.tabIndex = 0;
      wheel.current = current;
    }
    if (restoreFocus) current.focus({ preventScroll: true });
    return current;
  }

  function refreshPeriodPicker() {
    clearTimeout(periodScrollTimer);
    const value = periodValue(displayedMonth, periodWheel.byYear);
    periodChoices.scrollTop = (value - periodWheel.earliest) * periodWheel.rowHeight;
    return renderPeriodRows(value);
  }

  function closePeriodPicker(restoreFocus = false) {
    if (!periodOpener) return;
    clearTimeout(periodScrollTimer);
    clearTimeout(periodHoverTimer);
    periodOpenedByHover = false;
    periodView.hidden = true;
    periodOpener.setAttribute('aria-expanded', 'false');
    if (restoreFocus) periodOpener.focus({ preventScroll: true });
    periodOpener = null;
  }

  function openPeriodPicker(button, fromHover = false) {
    closePeriodPicker(fromHover && periodView.contains(document.activeElement));
    periodOpener = button;
    periodOpenedByHover = fromHover;
    button.setAttribute('aria-expanded', 'true');
    periodChoices.setAttribute('aria-label', button.dataset.pickerTitle);
    button.after(periodView);
    periodView.hidden = false;
    preparePeriodWheel();
    const current = refreshPeriodPicker();
    if (!fromHover) current.focus({ preventScroll: true });
  }

  [monthButton, yearButton].forEach(button => {
    const field = button.parentElement;
    field.addEventListener('pointerenter', event => {
      if (event.pointerType !== 'mouse' || event.buttons !== 0 || !dialog.open) return;
      clearTimeout(periodHoverTimer);
      if (periodOpener !== button) openPeriodPicker(button, true);
    });
    field.addEventListener('pointerleave', event => {
      if (event.pointerType !== 'mouse' || periodOpener !== button || !periodOpenedByHover) return;
      periodHoverTimer = setTimeout(() => closePeriodPicker(periodView.contains(document.activeElement)), 180);
    });

    button.addEventListener('click', () => {
      if (periodOpener !== button) {
        openPeriodPicker(button);
      } else if (periodOpenedByHover) {
        clearTimeout(periodHoverTimer);
        periodOpenedByHover = false;
        periodWheel.current.focus({ preventScroll: true });
      } else {
        closePeriodPicker(true);
      }
    });

    const byYear = button === yearButton;
    function nextPeriod(offset) {
      const value = periodValue(displayedMonth, byYear) + offset;
      if (value >= periodValue(view.earliest, byYear) && value <= periodValue(view.latest, byYear)) return value;
      return null;
    }

    function stepPeriod(value) {
      if (value === null) return;
      renderMonth(periodMonth(value, byYear));
      if (periodOpener) refreshPeriodPicker();
    }

    button.addEventListener('keydown', event => {
      if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
      event.preventDefault();
      stepPeriod(nextPeriod(event.key === 'ArrowUp' ? -1 : 1));
    });

    const wheelStep = 60;
    let wheelDistance = 0;
    let lastWheelTime = -Infinity;
    button.addEventListener('wheel', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || Math.abs(event.deltaY) <= Math.abs(event.deltaX)) return;
      if (periodOpener === button) {
        const units = [1, periodWheel.rowHeight, periodChoices.clientHeight];
        const position = periodChoices.scrollTop;
        const maximum = periodChoices.scrollHeight - periodChoices.clientHeight;
        if ((event.deltaY < 0 && position <= 0) || (event.deltaY > 0 && position >= maximum)) return;
        event.preventDefault();
        periodChoices.scrollTop += event.deltaY * units[event.deltaMode];
        return;
      }
      const direction = Math.sign(event.deltaY);
      const value = nextPeriod(direction);
      if (value === null) return;
      event.preventDefault();
      if (event.timeStamp - lastWheelTime > 180 || direction !== Math.sign(wheelDistance)) wheelDistance = 0;
      lastWheelTime = event.timeStamp;
      wheelDistance += event.deltaMode === 0 ? event.deltaY : direction * wheelStep;
      if (Math.abs(wheelDistance) < wheelStep) return;
      wheelDistance = 0;
      stepPeriod(value);
    }, { passive: false });
  });

  function selectPeriod(value, focusChoice = false) {
    const wheel = periodWheel;
    if (value !== periodValue(displayedMonth, wheel.byYear)) {
      renderMonth(periodMonth(value, wheel.byYear));
    }
    const current = refreshPeriodPicker();
    if (focusChoice) current.focus({ preventScroll: true });
  }

  periodChoices.addEventListener('click', event => {
    const choice = event.target.closest('[data-period-value]');
    if (choice) selectPeriod(Number(choice.dataset.periodValue), true);
  });
  periodChoices.addEventListener('scroll', () => {
    clearTimeout(periodScrollTimer);
    if (!periodOpener) return;
    const { byYear, earliest, latest, rowHeight } = periodWheel;
    const position = periodChoices.scrollTop / rowHeight;
    const value = Math.max(earliest, Math.min(latest, earliest + Math.round(position)));
    renderPeriodRows(value);
    if (value === periodValue(displayedMonth, byYear) && Math.abs(position - (value - earliest)) < .02) return;
    periodScrollTimer = setTimeout(() => selectPeriod(value, periodTrack.contains(document.activeElement)), 150);
  });
  dialog.addEventListener('click', event => {
    if (!event.composedPath().includes(periodView) && !event.target.closest('[data-calendar-month], [data-calendar-year]')) closePeriodPicker();
  });
  dialog.addEventListener('keydown', event => {
    if (event.key === 'Escape' && periodOpener) {
      event.preventDefault();
      closePeriodPicker(true);
    } else if (periodOpener && periodTrack.contains(event.target) && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
      event.preventDefault();
      const { earliest, latest, current } = periodWheel;
      const value = Number(current.dataset.periodValue) + (event.key === 'ArrowUp' ? -1 : 1);
      selectPeriod(Math.max(earliest, Math.min(latest, value)), true);
    } else if ((event.key === 'PageUp' || event.key === 'PageDown')
        && (event.target === yearButton || (periodOpener === yearButton && periodView.contains(event.target)))) {
      event.preventDefault();
      const offset = event.key === 'PageUp' ? -periodWindow : periodWindow;
      renderMonth(periodMonth(periodValue(displayedMonth, true) + offset, true));
      if (periodOpener) refreshPeriodPicker();
    }
  });

  function renderMonth(focusDay, moveFocus = false) {
    displayedMonth = monthStart(focusDay);
    const followingMonth = monthStart(displayedMonth, 1);
    monthLabel.textContent = monthAndYear.format(displayedMonth);
    const year = new Date(displayedMonth).getUTCFullYear();
    for (const [button, label] of [[monthButton, monthName.format(displayedMonth)], [yearButton, yearNumber.format(year)]]) {
      button.textContent = label;
      button.setAttribute('aria-label', button.dataset.pickerTitle + ' · ' + label);
    }
    previous.disabled = displayedMonth <= monthStart(view.earliest);
    next.disabled = followingMonth > view.latest;
    const cells = document.createDocumentFragment();
    const leadingBlanks = (new Date(displayedMonth).getUTCDay() + 6) % 7;
    for (let index = 0; index < leadingBlanks; index++) cells.append(document.createElement('span'));

    const first = start ?? end;
    const last = end ?? start;
    for (let day = displayedMonth; day < followingMonth; day += dayLength) {
      const button = document.createElement('button');
      const number = document.createElement('span');
      const inRange = first !== null && day >= first && day <= last;
      button.type = 'button';
      button.className = 'date-range-day';
      button.dataset.day = day;
      button.disabled = day < view.earliest || day > view.latest;
      button.tabIndex = day === focusDay ? 0 : -1;
      button.setAttribute('aria-label', fullDateLabel.format(day));
      button.setAttribute('aria-pressed', String(inRange));
      button.classList.toggle('is-in-range', inRange);
      button.classList.toggle('is-start', day === first);
      button.classList.toggle('is-end', day === last);
      number.textContent = new Date(day).getUTCDate();
      button.append(number);
      cells.append(button);
    }
    days.replaceChildren(cells);
    if (moveFocus) days.querySelector('[tabindex="0"]')?.focus();
  }

  function updateSelection(message) {
    const dates = [...new Set([start, end])].filter(day => day !== null);
    const empty = dates.length === 0;
    selection.hidden = empty;
    selection.textContent = dates.map(day => dateLabel.format(day)).join(' – ');
    instruction.hidden = !view.endInput;
    instruction.textContent = translate(message);
    const incompleteTime = view.withTime && (start === null || !timeInput.value);
    clear.hidden = empty || (!view.allowClear && Boolean(view.endInput || view.requireStart));
    if (view.withTime) timeField.toggleAttribute('data-time-empty', !timeInput.value);
    const tooLong = start !== null && end !== null && (end - start) / dayLength >= view.maxDays;
    if (tooLong) instruction.textContent = translate(view.limitMessage);
    const missingDate = (view.requireStart && start === null) || (view.requireEnd && end === null);
    apply.disabled = incompleteTime || tooLong || (missingDate && !(view.allowClear && empty));
  }

  function openCalendar(config, trigger, field) {
    if (dialog.open) return;
    const endInput = config.endInput?.disabled ? null : config.endInput;
    view = {
      ...config,
      endInput,
      requireEnd: Boolean(endInput && config.requireEnd),
      earliest: parseDay(config.startInput.min) ?? parseDay('0001-01-01'),
      latest: parseDay((endInput ?? config.startInput).max) ?? parseDay('9999-12-31'),
    };
    opener = trigger;
    start = datePart(config.startInput.value);
    if (timeField) {
      timeField.hidden = !config.withTime;
      timeInput.value = config.withTime ? config.startInput.value.slice(11) : '';
    }
    end = endInput ? parseDay(endInput.value) : null;
    choosingEnd = field === 'end' && (!view.requireStart || start !== null);
    title.textContent = endInput ? calendarTitle : translate(config.withTime ? 'Select date and time' : 'Select a date');
    apply.textContent = endInput ? rangeApplyLabel : translate(config.withTime ? 'Apply date and time' : 'Apply date');
    clear.textContent = config.withTime ? translate('Clear date and time') : rangeClearLabel;
    const preferred = (choosingEnd ? end ?? start : start ?? end) ?? today;
    updateSelection(choosingEnd ? 'Choose an end date.' : 'Choose a start date.');
    dialog.showModal();
    renderMonth(Math.max(view.earliest, Math.min(preferred, view.latest)));
    days.querySelector('[tabindex="0"]')?.focus({ preventScroll: true });
    dialog.scrollTop = 0;
  }

  function enhance(startInput, endInput, onApply, {
    requireBoth = false, allowClear = false, maxDays = Infinity, limitMessage = 'Choose a date range of no more than 31 days.',
  } = {}) {
    const config = {
      startInput,
      withTime: startInput.type === 'datetime-local' && Boolean(timeInput),
      endInput,
      onApply,
      allowClear,
      maxDays,
      limitMessage,
      requireStart: startInput.required || requireBoth,
      requireEnd: Boolean(endInput && (endInput.required || requireBoth)),
    };
    const fields = endInput ? [[startInput, 'start'], [endInput, 'end']] : [[startInput, 'start']];
    const controls = fields.map(([input, field]) => {
      const label = input.labels[0];
      const trigger = template.content.firstElementChild.cloneNode(true);
      const labelCopy = label.cloneNode(true);
      if (config.withTime) labelCopy.querySelector('small')?.remove();
      const labelText = labelCopy.textContent.trim();
      trigger.id = input.id + '-trigger';
      const description = input.getAttribute('aria-describedby');
      if (description) trigger.setAttribute('aria-describedby', description);
      label.htmlFor = trigger.id;
      input.after(trigger);
      input.hidden = true;
      trigger.addEventListener('click', () => openCalendar(config, trigger, field));
      input.addEventListener('invalid', event => {
        event.preventDefault();
        openCalendar(config, trigger, field);
      });
      return { input, trigger, labelText };
    });
    config.sync = () => {
      for (const { input, trigger, labelText } of controls) {
        const day = datePart(input.value);
        const text = day === null
          ? translate(config.withTime ? 'Select date and time' : 'Select a date')
          : dateLabel.format(day) + (config.withTime ? ' · ' + input.value.slice(11) : '');
        trigger.disabled = input.disabled;
        trigger.querySelector('span').textContent = text;
        trigger.setAttribute('aria-label', labelText + ': ' + text);
      }
    };
    for (const { input } of controls) input.addEventListener('input', config.sync);
    config.sync();
    return config.sync;
  }

  for (let index = 0; index < 7; index++) {
    const weekday = document.createElement('span');
    weekday.textContent = weekdayName.format(Date.UTC(2024, 0, 1 + index));
    weekdays.append(weekday);
  }

  days.addEventListener('click', event => {
    const button = event.target.closest('button[data-day]');
    if (!button || button.disabled) return;
    closePeriodPicker();
    const day = Number(button.dataset.day);
    if (!view.endInput) {
      start = day;
    } else if (choosingEnd) {
      end = start === null ? day : Math.max(day, start);
      if (start !== null) start = Math.min(day, start);
      choosingEnd = false;
    } else if (start === null && end !== null) {
      start = Math.min(day, end);
      end = Math.max(day, end);
    } else {
      start = day;
      end = null;
      choosingEnd = true;
    }
    updateSelection(choosingEnd ? 'Choose an end date.' : (start === null ? 'Choose a start date.' : 'Date range selected.'));
    renderMonth(day, true);
  });

  const arrowSteps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
  days.addEventListener('keydown', event => {
    const button = event.target.closest('button[data-day]');
    const step = arrowSteps[event.key];
    if (!button || typeof step !== 'number') return;
    event.preventDefault();
    const day = Number(button.dataset.day) + step * dayLength;
    if (day >= view.earliest && day <= view.latest) renderMonth(day, true);
  });

  [[previous, -1], [next, 1]].forEach(([control, offset]) => {
    control.addEventListener('click', () => {
      const day = Math.max(view.earliest, monthStart(displayedMonth, offset));
      renderMonth(day);
      if (control.disabled) days.querySelector('[tabindex="0"]')?.focus();
    });
  });

  function closeCalendar() {
    closePeriodPicker();
    dialog.close();
    opener?.focus();
  }
  dialog.querySelector('[data-range-cancel]').addEventListener('click', closeCalendar);
  timeInput?.addEventListener('input', () => updateSelection(''));
  if (timeButton && typeof timeInput?.showPicker === 'function') {
    timeButton.hidden = false;
    timeButton.addEventListener('click', () => {
      try { timeInput.showPicker(); } catch { timeInput.focus(); }
    });
  }
  clear.addEventListener('click', () => {
    if (view.withTime) {
      start = null;
      applySelection();
      return;
    }
    start = null;
    end = null;
    choosingEnd = false;
    updateSelection('Choose a start date.');
    renderMonth(Math.max(view.earliest, displayedMonth), true);
  });
  dialog.addEventListener('cancel', event => {
    event.preventDefault();
    if (periodOpener) closePeriodPicker(true);
    else closeCalendar();
  });
  function applySelection() {
    view.startInput.value = view.withTime && start !== null
      ? isoDay(start) + 'T' + timeInput.value
      : isoDay(start);
    if (view.endInput) view.endInput.value = isoDay(end);
    view.sync();
    view.startInput.dispatchEvent(new Event('change', { bubbles: true }));
    view.endInput?.dispatchEvent(new Event('change', { bubbles: true }));
    closeCalendar();
    view.onApply?.();
  }
  apply.addEventListener('click', applySelection);

  window.MyParkDateRange = { enhance };
  function mountDateFields(root) {
    root.querySelectorAll('input[type="date"][data-single-date], input[type="datetime-local"][data-single-date-time]').forEach(input => {
      const sync = enhance(input, null);
      input.form?.addEventListener('reset', () => queueMicrotask(sync));
    });
    root.querySelectorAll('form[data-date-range]').forEach(form => {
      const submit = form.querySelector('[data-date-range-submit]');
      const sync = enhance(
        form.querySelector('[data-date-range-start]'),
        form.querySelector('[data-date-range-end]'),
        submit ? () => form.requestSubmit(submit) : undefined,
        {
          requireBoth: form.hasAttribute('data-date-range-require-both'),
          allowClear: form.hasAttribute('data-date-range-allow-clear'),
          maxDays: Number(form.dataset.dateRangeMaxDays) || Infinity,
          limitMessage: form.dataset.dateRangeLimitMessage,
        }
      );
      form.addEventListener('reset', () => queueMicrotask(sync));
      if (submit && submit.dataset.dateRangeSubmit !== 'visible') submit.hidden = true;
      form.classList.add('has-date-picker');
    });
  }
  mountDateFields(document);
  document.addEventListener('mypark:attendance-updated', event => mountDateFields(event.detail.root));
  document.addEventListener('mypark:page-updated', event => mountDateFields(event.detail.root));
})();
