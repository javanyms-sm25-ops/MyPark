/* The map and location list share a selection for the reservations link. */
(function () {
  'use strict';

  function mount(section) {
    const translate = window.MyParkLocale?.text ?? (message => message);
    const canvas = section.querySelector('[data-parking-map]');
    const camera = window.MyParkMapMotion.createCamera(canvas);
    const layout = canvas.parentElement;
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
    let selectedId = '', openId = '', positionsKey = '';
    let maps, map, infoWindow, loadTimeout, popupPhoto, stopMapTheme;
    let mapState = 'idle', renderedCatalog = '';

    function element(tag, className, text) {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text != null) node.textContent = text;
      return node;
    }

    function baySummary(type, label, bay, compact) {
      const row = element('span', 'ops-availability-summary-row');
      const description = element('span', 'ops-availability-summary-text');
      const heading = element('strong', 'ops-availability-bay-label', translate(label));
      if (type === 'oku') {
        const icon = element('img', 'ops-availability-oku-icon');
        icon.alt = '';
        icon.width = 18;
        icon.height = 18;
        icon.src = 'assets/images/oku-parking.png';
        heading.prepend(icon);
      }
      description.append(heading);
      if (!compact) {
        description.append(element('span', 'ops-availability-note', translate('{occupied} occupied · {capacity} total', {
          occupied: bay.occupied ?? '—',
          capacity: bay.capacity ?? '—'
        })));
      }
      const available = element('span', 'ops-availability-open');
      if (bay.available > 0) available.dataset.state = 'available';
      else if (bay.available === 0 && bay.capacity > 0) available.dataset.state = 'full';
      available.append(element('strong', '', bay.available ?? '—'), element('span', '', translate('Available bays')));
      row.append(description, available);
      return row;
    }

    function locationTitle(location) {
      const title = element('span', 'ops-availability-title');
      title.append(element('strong', 'ops-availability-name', location.name));
      const area = [location.city, location.state].filter(Boolean).join(' · ');
      if (area) title.append(element('span', 'ops-availability-city', area));
      return title;
    }

    function details(location, compact = false, photo = null) {
      const content = element('span', 'ops-availability-details');
      if (compact) {
        content.classList.add('ops-availability-details--popup');
        if (photo) content.append(photo);
      } else {
        content.append(locationTitle(location));
      }
      for (const [type, label] of [['regular', 'Zone A (uncovered)'], ['zone_b', 'Zone B (covered)'], ['oku', 'OKU parking']]) {
        if (type !== 'oku' && type !== location.zone) continue;
        content.append(baySummary(type, label, location.bays[type], compact));
      }
      if (location.capacity === null) {
        content.append(element('span', 'ops-availability-note', translate('Capacity unavailable')));
      } else if (location.sample_capacity) {
        content.append(element('span', 'ops-availability-note', translate('Demo availability')));
      }
      if (!location.position) {
        content.append(element('span', 'ops-availability-note', translate('Map position unavailable')));
      } else if (compact && location.position_approximate) {
        content.append(element('span', 'ops-availability-note', translate('Approximate location')));
      }
      return content;
    }

    function updatePopup(location) {
      if (location.photo_url) {
        if (popupPhoto?.getAttribute('src') !== location.photo_url) {
          popupPhoto = element('img', 'ops-availability-photo');
          popupPhoto.decoding = 'async';
          popupPhoto.addEventListener('error', event => { event.currentTarget.hidden = true; }, { once: true });
          popupPhoto.src = location.photo_url;
        }
        popupPhoto.alt = location.photo_generated ? '' : translate('Photo of {location}', { location: location.name });
      } else {
        popupPhoto = null;
      }
      const title = locationTitle(location);
      title.classList.add('ops-availability-title--popup');
      infoWindow.setOptions({ ariaLabel: location.name, headerContent: title });
      infoWindow.setContent(details(location, true, popupPhoto));
    }

    function clearPopup() {
      camera.cancel();
      openId = '';
      popupPhoto = null;
    }

    function closeInfoWindow() {
      clearPopup();
      infoWindow?.close();
    }

    function choose(id) {
      setSelection(selectedId === id ? '' : id);
      if (markers.has(selectedId) && mapState === 'ready') {
        camera.focus(map, locations.get(id).position, () => openPopup(id));
      }
    }

    function openPopup(id, preserveView = false) {
      const marker = markers.get(id);
      if (!marker || mapState !== 'ready') return;
      openId = id;
      updatePopup(locations.get(id));
      infoWindow.setOptions({ disableAutoPan: preserveView });
      infoWindow.open({ map, anchor: marker, shouldFocus: false });
    }

    function revealLocation(id) {
      const button = buttons.get(id);
      if (button) window.MyParkMapMotion.reveal(list, button);
    }

    function renderLocations(query) {
      const focusedId = document.activeElement?.dataset.availabilityLocation;
      buttons.clear();
      const items = [];
      for (const [id, location] of visibleLocations) {
        const item = element('li');
        const button = element('button', 'ops-availability-location');
        button.type = 'button';
        button.dataset.availabilityLocation = id;
        button.setAttribute('aria-pressed', String(id === selectedId));
        button.addEventListener('click', () => choose(id));
        button.append(details(location));
        item.append(button);
        items.push(item);
        buttons.set(id, button);
      }
      if (!items.length) {
        const message = query ? 'No matching parking locations.' : 'No parking locations yet.';
        items.push(element('li', 'ops-availability-note', translate(message)));
      }
      list.replaceChildren(...items);
      if (focusedId) (buttons.get(focusedId) ?? search).focus({ preventScroll: true });
      const count = visibleLocations.size;
      const status = query ? translate(count === 1 ? '{count} location found' : '{count} locations found', { count }) : '';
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
      if (openId && openId !== id) closeInfoWindow();
    }

    function updateMarkers() {
      for (const [id, marker] of markers) {
        if (visibleLocations.get(id)?.position) continue;
        if (openId === id) closeInfoWindow();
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
          map,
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
      if (nextPositions !== positionsKey) {
        camera.cancel();
        if (plotted.length === 1) {
          map.setCenter(plotted[0].position);
          map.setZoom(14);
        } else if (plotted.length > 1) {
          const bounds = new maps.LatLngBounds();
          plotted.forEach(location => bounds.extend(location.position));
          if (bounds.getNorthEast().equals(bounds.getSouthWest())) {
            map.setCenter(plotted[0].position);
            map.setZoom(14);
          } else {
            map.fitBounds(bounds, 48);
          }
        }
        positionsKey = nextPositions;
      }
      if (openId) updatePopup(locations.get(openId));
    }

    function setMapVisible(visible) {
      canvas.hidden = !visible;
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
        closeInfoWindow();
        setMapVisible(false);
        showMapMessage('Google Maps could not load. Use the location list below.');
      };
      window.gm_authFailure = fail;
      window.myParkInitParkingMap = async () => {
        if (mapState !== 'loading') return;
        try {
          maps = window.google.maps;
          const { ColorScheme } = await maps.importLibrary('core');
          if (mapState !== 'loading') return;
          clearTimeout(loadTimeout);
          setMapVisible(true);
          infoWindow = new maps.InfoWindow();
          infoWindow.addListener('closeclick', clearPopup);
          stopMapTheme = window.MyParkMapTheme.mount(canvas, ColorScheme, {
            center, zoom: 14, mapId: section.dataset.mapsId, gestureHandling: 'cooperative',
            isFractionalZoomEnabled: true,
            mapTypeControl: false,
            streetViewControl: false,
          }, (nextMap, replacing) => {
            camera.cancel();
            map = nextMap;
            map.addListener('dragstart', camera.cancel);
            if (!replacing) {
              mapState = 'ready';
              renderMap();
              return;
            }
            infoWindow.close();
            for (const marker of markers.values()) marker.map = map;
            if (openId) openPopup(openId, true);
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
        showMapMessage('Google Maps needs an API key. Use the location list below.');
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
      renderLocations(query);
      renderMap();
    }

    search.closest('label').hidden = false;
    search.addEventListener('input', () => {
      list.scrollTop = 0;
      render();
    });

    function update(snapshot) {
      section.hidden = !snapshot;
      if (!snapshot) {
        closeInfoWindow();
        return;
      }
      refreshError.hidden = true;

      const catalog = JSON.stringify(snapshot.locations);
      if (catalog === renderedCatalog) return;
      renderedCatalog = catalog;
      locations = new Map(snapshot.locations.map(location => [String(location.id), location]));
      if (selectedId && !locations.has(selectedId)) setSelection('');
      render();
    }

    return {
      update,
      showRefreshError() {
        if (!refreshError.hidden) return;
        refreshError.textContent = translate('Refresh failed. Showing the last known parking availability.');
        refreshError.hidden = false;
      }
    };
  }

  window.MyParkParkingMap = { mount };
}());
