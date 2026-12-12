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
    $historyLabels = ['day' => 'By day', 'month' => 'By month', 'year' => 'By year'];
    $historyMode = $_GET['payment_history'] ?? '';
    if (!is_string($historyMode) || !isset($historyLabels[$historyMode])) $historyMode = 'month';
    $yearStart = $today->setDate($year, 1, 1);
    $monthStart = $today->setDate($year, $month, 1);
    $firstDate = $today->setDate($firstYear, 1, 1);
    $dateInput = $_GET['payment_date'] ?? '';
    $day = is_string($dateInput) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $dateInput)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $dateInput) : false;
    if (!$day || $day->format('Y-m-d') !== $dateInput || $day < $firstDate || $day > $today) {
        $day = min($monthStart->modify('last day of this month'), $today);
    }
    $monthEnd = $monthStart->modify('+1 month');
    $yearEnd = $yearStart->modify('+1 year');
    // The report counts the date the payment was made, including pass prepayments.
    $rangeEnd = $today->modify('+1 day');
    if ($rangeEnd < $monthEnd) $monthEnd = $rangeEnd;
    if ($rangeEnd < $yearEnd) $yearEnd = $rangeEnd;
    $query = $db->prepare('SELECT payment_type, SUM(amount_cents) AS yearly,
        SUM(CASE WHEN paid_at >= ? AND paid_at < ? THEN amount_cents ELSE 0 END) AS monthly
        FROM payment_records WHERE workspace_id = ? AND paid_at >= ? AND paid_at < ? GROUP BY payment_type');
    $monthBounds = [$monthStart->getTimestamp(), $monthEnd->getTimestamp()];
    $query->execute([...$monthBounds, $workspace, $yearStart->getTimestamp(), $yearEnd->getTimestamp()]);
    $breakdown = $query->fetchAll(PDO::FETCH_UNIQUE);
    $monthTotal = array_sum(array_column($breakdown, 'monthly'));
    $yearTotal = array_sum(array_column($breakdown, 'yearly'));
    [$historyStart, $historyEnd, $bucketInterval] = match ($historyMode) {
        'day' => [$day, $day->modify('+1 day'), new DateInterval('PT1H')],
        'year' => [$yearStart, $yearEnd, new DateInterval('P1M')],
        default => [$monthStart, $monthEnd, new DateInterval('P1D')],
    };
    $historyBounds = [$historyStart->getTimestamp(), $historyEnd->getTimestamp()];
    $historyBuckets = [];
    $historyTotal = $count = 0;
    if ($historyStart < $historyEnd) {
        $cases = $bucketEnds = [];
        foreach (new DatePeriod($historyStart, $bucketInterval, $historyEnd) as $date) {
            $historyBuckets[] = ['date' => $date, 'amount' => 0];
            $cases[] = 'WHEN paid_at < ? THEN ' . (count($historyBuckets) - 1);
            $bucketEnds[] = $date->add($bucketInterval)->getTimestamp();
        }
        // The final bucket is bounded by the WHERE clause, as is the transaction table.
        array_pop($cases);
        array_pop($bucketEnds);
        $bucket = $cases ? 'CASE ' . implode(' ', $cases) . ' ELSE ' . (count($historyBuckets) - 1) . ' END' : '0';
        $query = $db->prepare("SELECT $bucket AS period_bucket, COUNT(*) AS payments, SUM(amount_cents) AS amount
            FROM payment_records WHERE workspace_id = ? AND paid_at >= ? AND paid_at < ? GROUP BY period_bucket");
        $query->execute([...$bucketEnds, $workspace, ...$historyBounds]);
        foreach ($query->fetchAll() as $row) {
            $historyBuckets[(int)$row['period_bucket']]['amount'] = (int)$row['amount'];
            $count += (int)$row['payments'];
            $historyTotal += (int)$row['amount'];
        }
    }
    $pageSize = 10;
    $pages = max(1, (int)ceil($count / $pageSize));
    $pageRequest = filter_var($_GET['payment_page'] ?? null, FILTER_VALIDATE_INT);
    $page = min($pages, max(1, (int)$pageRequest));
    $offset = ($page - 1) * $pageSize;
    $query = $db->prepare('SELECT payment_type, reference_label, amount_cents, paid_at
        FROM payment_records WHERE workspace_id = ? AND paid_at >= ? AND paid_at < ?
        ORDER BY paid_at DESC, payment_type, source_id LIMIT ' . $pageSize . ' OFFSET ' . $offset);
    $query->execute([$workspace, ...$historyBounds]);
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
$historyPeriod = match ($historyMode) {
    'day' => $day->format('j') . ' ' . $monthLabel($day) . ' ' . $day->format('Y'),
    'year' => (string)$year,
    default => $monthPeriod,
};
$paymentOptions = ['payment_year' => $year, 'payment_month' => $month, 'payment_history' => $historyMode];
if ($historyMode === 'day') $paymentOptions['payment_date'] = $day->format('Y-m-d');
$refreshQuery = http_build_query($paymentOptions + ['payment_fragment' => '1', 'payment_page' => $page]);
$historyChartTitle = match ($historyMode) {
    'day' => 'Payments by hour',
    'year' => 'Monthly payments',
    default => 'Daily payments',
};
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
      <select name="payment_year" data-select-search="off">
        <?php for ($choice = $thisYear; $choice >= $firstYear; $choice--): ?>
          <option value="<?= $choice ?>"<?= $choice === $year ? ' selected' : '' ?>><?= $choice ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <label><?= te('Month') ?>
      <select name="payment_month" data-select-search="off">
        <?php for ($choice = 1; $choice <= 12; $choice++): ?>
          <option value="<?= $choice ?>"<?= $choice === $month ? ' selected' : '' ?>><?= e($monthLabel($monthStart->setDate($year, $choice, 1))) ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <input type="hidden" name="payment_history" value="<?= e($historyMode) ?>">
    <?php if ($historyMode === 'day'): ?>
      <input type="hidden" name="payment_date" value="<?= e($paymentOptions['payment_date']) ?>">
    <?php endif; ?>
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

  <div id="payment-history" class="ops-payments__history" data-payment-page="<?= $page ?>" hidden>
    <div class="ops-payments__header">
      <div>
        <h3><?= te('Payment history') ?></h3>
        <p class="muted"><?= te('Payment records are read-only and kept after cancellation or voiding.') ?></p>
      </div>
    </div>
    <div class="ops-payments__period">
      <nav class="ops-payments__period-switch" aria-label="<?= te('Payment history period') ?>">
        <?php foreach ($historyLabels as $mode => $label): ?>
          <a class="btn btn-secondary" href="<?= e($paymentPage . '?' . http_build_query(array_replace(
              $paymentOptions, ['payment_history' => $mode])) . '#payment-history') ?>"
            <?= $mode === $historyMode ? 'aria-current="true"' : '' ?>><?= te($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <form class="ops-payments__filters" method="get" action="<?= e($paymentPage . '#payment-history') ?>">
        <input type="hidden" name="payment_history" value="<?= e($historyMode) ?>">
        <?php if ($historyMode === 'day'): ?>
          <input type="hidden" name="payment_year" value="<?= $year ?>">
          <input type="hidden" name="payment_month" value="<?= $month ?>">
          <?php $adjacentDays = ['Previous day' => $day->modify('-1 day'), 'Next day' => $day->modify('+1 day')]; ?>
          <label><?= te('Date') ?>
            <input type="date" name="payment_date" min="<?= e($firstDate->format('Y-m-d')) ?>"
                   max="<?= e($today->format('Y-m-d')) ?>" value="<?= e($day->format('Y-m-d')) ?>" required>
          </label>
        <?php else: ?>
          <label><?= te('Year') ?>
            <select name="payment_year" data-select-search="off">
              <?php for ($choice = $thisYear; $choice >= $firstYear; $choice--): ?>
                <option value="<?= $choice ?>"<?= $choice === $year ? ' selected' : '' ?>><?= $choice ?></option>
              <?php endfor; ?>
            </select>
          </label>
          <?php if ($historyMode === 'month'): ?>
            <label><?= te('Month') ?>
              <select name="payment_month" data-select-search="off">
                <?php for ($choice = 1; $choice <= 12; $choice++): ?>
                  <option value="<?= $choice ?>"<?= $choice === $month ? ' selected' : '' ?>><?= e($monthLabel($monthStart->setDate($year, $choice, 1))) ?></option>
                <?php endfor; ?>
              </select>
            </label>
          <?php else: ?>
            <input type="hidden" name="payment_month" value="<?= $month ?>">
          <?php endif; ?>
        <?php endif; ?>
        <button class="btn btn-secondary" type="submit"><?= te('View payments') ?></button>
        <?php if ($historyMode === 'day'): ?>
          <nav class="ops-payments__day-navigation" aria-label="<?= te('Browse payment dates') ?>">
            <?php foreach ($adjacentDays as $label => $date): ?>
              <?php if ($date >= $firstDate && $date <= $today): ?>
                <a class="btn btn-secondary" href="<?= e($paymentPage . '?' . http_build_query(array_replace(
                    $paymentOptions, ['payment_date' => $date->format('Y-m-d')])) . '#payment-history') ?>"><?= te($label) ?></a>
              <?php endif; ?>
            <?php endforeach; ?>
          </nav>
        <?php endif; ?>
      </form>
    </div>
    <div class="ops-payments__header ops-payments__period-total">
      <strong><?= e($historyPeriod) ?> <small class="muted">MYT</small></strong>
      <span><?= te('Total for this period') ?> <strong><?= e($money($historyTotal)) ?></strong></span>
    </div>
    <?php if ($historyTotal > 0): ?>
      <?php
      $peak = max(array_column($historyBuckets, 'amount'));
      $step = max(1, (int)ceil($peak / 4));
      $magnitude = 10 ** (int)floor(log10($step));
      $step = (int)ceil($step / $magnitude) * $magnitude;
      $chartMax = $step * 4;
      ?>
      <section class="ops-payments__chart" aria-labelledby="payment-chart-heading" data-payment-chart>
        <div class="ops-payments__header">
          <h4 id="payment-chart-heading"><?= te($historyChartTitle) ?></h4>
        </div>
        <div class="ops-payments__chart-scroll" role="region" aria-labelledby="payment-chart-heading" tabindex="0" data-payment-chart-scroll>
          <div class="ops-payments__chart-layout" data-period="<?= e($historyMode) ?>" style="--bucket-count: <?= count($historyBuckets) ?>">
            <div class="ops-payments__chart-scale" aria-hidden="true">
              <?php for ($tick = $chartMax; $tick >= 0; $tick -= $step): ?>
                <span><?= e($money($tick)) ?></span>
              <?php endfor; ?>
            </div>
            <ol class="ops-payments__chart-columns" role="list">
              <?php foreach ($historyBuckets as ['date' => $date, 'amount' => $amount]):
                  $shortLabel = match ($historyMode) {
                      'day' => $date->format('H:i'),
                      'year' => current_language() === 'zh-Hans' ? $monthLabel($date) : t($date->format('M')),
                      default => $date->format('j'),
                  };
                  $fullLabel = match ($historyMode) {
                      'day' => $shortLabel . '–' . $date->add($bucketInterval)->format('H:i') . ' MYT',
                      'year' => $monthLabel($date) . ' ' . $date->format('Y'),
                      default => $shortLabel . ' ' . $monthLabel($date) . ' ' . $date->format('Y'),
                  };
                  $pointLabel = $fullLabel . ' · ' . $money($amount);
                  $destination = $historyMode === 'year'
                      ? ['payment_history' => 'month', 'payment_month' => $date->format('n')]
                      : ['payment_history' => 'day', 'payment_date' => $date->format('Y-m-d')];
                  $barUrl = $paymentPage . '?' . http_build_query(array_replace($paymentOptions, $destination)) . '#payment-history';
              ?>
                <li>
                  <button type="button" class="ops-payments__chart-point" aria-label="<?= e($pointLabel) ?>"
                          aria-controls="payment-chart-popover" aria-expanded="false"
                          data-payment-point="<?= $date->getTimestamp() ?>" data-period-label="<?= e($fullLabel) ?>"
                          data-amount-label="<?= e($money($amount)) ?>"
                          <?php if ($historyMode !== 'day'): ?>data-payment-drilldown="<?= e($barUrl) ?>"<?php endif; ?>>
                    <span class="ops-payments__chart-track" aria-hidden="true">
                      <span class="ops-payments__chart-bar" style="--bar-height: <?= e(number_format(100 * $amount / $chartMax, 4, '.', '')) ?>%"></span>
                    </span>
                    <span class="ops-payments__chart-label" aria-hidden="true"><?= e($shortLabel) ?></span>
                  </button>
                </li>
              <?php endforeach; ?>
            </ol>
          </div>
        </div>
        <div class="ops-payments__chart-popover" id="payment-chart-popover" data-payment-chart-popover inert>
          <p data-payment-chart-period></p>
          <strong data-payment-chart-value></strong>
          <?php if ($historyMode !== 'day'): ?>
            <a class="btn btn-secondary" data-payment-chart-link><?= te('View transactions') ?></a>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>
    <div class="ops-payments__page-results" data-payment-page-results>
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
            $paymentPage . '?' . http_build_query($paymentOptions + ['payment_page' => $number]) . '#payment-history', ajax: true); ?>
      </div>
    <?php endif; ?>
    <p class="ops-payments__note" data-payment-page-error role="status" hidden><?= te('The table could not be updated.') ?></p>
    </div>
  </div>

</div>
<?php if (!$paymentFragment): ?>
</section>
<?php endif; ?>
