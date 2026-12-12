<?php

require_once __DIR__ . '/../includes/parking-capacity.php';
require_once __DIR__ . '/../includes/parking-layout-editor.php';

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

$day = ['start_mode' => 'scheduled', 'parking_date' => '2030-06-02', 'parking_time' => '23:30', 'hours' => '2'];
$start = (new DateTimeImmutable('2030-06-02T23:30:00+08:00'))->getTimestamp();
$now = $start - 86400;
$period = parking_reservation_period($day, $now);
expect_space_result($period === ['start' => $start, 'end' => $start + 7200, 'scheduled' => true],
    'Scheduled periods use Malaysia time and retain the duration across midnight.');
expect_space_error(422, fn() => parking_reservation_period(array_replace($day, ['parking_date' => '2030-06-31']), $now));
expect_space_error(422, fn() => parking_reservation_period(array_replace($day, ['parking_time' => '24:00']), $now));
expect_space_error(422, fn() => parking_reservation_period(array_replace($day, ['parking_date' => '2030-07-06']), $now));
expect_space_error(422, fn() => parking_reservation_period($day, $start));

$otherPeriod = ['start' => $period['end'], 'end' => $period['end'] + 3600, 'scheduled' => true];
$conflictingPeriod = ['start' => $period['end'] - 1, 'end' => $otherPeriod['end'], 'scheduled' => true];
$lease = parking_spaces_hold($lots, [], 93, 5, '0', $now, $period);
$otherLease = parking_spaces_hold($lots, [], 93, 6, '0', $now, $otherPeriod);
expect_space_result(count(parking_spaces_live_holds($lots[0], $now)) === 2, 'Adjacent periods on one bay can be held concurrently.');
expect_space_result(parking_spaces_view($lots[0], [], 5, $now)['bays'][0]['status'] === 'available',
    'Future holds do not occupy a bay now.');
expect_space_result(parking_spaces_view($lots[0], [], 5, $now, $period)['bays'][0]['held_by_you'],
    'The calendar highlights a hold only in the applicable period.');
expect_space_result(!parking_spaces_verify_hold($lots[0], 5, '0', $lease['token'], $now, $otherPeriod),
    'A scheduled hold cannot confirm a different start or end.');
expect_space_error(409, fn() => parking_spaces_select($lots[0], [], 'zone_b', 7, '0', $now, period: $conflictingPeriod));
expect_space_error(409, fn() => parking_spaces_set_unavailable($lots[0], [], '0', true, 1, $now));
parking_spaces_release($lots, 5, 93, '0', $lease['token']);
expect_space_result(parking_spaces_verify_hold($lots[0], 6, '0', $otherLease['token'], $now, $otherPeriod),
    'One driver can release their hold without touching an adjacent hold.');

$scheduledBooking = ['id' => 200, 'lot_id' => 93, 'bay_type' => 'zone_b', 'space_id' => '0', 'status' => 'scheduled',
    'starts_at' => $period['start'], 'expires_at' => $period['end']];
expect_space_result(parking_spaces_view($numberedLot, [$scheduledBooking], null, $now, $period)['bays'][0]['status'] === 'reserved',
    'A confirmed future booking marks the matching bay reserved when looking up that period.');
expect_space_result(parking_spaces_view($numberedLot, [$scheduledBooking], null, $start)['bays'][0]['status'] === 'occupied',
    'A scheduled booking appears occupied when it starts, even before a request persists the status transition.');
expect_space_result(parking_spaces_select($numberedLot, [$scheduledBooking], 'zone_b', 7, '0', $now, period: $otherPeriod) === '0',
    'A booking ending at the requested start does not block the next stay.');
expect_space_error(409, fn() => parking_spaces_publish($numberedLot, [$scheduledBooking], [], 1, $now));
expect_space_error(409, fn() => parking_spaces_set_unavailable($numberedLot, [$scheduledBooking], '0', true, 1, $now));
expect_space_result(parking_spaces_select($numberedLot, [array_replace($scheduledBooking, ['status' => 'cancelled'])],
    'zone_b', 7, '0', $now, period: $period) === '0', 'Cancelling a future reservation releases the period.');

expect_space_result(parking_spaces_normalize_polygon([[0, 0], [75, 3], [70, 100], [0, 100]])[1] === [75, 3],
    'The model preserves valid perspective-aligned coordinates.');
expect_space_error(422, fn() => parking_spaces_normalize_polygon([[0, 0], [75, 100], [70, 0], [0, 100]]));
expect_space_error(422, fn() => parking_spaces_normalize_polygon([[0, 0], [75, 3], [70, 1001], [0, 100]]));

