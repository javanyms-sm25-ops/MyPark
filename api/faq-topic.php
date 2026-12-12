<?php

require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/faq-management.php';
header('Cache-Control: private, no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if ((me()['role'] ?? '') !== 'driver') {
    http_response_code(403);
    exit;
}
check_csrf();
faq_chat_record($_POST['topic'] ?? '');
http_response_code(204);
