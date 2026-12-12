<?php
header('Cache-Control: private, no-store');
$isSuperAdmin = $actor['role'] === 'superadmin';
$fines = MyParkData::$records['staff_fines'];
$totals = ['unpaid' => 0, 'paid' => 0, 'void' => 0];
$outstanding = 0;
$collected = 0;
$retained = 0;
$payments = [];
foreach ($fines as $fine) {
    $totals[$fine['status']]++;
    if ($fine['status'] === 'unpaid') $outstanding += $fine['amount_cents'];
    $payments[$fine['id']] = $fine['paid_amount_cents']
        ?? (($fine['status'] === 'paid' || !empty($fine['paid_at'])) ? $fine['amount_cents'] : 0);
    $collected += $payments[$fine['id']];
    if ($fine['status'] === 'void') $retained += $payments[$fine['id']];
}
$tableId = 'admin-compounds';
$locationField = $tableId . '_location';
$fromField = $tableId . '_issued_from';
$throughField = $tableId . '_issued_through';
$query = ajax_table_query();
$location = $query[$locationField] ?? '';
$fromInput = $isSuperAdmin ? '' : ($query[$fromField] ?? '');
$throughInput = $isSuperAdmin ? '' : ($query[$throughField] ?? '');
$from = receipt_date($fromInput);
$through = receipt_date($throughInput);
$locationNames = array_column(MyParkData::$records['lots'], 'name', 'id');
$locations = [];
foreach (active_parking_locations() as $lot) {
    $locations['lot:' . $lot['id']] = $lot['name'];
}
$locationKeys = [];
foreach ($fines as $fine) {
    $lotId = $fine['lot_id'] ?? null;
    $name = trim($fine['location'] ?? '');
    $key = $lotId ? 'lot:' . $lotId : ($name !== '' ? 'name:' . $name : 'unrecorded');
    $locations[$key] = $locationNames[$lotId] ?? ($name !== '' ? $name : 'Location not recorded');
    $locationKeys[$fine['id']] = $key;
}
natcasesort($locations);

$filterError = match (true) {
    ($fromInput !== '' && $from === null) || ($throughInput !== '' && $through === null) => 'Choose valid issue dates.',
    $from !== null && $through !== null && $from > $through => 'Issued through must be on or after Issued from.',
    $location !== '' && !isset($locations[$location]) => 'Choose a location from the list.',
    default => '',
};
$start = $from?->getTimestamp();
$end = $through?->modify('+1 day')->getTimestamp();
$matchingFines = $filterError !== '' ? [] : array_filter($fines, static function (array $fine) use ($location, $locationKeys, $start, $end): bool {
    return ($location === '' || $locationKeys[$fine['id']] === $location)
        && ($start === null || $fine['occurred_ts'] >= $start)
        && ($end === null || $fine['occurred_ts'] < $end);
});

