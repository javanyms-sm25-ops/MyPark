<?php

require_once __DIR__ . '/member-birthday-rewards.php';
require_once __DIR__ . '/parking-period.php';
require_once __DIR__ . '/parking-pass.php';
require_once __DIR__ . '/paypal-checkout.php';

function parking_help_defaults(?string $language = null): array {
    $translate = static fn(string $text, array $params = []): string => t($text, $params, $language);
    $plan = parking_pass_plan();
    $rewards = business_value('rewards');
    return [
        'parkingGuide' => ['How do I start a parking session?', [
            $translate('Open Find parking, select a location, then choose your vehicle and parking duration. Review the fee before confirming.'),
        ]],
        'rates' => ['How much does parking cost?', [
            ...array_map(static fn(string $bay): string =>
                $translate(PARKING_BAY_TYPES[$bay]) . ' — ' . parking_rate_label($bay, $language), array_keys(PARKING_BAY_TYPES)),
            $translate('The rates above are the current default rates. A location may have its own prices. Your booking review shows the applicable price, holiday adjustment, pass coverage and parking credit before payment.'),
        ]],
        'cancel' => ['Can I cancel my parking session?', [$translate(PARKING_SCHEDULED_CANCELLATION_POLICY)]],
        'wallet' => ['How do I use my wallet?', [
            $translate('Open Wallet to top up. Set your 6-digit wallet PIN in My Profile, then use it to confirm parking, pass and compound payments.'),
        ]],
        'receipts' => ['Where can I find my receipts?', [
            $translate('Open Receipts and choose Parking, Compounds or Wallet top-ups.'),
            $translate('Only receipts from your account are available.'),
            $translate('Use the date and receipt-type filters to find older receipts, then open a receipt to view or print it.'),
        ]],
        'birthdayRewards' => ['How do I claim my birthday reward?', [
            $translate('Add your date of birth in My Profile and open the Rewards Centre in Wallet.'),
            $translate(BIRTHDAY_REWARD_TERMS),
            $translate(BIRTHDAY_CREDIT_TERMS),
        ]],
        'oku' => ['How do I use OKU parking?', [
            $translate('Open OKU Parking Verification from your profile menu and submit your parking proof for review. Once approved, you can choose an available OKU bay.'),
            $translate('Upload a JPG, PNG or WebP image no larger than 2 MB. Check the verification page for the result. OKU parking requires approval and an available OKU bay; submitting proof alone does not grant access.'),
        ]],
        'availability' => ['Where can I check available parking bays?', [
            $translate('Open Find parking to compare locations and available bays. For numbered parking, choose your date, start time and duration to check that period. Availability is checked again when you confirm.'),
        ]],
        'duration' => ['How long can I park?', [
            $translate(PARKING_DURATION_HINT),
        ]],
        'reservation' => ['Can I reserve parking in advance?', [
            $translate(PARKING_SCHEDULE_NUMBERED),
            $translate(PARKING_SCHEDULE_LIMIT),
            $translate('Choose the date and start time in Malaysia time, select an available bay and review the fee before paying.'),
        ]],
        'topup' => ['How do I top up my wallet?', [
            $translate('In Wallet, pick a preset or choose Other amount (RM {min}–{max}), then tap the top-up button.', ['min' => number_format(PAYPAL_TOPUP_MIN_CENTS / 100, 2), 'max' => number_format(PAYPAL_TOPUP_MAX_CENTS / 100, 2)]),
            $translate('Complete checkout and check your wallet balance and transaction history before starting another top-up.'),
        ]],
        'payment' => ['What payment methods do you accept?', [
            $translate('Parking, parking passes and compounds are paid from your MyPark wallet. Confirm wallet payments with your 6-digit wallet PIN.'),
            $translate('Wallet checkout provides PayPal Sandbox and FPX or DuitNow QR simulations. A simulated card option may also be available. These are test payment options, not live bank payments.'),
        ]],
        'walletPin' => ['How do I set or change my wallet PIN?', [
            $translate('Open My Profile and find Wallet PIN. Enter your current account password, a 6-digit PIN and the matching confirmation. Your wallet PIN is separate from your sign-in password.'),
        ]],
        'pass' => ['How does the parking pass work?', [
            $plan['on_sale'] ? $translate('The current standard pass costs RM {amount} for {days} days. Eligible introductory offers are shown before purchase.', ['amount' => number_format($plan['price_cents'] / 100, 2), 'days' => $plan['days']]) : $translate('Pass purchases and renewals are paused.'),
            $translate('A pass covers one saved vehicle at participating locations and bay types. It does not reserve a bay. You still need to start a parking session, and the whole session must fit within the pass validity period.'),
            $translate('Renewals continue with the same vehicle while your pass is valid. Review your vehicle, participating locations, price and dates on the Parking pass page before confirming.'),
        ]],
        'rewards' => ['How do I earn and redeem reward points?', [
            $rewards['enabled'] ? $translate('Earn {rate} points per RM1 of eligible completed parking. The current reward is RM {amount} parking credit for {points} points.', ['rate' => $rewards['rate'], 'amount' => number_format($rewards['credit'] / 100, 2), 'points' => $rewards['threshold']]) : $translate('New points earning is paused.'),
            $translate('Points round down per session. Wallet top-ups, passes, compounds and free credits do not earn points.'),
            $translate('Open the Rewards Centre in Wallet to see eligible point balances, redemption options, bonuses and current promotions. Older points may have different redemption terms; use the offer shown for that balance.'),
        ]],
        'rewardExpiry' => ['Do parking rewards expire?', [
            $translate('New parking rewards expire 90 days after redemption. New birthday rewards expire 30 days after claiming.'),
            $translate('Parking credit is applied automatically to eligible parking and cannot pay for passes or compounds. Check Claimed rewards in Wallet for the remaining amount and expiry of each reward.'),
        ]],
        'holiday' => ['Is parking free on public holidays?', [
            $translate('Parking charges exclude the holiday periods configured in MyPark. A session that crosses a holiday may still include charges for non-holiday hours. Check the booking review for the final fee.'),
        ]],
        'hours' => ['What are the opening hours?', [
            $translate('Opening hours depend on the parking location. Check with the location before travelling; the app does not guarantee that every location is open 24 hours.'),
        ]],
        'vehicles' => ['How do I manage my vehicles?', [
            $translate('Open My Profile and find My vehicles to add, edit or select a saved vehicle. Check the number plate before confirming a booking or pass. Changes to a saved vehicle do not rewrite an existing booking.'),
            $translate('A vehicle with active or scheduled parking cannot be removed. End or cancel the relevant parking first; an active session also prevents changing its number plate.'),
        ]],
        'profile' => ['How do I update my account details?', [
            $translate('Open My Profile to update your name, phone number and profile picture. Email changes require verification of the new address. Save your changes before leaving the page.'),
        ]],
        'emailVerification' => ['How do I verify my email address?', [
            $translate('After registration or an email change, open the verification link sent to the address shown on screen. The link expires in 10 minutes. If needed, request another link when the resend countdown finishes and use the newest email.'),
        ]],
        'passwordReset' => ['What if I forget my password?', [
            $translate('On Sign in, choose Forgot password and enter your account email. Verify the email OTP, then enter and confirm your new password. Follow the password rules on screen and sign in with the new password after the reset succeeds.'),
        ]],
        'compounds' => ['How do I pay a parking compound?', [
            $translate('Open Pay compounds, search using the details requested on the page and review the compound before paying. Use your wallet balance and wallet PIN to confirm. Paid compound receipts are available in Receipts.'),
        ]],
        'refunds' => ['Does cancelling parking automatically refund my payment?', [
            $translate('When you cancel within the allowed cancellation window, eligible parking payments return to your MyPark wallet automatically. The cancellation review shows the wallet refund and parking credit to be restored. Restored parking credit keeps its original expiry. Payments that cannot be verified need review by the MyPark team; a Super Admin can process an eligible refund.'),
        ]],
        'help' => ['How can I get help?', [
            $translate('Sign in and open Support to send a message to the MyPark team or submit a parking review with a rating from 1 to 5. You can view your submitted messages and reviews there. The Parking Assistant can also answer common parking questions.'),
        ]],
    ];
}
