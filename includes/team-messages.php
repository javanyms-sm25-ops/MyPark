<?php

const TEAM_MESSAGE_STATUSES = ['open' => 'Open', 'escalated' => 'Escalated to Super Admin', 'resolved' => 'Resolved'];

function team_message_id(mixed $value): ?int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function team_message_filter_text(mixed $value): string {
    return is_string($value) && !str_contains($value, "\0") ? mb_substr(trim($value), 0, 120, 'UTF-8') : '';
}

function team_message_list(PDO $db, string $workspace, string $tab, string $city, string $search, int $page): array {
    $conditions = ['t.workspace_id = ?', $tab === 'resolved' ? "t.status = 'resolved'" : "t.status IN ('open', 'escalated')"];
    $params = [$workspace];
    if ($city !== '') {
        $conditions[] = 't.city = ?';
        $params[] = $city;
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
    $pages = max(1, (int)ceil((int)$count->fetchColumn() / $size));
    $page = min($page, $pages);
    $offset = ($page - 1) * $size;
    $list = $db->prepare("SELECT t.* FROM team_message_threads t WHERE $where
        ORDER BY (t.status = 'escalated') DESC, t.updated_at DESC, t.id DESC LIMIT $size OFFSET $offset");
    $list->execute($params);
    return ['rows' => $list->fetchAll(), 'page' => $page, 'pages' => $pages];
}

function team_message_thread(PDO $db, string $workspace, ?int $id): ?array {
    if ($id === null) return null;
    $query = $db->prepare('SELECT * FROM team_message_threads WHERE workspace_id = ? AND id = ?');
    $query->execute([$workspace, $id]);
    return $query->fetch() ?: null;
}

function team_message_posts(PDO $db, string $workspace, int $id): array {
    $query = $db->prepare('SELECT author_name, author_role, body, sent_at FROM team_message_posts
        WHERE workspace_id = ? AND thread_id = ? ORDER BY id');
    $query->execute([$workspace, $id]);
    return $query->fetchAll();
}

function team_message_action_statuses(string $role): array {
    $actions = [];
    if ($role !== 'superadmin') $actions['escalate'] = 'escalated';
    if ($role !== 'staff') $actions += ['resolve' => 'resolved', 'reopen' => 'open'];
    return $actions;
}

function team_message_send(PDO $db, string $workspace, array $actor, array $input, array $lots): int {
    $submission = $input['submission'] ?? '';
    if (!preg_match('/\A[0-9a-f]{32}\z/', $submission)) throw new RuntimeException('Invalid request fields.', 400);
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
        $subject = trim($input['subject'] ?? '');
        if (!preg_match('/\A.{1,140}\z/u', $subject)) {
            throw new RuntimeException('Enter a subject of up to 140 characters.', 422);
        }
        $location = $input['location'] ?? '';
        $lot = $location === '' ? null : ($lots[team_message_id($location)] ?? null);
        if ($location !== '' && $lot === null) throw new RuntimeException('Choose a valid parking location.', 422);
        $insert = $db->prepare('INSERT INTO team_message_threads (workspace_id, subject, location_name, city, updated_at)
            VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$workspace, $subject, $lot['name'] ?? null, $lot['city'] ?? null, $now]);
        $id = (int)$db->lastInsertId();
    } else {
        $thread = team_message_thread($db, $workspace, team_message_id($input['thread_id'] ?? null));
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
    $action = $input['action'];
    $status = team_message_action_statuses($actor['role'])[$action] ?? null;
    if ($status === null) throw new RuntimeException('You do not have permission to change this conversation.', 403);
    $thread = team_message_thread($db, $workspace, team_message_id($input['thread_id'] ?? null));
    if (!$thread) throw new RuntimeException('Conversation not found.', 404);
    $id = (int)$thread['id'];
    if ($thread['status'] === $status) return $id;
    if (($action === 'escalate' && $thread['status'] === 'resolved')
        || ($action === 'reopen' && $thread['status'] !== 'resolved')) {
        throw new RuntimeException('The conversation status has changed. Refresh and try again.', 409);
    }
    $update = $db->prepare('UPDATE team_message_threads SET status = ?, updated_at = ? WHERE workspace_id = ? AND id = ?');
    $update->execute([$status, time(), $workspace, $id]);
    return $id;
}