require_once __DIR__ . '/../includes/tar-umt-layout.php';
$tarLots = [['id' => 4, 'name' => 'TAR UMT Sabah', 'capacity' => 1]];
$oldStay = ['id' => 5, 'lot_id' => 4, 'status' => 'active', 'expires_at' => time() + 900];
parking_install_tar_umt_layout($tarLots, [$oldStay]);
expect_space_result(parking_spaces_layout($tarLots[0]) === null, 'An active unnumbered stay defers installation.');
$oldStay['status'] = 'completed';
parking_install_tar_umt_layout($tarLots, [$oldStay]);
$tarBays = array_column(parking_spaces_view($tarLots[0], [$oldStay])['bays'], null, 'id');
expect_space_result($tarLots[0]['id'] === 4 && $tarLots[0]['capacity'] === 30, 'The preset upgrades the original site.');
expect_space_result(count($tarBays) === 30 && isset($tarBays['A01'], $tarBays['B05'], $tarBays['C10']), 'All 30 bay IDs are available.');
expect_space_result($tarBays['C01']['type'] === 'oku' && $tarBays['B05']['type'] === 'regular', 'OKU bays stay separate from paid bays.');
expect_space_result(is_file(dirname(__DIR__) . '/' . parking_layout_public_background($tarLots[0])['url']), 'The reference image ships with the layout.');
$tarLots[0]['parking_layout'] = parking_spaces_set_unavailable($tarLots[0], [], 'B05', true, 1);
parking_install_tar_umt_layout($tarLots, []);
expect_space_result(parking_spaces_find($tarLots[0], 'B05')['unavailable'], 'Repeat requests preserve live maintenance changes.');

// Older location totals can disagree with the numbered bays visible to drivers.
require_once __DIR__ . '/../includes/parking-availability.php';
$staleLot = array_replace($tarLots[0], ['capacity' => 1, 'oku_capacity' => 0]);
$liveStay = array_replace($session, ['lot_id' => $staleLot['id'], 'space_id' => 'A01']);
$staleLot['parking_holds']['C01'] = ['member_id' => 8, 'expires_at' => time() + 600];
$catalogLot = parking_availability_catalog([$staleLot], [$liveStay])[0];
$liveMap = parking_spaces_view($staleLot, [$liveStay]);
$summary = parking_monitor_summary($staleLot, [$liveStay], $liveMap);
expect_space_result($catalogLot['bays']['regular'] === ['capacity' => 28, 'occupied' => 1, 'available' => 26]
    && $catalogLot['bays']['oku'] === ['capacity' => 2, 'occupied' => 0, 'available' => 1],
    'Counts use the published bays, excluding an occupied, closed and held bay.');
expect_space_result($catalogLot['available'] === 27 && $catalogLot['available'] === $summary['available']
    && $summary['capacity'] === 30 && $catalogLot['capacity'] === $summary['capacity'],
    'The location card and live map agree even with stale location totals.');
unset($staleLot['parking_layout'], $staleLot['parking_holds']);
expect_space_result(parking_live_bay_counts($staleLot, [$liveStay])['regular']['available'] === 0,
    'Locations without a numbered layout still use configured capacity and live bookings.');

$existing = parking_spaces_layout($tarLots[0]);
parking_editor_validate_geometry($existing['bays'], true);
$signedOffCsv = parking_monitor_layout_csv($existing);
$draft = parking_editor_draft($tarLots[0], $existing['revision'], '', $signedOffCsv, '{}', []);
$tarLots[0]['parking_layout_draft'] = $draft;
expect_space_result(parking_spaces_layout($tarLots[0]) === $existing, 'Draft edits do not change the driver layout.');
expect_space_error(409, fn() => parking_editor_draft($tarLots[0], $existing['revision'], '', $signedOffCsv, '{}', []));
expect_space_error(409, fn() => parking_editor_draft($tarLots[0], $existing['revision'] - 1, $draft['version'], $signedOffCsv, '{}', []));
expect_space_result(parking_monitor_read_layout($signedOffCsv, $existing)[0]['polygon'] === $existing['bays'][0]['polygon'],
    'CSV round-tripping keeps existing photo outlines.');
$overlapping = $existing['bays'];
$overlapping[1]['x'] = $overlapping[0]['x'] + 1;
expect_space_error(422, fn() => parking_editor_validate_geometry($overlapping, true));
$rotated = $existing['bays'];
$rotated[0] = array_replace($rotated[0], ['x' => 0, 'rotation' => 45]);
expect_space_error(422, fn() => parking_editor_validate_geometry($rotated, false));

echo "Parking space model checks passed.\n";
