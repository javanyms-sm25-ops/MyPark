<?php

const LOGIN_ATTEMPT_LIMIT = 3;
const LOGIN_COOLDOWN_SECONDS = 300;

/** Called after form and CAPTCHA validation, inside the workspace transaction. */
function password_login_attempt(array &$users, string $email, string $password, int $now): array {
    $accountKey = null;
    foreach ($users as $key => $account) {
        if (strcasecmp($account['email'], $email) === 0) {
            $accountKey = $key;
            break;
        }
    }

    $account = $accountKey === null ? null : $users[$accountKey];
    if ($account !== null && $account['blocked']) return ['error' => 'This account is blocked.'];

    // Keep known accounts rate-limited across browsers, and use one session bucket for unknown emails.
    $previous = $account === null ? ($_SESSION['unknown_login_attempts'] ?? null) : ($account['login_attempts'] ?? null);
    $expires = $previous['expires_at'] ?? 0;
    $count = $expires > $now ? $previous['count'] : 0;
    if ($count >= LOGIN_ATTEMPT_LIMIT) return ['retry_after' => $expires - $now];

    if ($account !== null && password_verify($password, $account['password'])) return ['account_key' => $accountKey];

    $attempts = ['count' => $count + 1, 'expires_at' => $now + LOGIN_COOLDOWN_SECONDS];
    if ($account === null) {
        $_SESSION['unknown_login_attempts'] = $attempts;
    } else {
        $users[$accountKey]['login_attempts'] = $attempts;
    }

    return $attempts['count'] >= LOGIN_ATTEMPT_LIMIT
        ? ['retry_after' => LOGIN_COOLDOWN_SECONDS]
        : ['error' => 'Incorrect email or password.'];
}
