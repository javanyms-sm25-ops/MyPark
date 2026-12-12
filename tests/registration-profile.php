<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!preg_match('/\Amypark_test_[a-z0-9_]+\z/D', getenv('MYPARK_DB_NAME') ?: '')) {
    throw new RuntimeException('Use a disposable mypark_test_ database initialized with sql/database.sql.');
}
require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/registration-verification.php';

function verify_registration(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function reject_registration(callable $operation, int $code): void {
    try { $operation(); } catch (RuntimeException $error) {
        verify_registration($error->getCode() === $code, 'Unexpected validation status.');
        return;
    }
    throw new RuntimeException('Invalid registration input was accepted.');
}

date_default_timezone_set('Asia/Kuala_Lumpur');
$private = sys_get_temp_dir() . '/mypark-registration-test-' . bin2hex(random_bytes(8));
mkdir($private, 0700);
session_save_path($private);
$_SESSION = [];
$photoKeys = [];
$publicPhotos = [];
$db = mypark_database();
$db->beginTransaction();
try {
    verify_registration(registration_profile_fields([]) === [[], []], 'Optional fields became required.');
    verify_registration(registration_profile_fields(['birth_month' => '', 'birth_day' => '', 'birth_year' => '']) === [[], []], 'Blank date dropdowns became required.');
    foreach ([['birth_month' => '5'], ['birth_day' => '12'], ['birth_year' => '2000'], ['birth_year' => '2019'],
        ['birth_month' => '5', 'birth_day' => '12'], ['birth_month' => '5', 'birth_year' => '2000'],
        ['birth_day' => '12', 'birth_year' => '2000'], ['birth_month' => '', 'birth_day' => '', 'birth_year' => '2000', 'birth_date' => '2000-05-12']] as $partial) {
        verify_registration(registration_profile_fields($partial) === [[], []], 'Partial optional birthday blocked registration or became a stored date.');
    }
    verify_registration(registration_profile_fields(['birth_month' => '2', 'birth_day' => '29', 'birth_year' => '2000'])[0]['birth_date'] === '2000-02-29', 'Dropdown date did not retain ISO storage.');
    $birthLimit = registration_birth_date_max();
    $birthLimitDate = new DateTimeImmutable($birthLimit, new DateTimeZone('Asia/Kuala_Lumpur'));
    foreach ([$birthLimit, $birthLimitDate->modify('-1 day')->format('Y-m-d')] as $adultDate) {
        verify_registration(registration_profile_fields(['birth_date' => $adultDate]) === [['birth_date' => $adultDate], []], 'Eligible adult birthday rejected.');
    }
    $tooYoung = $birthLimitDate->modify('+1 day')->format('Y-m-d');
    verify_registration((registration_profile_fields(['birth_date' => $tooYoung])[1]['birth_date'] ?? '') === 'You must be at least 18 years old.', 'Under-18 ISO date accepted.');
    [$youngYear, $youngMonth, $youngDay] = explode('-', $tooYoung);
    verify_registration(isset(registration_profile_fields(['birth_year' => $youngYear, 'birth_month' => $youngMonth, 'birth_day' => $youngDay])[1]['birth_date']), 'Under-18 dropdown date accepted.');
    foreach (['2024-02-29' => '2006-02-28', '2026-02-28' => '2008-02-28', '2026-03-01' => '2008-03-01'] as $today => $expected) {
        verify_registration(registration_birth_date_max(new DateTimeImmutable($today, new DateTimeZone('Asia/Kuala_Lumpur'))) === $expected, 'Leap-day age cutoff changed.');
    }
    verify_registration(registration_birth_date_max(new DateTimeImmutable('2026-12-11 16:01:00', new DateTimeZone('UTC'))) === '2008-12-12', 'Age cutoff ignored the Malaysian calendar day.');
    foreach ([['birth_month' => '2', 'birth_day' => '29', 'birth_year' => '2001'], ['birth_month' => [], 'birth_day' => '', 'birth_year' => ''], ['birth_month' => '13', 'birth_day' => '1', 'birth_year' => '2000']] as $parts) {
        verify_registration(isset(registration_profile_fields($parts)[1]['birth_date']), 'Malformed or complete invalid date dropdowns accepted.');
    }
    foreach (['2025-02-29', '1899-12-31', '2999-01-01', "2000-01-01\0", ['2000-01-01']] as $date) {
        verify_registration(isset(registration_profile_fields(['birth_date' => $date])[1]['birth_date']), 'Invalid birth date accepted.');
    }
    verify_registration(isset(registration_profile_fields(['phone' => str_repeat('1', 51)])[1]['phone']), 'Oversized phone accepted.');
    verify_registration(isset(registration_profile_fields(['phone' => []])[1]['phone']), 'Array phone accepted.');
    foreach (['nope', '012nope345', '+60123456789', '012-3456789', '012 3456789', ' 0123456789', '0123456789 ', ' ', "0123456789\n", '１２３', '١٢٣'] as $phone) {
        verify_registration(isset(registration_profile_fields(['phone' => $phone])[1]['phone']), 'Non-digit phone was accepted or silently rewritten.');
    }
    foreach (['0', '0123456789', str_repeat('0', 50)] as $phone) {
        [$validPhone, $phoneErrors] = registration_profile_fields(['phone' => $phone]);
        verify_registration(!$phoneErrors && $validPhone['phone'] === $phone, 'Valid digits or leading zeroes changed.');
    }
    verify_registration(registration_profile_fields(['phone' => '']) === [[], []], 'Blank optional phone was rejected.');
    [$details, $errors] = registration_profile_fields(['phone' => '0123456789', 'birth_date' => '2000-02-29']);
    verify_registration(!$errors && $details === ['phone' => '0123456789', 'birth_date' => '2000-02-29'], 'Valid optional details changed.');
    reject_registration(static fn() => registration_profile_image('not an image'), 422);
    reject_registration(static fn() => registration_profile_image(str_repeat('x', 2_000_001)), 422);
    verify_registration(registration_profile_upload(null) === null, 'Blank photo became required.');
    echo "PASS optional fields, dates, phone digits and length, image types and size validation\n";

    $workspace = 'registration-profile-test';
    $db->prepare('INSERT INTO mypark_workspaces (id) VALUES (?)')->execute([$workspace]);
    (new ReflectionProperty(MyParkData::class, 'workspaceId'))->setValue(null, $workspace);
    MyParkData::$records = ['users' => [], 'pending_registrations' => []];
    $password = 'RegistrationTest1!';
    $plain = ['name' => 'Optional Test', 'email' => 'optional@example.test', 'password' => password_hash($password, PASSWORD_DEFAULT)]
        + registration_profile_fields(['birth_year' => '2000'])[0];
    $token = '';
    $deliver = static function (string $email, string $value) use (&$token): void { $token = $value; };
    registration_issue_link($plain, $deliver);
    $hash = hash('sha256', $token);
    registration_complete($hash, '');
    $without = MyParkData::$records['users'][0];
    verify_registration(array_intersect_key($without, ['phone' => true, 'birth_date' => true, 'photo' => true]) === [], 'Blank optional fields created data.');
    verify_registration(!empty($without['email_verified_at']) && $without['onboarding']['status'] === 'pending', 'Original verification/onboarding changed.');
    echo "PASS registration without any optional details retains existing verification and onboarding\n";

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aC1cAAAAASUVORK5CYII=');
    $key = registration_stage_profile_photo(registration_profile_image($png));
    $photoKeys[] = $key;
    $with = ['name' => 'Photo Test', 'email' => 'photo@example.test', 'password' => password_hash($password, PASSWORD_DEFAULT)]
        + $details + ['registration_photo' => $key];
    registration_issue_link($with, $deliver);
    $firstHash = hash('sha256', $token);
    $pending = MyParkData::$records['pending_registrations'];
    mypark_table_save($db, $workspace, 'pending_registrations', [], $pending);
    $reloaded = mypark_table_load($db, $workspace, 'pending_registrations');
    verify_registration($reloaded[$firstHash]['account'] == $with, 'Optional details or photo key lost in database storage.');
    MyParkData::$records['pending_registrations'] = $reloaded;
    registration_issue_link($_SESSION['registration_pending']['account'], $deliver);
    $hash = hash('sha256', $token);
    verify_registration($firstHash !== $hash && !isset(MyParkData::$records['pending_registrations'][$firstHash]), 'Resend did not replace the old token.');
    verify_registration(MyParkData::$records['pending_registrations'][$hash]['account'] === $with, 'Resend discarded optional details.');
    $_SESSION = []; // Confirmation in another browser must still find all stored details.
    reject_registration(static fn() => registration_complete($hash, 'wrong password'), 422);
    verify_registration(count(MyParkData::$records['users']) === 1, 'Wrong password created an account.');
    registration_complete($hash, $password);
    $photoAccount = MyParkData::$records['users'][1];
    $publicPhotos[] = $photoAccount['photo_file'];
    verify_registration($photoAccount['phone'] === $details['phone'] && $photoAccount['birth_date'] === $details['birth_date'], 'Verified profile details lost.');
    verify_registration($photoAccount['photo'] === 'data:image/png;base64,' . base64_encode($png), 'Verified photo changed.');
    verify_registration(!isset($photoAccount['registration_photo']), 'Private cache key leaked into the user profile.');
    mypark_users_save($db, $workspace, [], MyParkData::$records['users']);
    $users = mypark_users_load($db, $workspace);
    verify_registration($users[1]['phone'] === $details['phone'] && $users[1]['birth_date'] === $details['birth_date']
        && $users[1]['photo'] === $photoAccount['photo'], 'Verified details lost after account reload.');
    echo "PASS pending database reload, resend, cross-browser password check and verified profile/photo persistence\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach ($photoKeys as $key) registration_discard_profile_photo(['registration_photo' => $key]);
    foreach ($publicPhotos as $filename) {
        if (preg_match('/\A[a-f0-9]{32}\.png\z/', $filename)) {
            $path = dirname(__DIR__) . '/assets/images/profiles/' . $filename;
            if (is_file($path)) unlink($path);
        }
    }
    if (is_dir($private . '/registration-photos')) rmdir($private . '/registration-photos');
    rmdir($private);
}
