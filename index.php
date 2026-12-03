<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (me()) {
    $home = match (me()['role']) {
        'admin', 'superadmin' => 'admin/dashboard.php',
        'staff' => 'staff.php',
        default => 'dashboard.php',
    };
    header('Location: ' . $home);
    exit;
}

require_once __DIR__ . '/includes/parking-capacity.php';
require_once __DIR__ . '/includes/parking-location-photo.php';

$lots = active_parking_locations();
$locationCount = count($lots);
$previewLots = array_slice($lots, 0, 3);
$occupiedByLot = parking_occupancy_by_lot(MyParkData::$records['bookings']);
$rates = [
    PARKING_BAY_TYPES['regular'] => parking_rate_label('regular'),
    PARKING_BAY_TYPES['zone_b'] => parking_rate_label('zone_b'),
    'OKU parking' => parking_rate_label('oku'),
];

header('Cache-Control: private, no-store');
head('Home', 'public-home');
?>

<link rel="stylesheet" href="assets/css/home.css?v=<?= filemtime(__DIR__ . '/assets/css/home.css') ?>">

<section class="home-hero hero" aria-labelledby="home-heading">
  <img class="home-hero__photo" src="assets/images/parkingmaps/kota-kinabalu-waterfront.webp" alt=""
    width="960" height="480" fetchpriority="high">
  <div class="home-hero__content">
    <p class="eyebrow"><?= te('SMART PARKING FOR SABAH') ?></p>
    <h1 id="home-heading"><?= te('Park smarter.') ?><br><span><?= te('Drive easier.') ?></span></h1>
    <p><?= te('Find parking across Sabah, check the rates, and start a session when you arrive.') ?></p>

    <div class="home-hero__actions">
      <a class="btn" href="pages/register.php"><?= te('Create account') ?></a>
      <a class="btn btn-ghost" href="pages/login.php"><?= te('Log in') ?></a>
    </div>

    <?php if ($locationCount > 0): ?>
      <p class="home-hero__coverage"><?= te($locationCount === 1 ? '{count} parking location in MyPark' : '{count} parking locations in MyPark', ['count' => $locationCount]) ?></p>
    <?php endif; ?>
  </div>

  <p class="home-hero__caption">Kota Kinabalu Waterfront</p>
</section>

<div class="home-parking">
  <section class="card home-parking__panel" aria-labelledby="home-availability-title">
    <h2 class="home-parking__title" id="home-availability-title"><?= te('Parking availability') ?></h2>
    <?php if ($previewLots): ?>
      <ul class="home-parking__locations">
        <?php foreach ($previewLots as $lot):
            $available = parking_paid_bays_available(parking_bay_counts($lot, $occupiedByLot[$lot['id']] ?? []));
            $availability = match ($available) {
                null => t('Capacity unavailable'),
                0 => t('No paid bays available'),
                default => t('Paid bays available: {count}', ['count' => $available]),
            };
            $photo = parking_location_photo_src(['name' => $lot['name']]);
        ?>
          <li class="home-parking__location">
            <?php if ($photo): ?>
              <img class="home-parking__thumbnail" src="<?= e($photo) ?>" alt="" width="56" height="44" loading="lazy">
            <?php else: ?>
              <span class="home-parking__thumbnail" aria-hidden="true">P</span>
            <?php endif; ?>
            <div class="home-parking__location-name">
              <strong><?= e($lot['name']) ?></strong>
              <small><?= te(PARKING_BAY_TYPES[parking_lot_zone($lot)]) ?></small>
              <?php if (parking_location_photo_is_generated($photo)): ?><small class="parking-photo-caption"><?= te('AI illustration') ?></small><?php endif; ?>
            </div>
            <span class="home-parking__status<?= $available > 0 ? ' home-parking__status--available' : '' ?>"><?= e($availability) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="home-parking__note"><?= te('Counts reflect active MyPark sessions when this page loads.') ?></p>
      <?php if ($locationCount > count($previewLots)): ?>
        <a class="home-parking__more" href="pages/login.php"><?= te('Log in to see all parking locations') ?> <span aria-hidden="true">→</span></a>
      <?php endif; ?>
    <?php else: ?>
      <p class="home-parking__note"><?= te('No parking locations yet.') ?></p>
    <?php endif; ?>
  </section>

  <section class="card home-parking__panel" aria-labelledby="home-rates-title">
    <h2 class="home-parking__title" id="home-rates-title"><?= te('Parking rates') ?></h2>
    <dl class="home-parking__rates">
      <?php foreach ($rates as $label => $rate): ?>
        <div class="home-parking__rate">
          <dt><?= te($label) ?></dt>
          <dd><?= e($rate) ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
    <p class="home-parking__note"><?= te('Free OKU parking requires approved MyPark verification and an available OKU bay.') ?></p>
  </section>
</div>

<section class="home-section">
  <div class="section-heading">
    <p class="eyebrow"><?= te('WHY MyPark') ?></p>
    <h2><?= te('Manage your parking in one place') ?></h2>
  </div>

  <div class="feature-grid">
    <article class="card feature-card">
      <div class="feature-card__icon" aria-hidden="true">🚗</div>
      <h3><?= te('Saved vehicles') ?></h3>
      <p><?= te('Save your number plates so you can select a vehicle the next time you park.') ?></p>
    </article>

    <article class="card feature-card">
      <div class="feature-card__icon" aria-hidden="true">📍</div>
      <h3><?= te('Parking locations') ?></h3>
      <p><?= te('Check MyPark bay availability before starting a parking session.') ?></p>
    </article>

    <article class="card feature-card">
      <div class="feature-card__icon" aria-hidden="true">💳</div>
      <h3><?= te('Wallet and receipts') ?></h3>
      <p><?= te('Pay for regular parking with your MyPark wallet and find your receipts in your account.') ?></p>
    </article>
  </div>
</section>

<section class="home-section home-section--alt">
  <div class="section-heading">
    <p class="eyebrow"><?= te('HOW IT WORKS') ?></p>
    <h2><?= te('Start parking in three steps') ?></h2>
  </div>

  <div class="steps-grid">
    <div class="card step-card">
      <span>1</span>
      <h3><?= te('Choose a location') ?></h3>
      <p><?= te('Check bay availability and select a location near your destination.') ?></p>
    </div>

    <div class="card step-card">
      <span>2</span>
      <h3><?= te('Set your duration') ?></h3>
      <p><?= te('Choose your vehicle and how long you plan to park. Review the fee before you confirm.') ?></p>
    </div>

    <div class="card step-card">
      <span>3</span>
      <h3><?= te('Start parking') ?></h3>
      <p><?= te('Confirm to start parking immediately and open your e-ticket. Use your MyPark wallet to pay for regular parking.') ?></p>
    </div>
  </div>
</section>

<section class="home-section">
  <div class="promo-panel card">
    <div>
      <p class="eyebrow"><?= te('READY TO START?') ?></p>
      <h2><?= te('Parking that feels as easy as the rest of your day.') ?></h2>
    </div>
    <div class="promo-panel__actions">
      <a class="btn" href="pages/register.php"><?= te('Create account') ?></a>
      <a class="btn btn-ghost btn-ghost--dark" href="pages/login.php"><?= te('Sign in') ?></a>
    </div>
  </div>
</section>

<?php foot(); ?>

