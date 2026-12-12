<?php

require_once __DIR__ . '/localization.php';

const TEAM_MESSAGE_STATUSES = ['open' => 'Open', 'escalated' => 'Escalated to Management', 'resolved' => 'Resolved'];

const TEAM_MESSAGE_ROLES = ['staff' => MYPARK_ROLE_LABELS['staff'], 'admin' => MYPARK_ROLE_LABELS['admin'],
    'superadmin' => MYPARK_ROLE_LABELS['superadmin']];
const TEAM_MESSAGE_GROUPS = ['staff' => 'All Staff', 'admin' => 'All Operations Admins', 'superadmin' => 'All Management'];

function team_message_require_actor(array $actor): void {
    if (!isset(TEAM_MESSAGE_ROLES[$actor['role'] ?? ''])) throw new RuntimeException('Forbidden', 403);
}

function team_message_recipient_choices(array $actor): array {
    team_message_require_actor($actor);
    $people = array_filter(MyParkData::$records['users'], static fn(array $account): bool =>
        isset(TEAM_MESSAGE_ROLES[$account['role']]) && $account['id'] !== $actor['id']
        && !mypark_account_is_blocked((bool)$account['blocked'], $account['blocked_until'] ?? null, time()));
    uasort($people, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    $choices = [];
    foreach ($people as $account) {
        $role = $account['role'];
        $choices['role:' . $role] = ['id' => null, 'role' => $role, 'name' => TEAM_MESSAGE_GROUPS[$role]];
        $choices['user:' . $account['id']] = ['id' => $account['id'], 'role' => $role, 'name' => $account['name'], 'email' => $account['email']];
    }
    return $choices;
}

/** Older conversations without recipient rows remain shared with the whole team. */
function team_message_visibility(array $actor): array {
    team_message_require_actor($actor);
    return ["(NOT EXISTS (SELECT 1 FROM team_message_recipients r WHERE r.workspace_id=t.workspace_id AND r.thread_id=t.id)
        OR EXISTS (SELECT 1 FROM team_message_recipients r WHERE r.workspace_id=t.workspace_id AND r.thread_id=t.id
            AND (r.recipient_id=? OR (r.recipient_id IS NULL AND r.recipient_role=?)))
        OR EXISTS (SELECT 1 FROM team_message_posts p WHERE p.workspace_id=t.workspace_id AND p.thread_id=t.id AND p.author_id=?))",
        [$actor['id'], $actor['role'], $actor['id']]];
}

function team_message_targets(PDO $db, string $workspace, int $id, array $actor): array {
    if (!team_message_thread($db, $workspace, $id, $actor)) throw new RuntimeException('Conversation not found.', 404);
    $query = $db->prepare('SELECT recipient_id, recipient_role, recipient_name FROM team_message_recipients
        WHERE workspace_id=? AND thread_id=? ORDER BY recipient_key');
    $query->execute([$workspace, $id]);
    return $query->fetchAll();
}

function team_message_id(mixed $value): ?int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function team_message_filter_text(mixed $value): string {
    return is_string($value) && !str_contains($value, "\0") ? mb_substr(trim($value), 0, 120, 'UTF-8') : '';
}

function team_message_location_city(array $lot): ?string {
    $city = team_message_filter_text($lot['city'] ?? null);
    if ($city !== '') return $city;
    static $catalogCities;
    $catalogCities ??= require dirname(__DIR__) . '/config/parking-location-cities.php';
    return $catalogCities[$lot['name']] ?? null;
}

function team_message_list(
    PDO $db, string $workspace, string $tab, string $city, string $search, int $page, array $actor,
    string $location = '', array $cityLocations = []
): array {
    [$visible, $audience] = team_message_visibility($actor);
    $conditions = ['t.workspace_id = ?', $tab === 'resolved' ? "t.status = 'resolved'" : "t.status IN ('open', 'escalated')"];
    $conditions[] = $visible;
    $params = [$workspace, ...$audience];
    if ($city !== '') {
        $cityCondition = 't.city = ?';
        $params[] = $city;
        if ($cityLocations) {
            // Older conversations kept the location name even when the city was missing.
            $placeholders = implode(', ', array_fill(0, count($cityLocations), '?'));
            $cityCondition .= " OR ((t.city IS NULL OR t.city = '') AND t.location_name IN ($placeholders))";
            array_push($params, ...$cityLocations);
        }
        $conditions[] = "($cityCondition)";
    }
    if ($location !== '') {
        $conditions[] = "LOCATE(?, COALESCE(t.location_name, '')) > 0";
        $params[] = $location;
    }
    if ($search !== '') {
        $conditions[] = "(LOCATE(?, CONCAT_WS(' ', t.subject, t.location_name, t.city)) > 0 OR EXISTS (
            SELECT 1 FROM team_message_posts p WHERE p.workspace_id = t.workspace_id AND p.thread_id = t.id
                AND LOCATE(?, p.body) > 0
        ))";
        array_push($params, $search, $search);
    }
    $where = implode(' AND ', $conditions);
    $count = $db->prepare("SELECT COUNT(*) FROM team_message_threads t WHERE $where");
    $count->execute($params);
    $size = 20;
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $size));
    $page = min($page, $pages);
    $offset = ($page - 1) * $size;
    $list = $db->prepare("SELECT t.* FROM team_message_threads t WHERE $where
        ORDER BY (t.status = 'escalated') DESC, t.updated_at DESC, t.id DESC LIMIT $size OFFSET $offset");
    $list->execute($params);
    return ['rows' => $list->fetchAll(), 'page' => $page, 'pages' => $pages, 'total' => $total];
}

