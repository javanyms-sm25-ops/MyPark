<?php
$driverPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$primaryPages = [
    'dashboard.php' => 'Home',
    'find_parking.php' => 'Find parking',
    'wallet.php' => 'Wallet',
];
$secondaryPages = [
    'parking-pass.php' => 'Parking pass',
    'parking-insights.php' => 'My parking insights',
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
      <summary class="nav-overflow-trigger"><?= te('More') ?><span class="driver-more-chevron" aria-hidden="true"></span></summary>
      <div class="nav-overflow-links">
        <?php foreach ($secondaryPages as $href => $label): ?>
          <a href="<?= e($href) ?>"<?= $driverPage === $href ? ' aria-current="page"' : '' ?>><?= te($label) ?></a>
        <?php endforeach; ?>
        <div class="driver-header__preferences">
          <?php language_switcher(true); ?>
          <?php $showThemeLabel = true; require __DIR__ . '/theme-toggle.php'; ?>
        </div>
      </div>
    </details>
  </nav>
  <div class="driver-header__controls">
    <div class="driver-header__utilities">
      <?php require __DIR__ . '/notification-menu.php'; ?>
      <?php profile_nav($user); ?>
    </div>
  </div>
</header>
