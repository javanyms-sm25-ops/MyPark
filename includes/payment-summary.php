<?php
// Both views restrict payment reporting to Super Admin.
if (($actor['role'] ?? '') !== 'superadmin') return;

$standalonePaymentSummary = $standalonePaymentSummary ?? false;
$paymentPage = $standalonePaymentSummary ? 'superadmin/payment-summary.php' : 'superadmin/dashboard.php';
$headingTag = $standalonePaymentSummary ? 'h1' : 'h2';

$db = mypark_database();
$workspace = MyParkData::workspace();
$today = new DateTimeImmutable('today');
$thisYear = (int)$today->format('Y');
$thisMonth = (int)$today->format('n');
$recentStartYear = $thisYear - 9;
$labels = ['parking' => 'Parking sessions', 'compound' => 'Compounds', 'pass' => 'Parking passes'];

try {
    $query = $db->prepare('SELECT MIN(paid_at), COUNT(*) - COUNT(paid_at) FROM payment_records WHERE workspace_id = ?');
    $query->execute([$workspace]);
    [$oldest, $undated] = $query->fetch(PDO::FETCH_NUM);
    // Offer ten calendar years even when empty, and keep older recorded payments accessible.
    $firstYear = $oldest === null ? $recentStartYear : min($recentStartYear, (int)date('Y', (int)$oldest));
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
    $monthlyPayments = array_fill(1, 12, 0);
    if ($standalonePaymentSummary && $yearTotal > 0) {
        // Use the same MYT boundaries and end date as the report totals.
        $monthCases = [];
        $monthEnds = [];
        for ($number = 1; $number < 12; $number++) {
            $monthCases[] = 'WHEN paid_at < ? THEN ' . $number;
            $monthEnds[] = $yearStart->setDate($year, $number + 1, 1)->getTimestamp();
        }
        $monthBucket = 'CASE ' . implode(' ', $monthCases) . ' ELSE 12 END';
        $query = $db->prepare("SELECT $monthBucket AS month_number, SUM(amount_cents)
            FROM payment_records WHERE workspace_id = ? AND paid_at >= ? AND paid_at < ? GROUP BY month_number");
        $query->execute([...$monthEnds, $workspace, $yearStart->getTimestamp(), $yearEnd->getTimestamp()]);
        $monthlyPayments = array_replace($monthlyPayments, $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }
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
    echo '<section class="ops-panel ops-payments" id="payment-summary"><' . $headingTag . '>' . te('Payment summary')
        . '</' . $headingTag . '><p role="alert">' . te('Payment records are temporarily unavailable.') . '</p></section>';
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
  data-payment-refresh-url="<?= e($paymentPage . '?' . $refreshQuery) ?>">
  <div class="ops-payments__header">
    <div>
      <<?= $headingTag ?> id="payment-summary-heading"><?= te('Payment summary') ?></<?= $headingTag ?>>
      <p class="muted"><?= te('See how much MyPark recorded from parking, compounds and passes.') ?></p>
    </div>
    <div class="ops-payments__refresh" data-payment-refresh-status hidden>
      <span class="ops-count"><?= te('Updates every minute') ?></span>
      <small><?= te('Last checked') ?> <time data-payment-last-checked datetime="<?= e($checkedAt->format(DATE_ATOM)) ?>"><?= e($checkedAt->format('H:i:s')) ?></time> MYT</small>
    </div>
  </div>

  <form class="ops-payments__filters" method="get" action="<?= e($paymentPage . '#payment-summary') ?>">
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
            $paymentPage . '?' . http_build_query($paymentOptions + ['payment_page' => $number]) . '#payment-history'); ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($standalonePaymentSummary): ?>
    <?php
    $chartPeak = max($monthlyPayments);
    $chartHasPayments = $chartPeak > 0;
    $step = max(1, (int)ceil($chartPeak / 4));
    $magnitude = 10 ** (int)floor(log10($step));
    $step = (int)ceil($step / $magnitude) * $magnitude;
    $chartMax = $step * 4;
    ?>
    <section class="ops-payments__chart" aria-labelledby="payment-chart-heading">
      <h3 id="payment-chart-heading"><?= te('Monthly payments') ?> · <?= e($year) ?></h3>
      <?php if (!$chartHasPayments): ?>
        <p class="muted ops-payments__note"><?= te('No payments recorded in {year}.', ['year' => $year]) ?></p>
      <?php endif; ?>
      <div class="ops-payments__chart-scroll" role="region" aria-labelledby="payment-chart-heading" tabindex="0">
        <div class="ops-payments__chart-layout"<?= $chartHasPayments ? '' : ' data-empty' ?>>
          <div class="ops-payments__chart-scale" aria-hidden="true">
            <?php if ($chartHasPayments): ?>
              <?php for ($tick = $chartMax; $tick > 0; $tick -= $step): ?>
                <span><?= e($money($tick)) ?></span>
              <?php endfor; ?>
            <?php endif; ?>
            <span><?= e($money(0)) ?></span>
          </div>
          <ol class="ops-payments__chart-months" role="list">
            <?php foreach ($monthlyPayments as $number => $amount):
                $date = $yearStart->setDate($year, $number, 1);
                $label = $monthLabel($date) . ' ' . $year;
                $shortLabel = current_language() === 'zh-Hans' ? $monthLabel($date) : t($date->format('M'));
                $amountLabel = $money((int)$amount);
                $monthUrl = $paymentPage . '?' . http_build_query([
                    'payment_year' => $year, 'payment_month' => $number, 'payment_history' => 'month',
                ]) . '#payment-summary';
            ?>
              <li>
                <a href="<?= e($monthUrl) ?>" aria-label="<?= e($label . ' · ' . $amountLabel) ?>"<?= $number === $month ? ' aria-current="true"' : '' ?>>
                  <span class="ops-payments__chart-track" aria-hidden="true">
                    <span class="ops-payments__chart-bar" style="--bar-height: <?= e(number_format(100 * $amount / $chartMax, 4, '.', '')) ?>%"></span>
                    <span class="ops-payments__chart-tooltip"><span><?= e($label) ?></span><strong><?= e($amountLabel) ?></strong></span>
                  </span>
                  <span class="ops-payments__chart-label" aria-hidden="true"><?= e($shortLabel) ?></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ol>
        </div>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php if (!$paymentFragment): ?>
</section>
<?php endif; ?>
