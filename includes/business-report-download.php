<?php

function business_download_report(string $format, int $scope, string $location, int $now, array $filter, ?array $activity): void {
    $title = t('Financial reports');
    $generated = date('Y-m-d H:i:s', $now);
    $period = $activity === null ? t(BUSINESS_REPORT_PERIOD) : $filter['label'] . ' MYT';
    $filename = 'mypark-financial-report-' . ($scope ? 'location-' . $scope : 'all-locations') . '-' . ($activity === null ? 'all-time' : $filter['value']);

    if ($format === 'pdf') {
        require_once __DIR__ . '/business-report-charts-pdf.php';
        $pdf = new MyParkFinancialPdf($title, $generated . ' MYT  |  ' . $period, t('Private financial report'));
        $pdf->AddPage();
        $rows = [[t('Parking location'), $location]];
        $metrics = $activity === null ? business_metrics($scope, $now) : business_period_metrics($activity, 'business_money');
        foreach ($metrics as $label => $value) {
            $rows[] = [t($label), $value];
        }
        $pdf->table(t('Recorded activity'), [t('Measure'), t('Value')], $rows, [123, 150]);
        if ($activity !== null) {
            $pdf->activityCharts($activity, $filter['mode'] === 'year');
            $pdf->AddPage();
            $data = array_map(static fn(array $bucket): array => [
                $bucket['detail'], business_money($bucket['payments']), business_money($bucket['refunds']),
                $bucket['count'], $bucket['refund_count'],
            ], $activity);
            $pdf->table(t('Parking activity data'), array_map('t', BUSINESS_ACTIVITY_COLUMNS), $data, [53, 55, 55, 55, 55]);
        }
        $content = $pdf->Output('S');
        $valid = str_starts_with($content, '%PDF-');
        $contentType = 'application/pdf';
    } else {
        require_once __DIR__ . '/business-report-charts-xlsx.php';
        $rows = [
            [attendance_xlsx_header($title), attendance_xlsx_header('MyPark Sabah')],
            [attendance_xlsx_text(t('Parking location')), attendance_xlsx_text($location)],
            [attendance_xlsx_text(t('Generated at (MYT)')), attendance_xlsx_datetime($generated)],
            [attendance_xlsx_text(t('Reporting period')), attendance_xlsx_text($period)],
            ['', ''],
            [attendance_xlsx_header(t('Measure')), attendance_xlsx_header(t('Value'))],
        ];
        $money = static fn(int $cents): string => attendance_xlsx_number($cents / 100, '[$RM]#,##0.00');
        $metrics = $activity === null ? business_metrics($scope, $now, $money) : business_period_metrics($activity, $money);
        foreach ($metrics as $label => $value) {
            $rows[] = [attendance_xlsx_text(t($label)), is_string($value) && !str_starts_with($value, '<style ') ? attendance_xlsx_text($value) : $value];
        }
        $book = new MyParkFinancialWorkbook();
        $book->setTitle($title)->setAuthor('MyPark Sabah');
        $book->addSheet($rows, 'Summary')->freezePanes('A7')->setColWidth('A', 50)->setColWidth('B', 90);
        if ($activity !== null) {
            $data = array_map(static fn(array $bucket): array => [
                attendance_xlsx_text($bucket['detail']), $money($bucket['payments']), $money($bucket['refunds']),
                $bucket['count'], $bucket['refund_count'],
            ], $activity);
            attendance_xlsx_add_table($book, 'Activity', array_map('t', BUSINESS_ACTIVITY_COLUMNS), $data, [25, 22, 22, 29, 22]);
            $book->addActivityCharts($activity, $filter['mode'] === 'year' && array_sum(array_column($activity, 'payments')) > 0);
        }
        $content = (string)$book;
        $valid = str_starts_with($content, "PK\x03\x04");
        $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    if (!$valid) throw new RuntimeException('Could not generate financial report.');
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '.' . $format . '"');
    header('Content-Length: ' . strlen($content));
    header('X-Content-Type-Options: nosniff');
    echo $content;
}
