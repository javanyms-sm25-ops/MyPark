<?php

const SUPPORT_RATING_QUESTIONS = [
    'rating_find_parking' => 'Was it easy to find a parking location?',
    'rating_parking_rates' => 'Were the parking rates clear?',
    'rating_start_parking' => 'Was it easy to start parking?',
];

function support_rating(mixed $value): ?int {
    $score = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    return $score === false ? null : $score;
}

function support_input(mixed $value, bool $allowBlank = false): ?string {
    if (!is_string($value)) return null;
    $value = trim($value);
    if ($allowBlank && $value === '') return '';
    return preg_match('/\A.{1,2000}\z/su', $value) === 1 ? $value : null;
}

function support_notify_managers(string $kind): void {
    foreach (MyParkData::$records['users'] as $account) {
        if (!empty($account['blocked']) || !in_array($account['role'], ['admin', 'superadmin'], true)) continue;
        parking_add_notice($account['id'], ['type' => 'support_feedback', 'support_kind' => $kind]);
    }
}

function support_save_message(int $userId, string $message): void {
    $insert = mypark_database()->prepare(
        'INSERT INTO support_messages (workspace_id, user_id, message, submitted_at) VALUES (?, ?, ?, ?)'
    );
    $insert->execute([MyParkData::workspace(), $userId, $message, time()]);
    support_notify_managers('message');
}

function support_messages(?int $userId = null): array {
    $params = [MyParkData::workspace()];
    $sql = 'SELECT user_id, message, submitted_at FROM support_messages WHERE workspace_id = ?';
    if ($userId !== null) {
        $sql .= ' AND user_id = ?';
        $params[] = $userId;
    }
    $query = mypark_database()->prepare($sql . ' ORDER BY submitted_at DESC, message_id DESC');
    $query->execute($params);
    return $query->fetchAll();
}

function support_inbox_rows(?string $kind = null): array {
    $accounts = array_column(MyParkData::$records['users'], null, 'id');
    $member = static fn(?array $account): array => [
        'member' => $account['name'] ?? t('Former member'),
        'email' => $account['email'] ?? '',
        'avatar_url' => !empty($account['photo']) ? 'api/dashboard.php?account_photo=' . (int)$account['id'] : null,
    ];
    $rows = [];
    foreach (($kind === 'review' ? [] : support_messages()) as $message) {
        $rows[] = $member($accounts[$message['user_id']] ?? null) + [
            'kind' => 'message',
            'submitted_at' => (int)$message['submitted_at'],
            'rating' => null,
            'text' => $message['message'],
        ];
    }
    foreach (($kind === 'message' ? [] : array_reverse(MyParkData::$records['reviews'] ?? [])) as $review) {
        $account = $accounts[$review['user_id']] ?? null;
        if (!($review['from_customer'] ?? (($account['role'] ?? '') === 'driver'))) continue;
        $rows[] = $member($account) + [
            'kind' => 'review',
            'submitted_at' => $review['submitted_at'] ?? mypark_payment_date($review['at'] ?? null),
            'rating' => $review['rating'],
            'text' => $review['review'],
            'question_ratings' => $review['question_ratings'] ?? [],
        ];
    }
    return $rows;
}
