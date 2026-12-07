<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/parking-banner.php';
require_login();

if (in_array(me()['role'], ['admin', 'superadmin'], true)) {
    header('Location: ' . mypark_page_url(mypark_portal_home(me()['role'])), true, 303);
    exit;
}
if (me()['role'] === 'staff') {
    header('Location: ' . mypark_page_url('staff/dashboard.php'), true, 303);
    exit;
}

$userId = me()['id'];
require_once dirname(__DIR__, 2) . '/includes/parking-booking.php';
require_once dirname(__DIR__, 2) . '/includes/wallet-rewards.php';
require_once dirname(__DIR__, 2) . '/includes/smart-parking.php';
require_once dirname(__DIR__, 2) . '/includes/customer-onboarding.php';
$useOkuParking = oku_is_approved($userId);
$vehicleSelectionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (in_array($action, ['add_booking_vehicle', 'review_parking', 'start_parking', 'edit_parking'], true)) {
        require __DIR__ . '/parking-details.php';
        return;
    }
    check_csrf();
    if (isset($_POST['manage_session']) && in_array($action, ['cancel', 'change_parking_bay'], true)) {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            if ($id === false) throw new RuntimeException('Booking not found.', 404);
            if ($action === 'cancel') {
                cancel_booking($id, $userId);
                $managementMessage = 'Booking cancelled.';
            } else {
                change_parking_bay(me(), $id, $_POST['bay_type'] ?? '');
                $managementMessage = 'Parking bay type updated.';
            }
        } catch (RuntimeException $error) {
            $managementMessage = $error->getMessage();
            http_response_code($error->getCode());
            $managementError = true;
            $openSessionId = $id;
        }
        if (!isset($managementError)) {
            flash(['message' => $managementMessage, 'type' => 'success']);
            header('Location: ' . mypark_page_url('pages/parking/dashboard.php#active-parking-title'), true, 303);
            exit;
        }
    } elseif ($action === 'select_vehicle' && me()['role'] === 'user') {
        try {
            $updated = change_saved_vehicle($userId, ['vehicle_action' => 'select', 'vehicle_id' => $_POST['vehicle_id'] ?? '']);
            flash($updated['message']);
            header('Location: ' . mypark_page_url('pages/parking/dashboard.php#selected-vehicle'), true, 303);
            exit;
        } catch (InvalidArgumentException | RuntimeException $error) {
            $vehicleSelectionError = $error->getMessage();
            http_response_code($error->getCode() ?: 422);
        }
    } else {
        if ($action !== 'cancel') {
            http_response_code(400);
            exit;
        }
        header('Location: ' . mypark_page_url('pages/payments/receipts.php?type=parking#parking-sessions'), true, 308);
        exit;
    }
}

$resume = parking_resume_fields($_GET);
if (is_string($_GET['vehicle_id'] ?? null)) {
    $resume['vehicle_id'] = $_GET['vehicle_id'];
}
if ($resume) {
    header('Location: ' . mypark_page_url('pages/parking/parking-details.php?' . http_build_query($resume)), true, 303);
    exit;
}

$wallet = wallet();
$reward = wallet_reward_status($wallet);
$activeMemberPass = null;
foreach (parking_pass_member_terms($userId) as $memberPass) {
    if (parking_pass_status($memberPass, time()) === 'active') {
        $activeMemberPass = $memberPass;
        break;
    }
}
$lots = active_parking_locations();
$rankedLots = popular_parking_locations($lots, MyParkData::$records['bookings']);
$popularLots = array_slice($rankedLots, 0, 8);
$bannerSlides = parking_banner_slides($rankedLots);
$lotAreas = array_map(static fn(array $lot): string => $lot['city'] ?? $lot['state'] ?? '', $popularLots);
$locationMapLinks = [
    'Kota Kinabalu Waterfront' => 'https://www.google.com/maps/search/?api=1&query=KK%20Waterfront%2C%20Kota%20Kinabalu&query_place_id=ChIJgY6SMZJpOzIR0-2MreF6hDA',
    'Sandakan Central Parking' => 'https://www.google.com/maps?cid=2288017653792329171',
    'Tawau Tanjung Market' => 'https://www.google.com/maps/search/?api=1&query=Tawau%20Tanjung%20Market%2C%20Sabah&query_place_id=ChIJ1T2ghWSeFTIRXimi6GGgzxQ',
    'TAR UMT Sabah' => 'https://www.google.com/maps/search/?api=1&query=TAR%20UMT%20Sabah%2C%20Kota%20Kinabalu&query_place_id=ChIJ8VsyzltmOzIRX7xFwXfPe_w',
];
$occupiedByLot = parking_occupancy_by_lot(MyParkData::$records['bookings']);
$bookings = array_values(array_filter(MyParkData::$records['bookings'], fn($booking) => $booking['user_id'] === $userId));
$completedBookings = array_filter($bookings, fn($booking) => $booking['status'] === 'completed');
$upcomingBookings = array_values(array_filter($bookings, static fn(array $booking): bool => $booking['status'] === 'scheduled'));
usort($upcomingBookings, static fn(array $first, array $second): int => $first['starts_at'] <=> $second['starts_at']);
$vehicleState = ['vehicles' => [], 'selected_id' => null, 'default_id' => null];
if (me()['role'] === 'user') {
    header('Cache-Control: private, no-store');
    try {
        $vehicleState = saved_vehicle_state($userId);
    } catch (RuntimeException $error) {
        $vehicleSelectionError = $error->getMessage();
        http_response_code(503);
    }
}

