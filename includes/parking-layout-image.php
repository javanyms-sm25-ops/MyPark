<?php

require_once __DIR__ . '/parking-location-photo.php';
require_once __DIR__ . '/tar-umt-layout.php';

const PARKING_LAYOUT_PNG_LIMIT = 8_000_000;

function parking_layout_public_background(array $lot, bool $draft = false): ?array {
    $background = $lot[$draft ? 'parking_layout_draft' : 'parking_layout']['background'] ?? null;
    $frame = isset($background['frame']) ? ['frame' => $background['frame']] : [];
    if (($background['asset'] ?? null) === 'tar-umt') {
        return ['url' => TAR_UMT_LAYOUT_IMAGE, 'width' => TAR_UMT_LAYOUT_WIDTH, 'height' => TAR_UMT_LAYOUT_HEIGHT] + $frame;
    }
    if (!is_array($background) || !isset($background['key'], $background['width'], $background['height'])) return null;
    $query = ['lot_id' => $lot['id'], 'v' => $background['key']] + ($draft ? ['draft' => '1'] : []);
    return ['url' => 'api/parking-layout-image.php?' . http_build_query($query),
        'width' => $background['width'], 'height' => $background['height']] + $frame;
}

function parking_layout_image_path(string $key): string {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new InvalidArgumentException('Invalid layout image key.');
    return dirname(__DIR__) . '/storage/parking-layout-images/' . $key . '.img';
}

/** Validate a raster upload using the same checks as other parking photos. */
function parking_layout_read_image(?array $file): ?array {
    $photo = parking_location_photo_upload($file, PARKING_LAYOUT_PNG_LIMIT);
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
function parking_layout_clean_images_on_shutdown(array $previous, array $next): void {
    $before = array_unique(array_column($previous, 'key'));
    $after = array_unique(array_column($next, 'key'));
    if ($before === $after) return;
    register_shutdown_function(static function () use ($before, $after): void {
        $unused = http_response_code() === 303 ? array_diff($before, $after) : array_diff($after, $before);
        foreach ($unused as $key) {
            $path = parking_layout_image_path($key);
            if (is_file($path) && !@unlink($path)) error_log('MyPark could not remove an unused parking layout image.');
        }
    });
}
