(() => {
  'use strict';

  const chart = document.querySelector('.rewards-chart');
  const plot = chart?.querySelector('.rewards-chart-scroll');
  if (!plot) return;

  const range = chart.querySelector('[data-rewards-range]');
  const list = chart.querySelector('.rewards-bars');
  const columns = [...list.children];
  const tooltip = chart.querySelector('.rewards-tooltip');
  let active;

  function dismiss() {
    active?.removeAttribute('data-active');
    active = null;
    tooltip.hidden = true;
  }

  function position() {
    if (!active) return;
    const area = chart.getBoundingClientRect();
    const view = plot.getBoundingClientRect();
    const bar = active.querySelector('.rewards-bar').getBoundingClientRect();
    const left = Math.max(area.left, view.left, 0) + 8;
    const right = Math.min(area.right, view.right, document.documentElement.clientWidth) - 8;
    if (bar.right < left || bar.left > right || area.bottom <= 0 || area.top >= innerHeight) {
      dismiss();
      return;
    }
    tooltip.style.maxWidth = Math.max(0, right - left) + 'px';
    const width = tooltip.offsetWidth;
    const height = tooltip.offsetHeight;
    const top = Math.max(area.top + 8, 8);
    const bottom = Math.min(area.bottom - 8, innerHeight - 8);
    const after = bar.right + 8;
    const before = bar.left - width - 8;
    const x = after + width <= right ? after : before >= left ? before
      : Math.max(left, Math.min(right - width, (bar.left + bar.right - width) / 2));
    const y = Math.max(top, Math.min(bottom - height, bar.top - 16));
    tooltip.style.left = x - area.left - chart.clientLeft + 'px';
    tooltip.style.top = y - area.top - chart.clientTop + 'px';
  }

  function show(event) {
    const button = event.target.closest('[data-rewards-bar]');
    if (!button || button === active) return;
    dismiss();
    active = button;
    active.setAttribute('data-active', '');
    tooltip.querySelector('span').textContent = button.dataset.member;
    tooltip.querySelector('strong').textContent = button.dataset.points;
    tooltip.hidden = false;
    position();
  }

  plot.addEventListener('pointerover', event => {
    if (event.pointerType === 'mouse') show(event);
  });
  plot.addEventListener('focusin', show);
  plot.addEventListener('click', show);
  document.addEventListener('pointerdown', event => {
    if (!event.target.closest('[data-rewards-bar]')) dismiss();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') dismiss();
  });
  window.addEventListener('scroll', position, { capture: true, passive: true });
  window.addEventListener('resize', position);
  if (!range) return;

  range.hidden = false;
  range.addEventListener('click', event => {
    const button = event.target.closest('[data-rewards-limit]');
    if (!button || button.getAttribute('aria-pressed') === 'true') return;
    const limit = Number(button.dataset.rewardsLimit);
    dismiss();
    range.querySelector('[aria-pressed="true"]').setAttribute('aria-pressed', 'false');
    button.setAttribute('aria-pressed', 'true');
    range.toggleAttribute('data-expanded', limit === 10);
    columns.forEach((column, index) => { column.hidden = index >= limit; });
    list.style.setProperty('--reward-columns', Math.min(columns.length, limit));
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
      list.animate([{ opacity: .55, transform: 'translateY(3px)' }, { opacity: 1, transform: 'none' }],
        { duration: 220, easing: 'ease-out' });
    }
  });
})();
