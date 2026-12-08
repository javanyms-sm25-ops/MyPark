<?php
$first = new DateTimeImmutable($calendar['month'] . '-01');
$monthName = $first->format('F Y');
$previousMonth = $first->modify('-1 month')->format('Y-m');
$nextMonth = $first->modify('+1 month')->format('Y-m');
$shortMonthLabels = current_language() === 'en';
$today = new DateTimeImmutable('today');
$selectedDay = is_string($workday) ? ($calendar['days'][$workday] ?? null) : null;
$leadingDays = (int)$first->format('N') - 1;
$trailingDays = (7 - ($leadingDays + count($calendar['days'])) % 7) % 7;
$legend = ['on_time' => 'On time', 'late' => 'Late', 'missing' => 'Absent', 'leave' => 'Approved leave',
    'holiday' => 'Public holiday', 'rest' => 'Rest day', 'scheduled' => 'Work day', 'pending' => 'Pending review'];
$calendarBadge = static fn(string $state): string => in_array($state, ['work', 'scheduled'], true)
    ? '<span class="attendance-badge attendance-scheduled">' . te('Work day') . '</span>'
    : attendance_badge($state);
?>
<div class="attendance-calendar-layout">
  <div class="attendance-calendar-month" id="calendar-month">
    <div class="attendance-calendar-navigation">
      <div class="attendance-calendar-month-switcher">
        <?php if ($previousMonth >= '1900-01'): ?>
          <a class="btn btn-secondary attendance-calendar-previous" data-monthly-link aria-label="<?= te('Previous month') ?>"
             href="<?= e(attendance_report_links($calendarQuery, $page, ['month' => $previousMonth])) ?>#calendar-month">
            <span aria-hidden="true">‹</span><span class="attendance-calendar-nav-label"><?= $shortMonthLabels ? 'Prev' : te('Previous month') ?></span>
          </a>
        <?php endif; ?>
        <h3 id="calendar-month-heading" tabindex="-1"><?= e($monthName) ?></h3>
        <?php if ($nextMonth <= '9998-12'): ?>
          <a class="btn btn-secondary attendance-calendar-next" data-monthly-link aria-label="<?= te('Next month') ?>"
             href="<?= e(attendance_report_links($calendarQuery, $page, ['month' => $nextMonth])) ?>#calendar-month">
            <span class="attendance-calendar-nav-label"><?= $shortMonthLabels ? 'Next' : te('Next month') ?></span><span aria-hidden="true">›</span>
          </a>
        <?php endif; ?>
      </div>
      <a class="btn btn-secondary" data-monthly-link href="<?= e(attendance_report_links($calendarQuery, $page,
        ['month' => $today->format('Y-m'), 'workday' => $today->format('Y-m-d')])) ?>#calendar-day"><?= te('Today') ?></a>
    </div>
    <p class="muted"><?= e($subject) ?> · MYT · <?= te('{region} calendar', ['region' => t($calendar['region'])]) ?></p>
    <?php if (!array_filter(array_column($calendar['days'], 'shifts'))): ?>
      <p class="muted"><?= te('No scheduled shifts for this employee in the selected month and locations.') ?></p>
    <?php endif; ?>
    <?php if (!$calendar['official_holidays_available']): ?>
      <p class="muted"><?= te('Official public holidays are available for 2026 and 2027. This month shows workspace holidays and weekly rest days.') ?></p>
    <?php endif; ?>
    <ul class="attendance-calendar-legend" aria-label="<?= te('Calendar legend') ?>">
      <?php foreach ($legend as $state => $label): ?><li><span class="attendance-calendar-dot calendar-<?= e($state) ?>" aria-hidden="true"></span><?= te($label) ?></li><?php endforeach; ?>
    </ul>
    <div class="attendance-calendar-grid" aria-label="<?= e($monthName) ?>">
      <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
        <span class="attendance-weekday" aria-hidden="true"><?= te($weekday) ?></span>
      <?php endforeach; ?>
      <?php for ($i = 0; $i < $leadingDays; $i++): ?><span class="attendance-calendar-blank" aria-hidden="true"></span><?php endfor; ?>
      <?php foreach ($calendar['days'] as $date => $day):
        $state = $day['state'];
        $style = $state === 'work' ? 'scheduled' : $state;
        $caption = $legend[$style] ?? ATTENDANCE_LABELS[$state];
        $holidayName = $day['holiday'];
        $dayLabel = date('D, j M', strtotime($date)) . ' · ' . t($caption);
        if ($holidayName) $dayLabel .= ($state === 'holiday' ? ' · ' : ' · ' . t('Public holiday') . ' · ') . $holidayName;
      ?>
        <a class="attendance-calendar-day calendar-<?= e($style) ?>" data-monthly-link <?= $date === $workday ? 'aria-current="date"' : '' ?>
           aria-label="<?= e($dayLabel) ?>"<?php if ($holidayName): ?> title="<?= e($dayLabel) ?>"<?php endif; ?>
           href="<?= e(attendance_report_links($calendarQuery, $page, ['workday' => $date])) ?>#calendar-day">
          <strong><?= e((int)substr($date, -2)) ?></strong>
          <span class="attendance-day-name"><?= $state === 'holiday' && $holidayName ? e($holidayName) : te($caption) ?></span>
          <?php if ($state !== 'holiday' && $holidayName): ?>
            <span class="attendance-day-name calendar-holiday"><?= e($holidayName) ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php for ($i = 0; $i < $trailingDays; $i++): ?><span class="attendance-calendar-blank" aria-hidden="true"></span><?php endfor; ?>
    </div>
    <p class="muted"><?= te('Overnight shifts stay on the date they start.') ?></p>
  </div>
  <section class="attendance-calendar-detail" id="calendar-day" aria-labelledby="calendar-day-heading">
    <?php if ($selectedDay): ?>
      <h3 id="calendar-day-heading" tabindex="-1"><?= e(date('l, j F Y', strtotime($workday))) ?></h3>
      <p><?= $calendarBadge($selectedDay['state']) ?><?= $selectedDay['holiday'] !== null ? ' · ' . e($selectedDay['holiday']) : '' ?></p>
      <?php foreach ($selectedDay['shifts'] as $entry): ?>
        <article class="attendance-review">
          <div class="attendance-heading"><strong><?= e($entry['lot_name']) ?></strong><?= $calendarBadge($entry['state']) ?></div>
          <dl class="attendance-facts">
            <div><dt><?= te('Scheduled shift') ?></dt><dd><?= e(attendance_clock($entry['starts_at'])) ?> – <?= e(attendance_clock($entry['ends_at'])) ?></dd></div>
            <div><dt><?= te('Check In') ?></dt><dd><?= e(attendance_clock($entry['in'])) ?> · <?= attendance_badge($entry['in_zone']) ?></dd></div>
            <div><dt><?= te('Check Out') ?></dt><dd><?= e(attendance_clock($entry['out'])) ?> · <?= attendance_badge($entry['out_zone']) ?></dd></div>
            <div><dt><?= te('Working duration') ?></dt><dd><?= e(attendance_duration($entry)) ?></dd></div>
          </dl>
          <?php if ($entry['calendar_photo']): ?>
            <img class="attendance-preview" src="api/attendance-photo.php?shift=<?= $entry['id'] ?>" alt="<?= te('Check-in photo') ?>" loading="lazy">
          <?php endif; ?>
          <a class="btn btn-secondary" href="<?= e(attendance_report_links($calendarQuery, $page,
            ['workday' => $workday, 'shift' => $entry['id']])) ?><?= $actor['role'] === 'staff' ? '#shift-attendance' : '#record' ?>"><?= te('View details and reviews') ?></a>
        </article>
      <?php endforeach; ?>
      <?php if (!$selectedDay['shifts']): ?><p><?= te('No scheduled shift to show for this day.') ?></p><?php endif; ?>
    <?php else: ?>
      <h3 id="calendar-day-heading" tabindex="-1"><?= te('Daily attendance') ?></h3>
      <p><?= te('Choose a date to view its shift times, GPS status, and available evidence.') ?></p>
    <?php endif; ?>
  </section>
