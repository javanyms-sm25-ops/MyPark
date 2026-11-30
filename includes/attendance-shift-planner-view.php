<?php
$plannerInput = ($_POST['action'] ?? '') === 'preview_shifts' ? $_POST : ($shiftPlannerRetry ?? []);
$presetKey = $plannerInput['preset'] ?? 'weekday';
$preset = ATTENDANCE_SHIFT_PRESETS['weekday'];
$firstDay = date('Y-m-d', strtotime($today . ' 08:00') > $now ? $now : strtotime($today . ' +1 day'));
$postText = static fn(string $field, string $default = ''): string =>
    is_string($plannerInput[$field] ?? null) ? $plannerInput[$field] : $default;
$selectedDays = $plannerInput ? (array)($plannerInput['days'] ?? []) : array_map('strval', $preset['days']);
$selectedStaff = is_array($plannerInput['staff_ids'] ?? null) ? $plannerInput['staff_ids'] : [];
$readyEntries = $shiftPlan === null ? [] : array_filter($shiftPlan['entries'], static fn($entry) => $entry['conflict'] === '');
$conflicts = $shiftPlan === null ? [] : array_filter($shiftPlan['entries'], static fn($entry) => $entry['conflict'] !== '');
?>
<section class="ops-panel attendance-panel" aria-labelledby="shift-planner-title">
  <div class="attendance-heading">
    <h2 id="shift-planner-title"><?= te('Schedule employee shifts') ?></h2>
    <div class="attendance-actions">
      <a class="btn btn-secondary" href="<?= e($page) ?>?tab=calendar"><?= te('Monthly Attendance') ?></a>
      <a class="btn btn-secondary" href="<?= e($page) ?>?tab=holidays"><?= te('Public holidays') ?></a>
    </div>
  </div>
  <p><?= te('Use the reference hours or adjust them for your location. All times are in MYT.') ?></p>
  <form method="post" action="<?= e($page) ?>?tab=schedule#shift-plan-preview" class="attendance-controls" data-shift-planner data-date-range data-date-range-max-days="31"
    data-now="<?= e($now) ?>" data-today="<?= e($today) ?>">
    <?= attendance_fields('preview_shifts') ?>
    <div class="attendance-fields">
      <label><?= te('Parking location') ?>
        <select name="lot_id" required>
          <option value=""><?= te('Choose a parking location') ?></option>
          <?php foreach ($activeLocations as $lot): ?>
            <option value="<?= e($lot['id']) ?>" <?= $postText('lot_id') === (string)$lot['id'] ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label data-shift-template hidden><?= te('Shift template') ?>
        <select name="preset">
          <?php foreach (ATTENDANCE_SHIFT_PRESETS as $key => $item): ?>
            <option value="<?= e($key) ?>" <?= $presetKey === $key ? 'selected' : '' ?>
              data-start="<?= e($item['start_time']) ?>" data-end="<?= e($item['end_time']) ?>"
              data-break-start="<?= e($item['break_start']) ?>" data-break-end="<?= e($item['break_end']) ?>"
              data-days="<?= e(implode(',', $item['days'])) ?>"><?= te($item['label']) ?></option>
          <?php endforeach; ?>
          <option value="custom" <?= $presetKey === 'custom' ? 'selected' : '' ?>><?= te('Custom shift') ?></option>
        </select>
      </label>
      <label for="shift-date-from"><?= te('Start date') ?><input type="date" id="shift-date-from" data-date-range-start name="date_from" min="<?= e($today) ?>" value="<?= e($postText('date_from', $firstDay)) ?>" required></label>
      <label for="shift-date-to"><?= te('End date') ?><input type="date" id="shift-date-to" data-date-range-end name="date_to" min="<?= e($today) ?>" value="<?= e($postText('date_to', date('Y-m-d', strtotime($firstDay . ' +6 days')))) ?>" required></label>
    </div>
    <fieldset class="shift-planner-days">
      <legend><?= te('Working days') ?></legend>
      <div class="attendance-actions">
        <?php foreach (ATTENDANCE_PLANNER_DAYS as $index => $day): ?>
          <label><input type="checkbox" name="days[]" value="<?= $index + 1 ?>"
            <?= in_array((string)($index + 1), $selectedDays, true) ? 'checked' : '' ?>><?= te($day) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="attendance-fields">
      <?php foreach (['start_time' => 'Start time', 'end_time' => 'End time', 'break_start' => 'Lunch starts', 'break_end' => 'Lunch ends'] as $key => $label): ?>
        <label><?= te($label) ?><input type="time" name="<?= e($key) ?>" value="<?= e($postText($key, $preset[$key])) ?>"
          <?= str_starts_with($key, 'break') ? 'aria-describedby="shift-break-help"' : 'required' ?>></label>
      <?php endforeach; ?>
    </div>
    <p id="shift-break-help"><?= te('Leave both lunch fields empty when there is no scheduled break. For lunch coverage, use a separate batch with a different break time.') ?></p>
    <p class="attendance-workflow-feedback" data-shift-duration hidden
      data-hours="<?= te('{hours} h {minutes} min scheduled excluding lunch') ?>"
      data-overnight="<?= te('Ends the next day') ?>"></p>
    <fieldset class="shift-planner-employees">
      <legend><?= te('Employees') ?></legend>
      <div class="attendance-fields">
        <label><?= te('Search employees') ?><input type="search" data-shift-employee-search autocomplete="off"></label>
        <div class="attendance-actions shift-planner-selection">
          <button class="btn btn-secondary" type="button" data-select-visible><?= te('Select shown') ?></button>
          <button class="btn btn-secondary" type="button" data-clear-staff><?= te('Clear selection') ?></button>
        </div>
      </div>
      <p data-shift-selected role="status" data-label="<?= te('{count} selected') ?>"></p>
      <div class="shift-planner-staff-list" data-shift-staff-list>
        <?php foreach ($activeEmployees as $account): ?>
          <label data-shift-employee>
            <input type="checkbox" name="staff_ids[]" value="<?= e($account['id']) ?>"
              <?= in_array((string)$account['id'], $selectedStaff, true) ? 'checked' : '' ?>>
            <span><?= e($account['name']) ?> <small><?= e(attendance_staff_id($account['id'])) ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
      <p data-shift-search-empty hidden><?= te('No employees match your search.') ?></p>
    </fieldset>
    <button class="btn"><?= te('Preview shifts') ?></button>
  </form>
