<?php

require_once __DIR__ . '/receipt-data.php';
require_once __DIR__ . '/staff-data.php';

const MEMBER_NAMES = ['Alya Karim', 'Ben Liew', 'Grace Wong', 'Hakim Omar', 'Lina Goh', 'Mira James', 'Nur Jamil', 'Raymond Lim', 'Sofia Hassan', 'Zafir Tan'];
const SHARED_SCOPE = 'shared';

function presentation_query(string $sql, array $params): PDOStatement {
    $query = mypark_database()->prepare($sql);
    $query->execute($params);
    return $query;
}

function presentation_book(array $member, array $lot, string $slot, int $starts, int $hours, string $status, int $paidAt): void {
    $records = &MyParkData::$records;
    $end = $starts + $hours * 3600;
    if (in_array($status, ['scheduled', 'active'], true)) {
        $period = ['start' => $starts, 'end' => $end];
        if (isset(parking_spaces_active_holds($lot, time(), $period)[$slot])) return;
        if (($records['wallets'][$member['id']]['balance'] ?? 0) < $hours * (float)$lot['rate']) return;
        foreach ($records['bookings'] as $existing) {
            $sameBay = ($existing['lot_id'] ?? null) === $lot['id'] && ($existing['space_id'] ?? null) === $slot;
            $sameVehicle = ($existing['plate'] ?? null) === $member['plate'];
            if (($sameBay || $sameVehicle) && parking_booking_overlaps($existing, $period, time())) return;
        }
    }
    $id = ($records['last_booking_id'] ?? 0) + 1;
    $records['last_booking_id'] = $id;
    $fee = $status === 'cancelled' ? 0 : $hours * (float)$lot['rate'];
    $created = date('Y-m-d H:i', $paidAt);
    $records['bookings'][] = [
        'id' => $id, 'user_id' => $member['id'], 'user' => $member['name'], 'lot_id' => $lot['id'],
        'lot' => $lot['name'], 'city' => $lot['city'] ?? null, 'slot' => $slot, 'space_id' => $slot,
        'plate' => $member['plate'], 'vehicle_id' => $member['vehicle'], 'bay_type' => 'regular',
        'booked_bay_type' => 'regular', 'status' => $status, 'hours' => $hours, 'fee' => $fee,
        'paid_amount_cents' => (int)round($fee * 100), 'created_at' => $created, 'starts_at' => $starts, 'expires_at' => $end,
    ];
    if ($fee > 0) {
        $wallet = &$records['wallets'][$member['id']];
        $wallet['balance'] = round($wallet['balance'] - $fee, 2);
        $wallet['transactions'][] = ['type' => 'parking', 'status' => 'paid', 'amount' => $fee,
            'booking_id' => $id, 'location' => $lot['name'], 'created_at' => $created];
    }
}

function presentation_shift(array $lot, int $staff, int $start, int $end, ?int $checkIn, ?int $checkOut): ?int {
    $date = date('Y-m-d', $start);
    $exists = presentation_query('SELECT id FROM attendance_shifts WHERE scope=? AND staff_id=? AND shift_date=?',
        [SHARED_SCOPE, $staff, $date])->fetchColumn();
    if ($exists) return null;
    presentation_query('INSERT INTO attendance_shifts (scope,staff_id,lot_id,lot_name,lot_lat,lot_lng,shift_date,starts_at,ends_at)
        VALUES (?,?,?,?,?,?,?,?,?)', [SHARED_SCOPE,$staff,$lot['id'],$lot['name'],$lot['lat'],$lot['lng'],$date,$start,$end]);
    $shift = (int)mypark_database()->lastInsertId();
    if ($checkIn !== null) {
        presentation_query('INSERT INTO attendance_records (shift_id,checked_in,checked_out,in_lat,in_lng,in_accuracy,
            in_distance,in_zone,out_zone,radius_m,accuracy_m,grace_minutes,created_at,updated_at)
            VALUES (?,?,?,?,?,12,0,?, ?,150,60,10,?,?)',
            [$shift,$checkIn,$checkOut,$lot['lat'],$lot['lng'],'within',$checkOut === null ? null : 'within',$checkIn,$checkOut ?? $checkIn]);
    }
    return $shift;
}

