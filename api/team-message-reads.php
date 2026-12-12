<?php
define('MYPARK_JSON_REQUEST', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/team-messages.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
if (!me()) { http_response_code(401); exit('{"ok":false}'); }
require_login();
$actor = MyParkData::$records['users'][$_SESSION['mypark_account_key']] ?? [];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    team_message_require_actor($actor);
    if (!in_array($method, ['GET', 'POST'], true)) { header('Allow: GET, POST'); throw new RuntimeException('Invalid request.', 405); }
    if ($method === 'POST') check_csrf(['post_ids']);
    $input = $method === 'POST' ? $_POST : $_GET;
    $threadId = team_message_id($input['thread_id'] ?? null);
    if ($threadId === null) throw new RuntimeException('Conversation not found.', 404);
    $db = mypark_database();
    if (!team_message_reads_ready($db)) throw new RuntimeException('Read receipts are temporarily unavailable.', 503);
    $workspace = MyParkData::workspace();
    if ($method === 'POST') {
        $ids = $input['post_ids'] ?? null;
        if (!is_array($ids)) throw new RuntimeException('Invalid request fields.', 422);
        mypark_database_action($db, static fn() => team_message_mark_seen($db, $workspace, $threadId, $actor, $ids));
    }
    echo json_encode(['ok' => true, 'seen' => team_message_read_state($db, $workspace, $threadId, $actor)], JSON_THROW_ON_ERROR);
} catch (RuntimeException $error) {
    http_response_code(in_array($error->getCode(), [400,403,404,405,422,503], true) ? $error->getCode() : 500);
    echo json_encode(['ok' => false], JSON_THROW_ON_ERROR);
}
