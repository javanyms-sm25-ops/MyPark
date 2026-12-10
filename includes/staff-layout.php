<?php
require_once __DIR__ . '/staff-data.php';

function staff_head(string $title): void {
    try { staff_actor(); }
    catch (RuntimeException $error) { http_response_code($error->getCode()); exit(e($error->getMessage())); }
    $script = mypark_current_page();
    $profilePreferences = $script === 'pages/account/profile.php' && ($_GET['edit'] ?? '') !== '1'
        && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET';
    $page = match ($script) {
        'pages/account/profile.php', 'pages/account/change-email.php', 'pages/account/change-password.php' => 'profile', 'staff/fine-payment.php' => 'fines', 'staff/attendance.php' => 'attendance',
        'pages/support/support.php' => 'support',
        'admin/parking-monitor.php' => 'live-parking',
        'staff/patrol.php' => 'patrol',
        'staff/messages.php' => 'messages',
        default => is_string($_GET['page'] ?? null) ? $_GET['page'] : 'dashboard',
    };
    $profile = $page === 'profile';
    preg_match_all('/(?:^|\s)([\p{L}\p{N}])/u', trim(me()['name']), $profileLetters);
    $profileInitials = mb_strtoupper(implode('', array_slice($profileLetters[1], 0, 2)), 'UTF-8');
    $links = [
        'dashboard' => ['Dashboard', 'staff/dashboard.php', 'M3.5 3.5h7v7h-7zM13.5 3.5h7v7h-7zM3.5 13.5h7v7h-7zM13.5 13.5h7v7h-7z'],
        'attendance' => ['Attendance', 'staff/attendance.php', 'M4 6h16v14H4zM8 3v5m8-5v5M4 10h16m-11 5 2 2 4-4'],
        'live-parking' => ['Live parking', 'admin/parking-monitor.php', 'M3 5h7v14H3zM14 5h7v14h-7zM6.5 8v8m11-8v8'],
        'patrol' => ['Smart Patrol', 'staff/patrol.php', 'M4 18l5-12 6 12 5-12'],
        'vehicles' => ['Vehicle lookup', 'staff/dashboard.php?page=vehicles', 'M16 11a5 5 0 1 1-10 0 5 5 0 0 1 10 0Zm-1 4 5 5'],
        'fines' => ['Compounds', 'staff/dashboard.php?page=fines', 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7m-7 4h7'],
        'maintenance' => ['Maintenance', 'staff/dashboard.php?page=maintenance', 'M20 5a5 5 0 0 1-6.4 6.4L6 19a1.4 1.4 0 0 1-2-2l7.6-7.6A5 5 0 0 1 18 3l-3 3 3 3z'],
        'messages' => ['Messages', 'staff/messages.php', 'M3 5h18v14H3zM3 6l9 7 9-7'],
        'profile' => ['My profile', 'pages/account/profile.php', 'M16 8a4 4 0 1 0-8 0 4 4 0 0 0 8 0ZM5 21v-2a7 7 0 0 1 14 0v2'],
    ];
    $message = flash();
    header('Content-Language: ' . current_language());
    ?>
    <!doctype html><html lang="<?= e(current_language()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?= e(mypark_site_base()) ?>">
    <title><?= te($title) ?> · MyPark</title>
    <link rel="icon" type="image/png" sizes="1254x1254" href="assets/images/brand/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="assets/js/theme.js"></script>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/glass.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/glass.css') ?>">
    <link rel="stylesheet" href="assets/css/ajax-tables.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/ajax-tables.css') ?>">
    <link rel="stylesheet" href="assets/css/staff.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/staff.css') ?>"></head>
    <body class="staff-portal<?= $profile ? ' staff-profile-page' : '' ?>">
    <a class="staff-skip" href="<?= e(mypark_page_anchor('staff-main')) ?>"><?= te('Skip to content') ?></a>
    <div class="staff-backdrop" id="staff-backdrop" hidden></div>
    <aside class="staff-sidebar" id="staff-sidebar" aria-label="<?= te('Staff navigation') ?>">
      <button type="button" class="staff-sidebar-close staff-button staff-secondary"><?= te('Close menu') ?></button>
      <a class="staff-brand" href="staff/dashboard.php">
        <span class="staff-brand__mark" aria-hidden="true"></span>
        <span class="staff-brand__wordmark"><strong>MyPark</strong><small><?= te('Staff Portal') ?></small></span>
      </a>
      <nav aria-label="<?= te('Staff pages') ?>">
        <?php foreach (array_diff_key($links, ['profile' => true]) as $key => [$label, $href, $iconPath]): ?>
          <?php if (in_array($key, ['attendance', 'live-parking', 'messages'], true)): ?>
            <hr class="staff-nav-divider">
          <?php endif; ?>
          <a href="<?= e($href) ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?= e($iconPath) ?>"/></svg>
            <?= te($label) ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="staff-sidebar-bottom">
        <?php if (!$profilePreferences): ?>
          <?php language_switcher(); ?>
          <?php require __DIR__ . '/theme-toggle.php'; ?>
        <?php endif; ?>
        <a class="staff-sidebar-profile" href="<?= e($links['profile'][1]) ?>"<?= $profile ? ' aria-current="page"' : '' ?>>
          <span class="staff-sidebar-avatar" aria-hidden="true"><?= e($profileInitials) ?></span>
          <span class="staff-sidebar-profile-info">
            <strong><?= e(me()['name']) ?></strong>
            <span class="staff-sidebar-profile-role"><?= te('Staff') ?></span>
            <span class="staff-sidebar-profile-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="7" r="4"/><path d="M4 22v-3a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v3"/></svg><?= te('My profile') ?></span>
          </span>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 5 7 7-7 7"/></svg>
        </a>
      </div>
    </aside>
    <div class="staff-workspace">
      <header class="staff-topbar">
        <a class="staff-brand staff-topbar__brand" href="staff/dashboard.php">
          <span class="staff-brand__mark" aria-hidden="true"></span>
          <span class="staff-brand__wordmark"><strong>MyPark</strong><small><?= te('Staff Portal') ?></small></span>
        </a>
        <button type="button" class="staff-menu-toggle" aria-label="<?= te('Menu') ?>" aria-controls="staff-sidebar" aria-expanded="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
          <span aria-hidden="true"><?= te('Menu') ?></span>
        </button>
        <span class="staff-topbar__title"><?= te($links[$page][0] ?? $title) ?></span>
        <?php profile_nav(me()); ?>
      </header>
      <main id="staff-main" class="staff-main" tabindex="-1">
        <?php localized_flash($message ?? ''); ?>
    <?php
}

function staff_foot(bool $showChatbot = true): void {
    ?>
      </main>
      <footer class="staff-footer">
      </footer>
    </div>
    <div id="toast-stack" class="pe-toast-stack" role="region" aria-label="<?= te('Notifications') ?>"></div>
    <div id="toast-status" class="pe-toast-announcer" role="status" aria-live="polite" aria-atomic="true"></div>
    <div id="toast-alert" class="pe-toast-announcer" role="alert" aria-live="assertive" aria-atomic="true"></div>
    <?php require __DIR__ . '/confirmation-dialog.php'; ?>
    <?php locale_client_scripts(); ?>
    <script src="assets/js/ajax-tables.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/ajax-tables.js') ?>"></script>
    <script src="assets/js/toasts.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/toasts.js') ?>"></script><script src="assets/js/app.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/app.js') ?>"></script>
    <script src="assets/js/select-search.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/select-search.js') ?>" defer></script>
    <script src="assets/js/dashboard-table.js"></script><script src="assets/js/staff.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/staff.js') ?>" defer></script>
    </body></html>
    <?php
}
