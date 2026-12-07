<?php

require_once __DIR__ . '/parking-help.php';

const FAQ_CHAT_TOPICS = [
    'availability' => 'Available bays', 'estimate' => 'Estimate my parking cost',
    'topup' => 'How do I top up my wallet?', 'payment' => 'What payment methods do you accept?',
    'pass' => 'How does the parking pass work?', 'holiday' => 'Is parking free on public holidays?',
    'hours' => 'What are the opening hours?', 'help' => 'How can I get help?',
    'unmatched' => 'Questions the assistant could not match',
];

function faq_storage_ready(): bool {
    static $ready;
    return $ready ??= (int)mypark_database()->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('support_faq_entries', 'support_faq_daily_topics')")->fetchColumn() === 2;
}

function faq_entries(): array {
    static $entries;
    if ($entries !== null) return $entries;
    if (!faq_storage_ready()) return [];
    $query = mypark_database()->prepare('SELECT topic_key, content, archived, revision FROM support_faq_entries
        WHERE workspace_id = ? ORDER BY created_at, topic_key');
    $query->execute([MyParkData::workspace()]);
    $entries = [];
    foreach ($query as $row) {
        $entries[$row['topic_key']] = ['content' => json_decode($row['content'], true, 512, JSON_THROW_ON_ERROR),
            'archived' => (bool)$row['archived'], 'revision' => (int)$row['revision']];
    }
    return $entries;
}

function faq_catalog(?string $language = null, bool $includeArchived = false): array {
    $language ??= current_language();
    $catalog = [];
    foreach (parking_help_defaults($language) as $key => [$question, $answers]) {
        $catalog[$key] = [t($question, language: $language), $answers];
    }
    foreach (faq_entries() as $key => $record) {
        if ($record['archived'] && !$includeArchived) {
            unset($catalog[$key]);
        } elseif ($content = $record['content'][$language] ?? $record['content']['en'] ?? null) {
            $catalog[$key] = [$content['question'], preg_split('/\R{2,}/u', $content['answer'])];
        }
    }
    return $catalog;
}

function faq_save(array $input): void {
    if (!faq_storage_ready()) throw new RuntimeException('FAQ storage is unavailable. Import the updated database.sql first.');
    $action = $input['action'] ?? '';
    if (!in_array($action, ['save', 'archive', 'restore'], true)) throw new RuntimeException('Choose a valid FAQ action.');
    $key = $input['topic'] ?? '';
    $default = parking_help_defaults('en');
    $saved = faq_entries();
    $exists = isset($default[$key]) || isset($saved[$key]);
    if (($key !== '' && !$exists) || ($key === '' && $action !== 'save')) {
        throw new RuntimeException('This FAQ could not be found.');
    }
    $record = $saved[$key] ?? ['content' => [], 'revision' => 0, 'archived' => false];
    if (($input['revision'] ?? '') !== (string)$record['revision']) {
        throw new RuntimeException('This FAQ has changed. Refresh the page and try again.');
    }

    $content = $record['content'];
    if ($action === 'save') {
        $content = [];
        foreach (MYPARK_LANGUAGES as $language => $label) {
            $question = trim($input['question_' . $language] ?? '');
            $answer = trim($input['answer_' . $language] ?? '');
            if ($language !== 'en' && $question === '' && $answer === '') continue;
            if ($question === '' || $answer === '' || !mb_check_encoding($question . $answer, 'UTF-8')
                || mb_strlen($question) > 180 || mb_strlen($answer) > 3000) {
                throw new RuntimeException('Enter a question of up to 180 characters and an answer of up to 3,000 characters for each language you fill in.');
            }
            $content[$language] = ['question' => $question, 'answer' => $answer];
        }
        $key = $key === '' ? 'faq_' . bin2hex(random_bytes(12)) : $key;
    }
    $archived = match ($action) {
        'archive' => true,
        'restore' => false,
        default => $record['archived'],
    };
    $query = mypark_database()->prepare('INSERT INTO support_faq_entries
        (workspace_id, topic_key, content, archived, revision, created_at)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE content=VALUES(content), archived=VALUES(archived), revision=VALUES(revision)');
    $query->execute([MyParkData::workspace(), $key, json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        (int)$archived, $record['revision'] + 1, time()]);
}

function faq_chat_record(string $topic): void {
    if (!faq_storage_ready() || preg_match('/\A[a-zA-Z0-9_]{1,32}\z/', $topic) !== 1) return;
    if (!isset(FAQ_CHAT_TOPICS[$topic]) && !isset(faq_catalog('en')[$topic])) return;
    $now = time();
    if (($_SESSION['faq_chat_counted'][$topic] ?? 0) > $now - 15) return;
    $query = mypark_database()->prepare('INSERT INTO support_faq_daily_topics (workspace_id, activity_date, topic_key, question_count)
        VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE question_count = question_count + 1');
    $query->execute([MyParkData::workspace(), date('Y-m-d', $now), $topic]);
    $_SESSION['faq_chat_counted'] = array_filter($_SESSION['faq_chat_counted'] ?? [], static fn(int $at): bool => $at > $now - 15);
    $_SESSION['faq_chat_counted'][$topic] = $now;
}

function faq_chat_insights(): array {
    if (!faq_storage_ready()) return [];
    $query = mypark_database()->prepare('SELECT topic_key, SUM(question_count) AS total FROM support_faq_daily_topics
        WHERE workspace_id = ? AND activity_date BETWEEN ? AND ?
        GROUP BY topic_key ORDER BY total DESC, topic_key LIMIT 12');
    $query->execute([MyParkData::workspace(), date('Y-m-d', strtotime('-29 days')), date('Y-m-d')]);
    return $query->fetchAll();
}
