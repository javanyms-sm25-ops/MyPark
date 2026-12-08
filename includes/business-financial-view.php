<?php
$money = 'business_money';
$period = $reportFilter['mode'];
$metrics = $reportActivity === null ? business_metrics($scope, $reportNow) : business_period_metrics($reportActivity, $money);
$reportQuery = ['tab' => 'reports', 'scope' => $scope, 'period' => $period, 'date' => $reportFilter['value']];
$maximum = $reportActivity === null ? 0 : max(...array_column($reportActivity, 'payments'), ...array_column($reportActivity, 'refunds'));
$tick = max(25, (int)ceil($maximum / 100) * 25);
$chartMaximum = $tick * 4;
$total = $reportActivity === null ? 0 : array_sum(array_column($reportActivity, 'payments'));
$hasActivity = $reportActivity !== null && ($total > 0 || array_sum(array_column($reportActivity, 'refund_count')) > 0);
?>
<section class="business-surface business-report-card">
    <header class="business-report-heading">
        <h2><span class="business-icon"><?= $priceIcon('chart') ?></span><?= te('Recorded activity') ?></h2>
        <div class="business-report-downloads" role="group" aria-label="<?= te('Download financial report') ?>">
            <?php foreach (['pdf' => 'Download PDF', 'xlsx' => 'Download Excel'] as $format => $label): ?>
                <a class="btn <?= $format === 'xlsx' ? 'btn-secondary' : '' ?>" download href="<?= e(mypark_page_url($businessPage . '?' . http_build_query($reportQuery + ['export' => $format]))) ?>"><?= te($label) ?></a>
            <?php endforeach; ?>
        </div>
    </header>
    <p class="business-report-period"><strong><?= e($reportFilter['label']) ?><?php if ($period !== 'all'): ?> · MYT<?php endif; ?></strong></p>
    <p class="business-note"><?= te($period === 'all' ? BUSINESS_REPORT_PERIOD : 'Payments use the original payment date. Wallet refunds use the date credited.') ?></p>
    <dl class="business-results">
        <?php foreach ($metrics as $label => $value): ?><div><dt><?= te($label) ?></dt><dd><?= e($value) ?></dd></div><?php endforeach; ?>
    </dl>
    <?php if ($reportActivity !== null): ?>
    <section class="business-activity" aria-labelledby="business-activity-title">
    <h3 id="business-activity-title"><?= te(match ($period) {
        'day' => 'Hourly parking activity', 'year' => 'Monthly parking activity', default => 'Daily parking activity',
    }) ?></h3>
    <?php if (!$hasActivity): ?>
        <p class="business-note business-chart-empty"><?= te('No parking payments or wallet refunds in this period.') ?></p>
    <?php else: ?>
    <div class="business-chart-legend">
        <span><i></i><?= te('Parking payments') ?></span>
        <span><i></i><?= te('Refunds to wallet') ?></span>
    </div>
    <div class="business-chart-layout">
        <div class="business-chart-scale" aria-hidden="true">
            <?php for ($line = 4; $line >= 0; --$line): ?><span><?= e($money($tick * $line)) ?></span><?php endfor; ?>
        </div>
        <div class="business-bars-scroll" role="region" aria-label="<?= te('Parking activity chart') ?>" tabindex="0">
        <div class="business-bars" style="--bucket-count:<?= count($reportActivity) ?>">
            <?php foreach ($reportActivity as $bucket): ?>
                <div class="business-bar-point" tabindex="0" aria-label="<?= e($bucket['detail'] . ' · ' . t('Parking payments') . ' ' . $money($bucket['payments']) . ' · ' . t('Refunds to wallet') . ' ' . $money($bucket['refunds'])) ?>">
                    <span class="business-bar-track" aria-hidden="true">
                        <span style="--amount:<?= 100 * $bucket['payments'] / $chartMaximum ?>%"></span>
                        <span style="--amount:<?= 100 * $bucket['refunds'] / $chartMaximum ?>%"></span>
                    </span>
                    <span><?= e($bucket['label']) ?></span>
                    <span class="business-bar-tip" aria-hidden="true">
                        <strong><?= e($bucket['detail']) ?></strong>
                        <span><?= te('Parking payments') ?> <?= e($money($bucket['payments'])) ?></span>
                        <span><?= te('Refunds to wallet') ?> <?= e($money($bucket['refunds'])) ?></span>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    </div>
    <?php if ($period === 'year' && $total > 0): ?>
        <div class="business-pie-panel">
            <h3><?= te('Share of annual parking payments') ?></h3>
            <?php
            $segments = $legend = [];
            $start = 0;
            foreach ($reportActivity as $index => $bucket) {
                if (!$bucket['payments']) continue;
                $end = $start + 100 * $bucket['payments'] / $total;
                $color = BUSINESS_CHART_COLORS[$index];
                $segments[] = sprintf('%s %.6F%% %.6F%%', $color, $start, $end);
                $legend[] = [$bucket, $color];
                $start = $end;
            }
            ?>
            <div class="business-pie-layout">
                <div class="business-pie" style="background:conic-gradient(<?= e(implode(', ', $segments)) ?>)" aria-hidden="true"></div>
                <ul class="business-chart-legend">
                    <?php foreach ($legend as [$bucket, $color]): ?>
                        <li style="--swatch:<?= e($color) ?>"><i></i><?= e($bucket['label']) ?> <strong><?= e($money($bucket['payments'])) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
    <?php endif; ?>
    <details class="business-activity-data">
        <summary><?= te('View activity by period') ?></summary>
        <div class="business-activity-table" role="region" aria-label="<?= te('Parking activity data') ?>" tabindex="0">
            <table>
                <thead><tr><?php foreach (BUSINESS_ACTIVITY_COLUMNS as $column): ?><th scope="col"><?= te($column) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                    <?php foreach ($reportActivity as $bucket): ?>
                    <tr id="activity-<?= e($bucket['label']) ?>"><th scope="row"><?= e($bucket['detail']) ?></th><td><?= e($money($bucket['payments'])) ?></td>
                    <td><?= e($money($bucket['refunds'])) ?></td><td><?= e($bucket['count']) ?></td><td><?= e($bucket['refund_count']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
    </section>
    <?php endif; ?>

</section>
