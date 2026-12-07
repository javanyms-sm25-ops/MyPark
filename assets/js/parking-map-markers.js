(() => {
  'use strict';

  const clusterRadius = 48;
  const individualPinZoom = 18;

  function createClusters(translate, onZoom) {
    const clusters = new Map();
    let pins = new Set();
    let currentMap;

    function clear() {
      for (const marker of clusters.values()) marker.map = null;
      for (const marker of pins) marker.map = null;
      clusters.clear();
      pins.clear();
    }

    function createMarker(map, members) {
      const maps = window.google.maps;
      const bounds = new maps.LatLngBounds();
      members.forEach(location => bounds.extend(location.position));
      const position = bounds.getCenter();
      const badge = document.createElement('span');
      badge.className = 'parking-map-cluster';
      badge.setAttribute('aria-hidden', 'true');
      const count = document.createElement('span');
      count.className = 'parking-map-cluster-count';
      count.textContent = new Intl.NumberFormat(document.documentElement.lang || 'en').format(members.length);
      badge.append(count);
      const marker = new maps.marker.AdvancedMarkerElement({
        map, position, anchorTop: '-50%', zIndex: 0, gmpClickable: true,
        title: translate('Zoom in to see {count} parking locations', { count: members.length }),
      });
      marker.append(badge);
      marker.addEventListener('gmp-click', () => {
        onZoom();
        if (bounds.getNorthEast().equals(bounds.getSouthWest())) {
          map.panTo(position);
          map.setZoom(individualPinZoom);
        } else {
          map.fitBounds(bounds, 56);
        }
      });
      return marker;
    }

    function render(map, locations, selectedId) {
      if (map !== currentMap) {
        clear();
        currentMap = map;
      }
      const projection = map.getProjection();
      const zoom = map.getZoom();
      const radius = clusterRadius / 2 ** zoom;
      const groups = [];
      for (const location of locations) {
        const point = location.id !== selectedId && zoom != null && zoom < individualPinZoom
          ? projection?.fromLatLngToPoint(new google.maps.LatLng(location.position)) : null;
        const nearby = point && groups.find(group => group.point
          && Math.hypot(point.x - group.point.x, point.y - group.point.y) <= radius);
        if (nearby) nearby.members.push(location);
        else groups.push({ point, members: [location] });
      }

      const nextPins = new Set();
      const activeClusters = new Set();
      for (const { members } of groups) {
        if (members.length === 1) {
          nextPins.add(members[0].marker);
          continue;
        }
        const key = JSON.stringify(members.map(({ id, position }) => [id, position.lat, position.lng]));
        activeClusters.add(key);
        if (!clusters.has(key)) clusters.set(key, createMarker(map, members));
      }
      for (const [key, marker] of clusters) {
        if (activeClusters.has(key)) continue;
        marker.map = null;
        clusters.delete(key);
      }
      for (const marker of pins) {
        if (!nextPins.has(marker)) marker.map = null;
      }
      for (const marker of nextPins) {
        if (marker.map !== map) marker.map = map;
      }
      pins = nextPins;
    }

    return { clear, render };
  }

  function connectLocateButton(button, status, translate, onPosition) {
    function locate(manual) {
      if (button.hidden || button.disabled) return;
      if (!window.isSecureContext || !navigator.geolocation) {
        status.textContent = translate('Location access requires HTTPS or localhost. You can still search for parking.');
        return;
      }
      button.disabled = true;
      status.textContent = translate('Finding your location…');
      navigator.geolocation.getCurrentPosition(({ coords }) => {
        button.disabled = false;
        if (!Number.isFinite(coords.latitude) || !Number.isFinite(coords.longitude)
            || !Number.isFinite(coords.accuracy) || coords.accuracy > 1000) {
          status.textContent = translate('Location is too imprecise. Try again or search by name.');
          return;
        }
        status.textContent = '';
        onPosition({ lat: coords.latitude, lng: coords.longitude }, manual);
      }, error => {
        button.disabled = false;
        status.textContent = translate(error.code === 1
          ? 'Allow location access or search by name.'
          : 'Couldn’t find your location. Try again or search by name.');
      }, { enableHighAccuracy: true, timeout: 10000, maximumAge: manual ? 0 : 30000 });
    }

    button.addEventListener('click', () => locate(true));
    return locate;
  }

  function showCurrentPosition(map, position, marker, translate) {
    if (marker) {
      marker.position = position;
      marker.map = map;
    } else {
      const dot = document.createElement('span');
      dot.className = 'parking-map-location-dot';
      marker = new google.maps.marker.AdvancedMarkerElement({
        map, position, title: translate('Your location'), anchorTop: '-50%', zIndex: 3,
      });
      marker.append(dot);
    }
    map.panTo(position);
    map.setZoom(14);
    return marker;
  }

  window.MyParkMapMarkers = { createClusters, connectLocateButton, showCurrentPosition };
})();