function presentation_review_examples(array $members, array $campus, array $staff, array $admin, array $super, int $today): void {
    $records = &MyParkData::$records;
        foreach ($records['users'] as &$account) {
        if ($account['id'] === $admin['id']) $account['can_review_oku'] = true;
    }
    unset($account);
    // The illustration contains no identity document or personal information.
    $proof = file_get_contents(dirname(__DIR__) . '/assets/images/oku-parking.png');
    if ($proof === false) throw new RuntimeException('Accessibility illustration not found.');
    foreach (['pending', 'approved', 'rejected'] as $i => $status) {
        $memberId = $members[$i + 1]['id'];
        if (isset($records['oku_latest'][$memberId])) continue;
        $id = bin2hex(random_bytes(16));
        $submitted = $today-($i+2)*86400+10*3600;
        MyParkData::storeOkuPhoto($id,$proof);
        $records['oku_submissions'][$id] = ['id'=>$id,'member_id'=>$memberId,'status'=>$status,
            'proof_mime'=>'image/png','submitted_at'=>$submitted];
        if ($status !== 'pending') {
            $records['oku_submissions'][$id] += ['reviewer_id'=>$super['id'],'reviewer_name'=>$super['name'],
                'reviewed_at'=>$submitted+3600,'reason'=>$status === 'rejected' ? 'Proof is incomplete' : ''];
        }
        $records['oku_latest'][$memberId] = $id;
    }

    $shift = presentation_query('SELECT s.id,r.checked_out FROM attendance_shifts s
        JOIN attendance_records r ON r.shift_id=s.id WHERE s.scope=? AND s.staff_id=?
        AND r.checked_out IS NOT NULL ORDER BY s.starts_at DESC LIMIT 1', [SHARED_SCOPE,$staff['id']])->fetch();
    if ($shift) {
        presentation_query('INSERT INTO attendance_requests (shift_id,kind,reason,proposed_out,created_at)
            VALUES (?, ?, ?, ?, ?)', [(int)$shift['id'],'correction','Five additional minutes to complete the handover.',
            (int)$shift['checked_out']+300,(int)$shift['checked_out']+600]);
    }
    $campaign = array_replace(BUSINESS_DEFAULTS['campaign'], [
        'name'=>'Campus evening parking','description'=>'Evening parking discount at TAR UMT Sabah.',
        'status'=>'active','discount'=>100,'budget'=>5000,'locations'=>[$campus['id']],
        'from_time'=>'18:00','until_time'=>'22:00',
    ]);
    business_write('campaign','presentation-campus-evening',$campus['id'],$campaign,$admin,$today-86400,'Published campus evening discount.');
    foreach ([$super,$admin] as $operator) {
        parking_add_notice($operator['id'], ['type'=>'support_feedback','support_kind'=>'review','created_at'=>$today-86400]);
    }
    presentation_query('INSERT INTO workspace_counters (workspace_id,counter_name,counter_value) VALUES (?,?,1)',
        [SHARED_SCOPE,'presentation_review_examples_v1']);
}

