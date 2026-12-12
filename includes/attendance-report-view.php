<?php

require_once __DIR__ . '/attendance-view.php';
require_once __DIR__ . '/ajax-table.php';

function attendance_staff_options(array $staff): array {
    return array_map(static fn($account) => $account['name'] . ' · ' . attendance_staff_id($account['id']), $staff);
}

function attendance_select(string $name, string $label, array $options, string $selected, ?string $empty = null, bool $searchable = true): void {
    ?>
    <label><?= te($label) ?>
      <select name="<?= e($name) ?>"<?= $searchable ? '' : ' data-select-search="off"' ?>>
        <?php if ($empty !== null): ?><option value=""><?= te($empty) ?></option><?php endif; ?>
        <?php foreach ($options as $value => $text): ?>
          <option value="<?= e($value) ?>" <?= (string)$value === $selected ? 'selected' : '' ?>><?= e($text) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
}

function attendance_report_picker(string $name, string $label, array $options, string $selected): void {
    $employee = $name === 'employee';
    $id = 'report-' . $name;
    ?>
    <div class="monthly-employee-picker" <?= $employee ? 'data-monthly-employee-picker' : 'data-business-location-picker' ?>>
      <label for="<?= e($id) ?>"><?= te($label) ?></label>
      <select id="<?= e($id) ?>" name="<?= e($name) ?>" data-select-search="off">
        <option value=""><?= te($employee ? 'All permitted employees' : 'All permitted locations') ?></option>
        <?php foreach ($options as $option): ?>
          <option value="<?= e($option['id']) ?>" <?= (string)$option['id'] === $selected ? 'selected' : '' ?>
            <?= $employee ? 'data-staff-id="' . e(attendance_staff_id($option['id'])) . '"'
                : 'data-city="' . e($option['city'] ?? '') . '" data-state="' . e($option['state'] ?? '') . '"' ?>><?= e($option['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="monthly-employee-field table-search-field" hidden>
        <input type="search" id="<?= e($id) ?>-search" data-monthly-search autocomplete="off"
          placeholder="<?= te($employee ? 'Search by name or staff ID' : 'Search name, city or state') ?>">
        <button type="button" class="monthly-employee-toggle" tabindex="-1" hidden
          aria-label="<?= te($employee ? 'Show employees' : 'Show parking locations') ?>"></button>
      </div>
      <div class="monthly-employee-popup" hidden>
        <ul id="<?= e($id) ?>-options" role="listbox" aria-label="<?= te($label) ?>"></ul>
        <p class="monthly-employee-empty" role="status" hidden><?= te($employee ? 'No employees match your search.' : 'No matching parking locations.') ?></p>
      </div>
    </div>
    <?php
}

function attendance_employee_picker(string $id, array $staff, string $value, bool $required = false): void {
    ?>
    <div class="monthly-employee-picker" data-monthly-employee-picker>
      <label for="<?= e($id) ?>"><?= te('Employee') ?></label>
      <div class="monthly-employee-field table-search-field">
        <input type="search" id="<?= e($id) ?>" name="<?= $required ? 'calendar_employee_search' : 'search' ?>"
               list="<?= e($id) ?>-employees" maxlength="<?= $required ? '160' : '80' ?>"
               value="<?= e($value) ?>" placeholder="<?= te('Search by name or staff ID') ?>" autocomplete="off"
               data-monthly-search <?= $required ? 'required' : '' ?>>
        <button type="button" class="monthly-employee-toggle" aria-label="<?= te('Show employees') ?>" tabindex="-1" hidden></button>
      </div>
      <datalist id="<?= e($id) ?>-employees">
        <?php if (!$required): ?><option value="" data-name="<?= te('All permitted employees') ?>"></option><?php endif; ?>
        <?php foreach ($staff as $employee):
            $staffId = attendance_staff_id($employee['id']);
            $option = $employee['name'] . ($required ? ' · ' : ' ') . $staffId;
            if (!$required && (strlen($option) > 320 || mb_strlen($option, 'UTF-8') > 80)) $option = $staffId;
        ?>
          <option value="<?= e($option) ?>" data-name="<?= e($employee['name']) ?>" data-staff-id="<?= e($staffId) ?>"></option>
        <?php endforeach; ?>
      </datalist>
      <div class="monthly-employee-popup" hidden>
        <ul id="<?= e($id) ?>-options" role="listbox" aria-label="<?= te('Employee') ?>"></ul>
        <p class="monthly-employee-empty" role="status" hidden><?= te('No employees match your search.') ?></p>
      </div>
    </div>
    <?php
}

function attendance_report_filter_fields(array $filters, array $staff, array $locations, bool $usePicker, bool $exception): void {
    ?>
    <label for="attendance-report-from"><?= te('Start Date') ?>
      <input type="date" name="from" id="attendance-report-from" value="<?= e($filters['from']) ?>" <?= $usePicker ? 'data-date-range-start' : 'data-single-date' ?>>
    </label>
    <label for="attendance-report-to"><?= te('End Date') ?>
      <input type="date" name="to" id="attendance-report-to" value="<?= e($filters['to']) ?>" <?= $usePicker ? 'data-date-range-end' : 'data-single-date' ?>>
    </label>
    <?php
    if ($usePicker && $exception) {
        $selectedEmployee = $staff[$filters['employee']] ?? null;
        $value = $filters['search'] !== '' || $selectedEmployee === null
            ? $filters['search'] : attendance_staff_id($selectedEmployee['id']);
        attendance_employee_picker('attendance-exceptions-employee', $staff, $value);
    } elseif ($usePicker) { ?>
      <label><?= te('Search by name or staff ID') ?>
        <span class="table-search-field"><input type="search" name="search" maxlength="80" value="<?= e($filters['search']) ?>"></span>
      </label>
    <?php } else {
        attendance_select('employee', 'Employee', attendance_staff_options($staff), $filters['employee'], 'All permitted employees');
    }
    $statusLabels = array_map('t', array_intersect_key(ATTENDANCE_LABELS, array_fill_keys(ATTENDANCE_REPORT_STATUSES, true)));
    $moreActive = $filters['location'] !== '' || $filters['status'] !== ''
        || ($exception && $filters['exception'] !== '') || ($usePicker ? !$exception && $filters['employee'] !== '' : $filters['search'] !== '');
    ?>
    <details class="attendance-details attendance-more-filters" <?= $moreActive ? 'open' : '' ?>>
      <summary><?= te('More filters') ?></summary>
      <div class="attendance-fields">
        <?php if ($usePicker && !$exception):
            attendance_select('employee', 'Employee', attendance_staff_options($staff), $filters['employee'], 'All permitted employees');
        elseif (!$usePicker): ?>
          <label><?= te('Search by name or staff ID') ?>
            <span class="table-search-field"><input type="search" name="search" maxlength="80" value="<?= e($filters['search']) ?>"></span>
          </label>
        <?php endif;
        attendance_select('location', 'Parking location', array_column($locations, 'name', 'id'), $filters['location'], 'All permitted locations');
        attendance_select('status', 'Attendance status', $statusLabels, $filters['status'], 'All statuses');
        if ($exception) attendance_select('exception', 'Exception type', array_map('t', ATTENDANCE_EXCEPTION_LABELS), $filters['exception'], 'All exception types'); ?>
      </div>
    </details>
    <?php
}

function attendance_report_display(string $key, mixed $value): string {
    if ($value === null) return '—';
    return match ($key) {
        'attendance_rate', 'punctuality_rate' => number_format($value, 1) . '%',
        'hours' => number_format($value, 2),
        'full' => is_string($value) ? t(ATTENDANCE_FULL_LABELS[$value]) : (string)$value,
        default => (string)$value,
    };
}

function attendance_performance_tiles(array $performance): void {
    ?>
    <dl class="attendance-facts attendance-summary">
      <?php foreach (ATTENDANCE_PERFORMANCE_FIELDS as $key => $label): ?>
        <div><dt><?= te($label) ?></dt><dd><?= e(attendance_report_display($key, $performance[$key])) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <?php
}

function attendance_performance_help(): void {
    ?>
    <details class="attendance-details">
      <summary><?= te('Attendance rules & definitions') ?></summary>
      <dl class="attendance-definitions">
        <div>
          <dt><?= te('Employees Checked In') ?></dt>
          <dd><?= te('The scheduled employee count includes each employee once. The check-in count includes anyone with a recorded arrival, including arrivals awaiting review.') ?></dd>
        </div>
        <div>
          <dt><?= te('Days Present') ?></dt>
          <dd><?= te('A day counts as present once all required shifts have ended and each has a verified check-in.') ?></dd>
        </div>
        <div>
          <dt><?= te('Attendance Rate') ?></dt>
          <dd><?= te('The percentage of days marked present out of all days marked present or absent. Days with unfinished shifts or unresolved attendance, along with days excused for leave or a holiday, are excluded.') ?></dd>
        </div>
        <div>
          <dt><?= te('Punctuality Rate') ?></dt>
          <dd><?= te('The percentage of days marked present on which every required check-in was on time.') ?></dd>
        </div>
        <div>
          <dt><?= te('Recorded hours') ?></dt>
          <dd><?= te('The total time between check-in and check-out for shifts with both times recorded. Approved time corrections are included.') ?></dd>
        </div>
        <div>
          <dt><?= te('Full Attendance Status') ?></dt>
          <dd><?= te('Assessed after the selected period and its required shifts end. Outstanding reviews must be resolved. Absences and missing check-outs, when check-out is required, affect eligibility. Status and exception filters change which records you see.') ?></dd>
        </div>
      </dl>
    </details>
    <?php
}

function attendance_review_label(array $row): string {
    if ($row['awaiting_reply']) return t('Clarification requested');
    return match ($row['review_status']) {
        'pending' => t('Pending Review'),
        'approved' => t('Approved'),
        'rejected' => t('Review Rejected'),
        default => '—',
    };
}

function attendance_status_bars(array $items, ?int $scale = null): void {
    $ceiling = $scale ?? max([1, ...array_column($items, 'size')]);
    ?>
    <ul class="attendance-bars">
      <?php foreach ($items as $item): ?>
        <li><span><?= e($item['name']) ?></span><strong><?= e($item['value']) ?></strong>
          <div aria-hidden="true" class="attendance-bar-track"><span style="width:<?= e(round(100 * $item['size'] / $ceiling, 1)) ?>%"></span></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php
}

function attendance_report_summary_tiles(array $summary, bool $collapseDetails = false, ?callable $icon = null): void {
    $primary = $collapseDetails ? ['checked_in', 'late', 'leave', 'attendance_rate']
        : ['scheduled', 'checked_in', 'attendance_rate', 'pending'];
    ?>
    <dl class="attendance-facts attendance-summary">
      <?php foreach ($primary as $key): ?>
        <div class="attendance-key-metric" data-metric="<?= e($key) ?>">
          <?php if ($icon): ?><span class="attendance-metric-icon"><?php $icon($key); ?></span><?php endif; ?>
          <dt><?= te(ATTENDANCE_REPORT_METRICS[$key]) ?></dt>
          <dd<?= $summary[$key] === null ? ' data-metric-unavailable' : '' ?>><?= e(attendance_report_display($key, $summary[$key])) ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
    <?php if ($collapseDetails): ?>
      <details class="attendance-details">
        <summary><?= te('More attendance metrics') ?></summary>
    <?php endif; ?>
    <dl class="attendance-secondary-metrics">
      <?php foreach (array_diff(array_keys(ATTENDANCE_REPORT_METRICS), $primary) as $key): ?>
        <div><dt><?= te(ATTENDANCE_REPORT_METRICS[$key]) ?></dt><dd><?= e(attendance_report_display($key, $summary[$key])) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <?php if ($collapseDetails): ?>
        <?php attendance_performance_help(); ?>
      </details>
    <?php endif; ?>
    <?php
}

function attendance_report_pager(array $pagination, array $query, string $page): void {
    if ($pagination['pages'] < 2) return;
    pagination_nav($pagination['current'], $pagination['pages'], static fn(int $number) =>
        attendance_report_links($query, $page, ['row_page' => $number]) . '#report-rows', 'Attendance record pages');
}
