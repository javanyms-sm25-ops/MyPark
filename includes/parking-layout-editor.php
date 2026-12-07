<?php

require_once __DIR__ . '/parking-monitor-data.php';
require_once __DIR__ . '/parking-layout-image.php';

function parking_editor_framing(mixed $input): array {
    $frame = [];
    foreach (['x' => [-1000, 1000, 0], 'y' => [-1000, 1000, 0], 'scale' => [25, 200, 100],
        'opacity' => [0, 100, 75]] as $field => [$min, $max, $default]) {
        $value = parking_layout_integer($input[$field] ?? $default, $min, $max);
        if ($value === false) throw new RuntimeException('Adjust the photo position, scale or opacity.', 422);
        $frame[$field] = $value;
    }
    return $frame;
}

/** The submitted source can only refer to a photo already owned by this location. */
function parking_editor_background(array $lot, array $input, ?array $file): array {
    $published = $lot['parking_layout']['background'] ?? [];
    $draft = $lot['parking_layout_draft']['background'] ?? [];
    $options = json_decode($input['layout_background'] ?? 'null', true, 4);
    if ($options === null && !isset($input['layout_background'])) {
        $image = parking_layout_read_image($file);
        return [$image['metadata'] ?? (($input['remove_layout_photo'] ?? '') === '1' ? [] : $published), $image];
    }
    $image = null;
    $background = match ($options['source'] ?? '') {
        'published' => $published,
        'draft' => $draft,
        'none' => [],
        'upload' => ($image = parking_layout_read_image($file))['metadata']
            ?? throw new RuntimeException('Choose the replacement photo again before publishing.', 422),
        default => throw new RuntimeException('Choose a valid parking layout photo.', 422),
    };
    if ($background) {
        $frame = parking_editor_framing($options);
        if ($frame === parking_editor_framing([])) unset($background['frame']);
        else $background['frame'] = $frame;
    }
    return [$background, $image];
}

/** Check rotated schematic rectangles and, when present, the click targets on the photo. */
function parking_editor_validate_geometry(array $bays, bool $photo): void {
    $diagram = [];
    foreach ($bays as $bay) {
        $angle = deg2rad($bay['rotation']);
        $halfWidth = $bay['width'] / 2;
        $halfDepth = $bay['depth'] / 2;
        $cos = cos($angle);
        $sin = sin($angle);
        $polygon = [];
        foreach ([[-1,-1], [1,-1], [1,1], [-1,1]] as [$dx, $dy]) {
            $x = $bay['x'] + $halfWidth + $dx * $halfWidth * $cos - $dy * $halfDepth * $sin;
            $y = $bay['y'] + $halfDepth + $dx * $halfWidth * $sin + $dy * $halfDepth * $cos;
            if (min($x, $y) < -0.000001 || max($x, $y) > PARKING_LAYOUT_SIZE + 0.000001) {
                throw new RuntimeException('Place each parking bay inside the layout and enter a rotation from -180 to 180 degrees.', 422);
            }
            $polygon[] = [$x, $y];
        }
        $diagram[] = ['id' => $bay['id'], 'polygon' => $polygon];
    }
    parking_monitor_validate_photo_bays($diagram);
    if ($photo) parking_monitor_validate_photo_bays($bays);
}

function parking_editor_check_draft(array $lot, string $token): void {
    if ($token !== ($lot['parking_layout_draft']['version'] ?? '')) {
        throw new RuntimeException('The saved draft changed. Reload before saving your layout.', 409);
    }
}

function parking_editor_draft(array $lot, int $revision, string $token, string $csv, string $points, array $background): array {
    parking_spaces_require_revision($lot, $revision);
    parking_editor_check_draft($lot, $token);
    if (strlen($csv) > 300000) throw new RuntimeException('Enter a bay layout of no more than 300,000 characters.', 422);
    parking_monitor_read_points($points);
    return ['version' => bin2hex(random_bytes(16)), 'base_revision' => $revision,
        'csv' => $csv, 'points' => $points, 'background' => $background];
}
