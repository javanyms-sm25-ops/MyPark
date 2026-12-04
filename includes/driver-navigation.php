<?php
$driverPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$primaryPages = [
    'dashboard.php' => 'Home',
    'find_parking.php' => 'Find parking',
    'wallet.php' => 'Wallet',
    'receipts.php' => 'Receipts',
    'compound.php' => 'Compounds',
];
?>
<header class="site-header driver-header">
  <a class="logo" href="dashboard.php" aria-label="MyPark Sabah · <?= te('Home') ?>"></a>
  <nav class="driver-nav" aria-label="<?= te('Main menu') ?>">
    <?php foreach ($primaryPages as $href => $label): ?>
      <?php $isFinder = $href === 'find_parking.php'; ?>
      <?php $current = $driverPage === $href ? 'page' : ($isFinder && $driverPage === 'parking-details.php' ? 'location' : ''); ?>
      <a class="driver-nav__entry" href="<?= e($href) ?>"<?= $current !== '' ? ' aria-current="' . e($current) . '"' : '' ?>><?= te($label) ?></a>
    <?php endforeach; ?>
    <details class="nav-overflow" data-driver-pass-menu name="driver-header-panels">
      <summary class="nav-overflow-trigger" aria-label="<?= te('More') ?>">
        <span class="nav-overflow-icon" aria-hidden="true"><span class="nav-overflow-icon__middle"></span></span>
      </summary>
      <div class="nav-overflow-links">
        <a href="parking-pass.php"<?= $driverPage === 'parking-pass.php' ? ' aria-current="page"' : '' ?>><?= te('Parking pass') ?></a>
        <a href="parking-insights.php"<?= $driverPage === 'parking-insights.php' ? ' aria-current="page"' : '' ?>><?= te('My parking insights') ?></a>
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
