(() => {
  'use strict';

  function mount(canvas, ColorScheme, options, connectMap, onError) {
    const maps = window.google.maps;
    const root = document.documentElement;
    canvas.style.position = 'relative';
    let map, scheme;

    function render() {
      const nextScheme = root.dataset.theme === 'dark' ? ColorScheme.DARK : ColorScheme.LIGHT;
      if (map && scheme === nextScheme) return;

      const previousMap = map;
      const center = previousMap?.getCenter() ?? options.center;
      const zoom = previousMap?.getZoom() ?? options.zoom;
      // Give each Maps instance a fresh DOM surface for its controls and listeners.
      const surface = document.createElement('div');
      surface.style.position = 'absolute';
      surface.style.inset = '0';
      surface.style.borderRadius = 'inherit';
      canvas.replaceChildren(surface);
      map = new maps.Map(surface, { ...options, center, zoom, colorScheme: nextScheme });
      scheme = nextScheme;

      if (previousMap) maps.event.clearInstanceListeners(previousMap);
      connectMap(map, Boolean(previousMap));
    }

    render();
    const observer = new MutationObserver(() => {
      try {
        render();
      } catch (_) {
        observer.disconnect();
        onError();
      }
    });
    observer.observe(root, { attributes: true, attributeFilter: ['data-theme'] });
    return () => observer.disconnect();
  }

  window.MyParkMapTheme = { mount };
})();
