(() => {
  'use strict';

  const finder = document.querySelector('[data-find-parking]');
  if (!finder) return;

  const translate = window.MyParkLocale?.text ?? (message => message);
  const filters = finder.querySelector('[data-parking-filters]');
  const search = finder.querySelector('#find-parking-query');
  const availableOnly = filters.elements.namedItem('available');
  const okuOnly = filters.elements.namedItem('oku');
  const favourites = window.MyParkFavourites;
  const favouritesOnly = favourites ? filters.elements.namedItem('favourites') : null;
  const countLabel = finder.querySelector('[data-parking-result-count]');
  const clear = finder.querySelector('[data-parking-clear]');
  const locationList = finder.querySelector('#find-parking-list');
  const listViewport = finder.querySelector('.find-parking-list-wrap');
  const locationsHeading = finder.querySelector('#find-parking-heading');
  const locationStatus = finder.querySelector('[data-location-status]');
  const empty = finder.querySelector('[data-parking-empty]');
  const emptyDefault = finder.querySelector('[data-parking-empty-default]');
  const favouritesEmpty = finder.querySelector('[data-favourites-empty]');
  const favouritesNoMatch = finder.querySelector('[data-favourites-no-match]');
  const canvas = finder.querySelector('#find-parking-map');
  const camera = window.MyParkMapMotion.createCamera(canvas);
  const mapPanel = canvas.closest('.find-parking-map-panel');
  const mapLocate = mapPanel.querySelector('[data-map-locate-template]').content.firstElementChild.cloneNode(true);
  const mapDetails = mapPanel.querySelector('[data-map-location-template]').content.firstElementChild.cloneNode(true);
  const mapDetailsTitle = mapDetails.querySelector('[data-map-location-title]');
  const mapDetailsContent = mapDetails.querySelector('[data-map-location-content]');
  const closeMapDetails = mapDetails.querySelector('[data-close-map-location]');
  const message = finder.querySelector('[data-map-message]');
  const searchStatus = finder.querySelector('[data-parking-search-status]');
  const refreshStatus = finder.querySelector('[data-parking-refresh-status]');
  const refreshInterval = 20000;
  // Match the full-width letters, numbers and punctuation supported by the server search.
  const normalize = value => value.replace(/[\uFF01\uFF03-\uFF06\uFF08-\uFF3B\uFF3D-\uFF5D]/g, character =>
    String.fromCharCode(character.charCodeAt(0) - 0xFEE0)).replace(/\u3000/g, ' ').toLowerCase().trim();
  const readLocations = () => Array.from(locationList.querySelectorAll('[data-parking-location]'), card => ({
    card,
    id: card.dataset.parkingLocation,
    availability: card.querySelector('.find-parking-availability'),
    searchText: normalize(card.dataset.search),
    title: card.querySelector('h3').textContent,
    photoUrl: card.dataset.photoUrl,
    photoGenerated: card.hasAttribute('data-photo-generated'),
    button: card.querySelector('[data-show-on-map]'),
    bookingLink: card.querySelector('[data-select-parking]'),
    hasOku: Number(card.dataset.okuCapacity) > 0,
    paidAvailable: Number(card.dataset.paidAvailable) > 0,
    okuAvailable: Number(card.dataset.okuAvailable) > 0,
    distanceLabel: card.querySelector('[data-parking-distance]'),
    approximatePosition: card.hasAttribute('data-approximate-position'),
    position: card.hasAttribute('data-lat')
      ? { lat: Number(card.dataset.lat), lng: Number(card.dataset.lng) }
      : null,
  }));

  let locations = readLocations();
  let mapped = locations.filter(location => location.position);
  let map, mapPopup, selected, timeout, searchTimeout, stopMapTheme;
  let userPosition, userMarker;
  const clusterMarkers = new Map();
  const clusterRadius = 48;
  const individualPinZoom = 18;
  let mapFailed = false, mapLoading = false;
  let refreshTimer;
  let refreshing = false;
  finder.classList.add('is-location-scrollable');
  listViewport.setAttribute('role', 'region');
  listViewport.setAttribute('aria-labelledby', locationsHeading.id);
  const carousel = finder.querySelector('[data-parking-carousel]');
  const previous = carousel.querySelector('[data-carousel-previous]');
  const next = carousel.querySelector('[data-carousel-next]');
  const positionLabel = carousel.querySelector('[data-carousel-position]');
  const mapLocation = finder.querySelector('[data-carousel-map-location]');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let scrollTimer, carouselCard, pendingLocation;

  const visibleCards = () => Array.from(locationList.children).filter(card => !card.hidden);

  function leadingCard(cards = visibleCards()) {
    const rtl = getComputedStyle(listViewport).direction === 'rtl';
    const edge = rtl ? 'right' : 'left';
    const start = listViewport.getBoundingClientRect()[edge];
    return cards.reduce((closest, card) =>
      !closest || Math.abs(card.getBoundingClientRect()[edge] - start) <
        Math.abs(closest.getBoundingClientRect()[edge] - start) ? card : closest, null);
  }

  function scrollToLocation(card, behavior = 'instant') {
    const edge = getComputedStyle(listViewport).direction === 'rtl' ? 'right' : 'left';
    const offset = card.getBoundingClientRect()[edge] - listViewport.getBoundingClientRect()[edge];
    listViewport.scrollBy({ left: offset, behavior });
  }

  function syncCarousel(follow = false) {
    const cards = visibleCards();
    const card = leadingCard(cards);
    const index = cards.indexOf(card);
    carousel.hidden = cards.length === 0;
    previous.disabled = index <= 0;
    next.disabled = index < 0 || index === cards.length - 1;
    const label = cards.length ? translate('{current} of {total}', { current: index + 1, total: cards.length }) : '';
    if (positionLabel.textContent !== label) positionLabel.textContent = label;
    const changed = carouselCard !== card;
    carouselCard = card;
    if (!follow || !changed || mapFailed) return;
    const location = locations.find(item => item.card === card);
    if (map) followLocation(location);
    else pendingLocation = location;
  }

  function followLocation(location) {
    if (location?.marker) {
      if (selected !== location) selectLocation(location);
    } else {
      selectLocation(null);
      if (location) mapLocation.textContent = translate('No map coordinates for {location}.', { location: location.title });
    }
  }

  function moveCarousel(direction) {
    const cards = visibleCards();
    const target = cards[cards.indexOf(leadingCard(cards)) + direction];
    if (target) scrollToLocation(target, reducedMotion.matches ? 'instant' : 'smooth');
  }

  previous.addEventListener('click', () => moveCarousel(-1));
  next.addEventListener('click', () => moveCarousel(1));
  listViewport.addEventListener('keydown', event => {
    if (event.target !== listViewport || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    const direction = event.key === 'ArrowRight' ? 1 : -1;
    moveCarousel(getComputedStyle(listViewport).direction === 'rtl' ? -direction : direction);
  });
  function settleCarousel() {
    clearTimeout(scrollTimer);
    syncCarousel(true);
  }
  listViewport.addEventListener('scroll', () => {
    clearTimeout(scrollTimer);
    scrollTimer = setTimeout(settleCarousel, 150);
  }, { passive: true });
  listViewport.addEventListener('scrollend', settleCarousel);


  function centerUserPosition() {
    if (!map || mapFailed || !userPosition) return;
    if (!userMarker) {
      const dot = document.createElement('span');
      dot.className = 'find-parking-location-dot';
      userMarker = new google.maps.marker.AdvancedMarkerElement({
        map,
        position: userPosition,
        title: translate('Your location'),
        anchorTop: '-50%',
        zIndex: 2,
      });
      userMarker.append(dot);
    } else {
      userMarker.position = userPosition;
    }
    selectLocation(null);
    map.panTo(userPosition);
    map.setZoom(14);
  }

  function distanceInKm(from, to) {
    const radians = degrees => degrees * Math.PI / 180;
    const dLat = radians(to.lat - from.lat);
    const dLng = radians(to.lng - from.lng);
    const arc = Math.sin(dLat / 2) ** 2 + Math.cos(radians(from.lat)) *
      Math.cos(radians(to.lat)) * Math.sin(dLng / 2) ** 2;
    return 12742 * Math.asin(Math.sqrt(Math.min(1, arc)));
  }

  function sortByDistance(showNearest = false) {
    if (!mapped.length) return;
    const format = new Intl.NumberFormat(document.documentElement.lang || 'en', { maximumFractionDigits: 1 });
    const ranked = mapped.map(location => ({ location, distance: distanceInKm(userPosition, location.position) }));
    ranked.sort((first, second) => first.distance - second.distance);
    for (const { location, distance } of ranked) {
      const distanceMessage = location.approximatePosition ? 'About {distance} km away' : '{distance} km away';
      location.distanceLabel.querySelector('span').textContent = translate(distanceMessage).replace('{distance}', format.format(distance));
      location.distanceLabel.hidden = false;
      locationList.append(location.card);
    }
    locations.filter(location => !location.position).forEach(location => locationList.append(location.card));
    locationsHeading.textContent = translate('Nearest parking locations');
    if (showNearest && visibleCards()[0]) scrollToLocation(visibleCards()[0]);
    syncCarousel();
  }

  mapLocate.hidden = !mapped.length;
  function findLocation(manual) {
    if (mapLocate.disabled || !mapped.length) return;
    if (!window.isSecureContext || !navigator.geolocation) {
      locationStatus.textContent = translate('Location access requires HTTPS or localhost. You can still search for parking.');
      return;
    }
    mapLocate.disabled = true;
    locationStatus.textContent = translate('Finding your location…');
    navigator.geolocation.getCurrentPosition(({ coords }) => {
      mapLocate.disabled = false;
      if (!Number.isFinite(coords.latitude) || !Number.isFinite(coords.longitude)
          || !Number.isFinite(coords.accuracy) || coords.accuracy > 1000) {
        locationStatus.textContent = translate('Location is too imprecise. Try again or search by name.');
        return;
      }
      userPosition = { lat: coords.latitude, lng: coords.longitude };
      locationStatus.textContent = '';
      sortByDistance(manual);
      if (manual) centerUserPosition();
    }, error => {
      mapLocate.disabled = false;
      locationStatus.textContent = translate(error.code === 1
        ? 'Allow location access or search by name.'
        : 'Couldn’t find your location. Try again or search by name.');
    }, { enableHighAccuracy: true, timeout: 10000, maximumAge: manual ? 0 : 30000 });
  }

  mapLocate.addEventListener('click', () => findLocation(true));

  if (mapped.length && window.isSecureContext && navigator.geolocation && navigator.permissions) {
    // Let the driver initiate the permission prompt. Subsequent visits can show nearby parking immediately.
    navigator.permissions.query({ name: 'geolocation' }).then(permission => {
      if (permission.state === 'granted' && !userPosition) findLocation(false);
    }).catch(() => {});
  }

  function selectLocation(location, pan = true) {
    camera.cancel();
    if (selected) {
      selected.card.classList.remove('is-selected');
      selected.button.setAttribute('aria-pressed', 'false');
      selected.marker.zIndex = null;
    }
    selected = location;
    mapLocation.textContent = location ? (location.approximatePosition
      ? translate('{location} · Approximate location', { location: location.title }) : location.title) : '';
    mapPopup?.setMap(null);
    mapDetailsContent.replaceChildren();
    renderMapMarkers();
    if (!location) return;

    location.card.classList.add('is-selected');
    location.button.setAttribute('aria-pressed', 'true');
    location.marker.zIndex = 1;
    if (pan) {
      camera.focus(map, location.position, () => openLocation(location, true));
    } else {
      openLocation(location);
    }
  }

  function createMapPopup() {
    const popup = new google.maps.OverlayView();
    const margin = 16;
    const pinClearance = 36;
    const bottomClearance = 52;
    let fitFrame = 0;
    function fitPopup() {
      cancelAnimationFrame(fitFrame);
      fitFrame = requestAnimationFrame(() => {
        const projection = popup.getProjection();
        if (!projection || !mapDetails.isConnected) return;
        const top = mapDetails.offsetHeight + pinClearance + margin;
        const minHeight = `${top + bottomClearance}px`;
        if (finder.style.getPropertyValue('--find-parking-popup-height') !== minHeight) {
          finder.style.setProperty('--find-parking-popup-height', minHeight);
          fitPopup();
          return;
        }

        const pin = projection.fromLatLngToContainerPixel(popup.position);
        if (!pin) return;
        const side = mapDetails.offsetWidth / 2 + margin;
        const x = Math.min(Math.max(pin.x, side), canvas.clientWidth - side);
        const y = Math.min(Math.max(pin.y, top), canvas.clientHeight - bottomClearance);
        if (Math.abs(pin.x - x) < 1 && Math.abs(pin.y - y) < 1) return;
        const center = projection.fromContainerPixelToLatLng(new google.maps.Point(
          canvas.clientWidth / 2 + pin.x - x,
          canvas.clientHeight / 2 + pin.y - y,
        ));
        if (!center) return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
          popup.getMap().setCenter(center);
        } else {
          popup.getMap().panTo(center);
        }
      });
    }
    const observer = new ResizeObserver(fitPopup);
    popup.onAdd = () => {
      popup.getPanes().floatPane.append(mapDetails);
      observer.observe(mapDetails);
      observer.observe(canvas);
      if (popup.focusDetails) closeMapDetails.focus({ preventScroll: true });
    };
    popup.draw = () => {
      const point = popup.getProjection()?.fromLatLngToDivPixel(popup.position);
      if (!point) return;
      mapDetails.style.left = `${point.x}px`;
      mapDetails.style.top = `${point.y}px`;
    };
    popup.onRemove = () => {
      cancelAnimationFrame(fitFrame);
      observer.disconnect();
      mapDetails.remove();
      finder.style.removeProperty('--find-parking-popup-height');
    };
    return popup;
  }

  function openLocation(location, focusDetails = false) {
    mapDetailsTitle.textContent = location.title;
    const content = document.createDocumentFragment();
    if (location.approximatePosition) {
      const note = document.createElement('small');
      note.textContent = translate('Approximate location');
      content.append(note);
    }
    if (location.photoUrl) {
      const photo = document.createElement('img');
      photo.className = 'find-parking-map-photo';
      photo.alt = location.photoGenerated ? '' : translate('Photo of {location}', { location: location.title });
      photo.decoding = 'async';
      photo.addEventListener('error', () => { photo.hidden = true; }, { once: true });
      photo.src = location.photoUrl;
      content.append(photo);
    }
    const availability = location.availability.cloneNode(true);
    const link = location.bookingLink?.cloneNode(true);
    content.append(availability);
    if (link) {
      link.classList.add('find-parking-map-book');
      content.append(link);
    }
    mapDetailsContent.replaceChildren(content);
    mapPopup.position = new google.maps.LatLng(location.position);
    mapPopup.focusDetails = focusDetails;
    mapPopup.setMap(map);
  }

  function dismissMapDetails() {
    const button = selected?.button;
    selectLocation(null);
    button?.focus({ preventScroll: true });
  }

  closeMapDetails.addEventListener('click', dismissMapDetails);
  mapDetails.addEventListener('keydown', event => {
    if (event.key === 'Escape') dismissMapDetails();
  });
  document.addEventListener('click', event => {
    const card = event.target.closest?.('[data-parking-location]');
    if (card && locationList.contains(card)) {
      const location = locations.find(location => location.card === card);
      const control = event.target.closest('a, button');
      if (location?.marker && !mapFailed && !card.hidden && (!control || control === location.button)) {
        scrollToLocation(card, reducedMotion.matches ? 'instant' : 'smooth');
        selectLocation(location);
        if (window.matchMedia('(max-width: 860px)').matches) {
          const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
          mapPanel.scrollIntoView({ block: 'start', behavior: reduced ? 'instant' : 'smooth' });
        }
        return;
      }
    }
    if (selected && !finder.contains(event.target) && !mapDetails.contains(event.target)) selectLocation(null);
  });

  function visibleMapLocations() {
    return mapped.filter(location => location.marker && !location.card.hidden);
  }

  function clearClusterMarkers() {
    for (const marker of clusterMarkers.values()) marker.map = null;
    clusterMarkers.clear();
  }

  function renderMapMarkers() {
    if (!map || mapFailed) return;
    const projection = map.getProjection();
    const zoom = map.getZoom();
    const groups = [];
    for (const location of visibleMapLocations()) {
      if (location === selected || !projection || zoom == null || zoom >= individualPinZoom) {
        groups.push({ locations: [location] });
        continue;
      }
      const point = projection.fromLatLngToPoint(new google.maps.LatLng(location.position));
      const radius = clusterRadius / 2 ** zoom;
      const nearby = point && groups.find(group => group.point
        && Math.hypot(point.x - group.point.x, point.y - group.point.y) <= radius);
      if (nearby) nearby.locations.push(location);
      else groups.push({ point, locations: [location] });
    }

    const pins = new Set();
    const activeClusters = new Set();
    for (const { locations: members } of groups) {
      if (members.length === 1) {
        pins.add(members[0].marker);
        continue;
      }
      const key = members.map(location => location.id).join(',');
      activeClusters.add(key);
      if (!clusterMarkers.has(key)) clusterMarkers.set(key, createClusterMarker(members));
      const marker = clusterMarkers.get(key);
      if (marker.map !== map) marker.map = map;
    }
    for (const [key, marker] of clusterMarkers) {
      if (activeClusters.has(key)) continue;
      marker.map = null;
      clusterMarkers.delete(key);
    }
    for (const { marker } of mapped) {
      if (!marker) continue;
      const nextMap = pins.has(marker) ? map : null;
      if (marker.map !== nextMap) marker.map = nextMap;
    }
  }

  function createClusterMarker(members) {
    const bounds = new google.maps.LatLngBounds();
    members.forEach(location => bounds.extend(location.position));
    const position = bounds.getCenter();
    const badge = document.createElement('span');
    badge.className = 'find-parking-cluster';
    badge.setAttribute('aria-hidden', 'true');
    const count = document.createElement('span');
    count.className = 'find-parking-cluster-count';
    count.textContent = new Intl.NumberFormat(document.documentElement.lang || 'en').format(members.length);
    badge.append(count);
    const marker = new google.maps.marker.AdvancedMarkerElement({
      position,
      title: translate('Zoom in to see {count} parking locations', { count: members.length }),
      anchorTop: '-50%',
      zIndex: 0,
      gmpClickable: true,
    });
    marker.append(badge);
    marker.addEventListener('gmp-click', () => {
      selectLocation(null);
      if (bounds.getNorthEast().equals(bounds.getSouthWest())) {
        map.panTo(position);
        map.setZoom(individualPinZoom);
      } else {
        map.fitBounds(bounds, 56);
      }
    });
    return marker;
  }

  function updateMarkers(refit = true) {
    if (!map || mapFailed) return;
    const visible = visibleMapLocations();
    const wasHidden = mapPanel.hidden;
    mapPanel.hidden = !visible.length;
    finder.classList.toggle('has-parking-map', !mapPanel.hidden);
    if (selected?.card.hidden) {
      selectLocation(null);
    } else {
      renderMapMarkers();
    }
    if (selected || !visible.length || (!refit && !wasHidden)) return;

    const first = visible[0].position;
    if (visible.every(({ position }) => position.lat === first.lat && position.lng === first.lng)) {
      map.setCenter(first);
      map.setZoom(14);
      return;
    }
    const bounds = new google.maps.LatLngBounds();
    visible.forEach(({ position }) => bounds.extend(position));
    map.fitBounds(bounds, 42);
  }

  function renderResults(query, refreshingCounts = false) {
    let count = 0;
    for (const location of locations) {
      const baysAvailable = okuOnly.checked ? location.okuAvailable : location.paidAvailable;
      const matches = location.searchText.includes(query) && (!okuOnly.checked || location.hasOku)
        && (!availableOnly.checked || baysAvailable)
        && (!favouritesOnly?.checked || favourites.has(location.id));
      if (!matches && location.card.contains(document.activeElement)) {
        locationsHeading.focus({ preventScroll: true });
      }
      location.card.hidden = !matches;
      if (matches) count++;
      if (!refreshingCounts) {
        location.card.querySelectorAll('[data-select-parking], [data-reserve-parking]').forEach(link => {
          const bookingUrl = new URL(link.href);
          if (okuOnly.checked) bookingUrl.searchParams.set('bay_type', 'oku');
          else bookingUrl.searchParams.delete('bay_type');
          link.href = bookingUrl.href;
        });
      }
    }
    const countKey = count === 1 ? '{count} location found' : '{count} locations found';
    listViewport.tabIndex = count > 1 ? 0 : -1;
    const countText = translate(countKey, { count });
    if (countLabel.textContent.trim() !== countText) countLabel.textContent = countText;
    empty.hidden = count > 0;
    clear.hidden = !query && !availableOnly.checked && !okuOnly.checked && !favouritesOnly?.checked;
    if (favouritesOnly) {
      const showingFavourites = favouritesOnly.checked;
      const hasSavedLocations = showingFavourites && locations.some(location => favourites.has(location.id));
      emptyDefault.hidden = showingFavourites;
      favouritesEmpty.hidden = !showingFavourites || hasSavedLocations;
      favouritesNoMatch.hidden = !hasSavedLocations;
    }
  }

  function applyFilters() {
    clearTimeout(searchTimeout);
    searchTimeout = undefined;
    renderResults(normalize(search.value));
    finder.classList.toggle('is-oku-search', okuOnly.checked);
    if (visibleCards()[0]) scrollToLocation(visibleCards()[0]);

    const url = new URL(window.location.href);
    const values = {
      q: search.value.trim(),
      available: availableOnly.checked ? '1' : '',
      oku: okuOnly.checked ? '1' : '',
      favourites: favouritesOnly?.checked ? '1' : '',
    };
    Object.entries(values).forEach(([key, value]) => {
      if (value) url.searchParams.set(key, value);
      else url.searchParams.delete(key);
    });
    if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);

    updateMarkers();
    syncCarousel();
    if (selected) {
      const detailsLink = mapDetailsContent.querySelector('[data-select-parking]');
      if (detailsLink && selected.bookingLink) detailsLink.href = selected.bookingLink.href;
    }
  }

  function filterAndRefresh() {
    applyFilters();
    refreshAvailability();
    if (!refreshing) setSearching(false);
  }

  function refreshFilters() {
    setSearching(true);
    filterAndRefresh();
  }

  function setSearching(active) {
    const text = active ? translate('Loading…') : '';
    searchStatus.toggleAttribute('data-searching', active);
    if (searchStatus.textContent !== text) searchStatus.textContent = text;
  }

  function updateAvailabilityRows(root, bays) {
    for (const row of root.querySelectorAll('[data-parking-bay]')) {
      const type = row.dataset.parkingBay;
      const isOku = type === 'oku';
      const { capacity, available } = bays[type];
      const status = row.querySelector('[data-bay-status]');
      const state = capacity === null ? 'unknown' : capacity === 0 ? 'none' : available === 0 ? 'full' : 'available';
      const label = {
        unknown: 'Availability unknown',
        none: isOku ? 'No OKU bays at this location' : 'No regular bays at this location',
        full: isOku ? 'OKU bays full' : 'Regular bays full',
        available: isOku
          ? (available === 1 ? '1 OKU bay available' : '{count} OKU bays available')
          : (available === 1 ? '1 regular bay available' : '{count} regular bays available'),
      }[state];
      status.dataset.bayStatus = state;
      status.dataset.bayLevel = state === 'available' ? (available <= 5 ? 'critical' : available <= 10 ? 'low' : 'normal') : '';
      const text = translate(label, { count: available });
      const statusLabel = status.querySelector('[data-bay-status-label]');
      if (statusLabel.textContent !== text) statusLabel.textContent = text;
      row.querySelector('[data-parking-bay-rate]').hidden = state === 'none' || (isOku && state === 'unknown');
      if (isOku) row.querySelector('[data-parking-eligibility]').hidden = !(capacity > 0);
    }
  }

  function setRefreshStatus(label, stale = false) {
    const text = label ? translate(label) : '';
    if (refreshStatus.textContent !== text) refreshStatus.textContent = text;
    refreshStatus.toggleAttribute('data-stale', stale);
  }

  function scheduleRefresh() {
    clearTimeout(refreshTimer);
    if (!document.hidden) refreshTimer = setTimeout(refreshAvailability, refreshInterval);
  }

  async function refreshLocations(signal) {
    const url = new URL(filters.action);
    url.searchParams.set('_locations', '1');
    const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin', signal });
    const version = response.headers.get('X-MyPark-Parking-Locations');
    if (!response.ok || response.redirected || !version) throw new Error('Parking locations unavailable');
    const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
    const nextList = fragment.querySelector('#find-parking-list');
    if (!nextList) throw new Error('Parking locations missing');

    const visibleId = leadingCard()?.dataset.parkingLocation;
    const active = document.activeElement;
    const focusId = active?.closest('[data-parking-location]')?.dataset.parkingLocation;
    const focusControl = ['[data-wish]', '[data-select-parking]', '[data-reserve-parking]', '[data-show-on-map]', '[data-verify-oku]']
      .find(selector => active?.matches(selector));
    const selectedId = selected?.id;
    if (selected) selectLocation(null);
    clearClusterMarkers();
    for (const location of mapped) {
      if (location.marker) location.marker.map = null;
    }

    locationList.replaceChildren(...nextList.children);
    finder.dataset.catalogVersion = version;
    locations = readLocations();
    mapped = locations.filter(location => location.position);
    mapLocate.hidden = !mapped.length;
    emptyDefault.querySelector('h3').textContent = translate(locations.length
      ? 'No matching parking locations.' : 'No parking locations yet.');
    emptyDefault.querySelector('p').hidden = !locations.length;
    favourites?.updateButtons(locationList);
    renderResults(normalize(search.value));
    if (userPosition) sortByDistance();
    if (map && !mapFailed) {
      mapped.forEach(addLocationMarker);
      const nextSelected = mapped.find(location => location.id === selectedId && !location.card.hidden);
      if (nextSelected) selectLocation(nextSelected, false);
      updateMarkers();
    } else {
      loadMap();
    }
    const restored = locations.find(location => location.id === (focusId ?? visibleId) && !location.card.hidden);
    if (restored) scrollToLocation(restored.card);
    syncCarousel();
    if (focusId) {
      const target = focusControl && restored?.card.querySelector(focusControl);
      (target && !target.closest('[hidden]') ? target : locationsHeading).focus({ preventScroll: true });
    }
  }

  async function refreshAvailability() {
    if (document.hidden || refreshing) return;
    refreshing = true;
    const controller = new AbortController();
    const deadline = setTimeout(() => controller.abort(), 10000);
    try {
      const response = await fetch('api/availability.php?view=counts', {
        cache: 'no-store',
        credentials: 'same-origin',
        signal: controller.signal,
      });
      if (!response.ok || response.redirected) throw new Error('Availability unavailable');
      const snapshot = await response.json();
      if (typeof snapshot.catalogVersion !== 'string' || !Array.isArray(snapshot.locations)) {
        throw new Error('Availability response is invalid');
      }
      const byId = new Map(snapshot.locations.map(location => [String(location.id), location.bays]));
      if (snapshot.catalogVersion !== finder.dataset.catalogVersion
          || byId.size !== locations.length || locations.some(location => !byId.has(location.id))) {
        await refreshLocations(controller.signal);
        setRefreshStatus('');
        return;
      }

      const validBay = bay => bay && (bay.capacity === null ? bay.available === null
        : Number.isSafeInteger(bay.capacity) && bay.capacity >= 0
          && Number.isSafeInteger(bay.available) && bay.available >= 0 && bay.available <= bay.capacity);
      if (Array.from(byId.values()).some(bays => !['regular', 'zone_b', 'oku'].every(type => validBay(bays?.[type])))) {
        throw new Error('Bay counts are invalid');
      }
      for (const location of locations) {
        const bays = byId.get(location.id);
        location.hasOku = bays.oku.capacity > 0;
        location.paidAvailable = bays.regular.available > 0 || bays.zone_b.available > 0;
        location.okuAvailable = bays.oku.available > 0;
        updateAvailabilityRows(location.availability, bays);
      }
      renderResults(normalize(search.value), true);
      updateMarkers(false);
      syncCarousel();
      if (selected) {
        const detailsAvailability = mapDetailsContent.querySelector('.find-parking-availability');
        if (detailsAvailability) updateAvailabilityRows(detailsAvailability, byId.get(selected.id));
      }
      setRefreshStatus('');
    } catch (_) {
      setRefreshStatus('Parking counts may be out of date.', true);
    } finally {
      clearTimeout(deadline);
      refreshing = false;
      if (!searchTimeout) setSearching(false);
      scheduleRefresh();
    }
  }

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) clearTimeout(refreshTimer);
    else refreshAvailability();
  });
  window.addEventListener('pageshow', event => {
    if (event.persisted) refreshAvailability();
  });
  window.addEventListener('online', refreshAvailability);
  window.addEventListener('offline', () => {
    setRefreshStatus('Parking counts may be out of date.', true);
  });
  scheduleRefresh();

  search.addEventListener('input', () => {
    clearTimeout(searchTimeout);
    setSearching(search.value.trim() !== '');
    searchTimeout = setTimeout(filterAndRefresh, 250);
  });
  filters.addEventListener('submit', event => {
    event.preventDefault();
    setSearching(search.value.trim() !== '');
    filterAndRefresh();
  });
  [availableOnly, okuOnly].forEach(input => input.addEventListener('change', refreshFilters));
  function clearFilters() {
    search.value = '';
    availableOnly.checked = false;
    okuOnly.checked = false;
    if (favouritesOnly) favouritesOnly.checked = false;
    refreshFilters();
    search.focus();
  }

  clear.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
    event.preventDefault();
    clearFilters();
  });

  if (favouritesOnly) {
    favouritesOnly.disabled = false;
    finder.querySelector('[data-favourites-filter]').hidden = false;
    favouritesOnly.addEventListener('change', refreshFilters);
    finder.querySelector('[data-show-all-parking]').addEventListener('click', clearFilters);
    favourites.onChange(() => {
      if (!favouritesOnly.checked) return;
      renderResults(normalize(search.value));
      updateMarkers(false);
      syncCarousel();
    });
  }
  applyFilters();

  function failMap() {
    clearTimeout(timeout);
    mapFailed = true;
    stopMapTheme?.();
    selectLocation(null);
    clearClusterMarkers();
    mapPanel.hidden = true;
    finder.classList.remove('has-parking-map');
    mapped.forEach(location => { location.button.hidden = true; });
    message.textContent = translate('Google Maps is unavailable. Select a location from the list.');
  }

  function addLocationMarker(location) {
    location.marker = new google.maps.marker.AdvancedMarkerElement({
      position: location.position,
      title: location.approximatePosition ? `${location.title} · ${translate('Approximate location')}` : location.title,
      gmpClickable: true,
    });
    location.marker.addEventListener('gmp-click', () => {
      selectLocation(location);
      scrollToLocation(location.card, reducedMotion.matches ? 'instant' : 'smooth');
    });
    location.button.hidden = false;
  }

  function loadMap() {
    if (mapLoading || mapFailed || !mapped.length) return;
    if (!finder.dataset.mapsKey) {
      failMap();
      return;
    }

    mapLoading = true;
    message.textContent = translate('Loading Google Maps…');
    window.gm_authFailure = failMap;
    window.myParkInitFindParking = async () => {
      if (mapFailed) return;
      try {
        const { ColorScheme, ControlPosition } = await google.maps.importLibrary('core');
        if (mapFailed) return;
        google.maps.OverlayView.preventMapHitsAndGesturesFrom(mapDetails);
        mapPanel.hidden = false;
        finder.classList.add('has-parking-map');
        stopMapTheme = window.MyParkMapTheme.mount(canvas, ColorScheme, {
          center: mapped[0]?.position ?? { lat: 5.4, lng: 117 },
          zoom: 8,
          mapId: finder.dataset.mapId,
          isFractionalZoomEnabled: true,
          gestureHandling: 'cooperative',
          mapTypeControl: false,
          streetViewControl: false,
        }, (nextMap, replacing) => {
          camera.cancel();
          mapPopup?.setMap(null);
          clearClusterMarkers();
          map = nextMap;
          map.controls[ControlPosition.INLINE_END_BLOCK_END].push(mapLocate);
          mapPopup = createMapPopup();
          map.addListener('dragstart', camera.cancel);
          map.addListener('idle', renderMapMarkers);
          map.addListener('click', () => {
            if (selected) selectLocation(null);
          });
          if (!replacing) {
            mapped.forEach(addLocationMarker);
            updateMarkers();
            syncCarousel();
            if (pendingLocation?.card === carouselCard) followLocation(pendingLocation);
            pendingLocation = undefined;
            return;
          }
          updateMarkers(false);
          if (userMarker) userMarker.map = map;
          if (selected) openLocation(selected);
        }, failMap);
        message.textContent = '';
        clearTimeout(timeout);
      } catch (_) {
        failMap();
      }
    };

    const params = new URLSearchParams({
      key: finder.dataset.mapsKey,
      v: 'weekly',
      loading: 'async',
      libraries: 'marker',
      callback: 'myParkInitFindParking',
      region: 'MY',
      language: document.documentElement.lang === 'zh-Hans' ? 'zh-CN' : document.documentElement.lang || 'en',
    });
    const script = document.createElement('script');
    script.async = true;
    script.src = 'https://maps.googleapis.com/maps/api/js?' + params;
    script.addEventListener('error', failMap, { once: true });
    timeout = setTimeout(failMap, 15000);
    document.head.append(script);
  }

  loadMap();
})();
