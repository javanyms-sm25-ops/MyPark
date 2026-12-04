<?php

const MYPARK_MOVED_PAGES = [
    'profile.php' => 'pages/account/profile.php',
    'forgot.php' => 'pages/account/forgot.php',
    'oku-verification.php' => 'pages/account/oku-verification.php',
    'logout.php' => 'pages/account/logout.php',
    'notifications.php' => 'pages/account/notifications.php',
    'pages/change-email.php' => 'pages/account/change-email.php',
    'pages/change-password.php' => 'pages/account/change-password.php',
    'dashboard.php' => 'pages/parking/dashboard.php',
    'find_parking.php' => 'pages/parking/find_parking.php',
    'parking-details.php' => 'pages/parking/parking-details.php',
    'parking-insights.php' => 'pages/parking/parking-insights.php',
    'parking-pass.php' => 'pages/parking/parking-pass.php',
    'parking.php' => 'pages/parking/parking.php',
    'history.php' => 'pages/parking/history.php',
    'wallet.php' => 'pages/payments/wallet.php',
    'checkout.php' => 'pages/payments/checkout.php',
    'receipts.php' => 'pages/payments/receipts.php',
    'compound.php' => 'pages/payments/compound.php',
    'support.php' => 'pages/support/support.php',
    'ticket.php' => 'pages/support/ticket.php',
    'staff.php' => 'staff/dashboard.php',
    'staff-attendance.php' => 'staff/attendance.php',
    'staff-fine-payment.php' => 'staff/fine-payment.php',
    'parking-monitor.php' => 'admin/parking-monitor.php',
];

function mypark_site_base(): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base = preg_replace('~/(?:pages/(?:account|parking|payments|support)/|(?:pages|admin|superadmin|staff|api)/)?[^/]*$~', '', $script);
    $segments = explode('/', trim($base ?? '', '/'));
    $segments = array_map(static fn(string $part): string => rawurlencode(rawurldecode($part)), $segments);
    return '/' . ($segments === [''] ? '' : implode('/', $segments) . '/');
}

function mypark_page_url(string $path): string {
    $path = ltrim($path, '/');
    $name = substr($path, 0, strcspn($path, '?#'));
    return mypark_site_base() . (MYPARK_MOVED_PAGES[$name] ?? $name) . substr($path, strlen($name));
}

function mypark_current_page(): string {
    $script = rawurldecode($_SERVER['SCRIPT_NAME'] ?? '');
    $page = substr($script, strlen(rawurldecode(mypark_site_base())));
    return MYPARK_MOVED_PAGES[$page] ?? $page;
}

function mypark_page_anchor(string $id): string {
    $query = http_build_query($_GET);
    return mypark_page_url(mypark_current_page()) . ($query === '' ? '' : '?' . $query) . '#' . $id;
}

function mypark_portal_home(string $role): string {
    return match ($role) {
        'superadmin' => 'superadmin/dashboard.php',
        'admin' => 'admin/dashboard.php',
        'staff' => 'staff/dashboard.php',
        default => 'pages/parking/dashboard.php',
    };
}
