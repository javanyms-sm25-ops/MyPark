<?php

require_once __DIR__ . '/member-birthday-rewards.php';

function parking_help_questions(?string $language = null): array {
    $translate = static fn(string $text): string => t($text, language: $language);
    return [
        'parkingGuide' => ['How do I start a parking session?', [
            $translate('Open Find parking, select a location, then choose your vehicle and parking duration. Review the fee before confirming.'),
        ]],
        'rates' => ['How much does parking cost?', array_map(static fn(string $bay): string =>
            $translate(PARKING_BAY_TYPES[$bay]) . ' — ' . parking_rate_label($bay, $language), array_keys(PARKING_BAY_TYPES))],
        'cancel' => ['Can I cancel my parking session?', [$translate(PARKING_CANCELLATION_POLICY)]],
        'wallet' => ['How do I use my wallet?', [
            $translate('Open Wallet to top up and set a 6-digit PIN. You will use the PIN to confirm parking and compound payments from your wallet.'),
        ]],
        'receipts' => ['Where can I find my receipts?', [
            $translate('Open Receipts and choose Parking, Compounds or Wallet top-ups.'),
            $translate('Only receipts from your account are available.'),
        ]],
        'birthdayRewards' => ['How do I claim my birthday reward?', [
            $translate('Add your date of birth in My Profile and open the Rewards Centre in Wallet.'),
            $translate(BIRTHDAY_REWARD_TERMS),
            $translate(BIRTHDAY_CREDIT_TERMS),
        ]],
        'oku' => ['How do I use OKU parking?', [
            $translate('Open OKU Parking Verification from your profile menu and submit your parking proof for review. Once approved, you can choose an available OKU bay.'),
        ]],
    ];
}
