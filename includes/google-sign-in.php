<?php

require_once __DIR__ . '/login-attempts.php';

const GOOGLE_SIGN_IN_ERROR = 'Google sign-in could not be completed. Please try again.';
const GOOGLE_SIGN_IN_EMAIL_ERROR = 'Use a Google account with a verified Gmail or Google Workspace address.';
const GOOGLE_SIGN_IN_ACCOUNT_ERROR = 'Use your MyPark email and password to sign in to this account.';

function google_sign_in_config(): ?array {
    $path = dirname(__DIR__) . '/config/google-oauth.local.php';
    $local = is_file($path) ? require $path : [];
    $clientId = getenv('MYPARK_GOOGLE_CLIENT_ID') ?: ($local['client_id'] ?? '');
    $secret = getenv('MYPARK_GOOGLE_CLIENT_SECRET') ?: ($local['client_secret'] ?? '');
    $redirect = getenv('MYPARK_GOOGLE_REDIRECT_URI') ?: ($local['redirect_uri'] ?? match (strtolower($_SERVER['HTTP_HOST'] ?? '')) {
        'localhost', 'localhost:80' => 'http://localhost/mypark/pages/login.php',
        '127.0.0.1', '127.0.0.1:80' => 'http://127.0.0.1/mypark/pages/login.php',
        'localhost:8000' => 'http://localhost:8000/pages/login.php',
        default => '',
    });
    if ($clientId === '' || $secret === '' || $redirect === '' || !function_exists('curl_init')) return null;
    return ['client_id' => $clientId, 'client_secret' => $secret, 'redirect_uri' => $redirect];
}

function google_sign_in_base64url(string $bytes): string {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function google_sign_in_start(array $config): never {
    $attempt = [
        'state' => bin2hex(random_bytes(32)),
        'nonce' => bin2hex(random_bytes(32)),
        'verifier' => google_sign_in_base64url(random_bytes(32)),
        'redirect_uri' => $config['redirect_uri'],
        'expires' => time() + 600,
    ];
    $_SESSION['google_sign_in'] = $attempt;
    $query = http_build_query([
        'client_id' => $config['client_id'],
        'redirect_uri' => $attempt['redirect_uri'],
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $attempt['state'],
        'nonce' => $attempt['nonce'],
        'code_challenge' => google_sign_in_base64url(hash('sha256', $attempt['verifier'], true)),
        'code_challenge_method' => 'S256',
        'prompt' => 'select_account',
    ], '', '&', PHP_QUERY_RFC3986);
    header('Cache-Control: no-store');
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $query, true, 303);
    exit;
}

function google_sign_in_exchange(array $config, array $attempt, string $code): ?array {
    $curl = curl_init('https://oauth2.googleapis.com/token');
    if ($curl === false) return null;
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $attempt['redirect_uri'],
            'code' => $code,
            'code_verifier' => $attempt['verifier'],
            'grant_type' => 'authorization_code',
        ], '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (!is_string($body) || $status !== 200) {
        error_log('MyPark Google OAuth token request failed (HTTP ' . $status . ', cURL ' . curl_errno($curl) . ').');
        return null;
    }
    $token = json_decode($body, true)['id_token'] ?? null;
    if (!is_string($token)) return null;
    // This token comes directly from the TLS-verified token endpoint (OpenID Connect Core 3.1.3.7).
    return google_sign_in_claims($token, $config['client_id'], $attempt['nonce']);
}

function google_sign_in_claims(string $token, string $clientId, string $nonce): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);
    $claims = $payload === false ? null : json_decode($payload, true);
    $now = time();
    if (!is_array($claims)
        || !in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
        || ($claims['aud'] ?? null) !== $clientId
        || ($claims['azp'] ?? $clientId) !== $clientId
        || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
        || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60
        || !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])
        || !is_string($claims['sub'] ?? null) || !preg_match('/\A[!-~]{1,255}\z/', $claims['sub'])) {
        return null;
    }
    return $claims;
}

function google_sign_in_callback(?array $config, array $query): ?array {
    $attempt = $_SESSION['google_sign_in'] ?? null;
    if ($attempt === null || $attempt['expires'] <= time()) {
        unset($_SESSION['google_sign_in']);
        return null;
    }
    $state = $query['state'] ?? null;
    if (!is_string($state) || !hash_equals($attempt['state'], $state)) return null;
    unset($_SESSION['google_sign_in']);
    $code = $query['code'] ?? null;
    if ($config === null || isset($query['error']) || !is_string($code) || $code === ''
        || strlen($code) > 4096 || $attempt['redirect_uri'] !== $config['redirect_uri']) {
        return null;
    }
    return google_sign_in_exchange($config, $attempt, $code);
}

/** Resolve a Google identity against the locked MyPark workspace. */
function google_sign_in_account(array &$users, array $identity): array {
    $sub = $identity['sub'];
    $email = is_string($identity['email'] ?? null) ? strtolower(trim($identity['email'])) : '';
    $emailKey = null;
    foreach ($users as $key => $account) {
        if (($account['google_sub'] ?? null) === $sub) {
            if ($account['role'] !== 'driver') return [null, GOOGLE_SIGN_IN_ACCOUNT_ERROR];
            if (!$account['blocked']) return [$key, ''];
            $blocked = blocked_login_error($account);
            return [null, $blocked['error'], $blocked['error_params'] ?? []];
        }
        if (strcasecmp($account['email'], $email) === 0) $emailKey = $key;
    }

    // Google can vouch for Gmail and Workspace addresses it manages.
    $hostedDomain = $identity['hd'] ?? null;
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || ($identity['email_verified'] ?? false) !== true
        || (!str_ends_with($email, '@gmail.com') && (!is_string($hostedDomain) || $hostedDomain === ''))) {
        return [null, GOOGLE_SIGN_IN_EMAIL_ERROR];
    }
    if ($emailKey !== null) {
        $account = $users[$emailKey];
        if ($account['role'] !== 'driver' || $account['blocked'] || isset($account['google_sub']) || empty($account['email_verified_at'])) {
            return [null, GOOGLE_SIGN_IN_ACCOUNT_ERROR];
        }
        $users[$emailKey]['google_sub'] = $sub;
        return [$emailKey, ''];
    }

    $name = is_string($identity['name'] ?? null) ? trim($identity['name']) : '';
    $users[] = [
        'id' => max(array_column($users, 'id') ?: [0]) + 1,
        'name' => $name === '' || strlen($name) > 255 ? 'Parking Member' : $name,
        'email' => $email,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => 'driver',
        'blocked' => false,
        'email_verified_at' => date(DATE_ATOM),
        'google_sub' => $sub,
        'onboarding' => ['version' => 1, 'new_customer' => true, 'status' => 'pending', 'step' => 1],
    ];
    return [array_key_last($users), ''];
}
