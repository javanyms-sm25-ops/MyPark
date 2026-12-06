<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/dashboard-data.php';

header('Cache-Control: private, no-store');
require_admin();
$actor = ops_actor();
try {
    oku_require_reviewer($actor);
} catch (RuntimeException $error) {
    http_response_code(403);
    exit(te($error->getMessage()));
}

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$okuQueuePage = 'admin/oku-verification.php';
if ($method === 'POST') {
    check_csrf();
    $input = $_POST;
    $action = $input['action'] ?? '';
    if (!in_array($action, ['oku_decide', 'oku_reviewer_access'], true)) {
        http_response_code(400);
        exit(te('Invalid request fields.'));
    }
    try {
        flash(ops_mutate($actor, $input));
    } catch (RuntimeException $error) {
        if ($error->getCode() === 403) {
            http_response_code(403);
            exit(te($error->getMessage()));
        }
        flash($error->getMessage());
    }
    $query = http_build_query(['oku_status' => oku_queue_filter($input['oku_status'] ?? null)]);
    header('Location: ' . mypark_page_url($okuQueuePage . '?' . $query), true, 303);
    exit;
}

head('OKU Verification');
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/dashboard.css') ?>">
<?php require dirname(__DIR__) . '/includes/oku-review-workspace.php'; ?>
<?php foot(showChatbot: false); ?>
