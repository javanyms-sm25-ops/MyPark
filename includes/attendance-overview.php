<?php
$leaveAction = attendance_report_links($tabFilters, $page, ['tab' => 'overview']) . '#attendance-leave-preview';
$filterValues = $filters;
if (!$overviewDateSelected) $filterValues['from'] = $filterValues['to'] = '';
$icons = [
    'leave_requests' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M10 3h4a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1h-4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM9 11h6m-6 4h6',
    'search' => 'M16 16l4 4M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0z',
    'location' => 'M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
    'reset' => 'M4 11a8 8 0 1 1 2 6M4 5v6h6',
    'checked_in' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-4M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm4-4a4 4 0 0 1 0 8',
    'late' => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM12 6v6l4 2',
    'leave' => 'M5 19c0-8 5-12 15-15 0 9-3 14-10 14M4 21l9-9',
    'attendance_rate' => 'M3 21h18M6 17v-5m6 5V8m6 9V4',
    'schedule' => 'M4 6h16v14H4zM4 10h16M8 3v5m8-5v5m-7 7h6m-3-3v6',
    'records' => 'M7 4h10v3H7zM7 6H4v15h16V6h-3m-9 8 3 3 5-6',
];
$icon = static function (string $key) use ($icons): void { ?>
  <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($icons[$key]) ?>"/></svg>
<?php };
$breakdown = ['on_time' => ['On-time check-ins', 0], 'late' => ['Late check-ins', 0],
    'missing' => ['Absent', 0], 'leave' => ['On approved leave', 0], 'other' => ['Awaiting check-in or review', 0]];
foreach (attendance_employee_days($todayReport['rows'] ?? []) as $days) {
    $day = attendance_report_day($days[$today] ?? []);
    if (in_array($day['state'], ['rest', 'holiday'], true)) continue;
    $key = isset($breakdown[$day['state']]) ? $day['state'] : 'other';
    $breakdown[$key][1]++;
}
$total = array_sum(array_column($breakdown, 1));
$periods = ['Today' => ['', ''], 'This month' => [date('Y-m-01', $now), $today],
    'Last month' => [date('Y-m-01', strtotime('first day of last month', $now)), date('Y-m-t', strtotime('first day of last month', $now))]];
