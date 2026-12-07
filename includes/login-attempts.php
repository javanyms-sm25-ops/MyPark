<?php

const LOGIN_ATTEMPT_LIMIT = 3;
const LOGIN_COOLDOWN_SECONDS = 300;
const LOGIN_ACCOUNT_BLOCKED = 'This account is blocked.';
const LOGIN_ACCOUNT_BLOCKED_WITH_REASON = 'This account is blocked. Reason: {reason}';

function blocked_login_error(array $account): array {
    $reason = $account['block_reason'] ?? '';
    if (is_int($account['blocked_until'] ?? null)) {
        $until = (new DateTimeImmutable('@' . $account['blocked_until']))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
        return [
            'error' => 'This account is blocked until {until} MYT. Reason: {reason}',
            'error_params' => ['until' => $until->format('d M Y, H:i'), 'reason' => $reason],
        ];
    }
    return $reason === ''
        ? ['error' => LOGIN_ACCOUNT_BLOCKED]
        : ['error' => LOGIN_ACCOUNT_BLOCKED_WITH_REASON, 'error_params' => ['reason' => $reason]];
}

/** Called after form and CAPTCHA validation, inside the workspace transaction. */
function password_login_attempt(array &$users, string $email, string $password, int $now): array {
    $accountKey = null;
    foreach ($users as $key => $account) {
        if (strcasecmp($account['email'], $email) === 0) {
            $accountKey = $key;
            break;
        }
    }

    if ($accountKey === null) return ['error' => 'Incorrect email or password.'];

    $account = $users[$accountKey];
    if ($account['blocked']) {
        if (!password_verify($password, $account['password'])) return ['error' => 'Incorrect email or password.'];
        return blocked_login_error($account);
    }

    $previous = $account['login_attempts'] ?? null;
    $expires = $previous['expires_at'] ?? 0;
    $count = $expires > $now ? $previous['count'] : 0;
    if ($count >= LOGIN_ATTEMPT_LIMIT) return ['retry_after' => $expires - $now];

    if (password_verify($password, $account['password'])) return ['account_key' => $accountKey];

    $attempts = ['count' => $count + 1, 'expires_at' => $now + LOGIN_COOLDOWN_SECONDS];
    $users[$accountKey]['login_attempts'] = $attempts;

    return $attempts['count'] >= LOGIN_ATTEMPT_LIMIT
        ? ['retry_after' => LOGIN_COOLDOWN_SECONDS]
        : ['error' => 'Incorrect email or password.'];
}
