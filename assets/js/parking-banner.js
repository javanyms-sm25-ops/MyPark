(() => {
  const banner = document.querySelector('[data-parking-banner]');
  if (!banner) return;

  const header = document.querySelector('.site-header');
  if (header && 'ResizeObserver' in window) {
    const updateScrollOffset = () => {
      const stickyTop = Number.parseFloat(getComputedStyle(header).top) || 0;
      banner.style.setProperty('--parking-banner-scroll-offset', `${Math.ceil(header.offsetHeight + stickyTop + 8)}px`);
    };
    updateScrollOffset();
    new ResizeObserver(updateScrollOffset).observe(header, { box: 'border-box' });
  }

  const source = banner.querySelector('[data-banner-slides]');
  if (!source) return;

  const photos = banner.querySelector('.parking-banner__photos');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const slides = JSON.parse(source.textContent);
  const caption = banner.querySelector('.parking-banner__caption');
  const location = caption.querySelector('.slide-location');
  const controls = banner.querySelector('.parking-banner__controls');
  const slideDelay = 5000;
  const fadeDuration = 400;
  let activeSlide = photos.firstElementChild;
  let current = 0;
  let readyCount = 0;
  let playing = !reducedMotion.matches;
  let changing = false;
  let queuedDirection = 0;
  let timer;

  async function prepareSlide(slide) {
    const photo = new Image();
    photo.className = 'parking-banner__photo';
    photo.alt = '';
    photo.src = slide.photo;
    try {
      await photo.decode();
    } catch {
      return null;
    }

    const frame = document.createElement('div');
    frame.className = 'parking-banner__slide';
    frame.append(photo);
    return frame;
  }

  const prepared = slides.map((slide, index) => index === 0 ? activeSlide : prepareSlide(slide));

  function schedule() {
    clearInterval(timer);
    if (playing && !document.hidden && readyCount > 1) {
      timer = setInterval(() => change(1), slideDelay);
    }
  }

  function stopPlaying() {
    playing = false;
    clearInterval(timer);
  }

  async function change(direction, manual = false) {
    if (manual) stopPlaying();
    if (changing) {
      if (manual) queuedDirection = direction;
      return;
    }
    changing = true;
    try {
      for (let offset = 1; offset < slides.length; offset++) {
        const index = (current + offset * direction + slides.length) % slides.length;
        const nextSlide = await prepared[index];
        if (!nextSlide) continue;

        const previousSlide = activeSlide;
        activeSlide = nextSlide;
        current = index;
        caption.setAttribute('aria-live', manual ? 'polite' : 'off');
        location.textContent = slides[index].name;
        photos.append(nextSlide);
        if (!reducedMotion.matches && !document.hidden && typeof nextSlide.animate === 'function') {
          const fade = nextSlide.animate([{ opacity: 0 }, { opacity: 1 }], { duration: fadeDuration, fill: 'both' });
          await Promise.allSettled([fade.finished]);
          previousSlide.remove();
          fade.cancel();
        } else {
          previousSlide.remove();
        }
        return;
      }
    } finally {
      changing = false;
      if (queuedDirection) {
        const direction = queuedDirection;
        queuedDirection = 0;
        void change(direction, true);
      }
    }
  }

  controls.querySelector('[data-banner-previous]').addEventListener('click', () => change(-1, true));
  controls.querySelector('[data-banner-next]').addEventListener('click', () => change(1, true));
  banner.addEventListener('focusin', stopPlaying, { once: true });
  document.addEventListener('visibilitychange', schedule);
  reducedMotion.addEventListener('change', event => { if (event.matches) stopPlaying(); });
  controls.hidden = false;
  Promise.all(prepared).then(loaded => {
    readyCount = loaded.filter(Boolean).length;
    schedule();
  });
})();
