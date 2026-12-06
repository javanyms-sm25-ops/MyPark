(() => {
  'use strict';

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const detailZoom = 15;
  const duration = 950;
  const ease = value => value * value * (3 - 2 * value);

  function createCamera(canvas) {
    let frame = null;

    function cancel() {
      if (frame !== null) cancelAnimationFrame(frame);
      frame = null;
    }

    canvas.addEventListener('wheel', cancel, { passive: true });

    function focus(map, position, onComplete) {
      cancel();
      const start = map.getCenter()?.toJSON();
      const startZoom = map.getZoom() ?? detailZoom;
      const zoom = Math.max(startZoom, detailZoom);
      if (reducedMotion.matches || !start || (start.lat === position.lat && start.lng === position.lng && startZoom === zoom)) {
        map.moveCamera({ center: position, zoom });
        onComplete?.();
        return;
      }

      const started = performance.now();
      const fractionalZoom = map.get('isFractionalZoomEnabled');
      function advance(now) {
        const progress = Math.min(1, (now - started) / duration);
        // Move most of the way to the pin before closing in at street level.
        const pan = ease(Math.min(1, progress / 0.72));
        const scale = ease(Math.max(0, (progress - 0.18) / 0.82));
        const nextZoom = startZoom + (zoom - startZoom) * scale;
        map.moveCamera({
          center: {
            lat: start.lat + (position.lat - start.lat) * pan,
            lng: start.lng + (position.lng - start.lng) * pan,
          },
          zoom: fractionalZoom ? nextZoom : Math.round(nextZoom),
        });
        if (progress < 1) {
          frame = requestAnimationFrame(advance);
        } else {
          frame = null;
          onComplete?.();
        }
      }
      frame = requestAnimationFrame(advance);
    }

    return { focus, cancel };
  }

  function reveal(list, item) {
    if (list.scrollHeight <= list.clientHeight) return;
    const { top, bottom, height } = item.getBoundingClientRect();
    const visibleTop = list.getBoundingClientRect().top + list.clientTop;
    if (top >= visibleTop && bottom <= visibleTop + list.clientHeight) return;
    const offset = Math.max(0, (list.clientHeight - height) / 2);
    list.scrollTo({
      top: list.scrollTop + top - visibleTop - offset,
      behavior: reducedMotion.matches ? 'instant' : 'smooth',
    });
  }

  window.MyParkMapMotion = { createCamera, reveal };
})();
