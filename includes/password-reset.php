<?php

require_once __DIR__ . '/email-otp.php';
require_once __DIR__ . '/account-password.php';

const PASSWORD_RESET_UNKNOWN_EMAIL = 'We couldn’t find a MyPark account with this email address.';

function password_reset_account_index(string $email): int|string|null {
    foreach (MyParkData::$records['users'] as $index => $account) {
        if (strcasecmp($account['email'], $email) === 0) return $index;
    }
    return null;
}

function password_reset_issue_code(string $email, callable $deliver): void {
    $index = password_reset_account_index($email);
    if ($index === null) throw new RuntimeException(PASSWORD_RESET_UNKNOWN_EMAIL, 422);

    $account = MyParkData::$records['users'][$index];
    $challenge = issue_email_otp('password_reset_delivery',
        static fn(string $code) => $deliver($account['email'], $code));
    $_SESSION['password_reset_pending'] = [
        'email' => $account['email'],
        'account_id' => $account['id'],
        'password_fingerprint' => hash('sha256', $account['password']),
    ] + $challenge;
}

function password_reset_is_verified(?array $pending): bool {
    return isset($pending['verified_at']) && $pending['expires_at'] > time();
}

function password_reset_target_index(array $pending): int|string {
    $index = password_reset_account_index($pending['email']);
    $account = $index === null ? null : MyParkData::$records['users'][$index];
    if ($account === null || $account['id'] !== $pending['account_id']
        || !hash_equals(hash('sha256', $account['password']), $pending['password_fingerprint'])) {
        unset($_SESSION['password_reset_pending']);
        throw new RuntimeException('Your verification code has expired. Request a new code.', 422);
    }
    return $index;
}

function password_reset_verify_code(string $code): void {
    $pending =& $_SESSION['password_reset_pending'];
    if (!isset($pending['code_hash'])) {
        throw new RuntimeException('Your verification code has expired. Request a new code.', 422);
    }
    verify_email_otp($pending, $code);
    password_reset_target_index($pending);
    // Keep the original expiry and discard the code once it has been verified.
    $pending['verified_at'] = time();
    unset($pending['code_hash'], $pending['attempts']);
}

function password_reset_complete(string $password, string $confirmation): int {
    $pending = $_SESSION['password_reset_pending'] ?? null;
    if (!password_reset_is_verified($pending)) {
        throw new RuntimeException('Verify your email code before changing your password.', 422);
    }
    $index = password_reset_target_index($pending);

    validate_new_account_password($password, $confirmation);

    MyParkData::$records['users'][$index]['password'] = password_hash($password, PASSWORD_DEFAULT);
    unset(MyParkData::$records['users'][$index]['login_attempts']);
    unset($_SESSION['password_reset_pending'], $_SESSION['failures'][$pending['email']]);
    return MyParkData::$records['users'][$index]['id'];
}