$parkingNow = time();
$parkingSessions = [];
foreach ($bookings as $booking) {
    if ($booking['status'] !== 'active') continue;
    $end = booking_expiry($booking);
    if ($end !== null && $end <= $parkingNow) continue;
    $hours = parking_duration_hours($booking['hours'] ?? null);
    $parkingSessions[] = ['booking' => $booking, 'end' => $end, 'duration' => $hours === false ? null : (int)($hours * 3600)];
}
usort($parkingSessions, static fn($first, $second) => ($first['end'] ?? PHP_INT_MAX) <=> ($second['end'] ?? PHP_INT_MAX));
$parkingCount = count($parkingSessions);
$focusSession = array_search($openSessionId ?? false, array_column(array_column($parkingSessions, 'booking'), 'id'), true);
if ($focusSession !== false && $focusSession > 0) {
    // Keep the action's error next to the session it applies to.
    array_unshift($parkingSessions, ...array_splice($parkingSessions, $focusSession, 1));
}

$quickRebook = smart_rebook($completedBookings, $lots, $vehicleState['vehicles'], me());
head('MyPark', 'member-home');
?>
<link rel="stylesheet" href="assets/css/smart-parking.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/smart-parking.css') ?>">
<link rel="stylesheet" href="assets/css/parking-banner.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/parking-banner.css') ?>">

<?php if (isset($_GET['cancel_session'])) {
    $cancelReturn = 'pages/parking/dashboard.php#active-parking-title';
    $cancelFromDashboard = true;
    require dirname(__DIR__, 2) . '/includes/parking-cancellation-review.php';
} ?>

<?php if ($parkingCount || !empty($managementError)): ?>
  <?php require dirname(__DIR__, 2) . '/includes/active-parking-card.php'; ?>
<?php endif; ?>

<?php if ($upcomingBookings): ?>
  <section class="card parking-upcoming" aria-labelledby="parking-upcoming-title">
    <h2 id="parking-upcoming-title"><?= te('Upcoming parking') ?></h2>
    <ul>
      <?php foreach (array_slice($upcomingBookings, 0, 3) as $upcoming): ?>
        <li>
          <div>
            <strong><?= e($upcoming['lot']) ?> · <?= te('Bay {bay}', ['bay' => $upcoming['space_id']]) ?></strong>
            <p class="hint"><?= e($upcoming['plate']) ?> · <time datetime="<?= e(date(DATE_ATOM, $upcoming['starts_at'])) ?>"><?= e(date('d M Y, H:i', $upcoming['starts_at'])) ?> MYT</time></p>
          </div>
          <a class="btn btn-secondary" href="pages/support/ticket.php?id=<?= e($upcoming['id']) ?>"><?= te('View ticket') ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
    <a href="pages/payments/receipts.php?type=parking#parking-sessions"><?= te('Manage parking sessions') ?></a>
  </section>
<?php endif; ?>

