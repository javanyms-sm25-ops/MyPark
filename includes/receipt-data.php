<?php

const RECEIPT_TYPES = [
    'parking' => 'Parking',
    'compound' => 'Compounds',
    'topup' => 'Wallet top-ups',
    'parking_pass' => 'Parking passes',
];

function receipt_history_start(DateTimeImmutable $today, array $ownerIds): DateTimeImmutable {
    $firstDay = $today->modify('-1 year');
    $oldest = $firstDay->getTimestamp();
    foreach ($ownerIds as $ownerId) {
        foreach (MyParkData::$records['receipts'][$ownerId] ?? [] as $receipt) {
            $oldest = min($oldest, $receipt['at']);
        }
    }
    return $firstDay->setTimestamp($oldest)->setTime(0, 0);
}

function receipt_for_owner(int $userId, mixed $id): ?array {
    if (!is_string($id) || !preg_match('/\A[0-9A-F]{16}\z/', $id)) return null;
    $receipt = MyParkData::$records['receipts'][$userId][$id] ?? null;
    return $receipt && $receipt['at'] <= time() ? $receipt : null;
}

function receipt_url(array $receipt): string {
    return 'pages/payments/receipts.php?' . http_build_query(['type' => $receipt['type'], 'id' => $receipt['id']]);
}

function receipt_checkout_url(int $userId, mixed $checkout): ?string {
    if (!is_array($checkout) || ($checkout['user_id'] ?? null) !== $userId
        || empty($checkout['credited'])) {
        return null;
    }
    $reference = $checkout['demo_card_reference'] ?? $checkout['order_id'] ?? null;
    if (!is_string($reference) || $reference === '') return null;

    receipt_sync();
    foreach (MyParkData::$records['wallets'][$userId]['transactions'] ?? [] as $transaction) {
        if (($transaction['type'] ?? 'topup') !== 'topup' || ($transaction['status'] ?? '') !== 'paid'
            || ($transaction['reference'] ?? '') !== $reference) {
            continue;
        }
        $receipt = receipt_for_owner($userId, $transaction['receipt_id'] ?? null);
        return $receipt ? receipt_url($receipt) : null;
    }

    return null;
}

function receipt_date(string $value, string $format = 'Y-m-d'): ?DateTimeImmutable {
    if (str_contains($value, "\0")) return null;
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
    return $date && $date->format($format) === $value ? $date : null;
}

function receipt_time(int $timestamp): string {
    return date('j M Y, g:i a', $timestamp);
}

function receipt_money(int $cents): string {
    return 'RM ' . number_format($cents / 100, 2);
}

function receipt_detail_value(string $label, string $value): string {
    if ($label === 'Payment method') $value = match ($value) {
        'MyPark demo wallet' => 'MyPark wallet',
        'Demo credit or debit card' => 'Simulated credit or debit card',
        default => $value,
    };
    return in_array($label, ['Payment method', 'Duration', 'Parking bay type'], true) ? t($value) : $value;
}

function receipt_amount_label(array $receipt): string {
    return match ($receipt['type']) {
        'parking' => isset($receipt['details']['Payment method']) ? 'Amount paid' : 'Parking fee',
        'compound', 'parking_pass' => 'Amount paid',
        'topup' => 'Amount added',
    };
}

function receipt_payment_note(array $receipt): string {
    $method = $receipt['details']['Payment method'] ?? null;
    $paid = $method !== null;
    return match ($receipt['type']) {
        'parking' => $method === 'Monthly parking pass' ? 'Covered by monthly parking pass'
            : ($paid ? 'Paid with MyPark wallet.' : 'No payment was collected.'),
        'parking_pass' => 'Paid with MyPark wallet.',
        'topup' => match ($method) {
            'Demo credit or debit card', 'Simulated credit or debit card' => 'Simulated card top-up. No money was charged.',
            null => 'Test transaction.',
            default => 'PayPal Sandbox transaction.',
        },
        'compound' => $paid ? 'Paid with MyPark wallet.' : 'Test transaction.',
        default => 'Test transaction.',
    };
}

function receipt_title(array $receipt): string {
    return match ($receipt['type']) {
        'parking' => 'Parking booking',
        'compound' => 'Compound payment',
        'topup' => 'Wallet top-up',
        'parking_pass' => 'Monthly parking pass',
    };
}

function receipt_add(array &$source, int $userId, string $type, int $amountCents, array $details): void {
    $id = $source['receipt_id'] ?? '';
    if (isset(MyParkData::$records['receipts'][$userId][$id])) return;
    $created = mypark_payment_date($source['created_at'] ?? null);
    if ($created === null || $created > time()) return;

    // Restore an expired receipt under its original ID when its transaction is still stored.
    if (!preg_match('/\A[0-9A-F]{16}\z/', $id)) {
        do {
            $id = strtoupper(bin2hex(random_bytes(8)));
        } while (isset(MyParkData::$records['receipts'][$userId][$id]));
    }
    MyParkData::$records['receipts'][$userId][$id] = [
        'id' => $id,
        'type' => $type,
        'at' => $created,
        'amount_cents' => $amountCents,
        'details' => $details,
    ];
    $source['receipt_id'] = $id;
}

