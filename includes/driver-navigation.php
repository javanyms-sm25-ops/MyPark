<?php
$driverPage = mypark_current_page();
$primaryPages = [
    'pages/parking/dashboard.php' => 'Home',
    'pages/parking/find_parking.php' => 'Find parking',
    'pages/payments/wallet.php' => 'Wallet',
    'pages/payments/receipts.php' => 'Receipts',
    'pages/payments/compound.php' => 'Compounds',
];
?>
<header class="site-header driver-header">
  <a class="logo" href="pages/parking/dashboard.php" aria-label="MyPark Sabah · <?= te('Home') ?>"></a>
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
        <a href="pages/parking/parking-insights.php"<?= $driverPage === 'pages/parking/parking-insights.php' ? ' aria-current="page"' : '' ?>><?= te('My parking insights') ?></a>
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
      <?php profile_nav($user); ?>
    </div>
  </div>
</header>
