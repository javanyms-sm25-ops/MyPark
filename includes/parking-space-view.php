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

function parking_space_view_assets(): void {
    static $printed = false;
    if ($printed) return;
    $printed = true;
    ?>
    <link rel="stylesheet" href="assets/css/parking-spaces.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/parking-spaces.css') ?>">
    <script src="assets/js/parking-spaces.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/parking-spaces.js') ?>" defer></script>
    <?php
}

function parking_space_view_render(
    ?array $lot,
    array $bookings,
    ?int $memberId = null,
    string $selectedSpace = '',
    string $error = '',
    bool $canChooseOku = false,
    bool $monitor = false,
    ?array $period = null,
    bool $preview = false,
    ?callable $renderEditor = null,
    bool $editing = false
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
    $id = $preview ? 'preview-space' : ($monitor ? 'monitor-space' : 'parking-space');
    $data = ['layout' => $layout, 'checkedAt' => $checkedAt, 'types' => $types, 'rates' => $rates, 'period' => $period];
    $selectedExists = false;
    if (($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') !== 'live-parking') parking_space_view_assets();
    ?>
    <section class="parking-space-panel" data-parking-space-map data-mode="<?= $preview ? 'preview' : ($monitor ? 'monitor' : 'booking') ?>"
        data-lot="<?= e($lot['id'] ?? '') ?>" data-oku="<?= $canChooseOku ? 'true' : 'false' ?>"
        data-has-layout="<?= $layout !== null ? 'true' : 'false' ?>"
        data-endpoint="api/parking-spaces.php" aria-labelledby="<?= $id ?>-heading"<?= !$monitor && !$preview && $layout === null && $error === '' ? ' hidden' : '' ?><?= $editing ? ' data-editing-layout' : '' ?>>
        <header class="parking-space-header">
            <div>
                <h2 id="<?= $id ?>-heading"><?= te($monitor ? 'Parking bay map' : 'Choose a parking bay') ?></h2>
                <?php if (!$monitor): ?><p><?= te('Check the selected time, then choose a bay. Your bay is held when you review the booking.') ?></p><?php endif; ?>
            </div>
            <div class="parking-space-update">
              <div class="parking-space-update" data-layout-live-heading<?= $editing ? ' hidden' : '' ?>>
                <time data-space-checked datetime="<?= e($checkedAt) ?>"<?= $layout === null ? ' hidden' : '' ?>>
                    <?= te('Checked at {time} MYT', ['time' => $updated]) ?>
                </time>
              </div>
              <?php if ($renderEditor !== null): ?>
                <button class="btn btn-secondary" type="button" data-toggle-layout-editor aria-controls="manage-layout"
                        aria-expanded="<?= $editing ? 'true' : 'false' ?>"
                        data-edit-label="<?= te('Edit layout') ?>" data-map-label="<?= te('Back to bay map') ?>">
                    <?= te($editing ? 'Back to bay map' : 'Edit layout') ?>
                </button>
              <?php endif; ?>
            </div>
        </header>
        <?php if ($renderEditor !== null): ?><div data-layout-live-content<?= $editing ? ' hidden' : '' ?>><?php endif; ?>
        <p data-space-notice class="parking-space-notice" role="status" hidden></p>
        <p data-space-no-layout class="parking-space-notice"<?= !$monitor || $layout !== null ? ' hidden' : '' ?>>
            <?= te('Numbered bays have not been configured for this location.') ?>
        </p>
        <?php if (!$monitor && !$preview): ?>
            <p class="booking-error parking-space-error" id="parking-space-error" role="alert" tabindex="-1"<?= $error === '' ? ' hidden' : '' ?>><?= te($error) ?></p>
            <button class="ghost" type="button" data-space-clear hidden><?= te('Continue without a numbered bay') ?></button>
        <?php endif; ?>
        <div data-space-body<?= $layout === null ? ' hidden' : '' ?>>
            <div class="parking-space-tools" data-space-tools hidden>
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
            <p data-space-no-matches class="parking-space-notice" role="status" hidden><?= te('No bays match these filters.') ?></p>
            <div class="parking-space-selection">
                <div data-space-detail aria-live="polite" hidden></div>
                <?php if (!$monitor && !$preview): ?>
                    <div class="parking-space-select-field">
                        <label for="parking-space-select"><?= te('Parking bay') ?></label>
                        <div class="parking-space-picker">
                            <div class="parking-space-search" data-space-search-field hidden>
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
                                <input type="search" data-space-search aria-label="<?= te('Search parking bays') ?>"
                                    placeholder="<?= te('Search bay (e.g. A05)') ?>" maxlength="120" autocomplete="off" spellcheck="false"
                                    aria-controls="parking-space-select">
                            </div>
                            <select name="space_id" id="parking-space-select" data-select-search="off"
                                aria-describedby="parking-space-select-help parking-space-error"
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
                        </div>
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
                <?php elseif (!$preview): ?>
                    <p class="parking-space-notice"><?= te('Submit parking details to check the selected bay.') ?></p>
                <?php endif; ?>
            </noscript>
        </div>
        <script type="application/json" data-space-initial><?= json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        <?php if ($renderEditor !== null): ?>
          </div>
          <section id="manage-layout" aria-labelledby="bay-editor-title"<?= $editing ? ' data-page-focus' : ' hidden' ?>>
            <?php $renderEditor(); ?>
          </section>
        <?php endif; ?>
    </section>
    <?php
}
