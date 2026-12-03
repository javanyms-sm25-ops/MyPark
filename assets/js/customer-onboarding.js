(async () => {
  const config = document.querySelector('[data-onboarding-config]');
  if (!config) return;

  async function save(container, action, step) {
    if (container.dataset.saving) return false;
    const error = container.querySelector('[data-onboarding-error]');
    error.hidden = true;
    container.dataset.saving = 'true';
    container.setAttribute('aria-busy', 'true');
    try {
      const body = new URLSearchParams({csrf: config.dataset.csrf, action});
      if (step) body.set('step', step);
      const response = await fetch(config.dataset.endpoint, {method: 'POST', body, signal: AbortSignal.timeout(12000)});
      if (!response.ok || !(await response.json()).ok) throw new Error();
      return true;
    } catch {
      error.hidden = false;
      container.querySelector('[data-onboarding-close]')?.removeAttribute('hidden');
      return false;
    } finally {
      delete container.dataset.saving;
      container.removeAttribute('aria-busy');
    }
  }

  const guide = document.querySelector('[data-guide]');
  if (guide && typeof guide.showModal === 'function') {
    let step = Number(guide.dataset.start);
    const sections = Array.from(guide.querySelectorAll('[data-guide-step]'));
    const next = guide.querySelector('[data-guide-next]');
    const back = guide.querySelector('[data-guide-back]');
    const meter = guide.querySelector('[data-guide-meter]');
    const progress = guide.querySelector('[data-guide-progress]');
    const trigger = document.querySelector('[data-onboarding-checklist] a[href*="guide="]') || document.querySelector('main');

    function show() {
      const section = sections[step - 1];
      sections.forEach(panel => { panel.hidden = panel !== section; });
      const title = section.querySelector('h2');
      guide.setAttribute('aria-labelledby', title.id);
      back.hidden = step === 1;
      next.textContent = ({1: next.dataset.start, 2: next.dataset.skip, 5: next.dataset.finish})[step] || next.dataset.next;
      meter.value = step;
      progress.textContent = config.dataset.stepText.replace('{step}', step).replace('{total}', sections.length);
      if (!guide.open) guide.showModal();
      guide.scrollTop = 0;
      title.focus({preventScroll: true});
    }

    async function move(newStep) {
      if (await save(guide, 'guide_step', newStep)) {
        step = newStep;
        show();
      }
    }

    next.addEventListener('click', async () => {
      if (step < sections.length) return move(step + 1);
      if (await save(guide, 'guide_finish')) location.assign('find_parking.php');
    });
    back.addEventListener('click', () => move(step - 1));
    async function dismiss() {
      if (await save(guide, 'guide_skip')) guide.close();
      else guide.querySelector('[data-onboarding-close]').focus();
    }
    guide.querySelector('[data-guide-skip]').addEventListener('click', dismiss);
    guide.addEventListener('cancel', event => {
      event.preventDefault();
      dismiss();
    });
    guide.querySelector('[data-onboarding-close]').addEventListener('click', () => guide.close());
    guide.addEventListener('close', () => {
      trigger?.focus({preventScroll: true});
      const url = new URL(location.href);
      if (url.searchParams.has('guide')) {
        url.searchParams.delete('guide');
        history.replaceState(history.state, '', url);
      }
    });
    guide.querySelectorAll('[data-guide-vehicle], [data-guide-finish]').forEach(link => {
      link.addEventListener('click', async event => {
        event.preventDefault();
        const finished = link.hasAttribute('data-guide-finish');
        if (await save(guide, finished ? 'guide_finish' : 'guide_step', finished ? null : step)) {
          location.assign(link.href);
        }
      });
    });
    show();
  }

  const checklist = document.querySelector('[data-onboarding-checklist]');
  checklist?.querySelector('[data-checklist-hide]').addEventListener('click', async () => {
    if (await save(checklist, 'hide_checklist')) {
      checklist.hidden = true;
      document.querySelector('main')?.focus({preventScroll: true});
    }
  });

  const tour = document.querySelector('[data-product-tour]');
  if (!tour) return;

  const root = document.documentElement;
  if (root.classList.contains('page-loading')) {
    await new Promise(resolve => {
      const observer = new MutationObserver(() => {
        if (!root.classList.contains('page-loading')) {
          observer.disconnect();
          resolve();
        }
      });
      observer.observe(root, {attributes: true, attributeFilter: ['class']});
    });
  }
  const candidates = Array.from(document.querySelectorAll(tour.dataset.selector));
  const visibleTarget = () => candidates.find(element =>
    element.getClientRects().length && getComputedStyle(element).visibility === 'visible');
  let target = visibleTarget();
  if (!target && candidates.length) {
    // A page can finish loading before its opening transition reveals the target.
    const deadline = performance.now() + 650;
    while (!target && performance.now() < deadline) {
      await new Promise(resolve => setTimeout(resolve, 50));
      target = visibleTarget();
    }
  }
  const focusAfterTour = document.querySelector('main');
  function closeTour() {
    tour.hidden = true;
    target?.classList.remove('product-tour-target');
    const url = new URL(location.href);
    url.searchParams.delete('tour');
    history.replaceState(history.state, '', url);
    focusAfterTour?.focus({preventScroll: true});
  }
  tour.hidden = false;
  if (target) {
    target.classList.add('product-tour-target');
    target.scrollIntoView({block: 'start', behavior: 'instant'});
  } else {
    tour.querySelector('[data-tour-missing]').hidden = false;
  }
  tour.querySelector('h2').focus({preventScroll: true});
  const tourStarted = save(tour, 'tour_step', tour.dataset.step);
  tour.querySelectorAll('[data-tour-next]').forEach(link => {
    link.addEventListener('click', async event => {
      event.preventDefault();
      await tourStarted;
      if (await save(tour, 'tour_step', link.dataset.tourNext)) location.assign(link.href);
    });
  });
  async function endTour(action) {
    await tourStarted;
    if (await save(tour, action)) closeTour();
  }
  tour.querySelectorAll('[data-tour-close]').forEach(button => {
    button.addEventListener('click', () => endTour('tour_' + button.dataset.tourClose));
  });
  tour.querySelector('[data-onboarding-close]').addEventListener('click', closeTour);
  document.addEventListener('keydown', event => {
    if (!tour.hidden && event.key === 'Escape' && tour.contains(document.activeElement)) {
      event.preventDefault();
      endTour('tour_skip');
    }
  });
})();

