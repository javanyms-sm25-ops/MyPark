<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/parking-location-photo.php';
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
$parkingPaymentCounts = [];
foreach (MyParkData::$records['bookings'] as $booking) {
    $lotId = $booking['lot_id'] ?? null;
    $paidCents = $booking['paid_amount_cents'] ?? (int)round((float)($booking['fee'] ?? 0) * 100);
    if ($lotId === null || $paidCents <= 0 || !empty($booking['refunded_at'])
        || !in_array($booking['status'] ?? '', ['scheduled', 'active', 'completed'], true)) continue;
    $parkingPaymentCounts[$lotId] = ($parkingPaymentCounts[$lotId] ?? 0) + 1;
}
$popularLots = $lots;
usort($popularLots, static fn(array $first, array $second): int =>
    ($parkingPaymentCounts[$second['id']] ?? 0) <=> ($parkingPaymentCounts[$first['id']] ?? 0));
$popularLots = array_slice($popularLots, 0, 8);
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

<section class="hero dashboard-hero" aria-labelledby="dashboard-heading">
  <img class="dashboard-hero__photo" src="assets/images/parkingmaps/kota-kinabalu-waterfront.webp" alt=""
    width="960" height="480" fetchpriority="high">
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
  <p class="dashboard-hero__caption"><?= e('Kota Kinabalu Waterfront') ?></p>
</section>

<?php if (!$parkingCount && empty($managementError)): ?>
  <?php require dirname(__DIR__, 2) . '/includes/active-parking-card.php'; ?>
<?php endif; ?>

<?php if (me()['role'] === 'user') require dirname(__DIR__, 2) . '/includes/vehicle-selector.php'; ?>

<section class="stats">
  <div class="card dashboard-rewards">
    <div>
      <small><?= te('Monthly parking pass') ?></small>
      <b><?= te($activeMemberPass ? 'Active pass' : 'No active pass') ?></b>
      <?php if ($activeMemberPass): ?>
        <small><?= te('Valid until') ?> · <?= e(parking_pass_time($activeMemberPass['ends_at'])) ?></small>
      <?php endif; ?>
    </div>
    <a class="btn btn-secondary" href="pages/parking/parking-pass.php"><?= te('View parking pass') ?></a>
  </div>
  <div class="card dashboard-rewards">
    <div><small><?= te('Reward points') ?></small><b><?= e($reward['available']) ?></b></div>
    <a class="btn btn-secondary" href="pages/payments/wallet.php#rewards"><?= te($reward['needed'] === 0 ? 'Claim wallet reward' : 'View rewards') ?></a>
  </div>
</section>

<?php require dirname(__DIR__, 2) . '/includes/customer-onboarding-checklist.php'; ?>

<?php if ($quickRebook): ?>
<section class="card smart-panel smart-rebook" aria-labelledby="quick-rebook-title">
  <div><h2 id="quick-rebook-title"><?= te('Park again') ?></h2>
    <p><?= e($quickRebook['name']) ?> · <?= e(parking_duration_label($quickRebook['hours'])) ?></p></div>
  <a class="btn btn-secondary" href="<?= e($quickRebook['url']) ?>"><?= te('Review parking details') ?></a>
</section>
<?php endif; ?>

<div class="dashboard-location-heading">
  <h2 id="locations" tabindex="-1"><?= te('Popular parking locations') ?></h2>
  <a class="btn btn-secondary" href="pages/parking/find_parking.php?favourites=1" data-view-favourites hidden><?= te('View favourites') ?></a>
</div>

<section class="row card filters" aria-label="Search parking locations">
  <input id="lotSearch" type="search" aria-label="<?= te('Search name, city, state or address') ?>" placeholder="<?= te('Search name, city, state or address') ?>">
  <select id="cityFilter" aria-label="<?= te('City or state') ?>">
    <option value=""><?= te('All locations') ?></option>
    <?php foreach (array_unique(array_filter($lotAreas)) as $area): ?>
      <option><?= e($area) ?></option>
    <?php endforeach; ?>
  </select>
</section>