function presentation_seed(): void {
    if (MyParkData::workspace() !== SHARED_SCOPE || !mypark_database()->inTransaction()) {
        throw new RuntimeException('The presentation workspace did not load.');
    }
    $records = &MyParkData::$records;
    $records['bookings'] ??= [];
    $records['last_booking_id'] = max($records['last_booking_id'] ?? 0, ...[0, ...array_column($records['bookings'], 'id')]);
    $now = time();
    $today = strtotime('today');
    $history = !isset($records['presentation_history_v1']);
    $todayKey = (int)date('Ymd');
    $live = ($records['presentation_live_day'] ?? 0) !== $todayKey;
    $reviewExamples = !isset($records['presentation_review_examples_v1']);
    if (!$history && !$live && !$reviewExamples) return;
    $sites = array_values(array_filter(active_parking_locations(), 'parking_is_tar_umt'));
    $campus = $sites[0] ?? throw new RuntimeException('TAR UMT Sabah was not found.');
    $lots = array_column(active_parking_locations(), null, 'id');
    $historyLots = [$campus, $lots[1] ?? $campus, $lots[2] ?? $campus];
    $staff = $records['users'][2];
    $admin = $records['users'][1];
    $super = $records['users'][0];

    $members = [];
    foreach (MEMBER_NAMES as $i => $name) {
        $id = $i < 2 ? 4 + $i : 101 + $i;
        $key = $i < 2 ? $id - 1 : 'presentation-member-' . $id;
        $plate = 'SAB ' . (7201 + $i);
        $vehicle = substr(hash('sha256', 'mypark-presentation-vehicle-' . $id), 0, 32);
        if ($history) {
            if (!isset($records['users'][$key])) {
                $records['users'][$key] = ['id'=>$id,'name'=>$name,'email'=>'member'.$id.'@example.test',
                    'password'=>password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),'role'=>'user','blocked'=>false];
            }
            // The additional members get saved vehicles too. The table is workspace-scoped.
            presentation_query('INSERT IGNORE INTO users_vehicles (account_scope,member_id,id,plate,plate_key,name,position)
                VALUES (?,?,?,?,?,?,0)', [SHARED_SCOPE,$id,$vehicle,$plate,vehicle_plate_key($plate),'Daily car']);
            $opening = 150 + $i * 10;
            $records['wallets'][$id] = ['balance'=>$opening,'transactions'=>[['type'=>'topup','status'=>'paid',
                'amount'=>$opening,'method'=>'simulated_card','reference'=>'MP-TOP-'.$id,'created_at'=>date('Y-m-d H:i',$today-44*86400)]]];
        }
        $members[] = ['id'=>$id,'name'=>$records['users'][$key]['name'],'plate'=>$plate,'vehicle'=>$vehicle];
    }

    if ($history) {
        foreach ($members as $i => $member) {
            for ($week = 0; $week < 5; $week++) {
                $start = $today - (2 + $week * 7 + $i % 3) * 86400 + (8 + $i % 8) * 3600;
                $lot = $historyLots[($i + $week) % count($historyLots)];
                presentation_book($member,$lot,'B'.str_pad((string)($i+1),2,'0',STR_PAD_LEFT),$start,
                    1 + ($i + $week) % 3, $week === 1 && $i % 4 === 0 ? 'cancelled' : 'completed',$start-300);
            }
        }
        $member = $members[0];
        $memberWallet = &$records['wallets'][$member['id']];
        $memberWallet['balance'] += 10;
        $memberWallet['transactions'][] = ['type'=>'reward','status'=>'credited','amount'=>10,'points_spent'=>100,
            'created_at'=>date('Y-m-d H:i',$today-86400+10*3600)];
        unset($memberWallet);
        $passMember = $members[9];
        $passId = 'MP-PASS-0110';
        $bought = $today-5*86400;
        $passEnd = $bought+30*86400;
        $records['parking_passes'][$passId] = ['id'=>$passId,'user_id'=>$passMember['id'],'plate'=>$passMember['plate'],
            'purchased_at'=>$bought,'starts_at'=>$bought,'ends_at'=>$passEnd,'price_cents'=>12900];
        $records['wallets'][$passMember['id']]['balance'] -= 129;
        $records['wallets'][$passMember['id']]['transactions'][] = ['type'=>'parking_pass','status'=>'paid','amount'=>129,
            'reference'=>$passId,'plate'=>$passMember['plate'],'starts_at'=>$bought,'ends_at'=>$passEnd,'created_at'=>date('Y-m-d H:i',$bought)];

        $feedback = [
            ['The bay numbers were easy to spot. A covered waiting area near the entrance would help when it rains.',5],
            ['My receipt opened straight away after parking. Could the location page show which entrance to use?',4],
            ['I found a spot near the stairs and paid on my phone without having to look for a machine.',5],
            ['Can I change the bay number if another car is in the spot I selected?',4],
        ];
        foreach ($feedback as $i => [$message,$rating]) {
            $submitted = $today - ($i + 1) * 86400 + 11 * 3600;
            $id = $members[$i]['id'];
            if ($i % 2 === 0) {
                $key = 'presentation-review-' . $id;
                $records['reviews'][$key] = ['id'=>$key,'user_id'=>$id,'review'=>$message,'rating'=>$rating,'at'=>date('Y-m-d H:i',$submitted)];
            } else {
                presentation_query('INSERT INTO support_messages (workspace_id,user_id,message,submitted_at) VALUES (?,?,?,?)',
                    [SHARED_SCOPE,$id,$message,$submitted]);
            }
        }
        foreach ([$admin,$super] as $operator) {
            parking_add_notice($operator['id'], ['type'=>'support_feedback','support_kind'=>'message','created_at'=>$today-86400]);
        }

        staff_store();
        foreach (['unpaid','paid','void'] as $i => $status) {
            $id = $i+1;
            $occurred = $today - ($i+1)*86400 + 11*3600;
            $member = $members[$i+1];
            $code = sprintf('F-%06d',$id);
            $stamp = date('Y-m-d\TH:i',$occurred);
            $fine = ['id'=>$id,'code'=>$code,'plate'=>$member['plate'],'plate_key'=>staff_plate_key($member['plate']),
                'lot_id'=>$campus['id'],'location'=>$campus['name'],'violation'=>'No active parking session','amount_cents'=>3000,
                'occurred_at'=>$stamp,'occurred_ts'=>$occurred,'created_at'=>$stamp,'updated_at'=>$stamp,'created_by'=>$staff['id'],
                'created_by_name'=>$staff['name'],'status'=>$status,'version'=>1,'notes'=>'Bay number checked during afternoon patrol.'];
            if ($status === 'paid') {
                $fine['paid_at'] = date('Y-m-d H:i',$occurred+7200);
                $fine['paid_amount_cents'] = 3000;
                $fine['payment_reference'] = 'MP-CMP-000002';
                $records['wallets'][$member['id']]['balance'] -= 30;
                $records['wallets'][$member['id']]['transactions'][] = ['type'=>'compound','status'=>'paid','amount'=>30,
                    'compound'=>$code,'reference'=>$fine['payment_reference'],'plate'=>$member['plate'],'created_at'=>$fine['paid_at']];
            } elseif ($status === 'void') {
                $fine['voided_at'] = date(DATE_ATOM,$occurred+3600);
                $fine['void_reason'] = 'The driver provided a valid parking receipt on review.';
            }
            $records['staff_fines'][$id] = $fine;
            staff_audit('fine',$id,'created',$staff,null,$fine);
        }
        $records['staff_counters']['fine'] = 3;
        foreach ([
            ['Faded markings near row B','markings','open','routine'],
            ['Entrance lamp flickering','lighting','in_progress','soon'],
            ['Loose wheel stop in row C','surface','completed','routine'],
        ] as $i => [$title,$category,$status,$priority]) {
            $id = $i+1;
            $stamp = date(DATE_ATOM,$today-($i+1)*86400+10*3600);
            $ticket = ['id'=>$id,'code'=>sprintf('M-%06d',$id),'title'=>$title,'category'=>$category,'status'=>$status,
                'priority'=>$priority,'description'=>'Reported during the routine site inspection.','deleted_at'=>null,
                'lot_id'=>$campus['id'],'location'=>$campus['name'],'assignee_id'=>$staff['id'],'assignee_name'=>$staff['name'],
                'created_at'=>$stamp,'updated_at'=>$stamp,'created_by'=>$staff['id'],'created_by_name'=>$staff['name'],'version'=>1];
            $records['staff_maintenance'][$id] = $ticket;
            staff_audit('maintenance',$id,'created',$staff,null,$ticket);
        }
        $records['staff_counters']['maintenance'] = 3;

        presentation_query('INSERT IGNORE INTO attendance_admin_locations (scope,admin_id,lot_id) VALUES (?,?,?)',
            [SHARED_SCOPE,$admin['id'],$campus['id']]);
        foreach ([2,4,5,8,9,12,15,16,19,24] as $i => $daysAgo) {
            $start = $today-$daysAgo*86400+9*3600;
            $end = $start+8*3600;
            $shift = presentation_shift($campus,$staff['id'],$start,$end,$start+60*($i%3),$end);
            if ($shift !== null && $i < 3) {
                $patrolAt = $start+2*3600;
                presentation_query('INSERT INTO work_patrols (scope,staff_id,shift_id,lot_id,started_at,finished_at,state,mode,
                    simulated,segment_started,seconds_worked,metres,lease_until) VALUES (?,?,?,?,?,?,\'finished\',\'gps\',1,?,?,?,?)',
                    [SHARED_SCOPE,$staff['id'],$shift,$campus['id'],$patrolAt,$patrolAt+900,$patrolAt,900,128,$patrolAt+900]);
                $patrol = (int)mypark_database()->lastInsertId();
                foreach ([[0,0],[.00024,.00004],[.00024,.00027],[0,.00027],[0,0]] as $j => [$lat,$lng]) {
                    presentation_query('INSERT INTO work_patrol_points (patrol_id,recorded_at,segment,lat,lng) VALUES (?,?,1,?,?)',
                        [$patrol,$patrolAt+$j*120,$campus['lat']+$lat,$campus['lng']+$lng]);
                    presentation_query('INSERT INTO work_patrol_inspections (patrol_id,checked_at,request_key,result) VALUES (?,?,?,?)',
                        [$patrol,$patrolAt+$j*120,bin2hex(random_bytes(16)),'active']);
                }
            }
        }
        $leave = date('Y-m-d',$today+12*86400);
        $records['staff_leave_requests'][1] = ['id'=>1,'staff_id'=>$staff['id'],'staff_name'=>$staff['name'],'start_date'=>$leave,
            'end_date'=>$leave,'status'=>'pending','reason'=>'Personal appointment.','submitted_at'=>date(DATE_ATOM,$today-86400)];
        business_write('pricing','regular',$campus['id'],['enabled'=>1,'hourly'=>100,'daily'=>800],
            $super,$today-4*86400,'Reviewed standard hourly and daily parking rates for the campus.');
        presentation_query('INSERT INTO workspace_counters (workspace_id,counter_name,counter_value) VALUES (?,?,1)',
            [SHARED_SCOPE,'presentation_history_v1']);
    }

    if ($reviewExamples) presentation_review_examples($members,$campus,$staff,$admin,$super,$today);
    if (!$live) return;

    foreach (array_slice($members,0,6) as $i => $member) {
        presentation_book($member,$campus,'A0'.($i+1),$now-600,2+$i%2,'active',$now-600);
    }
    foreach (array_slice($members,6,3) as $i => $member) {
        presentation_book($member,$campus,'B0'.($i+1),$now+1800+$i*1800,2,'scheduled',$now-120);
    }
    $shiftStart = max($today,$now-1800);
    presentation_shift($campus,$staff['id'],$shiftStart,$shiftStart+8*3600,max($shiftStart,$now-60),null);
    if (parking_spaces_find($campus,'C04') && empty(parking_spaces_live_holds($campus,$now))) {
        try {
            parking_spaces_hold($records['lots'],$records['bookings'],$campus['id'],$members[9]['id'],'C04',$now);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 409) throw $error;
        }
    }

    receipt_sync();
    $records['ops_revision'] = ($records['ops_revision'] ?? 0)+1;
    presentation_query('INSERT INTO workspace_counters (workspace_id,counter_name,counter_value) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE counter_value=VALUES(counter_value)', [SHARED_SCOPE,'presentation_live_day',$todayKey]);
}
