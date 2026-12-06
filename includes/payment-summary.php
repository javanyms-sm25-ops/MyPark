<?php
// The dashboard only renders this section for Super Admin.
if (($actor['role'] ?? '') !== 'superadmin') return;

$db = mypark_database();
$workspace = MyParkData::workspace();
$today = new DateTimeImmutable('today');
$thisYear = (int)$today->format('Y');
$thisMonth = (int)$today->format('n');
$labels = ['parking' => 'Parking sessions', 'compound' => 'Compounds', 'pass' => 'Parking passes'];

try {
    $query = $db->prepare('SELECT MIN(paid_at), COUNT(*) - COUNT(paid_at) FROM payment_records WHERE workspace_id = ?');
    $query->execute([$workspace]);
    [$oldest, $undated] = $query->fetch(PDO::FETCH_NUM);
    $firstYear = $oldest === null ? $thisYear : min($thisYear, (int)date('Y', (int)$oldest));
    $year = filter_var($_GET['payment_year'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => $firstYear, 'max_range' => $thisYear]]) ?: $thisYear;
    $month = filter_var($_GET['payment_month'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 12]]) ?: $thisMonth;
    $yearlyHistory = ($_GET['payment_history'] ?? '') === 'year';
    $yearStart = $today->setDate($year, 1, 1);
    $monthStart = $today->setDate($year, $month, 1);
    $monthEnd = $monthStart->modify('+1 month');
    $yearEnd = $yearStart->modify('+1 year');
    // The report counts the date the payment was made, including pass prepayments.
    $rangeEnd = $today->modify('+1 day');
    if ($rangeEnd < $monthEnd) $monthEnd = $rangeEnd;
    if ($rangeEnd < $yearEnd) $yearEnd = $rangeEnd;
    $query = $db->prepare('SELECT payment_type, SUM(amount_cents) AS yearly,
        SUM(CASE WHEN paid_at >= ? AND paid_at < ? THEN amount_cents ELSE 0 END) AS monthly,
        COUNT(*) AS yearly_count, SUM(paid_at >= ? AND paid_at < ?) AS monthly_count
        FROM payment_records WHERE workspace_id = ? AND paid_at >= ? AND paid_at < ? GROUP BY payment_type');
    $monthBounds = [$monthStart->getTimestamp(), $monthEnd->getTimestamp()];
    $query->execute([...$monthBounds, ...$monthBounds, $workspace, $yearStart->getTimestamp(), $yearEnd->getTimestamp()]);
    $breakdown = $query->fetchAll(PDO::FETCH_UNIQUE);
    $monthTotal = array_sum(array_column($breakdown, 'monthly'));
    $yearTotal = array_sum(array_column($breakdown, 'yearly'));
    $count = array_sum(array_column($breakdown, $yearlyHistory ? 'yearly_count' : 'monthly_count'));
    $pageSize = 10;
    $pages = max(1, (int)ceil($count / $pageSize));
    $pageRequest = filter_var($_GET['payment_page'] ?? null, FILTER_VALIDATE_INT);
    $page = min($pages, max(1, (int)$pageRequest));
    $offset = ($page - 1) * $pageSize;
    $query = $db->prepare('SELECT payment_type, reference_label, amount_cents, paid_at
        FROM payment_records WHERE workspace_id = ? AND paid_at >= ? AND paid_at < ?
        ORDER BY paid_at DESC, payment_type, source_id LIMIT ' . $pageSize . ' OFFSET ' . $offset);
    $query->execute([$workspace, ...($yearlyHistory ? [$yearStart->getTimestamp(), $yearEnd->getTimestamp()] : $monthBounds)]);
    $payments = $query->fetchAll();
} catch (PDOException $error) {
    error_log('MyPark payment summary error: ' . $error->getCode());
    if ($paymentFragment) {
        http_response_code(503);
        return;
    }
    echo '<section class="ops-panel ops-payments" id="payment-summary"><h2>' . te('Payment summary')
        . '</h2><p role="alert">' . te('Payment records are temporarily unavailable.') . '</p></section>';
    return;
}

$money = static fn(int $cents): string => 'RM ' . number_format($cents / 100, 2);
$monthLabel = static fn(DateTimeImmutable $date): string => t($date->format('F'));
$monthPeriod = $monthLabel($monthStart) . ' ' . $year;
$historyPeriod = $yearlyHistory ? (string)$year : $monthPeriod;
$paymentOptions = ['payment_year' => $year, 'payment_month' => $month, 'payment_history' => $yearlyHistory ? 'year' : 'month'];
$refreshQuery = http_build_query($paymentOptions + ['payment_fragment' => '1', 'payment_page' => $page]);
$checkedAt = new DateTimeImmutable();
?>
<?php if (!$paymentFragment): ?>
<section class="ops-panel ops-payments" id="payment-summary" aria-labelledby="payment-summary-heading"
  data-payment-refresh-url="<?= e('superadmin/dashboard.php?' . $refreshQuery) ?>">
  <div class="ops-payments__header">
    <div>
      <h2 id="payment-summary-heading"><?= te('Payment summary') ?></h2>
      <p class="muted"><?= te('See how much MyPark recorded from parking, compounds and passes.') ?></p>
    </div>
    <div class="ops-payments__refresh" data-payment-refresh-status hidden>
      <span class="ops-count"><?= te('Updates every minute') ?></span>
      <small><?= te('Last checked') ?> <time data-payment-last-checked datetime="<?= e($checkedAt->format(DATE_ATOM)) ?>"><?= e($checkedAt->format('H:i:s')) ?></time> MYT</small>
    </div>
  </div>

  <form class="ops-payments__filters" method="get" action="superadmin/dashboard.php#payment-summary">
    <label><?= te('Year') ?>
      <select name="payment_year">
        <?php for ($choice = $thisYear; $choice >= $firstYear; $choice--): ?>
          <option value="<?= $choice ?>"<?= $choice === $year ? ' selected' : '' ?>><?= $choice ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <label><?= te('Month') ?>
      <select name="payment_month">
        <?php for ($choice = 1; $choice <= 12; $choice++): ?>
          <option value="<?= $choice ?>"<?= $choice === $month ? ' selected' : '' ?>><?= e($monthLabel($monthStart->setDate($year, $choice, 1))) ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <label><?= te('Payment history') ?>
      <select name="payment_history">
        <option value="month"<?= !$yearlyHistory ? ' selected' : '' ?>><?= te('Selected month') ?></option>
        <option value="year"<?= $yearlyHistory ? ' selected' : '' ?>><?= te('Selected year') ?></option>
      </select>
    </label>
    <button type="submit"><?= te('Update summary') ?></button>
  </form>
  <p class="ops-payments__note" data-payment-refresh-error role="status" hidden><?= te('Could not refresh payments. Showing the last available totals.') ?></p>
<?php endif; ?>

<div class="ops-payments__results" data-payment-results data-checked-at="<?= e($checkedAt->format(DATE_ATOM)) ?>"
  data-checked-time="<?= e($checkedAt->format('H:i:s')) ?>">
  <dl class="ops-payments__totals">
    <div><dt><?= te('Monthly total') ?></dt><dd class="ops-payments__amount"><?= e($money($monthTotal)) ?></dd>
      <dd class="muted"><?= e($monthPeriod) ?></dd></div>
    <div><dt><?= te('Yearly total') ?></dt><dd class="ops-payments__amount"><?= e($money($yearTotal)) ?></dd>
      <dd class="muted"><?= $year === $thisYear ? te('{year} so far', ['year' => $year]) : e($year) ?></dd></div>
  </dl>

  <div class="ops-payments__table" role="region" aria-label="<?= te('Payments by type') ?>" tabindex="0">
    <table>
      <thead><tr><th scope="col"><?= te('Payments by type') ?></th><th scope="col"><?= e($monthPeriod) ?></th><th scope="col"><?= e($year) ?></th></tr></thead>
      <tbody>
      <?php foreach ($labels as $type => $label): ?>
        <tr><th scope="row"><?= te($label) ?></th><td><?= e($money($breakdown[$type]['monthly'] ?? 0)) ?></td>
          <td><?= e($money($breakdown[$type]['yearly'] ?? 0)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <p class="ops-payments__note muted"><?= te('Top-ups are excluded to avoid counting the same money twice. Totals include payments recorded in MyPark, including test wallet payments, and do not subtract expenses.') ?></p>
  <?php if ($undated > 0): ?>
    <p class="ops-payments__note muted"><?= te('{count} older payment records have no usable payment date. They are saved in the database and excluded from period totals.', ['count' => $undated]) ?></p>
  <?php endif; ?>

  <div id="payment-history" class="ops-payments__history">
    <div class="ops-payments__header">
      <div>
        <h3><?= te('Payment history') ?> · <?= e($historyPeriod) ?></h3>
        <p class="muted"><?= te('Payment records are read-only and kept after cancellation or voiding.') ?></p>
      </div>
    </div>
    <?php if (!$payments): ?>
      <p class="ops-payments__empty"><?= te('No payments were recorded for this period.') ?></p>
    <?php else: ?>
      <div class="ops-payments__table" role="region" aria-label="<?= te('Payment history') ?>" tabindex="0">
        <table>
          <thead><tr><th scope="col"><?= te('Payment date') ?></th><th scope="col"><?= te('Payment type') ?></th>
            <th scope="col"><?= te('Reference') ?></th><th scope="col"><?= te('Amount paid') ?></th></tr></thead>
          <tbody<?= !$paymentFragment && $pages > 1 && $pageRequest === $page ? ' class="ajax-table-rows-slide-in"' : '' ?>>
            <?php foreach ($payments as $payment): ?>
              <tr><td><?= e(date('d M Y, H:i', $payment['paid_at'])) ?></td><td><?= te($labels[$payment['payment_type']]) ?></td>
                <td><?= e($payment['reference_label']) ?></td><td><?= e($money($payment['amount_cents'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="ops-payments__footer">
        <span class="muted"><?= te('Showing {first}–{last} of {total} results', [
            'first' => $offset + 1, 'last' => $offset + count($payments), 'total' => $count,
        ]) ?></span>
        <?php if ($pages > 1) pagination_nav($page, $pages, static fn(int $number): string =>
            'superadmin/dashboard.php?' . http_build_query($paymentOptions + ['payment_page' => $number]) . '#payment-history'); ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php if (!$paymentFragment): ?>
</section>
<?php endif; ?>
