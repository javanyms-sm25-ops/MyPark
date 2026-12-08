/* The map and location list share a selection for the reservations link. */
(function () {
  'use strict';

  function mount(section) {
    const translate = window.MyParkLocale?.text ?? (message => message);
    const canvas = section.querySelector('[data-parking-map]');
    const camera = window.MyParkMapMotion.createCamera(canvas);
    const { createClusters, connectLocateButton, showCurrentPosition } = window.MyParkMapMarkers;
    const clusters = createClusters(translate, () => choose(''));
    const locate = section.querySelector('[data-map-locate-template]').content.firstElementChild.cloneNode(true);
    const locationStatus = section.querySelector('[data-location-status]');
    const mapPanel = canvas.parentElement;
    const layout = mapPanel.parentElement;
    const mapLocation = section.querySelector('[data-map-location]');
    const overview = section.querySelector('[data-map-overview]');
    const controls = section.querySelector('[data-availability-controls]');
    const browseHint = controls.querySelector('.ops-availability-browse-hint');
    const previous = section.querySelector('[data-availability-prev]');
    const next = section.querySelector('[data-availability-next]');
    const position = section.querySelector('[data-availability-position]');
    const checked = section.querySelector('[data-availability-checked]');
    const clock = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {
      hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Kuala_Lumpur',
    });
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const stacked = window.matchMedia('(max-width: 760px)');
    const list = section.querySelector('[data-availability-locations]');
    const search = section.querySelector('[data-availability-search]');
    const searchStatus = section.querySelector('[data-availability-search-status]');
    const clearSearch = section.querySelector('[data-availability-clear]');
    const reservationsLink = section.querySelector('[data-reservations-link]');
    const reservationsUrl = new URL(reservationsLink.href);
    const mapMessage = section.querySelector('[data-maps-message]');
    const refreshError = section.querySelector('[data-availability-error]');
    const markers = new Map();
    const buttons = new Map();
    let locations = new Map();
    let visibleLocations = new Map();
    let selectedId = '', leadingId = '', positionsKey = '', scrollTimer;
    let maps, map, userMarker, loadTimeout, stopMapTheme;
    let mapState = 'idle', renderedCatalog = '';
    connectLocateButton(locate, locationStatus, translate, position => {
      if (mapState !== 'ready') return;
      choose('');
      camera.cancel();
      userMarker = showCurrentPosition(map, position, userMarker, translate);
    });

    function element(tag, className, text) {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text != null) node.textContent = text;
      return node;
    }

    function lineIcon(path) {
      const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      icon.setAttribute('class', 'ops-availability-inline-icon');
      icon.setAttribute('viewBox', '0 0 24 24');
      icon.setAttribute('fill', 'none');
      icon.setAttribute('stroke', 'currentColor');
      icon.setAttribute('stroke-width', '1.8');
      icon.setAttribute('stroke-linecap', 'round');
      icon.setAttribute('stroke-linejoin', 'round');
      icon.setAttribute('aria-hidden', 'true');
      const outline = document.createElementNS(icon.namespaceURI, 'path');
      outline.setAttribute('d', path);
      icon.append(outline);
      return icon;
    }

    function baySummary(type, label, bay) {
      const row = element('span', 'ops-availability-summary-row');
      const heading = element('span', 'ops-availability-bay-label');
      const name = element('span', 'ops-availability-bay-name');
      name.append(element('strong', '', translate(type === 'oku' ? 'OKU parking' : 'Regular parking')));
      name.append(element('span', 'ops-availability-note', translate(label)));
      if (type === 'oku') {
        const icon = element('img', 'ops-availability-oku-icon');
        icon.alt = '';
        icon.width = 18;
        icon.height = 18;
        icon.src = 'assets/images/oku-parking.png';
        heading.append(icon);
      } else {
        heading.prepend(lineIcon('M5 10l1.5-4h11L19 10M5 10h14l2 2v5H3v-5l2-2ZM5 17v2m14-2v2M7 13.5h1m8 0h1'));
      }
      heading.append(name);
      row.append(heading);
      if (bay.capacity === 0 || bay.available == null) {
        row.append(element('span', 'ops-availability-note', translate(bay.capacity === 0 ? 'No bays in this zone' : 'Bay availability unavailable')));
        return row;
      }
      const available = element('span', 'ops-availability-open');
      available.dataset.state = bay.available > 0 ? 'available' : 'full';
      available.append(element('strong', '', bay.available), element('span', '', translate('Available bays')));
      row.append(available, element('span', 'ops-availability-note', translate('{occupied} occupied · {capacity} total', {
        occupied: bay.occupied ?? '—',
        capacity: bay.capacity ?? '—',
      })));
      return row;
    }

    function locationTitle(location) {
      const title = element('span', 'ops-availability-title');
      title.append(element('strong', 'ops-availability-name', location.name));
      const area = [...new Set([location.city, location.state].filter(Boolean))].join(' · ');
      if (area) {
        const city = element('span', 'ops-availability-city');
        city.append(lineIcon('M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 0-6 0 3 3 0 0 0 6 0Z'), document.createTextNode(area));
        title.append(city);
      }
      return title;
    }

    function staffingSummary(staffing) {
      const box = element('span', 'ops-availability-staffing');
      const count = staffing.checked_in;
      box.dataset.staffing = count ? 'covered' : 'uncovered';
      const status = count
        ? translate(count === 1 ? '{count} staff member checked in' : '{count} staff members checked in', { count })
        : translate('No staff checked in');
      const line = element('strong', 'ops-availability-staff-status');
      const icon = element('span', 'ops-availability-staff-icon', count ? '✓' : '!');
      icon.setAttribute('aria-hidden', 'true');
      line.append(icon, document.createTextNode(status));
      box.append(line);
      const times = [
        ['Last check-in today: {time}', staffing.last_check_in],
        ['Last check-out today: {time}', staffing.last_check_out],
      ].filter(([, seconds]) => seconds != null)
        .map(([label, seconds]) => translate(label, { time: clock.format(new Date(seconds * 1000)) }));
      if (times.length) box.append(element('span', 'ops-availability-staff-times', times.join(' · ')));
      return box;
    }

    function details(location) {
      const content = element('span', 'ops-availability-details');
      if (location.photo_url) {
        const photo = element('img', 'ops-availability-photo');
        photo.loading = 'lazy';
        photo.decoding = 'async';
        photo.alt = '';
        photo.addEventListener('error', () => { photo.hidden = true; }, { once: true });
        photo.src = location.photo_url;
        content.append(photo);
      }
      content.append(locationTitle(location));
      content.append(location.staffing
        ? staffingSummary(location.staffing)
        : element('span', 'ops-availability-scope', translate('Staff attendance is available for assigned locations only.')));
      const bays = element('span', 'ops-availability-bays');
      for (const [type, label] of [['regular', 'Zone A (uncovered)'], ['zone_b', 'Zone B (covered)'], ['oku', 'Accessible parking']]) {
        if (type !== 'oku' && type !== location.zone) continue;
        bays.append(baySummary(type, label, location.bays[type]));
      }
      content.append(bays);
      if (!location.position || location.position_approximate) {
        content.append(element('span', 'ops-availability-note', translate(location.position
          ? 'Approximate location' : 'Map position unavailable')));
      }
      if (location.position) {
        const action = element('span', 'ops-availability-map-action');
        action.append(lineIcon('M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 0-6 0 3 3 0 0 0 6 0Z'), document.createTextNode(translate('Show on map')));
        content.append(action);
      }
      return content;
    }

    function edge() {
      return getComputedStyle(list).direction === 'rtl' ? 'right' : 'left';
    }

    function offset(button) {
      const side = edge();
      return button.getBoundingClientRect()[side] - list.getBoundingClientRect()[side];
    }

    function revealLocation(id) {
      const button = buttons.get(id);
      if (button) list.scrollBy({ left: offset(button), behavior: motion.matches ? 'instant' : 'smooth' });
    }

    function choose(id) {
      setSelection(id);
      const location = locations.get(id);
      updateMapHeading();
      if (location?.position && mapState === 'ready') camera.focus(map, location.position);
    }

    function updateMapHeading() {
      const location = locations.get(selectedId);
      mapLocation.textContent = location?.name ?? translate(search.value.trim() ? 'Matching locations' : 'All locations');
      if (location) reservationsLink.setAttribute('aria-label', translate('View parking sessions for {location}', { location: location.name }));
      else reservationsLink.removeAttribute('aria-label');
    }

    function syncControls() {
      const ids = [...visibleLocations.keys()];
      const index = ids.indexOf(leadingId);
      controls.hidden = !ids.length;
      browseHint.hidden = ids.length < 2;
      previous.disabled = index <= 0;
      next.disabled = index < 0 || index === ids.length - 1;
      const label = ids.length ? translate('{current} of {total}', { current: index + 1, total: ids.length }) : '';
      if (position.textContent !== label) position.textContent = label;
    }

    function settleCarousel() {
      clearTimeout(scrollTimer);
      let closest = '', distance = Infinity;
      for (const [id, button] of buttons) {
        const nextDistance = Math.abs(offset(button));
        if (nextDistance < distance) {
          closest = id;
          distance = nextDistance;
        }
      }
      if (!closest || closest === leadingId) return;
      leadingId = closest;
      syncControls();
      choose(closest);
    }

    function moveCarousel(direction) {
      const ids = [...visibleLocations.keys()];
      revealLocation(ids[ids.indexOf(leadingId) + direction]);
    }

    function renderLocations(query) {
      const ids = [...visibleLocations.keys()];
      const focusedId = document.activeElement?.dataset.availabilityLocation;
      const structureChanged = JSON.stringify(ids) !== JSON.stringify([...buttons.keys()]) || !list.children.length;
      const items = [];
      for (const [id, location] of visibleLocations) {
        let button = buttons.get(id);
        if (!button) {
          button = element('button', 'ops-availability-location');
          button.type = 'button';
          button.dataset.availabilityLocation = id;
          button.addEventListener('click', () => {
            choose(id);
            revealLocation(id);
            if (!mapPanel.hidden && stacked.matches && locations.get(id)?.position) {
              mapPanel.scrollIntoView({ block: 'start', behavior: motion.matches ? 'instant' : 'smooth' });
            }
          });
        }
        button.setAttribute('aria-pressed', String(id === selectedId));
        const payload = JSON.stringify(location);
        if (button.availabilityPayload !== payload) {
          button.replaceChildren(details(location));
          button.availabilityPayload = payload;
        }
        items.push(button);
      }
      if (structureChanged) {
        buttons.clear();
        list.replaceChildren(...items.map((button, index) => {
          buttons.set(ids[index], button);
          const item = element('li');
          item.append(button);
          return item;
        }));
        if (focusedId) (buttons.get(focusedId) ?? search).focus({ preventScroll: true });
      }
      if (!ids.length) {
        const message = query ? 'No matching parking locations.' : 'No parking locations yet.';
        list.replaceChildren(element('li', 'ops-availability-empty', translate(message)));
      }
      if (!buttons.has(leadingId)) leadingId = ids[0] ?? '';
      syncControls();
      const count = ids.length;
      const status = query ? translate(count === 1 ? '{count} location found' : '{count} locations found', { count }) : '';
      clearSearch.hidden = !search.value;
      if (searchStatus.textContent !== status) searchStatus.textContent = status;
    }

    function setSelection(id) {
      if (id === selectedId) return;
      camera.cancel();
      selectedId = id;
      if (id) reservationsUrl.searchParams.set('location', id);
      else reservationsUrl.searchParams.delete('location');
      reservationsLink.href = reservationsUrl.href;
      for (const [locationId, button] of buttons) button.setAttribute('aria-pressed', String(locationId === id));
      for (const [locationId, marker] of markers) marker.zIndex = locationId === id ? 2 : 1;
      renderMarkers();
    }

    function renderMarkers() {
      if (mapState !== 'ready') return;
      const entries = [];
      for (const [id, location] of visibleLocations) {
        const marker = markers.get(id);
        if (location.position && marker) entries.push({ id, position: location.position, marker });
      }
      clusters.render(map, entries, selectedId);
    }

    function updateMarkers() {
      for (const [id, marker] of markers) {
        if (visibleLocations.get(id)?.position) continue;
        marker.map = null;
        markers.delete(id);
      }

      const plotted = [...visibleLocations.values()].filter(location => location.position);
      const nextPositions = JSON.stringify(plotted.map(location => [location.id, location.position]));
      for (const location of plotted) {
        const id = String(location.id);
        const existingMarker = markers.get(id);
        const title = location.position_approximate ? `${location.name} · ${translate('Approximate location')}` : location.name;
        if (existingMarker) {
          if (nextPositions !== positionsKey) existingMarker.position = location.position;
          existingMarker.title = title;
          continue;
        }
        const marker = new maps.marker.AdvancedMarkerElement({
          position: location.position,
          title,
          gmpClickable: true,
          zIndex: id === selectedId ? 2 : 1
        });
        marker.addEventListener('gmp-click', () => {
          choose(id);
          revealLocation(id);
        });
        markers.set(id, marker);
      }
      renderMarkers();
      if (nextPositions !== positionsKey) {
        positionsKey = nextPositions;
        const selected = visibleLocations.get(selectedId);
        if (selected?.position) camera.focus(map, selected.position);
        else fitOverview();
      }
    }

    function fitOverview() {
      const plotted = [...visibleLocations.values()].filter(location => location.position);
      if (!map || !plotted.length) return;
      camera.cancel();
      const bounds = new maps.LatLngBounds();
      plotted.forEach(location => bounds.extend(location.position));
      if (bounds.getNorthEast().equals(bounds.getSouthWest())) {
        map.setCenter(plotted[0].position);
        map.setZoom(14);
      } else {
        map.fitBounds(bounds, 48);
      }
    }

    function setMapVisible(visible) {
      mapPanel.hidden = !visible;
      layout.classList.toggle('has-map', visible);
    }

    function showMapMessage(message) {
      mapMessage.textContent = message ? translate(message) : '';
      mapMessage.hidden = !message;
    }

    function loadMap(center) {
      mapState = 'loading';
      showMapMessage('Loading Google Maps…');
      const fail = () => {
        clearTimeout(loadTimeout);
        mapState = 'failed';
        stopMapTheme?.();
        clusters.clear();
        if (userMarker) userMarker.map = null;
        setMapVisible(false);
        showMapMessage('Google Maps could not load. Use the location cards.');
      };
      window.gm_authFailure = fail;
      window.myParkInitParkingMap = async () => {
        if (mapState !== 'loading') return;
        try {
          maps = window.google.maps;
          const { ColorScheme, ControlPosition } = await maps.importLibrary('core');
          if (mapState !== 'loading') return;
          clearTimeout(loadTimeout);
          setMapVisible(true);
          stopMapTheme = window.MyParkMapTheme.mount(canvas, ColorScheme, {
            center, zoom: 14, mapId: section.dataset.mapsId, gestureHandling: 'cooperative',
            isFractionalZoomEnabled: true,
            mapTypeControl: false,
            streetViewControl: false,
            zoomControl: true,
            cameraControl: false,
            fullscreenControl: true,
          }, (nextMap, replacing) => {
            camera.cancel();
            map = nextMap;
            map.controls[ControlPosition.INLINE_END_BLOCK_END].push(locate);
            map.addListener('dragstart', camera.cancel);
            map.addListener('idle', renderMarkers);
            if (!replacing) {
              mapState = 'ready';
              renderMap();
              return;
            }
            renderMarkers();
            if (userMarker) userMarker.map = map;
          }, fail);
        } catch (_) {
          fail();
        }
      };
      const script = element('script');
      script.async = true;
      const lang = document.documentElement.lang;
      const params = new URLSearchParams({
        key: section.dataset.mapsKey, v: 'weekly', loading: 'async', libraries: 'marker',
        callback: 'myParkInitParkingMap', auth_referrer_policy: 'origin',
        language: lang === 'zh-Hans' ? 'zh-CN' : lang || 'en', region: 'MY'
      });
      script.src = 'https://maps.googleapis.com/maps/api/js?' + params;
      script.addEventListener('error', fail, { once: true });
      loadTimeout = setTimeout(fail, 15000);
      document.head.append(script);
    }

    function renderMap() {
      if (section.dataset.mapEnabled !== 'true') return;
      const first = [...visibleLocations.values()].find(location => location.position);
      if (!first) {
        if (mapState === 'ready') updateMarkers();
        setMapVisible(false);
        showMapMessage(visibleLocations.size ? 'No parking locations have map coordinates.' : '');
      } else if (!section.dataset.mapsKey) {
        showMapMessage('Google Maps needs an API key. Use the location cards.');
      } else if (mapState === 'idle') {
        loadMap(first.position);
      } else if (mapState === 'ready') {
        setMapVisible(true);
        showMapMessage('');
        updateMarkers();
      }
    }

    function render({ fromSearch = false } = {}) {
      const normalize = text => text.normalize('NFKC').toLocaleLowerCase().trim();
      const query = normalize(search.value);
      const terms = query.split(/\s+/);
      visibleLocations = query ? new Map([...locations].filter(([, location]) => {
        const description = normalize([location.name, location.city, location.state].filter(Boolean).join(' '));
        return terms.every(term => description.includes(term));
      })) : locations;
      if (selectedId && !visibleLocations.has(selectedId)) choose('');
      renderLocations(query);
      updateMapHeading();
      renderMap();
      if (fromSearch && query && visibleLocations.size === 1) choose(leadingId);
    }

    section.querySelector('[data-availability-search-area]').hidden = false;
    function searchLocations() {
      setSelection('');
      leadingId = '';
      list.scrollTo({ left: 0, behavior: 'instant' });
      render({ fromSearch: true });
    }
    search.addEventListener('input', searchLocations);
    clearSearch.addEventListener('click', () => {
      search.value = '';
      search.focus();
      searchLocations();
    });
    overview.addEventListener('click', () => {
      choose('');
      fitOverview();
    });
    previous.addEventListener('click', () => moveCarousel(-1));
    next.addEventListener('click', () => moveCarousel(1));
    list.addEventListener('keydown', event => {
      if (event.target !== list || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
      event.preventDefault();
      moveCarousel(event.key === (edge() === 'left' ? 'ArrowRight' : 'ArrowLeft') ? 1 : -1);
    });
    list.addEventListener('scroll', () => {
      clearTimeout(scrollTimer);
      scrollTimer = setTimeout(settleCarousel, 150);
    }, { passive: true });
    list.addEventListener('scrollend', settleCarousel);

    function update(snapshot) {
      section.hidden = !snapshot;
      if (!snapshot) {
        camera.cancel();
        return;
      }
      refreshError.hidden = true;
      checked.textContent = translate('Last checked {time} MYT', { time: clock.format(new Date(snapshot.refreshed_at)) });
      checked.hidden = false;
      const catalogLocations = snapshot.locations.map(location => ({
        ...location, staffing: snapshot.staffing?.[location.id] ?? null,
      }));
      const catalog = JSON.stringify(catalogLocations);
      if (catalog === renderedCatalog) return;
      renderedCatalog = catalog;
      locations = new Map(catalogLocations.map(location => [String(location.id), location]));
      render();
    }

    return {
      update,
      showRefreshError() {
        if (!refreshError.hidden) return;
        refreshError.textContent = translate('Refresh failed. Showing the last known parking and staff status.');
        refreshError.hidden = false;
      }
    };
  }

  window.MyParkParkingMap = { mount };
}());