$days = array_slice($trendReport['daily'] ?? [], -14, null, true);
$points = $runs = $run = [];
foreach ($days as $date => $counts) {
    $rate = attendance_report_rate($counts['present'], $counts['present'] + $counts['absent']);
    $x = 100 * (count($points) + .5) / count($days);
    $points[$date] = $rate;
    if ($rate === null) {
        if ($run) $runs[] = $run;
        $run = [];
    } else {
        $run[] = sprintf('%.3F,%.3F', $x, 100 - $rate);
    }
}
if ($run) $runs[] = $run;
?>
<div class="attendance-dashboard" id="attendance-report">
  <section class="ops-panel attendance-panel attendance-overview" aria-labelledby="report-heading">
    <div class="attendance-heading"><div>
      <h2 id="report-heading"><?= te('Attendance Overview') ?></h2>
      <?php if ($report): ?>
      <p class="muted"><?= e(date('j M Y', strtotime($filters['from']))) ?><?= $filters['from'] === $filters['to'] ? '' : e(' – ' . date('j M Y', strtotime($filters['to']))) ?> · MYT</p>
      <?php endif; ?>
    </div></div>
    <form action="<?= e($page) ?>#attendance-report" method="get" class="attendance-controls attendance-dashboard-filters" data-date-range data-date-range-require-both data-table-search-navigation>
      <input type="hidden" name="tab" value="overview">
      <div class="attendance-filter-toolbar">
        <div class="attendance-overview-date-row">
          <div class="attendance-period-switch" role="group" aria-label="<?= te('Quick date ranges') ?>">
            <?php foreach ($periods as $label => [$periodFrom, $periodTo]): ?>
              <a class="btn btn-secondary" <?= [$filterValues['from'], $filterValues['to']] === [$periodFrom, $periodTo] ? 'aria-current="true"' : '' ?>
                 href="<?= e(attendance_report_links($tabFilters, $page, ['tab' => 'overview', 'from' => $periodFrom, 'to' => $periodTo])) ?>#attendance-report"><?= te($label) ?></a>
            <?php endforeach; ?>
          </div>
          <div class="attendance-custom-period">
            <label for="attendance-report-from"><?= te('Start Date') ?><input id="attendance-report-from" type="date" name="from" value="<?= e($filterValues['from']) ?>" data-date-range-start></label>
            <label for="attendance-report-to"><?= te('End Date') ?><input id="attendance-report-to" type="date" name="to" value="<?= e($filterValues['to']) ?>" data-date-range-end></label>
          </div>
        </div>
        <div class="attendance-overview-location">
          <label><?= te('Parking location') ?>
            <span class="attendance-overview-location-field">
              <?php $icon('location'); ?>
              <select name="location" data-select-search="off">
                <option value=""><?= te('All permitted locations') ?></option>
                <?php foreach ($locations as $site): ?>
                  <option value="<?= e($site['id']) ?>" <?= (string)$site['id'] === $filterValues['location'] ? 'selected' : '' ?>><?= e($site['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </span>
          </label>
          <button type="submit" class="btn" data-date-range-submit="visible"><?= te('Apply filters') ?></button>
        </div>
      </div>
      <details class="attendance-overview-more" <?= array_intersect_key(array_filter($filterValues), array_flip(['search', 'employee', 'status'])) ? 'open' : '' ?>>
        <summary><?= te('More filters') ?></summary>
        <div class="attendance-fields" data-compact-selects>
          <label><?= te('Search by name or staff ID') ?>
            <span class="table-search-field">
              <?php $icon('search'); ?>
              <input type="search" name="search" maxlength="80" placeholder="<?= te('Search by name or staff ID') ?>…" value="<?= e($filterValues['search']) ?>">
            </span>
          </label>
          <?php attendance_select('employee', 'Employee', attendance_staff_options($staff), $filterValues['employee'], 'All permitted employees');
          $statusLabels = array_map('t', array_intersect_key(ATTENDANCE_LABELS, array_fill_keys(ATTENDANCE_REPORT_STATUSES, true)));
          attendance_select('status', 'Attendance status', $statusLabels, $filterValues['status'], 'All statuses'); ?>
        </div>
        <a class="attendance-overview-clear" href="<?= e($page) ?>?tab=overview#attendance-report"><?php $icon('reset'); ?><?= te('Clear filters') ?></a>
      </details>
    </form>
    <?php if ($report): ?>
      <?php attendance_report_summary_tiles($report['summary'], true, $icon); ?>
      <?php if (!$report['rows']): ?><p class="attendance-empty"><?= te('No attendance records match these filters.') ?></p><?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="ops-panel attendance-panel attendance-quick" aria-labelledby="attendance-quick-heading">
    <h2 id="attendance-quick-heading"><?= te('Quick actions') ?></h2>
    <div class="attendance-quick-links">
      <?php if ($canSchedule): ?><a class="btn btn-secondary" href="<?= e($page) ?>?tab=schedule&amp;assign=1#shift-planner"><?php $icon('schedule'); ?><?= te('Add shift') ?></a><?php endif; ?>
      <a class="btn btn-secondary" href="<?= e(attendance_report_links($tabFilters, $page, ['tab' => 'records'])) ?>#attendance-report"><?php $icon('records'); ?><?= te('Attendance Records') ?></a>
      <a class="btn btn-secondary" href="admin/attendance.php"><?php $icon('leave'); ?><?= te('Leave requests') ?></a>
    </div>
  </section>

  <section class="ops-panel attendance-panel attendance-dashboard-trend" aria-labelledby="attendance-trend-heading">
    <div class="attendance-heading">
      <h2 id="attendance-trend-heading"><?= te('Attendance trend') ?></h2>
      <?php if ($trendReport): ?>
      <p class="muted"><?= e(date('j M', strtotime($trendReport['filters']['from']))) ?> – <?= e(date('j M Y', strtotime($trendReport['filters']['to']))) ?></p>
      <?php endif; ?>
    </div>
    <?php if ($points): ?>
      <p class="muted"><?= te('Latest 14 scheduled dates in the current selection. A dash means no completed, settled days.') ?></p>
      <div class="attendance-chart-scroll" role="region" tabindex="0" aria-labelledby="attendance-trend-heading">
        <div class="attendance-chart-inner" style="--point-count:<?= count($points) ?>">
          <div class="attendance-trend-axis" aria-hidden="true"><span>100%</span><span>50%</span><span>0%</span></div>
          <div class="attendance-trend-graph">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
              <defs><linearGradient id="attendance-trend-area" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".23"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>
              <?php foreach ($runs as $segment):
                  $firstX = explode(',', $segment[0])[0];
                  $lastX = explode(',', $segment[count($segment) - 1])[0];
              ?>
                <polygon points="<?= e($firstX . ',100 ' . implode(' ', $segment) . ' ' . $lastX . ',100') ?>" fill="url(#attendance-trend-area)"/>
                <polyline points="<?= e(implode(' ', $segment)) ?>" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/>
              <?php endforeach; ?>
            </svg>
            <ul class="attendance-trend-points">
              <?php foreach ($points as $date => $rate):
                  $rateLabel = attendance_report_display('attendance_rate', $rate);
                  $dayLabel = date('j M', strtotime($date));
              ?>
                <li>
                  <button type="button" aria-label="<?= e($dayLabel . ' · ' . $rateLabel) ?>" style="--rate:<?= e($rate ?? 0) ?>%" <?= $rate === null ? 'data-no-rate' : '' ?>>
                    <span class="attendance-trend-dot" aria-hidden="true"><?= $rate === null ? '–' : '' ?></span>
                    <span class="attendance-dashboard-tooltip" aria-hidden="true"><?= e($dayLabel . ' · ' . $rateLabel) ?></span>
                  </button>
                  <time datetime="<?= e($date) ?>"><?= e($dayLabel) ?></time>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    <?php else: ?><p class="attendance-empty"><?= te('No attendance records match these filters.') ?></p><?php endif; ?>
  </section>

  <section class="ops-panel attendance-panel attendance-today" aria-labelledby="attendance-today-heading">
    <h2 id="attendance-today-heading"><?= te('Today’s attendance') ?></h2>
    <?php if ($todayReport !== null): ?>
    <div class="attendance-today-breakdown">
      <div class="attendance-donut">
        <svg viewBox="0 0 100 100" aria-hidden="true">
          <circle class="attendance-donut-track" cx="50" cy="50" r="42" />
          <?php $offset = 0; foreach ($breakdown as $key => [, $count]):
              if (!$count) continue;
              $share = 100 * $count / $total;
          ?>
            <circle class="attendance-donut-segment" data-state="<?= e($key) ?>" cx="50" cy="50" r="42" pathLength="100"
              stroke-dasharray="<?= sprintf('%.4F %.4F', $share, 100 - $share) ?>" stroke-dashoffset="<?= sprintf('%.4F', -$offset) ?>" />
          <?php $offset += $share; endforeach; ?>
        </svg>
        <div><strong><?= $total ?></strong><span><?= te('Employees') ?></span></div>
      </div>
      <ul class="attendance-donut-legend">
        <?php foreach ($breakdown as $key => [$label, $count]): ?>
          <li><button type="button" data-state="<?= e($key) ?>">
            <span><?= te($label) ?></span>
            <strong><?= $count ?> <small>(<?= e(number_format(attendance_report_rate($count, $total) ?? 0, 1)) ?>%)</small></strong>
          </button></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php else: ?><p class="attendance-empty"><?= te('No attendance records match these filters.') ?></p><?php endif; ?>
  </section>

  <section class="ops-panel attendance-panel attendance-leave-preview" id="attendance-leave-preview" aria-labelledby="leave-preview-heading" data-leave-review-panel>
    <div class="attendance-heading">
      <div class="attendance-section-title"><h2 id="leave-preview-heading"><?= te('Pending leave requests') ?></h2><span class="attendance-badge attendance-pending"><?= te('{count} pending', ['count' => count($pendingLeave)]) ?></span></div>
      <a class="btn btn-secondary attendance-leave-all-link" href="admin/attendance.php">
        <?php $icon('leave_requests'); ?><?= te('View all leave requests') ?>
      </a>
    </div>
    <?php if (!$pendingLeave): ?><p class="muted"><?= te('No pending leave requests') ?></p>
    <?php else: ?>
      <div class="ops-table-scroll attendance-dashboard-leave-table" role="region" tabindex="0" aria-labelledby="leave-preview-heading">
        <table class="ops-table">
          <thead><tr><th scope="col"><?= te('Employee') ?></th><th scope="col"><?= te('Leave period') ?></th><th scope="col"><?= te('Status') ?></th><th scope="col"><?= te('Actions') ?></th></tr></thead>
          <tbody>
          <?php foreach (array_slice($pendingLeave, 0, 3) as $leave):
              preg_match('/[\p{L}\p{N}]/u', $leave['staff_name'], $initial);
              $dates = array_unique([$leave['start_date'], $leave['end_date']]);
          ?>
            <tr data-leave-review-item>
              <th scope="row"><div class="attendance-leave-identity">
                <span class="attendance-leave-avatar" aria-hidden="true"><?= e(mb_strtoupper($initial[0] ?? '—', 'UTF-8')) ?></span>
                <div><strong class="attendance-name"><?= e($leave['staff_name']) ?></strong><small><?= e(attendance_staff_id($leave['staff_id'])) ?></small></div>
              </div></th>
              <td><?php foreach ($dates as $index => $date): ?><?= $index ? ' – ' : '' ?><time data-leave-date datetime="<?= e($date) ?>"><?= e(date('j M Y', strtotime($date))) ?></time><?php endforeach; ?></td>
              <td><span class="attendance-badge attendance-pending"><?= te('Pending') ?></span></td>
              <td>
                <div class="attendance-leave-inline">
                  <details><summary class="btn btn-secondary" aria-label="<?= e(t('Review') . ' · ' . $leave['staff_name']) ?>"><?= te('Review') ?></summary>
                    <p><?= e($leave['reason'] !== '' ? $leave['reason'] : '—') ?></p>
                    <?php if (!empty($leave['evidence'])): ?><p><?= staff_leave_evidence_link($leave) ?></p><?php endif; ?>
                  </details>
                  <?php require __DIR__ . '/attendance-leave-actions.php'; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
