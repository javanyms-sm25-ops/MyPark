<?php
require_once __DIR__ . '/vehicles.php';

const ACCOUNT_RESTRICTION_REASONS = [
    'unpaid' => ['Unpaid parking compounds', 'Limit new parking while the member settles matched compounds.'],
    'overdue' => ['Overdue parking compounds', 'Limit new parking when a recorded due date has passed.'],
    'payments' => ['Outstanding parking payments', 'MyPark charges parking and passes at checkout.'],
    'misuse' => ['Misuse of parking facilities', 'Block sign-in for a serious misuse of parking facilities.'],
    'policy' => ['Violation of system policies', 'Block sign-in for a serious breach of MyPark policies.'],
    'security' => ['Suspicious account activity', 'Block sign-in while an account security issue is addressed.'],
    'other' => ['Other reason', 'Explain why sign-in should be blocked.'],
];

function account_access_status(array $account): string {
    return !empty($account['blocked']) ? 'blocked' : (!empty($account['parking_restrictions']) ? 'restricted' : 'active');
}

function account_financial_assessment(array $account, int $now): array {
    $rows = [];
    if ($account['role'] !== 'driver') return $rows;
    $query = mypark_database()->prepare('SELECT plate_key FROM users_vehicles WHERE account_scope = ? AND member_id = ?');
    $query->execute([MyParkData::workspace(), $account['id']]);
    $plates = $query->fetchAll(PDO::FETCH_COLUMN);
    foreach (MyParkData::$records['staff_fines'] ?? [] as $fine) {
        if ($fine['status'] !== 'unpaid' || $fine['amount_cents'] <= 0
            || !in_array($fine['plate_key'], $plates, true)) continue;
        $due = filter_var($fine['due_at'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $rows[] = ['id' => (int)$fine['id'], 'code' => $fine['code'], 'plate' => $fine['plate_key'],
            'amount' => (int)$fine['amount_cents'], 'due' => $due, 'overdue' => $due !== null && $due < $now];
    }
    return $rows;
}

function account_assessment_version(array $rows): string {
    return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
}

function account_restriction_outstanding(array $restriction): int {
    $amount = 0;
    foreach ($restriction['compounds'] ?? [] as $source) {
        $fine = MyParkData::$records['staff_fines'][$source['id']] ?? [];
        $verified = ($fine['code'] ?? null) === $source['code'] && ($fine['plate_key'] ?? null) === $source['plate']
            && ($fine['status'] ?? '') === 'paid' && !empty($fine['payment_reference']) && !empty($fine['paid_at']);
        $paid = $verified ? (int)($fine['paid_amount_cents'] ?? 0) : 0;
        $amount += max(0, $source['amount'] - $paid);
    }
    return $amount;
}

function account_record_restriction(array &$account, array $restriction, string $before, ?int $actor,
    string $action, string $explanation = ''): void {
    $account['restriction_history'][] = [
        'account_id' => $account['id'], 'restriction' => $restriction, 'previous' => $before,
        'status' => account_access_status($account), 'actor' => $actor, 'action' => $action,
        'recorded_at' => time(), 'explanation' => $explanation,
    ];
    MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
}

function account_refresh_restrictions(int $now): void {
    foreach (MyParkData::$records['users'] ?? [] as $key => $original) {
        $account =& MyParkData::$records['users'][$key];
        $before = account_access_status($account);
        $login = $account['login_restriction'] ?? null;
        if ($login !== null && !$account['blocked'] && isset($login['until']) && $login['until'] <= $now) {
            unset($account['login_restriction']);
            account_record_restriction($account, $login, 'blocked', null, 'expired');
            $before = 'blocked';
        }
        foreach ($account['parking_restrictions'] ?? [] as $id => $restriction) {
            $resolved = $restriction['duration'] === 'settlement' && account_restriction_outstanding($restriction) === 0;
            $expired = isset($restriction['until']) && $restriction['until'] <= $now;
            if (!$resolved && !$expired) continue;
            $previous = account_access_status($account);
            unset($account['parking_restrictions'][$id]);
            account_record_restriction($account, $restriction, $previous, null, $resolved ? 'settled' : 'expired');
        }
        if ($before !== 'active' && account_access_status($account) === 'active') {
            parking_add_notice($account['id'], ['type' => 'account_restored']);
        }
        unset($account);
    }
}

function require_new_parking_access(int $userId): void {
    foreach (MyParkData::$records['users'] as $account) {
        if ($account['id'] === $userId && !empty($account['parking_restrictions'])) {
            throw new RuntimeException('Your account is restricted. Open your MyPark dashboard to resolve it.', 403);
        }
    }
}

function account_change_restriction(array &$account, array $actor, array $input): string {
    $before = account_access_status($account);
    if (($input['expected_status'] ?? '') !== $before) throw new RuntimeException('This account has changed. Refresh and try again.', 409);
    if ($account['id'] === $actor['id'] || $account['role'] === 'superadmin') {
        throw new RuntimeException('This account is protected by role-based access control.', 403);
    }
    $note = trim($input['block_reason'] ?? '');
    if (!mb_check_encoding($note, 'UTF-8') || mb_strlen($note) > 500) throw new RuntimeException('Enter a reason of 1 to 500 characters.', 422);
    if (($input['status'] ?? '') === 'active') {
        if (mb_strlen($note) < 5) throw new RuntimeException('Enter an explanation of at least 5 characters.', 422);
        if ($before === 'blocked') {
            $restriction = $account['login_restriction'] ?? ['reason' => $account['block_reason'] ?? '', 'until' => $account['blocked_until'] ?? null];
            $account['blocked'] = false;
            unset($account['block_reason'], $account['blocked_until'], $account['login_restriction']);
        } else {
            $id = $input['restriction_id'] ?? '';
            $restriction = $account['parking_restrictions'][$id] ?? null;
            if ($restriction === null) throw new RuntimeException('Choose an active restriction.', 422);
            if (account_restriction_outstanding($restriction) > 0) throw new RuntimeException('Settle the linked compounds before removing this restriction.', 409);
            unset($account['parking_restrictions'][$id]);
        }
        account_record_restriction($account, $restriction, $before, $actor['id'], 'removed', $note);
        if ($account['role'] === 'driver' && account_access_status($account) === 'active') parking_add_notice($account['id'], ['type' => 'account_restored']);
        return 'Account restriction removed.';
    }

    $reason = $input['reason_code'] ?? '';
    if (($input['status'] ?? '') !== 'blocked' || $before === 'blocked' || !isset(ACCOUNT_RESTRICTION_REASONS[$reason])) {
        throw new RuntimeException('Choose a valid restriction reason.', 422);
    }
    if ($reason === 'other' && mb_strlen($note) < 5) throw new RuntimeException('Enter an explanation of at least 5 characters.', 422);
    $financial = in_array($reason, ['unpaid', 'overdue', 'payments'], true);
    $now = time();
    $duration = $input['block_duration'] ?? '';
    $assessment = $financial ? account_financial_assessment($account, $now) : [];
    $rows = match ($reason) {
        'unpaid' => $assessment,
        'overdue' => array_values(array_filter($assessment, static fn($row) => $row['overdue'])),
        default => [],
    };
    if ($financial && !$rows) throw new RuntimeException('No eligible financial records are available.', 422);
    if ($financial && !hash_equals(account_assessment_version($assessment), $input['assessment_version'] ?? '')) {
        throw new RuntimeException('The outstanding records changed. Reopen the assessment before confirming.', 409);
    }
    $until = null;
    if (in_array($duration, ['1', '3', '7', '14', '30'], true)) {
        $until = $now + (int)$duration * 86400;
    } elseif ($duration === 'custom') {
        $value = $input['block_until'] ?? '';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date->getTimestamp() <= $now) {
            throw new RuntimeException('Choose a future date and time (MYT).', 422);
        }
        $until = $date->getTimestamp();
    } elseif ($duration !== 'manual' && !($financial && $duration === 'settlement')) {
        throw new RuntimeException('Choose a block duration.', 422);
    }
    $restriction = ['reason' => ACCOUNT_RESTRICTION_REASONS[$reason][0], 'remarks' => $note, 'compounds' => $rows,
        'duration' => $duration, 'until' => $until, 'started' => $now, 'actor' => $actor['id']];
    if ($financial) {
        foreach ($account['parking_restrictions'] ?? [] as $existing) {
            if (array_column($existing['compounds'], 'id') === array_column($rows, 'id') && $existing['reason'] === $restriction['reason']) {
                throw new RuntimeException('This restriction is already active.', 409);
            }
        }
        $account['parking_restrictions'][bin2hex(random_bytes(8))] = $restriction;
    } else {
        $account['login_restriction'] = $restriction;
        $account['blocked'] = true;
        $account['blocked_until'] = $until;
        $account['block_reason'] = $restriction['reason'] . ($note !== '' ? ' · ' . $note : '');
    }
    account_record_restriction($account, $restriction, $before, $actor['id'], 'applied');
    return $financial ? 'Parking access restricted.' : 'Account blocked.';
}
