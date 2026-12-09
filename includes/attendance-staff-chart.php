<?php
$series = [
    'on_time' => 'On time',
    'late' => 'Late',
    'missing' => 'Missing check-in',
    'review' => 'Needs review',
    'scheduled' => 'Awaiting check-in',
    'excused' => 'Leave or holiday',
];
$employeesByShift = [];
foreach ($report['rows'] as $shift) {
    $staffId = (int)$shift['staff_id'];
    $seriesKey = match ($shift['state']) {
        'pending', 'clarification', 'unverified' => 'review',
        'leave', 'holiday' => 'excused',
        default => $shift['state'],
    };
    $employeesByShift[$staffId][$seriesKey] = ($employeesByShift[$staffId][$seriesKey] ?? 0) + 1;
}
$chartEmployees = [];
$chartScale = 1;
foreach ($employeesByShift as $staffId => $counts) {
    $total = array_sum($counts);
    $chartEmployees[] = ['id' => $staffId, 'name' => $staff[$staffId]['name'] ?? attendance_staff_id($staffId),
        'counts' => $counts, 'total' => $total];
    $chartScale = max($chartScale, $total);
}
usort($chartEmployees, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);
$chartPage = ajax_table_page($chartEmployees, $_GET['staff_chart_page'] ?? 1, 10);
$chartQuery = ['tab' => 'records'] + $filters + $legacyTableFilters;
if (($_GET['records_period'] ?? '') === 'custom') $chartQuery['records_period'] = 'custom';
$chartUrl = static fn(array $changes, string $section = 'staff-attendance-chart'): string =>
    attendance_report_links($chartQuery, $page, $changes) . '#' . $section;
?>
<section class="ops-panel attendance-panel attendance-staff-chart" id="staff-attendance-chart" aria-labelledby="staff-attendance-chart-title">
  <div class="attendance-heading">
    <div>
      <h2 id="staff-attendance-chart-title"><?= te('Attendance by staff member') ?></h2>
      <p class="muted"><?= te('Shift counts for the selected filters.') ?></p>
    </div>
    <?php if ($filters['employee'] !== ''): ?>
      <a class="btn btn-secondary" href="<?= e($chartUrl(['employee' => ''])) ?>"><?= te('Clear employee filter') ?></a>
    <?php elseif ($chartEmployees): ?>
      <span class="ops-count"><?= te(count($chartEmployees) === 1 ? '{count} staff member' : '{count} staff members',
          ['count' => count($chartEmployees)]) ?></span>
    <?php endif; ?>
  </div>
  <?php if (!$chartEmployees): ?>
    <p class="attendance-empty"><?= te('No staff shifts match these filters. Try a wider date range or clear a filter.') ?></p>
  <?php else: ?>
    <div class="staff-chart-scale" aria-hidden="true">
      <div><span>0</span><span><?= te($chartScale === 1 ? '{count} shift' : '{count} shifts', ['count' => $chartScale]) ?></span></div>
    </div>
    <ul class="staff-chart-rows">
      <?php foreach ($chartPage['rows'] as $employee): ?>
        <li class="staff-chart-row">
          <div class="staff-chart-person">
            <strong><?= e($employee['name']) ?></strong>
            <small><?= e(attendance_staff_id($employee['id'])) ?></small>
          </div>
          <span class="staff-chart-total"><?= te($employee['total'] === 1 ? '{count} shift' : '{count} shifts', ['count' => $employee['total']]) ?></span>
          <div class="staff-chart-plot">
            <div class="staff-chart-track">
              <?php $offset = 0; foreach ($series as $key => $label):
                  $count = $employee['counts'][$key] ?? 0;
                  if (!$count) continue;
                  $width = $count / $chartScale * 100;
                  $midpoint = $offset + $width / 2;
                  $offset += $width;
                  $labelText = t($label) . ' · ' . t($count === 1 ? '{count} shift' : '{count} shifts', ['count' => $count]);
              ?>
                <div class="staff-chart-segment" style="--segment-width:<?= e(round($width, 4)) ?>%;--segment-midpoint:<?= e(round($midpoint, 4)) ?>%">
                  <button type="button" data-series="<?= e($key) ?>" aria-label="<?= e($employee['name'] . ' · ' . $labelText) ?>"></button>
                  <span class="staff-chart-tooltip" aria-hidden="true"><?= e($labelText) ?> · <?= e(number_format(100 * $count / $employee['total'], 1)) ?>%</span>
                </div>
              <?php endforeach; ?>
            </div>
            <ul class="staff-chart-counts" aria-label="<?= te('Attendance status') ?>">
              <?php foreach ($series as $key => $label): ?>
                <?php if ($count = $employee['counts'][$key] ?? 0): ?>
                  <li><span class="staff-chart-dot" data-series="<?= e($key) ?>" aria-hidden="true"></span><strong><?= e($count) ?></strong> <?= te($label) ?></li>
                <?php endif; ?>
              <?php endforeach; ?>
            </ul>
          </div>
          <a class="btn btn-secondary staff-chart-records" href="<?= e($chartUrl(['employee' => $employee['id']], 'report-rows')) ?>"
             aria-label="<?= te('View shifts for {name}', ['name' => $employee['name']]) ?>"><?= te('View shifts') ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($chartPage['pages'] > 1): ?>
      <nav class="staff-chart-pages" aria-label="<?= te('Staff chart pages') ?>">
        <span class="muted"><?= te('Showing {first}–{last} of {total} staff members', [
            'first' => $chartPage['first'], 'last' => $chartPage['last'], 'total' => $chartPage['total'],
        ]) ?></span>
        <div class="attendance-actions">
          <?php if ($chartPage['page'] > 1): ?>
            <a class="btn btn-secondary" href="<?= e($chartUrl(['staff_chart_page' => $chartPage['page'] - 1])) ?>"><?= te('Back') ?></a>
          <?php endif; ?>
          <?php if ($chartPage['page'] < $chartPage['pages']): ?>
            <a class="btn btn-secondary" href="<?= e($chartUrl(['staff_chart_page' => $chartPage['page'] + 1])) ?>"><?= te('Next') ?></a>
          <?php endif; ?>
        </div>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
