<?php
$rosterUrl = attendance_roster_url($page, $rosterWeek, $rosterLot);
$weekEnd = date('Y-m-d', strtotime($rosterWeek . ' +6 days'));
$currentWeek = attendance_roster_week($today, $today);
$monthUrl = static fn(string $date): string => attendance_roster_url($page, $rosterWeek, $rosterLot, [
    'roster_view' => 'month', 'roster_month' => substr($date, 0, 7),
]);
$rangeStart = $rosterMonthly ? $rosterMonthStart : $rosterWeek;
$rangeEnd = $rosterMonthly ? $rosterMonthEnd : $weekEnd;
$weekFocus = $rangeStart <= $today && $today <= $rangeEnd ? $today : $rangeStart;
$weeklyViewUrl = $rosterMonthly
    ? attendance_roster_url($page, attendance_roster_week($weekFocus, $today), $rosterLot) : $rosterUrl;
$site = $activeLocations[$rosterLot];
$shiftsByDay = [];
foreach ($rosterShifts as $shift) $shiftsByDay[$shift['shift_date']][] = $shift;
$coverageShifts = array_filter($rosterShifts, static fn($shift) => isset($activeEmployees[$shift['staff_id']])
    && !shift_operational_holiday($rosterHolidays, $shift['starts_at'], $shift['ends_at']) && !attendance_leave($shift));
$approvedLeave = $super ? array_filter(MyParkData::$records['staff_leave_requests'] ?? [], static fn($request) =>
    $request['status'] === 'approved' && $request['start_date'] <= $rangeEnd && $request['end_date'] >= $rangeStart
    && isset($activeEmployees[$request['staff_id']])) : [];
