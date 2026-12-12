<?php if ($tab === 'records'): ?>
  <?php
  $periods = [
      'today' => ['Today', '', ''],
      'week' => ['This week', date('Y-m-d', strtotime('monday this week', $now)), date('Y-m-d', strtotime('sunday this week', $now))],
      'month' => ['This month', date('Y-m-01', $now), date('Y-m-t', $now)],
      'last-month' => ['Last month', date('Y-m-d', strtotime('first day of last month', $now)), date('Y-m-d', strtotime('last day of last month', $now))],
  ];
  $dateRange = [$tabFilters['from'] ?? '', $tabFilters['to'] ?? ''];
  $period = 'custom';
  if (($_GET['records_period'] ?? '') !== 'custom') {
      foreach ($periods as $key => [, $start, $end]) {
          if ($dateRange === [$start, $end] || ($key === 'today' && $dateRange === [$today, $today])) {
              $period = $key;
              break;
          }
      }
  }
  $periods['custom'] = ['Custom', $filters['from'], $filters['to']];
  $statusLabels = array_map('t', array_intersect_key(ATTENDANCE_LABELS, array_fill_keys(ATTENDANCE_REPORT_STATUSES, true)));
  $legacyTableFilters = array_intersect_key(ajax_table_query(), array_flip(['attendance-shifts_q', 'attendance-shifts_filter']));
  ?>
  <section class="ops-panel attendance-panel" id="attendance-report" aria-labelledby="report-heading">
    <div class="attendance-heading attendance-record-heading">
      <h2 id="report-heading"><?= te('Attendance Records') ?></h2>
      <?php if ($report): ?><p class="attendance-record-period muted">
        <time datetime="<?= e($filters['from']) ?>"><?= e(date('j M Y', strtotime($filters['from']))) ?></time>
        <?php if ($filters['to'] !== $filters['from']): ?>– <time datetime="<?= e($filters['to']) ?>"><?= e(date('j M Y', strtotime($filters['to']))) ?></time><?php endif; ?>
        <span>MYT</span>
      </p><?php endif; ?>
    </div>
    <nav class="attendance-record-presets" aria-label="<?= te('Quick date ranges') ?>" data-record-periods>
      <?php foreach ($periods as $key => [$label, $start, $end]): ?>
        <a class="btn btn-secondary" data-record-period="<?= e($key) ?>" <?= $period === $key ? 'aria-current="true"' : '' ?>
           href="<?= e(attendance_report_links($tabFilters, $page, ['tab'=>'records','from'=>$start,'to'=>$end,'records_period'=>$key === 'custom' ? $key : ''] + $legacyTableFilters)) ?>#attendance-report"><?= te($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <form method="get" action="<?= e($page) ?>#attendance-report" class="attendance-controls attendance-record-toolbar" data-record-filters data-table-search-navigation
      <?= $period === 'custom' ? 'data-date-range data-date-range-require-both data-date-range-max-days="366"' : '' ?>>
      <input type="hidden" name="tab" value="records">
      <?php if ($period === 'custom'): ?>
        <input type="hidden" name="records_period" value="custom">
        <div class="attendance-record-dates">
          <label for="records-from"><?= te('Start Date') ?><input type="date" name="from" id="records-from" value="<?= e($filters['from']) ?>" data-date-range-start></label>
          <label for="records-to"><?= te('End Date') ?><input type="date" name="to" id="records-to" value="<?= e($filters['to']) ?>" data-date-range-end></label>
        </div>
      <?php else: ?>
        <input type="hidden" name="from" value="<?= e($periods[$period][1]) ?>">
        <input type="hidden" name="to" value="<?= e($periods[$period][2]) ?>">
      <?php endif; ?>
      <div class="attendance-record-fields">
        <label><?= te('Employee') ?>
          <span class="table-search-field"><input type="search" name="search" maxlength="80" placeholder="<?= te('Search by name or staff ID') ?>" value="<?= e($filters['search']) ?>"></span>
        </label>
        <label><?= te('Parking location') ?>
          <select name="location" data-select-search="off" data-record-auto>
            <option value=""><?= te('All permitted locations') ?></option>
            <?php foreach ($locations as $id => $lot): ?>
              <option value="<?= e($id) ?>" <?= (string)$id === $filters['location'] ? 'selected' : '' ?>><?= e($lot['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label><?= te('Attendance status') ?>
          <select name="status" data-select-search="off" data-record-auto>
            <?php foreach (['' => t('All statuses')] + $statusLabels as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $value === $filters['status'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="btn" data-date-range-submit="visible"><?= te('Apply filters') ?></button>
      </div>
      <div class="attendance-record-options">
        <details <?= $filters['employee'] !== '' || array_filter($legacyTableFilters) ? 'open' : '' ?>>
          <summary><?= te('More filters') ?></summary>
          <?php attendance_select('employee', 'Employee', attendance_staff_options($staff), $filters['employee'], 'All permitted employees'); ?>
          <?php foreach ($legacyTableFilters + ['attendance-shifts_q' => ''] as $name => $value): ?>
            <label><?= te($name === 'attendance-shifts_q' ? 'Search shift details' : 'Shift table status') ?>
              <?php if ($name === 'attendance-shifts_q'): ?>
                <input type="text" name="<?= e($name) ?>" value="<?= e($value) ?>" maxlength="150">
              <?php else: ?>
                <select name="<?= e($name) ?>">
                  <?php foreach (['' => t('All statuses')] + $statusLabels as $status => $statusLabel): ?>
                    <option value="<?= e($status) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($statusLabel) ?></option>
                  <?php endforeach; ?>
                </select>
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
        </details>
        <a href="<?= e($page) ?>?tab=records#attendance-report"><?= te('Clear filters') ?></a>
      </div>
    </form>
  </section>
<?php endif; ?>

<?php if ($tab === 'exceptions'): ?>
  <?php
    $filterValues = $filters;
    if (($tabFilters['from'] ?? '') === '' && ($tabFilters['to'] ?? '') === '') {
        $filterValues['from'] = $filterValues['to'] = '';
    }
  ?>
  <section class="ops-panel attendance-panel" id="attendance-report" aria-labelledby="report-heading">
    <div class="attendance-heading">
      <div><h2 id="report-heading"><?= te('Attendance Exceptions') ?></h2>
        <?php if ($report): ?><p class="muted">
          <time datetime="<?= e($filters['from']) ?>"><?= e(date('j M Y', strtotime($filters['from']))) ?></time>
          <?php if ($filters['from'] !== $filters['to']): ?>
            – <time datetime="<?= e($filters['to']) ?>"><?= e(date('j M Y', strtotime($filters['to']))) ?></time>
          <?php endif; ?>
        </p><?php endif; ?>
      </div>
    </div>
    <form method="get" action="<?= e($page) ?>#attendance-report" class="attendance-controls" data-date-range data-date-range-require-both data-table-search-navigation>
      <input type="hidden" name="tab" value="exceptions">
      <div class="attendance-fields">
        <?php attendance_report_filter_fields($filterValues, $staff, $locations, true, true); ?>
      </div>
      <div class="attendance-actions">
        <button type="submit" class="btn" data-date-range-submit="visible"><?= te('Apply filters') ?></button>
        <a class="btn btn-secondary" data-table-filter-link href="<?= e(attendance_report_links([], $page, ['tab' => $tab])) ?>#attendance-report"><?= te('Clear filters') ?></a>
        <a class="attendance-quick-date" data-table-filter-link href="<?= e(attendance_report_links($filters, $page,
          ['tab' => $tab, 'from' => date('Y-m-01', $now), 'to' => $today])) ?>#attendance-report"><?= te('This month so far') ?></a>
        <a class="attendance-quick-date" data-table-filter-link href="<?= e(attendance_report_links($filters, $page,
          ['tab' => $tab, 'from' => date('Y-m-d', strtotime('first day of last month', $now)),
           'to' => date('Y-m-d', strtotime('last day of last month', $now))])) ?>#attendance-report"><?= te('Last month') ?></a>
      </div>
      <p class="table-filter-status muted" data-table-filter-status role="status" hidden><?= te('Refreshing records…') ?></p>
      <small><?= te('Leave both dates blank to view today’s report.') ?></small>
    </form>
  </section>
<?php endif; ?>

<?php if ($tab === 'overview'): ?>
  <?php require __DIR__ . '/attendance-overview.php'; ?>
  <?php if ($report && $report['rows']) require __DIR__ . '/attendance-trends.php'; ?>
<?php endif; ?>

<?php if ($tab === 'calendar') require __DIR__ . '/attendance-monthly-panel.php'; ?>

<?php if ($tab === 'reports'): ?>
  <?php
    $reportDescriptions = [
        'daily' => 'Shows shifts on the selected date.',
        'weekly' => 'Covers Monday to Sunday of the week containing the start date.',
        'monthly' => 'Covers the entire calendar month containing the start date.',
        'individual' => 'Select an employee to review their shifts and attendance for the chosen dates.',
        'full' => 'Full attendance eligibility is assessed once the reporting period and its shifts end.',
        'exceptions' => 'Focuses on late arrivals, missing attendance, and records that need review.',
        'location' => 'Groups shift totals and attendance by parking location.',
        'custom' => 'Choose a start and end date. The range can cover up to 366 days.',
    ];
    $statusOptions = array_map('t', array_intersect_key(ATTENDANCE_LABELS, array_fill_keys(ATTENDANCE_REPORT_STATUSES, true)));
    $moreActive = $reportType === 'exceptions' || $filters['search'] !== ''
        || $filters['location'] !== '' || $filters['status'] !== '';
    $reportAnchor = $filters['from'];
    if ($report && in_array($reportType, ['daily', 'weekly', 'monthly'], true) && !empty($_GET['from'])) {
        // Preserve the selected day when switching from a weekly or monthly report back to daily.
        $reportAnchor = $_GET['from'];
    }
    if ($report) {
        $displayDate = static function (string $value): string {
            $date = new DateTimeImmutable($value);
            return $date->format('j') . ' ' . t($date->format('M')) . ' ' . $date->format('Y');
        };
        $reportDates = $displayDate($filters['from']);
        if ($filters['from'] !== $filters['to']) $reportDates .= ' – ' . $displayDate($filters['to']);
    }
  ?>
  <section class="ops-panel attendance-panel" id="report-config" aria-labelledby="report-config-title">
    <form class="attendance-controls attendance-report-builder" method="get" action="<?= e($page) ?>#report-preview"
      data-report-builder data-table-search-navigation
      data-date-range data-date-range-require-both data-date-range-allow-clear data-date-range-max-days="366"
      data-date-range-limit-message="<?= e('Choose a reporting period of up to 366 calendar days.') ?>"
      data-employee-required="<?= te('Choose an employee available in your attendance scope.') ?>">
      <input type="hidden" name="tab" value="reports">
      <div class="attendance-heading">
        <div>
          <h2 id="report-config-title"><?= te('Reports & Export') ?></h2>
          <p><?= te('Choose a report, review the results, and download a copy.') ?></p>
          <p class="muted" data-report-status role="status">
            <?= $report ? e($reportDates) . ' · MYT' : '' ?>
          </p>
        </div>
      </div>
      <div class="attendance-report-dates">
        <?php attendance_select('report_type', 'Report type', array_map('t', [
          'daily' => 'Daily attendance', 'weekly' => 'Weekly attendance', 'monthly' => 'Monthly summary',
          'individual' => 'Individual employee', 'full' => 'Full attendance', 'exceptions' => 'Late arrivals and exceptions',
          'location' => 'By parking location', 'custom' => 'Custom date range',
        ]), $reportType); ?>
        <?php attendance_select('format', 'File format', ATTENDANCE_REPORT_FORMATS, $format, searchable: false); ?>
        <label for="report-start"><?= te('Start Date') ?> · MYT
          <input type="date" id="report-start" name="from" data-date-range-start aria-describedby="report-date-help"
            value="<?= e($reportAnchor) ?>" min="1900-01-01" max="9998-12-31">
        </label>
        <label for="report-end"><?= te('End Date') ?> · MYT
          <input type="date" id="report-end" name="to" data-date-range-end aria-describedby="report-date-help"
            value="<?= e($filters['to']) ?>" min="1900-01-01" max="9998-12-31">
        </label>
        <?php attendance_report_picker('employee', 'Employee', $staff, $filters['employee']); ?>
        <div class="attendance-report-hint muted" id="report-date-help" aria-live="polite">
          <?php foreach ($reportDescriptions as $type => $description): ?>
            <span data-report-hint="<?= e($type) ?>" <?= $type !== $reportType ? 'hidden' : '' ?>><?= te($description) ?></span>
          <?php endforeach; ?>
        </div>
        <details class="attendance-details attendance-more-filters" <?= $moreActive ? 'open' : '' ?>>
          <summary><?= te('More filters') ?></summary>
          <div class="attendance-report-advanced">
            <label><?= te('Search by name or staff ID') ?>
              <input type="search" name="search" maxlength="80" value="<?= e($filters['search']) ?>">
            </label>
            <?php attendance_report_picker('location', 'Parking location', $locations, $filters['location']); ?>
            <?php attendance_select('status', 'Attendance status', $statusOptions, $filters['status'], 'All statuses', searchable: false); ?>
            <?php attendance_select('exception', 'Exception type', array_map('t', ATTENDANCE_EXCEPTION_LABELS),
                $filters['exception'], 'All exception types', searchable: false); ?>
          </div>
        </details>
      </div>
      <div class="attendance-report-footer">
        <div class="attendance-report-notes muted">
          <?php if (!$super): ?><small><?= te('Downloads cover your assigned parking locations. Management can grant export access.') ?></small><?php endif; ?>
          <small><?= te('Downloads exclude photos, precise GPS coordinates, and private review notes.') ?></small>
        </div>
        <div class="attendance-actions">
          <a class="attendance-quick-date" href="<?= e(attendance_report_links([], $page, ['tab' => 'reports'])) ?>#report-config"><?= te('Clear filters') ?></a>
          <button type="submit" class="btn btn-secondary" name="generate" value="preview"><?= te('Preview report') ?></button>
          <button type="button" class="btn btn-secondary attendance-report-jump" hidden><?= te('View results') ?> ↓</button>
          <button type="submit" class="btn attendance-report-download" name="generate" value="download" <?= $managedLocations && ($filters['location'] === '' || isset($managedLocations[$filters['location']])) ? '' : 'disabled' ?>>
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>
            <?= te('Download report') ?>
          </button>
        </div>
      </div>
    </form>
  </section>
  <div id="report-results">
  <?php if ($report): ?>
    <section class="ops-panel attendance-panel" id="report-preview" aria-labelledby="preview-heading">
      <div class="attendance-heading"><div>
        <h2 id="preview-heading"><?= te(ATTENDANCE_REPORT_TYPES[$reportType]) ?></h2>
        <p class="muted"><?= e($reportDates) ?> · MYT</p>
      </div>
      <a class="attendance-report-count" href="<?= e(attendance_report_links($filters, $page, ['tab' => 'reports', 'report_type' => $reportType, 'format' => $format])) ?>#report-rows">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 3v13m-4-4 4 4 4-4M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
        <span><?= te(count($report['rows']) === 1 ? '{count} shift' : '{count} shifts',
            ['count' => count($report['rows'])]) ?> <span aria-hidden="true">↓</span></span>
      </a>
      </div>
      <dl class="attendance-report-context">
        <div>
          <dt>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="7" r="3.5"/><path d="M3.5 21v-2a6 6 0 0 1 6-6h5a6 6 0 0 1 6 6v2z"/></svg>
            <?= te('Employee') ?>:
          </dt>
          <dd><?= $filters['employee'] !== ''
              ? e($staff[$filters['employee']]['name'] . ' · ' . attendance_staff_id((int)$filters['employee'])) : te('All permitted employees') ?></dd>
        </div>
        <div>
          <dt>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
            <?= te('Parking location') ?>:
          </dt>
          <dd><?= $filters['location'] !== ''
              ? e($locations[$filters['location']]['name']) : te('All permitted locations') ?></dd>
        </div>
        <?php if ($filters['status'] !== ''): ?>
          <div><dt><?= te('Attendance status') ?></dt><dd><?= e($statusOptions[$filters['status']]) ?></dd></div>
        <?php endif; ?>
        <?php if ($filters['search'] !== ''): ?>
          <div><dt><?= te('Search by name or staff ID') ?></dt><dd><?= e($filters['search']) ?></dd></div>
        <?php endif; ?>
        <?php if ($filters['exception'] !== ''): ?>
          <div><dt><?= te('Exception type') ?></dt><dd><?= te(ATTENDANCE_EXCEPTION_LABELS[$filters['exception']]) ?></dd></div>
        <?php endif; ?>
      </dl>
      <?php attendance_report_summary_tiles($report['summary']); ?>
      <?php if ($reportType === 'full' && !$report['period_closed']): ?>
        <p class="attendance-notice"><?= te('Full attendance is assessed after the selected period and its shifts end.') ?></p>
      <?php endif; ?>
      <?php if ($reportType === 'location'): ?>
        <?php
        $view = ajax_table_view('attendance-locations', $report['locations'], ATTENDANCE_LOCATION_FIELDS,
            ['empty' => 'No attendance records match these filters.', 'numeric' => ['shifts', 'present', 'missing', 'pending']]);
        ajax_table_begin($view);
        ?>
        <div class="attendance-table" tabindex="0" role="region" aria-label="<?= te('Location summary') ?>">
          <table>
            <?php ajax_table_head($view); ?>
            <tbody>
              <?php foreach ($view['rows'] as $locationRow): ?>
                <tr><th scope="row"><?= e($locationRow['name']) ?></th><td class="ajax-table-number"><?= e($locationRow['shifts']) ?></td>
                  <td class="ajax-table-number"><?= e($locationRow['present']) ?></td><td class="ajax-table-number"><?= e($locationRow['missing']) ?></td>
                  <td class="ajax-table-number"><?= e($locationRow['pending']) ?></td></tr>
              <?php endforeach; ?>
              <?php ajax_table_empty($view); ?>
            </tbody>
          </table>
        </div>
        <?php ajax_table_end($view); ?>
      <?php elseif ($filters['employee'] !== '' && isset($report['people'][(int)$filters['employee']])): ?>
        <h3><?= e($staff[$filters['employee']]['name']) ?> · <?= e(attendance_staff_id((int)$filters['employee'])) ?></h3>
        <?php attendance_performance_tiles($report['people'][(int)$filters['employee']]); ?>
      <?php elseif ($filters['employee'] === ''): ?>
        <h3 id="attendance-performance-heading"><?= te('Employee performance') ?></h3>
        <?php
        $people = [];
        foreach ($report['people'] as $id => $performance) {
            $people[] = $performance + ['name' => $staff[$id]['name'] ?? attendance_staff_id($id), 'id' => $id];
        }
        $metrics = array_diff(array_keys(ATTENDANCE_PERFORMANCE_FIELDS), ['full']);
        $columns = array_replace(ATTENDANCE_PERFORMANCE_FIELDS, [
            'scheduled_days' => 'Scheduled days', 'present_days' => 'Present Days', 'on_time_days' => 'On time',
            'late_days' => 'Late Days', 'absent_days' => 'Absent Days', 'leave_days' => 'Approved leave',
            'hours' => 'Recorded hours', 'full' => 'Full attendance',
        ]);
        $view = ajax_table_view('attendance-performance', $people, ['name' => 'Employee'] + $columns, [
            'values' => static fn(array $person) => array_replace($person, [
                'full' => attendance_report_display('full', $person['full']),
            ]),
            'search_label' => 'Search employees',
            'empty' => 'No attendance records match these filters.', 'numeric' => $metrics,
        ]);
        ajax_table_begin($view);
        ?>
        <?php if ($view['rows']): ?>
          <p class="attendance-performance-scroll muted" id="attendance-performance-scroll"><?= te('Scroll the table to see all columns.') ?></p>
        <?php endif; ?>
        <div class="attendance-table attendance-table--compact attendance-performance-table" tabindex="0" role="region"
          aria-labelledby="attendance-performance-heading"<?= $view['rows'] ? ' aria-describedby="attendance-performance-scroll"' : '' ?>>
          <table>
            <?php ajax_table_head($view); ?>
            <tbody>
              <?php foreach ($view['rows'] as $performance): ?>
                <tr>
                  <th scope="row"><strong><?= e($performance['name']) ?></strong><small><?= e(attendance_staff_id($performance['id'])) ?></small></th>
                  <?php foreach ($metrics as $key): ?>
                    <td class="ajax-table-number"><?= e(attendance_report_display($key, $performance[$key])) ?></td>
                  <?php endforeach; ?>
                  <td>
                    <span class="attendance-badge attendance-performance-status" data-status="<?= e($performance['full']) ?>">
                      <?= e(attendance_report_display('full', $performance['full'])) ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php ajax_table_empty($view); ?>
            </tbody>
          </table>
        </div>
        <?php ajax_table_end($view); ?>
      <?php endif; ?>
      <?php attendance_performance_help(); ?>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php if ($report && $tab === 'records' && ajax_table_fragment() === null): ?>
  <?php require __DIR__ . '/attendance-staff-chart.php'; ?>
<?php endif; ?>

<?php if ($report && in_array($tab, ['records', 'exceptions', 'reports'], true)): ?>
  <?php
    $reportQuery = $filters + ['tab' => $tab];
    if ($tab === 'records' && ($_GET['records_period'] ?? '') === 'custom') $reportQuery['records_period'] = 'custom';
    if ($tab === 'reports') $reportQuery += ['report_type' => $reportType, 'format' => $format];
    $showExceptions = $tab === 'exceptions' || ($tab === 'reports' && $reportType === 'exceptions');
    $shiftColumns = ['employee' => 'Employee', 'lot_name' => 'Assigned Location', 'starts_at' => 'Scheduled shift',
        'in' => 'Check In', 'out' => 'Check Out', 'state' => 'Attendance status', 'gps' => 'GPS verification'];
    if ($showExceptions) $shiftColumns += ['exception' => 'Exception', 'review' => 'Review status'];
    $view = ajax_table_view('attendance-shifts', $report['rows'], $shiftColumns + ['actions' => 'Details'], [
        'values' => static fn(array $entry) => $entry + [
            'employee' => ($employees[$entry['staff_id']]['name'] ?? '') . ' ' . attendance_staff_id($entry['staff_id']),
            'gps' => implode(' / ', array_map(static fn($zone) => isset(ATTENDANCE_LABELS[$zone]) ? t(ATTENDANCE_LABELS[$zone]) : '',
                [$entry['in_zone'], $entry['out_zone']])),
            'exception' => implode(', ', array_map(static fn($flag) => t(ATTENDANCE_EXCEPTION_LABELS[$flag]), $entry['exceptions'])),
            'review' => attendance_review_label($entry),
        ],
        'filter' => ['label' => 'Attendance status', 'field' => 'state', 'matches' => 'attendance_report_matches',
            'select_search' => $tab !== 'reports' && !$showExceptions,
            'choices' => ['' => 'All statuses'] + array_intersect_key(ATTENDANCE_LABELS, array_flip(ATTENDANCE_REPORT_STATUSES))],
        'empty' => $showExceptions ? 'No attendance exceptions match these filters.' : 'No attendance records match these filters.',
    ]);
    if ($tab === 'records') $view['hide_tools'] = true;
    if ($tab === 'reports') $view['search_placeholder'] = 'Search records…';
  ?>
  <section class="ops-panel attendance-panel<?= $showExceptions ? ' attendance-exception-panel' : '' ?>" id="report-rows" aria-labelledby="report-rows-heading">
    <div class="attendance-heading"><h2 id="report-rows-heading"><?= te($showExceptions ? 'Exceptions to review' : 'Shift records') ?></h2>
      <span class="ops-count"><?= te(count($report['rows']) === 1 ? '{count} shift' : '{count} shifts',
        ['count' => count($report['rows'])]) ?></span>
    </div>
    <?php ajax_table_begin($view); ?>
      <?php $showScrollHint = $tab === 'records' && $view['rows']; ?>
      <?php if ($showScrollHint): ?>
        <p id="attendance-records-scroll" class="attendance-records-scroll muted"><?= te('Scroll the table to see all columns.') ?></p>
      <?php endif; ?>
      <div class="attendance-table attendance-table--compact" tabindex="0" role="region" aria-labelledby="report-rows-heading"<?= $showScrollHint ? ' aria-describedby="attendance-records-scroll"' : '' ?>>
        <table>
          <?php ajax_table_head($view); ?>
          <tbody><?php foreach ($view['rows'] as $entry): ?>
            <tr>
              <?php $employee = $employees[$entry['staff_id']] ?? []; ?>
              <th scope="row">
                <div class="attendance-record-person">
                    <span class="attendance-record-avatar" aria-hidden="true">
                      <?= e(mb_strtoupper(mb_substr($employee['name'] ?? '—', 0, 1))) ?>
                      <?php if (!empty($employee['photo'])): ?><img src="api/dashboard.php?account_photo=<?= e($entry['staff_id']) ?>" alt="" width="32" height="32" loading="lazy"><?php endif; ?>
                    </span>
                    <span><strong><?= e($employee['name'] ?? '—') ?></strong><small><?= e(attendance_staff_id($entry['staff_id'])) ?></small></span>
                  </div>
              </th>
              <td data-label="<?= te($shiftColumns['lot_name']) ?>"><?= e($entry['lot_name']) ?></td>
              <td data-label="<?= te($shiftColumns['starts_at']) ?>">
                <time datetime="<?= e($entry['shift_date']) ?>"><?= e($tab === 'reports' && !$showExceptions
                    ? $entry['shift_date'] : date('j M Y', strtotime($entry['shift_date']))) ?></time><br>
                <small class="attendance-shift-hours"><?= e(date('H:i', $entry['starts_at'])) ?> – <?= e(date('H:i', $entry['ends_at'])) ?></small><?= date('Y-m-d', $entry['ends_at']) !== $entry['shift_date'] ? ' <small>· ' . te('Next day') . '</small>' : '' ?>
              </td>
              <?php foreach (['in' => $entry['in'], 'out' => $entry['out']] as $clockKey => $clock): ?>
                <td data-label="<?= te($shiftColumns[$clockKey]) ?>">
                  <?php if ($clock === null): ?>—
                  <?php elseif ($showExceptions): ?>
                    <time class="attendance-exception-time" datetime="<?= e(date(DATE_ATOM, $clock)) ?>">
                      <span><?= e(date('j M Y', $clock)) ?></span>
                      <small><?= e(date('H:i:s', $clock)) ?></small>
                    </time>
                  <?php else: ?>
                    <time class="attendance-record-time" datetime="<?= e(date(DATE_ATOM, $clock)) ?>">
                      <span><?= e(date('d M Y,', $clock)) ?></span> <span><?= e(date('H:i:s', $clock)) ?></span>
                    </time>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
              <td data-label="<?= te($shiftColumns['state']) ?>"><div class="attendance-record-indicators"><?= attendance_badge($entry['state']) ?><?php if ($entry['checkout_missing']): ?><?= attendance_badge('missing_checkout') ?><?php endif; ?></div></td>
              <td data-label="<?= te($shiftColumns['gps']) ?>">
                <?php if ($entry['in_zone'] === null && $entry['out_zone'] === null): ?>—
                <?php else: ?>
                  <div class="attendance-record-indicators attendance-record-gps">
                    <?php foreach (['in_zone' => 'Check In', 'out_zone' => 'Check Out'] as $field => $label): ?>
                      <?php if ($entry[$field] !== null): ?><span><small><?= te($label) ?></small> <?= attendance_badge($entry[$field]) ?></span><?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </td>
              <?php if ($showExceptions): ?>
                <td data-label="<?= te($shiftColumns['exception']) ?>">
                  <?php if ($entry['exceptions']): ?>
                    <ul class="attendance-exception-list" role="list">
                      <?php foreach ($entry['exceptions'] as $flag): ?><li><?= te(ATTENDANCE_EXCEPTION_LABELS[$flag]) ?></li><?php endforeach; ?>
                    </ul>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td data-label="<?= te($shiftColumns['review']) ?>"><?= e(attendance_review_label($entry)) ?></td>
              <?php endif; ?>
              <td><a class="btn btn-secondary" href="<?= e(ajax_table_url($view, $reportQuery + ['shift' => $entry['id'], $view['prefix'] . 'page' => $view['page']])) ?>#record"><?= te('View details') ?></a></td>
            </tr>
          <?php endforeach; ajax_table_empty($view); ?></tbody>
        </table>
      </div>
    <?php ajax_table_end($view); ?>
  </section>
<?php endif; ?>
<?php if ($tab === 'reports'): ?></div><?php endif; ?>