<section class="hero dashboard-hero parking-banner" aria-labelledby="dashboard-heading" data-parking-banner>
  <?php parking_banner_photo($bannerSlides); ?>
  <div class="dashboard-hero__content">
    <p class="eyebrow"><?= te('WELCOME BACK, {name}', ['name' => me()['name']]) ?></p>
    <h1 id="dashboard-heading"><?= te('Find your space.') ?><br><span><?= te('Enjoy the journey.') ?></span></h1>
    <p><?= te('Discover convenient parking in Kota Kinabalu, Sandakan, Tawau and beyond.') ?></p>
    <div class="row">
      <a class="btn" href="pages/parking/find_parking.php"><?= te('Find parking') ?> <span aria-hidden="true">→</span></a>
    </div>
  </div>
  <aside class="dashboard-wallet" aria-labelledby="dashboard-wallet-title"
    data-wallet-user="<?= e($userId) ?>"
    data-wallet-balance="RM <?= e(number_format($wallet['balance'], 2)) ?>">
    <p id="dashboard-wallet-title" class="dashboard-wallet__label"><?= te('Wallet balance') ?></p>
    <div class="dashboard-wallet__row">
      <strong id="dashboard-wallet-amount" class="dashboard-wallet__amount" data-wallet-amount aria-live="polite" aria-atomic="true">RM ••••</strong>
      <button type="button" class="dashboard-wallet__toggle" aria-label="<?= te('Show wallet balance') ?>"
        aria-controls="dashboard-wallet-amount" hidden>
        <svg class="dashboard-wallet__eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
          <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
          <circle cx="12" cy="12" r="3" />
          <path class="dashboard-wallet__slash" d="M3 3 21 21" />
        </svg>
      </button>
    </div>
    <a class="dashboard-wallet__link" href="pages/payments/wallet.php"><?= te('Manage wallet') ?> <span aria-hidden="true">→</span></a>
  </aside>
  <?php parking_banner_controls($bannerSlides); ?>
</section>

<?php if (!$parkingCount && empty($managementError)): ?>
  <?php require dirname(__DIR__, 2) . '/includes/active-parking-card.php'; ?>
<?php endif; ?>

<?php if (me()['role'] === 'user') require dirname(__DIR__, 2) . '/includes/vehicle-selector.php'; ?>

<div class="dashboard-benefits">
  <div class="card dashboard-rewards">
    <div class="dashboard-rewards__summary">
      <span class="dashboard-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" focusable="false">
          <path d="m4 11 7-7a1.5 1.5 0 0 1 2.1 0l1.5 1.5a2.6 2.6 0 0 0 3.7 3.7l1.7 1.7a1.5 1.5 0 0 1 0 2.1l-7 7a1.5 1.5 0 0 1-2.1 0l-1.5-1.5a2.6 2.6 0 0 0-3.7-3.7L4 13.1a1.5 1.5 0 0 1 0-2.1Z"/>
        </svg>
      </span>
      <div class="dashboard-rewards__details">
        <small><?= te('Monthly parking pass') ?></small>
        <b><?= te($activeMemberPass ? 'Active pass' : 'No active pass') ?></b>
        <?php if ($activeMemberPass): ?>
          <small><?= te('Valid until') ?> · <?= e(parking_pass_time($activeMemberPass['ends_at'])) ?></small>
        <?php endif; ?>
      </div>
    </div>
    <a class="btn btn-secondary" href="pages/parking/parking-pass.php"><?= te('View parking pass') ?></a>
  </div>
  <div class="card dashboard-rewards">
    <div class="dashboard-rewards__summary">
      <span class="dashboard-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" focusable="false">
          <circle cx="12" cy="9" r="6.5"/><path d="m7.5 14-2 7 4-1.4 2.5 1.4 2.5-1.4 4 1.4-2-7"/>
          <path d="m12 5.8.9 2 2.1.3-1.5 1.5.4 2.1-1.9-1-1.9 1 .4-2.1L9 8.1l2.1-.3Z" fill="currentColor" stroke="none"/>
        </svg>
      </span>
      <div class="dashboard-rewards__details"><small><?= te('Reward points') ?></small><b><?= e($reward['available']) ?></b></div>
    </div>
    <a class="btn btn-secondary" href="pages/payments/wallet.php#rewards"><?= te($reward['needed'] === 0 ? 'Claim wallet reward' : 'View rewards') ?></a>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/includes/customer-onboarding-checklist.php'; ?>

