<?php

/** Latest birth date eligible for registration, using the Malaysian calendar day. */
function registration_birth_date_max(?DateTimeImmutable $today = null): string {
    $zone = new DateTimeZone('Asia/Kuala_Lumpur');
    $today = ($today ?? new DateTimeImmutable('today', $zone))->setTimezone($zone);
    $year = (int)$today->format('Y') - 18;
    $month = (int)$today->format('n');
    $first = $today->setDate($year, $month, 1);
    return $first->setDate($year, $month, min((int)$today->format('j'), (int)$first->format('t')))->format('Y-m-d');
}

function registration_birth_date_parts(array $input): array {
    $parts = [];
    foreach (['month', 'day', 'year'] as $part) {
        $value = $input['birth_' . $part] ?? '';
        $parts[$part] = is_string($value) ? $value : '';
    }
    if (!array_intersect(['birth_month', 'birth_day', 'birth_year'], array_keys($input))
        && is_string($input['birth_date'] ?? null)
        && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $input['birth_date'], $match)) {
        $parts = ['month' => $match[2], 'day' => $match[3], 'year' => $match[1]];
    }
    return $parts;
}

/** Support both the three dropdowns and previously opened ISO-date forms. */
function registration_birth_date_value(array $input): ?string {
    if (!array_intersect(['birth_month', 'birth_day', 'birth_year'], array_keys($input))) {
        return is_string($input['birth_date'] ?? '') ? ($input['birth_date'] ?? '') : null;
    }
    foreach (['birth_month', 'birth_day', 'birth_year'] as $field) {
        if (!is_string($input[$field] ?? '')) return null;
    }
    $parts = registration_birth_date_parts($input);
    // A partially selected optional birthday is omitted until all three parts exist.
    if (in_array('', $parts, true)) return '';
    if (!preg_match('/\A[0-9]{1,2}\z/', $parts['month'])
        || !preg_match('/\A[0-9]{1,2}\z/', $parts['day'])
        || !preg_match('/\A[0-9]{4}\z/', $parts['year'])) return null;
    return sprintf('%04d-%02d-%02d', (int)$parts['year'], (int)$parts['month'], (int)$parts['day']);
}

/** Optional registration details use the same fields as the existing Profile. */
function registration_profile_fields(array $input): array {
    $profile = [];
    $errors = [];
    $phone = $input['phone'] ?? '';
    if (!is_string($phone) || strlen($phone) > 50) {
        $errors['phone'] = 'Enter a phone number of up to 50 characters.';
    } elseif ($phone !== '' && !preg_match('/\A[0-9]+\z/', $phone)) {
        $errors['phone'] = 'Use digits 0-9 only. Remove letters, spaces and symbols from your phone number.';
    } elseif ($phone !== '') {
        $profile['phone'] = $phone;
    }
    $birthDate = registration_birth_date_value($input);
    if (!is_string($birthDate)) {
        $errors['birth_date'] = 'Enter a valid date of birth.';
    } elseif ($birthDate !== '') {
        $zone = new DateTimeZone('Asia/Kuala_Lumpur');
        $date = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $birthDate)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate, $zone) : false;
        if (!$date || $date->format('Y-m-d') !== $birthDate || $birthDate < '1900-01-01'
            || $birthDate > (new DateTimeImmutable('today', $zone))->format('Y-m-d')) {
            $errors['birth_date'] = 'Enter a valid date of birth.';
        } elseif ($birthDate > registration_birth_date_max()) {
            $errors['birth_date'] = 'You must be at least 18 years old.';
        } else {
            $profile['birth_date'] = $birthDate;
        }
    }
    return [$profile, $errors];
}

function registration_profile_image(string $bytes): array {
    if (strlen($bytes) > 2_000_000) throw new RuntimeException('Photo must be under 2 MB.', 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
        || (@getimagesizefromstring($bytes)['mime'] ?? null) !== $mime) {
        throw new RuntimeException('Use a valid JPG, PNG or WebP image.', 422);
    }
    return ['mime' => $mime, 'bytes' => $bytes];
}

function registration_profile_upload(?array $file): ?array {
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new RuntimeException('Photo must be under 2 MB.', 422);
    }
    $path = $file['tmp_name'] ?? null;
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new RuntimeException('Photo upload failed. Please choose the file again.', 422);
    }
    $bytes = @file_get_contents($path, false, null, 0, 2_000_001);
    if ($bytes === false) throw new RuntimeException('Photo upload failed. Please choose the file again.', 422);
    return registration_profile_image($bytes);
}

/** Pending images stay outside the public project until email confirmation. */
function registration_profile_photo_path(string $key): string {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new RuntimeException('Invalid profile photo.', 422);
    $parts = explode(';', session_save_path());
    $directory = end($parts) ?: sys_get_temp_dir();
    return rtrim($directory, '/\\') . '/registration-photos/' . $key . '.upload';
}

function registration_stage_profile_photo(array $image): string {
    $key = bin2hex(random_bytes(16));
    $path = registration_profile_photo_path($key);
    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Photo upload failed. Please choose the file again.', 503);
    }
    // Session cookies last 31 days; remove only our abandoned, older cache files.
    foreach (glob($directory . '/*.upload') ?: [] as $old) {
        if (preg_match('/\A[a-f0-9]{32}\.upload\z/', basename($old))
            && filemtime($old) < time() - 35 * 86400) @unlink($old);
    }
    $file = @fopen($path, 'xb');
    if ($file === false) throw new RuntimeException('Photo upload failed. Please choose the file again.', 503);
    $written = @fwrite($file, $image['bytes']);
    $closed = @fclose($file);
    if ($written !== strlen($image['bytes']) || !$closed) {
        @unlink($path);
        throw new RuntimeException('Photo upload failed. Please choose the file again.', 503);
    }
    return $key;
}

function registration_pending_profile_photo(array $account): ?array {
    if (!isset($account['registration_photo'])) return null;
    $key = $account['registration_photo'];
    if (!is_string($key)) throw new RuntimeException('Invalid profile photo.', 422);
    $bytes = @file_get_contents(registration_profile_photo_path($key), false, null, 0, 2_000_001);
    if ($bytes === false) throw new RuntimeException('Choose your profile photo again by restarting registration.', 422);
    return registration_profile_image($bytes);
}

function registration_discard_profile_photo(array $account): void {
    $key = $account['registration_photo'] ?? null;
    if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) return;
    $path = registration_profile_photo_path($key);
    if (is_file($path)) @unlink($path);
}

function registration_cleanup_photo_after_commit(array $account): void {
    // MyParkData's earlier shutdown handler commits first, or changes failures to 503.
    register_shutdown_function(static function () use ($account): void {
        if (http_response_code() === 303) registration_discard_profile_photo($account);
    });
}
