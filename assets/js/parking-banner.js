(() => {
  const banner = document.querySelector('[data-parking-banner]');
  const source = banner?.querySelector('[data-banner-slides]');
  if (!source) return;

  const slides = JSON.parse(source.textContent);
  const photos = banner.querySelector('.parking-banner__photos');
  const caption = banner.querySelector('.parking-banner__caption');
  const controls = banner.querySelector('.parking-banner__controls');
  const toggle = banner.querySelector('[data-banner-toggle]');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const failed = new Set();
  let current = 0;
  let photo = photos.firstElementChild;
  let playing = !reducedMotion.matches;
  let changing = false;
  let timer;

  function schedule() {
    clearTimeout(timer);
    if (playing && !changing && !document.hidden && slides.length - failed.size > 1) {
      timer = setTimeout(() => change(1), 10000);
    }
  }

  function setPlaying(value) {
    playing = value;
    toggle.setAttribute('aria-label', playing ? toggle.dataset.pause : toggle.dataset.play);
    toggle.toggleAttribute('data-paused', !playing);
    schedule();
  }

  async function change(direction, manual = false) {
    if (changing) return;
    changing = true;
    clearTimeout(timer);
    try {
      for (let offset = 1; offset < slides.length; offset++) {
        const index = (current + offset * direction + slides.length) % slides.length;
        if (failed.has(index)) continue;

        const slide = slides[index];
        const next = new Image();
        next.className = 'parking-banner__photo';
        next.alt = '';
        next.src = slide.photo;
        try {
          await next.decode();
        } catch {
          failed.add(index);
          continue;
        }

        photos.append(next);
        let outgoing, incoming, captionOut;
        if (!reducedMotion.matches && !document.hidden && typeof next.animate === 'function') {
          const distance = (manual ? -direction : direction) * 100;
          const timing = { duration: 720, easing: 'ease-in-out', fill: 'both' };
          // Let the photos fade while they still cover the banner, as well as during the slide.
          outgoing = photo.animate([
            { translate: '0', opacity: 1 },
            { offset: .28, translate: '0', opacity: .58 },
            { translate: `${distance}%`, opacity: 0 },
          ], timing);
          incoming = next.animate([
            { translate: `${-distance}%`, opacity: 0 },
            { offset: .72, translate: '0', opacity: .62 },
            { translate: '0', opacity: 1 },
          ], timing);
          captionOut = caption.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 300, easing: 'ease-in', fill: 'forwards' });
          await Promise.allSettled([captionOut.finished]);
        }

        caption.setAttribute('aria-live', manual ? 'polite' : 'off');
        caption.textContent = slide.name;
        if (captionOut) {
          captionOut.cancel();
          const captionIn = caption.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 420, easing: 'ease-out' });
          await Promise.allSettled([outgoing.finished, incoming.finished, captionIn.finished]);
          outgoing.cancel();
          incoming.cancel();
        }
        photo.remove();
        photo = next;
        current = index;
        return;
      }
    } finally {
      changing = false;
      schedule();
    }
  }

  controls.querySelector('[data-banner-previous]').addEventListener('click', () => change(-1, true));
  controls.querySelector('[data-banner-next]').addEventListener('click', () => change(1, true));
  toggle.addEventListener('click', () => setPlaying(!playing));
  document.addEventListener('visibilitychange', schedule);
  reducedMotion.addEventListener('change', event => { if (event.matches) setPlaying(false); });
  setPlaying(playing);
  controls.hidden = false;
  toggle.hidden = false;
})();
