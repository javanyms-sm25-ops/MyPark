<?php
define('MYPARK_JSON_REQUEST', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/customer-onboarding.php';

header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
if ((me()['role'] ?? '') !== 'driver') {
    http_response_code(me() ? 403 : 401);
    exit('{"ok":false}');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('{"ok":false}');
}
check_csrf();

$action = $_POST['action'] ?? '';
$step = filter_var($_POST['step'] ?? null, FILTER_VALIDATE_INT);
$state = customer_onboarding_state();
$status = $state['status'] ?? '';
$stepLimits = ['guide_step' => CUSTOMER_ONBOARDING_STEPS, 'tour_step' => CUSTOMER_TOUR_STEPS];
if (isset($stepLimits[$action]) && ($step < 1 || $step > $stepLimits[$action])) {
    http_response_code(422);
    exit('{"ok":false}');
}
switch ($action) {
    case 'guide_step':
        $state[$status === 'completed' ? 'replay_step' : 'step'] = $step;
        break;
    case 'guide_skip':
        if ($status !== 'completed') $state['status'] = 'dismissed';
        unset($state['replay_step']);
        break;
    case 'guide_finish':
        $state['status'] = 'completed';
        $state['step'] = CUSTOMER_ONBOARDING_STEPS;
        $state['completed_at'] ??= gmdate(DATE_ATOM);
        unset($state['replay_step']);
        break;
    case 'tour_step':
        $state['tour_status'] = 'in_progress';
        $state['tour_step'] = $step;
        break;
    case 'tour_skip':
    case 'tour_finish':
        $state['tour_status'] = $action === 'tour_finish' ? 'completed' : 'dismissed';
        break;
    case 'hide_checklist':
        if (!empty($state['new_customer'])) $state['checklist_hidden'] = true;
        break;
    default:
        http_response_code(422);
        exit('{"ok":false}');
}
customer_onboarding_save($state);
echo '{"ok":true}';

