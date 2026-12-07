<?php
require_once __DIR__ . '/faq-management.php';
require_once __DIR__ . '/parking-pass.php';
require_once __DIR__ . '/paypal-checkout.php';

$chatMember = can_use_customer_wallet(me());
$chatPages = [
    'parkingGuide' => ['pages/parking/find_parking.php', 'Find parking'],
    'rates' => ['pages/parking/find_parking.php', 'Find parking'],
    'cancel' => ['pages/parking/dashboard.php', 'Parking'],
    'wallet' => ['pages/payments/wallet.php', 'Wallet'],
    'topup' => ['pages/payments/wallet.php#bookingTopup', 'Top up wallet'],
    'receipts' => ['pages/payments/receipts.php', 'Receipts'],
    'oku' => ['pages/account/oku-verification.php', 'OKU Parking Verification'],
    'payment' => ['pages/payments/wallet.php', 'Wallet'],
    'pass' => ['pages/parking/parking-pass.php', 'Parking pass'],
];
$chatPass = parking_pass_plan();
$chatExtraHelp = [
    'parkingGuide' => ['How do I start a parking session?', [
        ['Open Find parking. Pick a location, vehicle and duration, then review the price.'],
    ]],
    'wallet' => ['How do I use my wallet?', [['Top up in Wallet. Set a 6-digit PIN to pay.']]],
    'receipts' => ['Where can I find my receipts?', [['Open Receipts and use the date filter to find an older receipt.']]],
    'oku' => ['How do I use OKU parking?', [['Apply under OKU Parking Verification. Once approved, you can use OKU bays.']]],
    'topup' => ['How do I top up my wallet?', [
        ['In Wallet, pick a preset or choose Other amount (RM {min}–{max}), then tap the top-up button.', [
            'min' => number_format(PAYPAL_TOPUP_MIN_CENTS / 100, 2),
            'max' => number_format(PAYPAL_TOPUP_MAX_CENTS / 100, 2),
        ]],
        ['Complete the test payment at checkout.'],
    ]],
    'payment' => ['What payment methods do you accept?', [
        ['Pay with your MyPark wallet.'],
        ['Test top-ups: PayPal Sandbox, FPX or DuitNow QR.'],
    ]],
    'pass' => ['How does the parking pass work?', [
        $chatPass['on_sale'] ? ['RM {amount} for {days} days of eligible parking for one vehicle.', [
            'amount' => number_format($chatPass['price_cents'] / 100, 2), 'days' => PARKING_PASS_DAYS,
        ]] : ['Pass purchases and renewals are paused.'],
    ]],
    'holiday' => ['Is parking free on public holidays?', [['Parking is free during public holiday hours.']]],
    'hours' => ['What are the opening hours?', [['Check opening hours with the parking location.']]],
    'help' => ['How can I get help?', [['See the FAQ for more help.']]],
];
$chatMessages = [
    'Parking Assistant', 'You', 'Parking Assistant is thinking', 'Reply options', 'Available bays', 'Last checked',
    'Estimate my parking cost', 'What parking spaces are available?', 'Sign in to check live parking availability.',
    'Pick a location or type its name.',
    'Location not found. Pick one below or type its full name.',
    'Can’t load live bays. Try Find parking.',
    'How long will you park?', 'Pick a bay type for {duration}.', '8–24 hours',
    '{zone} · {duration}: about {amount}. Check the final price before booking.',
    'Try asking about rates, available bays or wallet top-ups.',
    'Please try again.',
];
$chatLocations = [];
if ($chatMember) {
    foreach (active_parking_locations() as $chatLot) {
        $chatLocations[] = ['id' => (int)$chatLot['id'], 'name' => $chatLot['name'], 'city' => $chatLot['city'] ?? '',
            'zone' => parking_lot_zone($chatLot)];
    }
}
$chatLanguages = [];
$archivedTopics = array_filter(faq_entries(), static fn(array $entry): bool => $entry['archived']);
foreach (array_keys(MYPARK_LANGUAGES) as $chatLanguage) {
    $chatHelp = faq_catalog($chatLanguage);
    foreach ($chatExtraHelp as $chatIntent => [$chatQuestion, $chatLines]) {
        if (isset($chatHelp[$chatIntent]) || isset($archivedTopics[$chatIntent])) continue;
        $chatHelp[$chatIntent] = [t($chatQuestion, language: $chatLanguage), array_map(static fn(array $line): string =>
            t($line[0], $line[1] ?? [], $chatLanguage), $chatLines)];
    }
    $chatTopics = [];
    foreach ($chatHelp as $chatIntent => [$chatQuestion, $chatAnswers]) {
        $chatTopics[$chatIntent] = ['question' => $chatQuestion, 'text' => implode("\n", $chatAnswers)];
        if (isset($chatPages[$chatIntent])) {
            [$chatHref, $chatLabel] = $chatMember ? $chatPages[$chatIntent] : ['pages/login.php', 'Sign in'];
            $chatTopics[$chatIntent]['link'] = ['href' => $chatHref, 'label' => t($chatLabel, language: $chatLanguage)];
        }
    }
    $chatTopics['help']['link'] = ['href' => 'pages/support/support.php?view=faq', 'label' => t('FAQ', language: $chatLanguage)];
    $chatRates = [];
    foreach (PARKING_BAY_TYPES as $chatBay => $chatName) {
        $chatPrices = [];
        foreach ([30, ...range(60, 1440, 60)] as $chatMinutes) {
            $chatPrices[$chatMinutes] = [
                'amount' => 'RM ' . number_format(parking_fee($chatMinutes / 60, $chatBay), 2),
                'duration' => parking_duration_label($chatMinutes / 60, $chatLanguage),
            ];
        }
        $chatRates[$chatBay] = ['name' => t($chatName, language: $chatLanguage),
            'label' => parking_rate_label($chatBay, $chatLanguage), 'prices' => $chatPrices];
    }
    $chatLanguages[$chatLanguage] = [
        'topics' => $chatTopics, 'rates' => $chatRates, 'durationHint' => t(PARKING_DURATION_HINT, language: $chatLanguage),
        'messages' => $chatLanguage === 'en' ? (object)[] : array_combine($chatMessages, array_map(
            static fn(string $message): string => t($message, language: $chatLanguage), $chatMessages)),
    ];
}
$chatConfig = [
    'name' => 'MyPark Sabah', 'member' => $chatMember, 'locations' => $chatLocations,
    'language' => current_language(), 'languages' => $chatLanguages,
    'chatTopicToken' => $chatMember && faq_storage_ready() ? csrf() : null,
];
?>
<script type="application/json" id="mypark-parking-chat-config"
        data-stylesheet="assets/css/parking-widget.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-widget.css') ?>"><?= json_encode($chatConfig,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
<script src="assets/js/parking-assistant.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-assistant.js') ?>" defer></script>
<script src="assets/js/parking-widget.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-widget.js') ?>" defer></script>
