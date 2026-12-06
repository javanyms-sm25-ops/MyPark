<?php

require_once __DIR__ . '/password-requirements.php';

function validate_new_account_password(string $password, string $confirmation, bool $requireComplexity = false): void {
    $requirementsError = new_password_requirements_error($password, $requireComplexity);
    if ($requirementsError !== '') throw new RuntimeException($requirementsError, 422);
    if ($password !== $confirmation) {
        throw new RuntimeException('Passwords do not match.', 422);
    }
}

function change_account_password(string $current, string $password, string $confirmation): void {
    // Login validation supplies the current account key for this workspace.
    $key = $_SESSION['mypark_account_key'];
    $account = MyParkData::$records['users'][$key];
    $now = time();
    $attempts = $_SESSION['password_change_attempts'][$account['id']] ?? null;
    if ($attempts === null || $attempts['until'] <= $now) {
        $attempts = ['count' => 0, 'until' => $now + 600];
    }
    if ($attempts['count'] >= 5) throw new RuntimeException('Too many attempts. Try again later.', 429);
    if (!password_verify($current, $account['password'])) {
        $attempts['count']++;
        $_SESSION['password_change_attempts'][$account['id']] = $attempts;
        throw new RuntimeException('The current password is incorrect.', 422);
    }
    unset($_SESSION['password_change_attempts'][$account['id']]);
    validate_new_account_password($password, $confirmation, requireComplexity: true);

    $hash = password_hash($password, PASSWORD_DEFAULT);
    MyParkData::$records['users'][$key]['password'] = $hash;
    // Only this browser receives the new fingerprint. Other sessions expire on their next request.
    $_SESSION['demo_login']['password_fingerprint'] = hash('sha256', $hash);
}
