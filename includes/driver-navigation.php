<?php
$driverPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$primaryPages = [
    'dashboard.php' => 'Home',
    'find_parking.php' => 'Find parking',
    'wallet.php' => 'Wallet',
];
$morePages = [
    'receipts.php' => ['Receipts', 'M5 3l2 1.5L9 3l3 1.5L15 3l2 1.5L19 3v18l-2-1.5-2 1.5-3-1.5L9 21l-2-1.5L5 21zM8.5 9h7m-7 4h7m-7 4H12'],
    'compound.php' => ['Compounds', 'M10 4l3-2 7 7-2 3zM8 6l3-2m5 8l2-3m-6 .5L4 17.5l2.5 2.5 8-8M13 21h8'],
    'parking-pass.php' => ['Parking pass', 'M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4zM15 6v2m0 3v2m0 3v2'],
];
?>
<header class="site-header driver-header">
  <a class="logo" href="dashboard.php" aria-label="MyPark Sabah · <?= te('Home') ?>"></a>
  <nav class="driver-nav" aria-label="<?= te('Main menu') ?>">
    <?php foreach ($primaryPages as $href => $label): ?>
      <?php $isFinder = $href === 'find_parking.php'; ?>
      <?php $current = $driverPage === $href ? 'page' : ($isFinder && $driverPage === 'parking-details.php' ? 'location' : ''); ?>
      <a class="driver-nav__entry<?= $isFinder ? '' : ' driver-nav__wide' ?>" href="<?= e($href) ?>"<?= $current !== '' ? ' aria-current="' . e($current) . '"' : '' ?>><?= te($label) ?></a>
    <?php endforeach; ?>
    <details class="driver-nav__more" data-driver-more name="driver-header-panels">
      <summary class="driver-nav__trigger"><?= te('More') ?></summary>
      <div class="driver-nav__panel">
        <ul class="driver-nav__links">
          <?php foreach ($primaryPages as $href => $label): ?>
            <?php if ($href === 'find_parking.php') continue; ?>
            <li class="driver-nav__compact">
              <a href="<?= e($href) ?>"<?= $driverPage === $href ? ' aria-current="page"' : '' ?>><?= te($label) ?></a>
            </li>
          <?php endforeach; ?>
          <?php foreach ($morePages as $href => [$label, $iconPath]): ?>
            <li class="driver-nav__extra">
              <a href="<?= e($href) ?>"<?= $driverPage === $href ? ' aria-current="page"' : '' ?>>
                <svg class="driver-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                  <path d="<?= e($iconPath) ?>"/>
                </svg>
                <?= te($label) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
        <div class="driver-nav__preferences">
          <?php language_switcher(showLabel: true); ?>
          <?php $showThemeLabel = true; require __DIR__ . '/theme-toggle.php'; ?>
        </div>
      </div>
    </details>
  </nav>
  <div class="driver-header__utilities">
    <?php require __DIR__ . '/notification-menu.php'; ?>
    <?php profile_nav($user); ?>
  </div>
</header>
