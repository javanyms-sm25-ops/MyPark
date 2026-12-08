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
    const previous = section.querySelector('[data-availability-prev]');
    const next = section.querySelector('[data-availability-next]');
    const position = section.querySelector('[data-availability-position]');
    const clock = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {
      hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Kuala_Lumpur',
    });
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const stacked = window.matchMedia('(max-width: 760px)');
    const list = section.querySelector('[data-availability-locations]');
    const search = section.querySelector('[data-availability-search]');
    const searchStatus = section.querySelector('[data-availability-search-status]');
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

    function baySummary(type, zoneLabel, bay) {
      const row = element('span', 'ops-availability-bay');
      const heading = element('span', 'ops-availability-bay-heading');
      const iconBox = element('span', 'ops-availability-icon ops-availability-bay-icon');
      iconBox.setAttribute('aria-hidden', 'true');
      if (type === 'oku') {
        const icon = element('img', 'ops-availability-oku-icon');
        icon.alt = '';
        icon.width = 18;
        icon.height = 18;
        icon.src = 'assets/images/oku-parking.png';
        iconBox.append(icon);
      } else {
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('fill', 'none');
        icon.setAttribute('stroke', 'currentColor');
        icon.setAttribute('stroke-width', '1.8');
        icon.setAttribute('stroke-linecap', 'round');
        icon.setAttribute('stroke-linejoin', 'round');
        const outline = document.createElementNS(icon.namespaceURI, 'path');
        outline.setAttribute('d', 'M5 10l1.5-4h11L19 10M5 10h14l2 2v5H3v-5l2-2ZM5 17v2m14-2v2M7 13.5h1m8 0h1');
        icon.append(outline);
        iconBox.append(icon);
      }
      const title = element('span', 'ops-availability-bay-title');
      title.append(
        element('strong', '', translate(type === 'oku' ? 'OKU parking' : 'Regular parking')),
        element('span', 'ops-availability-note', translate(zoneLabel))
      );
      heading.append(iconBox, title);
      const available = element('span', 'ops-availability-open');
      if (bay.available > 0) available.dataset.state = 'available';
      else if (bay.available === 0 && bay.capacity > 0) available.dataset.state = 'full';
      available.append(element('strong', '', bay.available ?? '—'), element('span', '', translate('Available bays')));
      const totals = element('span', 'ops-availability-totals', translate(
        '{capacity} total bays', { capacity: bay.capacity ?? '—' }
      ));
      totals.title = translate('{occupied} occupied · {capacity} total', {
        occupied: bay.occupied ?? '—', capacity: bay.capacity ?? '—',
      });
      if (bay.occupied > 0) {
        totals.append(element('span', 'ops-availability-note', translate(
          '{occupied} occupied', { occupied: bay.occupied }
        )));
      }
      row.append(heading, available, totals);
      return row;
    }

    function locationTitle(location) {
      const title = element('span', 'ops-availability-title');
      title.append(element('strong', 'ops-availability-name', location.name));
      const area = [location.city, location.state].filter(Boolean).join(' · ');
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
      const time = seconds => seconds === null ? '—' : clock.format(new Date(seconds * 1000));
      box.append(line, element('span', 'ops-availability-staff-times', translate(
        'Today · Last in {in} · Last out {out}', { in: time(staffing.last_check_in), out: time(staffing.last_check_out) }
      )));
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
      if (location.staffing) {
        content.append(staffingSummary(location.staffing));
      } else {
        const note = element('span', 'ops-availability-note ops-availability-staff-note');
        note.append(lineIcon('M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2h14ZM12 7a3 3 0 1 0-6 0 3 3 0 0 0 6 0ZM20 21v-2a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74'),
          document.createTextNode(translate('Staff attendance is available for assigned locations only.')));
        content.append(note);
      }
      const bays = element('span', 'ops-availability-bays');
      const zone = location.zone === 'zone_b' ? 'zone_b' : 'regular';
      bays.append(
        baySummary(zone, zone === 'zone_b' ? 'Zone B (covered)' : 'Zone A (uncovered)', location.bays[zone]),
        baySummary('oku', 'Accessible parking', location.bays.oku)
      );
      content.append(bays);
      if (!location.position) {
        content.append(element('span', 'ops-availability-note', translate('Map position unavailable')));
      }
      if (location.position) {
        const action = element('span', 'ops-availability-map-action');
        action.append(lineIcon('M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 0-6 0 3 3 0 0 0 6 0Z'),
          document.createTextNode(translate('Show on map')));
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
      mapLocation.textContent = location ? location.name : translate('All locations');
      if (location?.position && mapState === 'ready') camera.focus(map, location.position);
    }

    function syncControls() {
      const ids = [...visibleLocations.keys()];
      const index = ids.indexOf(leadingId);
      controls.hidden = !ids.length;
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
        list.replaceChildren(element('li', 'ops-availability-note', translate(message)));
      }
      if (!buttons.has(leadingId)) leadingId = ids[0] ?? '';
      syncControls();
      const count = ids.length;
      const status = translate(count === 1 ? '{count} location found' : '{count} locations found', { count });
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
        if (existingMarker) {
          if (nextPositions !== positionsKey) existingMarker.position = location.position;
          existingMarker.title = location.name;
          continue;
        }
        const marker = new maps.marker.AdvancedMarkerElement({
          position: location.position,
          title: location.name,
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

    function render() {
      const normalize = text => text.normalize('NFKC').toLocaleLowerCase().trim();
      const query = normalize(search.value);
      visibleLocations = query ? new Map([...locations].filter(([, location]) =>
        normalize([location.name, location.city, location.state].filter(Boolean).join(' ')).includes(query)
      )) : locations;
      if (selectedId && !visibleLocations.has(selectedId)) choose('');
      renderLocations(query);
      renderMap();
    }

    search.closest('label').hidden = false;
    search.addEventListener('input', () => {
      choose('');
      leadingId = '';
      list.scrollTo({ left: 0, behavior: 'instant' });
      render();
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