<?php if ($quickRebook): ?>
<section class="card smart-panel smart-rebook" aria-labelledby="quick-rebook-title">
  <div class="smart-rebook__summary">
    <span class="dashboard-card-icon smart-rebook__icon" aria-hidden="true">
      <svg width="46" height="46" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" focusable="false">
        <path d="M22 39H9a6 6 0 0 1-6-6V10a6 6 0 0 1 6-6h23a6 6 0 0 1 6 6v8M15 31V14h6a4.5 4.5 0 0 1 0 9h-6"/>
        <circle cx="35" cy="35" r="10"/>
        <path d="M35 30v5l3 1.5"/>
      </svg>
    </span>
    <div class="smart-rebook__details">
      <h2 id="quick-rebook-title"><?= te('Park again') ?></h2>
      <p class="smart-rebook__location"><?= e($quickRebook['name']) ?></p>
      <p class="smart-rebook__duration">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false">
          <circle cx="12" cy="12" r="9.5"/><path d="M12 7v5l4 2.5"/>
        </svg>
        <span><?= e(parking_duration_label($quickRebook['hours'])) ?></span>
      </p>
    </div>
  </div>
  <a class="btn smart-rebook__action" href="<?= e($quickRebook['url']) ?>">
    <span><?= te('Review & park again') ?></span>
    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
      <path d="M3 12h17m-6-6 6 6-6 6"/>
    </svg>
  </a>
</section>
<?php endif; ?>

<div class="dashboard-location-heading">
  <h2 id="locations" tabindex="-1"><?= te('Popular parking locations') ?></h2>
  <a class="btn btn-secondary" href="pages/parking/find_parking.php?favourites=1" data-view-favourites hidden>
    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 5.6a4.6 4.6 0 0 0-6.5 0L12 7.9 9.7 5.6a4.6 4.6 0 0 0-6.5 6.5l8.8 8.8 8.8-8.8a4.6 4.6 0 0 0 0-6.5Z"/></svg>
    <?= te('Favourites') ?>
  </a>
</div>

<section class="dashboard-location-filters" aria-label="<?= te('Search parking locations') ?>">
  <div class="dashboard-location-search">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
    <input id="lotSearch" type="search" aria-label="<?= te('Search name, city, state or address') ?>" placeholder="<?= te('Search parking locations') ?>" aria-controls="popular-location-grid">
  </div>
  <select id="cityFilter" aria-label="<?= te('City or state') ?>" aria-controls="popular-location-grid">
    <option value=""><?= te('All locations') ?></option>
    <?php foreach (array_unique(array_filter($lotAreas)) as $area): ?>
      <option><?= e($area) ?></option>
    <?php endforeach; ?>
  </select>
</section>

