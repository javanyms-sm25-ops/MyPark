<?php

require_once __DIR__ . '/parking-location-photo.php';
require_once __DIR__ . '/tar-umt-layout.php';

function parking_layout_public_background(array $lot): ?array {
    $background = $lot['parking_layout']['background'] ?? null;
    if (($background['asset'] ?? null) === 'tar-umt') {
        return ['url' => TAR_UMT_LAYOUT_IMAGE, 'width' => TAR_UMT_LAYOUT_WIDTH, 'height' => TAR_UMT_LAYOUT_HEIGHT];
    }
    if (!is_array($background) || !isset($background['key'], $background['width'], $background['height'])) return null;
    return ['url' => 'api/parking-layout-image.php?' . http_build_query(['lot_id' => $lot['id'], 'v' => $background['key']]),
        'width' => $background['width'], 'height' => $background['height']];
}

function parking_layout_image_path(string $key): string {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new InvalidArgumentException('Invalid layout image key.');
    return dirname(__DIR__) . '/storage/parking-layout-images/' . $key . '.img';
}

/** Validate a raster upload using the same checks as other parking photos. */
function parking_layout_read_image(?array $file): ?array {
    $photo = parking_location_photo_upload($file);
    if ($photo === null) return null;
    $bytes = base64_decode(substr($photo, strpos($photo, ',') + 1), true);
    $dimensions = getimagesizefromstring($bytes);
    [$width, $height] = $dimensions;
    $mime = $dimensions['mime'];
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($file['tmp_name']);
        if (in_array($exif['Orientation'] ?? null, [5, 6, 7, 8], true)) [$width, $height] = [$height, $width];
    }
    return ['bytes' => $bytes, 'metadata' => ['key' => bin2hex(random_bytes(16)), 'mime' => $mime,
        'width' => $width, 'height' => $height]];
}

/** The photo file must exist before the workspace transaction publishes its metadata. */
function parking_layout_write_image(array $image): void {
    $path = parking_layout_image_path($image['metadata']['key']);
    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('The layout image could not be saved. Try again.', 503);
    }
    $file = @fopen($path, 'xb');
    if ($file === false) throw new RuntimeException('The layout image could not be saved. Try again.', 503);
    $written = @fwrite($file, $image['bytes']);
    $closed = @fclose($file);
    if ($written !== strlen($image['bytes']) || !$closed) {
        @unlink($path);
        throw new RuntimeException('The layout image could not be saved. Try again.', 503);
    }
}

/** Run after MyParkData commits and sends (or replaces) the saved response. */
function parking_layout_clean_image_on_shutdown(?array $previous, ?array $next): void {
    $before = $previous['key'] ?? null;
    $after = $next['key'] ?? null;
    if ($before === $after) return;
    register_shutdown_function(static function () use ($before, $after): void {
        $unused = http_response_code() === 303 ? $before : $after;
        if ($unused === null) return;
        $path = parking_layout_image_path($unused);
        if (is_file($path) && !@unlink($path)) error_log('MyPark could not remove an unused parking layout image.');
    });
}