<section class="lot-grid dashboard-location-grid" aria-labelledby="locations">
  <?php foreach ($popularLots as $index => $lot): ?>
    <?php
    $photo = parking_location_photo_src($lot);
    $detailsUrl = 'pages/parking/parking-details.php?' . http_build_query(['lot_id' => $lot['id']]);
    $region = ($lot['state'] ?? 'Sabah') . ', Malaysia';
    $addressParts = array_filter([$lot['address'] ?? '', $lot['city'] ?? '', $lot['state'] ?? '']);
    $mapParams = [
        'api' => 1,
        'query' => implode(', ', array_filter([$lot['name'], $lot['address'] ?? '', $lot['city'] ?? '', $region])),
    ];
    $mapUrl = $locationMapLinks[$lot['name']]
        ?? 'https://www.google.com/maps/search/?' . http_build_query($mapParams, '', '&', PHP_QUERY_RFC3986);
    ?>
    <article class="card lot-card" data-city="<?= e($lotAreas[$index]) ?>" data-name="<?= e(strtolower(implode(' ', [$lot['name'], ...$addressParts]))) ?>">
      <div class="lot-cover">
        <a class="lot-cover-link" href="<?= e($detailsUrl) ?>"
           aria-label="<?= te('View parking details for {location}', ['location' => $lot['name']]) ?>">
          <?php if ($photo !== null): ?>
            <img class="lot-photo" src="<?= e($photo) ?>" alt="" loading="lazy" decoding="async">
          <?php endif; ?>
          <span class="lot-region"><?= isset($lot['state']) ? e($region) : te('Sabah, Malaysia') ?></span>
        </a>
        <button type="button" class="heart" data-wish="<?= e($lot['id']) ?>" aria-pressed="false" hidden
                aria-label="<?= te('Favourite {location}', ['location' => $lot['name']]) ?>">♡</button>
      </div>
      <h3><?= e($lot['name']) ?></h3>
      <?php if ($addressParts): ?><p><?= e(implode(' · ', $addressParts)) ?></p><?php endif; ?>
      <?php $bays = parking_bay_counts($lot, $occupiedByLot[$lot['id']] ?? []); ?>
      <?php $zone = parking_lot_zone($lot); ?>
      <?php if ($bays[$zone]['capacity'] === null): ?>
        <p><?= te(PARKING_BAY_TYPES[$zone]) ?> · <?= e(parking_rate_label($zone,lot:$lot['id'])) ?></p>
        <p><?= te('Capacity unavailable') ?></p>
      <?php else: ?>
        <ul class="lot-bay-rates">
          <?php foreach ([$zone, 'oku'] as $type): ?>
            <?php if ($type === $zone || $bays[$type]['capacity'] > 0): ?>
              <li>
                <span><?= te(PARKING_BAY_TYPES[$type]) ?> · <?= e(parking_hourly_label($type,$lot['id'])) ?></span>
                <strong class="dashboard-bay-status" data-full="<?= $bays[$type]['available'] === 0 ? 'true' : 'false' ?>"><?= $bays[$type]['available'] === 0 ? te('Full') : te('{count} available', ['count' => $bays[$type]['available']]) ?></strong>
              </li>
            <?php endif; ?>
          <?php endforeach; ?>
        </ul>
        <p class="hint"><?= e(parking_maximum_label($zone,$lot['id'])) ?></p>
      <?php endif; ?>
      <div class="lot-actions">
        <a class="btn btn-secondary" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener"><?= te('View map') ?></a>
        <a class="btn" href="<?= e($detailsUrl) ?>"><?= te('Select location') ?></a>
      </div>
    </article>
  <?php endforeach; ?>
</section>

<p class="section-link"><span><?= te('{count} completed visits', ['count' => count($completedBookings)]) ?> · </span><a class="btn btn-secondary" href="pages/payments/receipts.php?type=parking#parking-sessions"><?= te('View parking sessions') ?></a>
  <a class="btn btn-secondary" href="pages/parking/parking-insights.php"><?= te('My parking insights') ?></a></p>

<script src="assets/js/parking-favourites.js" defer></script>
<?php foot(vehicleState: $vehicleState); ?>
