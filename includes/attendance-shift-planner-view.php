<?php
$plannerInput = ($shiftPlannerInput['action'] ?? '') === 'preview_shifts' ? $shiftPlannerInput : [];
$day = $_GET['new_day'] ?? null;
$singleDay = attendance_date($day) && $day >= max($rosterWeek, $today) && $day <= $weekEnd;
$preset = ATTENDANCE_SHIFT_PRESETS[$singleDay && date('N', strtotime($day)) === '6' ? 'saturday' : 'weekday'];
$firstDay = $singleDay ? $day : max($rosterWeek, $today);
$lastDay = $singleDay ? $day : max($firstDay, $weekEnd);
$presetKey = $plannerInput['preset'] ?? ($singleDay ? 'custom' : 'weekday');
$postText = static fn(string $field, string $default = ''): string =>
    is_string($plannerInput[$field] ?? null) ? $plannerInput[$field] : $default;
$selectedDays = $plannerInput ? (array)($plannerInput['days'] ?? [])
    : ($singleDay ? [date('N', strtotime($day))] : array_map('strval', $preset['days']));
$selectedStaff = (array)($plannerInput['staff_ids'] ?? []);
$open = $plannerInput || $singleDay || ($_GET['assign'] ?? '') === '1';
?>
<details class="ops-panel attendance-panel roster-assign" id="shift-planner" <?= $open ? 'open' : '' ?>>
  <summary><?= te('Add shifts') ?><?php if ($singleDay): ?> · <?= e(date('D, j M', strtotime($day))) ?><?php endif; ?></summary>
  <form method="post" action="<?= e($rosterUrl) ?>#shift-plan-preview" class="attendance-controls" data-shift-planner
    data-date-range data-date-range-max-days="31" data-today="<?= e($today) ?>">
    <?= attendance_fields('preview_shifts') ?>
    <p class="muted"><?= te('Choose the dates and employees first. Preview the shifts before saving.') ?></p>
    <div class="attendance-fields">
      <label><?= te('Parking location') ?>
        <select name="lot_id" required>
          <?php foreach ($activeLocations as $lot): ?>
            <option value="<?= e($lot['id']) ?>" <?= $postText('lot_id', (string)$rosterLot) === (string)$lot['id'] ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label for="shift-date-from"><?= te('Start date') ?><input type="date" id="shift-date-from" data-date-range-start
        name="date_from" min="<?= e($today) ?>" value="<?= e($postText('date_from', $firstDay)) ?>" required></label>
      <label for="shift-date-to"><?= te('End date') ?><input type="date" id="shift-date-to" data-date-range-end
        name="date_to" min="<?= e($today) ?>" value="<?= e($postText('date_to', $lastDay)) ?>" required></label>
    </div>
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
      <ul class="roster-selected" data-shift-selected-names aria-label="<?= te('Selected employees') ?>" hidden></ul>
      <div class="shift-planner-staff-list">
        <?php foreach ($activeEmployees as $account): ?>
          <label data-shift-employee data-employee-name="<?= e($account['name']) ?>">
            <input type="checkbox" name="staff_ids[]" value="<?= e($account['id']) ?>"
              <?= in_array((string)$account['id'], $selectedStaff, true) ? 'checked' : '' ?>>
            <span><?= e($account['name']) ?> <small><?= e(attendance_staff_id($account['id'])) ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
      <p data-shift-search-empty hidden><?= te('No employees match your search.') ?></p>
    </fieldset>
    <p class="roster-hours-summary" data-shift-hours-summary data-lunch="<?= te('Lunch break') ?>">
      <?= te($singleDay ? $preset['label'] : ATTENDANCE_SHIFT_PRESETS['weekday']['label']) ?> · MYT
    </p>
    <details class="roster-hours" data-shift-hours>
      <summary><?= te('Edit hours and lunch') ?></summary>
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
      <fieldset class="shift-planner-days">
        <legend><?= te('Working days') ?></legend>
        <div class="attendance-actions">
          <?php foreach (ATTENDANCE_PLANNER_DAYS as $index => $weekday): ?>
            <label><input type="checkbox" name="days[]" value="<?= $index + 1 ?>" data-day-label="<?= te($weekday) ?>"
              <?= in_array((string)($index + 1), $selectedDays, true) ? 'checked' : '' ?>><?= te($weekday) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="attendance-fields">
        <?php foreach (['start_time' => 'Start time', 'end_time' => 'End time', 'break_start' => 'Lunch starts', 'break_end' => 'Lunch ends'] as $key => $label): ?>
          <label><?= te($label) ?><input type="time" name="<?= e($key) ?>" value="<?= e($postText($key, $preset[$key])) ?>"
            <?= str_starts_with($key, 'break') ? 'aria-describedby="shift-break-help"' : 'required' ?>></label>
        <?php endforeach; ?>
      </div>
      <p id="shift-break-help" class="muted"><?= te('Leave both lunch fields empty when there is no scheduled break.') ?></p>
      <p class="attendance-workflow-feedback" data-shift-duration hidden
        data-hours="<?= te('{hours} h {minutes} min scheduled excluding lunch') ?>"
        data-overnight="<?= te('Ends the next day') ?>"></p>
    </details>
    <div class="attendance-actions">
      <button class="btn"><?= te('Preview shifts') ?></button>
      <a class="btn btn-secondary" href="<?= e($rosterUrl) ?>#weekly-roster"><?= te('Back to roster') ?></a>
    </div>
  </form>
</details>

<?php if ($shiftPlan !== null) require __DIR__ . '/attendance-shift-preview-view.php'; ?>