function receipt_assign_numbers(): void {
    $used = [];
    foreach (MyParkData::$records['receipts'] as $receipts) {
        foreach (array_column($receipts, 'number') as $number) $used[$number] = true;
    }

    foreach (MyParkData::$records['receipts'] as &$receipts) {
        foreach ($receipts as &$receipt) {
            if (isset($receipt['number'])) continue;

            $plate = strtoupper(preg_replace('/[^a-z0-9]/i', '', $receipt['details']['Vehicle plate'] ?? ''));
            $base = date('Ymd-Hi', $receipt['at']) . '-' . ($plate !== '' ? $plate : strtoupper($receipt['type']));
            $number = $base;
            for ($sequence = 2; isset($used[$number]); $sequence++) {
                $number = $base . '-' . sprintf('%02d', $sequence);
            }
            $receipt['number'] = $number;
            $used[$number] = true;
        }
        unset($receipt);
    }
    unset($receipts);
}

function receipt_sync(): void {
    MyParkData::$records['receipts'] ??= [];

    foreach (MyParkData::$records['bookings'] as &$booking) {
        if (isset(MyParkData::$records['receipts'][$booking['user_id']][$booking['receipt_id'] ?? ''])) continue;
        $issued = mypark_payment_date($booking['created_at'] ?? null);
        if ($issued === null || $issued > time()) continue;
        $start = booking_start($booking) ?? $issued;

        $details = [
            'Booking number' => '#' . $booking['id'],
            'Vehicle plate' => $booking['plate'],
            'Location' => $booking['lot'] . (!empty($booking['city']) ? ', ' . $booking['city'] : ''),
            'Parking bay type' => PARKING_BAY_TYPES[$booking['booked_bay_type'] ?? parking_booking_bay_type($booking)],
            'Parking starts' => receipt_time($start),
            'Parking ends' => receipt_time(booking_expiry($booking) ?? $start + (int)($booking['hours'] * 3600)),
            'Duration' => (float)$booking['hours'] === 0.5 ? '30 minutes' : $booking['hours'] . ($booking['hours'] === 1 ? ' hour' : ' hours'),
        ];
        foreach (['parking_credit'=>'Parking credit applied','discount'=>'Promotion discount'] as $field=>$label) {
            if (!empty($booking['incentive'][$field])) $details[$label]=receipt_money($booking['incentive'][$field]);
        }
        if (isset($booking['space_id'])) $details['Parking bay'] = $booking['space_id'];
        if (($booking['paid_amount_cents'] ?? 0) > 0) $details['Payment method'] = 'MyPark wallet';
        if (!empty($booking['parking_pass_id'])) $details['Payment method'] = 'Monthly parking pass';
        receipt_add($booking, $booking['user_id'], 'parking', (int) round($booking['fee'] * 100), $details);
    }
    unset($booking);

    MyParkData::$records['wallets'] ??= [];
    foreach (MyParkData::$records['wallets'] as $userId => &$wallet) {
        foreach ($wallet['transactions'] as &$transaction) {
            if (($transaction['status'] ?? '') !== 'paid' || ($transaction['type'] ?? '') === 'parking') continue;
            $type = $transaction['type'] ?? 'topup';
            if (!isset(RECEIPT_TYPES[$type])) $type = 'topup';
            $details = $type === 'compound' ? [
                'Compound number' => $transaction['compound'],
                'Payment reference' => $transaction['reference'],
                'Payment method' => 'MyPark wallet',
            ] : (!empty($transaction['reference']) ? [
                'Payment reference' => $transaction['reference'],
                'Payment method' => in_array($transaction['method'] ?? null, ['simulated_card', 'demo_card'], true)
                    ? 'Simulated credit or debit card' : 'PayPal Sandbox',
            ] : []);
            if ($type === 'parking_pass') {
                $details = ['Payment reference' => $transaction['reference'], 'Vehicle plate' => $transaction['plate'],
                    'Payment method' => 'MyPark wallet', 'Valid from' => receipt_time($transaction['starts_at']),
                    'Valid until' => receipt_time($transaction['ends_at'])];
            }
            if ($type === 'compound' && !empty($transaction['plate'])) {
                $details['Vehicle plate'] = $transaction['plate'];
            }
            receipt_add($transaction, $userId, $type, (int) round($transaction['amount'] * 100), $details);
        }
        unset($transaction);
    }
    unset($wallet);
    receipt_assign_numbers();
}

function receipt_parking_rows(int $userId, array $receipts, ?int $from, int $until): array {
    $remainingReceipts = array_column($receipts, null, 'id');
    $rows = [];
    foreach (MyParkData::$records['bookings'] as $booking) {
        if ($booking['user_id'] !== $userId) continue;
        $at = mypark_payment_date($booking['created_at'] ?? null) ?? 0;
        if ($from !== null && ($at < $from || $at >= $until)) continue;

        // Booking numbers can be reused after logout. The receipt ID joins only the original stay.
        $receiptId = $booking['receipt_id'] ?? '';
        $rows[] = ['at' => $at, 'booking' => $booking, 'receipt' => $remainingReceipts[$receiptId] ?? null];
        unset($remainingReceipts[$receiptId]);
    }
    foreach ($remainingReceipts as $receipt) {
        $rows[] = ['at' => $receipt['at'], 'booking' => null, 'receipt' => $receipt];
    }
    usort($rows, static fn($a, $b) => $b['at'] <=> $a['at']);
    return $rows;
}
