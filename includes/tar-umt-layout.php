<?php

const TAR_UMT_LAYOUT_IMAGE = 'assets/images/parkingmaps/tar-umt-bay-layout.jpg';
const TAR_UMT_LAYOUT_WIDTH = 1672;
const TAR_UMT_LAYOUT_HEIGHT = 941;

function parking_is_tar_umt(array $lot): bool {
    $name = strtolower(str_replace(' ', '', trim($lot['name'])));
    return in_array($name, ['tarumtsabah', 'tarumtcarpark'], true);
}

function parking_tar_umt_bays(array $lot): array {
    // Each pair of edges follows the painted dividers on the supplied render.
    $edges = [
        'A' => [
            [[403,170],[526,177],[651,184],[774,191],[896,199],[1018,206],[1137,213],[1257,222],[1371,229],[1485,237],[1595,243]],
            [[354,276],[482,283],[610,290],[739,296],[865,304],[990,312],[1116,319],[1237,326],[1359,333],[1478,340],[1598,347]],
        ],
        'B' => [
            [[310,363],[441,370],[570,378],[701,385],[835,393],[965,400],[1097,407],[1226,415],[1351,422],[1478,430],[1601,436]],
            [[264,475],[400,483],[536,490],[672,498],[811,505],[944,512],[1079,521],[1212,527],[1347,535],[1476,543],[1607,550]],
        ],
        'C' => [
            [[231,560],[371,568],[514,576],[657,584],[797,592],[938,600],[1073,608],[1208,616],[1345,623],[1478,631],[1611,638]],
            [[185,678],[335,686],[482,694],[630,701],[774,708],[917,717],[1059,724],[1199,731],[1340,740],[1478,748],[1614,756]],
        ],
    ];
    $normalize = static fn(array $point): array => [
        (int)round(PARKING_LAYOUT_SIZE * $point[0] / TAR_UMT_LAYOUT_WIDTH),
        (int)round(PARKING_LAYOUT_SIZE * $point[1] / TAR_UMT_LAYOUT_HEIGHT),
    ];
    $current = array_column(parking_spaces_layout($lot)['bays'] ?? [], null, 'id');
    $paidType = parking_lot_zone($lot);
    $bays = [];
    foreach ($edges as $row => [$top, $bottom]) {
        for ($index = 0; $index < 10; $index++) {
            $id = $row . sprintf('%02d', $index + 1);
            $bays[] = [
                'id' => $id,
                'row' => $row,
                'type' => in_array($id, ['C01', 'C02'], true) ? 'oku' : $paidType,
                'x' => 45 + 92 * $index,
                'y' => 95 + 300 * (ord($row) - ord('A')),
                'width' => 82, 'depth' => 170, 'rotation' => 0,
                'unavailable' => $current[$id]['unavailable'] ?? false,
                'polygon' => array_map($normalize, [$top[$index], $top[$index + 1], $bottom[$index + 1], $bottom[$index]]),
            ];
        }
    }
    return $bays;
}

/** Install once per workspace on the existing site while the workspace row is locked. */
function parking_install_tar_umt_layout(array &$lots, array $bookings): void {
    $key = null;
    $archived = false;
    foreach ($lots as $index => $lot) {
        if (!parking_is_tar_umt($lot)) continue;
        if (isset($lot['tar_umt_layout_installed'])) return;
        if (isset($lot['deleted_at'])) {
            $archived = true;
            continue;
        }
        $key = $index;
        break;
    }
    if ($key === null) {
        // Use an existing archived site as evidence that the workspace intentionally removed it.
        if ($archived) return;
        $id = max(array_column($lots, 'id') ?: [0]) + 1;
        $lot = ['id' => $id, 'name' => 'TAR UMT Sabah', 'city' => 'Kota Kinabalu',
            'address' => 'No. 1, Jalan Alamesra, Alamesra, 88450', 'lat' => 6.02849, 'lng' => 116.12928,
            'rate' => PARKING_HOURLY_CENTS / 100];
    } else {
        $lot = $lots[$key];
    }
    $updated = array_replace($lot, ['capacity' => 30, 'oku_capacity' => 2, 'zone' => parking_lot_zone($lot)]);
    try {
        $updated['parking_layout'] = parking_spaces_publish($updated, $bookings, parking_tar_umt_bays($lot),
            parking_spaces_revision($lot), background: ['asset' => 'tar-umt']);
    } catch (RuntimeException $error) {
        // Leave legacy sessions and checkout holds intact. Try again after they end.
        if ($error->getCode() !== 409) throw $error;
        return;
    }
    $updated['tar_umt_layout_installed'] = true;
    if ($key !== null) $lots[$key] = $updated;
    else $lots[] = $updated;
}
