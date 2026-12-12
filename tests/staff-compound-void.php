<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Exercise the actual mutation handler in memory; no database is opened or saved.
require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/staff-data.php';

function me(): ?array { return $_SESSION['user'] ?? null; }
function expect_compound_void(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function reject_compound_void(array $actor, array $input, int $status, string $message): void {
    $before = MyParkData::$records;
    try {
        staff_change($actor, $input);
    } catch (RuntimeException $error) {
        expect_compound_void($error->getCode() === $status && $error->getMessage() === $message, 'Unexpected rejection.');
        expect_compound_void(MyParkData::$records === $before, 'Rejected operation changed records, payment evidence or audit history.');
        return;
    }
    throw new RuntimeException('An ineligible compound was voided.');
}

$actor = ['id' => 3, 'name' => 'Test Staff', 'role' => 'staff', 'blocked' => false];
$_SESSION = ['csrf' => str_repeat('a', 64), 'user' => $actor];
$fine = ['id' => 42, 'code' => 'F-000042', 'plate' => 'TEST 1234', 'amount_cents' => 3000,
    'created_by' => 3, 'created_at' => '2026-01-01T10:00:00+08:00', 'updated_at' => '2026-01-01T10:00:00+08:00',
    'status' => 'unpaid', 'version' => 1, 'paid_at' => null, 'payment_reference' => '', 'paid_amount_cents' => 0,
    'voided_at' => null, 'void_reason' => '', 'notes' => 'Retain the original notes.', 'photo_version' => 1];
$created = ['action' => 'created', 'before' => null, 'after' => $fine];
MyParkData::$records = ['users' => [$actor], 'staff_fines' => [42 => $fine], 'staff_maintenance' => [],
    'staff_audit' => ['fine:42' => [$created]], 'staff_counters' => ['fine' => 42, 'maintenance' => 0],
    'staff_revision' => 1, 'staff_requests' => []];
$initial = MyParkData::$records;
$input = ['action' => 'fine_void', 'csrf' => $_SESSION['csrf'], 'id' => '42', 'version' => '1', 'reason' => 'Incorrectly issued.'];

staff_change($actor, $input);
$voided = MyParkData::$records['staff_fines'][42];
expect_compound_void($voided['status'] === 'void' && $voided['version'] === 2 && $voided['void_reason'] === $input['reason']
    && !empty($voided['voided_at']), 'Unpaid compound could not be voided normally.');
expect_compound_void(array_diff_key($voided, array_flip(['status', 'version', 'void_reason', 'voided_at', 'updated_at']))
    === array_diff_key($fine, array_flip(['status', 'version', 'void_reason', 'voided_at', 'updated_at'])), 'Voiding erased original record fields.');
$history = MyParkData::$records['staff_audit']['fine:42'];
expect_compound_void(count($history) === 2 && $history[0] === $created && $history[1]['before'] === $fine
    && $history[1]['after'] === $voided, 'Original and new audit history were not retained.');
reject_compound_void($actor, array_replace($input, ['version' => '2']), 409, 'This compound is already void.');
echo "PASS unpaid voiding and repeat-void protection retain original details and audit history\n";

MyParkData::$records = $initial;
$paid = array_replace($fine, ['status' => 'paid', 'paid_at' => '2026-01-01T10:05:00+08:00',
    'payment_reference' => 'TEST-WALLET-42', 'paid_amount_cents' => 3000]);
MyParkData::$records['staff_fines'][42] = $paid;
MyParkData::$records['staff_audit']['fine:42'][] = ['action' => 'paid', 'before' => $fine, 'after' => $paid];
$payment = staff_fine_payment_record($paid, $actor);
reject_compound_void($actor, $input, 409, 'Only unpaid compounds can be voided.');
reject_compound_void($actor, array_replace($input, ['reason' => '']), 409, 'Only unpaid compounds can be voided.');
expect_compound_void(staff_fine_payment_record(MyParkData::$records['staff_fines'][42], $actor) === $payment,
    'Rejected void changed access to the payment record.');
MyParkData::$records['staff_fines'][42]['version'] = 2;
reject_compound_void($actor, $input, 409, 'This record has changed. Refresh it before trying again.');
reject_compound_void($actor, array_replace($input, ['version' => '2']), 409, 'Only unpaid compounds can be voided.');
echo "PASS paid compounds reject direct and stale void requests without changing payment evidence\n";

MyParkData::$records = $initial;
MyParkData::$records['staff_fines'][42] = array_replace($paid, ['status' => 'void', 'void_reason' => 'Historical void.']);
reject_compound_void($actor, $input, 409, 'This compound is already void.');
MyParkData::$records['staff_fines'][42] = array_replace($fine, ['status' => 'unknown']);
reject_compound_void($actor, $input, 409, 'Only unpaid compounds can be voided.');
MyParkData::$records = $initial;
MyParkData::$records['staff_fines'][42]['created_by'] = 8;
reject_compound_void($actor, $input, 403, 'You can only change records created by your Staff account.');
MyParkData::$records = $initial;
reject_compound_void($actor, array_replace($input, ['csrf' => 'invalid']), 403, 'Your session token has expired. Refresh and try again.');
echo "PASS historical records, unknown statuses, ownership and CSRF protection remain intact\n";
