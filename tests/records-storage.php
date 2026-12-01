<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/database.php';

if (!preg_match('/\Amypark_test_[a-z0-9_]+\z/D', getenv('MYPARK_DB_NAME') ?: '')) {
    throw new RuntimeException('Use a disposable mypark_test_ database initialized with sql/database.sql.');
}
function expect_record(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$db = mypark_database();
$db->exec(file_get_contents(__DIR__ . '/fixtures/legacy-records.sql'));
$db->beginTransaction();
try {
    $workspace = 'records-fixture';
    $db->prepare('INSERT INTO mypark_workspaces (id) VALUES (?)')->execute([$workspace]);
    $id = str_repeat('a', 32);
    $proof = str_repeat('P', 400000);
    $photo = 'data:image/png;base64,' . str_repeat('A', 1500000);
    $passId = 'MP-0123456789ABCDEF';
    $pass = ['id' => $passId, 'user_id' => 4, 'plate' => 'TEST 1', 'price_cents' => 20000,
        'purchased_at' => 1796101200, 'starts_at' => 1796101200, 'ends_at' => 1798693200];
    $passPlan = ['price_cents' => 28000, 'on_sale' => false, 'revision' => 1, 'updated_at' => 1796104800, 'updated_by' => 1];
    $booking = [
        'id' => 41, 'user_id' => 4, 'lot_id' => 7, 'plate' => 'TEST 1', 'lot' => 'Example lot',
        'hours' => 0.5, 'fee' => 0.5, 'paid_amount_cents' => 50, 'status' => 'active',
        'created_at' => '2026-12-01 21:00', 'expires_at' => 1796122800,
    ];
    $coveredBooking = array_replace($booking, ['id' => 42, 'fee' => 0.0, 'paid_amount_cents' => 0,
        'parking_pass_id' => $passId, 'status' => 'completed']);
    $wallet = [
        'balance' => 29.50, 'pin_hash' => password_hash('123456', PASSWORD_DEFAULT),
        'pin_attempts' => ['payment' => ['count' => 1, 'until' => 1796122800]],
        'transactions' => [
            ['type' => 'topup', 'amount' => 10.50, 'status' => 'paid', 'reference' => 'example-topup'],
            ['type' => 'parking', 'amount' => 0.50, 'status' => 'paid', 'booking_id' => 41],
            ['type' => 'parking_pass', 'amount' => 200.00, 'status' => 'paid', 'reference' => $passId,
                'starts_at' => $pass['starts_at'], 'ends_at' => $pass['ends_at']],
        ],
    ];
    $receipt = ['id' => 'DEMO', 'type' => 'parking', 'at' => 1796122800, 'amount_cents' => 50, 'details' => ['Vehicle plate' => 'TEST 1']];
    $fine = ['id' => 1, 'plate' => 'TEST 1', 'amount_cents' => 2500, 'status' => 'unpaid', 'paid_at' => null,
        'parking_evidence' => ['lot_id' => 7, 'observation' => 'fixture']];
    $location = ['id' => 7, 'name' => 'Example lot', 'capacity' => 16, 'lat' => 5.9804, 'lng' => 116.0735,
        'photo' => $photo, 'legacy_label' => 'preserved'];
    $legacy = [
        ['demo_lots', 'lot-key', $location],
        ['demo_bookings', '0', $booking],
        ['demo_bookings', '1', $coveredBooking],
        ['parking_pass_plan', 'current', $passPlan],
        ['parking_passes', $passId, $pass],
        ['demo_wallets', '4', $wallet],
        ['demo_receipts', '4', ['DEMO' => $receipt]],
        ['demo_reviews', '0', ['user_id' => 4, 'rating' => 5, 'review' => '测试资料']],
        ['staff_fines', '1', $fine],
        ['staff_maintenance', '1', ['id' => 1, 'lot_id' => 7, 'assignee_id' => null, 'deleted_at' => null, 'title' => 'Example']],
        ['staff_audit', 'fine:1', [['action' => 'created', 'actor_id' => 3, 'before' => null, 'after' => $fine]]],
        ['staff_counters', 'fine', 1],
        ['staff_requests', 'request-key', ['fingerprint' => 'example', 'message' => 'Saved.']],
        ['staff_leave_requests', '1', ['id' => 1, 'staff_id' => 3, 'start_date' => '2026-12-01', 'reason' => 'Test', 'status' => 'pending']],
        ['oku_submissions', $id, ['id' => $id, 'member_id' => 4, 'status' => 'pending', 'proof_mime' => 'image/png', 'proof_bytes' => base64_encode($proof)]],
        ['oku_latest', '4', $id],
        ['parking_notifications', '4', ['abc' => ['id' => 'abc', 'type' => 'payment', 'amount_cents' => 50, 'read' => false]]],
        ['parking_zone_notice_at', '4', [7 => 1796122800]],
        ['pending_registrations', 'hash', ['token_hash' => 'hash', 'expires_at' => 1796122800, 'account' => [
            'name' => 'Example', 'email' => 'fixture@example.test', 'password' => password_hash('FixturePassword1!', PASSWORD_DEFAULT),
        ]]],
        ['last_booking_id', 'value', 41],
        ['ops_revision', 'value', 3],
    ];
    $write = $db->prepare('INSERT INTO mypark_records (workspace_id, collection, record_key, position, payload) VALUES (?, ?, ?, ?, ?)');
    $writePart = $db->prepare('INSERT INTO mypark_record_parts (workspace_id, collection, record_key, part_number, bytes) VALUES (?, ?, ?, ?, ?)');
    foreach ($legacy as $position => [$collection, $key, $value]) {
        $payload = mypark_table_json($value);
        $split = strlen($payload) > MYPARK_DATABASE_PART_BYTES;
        $write->execute([$workspace, $collection, $key, $position, $split ? 'null' : $payload]);
        if ($split) {
            foreach (str_split($payload, MYPARK_DATABASE_PART_BYTES) as $index => $bytes) {
                $writePart->execute([$workspace, $collection, $key, $index, $bytes]);
            }
        }
    }

    expect_record(MyParkData::migrateWorkspace($db, $workspace) === count($legacy), 'Migration did not move all collections.');
    expect_record(MyParkData::migrateWorkspace($db, $workspace) === 0, 'Migration is not idempotent.');
    $sourceCount = (int)$db->query("SELECT COUNT(*) FROM mypark_records WHERE workspace_id = 'records-fixture'")->fetchColumn();
    expect_record($sourceCount === 0, 'Migration left old records active.');
    expect_record((int)$db->query("SELECT COUNT(*) FROM mypark_record_parts WHERE workspace_id = 'records-fixture'")->fetchColumn() === 0, 'Migration left old split payloads.');
    expect_record(mypark_collection_load($db, $workspace, 'lots')[7] == $location, 'Location photo or metadata changed.');
    expect_record(mypark_collection_load($db, $workspace, 'wallets')[4] == $wallet, 'Wallet did not round-trip.');
    expect_record(mypark_collection_load($db, $workspace, 'parking_pass_plan')['current'] == $passPlan, 'Pass plan did not round-trip.');
    expect_record(mypark_collection_load($db, $workspace, 'parking_passes')[$passId] == $pass, 'Paid pass did not round-trip.');
    expect_record(mypark_collection_load($db, $workspace, 'bookings')[42]['parking_pass_id'] === $passId, 'Booking lost its pass reference.');
    expect_record(mypark_collection_load($db, $workspace, 'receipts')[4]['DEMO'] == $receipt, 'Receipt did not round-trip.');
    expect_record(mypark_table_load($db, $workspace, 'workspace_counters')['last_booking_id'] === 41, 'Booking counter lost.');
    expect_record((int)$db->query("SELECT COUNT(*) FROM wallet_transactions WHERE workspace_id = 'records-fixture' AND user_id = 4")->fetchColumn() === 3, 'Wallet transactions must be recorded individually.');
    expect_record((int)$db->query("SELECT SUM(OCTET_LENGTH(bytes)) FROM oku_proof_photos WHERE workspace_id = 'records-fixture'")->fetchColumn() === strlen($proof), 'OKU proof did not move.');
    expect_record($db->query("SELECT account_email FROM pending_registrations WHERE workspace_id = 'records-fixture'")->fetchColumn() === 'fixture@example.test', 'Pending registration columns not populated.');
    echo 'PASS all legacy collections migrate and dedicated tables preserve data.' . PHP_EOL;

    $old = mypark_collection_load($db, $workspace, 'wallets');
    $new = $old;
    // Wallet pages keep a reference while reading the balance and issuing receipts.
    $currentWallet =& $new[4];
    $currentWallet['balance'] -= 1;
    $currentWallet['transactions'][] = ['type' => 'parking', 'amount' => 1, 'status' => 'paid', 'booking_id' => 43];
    unset($currentWallet['pin_attempts']);
    $expectedTransactions = $currentWallet['transactions'];
    mypark_collection_save($db, $workspace, 'wallets', $old, $new);
    expect_record($currentWallet['transactions'] === $expectedTransactions, 'Saving removed transactions from the referenced wallet.');
    $savedWallets = mypark_collection_load($db, $workspace, 'wallets');
    expect_record($savedWallets[4]['transactions'] == $expectedTransactions, 'Existing wallet entries were lost.');
    expect_record($savedWallets == $new, 'Wallet change or PIN counter reset was lost.');
    unset($currentWallet);
    mypark_collection_save($db, $workspace, 'lots', ['lot-key' => $location], []);
    expect_record((int)$db->query("SELECT COUNT(*) FROM parking_location_photo_parts WHERE workspace_id = 'records-fixture'")->fetchColumn() === 0, 'Deleting a location left photo data.');
    echo 'PASS new writes update the ledger and photo cleanup works.' . PHP_EOL;

    $db->exec('SAVEPOINT old_booking');
    $write->execute([$workspace, 'bookings', '0', 0, mypark_table_json(array_replace($booking, ['status' => 'cancelled']))]);
    $conflicted = false;
    try { MyParkData::migrateWorkspace($db, $workspace); }
    catch (RuntimeException $error) { $conflicted = str_contains($error->getMessage(), 'conflict'); }
    expect_record($conflicted, 'A conflicting migration must not overwrite a booking.');
    expect_record(mypark_collection_load($db, $workspace, 'bookings')[41]['status'] === 'active', 'Migration overwrote the existing booking.');
    $db->exec('ROLLBACK TO SAVEPOINT old_booking');
    echo 'PASS conflicting rows are rejected instead of overwritten.' . PHP_EOL;
} finally {
    $db->rollBack();
}
