<?php
$draftLayout = $lot['parking_layout_draft'] ?? null;
$retry = $isPost && in_array($action, ['save_layout_draft', 'publish_layout'], true) && $formSection === 'manage-layout';
$publishedPoints = (object)array_column($layout['bays'] ?? [], 'polygon', 'id');
$editorData = [
    'capacity' => $site['capacity'],
    'oku' => (int)($lot['oku_capacity'] ?? 0),
    'zone' => parking_lot_zone($lot),
    'types' => array_map('t', PARKING_BAY_TYPES),
    'limit' => PARKING_MAX_SPACES,
    'photoLimit' => PARKING_LOCATION_PHOTO_LIMIT,
    'pngLimit' => PARKING_LAYOUT_PNG_LIMIT,
    'photoMaxPixels' => PARKING_LOCATION_PHOTO_MAX_PIXELS,
    'revision' => $layoutRevision,
    'published' => ['csv' => parking_monitor_layout_csv($layout), 'points' => $publishedPoints,
        'background' => parking_layout_public_background($lot),
        'uploadedBackground' => isset($lot['parking_layout']['background']['key'])],
    'draft' => $draftLayout === null ? null : [
        'csv' => $draftLayout['csv'], 'points' => json_decode($draftLayout['points']),
        'background' => parking_layout_public_background($lot, true),
        'uploadedBackground' => isset($draftLayout['background']['key']),
        'revision' => $draftLayout['base_revision'],
    ],
    'retry' => $retry ? ['csv' => $csv, 'points' => $points === null ? $publishedPoints : json_decode($points),
        'frame' => json_decode($_POST['layout_background'] ?? 'null'), 'revision' => (int)($_POST['revision'] ?? 0)] : null,
    'status' => array_map('t', ['draft' => 'Draft', 'published' => 'Published', 'new' => 'New layout']),
];
$icons = [
    'add' => 'M12 8v8m-4-4h8M6 3h12a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z',
    'generate' => 'M4 4h16v16H4zM4 12h16M12 4v16',
    'upload' => 'M4 4h16v16H4zM4 17l5-5 4 4 2-2 5 5M8 8h.01',
    'duplicate' => 'M9 5V3h12v12h-2M3 9h12v12H3z',
    'delete' => 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7',
    'undo' => 'M8 4 3 9l5 5M3 9h11a6 6 0 0 1 0 12',
    'redo' => 'm16 4 5 5-5 5m5-5H10a6 6 0 0 0 0 12',
    'reset' => 'M5 11a7 7 0 1 1 1.5 5M5 5v6h6',
    'save' => 'M5 3h11l5 5v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM7 3v6h9V3M7 21v-8h10v8',
    'preview' => 'M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12zM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
];
$layoutIcon = static function (string $key, int $size = 19) use ($icons): void { ?>
  <svg width="<?= $size ?>" height="<?= $size ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
       stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($icons[$key]) ?>"/></svg>
<?php };
?>
  <?php if ($error !== '' && $formSection === 'manage-layout'): ?><p class="error" role="alert"><?= te($error) ?></p><?php endif; ?>
  <noscript><p class="hint"><?= te('Enable JavaScript to manage these records.') ?></p></noscript>
  <form method="post" action="<?= e($manageAction) ?>#manage-layout" enctype="multipart/form-data" data-layout-form novalidate>
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="lot_id" value="<?= e($lotId) ?>">
    <input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
    <input type="hidden" name="draft_version" value="<?= e($retry ? ($_POST['draft_version'] ?? '') : ($draftLayout['version'] ?? '')) ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= PARKING_LAYOUT_PNG_LIMIT ?>">
    <input type="hidden" name="layout_csv">
    <input type="hidden" name="layout_points">
    <input type="hidden" name="layout_background" disabled>
    <input type="file" name="layout_photo" accept="image/jpeg,image/png,image/webp,.png" hidden>
    <div class="bay-editor" data-layout-editor hidden>
      <script type="application/json" data-layout-data><?= json_encode($editorData, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      <header class="bay-editor-heading">
        <div><h3 id="bay-editor-title"><?= te('Parking layout editor') ?></h3>
          <p><?= e($site['name']) ?> · <?= te('{count} spaces', ['count' => $site['capacity'] ?? 0]) ?></p>
        </div>
        <span class="bay-editor-badge" data-layout-status></span>
      </header>
      <div class="bay-editor-toolbar" role="group" aria-label="<?= te('Layout tools') ?>">
        <?php foreach (['add' => 'Add bay', 'generate' => 'Auto generate', 'upload' => 'Upload photo',
            'duplicate' => 'Duplicate', 'delete' => 'Delete', 'undo' => 'Undo', 'redo' => 'Redo'] as $tool => $label): ?>
          <button type="button" class="btn btn-secondary" data-layout-command="<?= $tool ?>">
            <?php $layoutIcon($tool); ?>
            <?= te($label) ?>
          </button>
        <?php endforeach; ?>
      </div>
      <p class="error" data-layout-photo-error role="alert" hidden></p>
      <div class="bay-editor-workspace">
        <section class="bay-editor-board" aria-labelledby="bay-canvas-title" data-layout-board>
          <h4 id="bay-canvas-title" class="validation-sr-only"><?= te('Parking layout canvas') ?></h4>
          <div class="bay-editor-viewport" data-layout-viewport>
            <svg class="bay-editor-canvas" viewBox="0 0 1000 1000" preserveAspectRatio="none" tabindex="0"
                 aria-labelledby="bay-canvas-title" aria-describedby="bay-canvas-help" data-layout-canvas>
              <defs><pattern id="bay-editor-grid" width="20" height="20" patternUnits="userSpaceOnUse">
                <path d="M20 0H0v20" fill="none"/>
              </pattern></defs>
              <rect width="1000" height="1000" class="bay-editor-floor"/>
              <image data-layout-photo width="1000" height="1000" preserveAspectRatio="none" hidden/>
              <rect width="1000" height="1000" fill="url(#bay-editor-grid)" data-layout-grid/>
              <g data-layout-bays></g><g data-layout-overlay></g>
            </svg>
          </div>
          <div class="bay-editor-view-tools">
            <div class="bay-editor-zoom-tools" role="group" aria-label="<?= te('Map controls') ?>">
              <div class="bay-editor-zoom-stepper">
                <button type="button" class="btn btn-secondary" data-layout-command="zoom-out" aria-label="<?= te('Zoom out') ?>">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                </button>
                <output data-layout-zoom></output>
                <button type="button" class="btn btn-secondary" data-layout-command="zoom-in" aria-label="<?= te('Zoom in') ?>">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>
                </button>
              </div>
              <span class="bay-editor-view-divider" aria-hidden="true"></span>
              <button type="button" class="btn btn-secondary" data-layout-command="fit">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6m0-6-6 6M10 20H4v-6m0 6 6-6"/></svg>
                <span><?= te('Fit') ?></span>
              </button>
              <button type="button" class="btn btn-secondary" data-layout-command="fullscreen" aria-pressed="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m8 0h3a2 2 0 0 0 2-2v-3"/></svg>
                <span><?= te('Fullscreen') ?></span>
              </button>
            </div>
          </div>
          <p class="hint" id="bay-canvas-help"><?= te('Drag bays to move them. Drag across empty space or hold Shift and click to select multiple bays.') ?></p>
          <p class="hint" data-layout-message role="status"></p>
        </section>
        <aside class="bay-editor-settings" aria-label="<?= te('Bay settings') ?>">
          <h4><?= te('Bay settings') ?></h4>
          <div class="bay-editor-bay-picker" data-compact-selects>
            <label for="layout-bay-picker" class="validation-sr-only"><?= te('Parking bay') ?></label>
            <select id="layout-bay-picker" data-layout-select></select>
          </div>
          <fieldset data-layout-properties hidden>
            <label><?= te('Bay number') ?><input data-bay-field="id" maxlength="16"></label>
            <label><?= te('Row name') ?><input data-bay-field="row" maxlength="24"></label>
            <label><?= te('Parking type') ?><select data-bay-field="type">
              <?php foreach (PARKING_BAY_TYPES as $type => $label): ?><option value="<?= e($type) ?>"><?= te($label) ?></option><?php endforeach; ?>
            </select></label>
            <div class="bay-editor-paired">
              <?php foreach (['width' => 'Width', 'depth' => 'Height', 'x' => 'Position X', 'y' => 'Position Y'] as $field => $label): ?>
                <label><?= te($label) ?><input type="number" step="1" data-bay-field="<?= $field ?>"></label>
              <?php endforeach; ?>
              <label><?= te('Rotation (°)') ?>
                <span class="bay-editor-rotation-input">
                  <input type="number" step="1" data-bay-field="rotation">
                  <span aria-hidden="true">°</span>
                </span>
              </label>
            </div>
            <div class="bay-editor-settings-actions">
              <button type="button" class="btn btn-secondary" data-layout-command="trace"><?= te('Trace bay corners') ?></button>
              <button type="button" class="btn btn-secondary" data-layout-command="cancel-trace" hidden><?= te('Cancel tracing') ?></button>
              <button type="button" class="btn btn-secondary" data-layout-command="reset-corners" hidden><?= te('Use bay shape') ?></button>
            </div>
          </fieldset>
          <details data-layout-photo-settings hidden>
            <summary><?= te('Background photo') ?></summary>
            <label class="bay-editor-check"><input type="checkbox" data-layout-show-photo> <?= te('Show photo guide') ?></label>
            <label class="bay-editor-check"><input type="checkbox" data-layout-lock-photo checked> <?= te('Lock photo') ?></label>
            <label><?= te('Photo opacity') ?><input type="range" min="0" max="100" data-photo-field="opacity"></label>
            <label><?= te('Photo scale') ?><input type="range" min="25" max="200" data-photo-field="scale"></label>
            <button type="button" class="btn btn-secondary" data-layout-command="remove-photo"><?= te('Remove photo') ?></button>
          </details>
          <section class="bay-editor-summary">
            <h4><?= te('Layout summary') ?></h4>
            <dl>
              <?php foreach (PARKING_BAY_TYPES + ['total' => 'Total'] as $type => $label): ?>
                <div><dt><span class="bay-editor-swatch" data-type="<?= e($type) ?>"></span><?= te($label) ?></dt>
                  <dd data-layout-count="<?= e($type) ?>"></dd></div>
              <?php endforeach; ?>
            </dl>
          </section>
        </aside>
      </div>
      <section class="bay-editor-validation" tabindex="-1" data-layout-validation hidden>
        <h4><?= te('Check the layout before publishing') ?></h4><ul></ul>
      </section>
    </div>
    <div class="bay-editor-footer" data-layout-footer hidden>
      <div class="bay-editor-footer-tools">
        <button type="button" class="btn btn-secondary" data-layout-command="reset">
          <?php $layoutIcon('reset', 16); ?><?= te('Reset changes') ?>
        </button>
        <button type="submit" name="action" value="save_layout_draft" class="btn btn-secondary">
          <?php $layoutIcon('save', 16); ?><?= te('Save draft') ?>
        </button>
        <button type="button" class="btn btn-secondary" data-layout-command="preview">
          <?php $layoutIcon('preview', 16); ?><?= te('Preview as driver') ?>
        </button>
      </div>
      <button type="submit" name="action" value="publish_layout" class="btn"><?= te('Publish layout') ?></button>
    </div>
  </form>
  <dialog class="bay-editor-dialog" data-layout-generate aria-labelledby="bay-generate-title">
    <form method="dialog" data-generate-form>
      <h3 id="bay-generate-title"><?= te('Auto generate bays') ?></h3>
      <p><?= te('Generate a new grid for this location. You can undo this and edit bays individually.') ?></p>
      <div class="bay-editor-paired">
        <?php foreach ([
          'rows' => ['Number of rows', 1, PARKING_MAX_SPACES], 'columns' => ['Bays per row', 1, PARKING_MAX_SPACES],
          'start' => ['Starting bay number', 0, 999999], 'oku' => ['Number of OKU bays', 0, PARKING_MAX_SPACES],
          'width' => ['Bay width', 1, 1000], 'depth' => ['Bay height', 1, 1000],
          'gapX' => ['Horizontal spacing', 0, 1000], 'gapY' => ['Vertical spacing', 0, 1000],
        ] as $field => [$label, $min, $max]): ?>
          <label><?= te($label) ?><input type="number" name="<?= e($field) ?>" min="<?= $min ?>" max="<?= $max ?>" required></label>
        <?php endforeach; ?>
        <label><?= te('Bay numbering prefix') ?><input name="prefix" maxlength="10" pattern="[A-Za-z0-9\-]*"></label>
        <label><?= te('Parking type') ?><select name="type">
          <?php foreach (PARKING_BAY_TYPES as $type => $label): ?><option value="<?= e($type) ?>"><?= te($label) ?></option><?php endforeach; ?>
        </select></label>
      </div>
      <p class="error" data-generate-error role="alert" hidden></p>
      <div class="bay-editor-footer"><button type="button" class="btn btn-secondary" data-layout-close><?= te('Cancel') ?></button>
        <button class="btn"><?= te('Generate bays') ?></button></div>
    </form>
  </dialog>
  <dialog class="bay-editor-dialog bay-editor-driver" data-layout-driver aria-labelledby="bay-driver-title">
    <header class="bay-editor-heading"><div><h3 id="bay-driver-title"><?= te('Driver preview') ?></h3>
      <p><?= te('Preview only. Availability shown here is for illustration.') ?></p></div>
      <form method="dialog"><button class="btn btn-secondary" autofocus><?= te('Close') ?></button></form>
    </header>
    <?php parking_space_view_render(['id' => $lotId], [], canChooseOku: true, preview: true); ?>
  </dialog>
  <?php if ($layout !== null): ?>
    <details class="bay-editor-remove">
      <summary><?= te('Remove bay numbering') ?></summary>
      <form method="post" action="<?= e($manageAction) ?>#manage-layout" class="parking-monitor-remove">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="clear_layout">
        <input type="hidden" name="lot_id" value="<?= e($lotId) ?>"><input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
        <label class="parking-monitor-check"><input type="checkbox" name="confirm" value="1" required>
          <?= te('Remove bay numbering and return to capacity-only booking.') ?></label>
        <button class="btn ghost"><?= te('Remove bay layout') ?></button>
      </form>
    </details>
  <?php endif; ?>