$view = ajax_table_view($tableId, $matchingFines, [
    'code' => 'Compound number', 'violation' => 'Violation type', 'location' => 'Parking location',
    'occurred_ts' => 'Issued', 'amount_cents' => 'Amount', 'payment' => 'Payment recorded', 'status' => 'Status', 'actions' => 'Details',
], [
    'order' => 'occurred_ts:desc',
    'values' => static fn(array $fine): array => $fine + ['payment' => $payments[$fine['id']]],
    'filter' => ['label' => 'Compound status', 'field' => 'status', 'choices' => ['' => 'All statuses'] + STAFF_FINE_STATUSES],
    'search_label' => 'Search by compound number, reason or location',
    'empty' => !$fines ? 'No compounds have been issued yet.' : 'No compounds match these filters.',
    'numeric' => ['amount_cents', 'payment'],
]) + [
    'submit_label' => 'Apply filters',
    'clear_url' => mypark_page_url('pages/payments/compound.php'),
    'date_range' => !$isSuperAdmin,
];
if ($isSuperAdmin) {
    unset($view['query'][$fromField], $view['query'][$throughField]);
}
$view['order_options'] = [];
foreach (array_diff_key($view['columns'], ['actions' => true]) as $field => $label) {
    foreach (['asc' => 'ascending', 'desc' => 'descending'] as $direction => $directionLabel) {
        $view['order_options']["$field:$direction"] = t('Sort by {label}, {direction}', [
            'label' => t($label), 'direction' => t($directionLabel),
        ]);
    }
}
$renderFilters = static function () use ($isSuperAdmin, $locationField, $fromField, $throughField, $locations, $location, $fromInput, $throughInput): void {
    ?>
    <label class="compound-filter compound-filter-location">
      <span class="ajax-table-label"><?= te('Parking location') ?></span>
      <select name="<?= e($locationField) ?>">
        <option value=""><?= te('All locations') ?></option>
        <?php foreach ($locations as $key => $name): ?>
          <option value="<?= e($key) ?>" <?= $location === $key ? 'selected' : '' ?>><?= $key === 'unrecorded' ? te($name) : e($name) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if (!$isSuperAdmin): ?>
      <div class="compound-filter">
        <label class="ajax-table-label" for="compound-issued-from"><?= te('Issued from') ?></label>
        <input type="date" id="compound-issued-from" name="<?= e($fromField) ?>" value="<?= e($fromInput) ?>" data-date-range-start>
      </div>
      <div class="compound-filter">
        <label class="ajax-table-label" for="compound-issued-through"><?= te('Issued through') ?></label>
        <input type="date" id="compound-issued-through" name="<?= e($throughField) ?>" value="<?= e($throughInput) ?>" data-date-range-end>
      </div>
    <?php endif; ?>
    <?php
};
head('Compound overview');
?>
<link rel="stylesheet" href="assets/css/compound.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/compound.css') ?>">
<div class="compound-page compound-overview">
  <header class="compound-hero">
    <div>
      <h1><?= te('Compound overview') ?></h1>
      <p><?= te('Review issued compounds, unpaid balances and recorded payments.') ?></p>
    </div>
    <a class="btn compound-hero-link" href="#admin-compounds-heading"><?= te('Compound records') ?> <span aria-hidden="true">↓</span></a>
  </header>
  <div class="<?= $isSuperAdmin ? 'compound-summary' : '' ?>">
    <?php if ($isSuperAdmin): ?>
      <?php $totalCount = max(1, array_sum($totals)); ?>
      <section class="card compound-status-chart" aria-labelledby="compound-status-heading">
        <div class="compound-section-head">
          <h2 id="compound-status-heading"><?= te('All-time compound status') ?></h2>
          <span class="compound-count"><?= te('Total compounds') ?> <strong><?= e(array_sum($totals)) ?></strong></span>
        </div>
        <ul>
          <?php foreach (STAFF_FINE_STATUSES as $status => $label): ?>
            <li class="compound-chart-row" data-status="<?= e($status) ?>">
              <span><?= te($label) ?></span>
              <strong><?= e($totals[$status]) ?></strong>
              <div class="compound-chart-track" aria-hidden="true">
                <span style="width: <?= e(round($totals[$status] / $totalCount * 100, 3)) ?>%"></span>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
    <div class="stats compound-overview-stats">
      <?php if ($isSuperAdmin): ?>
        <div class="card"><small><?= te('Outstanding amount') ?></small><b><?= e(staff_money($outstanding)) ?></b></div>
      <?php else: ?>
        <div class="card"><small><?= te('Unpaid compounds') ?></small><b><?= e($totals['unpaid']) ?></b><span><?= e(staff_money($outstanding)) ?></span></div>
        <div class="card"><small><?= te('Paid compounds') ?></small><b><?= e($totals['paid']) ?></b></div>
        <div class="card"><small><?= te('Void compounds') ?></small><b><?= e($totals['void']) ?></b></div>
      <?php endif; ?>
      <div class="card"><small><?= te('Payments recorded') ?></small><b><?= e(staff_money($collected)) ?></b><span><?= te('Includes {amount} retained on voided compounds.', ['amount' => staff_money($retained)]) ?></span></div>
    </div>
  </div>

  <section class="card compound-records" aria-labelledby="admin-compounds-heading">
    <h2 id="admin-compounds-heading"><?= te('Compound records') ?></h2>
    <?php ajax_table_begin($view, $renderFilters, [$locationField, $fromField, $throughField]); ?>
      <?php if ($filterError !== ''): ?>
        <p class="compound-filter-feedback error" role="alert"><?= te($filterError) ?></p>
      <?php else: ?>
        <p class="compound-filter-feedback" role="status"><?= te($view['total'] === 1 ? '1 matching compound' : '{count} matching compounds',
            ['count' => $view['total']]) ?></p>
      <?php endif; ?>
      <?php if ($view['rows']): ?>
        <ul class="compound-record-list" role="list" data-table-card-list>
          <?php foreach ($view['rows'] as $fine): $payment = $payments[$fine['id']]; ?>
            <li>
              <details class="compound-record">
                <summary class="compound-record-summary">
                  <span class="compound-record-heading">
                    <strong><?= e($fine['code']) ?></strong>
                    <span class="tag <?= e($fine['status']) ?>"><?= te($fine['status'] === 'void' && $payment > 0 ? 'Void · payment retained' : STAFF_FINE_STATUSES[$fine['status']]) ?></span>
                  </span>
                  <span class="compound-record-location">
                    <strong><?= te($fine['violation']) ?></strong>
                    <span><?= e($fine['location'] ?? '—') ?> · <time datetime="<?= e(date(DATE_ATOM, $fine['occurred_ts'])) ?>"><?= e(date('d M Y, H:i', $fine['occurred_ts'])) ?> MYT</time></span>
                  </span>
                  <span class="compound-record-amount">
                    <span><?= te('Amount') ?> <strong><?= e(staff_money($fine['amount_cents'])) ?></strong></span>
                    <span><?= te('Payment recorded') ?> <strong><?= $payment > 0 ? e(staff_money($payment)) : '—' ?></strong></span>
                  </span>
                  <span class="compound-record-toggle">
                    <span class="compound-record-open"><?= te('View details') ?></span>
                    <span class="compound-record-close"><?= te('Hide details') ?></span>
                  </span>
                </summary>
                  <dl>
                    <div><dt><?= te('Vehicle plate') ?></dt><dd><?= e($fine['plate']) ?></dd></div>
                    <div><dt><?= te('Created by') ?></dt><dd><?= e($fine['created_by_name'] ?? '—') ?></dd></div>
                    <?php if (!empty($fine['paid_at'])): ?>
                      <div><dt><?= te('Payment recorded') ?></dt><dd><?= e(date('d M Y, H:i', strtotime($fine['paid_at']))) ?> MYT</dd></div>
                    <?php endif; ?>
                    <?php if (!empty($fine['payment_reference']) && $payment > 0): ?>
                      <div><dt><?= te('Payment reference') ?></dt><dd><?= e($fine['payment_reference']) ?></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($fine['void_reason'])): ?>
                      <div><dt><?= te('Void reason') ?></dt><dd><?= e($fine['void_reason']) ?></dd></div>
                    <?php endif; ?>
                    <?php if ($check = $fine['parking_evidence'] ?? null): ?>
                      <div><dt><?= te('MyPark check at issuance') ?></dt><dd><?= te(STAFF_PARKING_CHECK_LABELS[$check['status']]) ?><br><?= e(date('d M Y, H:i:s', $check['checked_at'])) ?> MYT</dd></div>
                      <?php if ($session = $check['session']): ?>
                        <div><dt><?= te('Related parking session') ?></dt><dd>#<?= e($session['id']) ?> · <?= te($session['status']) ?><br><?= e(date('d M Y, H:i', $session['start'])) ?> – <?= e(date('d M Y, H:i', $session['end'])) ?> MYT</dd></div>
                      <?php endif; ?>
                      <?php if (!empty($fine['observation'])): ?>
                        <div><dt><?= te('On-site observation') ?></dt><dd><?= e($fine['observation']) ?></dd></div>
                      <?php endif; ?>
                      <?php if (!empty($fine['photo_version'])): ?>
                        <div><dt><?= te('Compound evidence photo') ?></dt><dd><a href="api/fine-photo.php?id=<?= e($fine['id']) ?>" target="_blank" rel="noopener noreferrer"><?= te('Open compound photo in a new tab') ?></a></dd></div>
                      <?php endif; ?>
                    <?php else: ?>
                      <div><dt><?= te('MyPark check at issuance') ?></dt><dd><?= te('No parking check was recorded.') ?></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($fine['notes'])): ?>
                      <div><dt><?= te('Notes') ?></dt><dd><?= e($fine['notes']) ?></dd></div>
                    <?php endif; ?>
                  </dl>
              </details>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="compound-record-empty"><?= te($filterError !== '' ? 'Correct the filters to see matching compounds.' : $view['empty']) ?></p>
      <?php endif; ?>
    <?php ajax_table_end($view); ?>
  </section>
</div>
<?php if (!$isSuperAdmin) require __DIR__ . '/date-range-dialog.php'; ?>
<?php foot(false); ?>