<section class="lot-grid dashboard-location-grid" id="popular-location-grid" aria-labelledby="locations">
  <?php foreach ($popularLots as $index => $lot): ?>
    <?php
    $photo = parking_location_photo_src($lot);
    $region = ($lot['state'] ?? 'Sabah') . ', Malaysia';
    $addressParts = array_filter([$lot['address'] ?? '', $lot['city'] ?? '', $lot['state'] ?? '']);
    $areaParts = array_unique(array_filter([$lot['city'] ?? '', $lot['state'] ?? '']));
    $zone = parking_lot_zone($lot);
    $bays = parking_bay_counts($lot, $occupiedByLot[$lot['id']] ?? []);
    $canSelectLocation = !$useOkuParking || $bays['oku']['available'] > 0;
    $detailsQuery = ['lot_id' => $lot['id']] + ($useOkuParking ? ['bay_type' => 'oku'] : []);
    $detailsUrl = 'pages/parking/parking-details.php?' . http_build_query($detailsQuery);
    $unavailableLabel = match ($bays['oku']['capacity']) {
        null => 'Capacity unavailable',
        0 => 'No OKU bays at this location',
        default => 'OKU bays full',
    };
    $hourly = number_format(parking_hourly_cents($zone, $lot['id']) / 100, 2);
    $dailyCents = parking_daily_cents($zone, $lot['id']);
    $daily = number_format($dailyCents / 100, $dailyCents % 100 === 0 ? 0 : 2);
    $mapParams = [
        'api' => 1,
        'query' => implode(', ', array_filter([$lot['name'], $lot['address'] ?? '', $lot['city'] ?? '', $region])),
    ];
    $mapUrl = $locationMapLinks[$lot['name']]
        ?? 'https://www.google.com/maps/search/?' . http_build_query($mapParams, '', '&', PHP_QUERY_RFC3986);
    ?>
    <article class="card lot-card" data-city="<?= e($lotAreas[$index]) ?>" data-name="<?= e(strtolower(implode(' ', [$lot['name'], ...$addressParts]))) ?>">
      <div class="lot-cover">
        <a class="lot-cover-link" <?= $canSelectLocation ? 'href="' . e($detailsUrl) . '"' : 'role="link" aria-disabled="true"' ?>
           aria-label="<?= te('View parking details for {location}', ['location' => $lot['name']]) ?>">
          <?php if ($photo !== null): ?>
            <img class="lot-photo" src="<?= e($photo) ?>" alt="" loading="lazy" decoding="async">
          <?php endif; ?>
          <?php if ($photo === null): ?><span class="dashboard-location-photo-placeholder" aria-hidden="true">P</span><?php endif; ?>
        </a>
        <button type="button" class="heart" data-wish="<?= e($lot['id']) ?>" data-wish-icon aria-pressed="false" hidden
                aria-label="<?= te('Favourite {location}', ['location' => $lot['name']]) ?>">
          <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 5.6a4.6 4.6 0 0 0-6.5 0L12 7.9 9.7 5.6a4.6 4.6 0 0 0-6.5 6.5l8.8 8.8 8.8-8.8a4.6 4.6 0 0 0 0-6.5Z"/></svg>
        </button>
      </div>
      <div class="dashboard-location-summary">
        <h3><?= e($lot['name']) ?></h3>
        <?php if ($addressParts): ?><p title="<?= e(implode(' · ', $addressParts)) ?>"><?= e(implode(', ', $areaParts ?: $addressParts)) ?></p><?php endif; ?>
        <span class="dashboard-location-zone"><?= te($zone === 'zone_b' ? 'Zone B · Covered' : 'Zone A · Uncovered') ?></span>
      </div>
      <div class="dashboard-location-price">
        <strong><?= te('RM{amount}/hr', ['amount' => $hourly]) ?></strong>
        <span><?= te('Max RM{amount}/day', ['amount' => $daily]) ?></span>
      </div>
      <dl class="dashboard-location-bays">
        <?php foreach ([$zone, 'oku'] as $type):
            $capacity = $bays[$type]['capacity'];
            $available = $bays[$type]['available'];
        ?>
          <div>
            <dt>
              <?php if ($type === 'oku'): ?>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="3.5" r="1.4"/><path d="m10.8 6 .7 7h6l2.5 5h2M11 9h5m-7.8.8a5.6 5.6 0 1 0 7.9 7.8"/></svg>
              <?php else: ?>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 17v2m14-2v2M4 11l1.5-4A2 2 0 0 1 7.4 5h9.2a2 2 0 0 1 1.9 2l1.5 4M7 14h.01M17 14h.01"/><rect x="3" y="10" width="18" height="7" rx="2"/></svg>
              <?php endif; ?>
              <span class="validation-sr-only"><?= te($type === 'oku' ? 'OKU parking' : 'Regular bays') ?></span>
            </dt>
            <dd>
              <?php if ($capacity === null): ?>
                <?= te('Capacity unavailable') ?>
              <?php elseif ($capacity === 0): ?>
                <span aria-hidden="true">—</span><span class="validation-sr-only"><?= te('Not offered') ?></span>
              <?php else: ?>
                <strong class="dashboard-bay-status" data-full="<?= $available === 0 ? 'true' : 'false' ?>">
                  <?= $available === 0 ? te('Full') : te('{count} available', ['count' => $available]) ?>
                  <?php if ($type === 'oku'): ?> · <?= te('Free') ?><?php endif; ?>
                </strong>
              <?php endif; ?>
            </dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="lot-actions">
        <a class="btn btn-secondary" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener"><?= te('View map') ?></a>
        <?php if ($canSelectLocation): ?>
          <a class="btn" href="<?= e($detailsUrl) ?>"><?= te('Select location') ?></a>
        <?php else: ?>
          <button type="button" class="btn" disabled title="<?= te($unavailableLabel) ?>"><?= te('Select location') ?></button>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</section>

<p class="section-link">
  <a class="btn btn-secondary" href="pages/parking/find_parking.php"><?= te('Find parking') ?> <span aria-hidden="true">→</span></a>
</p>

<script src="assets/js/parking-favourites.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/parking-favourites.js') ?>" defer></script>
<?php foot(vehicleState: $vehicleState); ?>
