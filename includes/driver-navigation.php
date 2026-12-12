<?php
$driverPage = mypark_current_page();
if (($user['role'] ?? '') === 'driver') {
    require_once __DIR__ . '/customer-onboarding.php';
    $driverTourStops = customer_tour_stops();
    $driverTourState = customer_onboarding_state();
    $driverTourStep = ($driverTourState['tour_status'] ?? '') === 'in_progress'
        ? max(1, min(CUSTOMER_TOUR_STEPS, (int)($driverTourState['tour_step'] ?? 1)))
        : 1;
}
$primaryPages = [
    'pages/parking/dashboard.php' => 'Home',
    'pages/parking/find_parking.php' => 'Find parking',
    'pages/payments/wallet.php' => 'Wallet',
    'pages/payments/receipts.php' => 'Receipts',
    'pages/payments/compound.php' => 'Compounds',
];
?>
<header class="site-header driver-header">
  <a class="logo" href="pages/parking/dashboard.php" aria-label="MyPark · <?= te('Home') ?>"></a>
  <nav class="driver-nav" aria-label="<?= te('Main menu') ?>">
    <?php foreach ($primaryPages as $href => $label): ?>
      <?php $isFinder = $href === 'pages/parking/find_parking.php'; ?>
      <?php $current = $driverPage === $href ? 'page' : ($isFinder && $driverPage === 'pages/parking/parking-details.php' ? 'location' : ''); ?>
      <a class="driver-nav__entry" href="<?= e($href) ?>"<?= $current !== '' ? ' aria-current="' . e($current) . '"' : '' ?>><?= te($label) ?></a>
    <?php endforeach; ?>
    <details class="nav-overflow" data-driver-pass-menu name="driver-header-panels">
      <summary class="nav-overflow-trigger" aria-label="<?= te('More') ?>">
        <span class="nav-overflow-icon" aria-hidden="true"><span class="nav-overflow-icon__middle"></span></span>
      </summary>
      <div class="nav-overflow-links">
        <a href="pages/parking/parking-pass.php"<?= $driverPage === 'pages/parking/parking-pass.php' ? ' aria-current="page"' : '' ?>><?= te('Parking pass') ?></a>
      </div>
    </details>

  </nav>
  <div class="driver-header__controls">
    <div class="driver-header__preferences">
      <?php language_switcher(); ?>
      <?php require __DIR__ . '/theme-toggle.php'; ?>
    </div>
    <div class="driver-header__utilities">
      <?php require __DIR__ . '/notification-menu.php'; ?>
      <?php if (($user['role'] ?? '') === 'driver'): ?>
        <details class="nav-overflow driver-help-menu" data-driver-help-menu name="driver-header-panels">
          <summary class="nav-overflow-trigger driver-help-trigger" aria-label="<?= te('Getting Started') ?>" title="<?= te('Getting Started') ?>">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
              <circle cx="12" cy="12" r="9.25" />
              <path d="M9.6 9a2.45 2.45 0 1 1 4.2 1.7c-1.2 1.15-1.8 1.45-1.8 3.05" />
              <path d="M12 17.2h.01" />
            </svg>
          </summary>
          <div class="nav-overflow-links driver-help-popover" aria-labelledby="driver-help-title">
            <strong id="driver-help-title"><?= te('Getting Started') ?></strong>
            <p><em><?= te('Learn how to use MyPark quickly and easily.') ?></em></p>
            <div class="driver-help-actions">
              <a class="btn btn-secondary" href="pages/parking/dashboard.php?guide=1">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 7v14M12 7C10 5 7 4 3 4v14c4 0 7 1 9 3m0-14c2-2 5-3 9-3v14c-4 0-7 1-9 3" /></svg>
                <?= te('View Guide') ?>
              </a>
              <a class="btn btn-secondary" href="<?= e(customer_tour_url($driverTourStops, $driverTourStep)) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m8 5 12 7-12 7V5Z" /></svg>
                <?= te('Take a Tour') ?>
              </a>
            </div>
          </div>
        </details>
      <?php endif; ?>
      <?php profile_nav($user); ?>
    </div>
  </div>
</header>
