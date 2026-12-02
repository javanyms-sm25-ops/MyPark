<?php

const MYPARK_PAYMENT_SOURCES = ['parking' => 'bookings', 'compound' => 'staff_fines', 'pass' => 'parking_passes'];

function mypark_payment_date(mixed $value): ?int {
    if (!is_string($value) || $value === '' || str_contains($value, "\0")) return null;
    $myt = new DateTimeZone('Asia/Kuala_Lumpur');
    foreach ([DATE_ATOM, 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $myt);
        if ($date && $date->format($format) === $value) return $date->getTimestamp();
    }
    return null;
}

function mypark_payment_snapshot(string $type, array $source): ?array {
    $amount = match ($type) {
        'parking' => $source['paid_amount_cents'] ?? 0,
        'compound' => $source['paid_amount_cents'] ?? (
            !empty($source['paid_at']) || ($source['status'] ?? '') === 'paid' ? ($source['amount_cents'] ?? 0) : 0
        ),
        'pass' => $source['price_cents'] ?? 0,
    };
    if ($amount <= 0) return null;

    $paidAt = match ($type) {
        'parking' => mypark_payment_date($source['created_at'] ?? null),
        'compound' => mypark_payment_date($source['paid_at'] ?? null),
        'pass' => ($source['purchased_at'] ?? 0) > 0 ? (int)$source['purchased_at'] : null,
    };
    return [
        'id' => (string)$source['id'],
        'reference' => $type === 'compound' ? ($source['code'] ?? (string)$source['id']) : (string)$source['id'],
        'amount' => (int)$amount,
        'paid_at' => $paidAt,
    ];
}

/** Call under the workspace lock, in the same transaction as the source payment. */
function mypark_archive_payments(PDO $db, string $workspace, array $previous, array $current): void {
    $write = null;
    foreach (MYPARK_PAYMENT_SOURCES as $type => $collection) {
        $older = $previous[$collection] ?? [];
        $records = $current[$collection] ?? [];
        if ($older === $records) continue;

        $oldById = array_column($older, null, 'id');
        foreach ($records as $source) {
            $before = $oldById[$source['id']] ?? null;
            if ($before !== null && mypark_payment_snapshot($type, $before) !== null) continue;
            $payment = mypark_payment_snapshot($type, $source);
            if ($payment === null) continue;

            // Backfills can run again. An existing row always keeps its original amount and date.
            $write ??= $db->prepare('INSERT INTO payment_records
                (workspace_id, payment_type, source_id, reference_label, amount_cents, paid_at)
                SELECT ?, ?, ?, ?, ?, ?
                WHERE NOT EXISTS (
                    SELECT 1 FROM payment_records WHERE workspace_id = ? AND payment_type = ? AND source_id = ?
                )');
            $write->execute([$workspace, $type, $payment['id'], $payment['reference'], $payment['amount'], $payment['paid_at'],
                $workspace, $type, $payment['id']]);
        }
    }
}
