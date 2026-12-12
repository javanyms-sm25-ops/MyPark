<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Test only in-memory accounts; do not initialize or connect to a database.
require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/localization.php';
require_once dirname(__DIR__) . '/includes/member-birthday-rewards.php';

function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return 'test-csrf'; }
function expect_reward_profile(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function reject_reward_profile(array &$member, string $date, string $mykad, string $password, string $message): void {
    $before = $member;
    try {
        save_member_reward_profile($member, $date, $mykad, $password);
    } catch (RuntimeException $error) {
        expect_reward_profile($error->getCode() === 422 && $error->getMessage() === $message, 'Unexpected profile validation error.');
        expect_reward_profile($member === $before, 'Rejected request changed saved personal details.');
        return;
    }
    throw new RuntimeException('Invalid personal details were accepted.');
}
function reward_profile_markup(array $member, array $draft = [], string $error = ''): string {
    MyParkData::$records = ['users' => [4 => $member]];
    $_SESSION = ['mypark_account_key' => 4];
    $_POST = $draft;
    $_GET = [];
    $rewardProfileError = $error;
    ob_start();
    require dirname(__DIR__) . '/includes/member-reward-profile-view.php';
    return ob_get_clean();
}

date_default_timezone_set('Asia/Kuala_Lumpur');
$password = 'ProfileTest1!';
$member = ['id' => 4, 'role' => 'driver', 'password' => password_hash($password, PASSWORD_DEFAULT), 'name' => 'Test Member'];
$identityKey = getenv('MYPARK_IDENTITY_KEY');
putenv('MYPARK_IDENTITY_KEY=' . str_repeat('test', 8));
try {
    foreach ([[], ['birth_date' => ''], ['birth_date' => null]] as $existing) {
        $account = $member + $existing;
        save_member_reward_profile($account, '2000-02-29', '', $password);
        expect_reward_profile($account['birth_date'] === '2000-02-29' && !isset($account['mykad_digest']), 'First birthday could not be added with an optional blank MyKad.');
        $markup = reward_profile_markup($member + $existing);
        expect_reward_profile(str_contains($markup, 'type="date" id="member-birth-date"') && str_contains($markup, 'data-single-date')
            && str_contains($markup, 'max="' . registration_birth_date_max() . '"'), 'Birthday calendar does not use the registration age limit.');
        expect_reward_profile(str_contains($markup, 'novalidate') && !str_contains($markup, 'role="alert"'), 'Validation appeared before Save.');
    }
    $account = $member;
    save_member_reward_profile($account, '', '', $password);
    expect_reward_profile($account === $member, 'Blank optional details changed the account.');
    foreach (['2001-02-29', '1899-12-31', '2999-01-01', '2000-2-29'] as $date) {
        reject_reward_profile($account, $date, '', $password, 'Enter a valid date of birth.');
    }
    $account = $member + ['birth_date' => '2000-02-29'];
    reject_reward_profile($account, '2000-03-01', '', $password, 'Contact support to correct your saved date of birth.');
    reject_reward_profile($account, '', '', 'incorrect', 'Enter your current password to save these details.');
    echo "PASS first/blank birthdays, optional fields, date validation and password protection\n";

    $cutoff = registration_birth_date_max();
    $limit = new DateTimeImmutable($cutoff, new DateTimeZone('Asia/Kuala_Lumpur'));
    foreach ([$cutoff, $limit->modify('-1 day')->format('Y-m-d')] as $eligible) {
        $account = $member;
        save_member_reward_profile($account, $eligible, '', $password);
        expect_reward_profile($account['birth_date'] === $eligible, 'An eligible adult birthday was rejected.');
    }
    foreach ([$limit->modify('+1 day')->format('Y-m-d'), date('Y-m-d')] as $underage) {
        $account = $member;
        reject_reward_profile($account, $underage, '', $password, 'You must be at least 18 years old.');
    }
    $legacy = $member + ['birth_date' => date('Y-m-d'), 'mykad_digest' => 'existing-fingerprint'];
    $account = $legacy;
    save_member_reward_profile($account, '', '', $password);
    expect_reward_profile($account === $legacy, 'Existing birthday or identity data was removed.');
    echo "PASS exact 18-year boundary, underage rejection and existing record preservation\n";

    $plain = $member;
    $hyphenated = $member;
    save_member_reward_profile($plain, '', '000000000000', $password);
    save_member_reward_profile($hyphenated, '', '000000-00-0000', $password);
    expect_reward_profile($plain['mykad_digest'] === $hyphenated['mykad_digest'] && strlen($plain['mykad_digest']) === 64, 'MyKad formats no longer use the same protected fingerprint.');
    expect_reward_profile(!str_contains(json_encode($plain), '000000000000'), 'Raw MyKad was stored in the account.');
    foreach (['123', '0000000000000', '000000-000000', '000000-00-000x'] as $mykad) {
        $account = $member;
        reject_reward_profile($account, '2000-02-29', $mykad, $password, 'Enter 12 digits, with or without the printed hyphens.');
    }
    echo "PASS 12-digit MyKad formats, protected storage and atomic validation\n";

    $draft = ['action' => 'save_reward_profile', 'birth_date' => '2000-02-29', 'mykad' => '\" onfocus=\"bad', 'current_password' => $password];
    $markup = reward_profile_markup($member, $draft, 'Validation error.');
    expect_reward_profile(str_contains($markup, 'value="2000-02-29"') && str_contains($markup, 'type="text" name="mykad"')
        && str_contains($markup, 'class="profile-mykad-format-hint"'), 'Date draft, visible MyKad or format hint hook is missing.');
    expect_reward_profile(!str_contains($markup, 'value="' . $password . '"') && !str_contains($markup, ' onfocus="bad'), 'Password was echoed or draft content was not escaped.');
    expect_reward_profile(str_contains($markup, 'type="password" name="current_password"'), 'Current password became visible.');
    $markup = reward_profile_markup($plain);
    expect_reward_profile(str_contains($markup, 'Protected fingerprint saved. Leave blank to keep it.') && !str_contains($markup, 'value="000000000000"'), 'Existing MyKad fingerprint instructions changed.');
    echo "PASS visible MyKad input, format hint hook, escaped drafts and masked current password\n";
} finally {
    putenv($identityKey === false ? 'MYPARK_IDENTITY_KEY' : 'MYPARK_IDENTITY_KEY=' . $identityKey);
}
