<?php $monthOffset = (int)date('N', strtotime($rosterMonthStart)) - 1; ?>
<div class="roster-month-grid">
  <?php foreach (ATTENDANCE_PLANNER_DAYS as $weekday): ?>
    <span class="roster-month-weekday" aria-hidden="true"><?= te($weekday) ?></span>
  <?php endforeach; ?>
  <?php for ($i = 0; $i < $monthOffset; $i++): ?>
    <span class="roster-month-spacer" aria-hidden="true"></span>
  <?php endfor; ?>
  <?php foreach ($rosterDays as $item):
      $date = $item['day'];
      $dateWeek = attendance_roster_week($date, $today);
      $shiftCount = count($item['shifts']);
      $shiftLabel = t(match ($shiftCount) { 0 => 'No shifts scheduled', 1 => '1 scheduled shift', default => '{count} scheduled shifts' }, ['count' => $shiftCount]);
      $status = $item['holiday'] !== null ? $item['holiday'] : ($item['isSunday'] ? t('Rest') : ($item['needsStaff'] ? t('Needs staff') : ''));
  ?>
    <a class="roster-month-day<?= $item['needsStaff'] ? ' roster-month-day--gap' : '' ?>"
      href="<?= e(attendance_roster_url($page, $dateWeek, $rosterLot)) ?>#roster-date-<?= e($date) ?>"
      <?= $date === $today ? 'aria-current="date"' : '' ?>
      aria-label="<?= e(implode(' · ', array_filter([t($item['weekday']) . ' ' . date('j M Y', strtotime($date)), $shiftLabel, $status]))) ?>">
      <time datetime="<?= e($date) ?>"><?= e(date('j', strtotime($date))) ?></time>
      <span class="roster-month-day-shifts<?= $shiftCount ? '' : ' is-empty' ?>"><?= $shiftCount ? e($shiftCount) : '—' ?></span>
      <?php if ($status !== ''): ?><span class="roster-month-day-status"><?= e($status) ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>
<p class="roster-month-legend">
  <span><strong class="roster-month-day-shifts" aria-hidden="true">#</strong> <?= te('Scheduled shifts') ?></span>
  <span><span class="roster-month-key" aria-hidden="true"></span><?= te('Needs staff') ?></span>
</p>