$rosterDays = [];
$daysNeedingStaff = 0;
$periodShiftCount = count(array_filter($coverageShifts, static fn($shift) => $shift['shift_date'] >= $rangeStart && $shift['shift_date'] <= $rangeEnd));
for ($day = $rangeStart; $day <= $rangeEnd; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
    $index = (int)date('N', strtotime($day)) - 1;
    $weekday = ATTENDANCE_PLANNER_DAYS[$index];
    $isSunday = $weekday === 'Sun';
    $holiday = $rosterHolidays[$day] ?? null;
    $shifts = $shiftsByDay[$day] ?? [];
    $leave = [];
    foreach ($approvedLeave as $request) {
        if ($request['start_date'] <= $day && $request['end_date'] >= $day) $leave[$request['staff_id']] = true;
    }
    $periods = [];
    if ($day >= $today && $holiday === null && !$isSunday) {
        $hours = ['Morning' => ['08:00', '12:00'], 'Lunch period' => ['12:00', '13:00']];
        if ($index < 5) $hours['Afternoon'] = ['13:00', '17:00'];
        foreach ($hours as $label => [$from, $to]) {
            $end = strtotime("$day $to");
            if ($end <= $now) continue;
            $start = max($now, strtotime("$day $from"));
            $periods[] = [
                'label' => $label, 'from' => date('H:i', $start), 'to' => $to,
                'staff' => attendance_coverage_minimum($coverageShifts, $start, $end),
            ];
        }
    }
    $needsStaff = in_array(0, array_column($periods, 'staff'), true);
    $daysNeedingStaff += (int)$needsStaff;
    $rosterDays[] = compact('weekday', 'day', 'isSunday', 'holiday', 'shifts', 'leave', 'periods', 'needsStaff');
}
?>
<section class="ops-panel attendance-panel weekly-roster" id="weekly-roster" aria-labelledby="weekly-roster-title" data-table-filter-navigation>
  <div class="attendance-heading">
    <div class="roster-title">
      <h2 id="weekly-roster-title"><?= te($rosterMonthly ? 'Monthly staff roster' : 'Weekly staff roster') ?></h2>
      <p class="muted"><?= e($site['name']) ?></p>
    </div>
    <nav class="roster-view-switch" aria-label="<?= te('Roster view') ?>">
      <a href="<?= e($weeklyViewUrl) ?>#weekly-roster" <?= !$rosterMonthly ? 'aria-current="page"' : '' ?>><?= te('Week') ?></a>
      <a href="<?= e($monthUrl($rosterMonthStart)) ?>#weekly-roster" <?= $rosterMonthly ? 'aria-current="page"' : '' ?>><?= te('Month') ?></a>
    </nav>
    <?php if (!$rosterMonthly && $canSchedule && $weekEnd >= $today): ?>
      <div class="attendance-actions">
        <a class="btn" href="<?= e($rosterUrl . '&assign=1#shift-planner') ?>"><?= te($super ? 'Add shifts' : 'Add shift') ?></a>
        <?php if ($super): ?>
          <form method="post" action="<?= e($rosterUrl) ?>#shift-plan-preview">
            <?= attendance_fields('copy_week') ?>
            <button class="btn btn-secondary"><?= te('Copy last week') ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
  <form method="get" action="<?= e($page) ?>#weekly-roster" class="attendance-controls roster-filters">
    <input type="hidden" name="tab" value="schedule">
    <div class="roster-location-picker monthly-employee-picker" data-roster-location-picker>
      <label for="roster-location"><?= te('Parking location') ?></label>
      <select name="roster_lot" id="roster-location" data-select-search="off">
        <?php foreach ($activeLocations as $lot): ?>
          <option value="<?= e($lot['id']) ?>" data-city="<?= e($lot['city'] ?? '') ?>" data-state="<?= e($lot['state'] ?? '') ?>"
            <?= (int)$lot['id'] === $rosterLot ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="monthly-employee-field table-search-field" hidden>
        <input type="search" id="roster-location-search" data-monthly-search autocomplete="off"
          placeholder="<?= te('Search name, city or state') ?>">
        <button type="button" class="monthly-employee-toggle" aria-label="<?= te('Show parking locations') ?>" tabindex="-1" hidden></button>
      </div>
      <div class="monthly-employee-popup" hidden>
        <ul id="roster-location-options" role="listbox" aria-label="<?= te('Parking location') ?>"></ul>
        <p class="monthly-employee-empty" role="status" hidden><?= te('No matching parking locations.') ?></p>
      </div>
    </div>
    <?php if ($rosterMonthly): ?>
      <input type="hidden" name="roster_view" value="month">
      <label for="roster-month"><?= te('Month') ?>
        <input type="month" id="roster-month" name="roster_month" value="<?= e(substr($rosterMonthStart, 0, 7)) ?>" min="1900-02" max="9998-12" required>
      </label>
      <button class="btn btn-secondary"><?= te('Show month') ?></button>
    <?php else: ?>
    <label for="roster-week"><?= te('Week of') ?>
      <input type="date" id="roster-week" name="roster_week" value="<?= e($rosterWeek) ?>" data-single-date required>
    </label>
    <button class="btn btn-secondary"><?= te('Show week') ?></button>
    <?php endif; ?>
  </form>
  <div class="roster-week-toolbar">
  <p class="roster-week-range">
    <strong><?= e($rosterMonthly
        ? t(date('F', strtotime($rosterMonthStart))) . date(' Y', strtotime($rosterMonthStart))
        : date('j M', strtotime($rosterWeek)) . ' – ' . date('j M Y', strtotime($weekEnd))) ?></strong>
    <small>MYT</small>
  </p>
  <nav aria-label="<?= te($rosterMonthly ? 'Roster month navigation' : 'Roster week navigation') ?>" class="attendance-actions roster-week-nav">
    <?php foreach (($rosterMonthly ? ['Previous month' => '-1 month', 'This month' => null, 'Next month' => '+1 month']
        : ['Previous week' => '-7 days', 'This week' => null, 'Next week' => '+7 days']) as $label => $offset):
        $thisMonth = substr($today, 0, 7) . '-01';
        $targetDate = $offset === null ? ($rosterMonthly ? $thisMonth : $currentWeek) : date('Y-m-d', strtotime("$rangeStart $offset"));
        $periodUrl = $rosterMonthly ? $monthUrl($targetDate) : attendance_roster_url($page, $targetDate, $rosterLot);
    ?>
      <a class="btn btn-secondary" data-table-filter-link <?= $offset === null && $targetDate === $rangeStart ? 'aria-current="date"' : '' ?>
        href="<?= e($periodUrl) ?>#weekly-roster">
        <?php if ($offset !== null): ?><span aria-hidden="true"><?= $offset[0] === '-' ? '←' : '→' ?></span><?php endif; ?>
        <span class="<?= $offset === null ? '' : 'roster-week-nav-label' ?>"><?= te($label) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  </div>
  <p class="table-filter-status muted" data-table-filter-status role="status" hidden><?= te('Refreshing records…') ?></p>
  <div class="roster-guide">
    <div class="roster-week-metrics">
      <span class="roster-week-metric"><?= te($periodShiftCount === 1 ? '1 scheduled shift' : '{count} scheduled shifts', ['count' => $periodShiftCount]) ?></span>
      <?php if ($daysNeedingStaff > 0): ?>
        <span class="roster-week-metric roster-week-metric--gap"><?= te($daysNeedingStaff === 1 ? '1 day needs staff' : '{count} days need staff', ['count' => $daysNeedingStaff]) ?></span>
      <?php endif; ?>
    </div>
    <details>
      <summary><?= te('How coverage is checked') ?></summary>
      <p><?= te('We check Mon–Fri 08:00–17:00 and Sat 08:00–13:00 MYT. A period is covered when at least one employee is scheduled to work throughout. Lunch breaks and approved leave do not count as work time. Sundays and public holidays are excluded.') ?></p>
    </details>
  </div>
  <?php if ($rosterMonthly): ?>
    <?php require __DIR__ . '/attendance-roster-month.php'; ?>
  <?php else: ?>
  <div class="roster-day-grid">
    <?php foreach ($rosterDays as $rosterDay):
        ['weekday' => $weekday, 'day' => $day, 'isSunday' => $isSunday, 'holiday' => $holiday,
            'shifts' => $shifts, 'leave' => $leave,
            'periods' => $periods, 'needsStaff' => $needsStaff] = $rosterDay;
    ?>
      <article id="roster-date-<?= e($day) ?>" class="roster-day<?= $day === $today ? ' roster-day--today' : '' ?><?= $needsStaff ? ' roster-day--gap' : '' ?>" aria-labelledby="roster-day-<?= e($day) ?>">
        <div class="roster-day-heading">
          <h3 id="roster-day-<?= e($day) ?>"><span><?= te($weekday) ?></span><time datetime="<?= e($day) ?>"><?= e(date('j M', strtotime($day))) ?></time></h3>
          <?php if ($day === $today): ?><span class="attendance-badge attendance-scheduled"><?= te('Today') ?></span><?php endif; ?>
        </div>
        <?php if ($holiday !== null): ?>
          <p class="roster-holiday"><?= te('Public holiday') ?> · <?= e($holiday) ?></p>
        <?php else: ?>
          <?php if ($periods): ?>
            <p class="roster-coverage-status<?= $needsStaff ? ' roster-coverage-status--gap' : '' ?>">
              <?= te($needsStaff ? 'Needs staff' : 'Staff scheduled throughout') ?>
            </p>
            <details class="roster-coverage-details">
              <summary><?= te('Coverage details') ?></summary>
              <ul class="roster-coverage">
                <?php foreach ($periods as $period): ?>
                  <li>
                    <span><?= te($period['label']) ?> <small><?= e($period['from'] . ' – ' . $period['to']) ?></small></span>
                    <strong data-coverage="<?= $period['staff'] === 0 ? 'gap' : 'covered' ?>">
                      <?= $period['staff'] === 0 ? te('Needs staff') : te('Staff scheduled throughout') ?>
                    </strong>
                  </li>
                <?php endforeach; ?>
              </ul>
            </details>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($isSunday): ?>
          <p class="roster-coverage-status roster-coverage-status--rest"><?= te('Rest') ?></p>
        <?php endif; ?>
        <?php if (!$shifts && !$isSunday && $holiday === null): ?>
          <p class="muted roster-day-empty"><?= te('No shifts scheduled') ?></p>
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
                <?php elseif ($canSchedule && attendance_roster_editable($shift, $now) && isset($activeEmployees[$shift['staff_id']])): ?>
                  <a href="<?= e(attendance_roster_url($page, $rosterWeek, $rosterLot, ['edit_shift' => $shift['id']])) ?>#roster-edit"><?= te('Edit shift') ?></a>
                <?php else: ?>
                  <a href="<?= e(attendance_roster_url($page, $rosterWeek, $rosterLot, ['shift' => $shift['id']])) ?>#record"
                     aria-haspopup="dialog" data-roster-view-shift><?= te('View shift') ?></a>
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
            aria-label="<?= te('Add a shift on {date}', ['date' => date('D, j M', strtotime($day))]) ?>"><?= te('Add shift') ?> <span aria-hidden="true">+</span></a>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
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
      <?php
        $timeFields = ['start_time' => 'Start time', 'end_time' => 'End time'];
        if ($super) $timeFields += ['break_start' => 'Lunch starts', 'break_end' => 'Lunch ends'];
        foreach ($timeFields as $key => $label):
      ?>
        <label><?= te($label) ?><input type="time" name="<?= e($key) ?>" value="<?= e($editInput[$key]) ?>"
          <?= str_starts_with($key, 'break') ? '' : 'required' ?>></label>
      <?php endforeach; ?>
    </div>
    <?php if ($super): ?>
      <p class="muted"><?= te('Leave both lunch fields empty when there is no scheduled break.') ?></p>
    <?php elseif ($rosterEdit['break_starts_at'] !== null): ?>
      <p class="muted"><?= te('Scheduled lunch break') ?> · <?= e(attendance_break_label($rosterEdit['break_starts_at'],
          $rosterEdit['break_ends_at'], $rosterEdit['starts_at'])) ?></p>
    <?php endif; ?>
    <button class="btn"><?= te('Save changes') ?></button>
  </form>
</section>
<?php endif; ?>
