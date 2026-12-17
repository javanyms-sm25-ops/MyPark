<?php
require_once __DIR__ . '/includes/bootstrap.php';

$viewWebsite = ($_GET['view'] ?? '') === 'website'
    && in_array(me()['role'] ?? '', ['admin', 'superadmin'], true);
if (me() && !$viewWebsite) {
    header('Location: ' . mypark_page_url(mypark_portal_home(me()['role'])));
    exit;
}

require_once __DIR__ . '/includes/parking-banner.php';

$lots = bookable_parking_locations();
$locationCount = count($lots);
$previewLots = array_slice($lots, 0, 3);
$bannerSlides = parking_banner_slides(popular_parking_locations($lots, MyParkData::$records['bookings']));
$liveBookingsByLot = parking_live_bookings_by_lot(MyParkData::$records['bookings']);
$rates = [
    PARKING_BAY_TYPES['regular'] => parking_rate_label('regular'),
    PARKING_BAY_TYPES['zone_b'] => parking_rate_label('zone_b'),
    'OKU parking' => parking_rate_label('oku'),
];

header('Cache-Control: private, no-store');
head('Home', $viewWebsite ? 'public-home' : 'public-home home-motion', publicView: $viewWebsite);
?>

<link rel="stylesheet" href="assets/css/home.css?v=<?= filemtime(__DIR__ . '/assets/css/home.css') ?>">
<link rel="stylesheet" href="assets/css/parking-banner.css?v=<?= filemtime(__DIR__ . '/assets/css/parking-banner.css') ?>">

<section class="home-hero hero parking-banner" aria-labelledby="home-heading" data-parking-banner>
  <?php parking_banner_photo($bannerSlides); ?>
  <div class="home-hero__content">
    <p class="eyebrow"><?= te('SMART PARKING FOR MALAYSIA') ?></p>
    <h1 id="home-heading"><?= te('Park smarter.') ?><br><span><?= te('Drive easier.') ?></span></h1>
    <p><?= te('Find parking across Malaysia, check the rates, and start a session when you arrive.') ?></p>

    <div class="home-hero__actions">
      <a class="btn" href="pages/register.php"><?= te('Create account') ?></a>
      <a class="btn btn-ghost" href="pages/login.php"><?= te('Log in') ?></a>
    </div>

    <?php if ($locationCount > 0): ?>
      <p class="home-hero__coverage"><?= te($locationCount === 1 ? '{count} parking location in MyPark' : '{count} parking locations in MyPark', ['count' => $locationCount]) ?></p>
    <?php endif; ?>
  </div>

  <?php parking_banner_controls($bannerSlides); ?>
</section>

<div class="home-parking">
  <section class="card home-parking__panel" aria-labelledby="home-availability-title">
    <h2 class="home-parking__title" id="home-availability-title"><?= te('Parking availability') ?></h2>
    <?php if ($previewLots): ?>
      <ul class="home-parking__locations">
        <?php foreach ($previewLots as $lot):
            $available = parking_paid_bays_available(parking_live_bay_counts($lot, $liveBookingsByLot[$lot['id']] ?? []));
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
            </div>
            <span class="home-parking__status<?= $available > 0 ? ' home-parking__status--available' : '' ?>"><?= e($availability) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($locationCount > count($previewLots)): ?>
        <a class="home-parking__more" href="pages/login.php">
          <span><?= te('Log in to see all parking locations') ?></span>
          <svg class="home-parking__more-arrow" width="30" height="30" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <path d="M5 12h14m-6-6 6 6-6 6"/>
          </svg>
        </a>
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
  </section>
</div>

<section class="home-section">
  <div class="section-heading">
    <p class="eyebrow"><?= te('WHY MyPark') ?></p>
    <h2><?= te('Manage your parking in one place') ?></h2>
  </div>

  <div class="feature-grid">
    <article class="card feature-card">
      <h3><?= te('Saved vehicles') ?></h3>
      <p><?= te('Save your number plates so you can select a vehicle the next time you park.') ?></p>
    </article>

    <article class="card feature-card">
      <h3><?= te('Parking locations') ?></h3>
      <p><?= te('Check MyPark bay availability before starting a parking session.') ?></p>
    </article>

    <article class="card feature-card">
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

