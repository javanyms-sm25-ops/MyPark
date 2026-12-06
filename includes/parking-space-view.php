<?php

require_once __DIR__ . '/parking-capacity.php';

function parking_space_status_labels(): array {
    return [
        'available' => 'Available',
        'occupied' => 'Occupied',
        'reserved' => 'Reserved',
        'held' => 'Checkout hold',
        'unavailable' => 'Unavailable',
    ];
}

function parking_space_view_render(
    ?array $lot,
    array $bookings,
    ?int $memberId = null,
    string $selectedSpace = '',
    string $error = '',
    bool $canChooseOku = false,
    bool $monitor = false,
    ?array $period = null
): void {
    $layout = $lot === null ? null : parking_spaces_view($lot, $bookings, $memberId, period: $period);
    $statuses = parking_space_status_labels();
    $types = array_map('t', PARKING_BAY_TYPES);
    $rates = array_combine(array_keys($types), array_map(
        static fn(string $type): string => parking_rate_label($type, lot: $lot['id'] ?? 0),
        array_keys($types)
    ));
    $checkedAt = gmdate(DATE_ATOM);
    $updated = (new DateTimeImmutable($checkedAt))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))->format('H:i:s');
    $id = $monitor ? 'monitor-space' : 'parking-space';
    $data = ['layout' => $layout, 'checkedAt' => $checkedAt, 'types' => $types, 'rates' => $rates, 'period' => $period];
    $selectedExists = false;
    static $assetsPrinted = false;
    if (!$assetsPrinted):
        $assetsPrinted = true;
        ?>
        <link rel="stylesheet" href="assets/css/parking-spaces.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-spaces.css') ?>">
        <script src="assets/js/parking-spaces.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-spaces.js') ?>" defer></script>
    <?php endif; ?>
    <section class="parking-space-panel" data-parking-space-map data-mode="<?= $monitor ? 'monitor' : 'booking' ?>"
        data-lot="<?= e($lot['id'] ?? '') ?>" data-oku="<?= $canChooseOku ? 'true' : 'false' ?>"
        data-has-layout="<?= $layout !== null ? 'true' : 'false' ?>"
        data-endpoint="api/parking-spaces.php" aria-labelledby="<?= $id ?>-heading"<?= !$monitor && $layout === null && $error === '' ? ' hidden' : '' ?>>
        <header class="parking-space-header">
            <div>
                <h2 id="<?= $id ?>-heading"><?= te($monitor ? 'Parking bay map' : 'Choose a parking bay') ?></h2>
                <p><?= te($monitor ? 'Availability reflects MyPark sessions and holds.' : 'Check the selected time, then choose a bay. Your bay is held when you review the booking.') ?></p>
            </div>
            <div class="parking-space-update">
                <small><?= te('Auto-refreshes every 20 seconds') ?></small>
                <time data-space-checked datetime="<?= e($checkedAt) ?>"<?= $layout === null ? ' hidden' : '' ?>>
                    <?= te('Checked at {time} MYT', ['time' => $updated]) ?>
                </time>
                <button class="ghost" type="button" data-space-refresh aria-label="<?= te('Refresh parking bays') ?>" hidden><?= te('Refresh') ?></button>
            </div>
        </header>
        <p data-space-notice class="parking-space-notice" role="status" hidden></p>
        <p data-space-image-notice class="parking-space-notice" role="status" hidden><?= te('The parking photo could not load. The diagram and list are available.') ?></p>
        <p data-space-no-layout class="parking-space-notice"<?= !$monitor || $layout !== null ? ' hidden' : '' ?>>
            <?= te('Numbered bays have not been configured for this location.') ?>
        </p>
        <?php if (!$monitor): ?>
            <p class="booking-error parking-space-error" id="parking-space-error" role="alert"<?= $error === '' ? ' hidden' : '' ?>><?= te($error) ?></p>
            <button class="ghost" type="button" data-space-clear hidden><?= te('Continue without a numbered bay') ?></button>
        <?php endif; ?>
        <div data-space-body<?= $layout === null ? ' hidden' : '' ?>>
            <div class="parking-space-tools" data-space-tools hidden>
                <div class="parking-space-modes" role="group" aria-label="<?= te('Parking view') ?>">
                    <button type="button" class="ghost" data-space-mode="isometric" aria-pressed="true"><?= te('3D view') ?></button>
                    <button type="button" class="ghost" data-space-mode="flat" aria-pressed="false"><?= te('2D view') ?></button>
                    <button type="button" class="ghost" data-space-mode="list" aria-pressed="false"><?= te('List view') ?></button>
                </div>
                <div class="parking-space-zoom" data-space-zoom role="group" aria-label="<?= te('Map controls') ?>">
                    <button type="button" class="ghost" data-space-scale="out" aria-label="<?= te('Zoom out') ?>">−</button>
                    <button type="button" class="ghost" data-space-scale="in" aria-label="<?= te('Zoom in') ?>">+</button>
                    <button type="button" class="ghost" data-space-scale="reset"><?= te('Reset view') ?></button>
                </div>
            </div>
            <div class="parking-space-filters" data-space-filters hidden>
                <label><?= te('Row') ?>
                    <select data-space-row><option value=""><?= te('All rows') ?></option></select>
                </label>
                <label><?= te('Status') ?>
                    <select data-space-status>
                        <option value=""><?= te('All statuses') ?></option>
                        <?php foreach ($statuses as $state => $label): ?>
                            <option value="<?= e($state) ?>"><?= te($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?= te('Parking type') ?>
                    <select data-space-type>
                        <option value=""><?= te('All parking types') ?></option>
                        <?php foreach ($types as $type => $label): ?>
                            <option value="<?= e($type) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="parking-space-key">
                <ul class="parking-space-legend" aria-label="<?= te('Parking status legend') ?>">
                    <?php foreach ($statuses + ['selected' => 'Selected'] as $state => $label): ?>
                        <li><span data-space-color="<?= e($state) ?>" aria-hidden="true"></span><?= te($label) ?></li>
                    <?php endforeach; ?>
                    <li><span class="parking-space-oku" data-space-color="oku" aria-hidden="true">♿︎</span><?= te('OKU parking') ?></li>
                </ul>
                <p data-space-count class="parking-space-count" hidden></p>
            </div>
            <div class="parking-space-viewport" data-space-viewport aria-label="<?= te('Parking bay map') ?>" role="region" tabindex="0" hidden>
                <div class="parking-space-scene" data-space-scene>
                    <div class="parking-space-surface" data-space-surface></div>
                </div>
            </div>
            <div class="parking-space-list" data-space-list aria-label="<?= te('Parking bay list') ?>" role="group" hidden></div>
            <div class="parking-space-pagination" data-space-pagination hidden>
                <small data-space-range></small>
                <div role="group" aria-label="<?= te('Parking bay list') ?>">
                    <button type="button" class="ghost" data-space-page="previous"><?= te('Previous') ?></button>
                    <button type="button" class="ghost" data-space-page="next"><?= te('Next') ?></button>
                </div>
            </div>
            <p data-space-no-matches class="parking-space-notice" role="status" hidden><?= te('No bays match these filters.') ?></p>
            <div class="parking-space-selection">
                <div data-space-detail aria-live="polite" hidden></div>
                <?php if (!$monitor): ?>
                    <div class="parking-space-select-field">
                        <label for="parking-space-select"><?= te('Parking bay') ?></label>
                        <select name="space_id" id="parking-space-select" aria-describedby="parking-space-select-help parking-space-error"
                            <?= $layout === null ? ' disabled' : ' required' ?><?= $error !== '' ? ' aria-invalid="true"' : '' ?>>
                            <option value=""><?= te('Select a bay') ?></option>
                            <?php foreach ($layout['bays'] ?? [] as $bay):
                                $isSelected = $selectedSpace === $bay['id'];
                                $selectedExists = $selectedExists || $isSelected;
                                $eligible = $bay['type'] !== 'oku' || $canChooseOku;
                                $pickable = $eligible && ($bay['status'] === 'available' || $bay['held_by_you']);
                                $status = $bay['held_by_you'] ? 'Held for you' : $statuses[$bay['status']]; ?>
                                <option value="<?= e($bay['id']) ?>"<?= $isSelected ? ' selected' : '' ?><?= !$pickable && !$isSelected ? ' disabled' : '' ?>>
                                    <?= e($bay['id']) ?> · <?= e($types[$bay['type']]) ?> · <?= te($status) ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if ($selectedSpace !== '' && !$selectedExists): ?>
                                <option value="<?= e($selectedSpace) ?>" selected><?= e($selectedSpace) ?> · <?= te('Unavailable') ?></option>
                            <?php endif; ?>
                        </select>
                        <small id="parking-space-select-help"><?= te('Choose a bay on the map or from this list.') ?></small>
                    </div>
                <?php endif; ?>
            </div>
            <noscript>
                <?php if ($monitor): ?>
                    <ul class="parking-space-plain-list">
                        <?php foreach ($layout['bays'] ?? [] as $bay): ?>
                            <li><?= e($bay['id']) ?> · <?= e($bay['row']) ?> · <?= e($types[$bay['type']]) ?> · <?= te($statuses[$bay['status']]) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="parking-space-notice"><?= te('Submit parking details to check the selected bay.') ?></p>
                <?php endif; ?>
            </noscript>
        </div>
        <script type="application/json" data-space-initial><?= json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    </section>
    <?php
}
