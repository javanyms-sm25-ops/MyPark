<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/demo-session.php';
require_once dirname(__DIR__) . '/includes/registration-verification.php';
require_once dirname(__DIR__) . '/includes/account-password.php';
require_once dirname(__DIR__) . '/includes/email-change.php';
require_once dirname(__DIR__) . '/includes/password-reset.php';
require_once dirname(__DIR__) . '/includes/login-attempts.php';
require_once dirname(__DIR__) . '/includes/parking-notifications.php';
require_once dirname(__DIR__) . '/includes/account-restrictions.php';
require_once dirname(__DIR__) . '/includes/dashboard-data.php';

if (!preg_match('/\Amypark_test_[a-z0-9_]+\z/D', getenv('MYPARK_DB_NAME') ?: '')) {
    throw new RuntimeException('Use a disposable mypark_test_ database initialized with sql/database.sql.');
}
date_default_timezone_set('Asia/Kuala_Lumpur');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
function verify_user_storage(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function user_storage_pass(string $name): void { echo 'PASS ' . $name . PHP_EOL; }

$attemptUsers = ['member' => ['email' => 'member@example.test', 'password' => password_hash('ExamplePass1!', PASSWORD_DEFAULT), 'blocked' => false]];
$now = 1800000000;
foreach ([[], ['unknown_login_attempts' => ['count' => LOGIN_ATTEMPT_LIMIT, 'expires_at' => $now + LOGIN_COOLDOWN_SECONDS]]] as $session) {
    $_SESSION = $session;
    for ($attempt = 0; $attempt <= LOGIN_ATTEMPT_LIMIT; $attempt++) {
        verify_user_storage(password_login_attempt($attemptUsers, 'unregistered@example.test', 'WrongPassword', $now)
            === ['error' => 'Incorrect email or password.'], 'Unregistered email must receive ordinary validation.');
    }
    verify_user_storage($_SESSION === $session && !isset($attemptUsers['member']['login_attempts']),
        'An unregistered email affected the session or a registered account.');
}
unset($_SESSION);
verify_user_storage(password_login_attempt($attemptUsers, 'MEMBER@example.test', 'ExamplePass1!', $now)
    === ['account_key' => 'member'], 'Unregistered attempts affected a valid sign-in.');
for ($attempt = 0; $attempt < LOGIN_ATTEMPT_LIMIT; $attempt++) {
    $lastAttempt = password_login_attempt($attemptUsers, 'member@example.test', 'WrongPassword', $now);
}
verify_user_storage($lastAttempt === ['retry_after' => LOGIN_COOLDOWN_SECONDS], 'Existing account cooldown was lost.');
user_storage_pass('unregistered emails receive validation while registered accounts retain their cooldown');

$db = mypark_database();
$db->exec(file_get_contents(__DIR__ . '/fixtures/legacy-records.sql'));
$workspace = 'users-storage-test';
$other = 'users-storage-other';
$db->beginTransaction();
$db->prepare('INSERT INTO mypark_workspaces (id) VALUES (?), (?)')->execute([$workspace, $other]);
$accounts = mypark_initial_users();
$accounts[3] += ['phone' => '+60 123456789', 'email_verified_at' => date(DATE_ATOM),
    'photo' => 'data:image/png;base64,' . str_repeat('A', 1500000), 'custom_profile_flag' => ['enabled' => true]];
$accounts[1]['can_review_oku'] = false;
$legacy = $db->prepare('INSERT INTO mypark_records (workspace_id, collection, record_key, position, payload) VALUES (?, ?, ?, ?, ?)');
$part = $db->prepare('INSERT INTO mypark_record_parts (workspace_id, collection, record_key, part_number, bytes) VALUES (?, ?, ?, ?, ?)');
foreach ($accounts as $key => $account) {
    if ($account['role'] === 'driver') $account['role'] = 'user';
    $payload = json_encode($account, JSON_THROW_ON_ERROR);
    $split = strlen($payload) > MYPARK_DATABASE_PART_BYTES;
    $legacy->execute([$workspace, 'demo_users', (string)$key, $key, $split ? 'null' : $payload]);
    if ($split) foreach (str_split($payload, MYPARK_DATABASE_PART_BYTES) as $number => $bytes) $part->execute([$workspace, 'demo_users', (string)$key, $number, $bytes]);
}
verify_user_storage(mypark_users_migrate($db, $workspace) === count($accounts), 'Legacy migration count differs.');
$loaded = mypark_users_load($db, $workspace);
foreach ($accounts as $key => $account) {
    $unexpected = array_diff(array_keys($loaded[$key] ?? []), array_keys($account));
    if ($unexpected) throw new RuntimeException('Unexpected migrated fields: ' . implode(', ', $unexpected));
    $missing = array_diff(array_keys($account), array_keys($loaded[$key] ?? []));
    if ($missing) throw new RuntimeException('Missing migrated fields: ' . implode(', ', $missing));
    foreach ($account as $field => $value) {
        if (($loaded[$key][$field] ?? null) != $value) {
            throw new RuntimeException('Migration changed field: ' . $key . '.' . $field
                . ' (' . gettype($value) . ' -> ' . gettype($loaded[$key][$field] ?? null) . ')');
        }
    }
}
verify_user_storage($loaded == $accounts && array_keys($loaded) === array_keys($accounts), 'Migration changed accounts or login keys: ' . json_encode(array_keys($loaded)));
verify_user_storage((int)$db->query("SELECT COUNT(*) FROM mypark_records WHERE collection IN ('users', 'demo_users')")->fetchColumn() === 0, 'Legacy accounts remain as a second source.');
verify_user_storage((int)$db->query('SELECT COUNT(*) FROM mypark_record_parts')->fetchColumn() === 0, 'Legacy chunks were not removed.');
verify_user_storage(mypark_users_migrate($db, $workspace) === 0, 'Migration is not idempotent.');
user_storage_pass('legacy migration preserves keys, hashes, optional fields and a photo over 1 MB');

$initial = mypark_initial_users();
mypark_users_save($db, $other, [], $initial);
verify_user_storage(count(mypark_users_load($db, $other)) === count($initial)
    && count(mypark_users_load($db, $workspace, '3')) === 1, 'Workspace or account filtering failed.');
user_storage_pass('workspaces allow independent IDs and emails; account-key filtering stays intact');

// Exercise the same shared persistence entry points used by every web page.
$workspaceProperty = new ReflectionProperty(MyParkData::class, 'workspaceId');
$workspaceProperty->setAccessible(true);
$workspaceProperty->setValue(null, $workspace);
$save = new ReflectionMethod(MyParkData::class, 'save');
$load = new ReflectionMethod(MyParkData::class, 'load');
$save->setAccessible(true);
$load->setAccessible(true);
MyParkData::$records = ['users' => $loaded];
$_SESSION = ['csrf' => 'test-csrf'];
$registration = ['name' => '测试 Member', 'email' => 'new-member@example.test', 'password' => password_hash('ExamplePass1!', PASSWORD_DEFAULT)];
registration_issue_link($registration, static function (string $email, string $token): void {});
registration_complete($_SESSION['registration_pending']['token_hash'], '');
$save->invoke(null, $db, ['users' => $loaded]);
$state = $load->invoke(null, $db, $workspace);
$memberKey = array_key_last($state['users']);
$member = $state['users'][$memberKey];
verify_user_storage($member['email'] === $registration['email'] && password_verify('ExamplePass1!', $member['password'])
    && $member['id'] === max(array_column($accounts, 'id')) + 1, 'Registered account cannot be loaded or authenticated.');
verify_user_storage((int)$db->query("SELECT COUNT(*) FROM mypark_records WHERE collection = 'users'")->fetchColumn() === 0, 'Registration wrote a JSON account.');
user_storage_pass('verified registration writes users and its password can authenticate');

MyParkData::$records = $state;
$_SESSION['mypark_account_key'] = (string)$memberKey;
change_account_password('ExamplePass1!', 'ChangedPass2!', 'ChangedPass2!');
$save->invoke(null, $db, $state);
$state = $load->invoke(null, $db, $workspace);
verify_user_storage(password_verify('ChangedPass2!', $state['users'][$memberKey]['password']), 'Password change was not saved.');
user_storage_pass('password changes persist in users');

MyParkData::$records = $state;
$member = $state['users'][$memberKey];
$_SESSION['password_reset_pending'] = ['email' => $member['email'], 'account_id' => $member['id'],
    'password_fingerprint' => hash('sha256', $member['password']), 'verified_at' => time(), 'expires_at' => time() + 60];
password_reset_complete('ResetPass3!', 'ResetPass3!');
$save->invoke(null, $db, $state);
$state = $load->invoke(null, $db, $workspace);
verify_user_storage(password_verify('ResetPass3!', $state['users'][$memberKey]['password']), 'Password reset was not saved.');
user_storage_pass('verified password reset persists in users');

MyParkData::$records = $state;
$member = $state['users'][$memberKey];
$_SESSION['user'] = $member;
$_SESSION['email_change_pending'] = ['account_id' => $member['id'], 'current_email' => $member['email'],
    'new_email' => 'updated-member@example.test', 'password_fingerprint' => hash('sha256', $member['password']),
    'expires_at' => time() + 60, 'verified' => true];
email_change_complete(MyParkData::$records['users'][$memberKey]);
MyParkData::$records['users'][$memberKey]['phone'] = '+60 987654321';
$save->invoke(null, $db, $state);
$state = $load->invoke(null, $db, $workspace);
verify_user_storage($state['users'][$memberKey]['email'] === 'updated-member@example.test' && $state['users'][$memberKey]['phone'] === '+60 987654321', 'Email or profile update was lost.');
user_storage_pass('verified email and profile changes persist');

MyParkData::$records = $state;
ops_mutate($state['users'][0], ['csrf' => 'test-csrf', 'action' => 'toggle_user', 'id' => (string)$member['id'],
    'expected_status' => 'active', 'status' => 'blocked', 'reason_code' => 'policy',
    'block_reason' => 'Parking policy violation', 'block_duration' => '7']);
$save->invoke(null, $db, $state);
$state = $load->invoke(null, $db, $workspace);
verify_user_storage($state['users'][$memberKey]['blocked'] === true, 'Admin blocking was lost.');
verify_user_storage($state['users'][$memberKey]['block_reason'] === 'Violation of system policies · Parking policy violation', 'Block reason was lost.');
$until = $state['users'][$memberKey]['blocked_until'];
verify_user_storage($until > time() + 6 * 86400, 'Block expiry was not saved.');
verify_user_storage(mypark_account_is_blocked(true, $until, $until - 1) && !mypark_account_is_blocked(true, $until, $until), 'Block expiry boundary is incorrect.');
verify_user_storage(blocked_login_error($state['users'][$memberKey])['error_params']['reason'] === 'Violation of system policies · Parking policy violation', 'The temporary block lost its login explanation.');
$expiredUsers = $state['users'];
$expiredUsers[$memberKey]['blocked_until'] = time() - 1;
$db->exec('SAVEPOINT expired_account_block');
mypark_users_save($db, $workspace, $state['users'], $expiredUsers);
$expiredAccount = mypark_users_load($db, $workspace, (string)$memberKey)[$memberKey];
verify_user_storage(!$expiredAccount['blocked'] && !isset($expiredAccount['block_reason']), 'The stored temporary block did not expire.');
$db->exec('ROLLBACK TO SAVEPOINT expired_account_block');
MyParkData::$records = $state;
ops_mutate($state['users'][0], ['csrf' => 'test-csrf', 'action' => 'toggle_user', 'id' => (string)$member['id'],
    'expected_status' => 'blocked', 'status' => 'active', 'block_reason' => 'Appeal reviewed and access restored.']);
$save->invoke(null, $db, $state);
$state = $load->invoke(null, $db, $workspace);
verify_user_storage($state['users'][$memberKey]['blocked'] === false, 'Admin unblocking was lost.');
verify_user_storage(!isset($state['users'][$memberKey]['block_reason']), 'Unblocking retained the old reason.');
user_storage_pass('Super Admin block and unblock persist account status and reason');

foreach (['email', 'id'] as $field) {
    $duplicate = $state['users'][$memberKey];
    $duplicate['id'] = $field === 'id' ? 1 : 99;
    $duplicate['email'] = $field === 'email' ? $state['users'][0]['email'] : 'another@example.test';
    $db->exec('SAVEPOINT duplicate_user');
    $rejected = false;
    try { mypark_users_save($db, $workspace, $state['users'], $state['users'] + ['duplicate' => $duplicate]); }
    catch (PDOException $error) { $rejected = $error->getCode() === '23000'; }
    $db->exec('ROLLBACK TO SAVEPOINT duplicate_user');
    verify_user_storage($rejected && mypark_users_load($db, $workspace) == $state['users'], 'Duplicate account replaced an existing user.');
}
user_storage_pass('duplicate emails and IDs fail without overwriting accounts');

$changed = $state['users'];
unset($changed[3]);
mypark_users_save($db, $workspace, $state['users'], $changed);
verify_user_storage((int)$db->query("SELECT COUNT(*) FROM user_photo_parts WHERE workspace_id = 'users-storage-test'")->fetchColumn() === 0, 'Deleted account left profile photo chunks.');
mypark_users_save($db, $workspace, $changed, $state['users']);
$db->commit();
user_storage_pass('account deletion cleans up photo chunks');

$member = $state['users'][$memberKey];
$session = ['mypark_workspace' => $workspace, 'mypark_account_key' => (string)$memberKey, 'user' => $member,
    'demo_login' => ['password_fingerprint' => hash('sha256', $member['password'])]];
verify_user_storage(MyParkData::readParkingState($session)['role'] === 'driver', 'Background parking authentication failed.');
$session['demo_login']['password_fingerprint'] = str_repeat('0', 64);
$rejected = false;
try { MyParkData::readParkingState($session); }
catch (RuntimeException $error) { $rejected = $error->getCode() === 403; }
verify_user_storage($rejected, 'Old password sessions were accepted.');
user_storage_pass('background parking reads authenticate users and reject stale sessions');
echo 'Verified 11 user storage groups.' . PHP_EOL;
