<?php
$rosterUrl = attendance_roster_url($page, $rosterWeek, $rosterLot);
$weekEnd = date('Y-m-d', strtotime($rosterWeek . ' +6 days'));
$currentWeek = attendance_roster_week($today, $today);
$site = $activeLocations[$rosterLot];
$shiftsByDay = [];
foreach ($rosterShifts as $shift) $shiftsByDay[$shift['shift_date']][] = $shift;
$approvedLeave = array_filter(MyParkData::$records['staff_leave_requests'] ?? [], static fn($request) =>
    $request['status'] === 'approved' && $request['start_date'] <= $weekEnd && $request['end_date'] >= $rosterWeek
    && isset($activeEmployees[$request['staff_id']]));
?>
<section class="ops-panel attendance-panel weekly-roster" id="weekly-roster" aria-labelledby="weekly-roster-title">
  <div class="attendance-heading">
    <div>
      <h2 id="weekly-roster-title"><?= te('Weekly staff roster') ?></h2>
      <p class="muted"><?= e($site['name']) ?> · <?= e(date('j M', strtotime($rosterWeek)) . ' – ' . date('j M Y', strtotime($weekEnd))) ?> · MYT</p>
    </div>
    <?php if ($canSchedule && $weekEnd >= $today): ?>
      <div class="attendance-actions">
        <a class="btn" href="<?= e($rosterUrl . '&assign=1#shift-planner') ?>"><?= te('Add shifts') ?></a>
        <form method="post" action="<?= e($rosterUrl) ?>#shift-plan-preview">
          <?= attendance_fields('copy_week') ?>
          <button class="btn btn-secondary"><?= te('Copy last week') ?></button>
        </form>
      </div>
    <?php endif; ?>
  </div>
  <form method="get" action="<?= e($page) ?>#weekly-roster" class="attendance-controls roster-filters">
    <input type="hidden" name="tab" value="schedule">
    <label><?= te('Parking location') ?>
      <select name="roster_lot">
        <?php foreach ($activeLocations as $lot): ?>
          <option value="<?= e($lot['id']) ?>" <?= (int)$lot['id'] === $rosterLot ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= te('Week of') ?><input type="date" name="roster_week" value="<?= e($rosterWeek) ?>" required></label>
    <button class="btn btn-secondary"><?= te('Show week') ?></button>
  </form>
  <nav aria-label="<?= te('Roster week navigation') ?>" class="attendance-actions roster-week-nav">
    <?php foreach (['Previous week' => '-7 days', 'This week' => null, 'Next week' => '+7 days'] as $label => $offset):
        $week = $offset === null ? $currentWeek : date('Y-m-d', strtotime("$rosterWeek $offset"));
    ?>
      <a class="btn btn-secondary" <?= $offset === null && $rosterWeek === $currentWeek ? 'aria-current="date"' : '' ?>
        href="<?= e(attendance_roster_url($page, $week, $rosterLot)) ?>#weekly-roster"><?= te($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <p class="muted"><?= te('Approved leave is shown across all locations.') ?></p>
  <div class="roster-day-grid">
    <?php foreach (ATTENDANCE_PLANNER_DAYS as $index => $weekday):
        $day = date('Y-m-d', strtotime($rosterWeek . " +$index days"));
        $holiday = $rosterHolidays[$day] ?? null;
        $shifts = $shiftsByDay[$day] ?? [];
        $leave = [];
        foreach ($approvedLeave as $request) {
            if ($request['start_date'] <= $day && $request['end_date'] >= $day) $leave[$request['staff_id']] = true;
        }
        $scheduled = 0;
        foreach ($shifts as $shift) {
            if (!shift_operational_holiday($rosterHolidays, $shift['starts_at'], $shift['ends_at']) && !attendance_leave($shift)) $scheduled++;
        }
    ?>
      <article class="roster-day<?= $day === $today ? ' roster-day--today' : '' ?>" aria-labelledby="roster-day-<?= e($day) ?>">
        <div class="roster-day-heading">
          <h3 id="roster-day-<?= e($day) ?>"><?= te($weekday) ?> <time datetime="<?= e($day) ?>"><?= e(date('j M', strtotime($day))) ?></time></h3>
          <span class="muted"><?= te($scheduled === 1 ? '1 scheduled' : '{count} scheduled', ['count' => $scheduled]) ?></span>
        </div>
        <?php if ($holiday !== null): ?>
          <p class="roster-holiday"><?= te('Public holiday') ?> · <?= e($holiday) ?></p>
        <?php elseif (!$shifts): ?>
          <p class="muted"><?= te('No shifts scheduled') ?></p>
        <?php endif; ?>
        <?php if ($shifts): ?>
          <ul class="roster-shifts">
            <?php foreach ($shifts as $shift):
                $shiftHoliday = shift_operational_holiday($rosterHolidays, $shift['starts_at'], $shift['ends_at']);
                $onLeave = attendance_leave($shift);
            ?>
              <li>
                <strong><?= e($employees[$shift['staff_id']]['name'] ?? attendance_staff_id($shift['staff_id'])) ?></strong>
                <small><?= e(attendance_roster_hours($shift)) ?></small>
                <?php if ($shift['break_starts_at'] !== null): ?>
                  <small><?= te('Lunch break') ?> · <?= e(date('H:i', $shift['break_starts_at']) . '–' . date('H:i', $shift['break_ends_at'])) ?></small>
                <?php endif; ?>
                <?php if ($shiftHoliday !== null || $onLeave): ?>
                  <small><?= $shiftHoliday !== null ? te('Public holiday') . ' · ' . e($shiftHoliday) : te('Approved leave') ?></small>
                <?php elseif (attendance_roster_editable($shift, $now) && isset($activeEmployees[$shift['staff_id']])): ?>
                  <a href="<?= e(attendance_roster_url($page, $rosterWeek, $rosterLot, ['edit_shift' => $shift['id']])) ?>#roster-edit"><?= te('Edit shift') ?></a>
                <?php else: ?>
                  <a href="<?= e($page) ?>?tab=records&amp;shift=<?= e($shift['id']) ?>#record"><?= te('View shift') ?></a>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($leave): ?>
          <details class="roster-leave">
            <summary><?= te('Approved leave') ?> (<?= count($leave) ?>)</summary>
            <ul><?php foreach (array_intersect_key($activeEmployees, $leave) as $employee): ?>
              <li><?= e($employee['name']) ?></li>
            <?php endforeach; ?></ul>
          </details>
        <?php endif; ?>
        <?php if ($canSchedule && $day >= $today && $holiday === null): ?>
          <a class="roster-day-add" href="<?= e(attendance_roster_url($page, $rosterWeek, $rosterLot, ['new_day' => $day])) ?>#shift-planner"
            aria-label="<?= te('Add staff on {date}', ['date' => date('D, j M', strtotime($day))]) ?>"><?= te('Add staff') ?> <span aria-hidden="true">+</span></a>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($rosterEdit !== null && attendance_roster_editable($rosterEdit, $now)): ?>
<?php
  $editInput = attendance_roster_time_fields($rosterEdit);
  $editing = ($_POST['action'] ?? '') === 'edit_roster_shift' && $error !== 'This shift changed. Open it again before editing.';
  if ($editing) $editInput = array_intersect_key($_POST, $editInput) + $editInput;
  $editLot = $editing ? ($_POST['lot_id'] ?? '') : $rosterEdit['lot_id'];
?>
<section class="ops-panel attendance-panel roster-edit" id="roster-edit" aria-labelledby="roster-edit-title">
  <div class="attendance-heading">
    <div>
      <h2 id="roster-edit-title"><?= te('Edit shift') ?></h2>
      <p><?= e(($employees[$rosterEdit['staff_id']]['name'] ?? attendance_staff_id($rosterEdit['staff_id'])) . ' · ' .
          date('D, j M Y', strtotime($rosterEdit['shift_date']))) ?> · MYT</p>
    </div>
    <a class="btn btn-secondary" href="<?= e($rosterUrl) ?>#weekly-roster"><?= te('Cancel') ?></a>
  </div>
  <?php if (($_POST['action'] ?? '') === 'edit_roster_shift' && $error): ?><p class="attendance-notice" role="alert"><?= te($error) ?></p><?php endif; ?>
  <form method="post" action="<?= e(attendance_roster_url($page, $rosterWeek, $rosterLot, ['edit_shift' => $rosterEdit['id']])) ?>#roster-edit" class="attendance-controls">
    <?= attendance_fields('edit_roster_shift', $rosterEdit['id']) ?>
    <input type="hidden" name="shift_version" value="<?= e(attendance_shift_version($rosterEdit)) ?>">
    <label><?= te('Parking location') ?>
      <select name="lot_id" required>
        <?php foreach ($activeLocations as $lot): ?>
          <option value="<?= e($lot['id']) ?>" <?= (string)$lot['id'] === (string)$editLot ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="attendance-fields">
      <?php foreach (['start_time' => 'Start time', 'end_time' => 'End time', 'break_start' => 'Lunch starts', 'break_end' => 'Lunch ends'] as $key => $label): ?>
        <label><?= te($label) ?><input type="time" name="<?= e($key) ?>" value="<?= e($editInput[$key]) ?>"
          <?= str_starts_with($key, 'break') ? '' : 'required' ?>></label>
      <?php endforeach; ?>
    </div>
    <p class="muted"><?= te('Leave both lunch fields empty when there is no scheduled break.') ?></p>
    <button class="btn"><?= te('Save changes') ?></button>
  </form>
</section>
<?php endif; ?>
