<?php

function business_report_filter(array $query, int $now): array {
    $mode = $query['period'] ?? 'month';
    if (!in_array($mode, ['day', 'month', 'year', 'all'], true)) $mode = 'month';
    $input = is_string($query['date'] ?? null) ? $query['date'] : date('Y-m-d', $now);
    $format = match ($mode) { 'year' => 'Y', 'month' => 'Y-m', default => 'Y-m-d' };
    $value = substr($input, 0, strlen(date($format, $now)));
    $start = preg_match('/^[0-9-]+$/D', $value) ? DateTimeImmutable::createFromFormat('!' . $format, $value) : false;
    if (!$start || $start->format($format) !== $value || $start->format('Y') < 1900 || $start->format('Y') > 9998) {
        $value = date($format, $now);
        $start = DateTimeImmutable::createFromFormat('!' . $format, $value);
    }
    $end = $mode === 'all' ? $start : $start->modify('+1 ' . $mode);
    $label = match ($mode) {
        'day' => $start->format('d M Y'),
        'month' => t($start->format('F')) . ' ' . $start->format('Y'),
        'year' => $start->format('Y'),
        default => t('All time'),
    };
    $chosen = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $input)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $input) : false;
    $selectedDate = $chosen && $chosen->format('Y-m-d') === $input && str_starts_with($input, $value)
        ? $input : $start->format('Y-m-d');
    return compact('mode', 'start', 'end', 'value', 'label', 'selectedDate');
}

function business_report_activity(int $scope, array $filter): array {
    $mode = $filter['mode'];
    $bucketStep = match ($mode) { 'day' => '1 hour', 'year' => '1 month', default => '1 day' };
    $bucketKey = match ($mode) { 'day' => 'H', 'year' => 'm', default => 'd' };
    $buckets = [];
    foreach (new DatePeriod($filter['start'], DateInterval::createFromDateString($bucketStep), $filter['end']) as $date) {
        $buckets[$date->format($bucketKey)] = [
            'label' => match ($mode) {
                'day' => $date->format('H:00'),
                'year' => t($date->format('M')),
                default => $date->format('j'),
            },
            'detail' => $date->format($mode === 'year' ? 'M Y' : ($mode === 'day' ? 'd M Y H:00' : 'd M Y')),
            'payments' => 0, 'refunds' => 0, 'count' => 0, 'refund_count' => 0,
        ];
    }

    $bookings = array_column(MyParkData::$records['bookings'], null, 'id');
    $from = $filter['start']->getTimestamp();
    $until = $filter['end']->getTimestamp();
    $query = mypark_database()->prepare("SELECT source_id, amount_cents, paid_at FROM payment_records
        WHERE workspace_id = ? AND payment_type = 'parking' AND paid_at >= ? AND paid_at < ?");
    $query->execute([MyParkData::workspace(), $from, $until]);
    foreach ($query as $payment) {
        if ($scope && (int)($bookings[$payment['source_id']]['lot_id'] ?? 0) !== $scope) continue;
        $key = date($bucketKey, (int)$payment['paid_at']);
        $buckets[$key]['payments'] += (int)$payment['amount_cents'];
        ++$buckets[$key]['count'];
    }
    foreach ($bookings as $booking) {
        if ($scope && $booking['lot_id'] !== $scope) continue;
        $at = (int)($booking['refunded_at'] ?? 0);
        if ($at < $from || $at >= $until) continue;
        $key = date($bucketKey, $at);
        $buckets[$key]['refunds'] += (int)($booking['refunded_cents'] ?? 0);
        ++$buckets[$key]['refund_count'];
    }
    return array_values($buckets);
}

function business_period_metrics(array $activity, callable $money): array {
    $paid = array_sum(array_column($activity, 'payments'));
    $refunds = array_sum(array_column($activity, 'refunds'));
    return [
        'Parking payments' => $money($paid),
        'Refunds to wallet' => $money($refunds),
        'Payments less wallet refunds' => $money($paid - $refunds),
        'Parking payments recorded' => array_sum(array_column($activity, 'count')),
        'Refunds recorded' => array_sum(array_column($activity, 'refund_count')),
    ];
}

const BUSINESS_ACTIVITY_COLUMNS = ['Time period', 'Parking payments', 'Refunds to wallet', 'Parking payments recorded', 'Refunds recorded'];
const BUSINESS_CHART_COLORS = ['#194578','#4287c0','#167d84','#62589f','#985775','#a46b29','#4d7593','#32765b','#785a9d','#937022','#37626c','#65748b'];
