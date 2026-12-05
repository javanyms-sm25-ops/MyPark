<?php

/** Estimate closed circuits using GPS fixes within each uninterrupted recording segment. */
function patrol_route_lap_finishes(array $paths): array {
    $finishes = [];
    $offset = 0;
    foreach ($paths as $path) {
        $start = $path[0];
        $previous = $start;
        $distance = $area = 0.0;
        $previousX = $previousY = 0.0;
        $leftStart = false;
        $longitudeScale = 111195 * cos(deg2rad($start['lat']));
        foreach ($path as $index => $point) {
            $x = ($point['lng'] - $start['lng']) * $longitudeScale;
            $y = ($point['lat'] - $start['lat']) * 111195;
            $fromStart = hypot($x, $y);
            $distance += attendance_distance($previous['lat'], $previous['lng'], $point['lat'], $point['lng']);
            $area += ($previousX * $y - $x * $previousY) / 2;
            $leftStart = $leftStart || $fromStart >= 25;
            // Minimum travel and enclosed area reject stationary jitter and straight out-and-back trips.
            if ($leftStart && $fromStart <= 12 && $distance >= 80 && abs($area) >= 150) {
                $finishes[] = $offset + $index;
                $distance = $area = 0.0;
                $leftStart = false;
            }
            $previous = $point;
            $previousX = $x;
            $previousY = $y;
        }
        $offset += count($path);
    }
    return $finishes;
}

function patrol_route_view(array $points, bool $simulated): void {
    if (!$points) {
        echo '<p class="muted">No route points available. Manual patrols have no map, and GPS routes are available for seven days.</p>';
        return;
    }
    $configPath = dirname(__DIR__) . '/config/maps.local.php';
    $maps = is_file($configPath) ? require $configPath : [];
    $mapKey = trim((string)($maps['api_key'] ?? ''));
    $mapId = trim((string)($maps['map_id'] ?? ''));
    $coordinates = [];
    foreach ($points as $point) {
        $coordinates[$point['segment']][] = ['lat' => (float)$point['lat'], 'lng' => (float)$point['lng']];
    }
    $paths = array_values($coordinates);
    $finishes = patrol_route_lap_finishes($paths);
    $laps = count($finishes);
    ?>
    <figure class="patrol-route" data-patrol-route data-maps-key="<?= e($mapKey) ?>" data-maps-id="<?= e($mapId) ?>">
      <figcaption><?= $simulated ? 'Simulated route · Fictional staff activity' : 'Recorded route · GPS estimate' ?></figcaption>
      <p class="muted patrol-route-message" role="status" data-patrol-map-message><?= $mapKey === '' ? 'Street map unavailable.' : 'Loading street map…' ?></p>
      <div class="patrol-map-frame" data-patrol-map-frame hidden>
        <div class="patrol-street-map" data-patrol-map role="region" aria-label="Patrol street map"></div>
        <output class="patrol-map-laps" aria-label="Estimated completed loops" data-patrol-lap-count><?= e($laps) ?> <?= $laps === 1 ? 'loop' : 'loops' ?> estimated</output>
      </div>
      <script type="application/json" data-patrol-coordinates><?= json_encode($paths, JSON_THROW_ON_ERROR) ?></script>
      <script type="application/json" data-patrol-lap-finishes><?= json_encode($finishes, JSON_THROW_ON_ERROR) ?></script>
      <div class="patrol-map-actions" data-patrol-map-actions hidden>
        <button class="btn btn-secondary" type="button" data-patrol-fit>Fit route</button>
        <button class="btn btn-secondary" type="button" data-patrol-replay><?= $simulated ? 'Play simulated route' : 'Replay route' ?></button>
      </div>
    </figure>
    <?php if ($mapKey !== ''): ?>
      <script src="assets/js/map-theme.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/map-theme.js') ?>" defer></script>
    <?php endif; ?>
    <?php
}
