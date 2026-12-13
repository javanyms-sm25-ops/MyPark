<?php

const PARKING_LOCATION_PHOTO_LIMIT = 2_000_000;
const PARKING_LOCATION_PHOTO_MAX_PIXELS = 32_000_000;
const PARKING_LOCATION_PHOTO_DIR = 'assets/images/parkingmaps/';
const PARKING_LOCATION_BANNER_PHOTOS = [
    'Kota Kinabalu Waterfront' => 'kota-kinabalu-waterfront.webp',
    'Sandakan Central Parking' => 'sandakan-central-parking.webp',
    'Tawau Tanjung Market' => 'tawau-tanjung-market.webp',
    'TAR UMT Sabah' => 'tar-umt-sabah.webp',
];

function parking_location_photo_upload(?array $file, int $pngLimit = PARKING_LOCATION_PHOTO_LIMIT): ?string {
    if ($file === null || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) return null;

    $sizeError = $pngLimit > PARKING_LOCATION_PHOTO_LIMIT
        ? 'Use a PNG up to 8 MB or a JPG or WebP up to 2 MB.'
        : 'Photo must be under 2 MB.';
    $error = $file['error'] ?? null;
    if ($error === UPLOAD_ERR_INI_SIZE && $pngLimit > PARKING_LOCATION_PHOTO_LIMIT) {
        throw new RuntimeException('The photo exceeds the server upload limit. Choose a smaller image.', 422);
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException($sizeError, 422);
    }
    $path = $file['tmp_name'] ?? null;
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new RuntimeException('Photo upload failed. Please choose the file again.', 422);
    }
    $bytes = @file_get_contents($path, false, null, 0, $pngLimit + 1);
    if ($bytes === false) throw new RuntimeException('Photo upload failed. Please choose the file again.', 422);
    if (strlen($bytes) > $pngLimit) throw new RuntimeException($sizeError, 422);

    $image = @getimagesizefromstring($bytes);
    $mime = match ($image[2] ?? null) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        default => null,
    };
    if ($mime !== 'image/png' && strlen($bytes) > PARKING_LOCATION_PHOTO_LIMIT) {
        throw new RuntimeException($sizeError, 422);
    }
    if ($mime === null || $image[0] < 1 || $image[1] < 1 || $image[0] * $image[1] > PARKING_LOCATION_PHOTO_MAX_PIXELS
        || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
        throw new RuntimeException('Use a valid JPG, PNG or WebP image.', 422);
    }
    return 'data:' . $mime . ';base64,' . base64_encode($bytes);
}

function parking_location_photo_src(array $lot): ?string {
    if (isset($lot['photo'])) return $lot['photo'];

    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($lot['name'])), '-');
    if ($slug !== '') {
        $filename = $slug . '.webp';
        if (in_array($filename, PARKING_LOCATION_BANNER_PHOTOS, true)) $filename = $slug . '-illustration.webp';
        $generated = PARKING_LOCATION_PHOTO_DIR . $filename;
        if (is_file(dirname(__DIR__) . '/' . $generated)) return $generated;
    }

    $filename = PARKING_LOCATION_BANNER_PHOTOS[$lot['name']] ?? null;
    return $filename === null ? null : PARKING_LOCATION_PHOTO_DIR . $filename;
}

function parking_location_photo_is_generated(?string $src): bool {
    if ($src === null || !str_starts_with($src, PARKING_LOCATION_PHOTO_DIR)) return false;

    $filename = substr($src, strlen(PARKING_LOCATION_PHOTO_DIR));
    return str_ends_with($filename, '.webp')
        && !str_contains($filename, '/')
        && !in_array($filename, PARKING_LOCATION_BANNER_PHOTOS, true);
}

function parking_location_map_photo_url(array $lot): ?string {
    if (!isset($lot['photo'])) return parking_location_photo_src($lot);

    // Keep image bytes out of the availability responses that are polled regularly.
    return 'api/parking-location-photo.php?' . http_build_query([
        'id' => $lot['id'], 'v' => hash('sha256', $lot['photo']),
    ]);
}
