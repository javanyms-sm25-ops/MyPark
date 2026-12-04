<?php

final class WalletPinException extends RuntimeException {}

const WALLET_PIN_FORMAT_ERROR = 'Enter a 6-digit wallet PIN.';
const WALLET_PIN_ATTEMPT_LIMIT = 5;
const WALLET_PIN_ATTEMPT_WINDOW = 900;

function wallet_pin_is_set(array $wallet): bool {
    return !empty($wallet['pin_hash']);
}

function wallet_pin_settings_url(array $context = []): string {
    return 'pages/account/profile.php?' . http_build_query(['pin' => '1'] + $context) . '#wallet-pin';
}

function wallet_pin_payment_context(array $query): array {
    $source = $query['return'] ?? '';
    if (in_array($source, ['parking', 'pass'], true)) return ['return' => $source];
    $search = $query['q'] ?? '';
    if ($source === 'compound' && is_string($search) && preg_match('/\A[A-Z0-9][A-Z0-9 -]{0,23}\z/i', $search)) {
        return ['return' => 'compound', 'q' => $search];
    }
    return [];
}

function wallet_pin_payment_url(array $context): ?string {
    return match ($context['return'] ?? '') {
        'parking' => 'pages/parking/parking-details.php?step=review#parkingReview',
        'pass' => 'pages/parking/parking-pass.php?review=1',
        'compound' => 'pages/payments/compound.php?' . http_build_query(['q' => $context['q']]),
        default => null,
    };
}

function wallet_pin_check_secret(array &$wallet, string $purpose, string $secret, string $hash, string $incorrect): void {
    $now = time();
    $attempts = $wallet['pin_attempts'][$purpose] ?? null;
    if (!$attempts || $attempts['until'] <= $now) {
        $attempts = ['count' => 0, 'until' => $now + WALLET_PIN_ATTEMPT_WINDOW];
    }
    if ($attempts['count'] >= WALLET_PIN_ATTEMPT_LIMIT) {
        throw new WalletPinException('Too many attempts. Try again later.', 429);
    }
    if (!password_verify($secret, $hash)) {
        $attempts['count']++;
        $wallet['pin_attempts'][$purpose] = $attempts;
        if ($attempts['count'] >= WALLET_PIN_ATTEMPT_LIMIT) {
            throw new WalletPinException('Too many attempts. Try again later.', 429);
        }
        throw new WalletPinException($incorrect, 422);
    }
    unset($wallet['pin_attempts'][$purpose]);
}

function wallet_pin_verify(array &$wallet, string $pin): void {
    if (!wallet_pin_is_set($wallet)) throw new WalletPinException('Set up your wallet PIN before paying.', 422);
    if (!preg_match('/\A[0-9]{6}\z/', $pin)) throw new WalletPinException(WALLET_PIN_FORMAT_ERROR, 422);
    wallet_pin_check_secret($wallet, 'payment', $pin, $wallet['pin_hash'], 'Incorrect wallet PIN.');
}

function wallet_pin_save(array &$wallet, string $pin, string $confirmation, string $password, string $accountHash): void {
    if (!preg_match('/\A[0-9]{6}\z/', $pin)) throw new WalletPinException(WALLET_PIN_FORMAT_ERROR, 422);
    if ($pin !== $confirmation) throw new WalletPinException('The wallet PINs do not match.', 422);
    wallet_pin_check_secret($wallet, 'settings', $password, $accountHash, 'The current password is incorrect.');
    $wallet['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
    unset($wallet['pin_attempts']);
}
