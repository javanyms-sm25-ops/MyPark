<?php
const MYPARK_JSON_REQUEST = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/work-patrol.php';
header('Cache-Control: private, no-store');
try {
    $actor=staff_actor();
    if ($_SERVER['REQUEST_METHOD']!=='POST') throw new RuntimeException('Use the Smart Patrol controls.',405);
    check_csrf();
    $db=mypark_database();
    if (!patrol_ready($db)) throw new RuntimeException('Apply the Smart Patrol migration first.',503);
    // The application holds the workspace lock, including while checking duty and inserting points.
    staff_json(patrol_change($db,$actor,$_POST,time()));
} catch (RuntimeException $error) {
    $code=$error->getCode();
    $status=in_array($code,[401,403,405,409,422,503],true)?$code:500;
    if ($status===500) error_log('Smart Patrol request failed (' . get_class($error) . ').');
    staff_json(['error'=>$status===500?'Smart Patrol is temporarily unavailable.':$error->getMessage()],$status);
}
