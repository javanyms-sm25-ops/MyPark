<?php
// Run from the project directory: php -S localhost:8000 router.php
require __DIR__ . '/includes/page-paths.php';
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);
if (preg_match('~(?:^|/)(?:config|includes|storage)(?:/|$)|(?:^|/)\.|[\\\\\x00-\x1f]~i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}

$page = match ($path) {
    '/' => 'index.php',
    '/admin/' => 'admin/index.php',
    '/staff', '/staff/' => 'staff/index.php',
    '/superadmin', '/superadmin/' => 'superadmin/index.php',
    '/api/operations.php' => 'api/dashboard.php',
    default => ltrim($path, '/'),
};
if (in_array($path, ['/login.php', '/register.php'], true)) {
    header('Location: /pages' . $path, true, 308);
    exit;
}
if ($path === '/admin') {
    $query = http_build_query($_GET);
    header('Location: /admin/dashboard.php' . ($query === '' ? '' : '?' . $query), true, 308);
    exit;
}
$pages = [
    ...array_values(MYPARK_MOVED_PAGES),
    'index.php', 'pages/login.php', 'pages/register.php',
    'admin/index.php', 'admin/dashboard.php', 'admin/oku-verification.php', 'admin/attendance.php', 'api/availability.php',
    'staff/index.php', 'staff/fine-payment.php', 'superadmin/index.php', 'superadmin/dashboard.php', 'superadmin/support-inbox.php', 'superadmin/business.php',
    'superadmin/admin-permissions.php', 'superadmin/payment-summary.php', 'admin/faq-management.php', 'superadmin/faq-management.php', 'api/faq-topic.php',
    'api/export.php', 'api/dashboard.php', 'api/staff.php', 'api/oku-proof.php', 'api/paypal.php', 'api/vehicles.php', 'api/notifications.php',
    'admin/employee-attendance.php', 'admin/parking-locations.php', 'admin/add-parking-location.php',
    'admin/reservations.php', 'admin/accounts.php', 'admin/rewards.php', 'admin/business.php', 'admin/parking-passes.php',
    'api/customer-onboarding.php', 'api/attendance-photo.php', 'api/leave-evidence.php', 'api/maintenance-photo.php', 'api/fine-photo.php', 'api/parking-location-photo.php',
    'api/parking-spaces.php', 'api/parking-layout-image.php', 'admin/support-inbox.php', 'admin/review.php', 'superadmin/review.php',
    'api/work-patrol.php', 'staff/patrol.php', 'admin/patrol.php',
    'staff/messages.php', 'admin/messages.php', 'superadmin/messages.php', 'api/team-message-reads.php',
];
$requestedPage = $page;
$page = MYPARK_MOVED_PAGES[$page] ?? $page;
if (in_array($page, $pages, true)) {
    $_SERVER['SCRIPT_NAME'] = '/' . $requestedPage;
    $_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/' . $page;
    require $_SERVER['SCRIPT_FILENAME'];
    return;
}
if (preg_match('~^assets/(?:css|js|images)/[\w./-]+\.(?:css|js|png|jpe?g|webp|gif|svg|ico|avif)$~i', $page)) {
    $asset = realpath(__DIR__ . '/' . $page);
    $assetRoot = realpath(__DIR__ . '/assets') . DIRECTORY_SEPARATOR;
    if ($asset !== false && str_starts_with($asset, $assetRoot) && is_file($asset)) return false;
}
http_response_code(404);
echo 'Not found';
