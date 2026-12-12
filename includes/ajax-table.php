<?php

function ajax_table_fragment(): ?string {
    $id = $_GET['_table'] ?? null;
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && is_string($id)
        && preg_match('/\A[a-z][a-z\d-]{0,49}\z/', $id) ? $id : null;
}

function ajax_table_query(): array {
    $query = array_filter($_GET, 'is_string');
    unset($query['_table']);
    return $query;
}

function ajax_table_fold(string $value): string {
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function ajax_table_compare(int|float|string|null $left, int|float|string|null $right, string $direction): int {
    if ($left === null || $right === null) return $left === $right ? 0 : ($left === null ? 1 : -1);
    $order = is_numeric($left) && is_numeric($right) ? $left <=> $right
        : strnatcmp(ajax_table_fold((string)$left), ajax_table_fold((string)$right));
    return $direction === 'desc' ? -$order : $order;
}

function ajax_table_page(array $rows, mixed $page, mixed $size): array {
    $size = filter_var($size, FILTER_VALIDATE_INT);
    if (!in_array($size, [10, 25, 50], true)) $size = 10;
    $total = count($rows);
    $pages = max(1, (int)ceil($total / $size));
    $page = min($pages, max(1, (int)filter_var($page, FILTER_VALIDATE_INT)));
    $start = ($page - 1) * $size;
    return ['rows' => array_slice($rows, $start, $size), 'total' => $total, 'page' => $page, 'pages' => $pages,
        'size' => $size, 'first' => $total ? $start + 1 : 0, 'last' => min($total, $start + $size)];
}

/** Columns name the visible, sortable fields. Supply numbers or timestamps for typed sorting. */
function ajax_table_view(string $id, array $rows, array $columns, array $options = []): array {
    $prefix = $id . '_';
    $query = ajax_table_query();
    $search = trim($query[$prefix . 'q'] ?? '');
    $filter = $options['filter'] ?? null;
    $matchesFilter = $filter['matches'] ?? null;
    $selected = $query[$prefix . 'filter'] ?? ($filter['default'] ?? '');
    if (!isset($filter['choices'][$selected])) $selected = $filter['default'] ?? '';
    $order = $query[$prefix . 'sort'] ?? $query[$prefix . 'order'] ?? ($options['order'] ?? '');
    [$sort, $direction] = array_pad(explode(':', $order, 2), 2, '');
    $unsortable = $options['unsortable'] ?? [];
    if (!isset($columns[$sort]) || $sort === 'actions' || in_array($sort, $unsortable, true)) $sort = '';
    $direction = $direction === 'desc' ? 'desc' : 'asc';
    $needle = ajax_table_fold($search);
    $valuesFor = $options['values'] ?? static fn(array $row): array => $row;
    $sortValue = $options['sort_values'][$sort] ?? static fn(array $values) => $values[$sort] ?? null;
    $results = [];
    foreach ($rows as $row) {
        $values = $valuesFor($row);
        if ($selected !== '' && !($matchesFilter
            ? $matchesFilter($values, $selected)
            : (string)($values[$filter['field']] ?? '') === $selected)) continue;
        if ($needle !== '') {
            $searchable = array_intersect_key($values, $columns);
            if ($filter && isset($filter['choices'][$values[$filter['field']] ?? ''])) {
                $searchable[] = t($filter['choices'][$values[$filter['field']] ?? '']);
            }
            if (!str_contains(ajax_table_fold(implode(' ', $searchable)), $needle)) continue;
        }
        $results[] = ['row' => $row, 'value' => $sortValue($values)];
    }
    if ($sort !== '') {
        usort($results, static fn(array $a, array $b): int => ajax_table_compare($a['value'], $b['value'], $direction));
    }
    unset($query[$prefix . 'sort'], $query[$prefix . 'order'], $query[$prefix . 'page'],
        $query[$prefix . 'q'], $query[$prefix . 'filter'], $query[$prefix . 'size']);
    $order = $sort === '' ? '' : "$sort:$direction";
    return ajax_table_page(array_column($results, 'row'), $_GET[$prefix . 'page'] ?? ($options['page'] ?? 1), $_GET[$prefix . 'size'] ?? 10)
        + compact('id', 'prefix', 'columns', 'query', 'search', 'filter', 'selected', 'order', 'sort', 'direction', 'unsortable')
        + ['search_label' => $options['search_label'] ?? 'Search records', 'numeric' => $options['numeric'] ?? [],
            'empty' => $rows && ($search !== '' || $selected !== '') ? 'No matching records' : ($options['empty'] ?? 'No records yet.')];
}

function ajax_table_search_params(array $view): array {
    $prefix = $view['prefix'];
    $params = $view['query'] + [$prefix . 'size' => $view['size']];
    if ($view['search'] !== '') $params[$prefix . 'q'] = $view['search'];
    if ($view['filter']) $params[$prefix . 'filter'] = $view['selected'];
    if ($view['order'] !== '') $params[$prefix . 'order'] = $view['order'];
    return $params;
}

function ajax_table_url(array $view, array $changes): string {
    return ($_SERVER['SCRIPT_NAME'] ?? '') . '?' . http_build_query(array_replace(ajax_table_search_params($view), $changes));
}

function ajax_table_begin(array $view, ?callable $renderFilters = null, array $visibleFilters = []): void {
    if (ajax_table_fragment() === $view['id']) {
        // The database request buffer holds any preceding page chrome.
        ob_clean();
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-MyPark-Table: ' . $view['id']);
    }
    $id = $view['id'];
    $prefix = $view['prefix'];
    ?>
    <div class="ajax-table" data-ajax-table="<?= e($id) ?>">
      <?php if (isset($view['tools_label'])): ?>
      <details class="ajax-table-options" <?= !empty($view['tools_open']) ? 'open' : '' ?>>
        <summary><?= te($view['tools_label']) ?></summary>
      <?php endif; ?>
      <form method="get" action="<?= e($_SERVER['SCRIPT_NAME'] ?? '') ?>" id="filter-<?= e($id) ?>" class="ajax-table-tools" data-table-form<?= !empty($view['hide_tools']) ? ' hidden' : '' ?><?= !empty($view['date_range']) ? ' data-date-range' : '' ?>>
        <?php foreach (array_diff_key($view['query'], array_flip($visibleFilters)) as $key => $value): ?>
          <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
        <?php endforeach; ?>
        <?php if (empty($view['order_options'])): ?>
          <input type="hidden" name="<?= e($prefix) ?>order" value="<?= e($view['order']) ?>" data-table-order>
        <?php endif; ?>
        <label class="ajax-table-search"><span class="ajax-table-label"><?= te($view['search_label']) ?></span>
          <span class="table-search-field">
            <input type="search" maxlength="150" name="<?= e($prefix) ?>q" value="<?= e($view['search']) ?>" data-table-search<?= isset($view['search_placeholder']) ? ' placeholder="' . te($view['search_placeholder']) . '"' : '' ?>>
          </span>
        </label>
        <?php if ($view['filter']): ?>
          <label><span class="ajax-table-label"><?= te($view['filter']['label']) ?></span>
            <select name="<?= e($prefix) ?>filter" data-table-change<?= ($view['filter']['select_search'] ?? true) ? '' : ' data-select-search="off"' ?>>
              <?php foreach ($view['filter']['choices'] as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= (string)$value === $view['selected'] ? 'selected' : '' ?>><?= te($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <?php if (!empty($view['order_options'])): ?>
          <label><span class="ajax-table-label"><?= te('Sort order') ?></span>
            <select name="<?= e($prefix) ?>order" data-table-order data-table-change<?= !empty($view['order_picker_below']) ? ' data-picker-below' : '' ?><?= !empty($view['order_search_inline']) ? ' data-select-search-inline' : '' ?>>
              <?php foreach ($view['order_options'] as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $value === $view['order'] ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <?php if ($renderFilters !== null) $renderFilters(); ?>
        <button type="submit" class="btn<?= isset($view['submit_label']) ? '' : ' btn-secondary' ?>"<?= isset($view['submit_label']) ? ' data-table-apply-filters' : '' ?><?= !empty($view['date_range']) ? ' data-date-range-submit="visible"' : '' ?><?= !empty($view['search_button_icon']) ? ' data-table-search-button' : '' ?>>
          <?php if (!empty($view['search_button_icon'])): ?>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
              <circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4 4" stroke-linecap="round"/>
            </svg>
          <?php endif; ?>
          <?= te($view['submit_label'] ?? 'Search') ?>
        </button>
        <?php if (isset($view['clear_url'])): ?>
          <a class="btn btn-secondary" href="<?= e($view['clear_url']) ?>" data-table-clear><?= te('Clear filters') ?></a>
        <?php endif; ?>
      </form>
      <?php if (isset($view['tools_label'])): ?></details><?php endif; ?>
      <p class="validation-sr-only table-filter-status" aria-live="polite" data-table-loading></p>
      <div class="ajax-table-error" data-table-error hidden><span role="alert"><?= te('The table could not be updated.') ?></span>
        <button type="button" class="btn btn-secondary" data-table-retry><?= te('Retry') ?></button>
      </div>
      <div class="ajax-table-results" data-table-results data-current-page="<?= $view['page'] ?>">
    <?php
}

function ajax_table_head(array $view, array $customHeaders = []): void {
    ?>
    <thead><tr>
      <?php foreach ($view['columns'] as $field => $label): ?>
        <?php if ($field === 'actions' || in_array($field, $view['unsortable'] ?? [], true)): ?>
          <th scope="col" data-column="<?= e($field) ?>"><?php if (isset($customHeaders[$field])) $customHeaders[$field](); else echo te($label); ?></th><?php continue; ?>
        <?php endif; ?>
        <?php $direction = $view['sort'] === $field && $view['direction'] === 'asc' ? 'desc' : 'asc'; ?>
        <th scope="col" data-column="<?= e($field) ?>"<?= in_array($field, $view['numeric'], true) ? ' class="ajax-table-number"' : '' ?><?= $view['sort'] === $field ? ' aria-sort="' . ($view['direction'] === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>>
          <button type="submit" form="filter-<?= e($view['id']) ?>" class="ajax-table-sort" name="<?= e($view['prefix']) ?>sort"
                  value="<?= e("$field:$direction") ?>" data-table-sort="<?= e($field) ?>">
            <?= te($label) ?>
            <svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6"
                 stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true">
              <path class="ajax-sort-up" d="m4 6 4-4 4 4"/><path class="ajax-sort-down" d="m4 10 4 4 4-4"/>
            </svg>
          </button>
        </th>
      <?php endforeach; ?>
    </tr></thead>
    <?php
}

function ajax_table_empty(array $view): void {
    if (!$view['rows']) echo '<tr><td class="ajax-table-empty" colspan="' . count($view['columns']) . '">' . te($view['empty']) . '</td></tr>';
}

function pagination_page_numbers(int $current, int $pages): array {
    if ($pages <= 7) return range(1, $pages);
    if ($current <= 4) return [1, 2, 3, 4, 5, '…', $pages];
    if ($current >= $pages - 3) return [1, '…', ...range($pages - 4, $pages)];
    return [1, '…', $current - 1, $current, $current + 1, '…', $pages];
}

function pagination_nav(int $current, int $pages, callable $pageUrl, string $label = 'Pagination', bool $ajax = false): void {
    ?>
    <nav class="pagination" aria-label="<?= te($label) ?>">
      <?php foreach (['back', ...pagination_page_numbers($current, $pages), 'next'] as $item): ?>
        <?php if ($item === '…'): ?><span class="pagination__gap" aria-hidden="true">…</span><?php continue; endif; ?>
        <?php
        $target = match ($item) { 'back' => $current - 1, 'next' => $current + 1, default => $item };
        $text = match ($item) { 'back' => t('Back'), 'next' => t('Next'), default => (string)$item };
        $class = 'pagination__item' . (is_string($item) ? ' pagination__' . $item : '');
        $pageLabel = is_int($item) ? t('Page {page}', ['page' => $item]) : $text;
        ?>
        <?php if ($target < 1 || $target > $pages): ?>
          <span class="<?= e($class) ?>" role="link" aria-label="<?= e($pageLabel) ?>" aria-disabled="true"><?= e($text) ?></span>
        <?php else: ?>
          <a class="<?= e($class) ?>" href="<?= e($pageUrl($target)) ?>"<?= $ajax ? ' data-table-page' : '' ?>
             <?php if (is_int($item)): ?>aria-label="<?= e($pageLabel) ?>"<?php endif; ?>
             <?= $target === $current ? 'aria-current="page"' : '' ?>><?= e($text) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <?php
}

function ajax_table_end(array $view): void {
    $formId = 'filter-' . $view['id'];
    ?>
        <div class="table-footer ajax-table-footer">
          <span data-table-count role="status"><?= $view['total'] ? te('Showing {first}–{last} of {total} results', [
              'first' => $view['first'], 'last' => $view['last'], 'total' => $view['total'],
          ]) : te('0 results') ?></span>
          <?php pagination_nav($view['page'], $view['pages'],
              static fn(int $page) => ajax_table_url($view, [$view['prefix'] . 'page' => $page]), ajax: true); ?>
          <div class="table-page-size">
            <label><?= te($view['size_label'] ?? 'Rows per page') ?>
              <select name="<?= e($view['prefix']) ?>size" form="<?= e($formId) ?>" data-table-size data-table-change data-select-search="off">
                <?php foreach ([10, 25, 50] as $size): ?><option <?= $size === $view['size'] ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?>
              </select>
            </label>
            <?php if (empty($view['inside_noscript'])): ?><noscript><?php endif; ?><button type="submit" form="<?= e($formId) ?>" class="btn btn-secondary"><?= te('Apply') ?></button><?php if (empty($view['inside_noscript'])): ?></noscript><?php endif; ?>
          </div>
        </div>
      </div>
    </div>
    <?php
    if (ajax_table_fragment() === $view['id']) exit;
}
