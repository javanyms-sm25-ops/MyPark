<?php

const CUSTOMER_ONBOARDING_STEPS = 5;
const CUSTOMER_TOUR_STEPS = 6;

function customer_onboarding_state(): array {
    $key = $_SESSION['mypark_account_key'] ?? '';
    return (me()['role'] ?? '') === 'driver' ? (MyParkData::$records['users'][$key]['onboarding'] ?? []) : [];
}

function customer_onboarding_save(array $state): void {
    $key = $_SESSION['mypark_account_key'] ?? '';
    MyParkData::$records['users'][$key]['onboarding'] = $state + ['version' => 1];
}

function customer_onboarding_visit_parking(): void {
    $state = customer_onboarding_state();
    if (!empty($state['new_customer']) && empty($state['explored_parking'])) {
        $state['explored_parking'] = true;
        customer_onboarding_save($state);
    }
}

function customer_onboarding_guide_label(array $state): string {
    if (($state['status'] ?? '') === 'completed') {
        return ($state['replay_step'] ?? 1) > 1 ? 'Resume welcome guide' : 'Replay welcome guide';
    }
    if (($state['step'] ?? 1) > 1) return 'Resume welcome guide';
    return empty($state['new_customer']) ? 'Replay welcome guide' : 'Open welcome guide';
}

function customer_tour_stops(): array {
    $map = 'pages/parking/find_parking.php';
    foreach (bookable_parking_locations() as $lot) {
        if (parking_spaces_layout($lot) !== null) {
            $map = 'pages/parking/parking-details.php?step=details&lot_id=' . $lot['id'];
            break;
        }
    }
    return [
        1 => ['pages/parking/dashboard.php', '.driver-nav a[href="pages/parking/find_parking.php"], main a[href="pages/parking/find_parking.php"]',
            'Find parking', 'Search by location and check available bays before you choose where to park.'],
        2 => ['pages/account/profile.php', '#my-vehicles', 'My vehicles', 'Save your plates here. When you book, check that the selected plate matches the vehicle you are parking.'],
        3 => [$map, '[data-parking-space-map][data-has-layout="true"]', 'Choose a parking bay',
            'At sites with a bay map, select a numbered space or use the bay list. Availability uses your chosen start time and duration.'],
        4 => ['pages/payments/receipts.php?type=parking', '#parking-sessions', 'Parking sessions', 'See upcoming, active and past sessions here. Open a session to view its ticket or available actions.'],
        5 => ['pages/payments/wallet.php', '#rewards', 'Wallet and rewards', 'Check your points here. Wallet activity shows your top-ups, payments and reward credits.'],
        6 => ['pages/account/profile.php', '#profile-details-title', 'My profile', 'Manage your account, vehicles and optional OKU verification from your profile.'],
    ];
}

function customer_tour_url(array $stops, int $step): string {
    $page = $stops[$step][0];
    return $page . (str_contains($page, '?') ? '&' : '?') . 'tour=' . $step;
}

function customer_tour_step(array $stops): int {
    $step = filter_var($_GET['tour'] ?? null, FILTER_VALIDATE_INT);
    $page = mypark_current_page();
    return isset($stops[$step]) && parse_url($stops[$step][0], PHP_URL_PATH) === $page ? $step : 0;
}

