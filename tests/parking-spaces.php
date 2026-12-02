<?php

require_once __DIR__ . '/../includes/parking-capacity.php';

function expect_space_result(bool $test, string $label): void {
    if (!$test) throw new RuntimeException($label);
}

function expect_space_error(int $status, callable $action): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        if ($error->getCode() === $status) return;
        throw $error;
    }
    throw new RuntimeException("Expected error status $status.");
}

$now = time();
$lot = ['id' => 42, 'capacity' => 3, 'oku_capacity' => 1, 'zone' => 'regular'];
$bays = [
    ['id' => 'a01', 'row' => 'A', 'x' => 100, 'y' => 100, 'width' => 100, 'depth' => 160, 'type' => 'regular'],
    ['id' => 'A02', 'row' => 'A', 'x' => 230, 'y' => 100, 'width' => 100, 'depth' => 160, 'type' => 'regular'],
    ['id' => 'A03', 'row' => 'A', 'x' => 360, 'y' => 100, 'width' => 100, 'depth' => 160, 'type' => 'oku'],
];
$session = ['id' => 101, 'lot_id' => 42, 'bay_type' => 'regular', 'status' => 'active', 'expires_at' => $now + 100];

expect_space_result(parking_spaces_select($lot, [], 'regular', 5) === null, 'Legacy lot uses aggregate selection.');
expect_space_error(409, fn() => parking_spaces_select($lot, [], 'regular', 5, 'A01'));
expect_space_error(422, fn() => parking_spaces_publish($lot, [], array_slice($bays, 1), 0, $now));
expect_space_error(422, fn() => parking_spaces_publish($lot, [], [$bays[0], $bays[0], $bays[2]], 0, $now));
expect_space_error(409, fn() => parking_spaces_publish($lot, [$session], $bays, 0, $now));
$lot['parking_layout'] = parking_spaces_publish($lot, [], $bays, 0, $now);
expect_space_error(422, fn() => parking_spaces_publish($lot, [], [
    $bays[0], array_replace($bays[1], ['x' => 100]), $bays[2],
], 1, $now));
expect_space_error(422, fn() => parking_spaces_publish($lot, [], [
    $bays[0], array_replace($bays[1], ['x' => 999]), $bays[2],
], 1, $now));

expect_space_result(parking_spaces_find($lot, 'a01')['id'] === 'A01', 'Bay numbers are canonical.');
expect_space_error(409, fn() => parking_spaces_select($lot, [], 'regular', 5, 'A03'));
expect_space_result(parking_spaces_select($lot, [], 'oku', 5) === 'A03', 'Type limits bay selection.');

$lots = [$lot];
$hold = parking_spaces_hold($lots, [], 42, 5, 'a01', $now);
expect_space_result(parking_bay_counts($lots[0], [])['regular']['available'] === 1, 'Availability excludes hold.');
$mine = parking_spaces_view($lots[0], [], 5, $now);
$other = parking_spaces_view($lots[0], [], 6, $now);
expect_space_result($mine['bays'][0]['status'] === 'held' && $mine['bays'][0]['held_by_you'], 'Staff and drivers see hold status and owner sees their own marker.');
expect_space_result(!$other['bays'][0]['held_by_you'] && !str_contains(json_encode($other), $hold['token']), 'Shared map excludes private hold details.');
expect_space_error(409, function () use (&$lots, $now): void {
    parking_spaces_hold($lots, [], 42, 6, 'A01', $now);
});
expect_space_error(409, function () use (&$lots, $now): void {
    parking_spaces_hold($lots, [], 42, 5, 'MISSING', $now);
});
expect_space_result(parking_spaces_verify_hold($lots[0], 5, 'A01', $hold['token'], $now), 'Failed choices leave original hold intact.');
expect_space_error(409, fn() => parking_spaces_set_unavailable($lots[0], [], 'A01', true, 1, $now));
expect_space_error(409, fn() => parking_spaces_publish($lots[0], [], [], 1, $now));

$newHold = parking_spaces_hold($lots, [], 42, 5, 'A01', $now + 1);
parking_spaces_release($lots, 5, 42, 'A01', $hold['token']);
expect_space_result(parking_spaces_verify_hold($lots[0], 5, 'A01', $newHold['token'], $now + 1), 'Old review cannot remove a renewed hold.');
expect_space_result(!parking_spaces_verify_hold($lots[0], 5, 'A01', $newHold['token'], $newHold['expires_at']), 'Lease ends at the expiry second.');
expect_space_result(parking_spaces_select($lots[0], [], 'regular', 6, 'A01', $newHold['expires_at']) === 'A01', 'Expired review frees the bay.');
parking_spaces_release($lots, 5, 42, 'A01', $newHold['token']);

$session['space_id'] = 'A01';
expect_space_result(parking_spaces_view($lot, [$session], 6, $now)['bays'][0]['status'] === 'occupied', 'Active session occupies the numbered bay.');
expect_space_error(409, fn() => parking_spaces_select($lot, [$session], 'regular', 6, 'A01', $now));
expect_space_error(409, fn() => parking_spaces_set_unavailable($lot, [$session], 'A01', true, 1, $now));
expect_space_error(409, fn() => parking_spaces_publish($lot, [$session], [], 1, $now));
expect_space_result(parking_spaces_select($lot, [$session], 'regular', 6, 'A01', $session['expires_at']) === 'A01', 'Expired session frees the numbered bay.');
$cancelled = array_replace($session, ['status' => 'cancelled']);
expect_space_result(parking_spaces_select($lot, [$cancelled], 'regular', 6, 'A01', $now) === 'A01', 'Cancellation frees the numbered bay.');

$lot['parking_layout'] = parking_spaces_set_unavailable($lot, [$session], 'A02', true, 1, $now);
expect_space_error(409, fn() => parking_spaces_set_unavailable($lot, [], 'A02', false, 1, $now));
expect_space_error(409, fn() => parking_spaces_select($lot, [], 'regular', 6, 'A02', $now));
expect_space_result(parking_bay_counts($lot, [])['regular']['available'] === 1, 'Availability excludes maintenance closure.');
$lot['parking_layout'] = parking_spaces_publish($lot, [$cancelled], [], 2, $now);
expect_space_result(parking_spaces_layout($lot) === null && parking_spaces_revision($lot) === 3, 'Clearing the layout preserves the version.');

$numberedLot = ['id' => 93, 'capacity' => 1, 'zone' => 'zone_b'];
$numberedLot['parking_layout'] = parking_spaces_publish($numberedLot, [], [
    array_replace($bays[0], ['id' => '0', 'type' => 'zone_b']),
], 0, $now);
$lots = [$numberedLot];
expect_space_result(parking_spaces_select($lots[0], [], 'zone_b', 5, '0', $now) === '0', 'Numeric bay IDs stay strings.');
$numberedHold = parking_spaces_hold($lots, [], 93, 5, '0', $now);
expect_space_result(parking_spaces_verify_hold($lots[0], 5, '0', $numberedHold['token'], $now), 'Numeric bay IDs can be held.');
parking_spaces_release($lots, 5, 93, '0', $numberedHold['token']);
expect_space_result(parking_spaces_active_holds($lots[0], $now) === [], 'Numeric bay IDs can be released.');

echo "Parking space model checks passed.\n";