function team_message_thread(PDO $db, string $workspace, ?int $id, array $actor): ?array {
    [$visible, $audience] = team_message_visibility($actor);
    if ($id === null) return null;
    $query = $db->prepare("SELECT t.* FROM team_message_threads t WHERE t.workspace_id = ? AND t.id = ? AND $visible");
    $query->execute([$workspace, $id, ...$audience]);
    return $query->fetch() ?: null;
}

function team_message_posts(PDO $db, string $workspace, int $id, array $actor): array {
    if (!team_message_thread($db, $workspace, $id, $actor)) throw new RuntimeException('Conversation not found.', 404);
    $seen = team_message_reads_ready($db)
        ? '(SELECT COUNT(*) FROM team_message_reads r WHERE r.workspace_id=p.workspace_id AND r.post_id=p.id AND r.user_id<>p.author_id)' : '0';
    $query = $db->prepare("SELECT p.id, p.author_id, p.author_name, p.author_role, p.body, p.sent_at, $seen AS seen_count FROM team_message_posts p
        WHERE p.workspace_id = ? AND p.thread_id = ? ORDER BY p.id");
    $query->execute([$workspace, $id]);
    return $query->fetchAll();
}

function team_message_reads_ready(PDO $db): bool {
    static $known;
    $known ??= new WeakMap();
    if (isset($known[$db])) return $known[$db];
    try { $db->query('SELECT 1 FROM team_message_reads LIMIT 0'); return $known[$db] = true; }
    catch (PDOException $error) {
        if (in_array((string)$error->getCode(), ['42S02', 'HY000'], true)
            && (str_contains($error->getMessage(), 'team_message_reads'))) return $known[$db] = false;
        throw $error;
    }
}

function team_message_mark_seen(PDO $db, string $workspace, int $threadId, array $actor, array $postIds): void {
    if (!team_message_thread($db, $workspace, $threadId, $actor)) throw new RuntimeException('Conversation not found.', 404);
    if (!$postIds || count($postIds) > 100) throw new RuntimeException('Invalid request fields.', 422);
    $ids = [];
    foreach ($postIds as $value) {
        $id = team_message_id($value);
        if ($id === null) throw new RuntimeException('Invalid request fields.', 422);
        $ids[$id] = $id;
    }
    $slots = implode(',', array_fill(0, count($ids), '?'));
    $insert = $db->prepare("INSERT INTO team_message_reads (workspace_id, post_id, user_id, seen_at)
        SELECT p.workspace_id, p.id, ?, ? FROM team_message_posts p
        WHERE p.workspace_id=? AND p.thread_id=? AND p.author_id<>? AND p.id IN ($slots)
        ON DUPLICATE KEY UPDATE seen_at=team_message_reads.seen_at");
    $insert->execute([$actor['id'], time(), $workspace, $threadId, $actor['id'], ...array_values($ids)]);
}

function team_message_read_state(PDO $db, string $workspace, int $threadId, array $actor): array {
    if (!team_message_thread($db, $workspace, $threadId, $actor)) throw new RuntimeException('Conversation not found.', 404);
    $query = $db->prepare('SELECT p.id, COUNT(r.user_id) AS seen_count FROM team_message_posts p
        LEFT JOIN team_message_reads r ON r.workspace_id=p.workspace_id AND r.post_id=p.id AND r.user_id<>p.author_id
        WHERE p.workspace_id=? AND p.thread_id=? AND p.author_id=? GROUP BY p.id');
    $query->execute([$workspace, $threadId, $actor['id']]);
    return array_column($query->fetchAll(), 'seen_count', 'id');
}

function team_message_action_statuses(string $role): array {
    $actions = [];
    if ($role !== 'superadmin') $actions['escalate'] = 'escalated';
    if ($role !== 'staff') $actions += ['resolve' => 'resolved', 'reopen' => 'open'];
    return $actions;
}

function team_message_send(PDO $db, string $workspace, array $actor, array $input, array $lots): int {
    team_message_require_actor($actor);
    $submission = $input['submission'] ?? '';
    if (!is_string($submission) || !preg_match('/\A[0-9a-f]{32}\z/', $submission)) throw new RuntimeException('Invalid request fields.', 400);
    $existing = $db->prepare('SELECT thread_id FROM team_message_posts WHERE workspace_id = ? AND author_id = ? AND submission_id = ?');
    $existing->execute([$workspace, $actor['id'], $submission]);
    $previous = $existing->fetchColumn();
    if ($previous !== false) return (int)$previous;

    $body = trim($input['body'] ?? '');
    if (!preg_match('/\A.{1,4000}\z/su', $body)) {
        throw new RuntimeException('Enter a message of up to 4,000 characters.', 422);
    }
    $now = time();
    if ($input['action'] === 'create') {
        $recipient = $input['recipient'] ?? '';
        $choices = team_message_recipient_choices($actor);
        if (!is_string($recipient) || ($recipient !== 'team' && !isset($choices[$recipient]))) {
            throw new RuntimeException('Choose a Staff, Operations Admin or Management recipient.', 422);
        }
        $subject = trim($input['subject'] ?? '');
        if (!preg_match('/\A.{1,140}\z/u', $subject)) {
            throw new RuntimeException('Enter a subject of up to 140 characters.', 422);
        }
        $location = $input['location'] ?? '';
        $lot = $location === '' ? null : ($lots[team_message_id($location)] ?? null);
        if ($location !== '' && $lot === null) throw new RuntimeException('Choose a valid parking location.', 422);
        $insert = $db->prepare('INSERT INTO team_message_threads (workspace_id, subject, location_name, city, updated_at)
            VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$workspace, $subject, $lot['name'] ?? null, $lot === null ? null : team_message_location_city($lot), $now]);
        $id = (int)$db->lastInsertId();
        if ($recipient !== 'team') {
            $target = $choices[$recipient];
            $address = $db->prepare('INSERT INTO team_message_recipients
                (workspace_id, thread_id, recipient_key, recipient_id, recipient_role, recipient_name) VALUES (?, ?, ?, ?, ?, ?)');
            $address->execute([$workspace, $id, $recipient, $target['id'], $target['role'], $target['name']]);
        }
    } else {
        $thread = team_message_thread($db, $workspace, team_message_id($input['thread_id'] ?? null), $actor);
        if (!$thread) throw new RuntimeException('Conversation not found.', 404);
        if ($thread['status'] === 'resolved') throw new RuntimeException('Reopen this conversation before replying.', 409);
        $id = (int)$thread['id'];
        $activity = $db->prepare('UPDATE team_message_threads SET updated_at = ? WHERE workspace_id = ? AND id = ?');
        $activity->execute([$now, $workspace, $id]);
    }

    $post = $db->prepare('INSERT INTO team_message_posts
        (workspace_id, thread_id, author_id, author_name, author_role, body, sent_at, submission_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $post->execute([$workspace, $id, $actor['id'], $actor['name'], $actor['role'], $body, $now, $submission]);
    return $id;
}

function team_message_update_status(PDO $db, string $workspace, array $actor, array $input): int {
    team_message_require_actor($actor);
    $action = $input['action'];
    $status = team_message_action_statuses($actor['role'])[$action] ?? null;
    if ($status === null) throw new RuntimeException('You do not have permission to change this conversation.', 403);
    $thread = team_message_thread($db, $workspace, team_message_id($input['thread_id'] ?? null), $actor);
    if (!$thread) throw new RuntimeException('Conversation not found.', 404);
    $id = (int)$thread['id'];
    if ($thread['status'] === $status) return $id;
    if (($action === 'escalate' && $thread['status'] === 'resolved')
        || ($action === 'reopen' && $thread['status'] !== 'resolved')) {
        throw new RuntimeException('The conversation status has changed. Refresh and try again.', 409);
    }
    $update = $db->prepare('UPDATE team_message_threads SET status = ?, updated_at = ? WHERE workspace_id = ? AND id = ?');
    $update->execute([$status, time(), $workspace, $id]);
    if ($action === 'escalate') {
        $invite = $db->prepare("INSERT INTO team_message_recipients
            (workspace_id, thread_id, recipient_key, recipient_id, recipient_role, recipient_name)
            SELECT ?, ?, 'role:superadmin', NULL, 'superadmin', 'All Management'
            WHERE EXISTS (SELECT 1 FROM team_message_recipients WHERE workspace_id=? AND thread_id=?)
            ON DUPLICATE KEY UPDATE recipient_key=VALUES(recipient_key)");
        $invite->execute([$workspace, $id, $workspace, $id]);
    }
    return $id;
}