</div>

<div class="attendance-month-insights">
  <details class="attendance-month-summary" open>
    <summary>
      <span><?= te('Monthly attendance summary') ?></span>
      <span class="attendance-month-summary__period"><?= e(t($first->format('F')) . $first->format(' Y')) ?></span>
    </summary>
    <?php
    $performance = $calendar['performance'];
    $featuredFields = ['attendance_rate', 'punctuality_rate', 'full'];
    ?>
    <dl class="attendance-month-summary__grid attendance-month-summary__featured">
      <?php foreach ($featuredFields as $key):
          $value = $performance[$key];
      ?>
        <div class="attendance-month-summary__metric" data-metric="<?= e($key) ?>"<?= $key === 'full' ? ' data-attendance-state="' . e($value) . '"' : '' ?>>
          <dt><?= te(ATTENDANCE_PERFORMANCE_FIELDS[$key]) ?></dt>
          <dd>
            <?= e(attendance_report_display($key, $value)) ?>
            <?php if ($key !== 'full' && $value !== null): ?>
              <span class="attendance-month-summary__track" aria-hidden="true">
                <span style="width:<?= e(max(0, min(100, (float)$value))) ?>%"></span>
              </span>
            <?php endif; ?>
          </dd>
        </div>
      <?php endforeach; ?>
    </dl>
    <dl class="attendance-month-summary__grid attendance-month-summary__counts">
      <?php
      $compactLabels = [
          'scheduled_days' => 'Scheduled days',
          'leave_days' => 'Approved leave',
          'hours' => 'Recorded hours',
      ];
      foreach (array_diff_key(ATTENDANCE_PERFORMANCE_FIELDS, array_flip($featuredFields)) as $key => $label):
          $label = $compactLabels[$key] ?? $label;
      ?>
        <div class="attendance-month-summary__metric">
          <dt><?= te($label) ?></dt>
          <dd><?= e(attendance_report_display($key, $performance[$key])) ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
  </details>
  <?php attendance_performance_help(); ?>
</div>
