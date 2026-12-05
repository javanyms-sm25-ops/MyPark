<?php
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

    $mean = array_sum(array_column($points,'lat')) / count($points);
    $factor = cos(deg2rad($mean));
    $longitudes = array_map(static fn($v)=>(float)$v*$factor,array_column($points,'lng'));
    $latitudes = array_map('floatval',array_column($points,'lat'));
    $minX=min($longitudes); $minY=min($latitudes);
    $scale=min(580/max(.0001,max($longitudes)-$minX),240/max(.0001,max($latitudes)-$minY));
    $left=(640-(max($longitudes)-$minX)*$scale)/2;
    $bottom=(300+(max($latitudes)-$minY)*$scale)/2;
    $segments = [];
    foreach ($points as $i=>$point) {
        $segments[$point['segment']][] = [round($left+($longitudes[$i]-$minX)*$scale,1),round($bottom-($latitudes[$i]-$minY)*$scale,1)];
    }
    ?>
    <figure class="patrol-route" data-patrol-route data-maps-key="<?= e($mapKey) ?>" data-maps-id="<?= e($mapId) ?>">
      <figcaption><?= $simulated ? 'Simulated route · Fictional staff activity' : 'Recorded route · GPS estimate' ?></figcaption>
      <p class="muted patrol-route-message" role="status" data-patrol-map-message><?= $mapKey === '' ? 'Street map unavailable. Showing the route trace.' : 'Loading street map…' ?></p>
      <div class="patrol-street-map" data-patrol-map role="region" aria-label="Patrol street map" hidden></div>
      <script type="application/json" data-patrol-coordinates><?= json_encode(array_values($coordinates), JSON_THROW_ON_ERROR) ?></script>
      <svg class="patrol-route-trace" viewBox="0 0 640 300" role="img" aria-label="Patrol route trace with a separate line for each recording segment">
        <?php foreach ($segments as $segment): ?>
          <polyline points="<?= e(implode(' ',array_map(static fn($xy)=>implode(',',$xy),$segment))) ?>" />
          <?php if (count($segment)===1): ?><circle cx="<?= e($segment[0][0]) ?>" cy="<?= e($segment[0][1]) ?>" r="4" /><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($simulated): ?><circle data-replay-position r="7" hidden /><?php endif; ?>
      </svg>
      <button class="btn btn-secondary" type="button" data-patrol-fit hidden>Fit route</button>
      <?php if ($simulated): ?>
        <button class="btn btn-secondary" type="button" data-patrol-replay>Play simulated route</button>
        <script type="application/json" data-replay-points><?= json_encode(array_merge(...array_values($segments)),JSON_THROW_ON_ERROR) ?></script>
      <?php endif; ?>
    </figure>
    <?php if ($mapKey !== ''): ?>
      <script src="assets/js/map-theme.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/map-theme.js') ?>" defer></script>
    <?php endif; ?>
    <?php
}