</section>

<?php if ($shiftPlan !== null): ?>
  <section class="ops-panel attendance-panel shift-plan-preview" id="shift-plan-preview" aria-labelledby="shift-plan-title">
    <h2 id="shift-plan-title" tabindex="-1"><?= te('Employee shift preview') ?></h2>
    <?php
      $example = $shiftPlan['entries'][0];
      $breakSeconds = $example['break_starts_at'] === null ? 0 : $example['break_ends_at'] - $example['break_starts_at'];
      $netMinutes = intdiv($example['ends_at'] - $example['starts_at'] - $breakSeconds, 60);
    ?>
    <dl class="attendance-facts">
      <div><dt><?= te('Parking location') ?></dt><dd><?= e($shiftPlan['lot_name']) ?></dd></div>
      <div><dt><?= te('Scheduled shift') ?></dt><dd><?= e(date('H:i', $example['starts_at']) . ' – ' . date('H:i', $example['ends_at'])) ?> MYT
        <?php if (date('Y-m-d', $example['starts_at']) !== date('Y-m-d', $example['ends_at'])): ?> · <?= te('Ends the next day') ?><?php endif; ?></dd></div>
      <div><dt><?= te('Lunch break') ?></dt><dd><?= $example['break_starts_at'] === null ? te('No scheduled break') : e(attendance_break_label($example['break_starts_at'], $example['break_ends_at'], $example['starts_at'])) ?></dd></div>
    </dl>
    <p><?= te('{hours} h {minutes} min scheduled excluding lunch', ['hours' => intdiv($netMinutes, 60), 'minutes' => $netMinutes % 60]) ?></p>
    <p><?= te('{ready} ready · {conflicts} with conflicts', ['ready' => count($readyEntries), 'conflicts' => count($conflicts)]) ?></p>
    <?php if ($conflicts): ?><p class="attendance-notice"><?= te('Conflicts will be skipped. Existing shifts and approved leave are kept.') ?></p><?php endif; ?>
    <?php foreach (['Conflicts to review' => $conflicts, 'Shifts ready to save' => $readyEntries] as $label => $entries): ?>
      <?php if (!$entries) continue; ?>
      <details <?= $label === 'Conflicts to review' || !$conflicts ? 'open' : '' ?>>
        <summary><?= te($label) ?> (<?= count($entries) ?>)</summary>
        <div class="attendance-table">
          <table>
            <thead><tr><th scope="col"><?= te('Employee') ?></th><th scope="col"><?= te('Date') ?></th><th scope="col"><?= te('Status') ?></th></tr></thead>
            <tbody>
              <?php foreach ($entries as $entry): ?>
                <tr><th scope="row"><?= e($entry['staff_name'] . ' · ' . attendance_staff_id($entry['staff_id'])) ?></th>
                  <td><?= e(date('D, j M Y', $entry['starts_at'])) ?></td><td><?= te($entry['conflict'] ?: 'Ready to save') ?>
                    <?php if ($entry['holiday'] !== null): ?> · <?= e($entry['holiday']) ?><?php endif; ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>
    <?php endforeach; ?>
    <?php if ($readyEntries): ?>
      <p class="attendance-notice" role="status" data-stale-preview hidden><?= te('Preview your shifts again before saving.') ?></p>
      <form method="post" action="<?= e($page) ?>?tab=schedule" class="attendance-controls" data-confirm-shifts>
        <?= attendance_fields('confirm_shifts') ?>
        <input type="hidden" name="preview_token" value="<?= e($shiftPreviewToken) ?>">
        <button class="btn"><?= te('Save {count} shifts', ['count' => count($readyEntries)]) ?></button>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>

