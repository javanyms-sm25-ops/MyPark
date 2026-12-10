<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/staff-leave.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$actor = me();
if (!$actor || !in_array($actor['role'], ['staff', 'admin', 'superadmin'], true)) {
    http_response_code($actor ? 403 : 401);
    exit;
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$request = $id === false ? null : (MyParkData::$records['staff_leave_requests'][$id] ?? null);
if (empty($request['evidence']) || ($actor['role'] === 'staff' && $request['staff_id'] !== $actor['id'])) {
    http_response_code(404);
    exit;
}

$query = mypark_database()->prepare('SELECT mime, bytes FROM staff_leave_evidence_parts
    WHERE workspace_id = ? AND leave_request_id = ? ORDER BY part_number');
$query->execute([MyParkData::workspace(), $id]);
$parts = $query->fetchAll();
$mime = $parts[0]['mime'] ?? '';
$extension = STAFF_LEAVE_EVIDENCE_TYPES[$mime] ?? null;
if ($extension === null) {
    http_response_code(404);
    exit;
}

$bytes = implode('', array_column($parts, 'bytes'));
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
$disposition = ($_GET['view'] ?? '') === '1' ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disposition . '; filename="leave-evidence-' . $id . '.' . $extension . '"');
if ($method === 'GET') echo $bytes;
