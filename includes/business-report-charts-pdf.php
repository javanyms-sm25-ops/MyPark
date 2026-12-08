<?php

require_once __DIR__ . '/attendance-export-pdf.php';

class MyParkFinancialPdf extends MyParkAttendancePdf {
    public function activityCharts(array $buckets, bool $year): void {
        $this->AddPage();
        $this->SetFont('Report', 'B', 11);
        $this->SetTextColor(18, 51, 91);
        $this->Cell(0, 7, 'Parking activity (RM)', 0, 1);
        if (!array_sum(array_column($buckets, 'count')) && !array_sum(array_column($buckets, 'refund_count'))) {
            $this->SetFont('Report', '', 9);
            $this->Cell(0, 6, 'No parking payments or wallet refunds in this period.', 0, 1);
            return;
        }
        $x = 31;
        $top = 51;
        $height = 51;
        $bottom = $top + $height;
        $width = 252;
        $step = max(100, (int)ceil(max(...array_column($buckets, 'payments'), ...array_column($buckets, 'refunds')) / 400) * 100);
        $ceiling = $step * 4;
        $this->SetFont('Report', '', 8);
        foreach (range(0, 4) as $tick) {
            $y = $bottom - $height * $tick / 4;
            $this->SetDrawColor(213, 226, 238);
            $this->Line($x, $y, $x + $width, $y);
            $this->SetXY(11, $y - 2);
            $this->Cell(19, 4, number_format($step * $tick / 100), 0, 0, 'R');
        }
        $column = $width / count($buckets);
        foreach ($buckets as $index => $bucket) {
            $left = $x + $index * $column;
            foreach (['payments' => [25, 69, 120], 'refunds' => [22, 125, 132]] as $key => $color) {
                $bar = $height * $bucket[$key] / $ceiling;
                $this->SetFillColor(...$color);
                if ($bar > 0) $this->Rect($left + $column * ($key === 'payments' ? .18 : .51), $bottom - $bar, $column * .3, $bar, 'F');
            }
            $this->SetXY($left, $bottom + 1);
            $label = count($buckets) === 24 ? substr($bucket['label'], 0, 2) : $bucket['label'];
            // Month names are kept in ASCII in the chart; localized labels remain in the data table.
            if ($year) $label = date('M', mktime(0, 0, 0, $index + 1, 1, 2000));
            $this->Cell($column, 4, $label, 0, 0, 'C');
        }
        $this->SetXY(30, $bottom + 7);
        $this->Cell(0, 5, 'Navy: Parking payments   |   Teal: Refunds to wallet', 0, 1);
        if (!$year || !($total = array_sum(array_column($buckets, 'payments')))) return;

        $this->SetXY(12, 119);
        $this->SetFont('Report', 'B', 11);
        $this->Cell(0, 6, 'Share of annual parking payments', 0, 1);
        $angle = -M_PI / 2;
        $line = 129;
        $this->SetFont('Report', '', 8);
        foreach ($buckets as $index => $bucket) {
            if (!$bucket['payments']) continue;
            $arc = 2 * M_PI * $bucket['payments'] / $total;
            $rgb = sscanf(BUSINESS_CHART_COLORS[$index], '#%2x%2x%2x');
            $this->SetFillColor(...$rgb);
            $segments = max(2, (int)ceil($arc * 16));
            $origin = $this->k * 57;
            $bottomOrigin = ($this->h - 156) * $this->k;
            $path = sprintf('%.3F %.3F m', $origin, $bottomOrigin);
            for ($point = 0; $point <= $segments; ++$point) {
                $a = $angle + $arc * $point / $segments;
                $path .= sprintf(' %.3F %.3F l', $origin + cos($a) * 28 * $this->k, $bottomOrigin - sin($a) * 28 * $this->k);
            }
            $this->_out($path . ' h f');
            $angle += $arc;
            $this->Rect(101, $line + 1, 3, 3, 'F');
            $this->SetXY(108, $line);
            $this->Cell(0, 5, date('M', mktime(0, 0, 0, $index + 1, 1, 2000)) . '   ' . business_money($bucket['payments']));
            $line += 4.7;
        }
    }
}
