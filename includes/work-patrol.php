<?php

require_once __DIR__ . '/employee-attendance.php';
require_once __DIR__ . '/staff-data.php';

const PATROL_LEASE_SECONDS = 35;
const PATROL_POINT_RETENTION = 7 * 86400;

function patrol_ready(PDO $db): bool {
    return (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('work_patrols','work_patrol_points','work_patrol_inspections')")->fetchColumn() === 3;
}

function patrol_duty(PDO $db, int $now, ?int $staffId = null): array {
    $params = [MyParkData::workspace(), $now, $now, $now];
    if ($staffId !== null) $params[] = $staffId;
    $rows = attendance_query($db, 'SELECT s.* FROM attendance_shifts s
        JOIN attendance_records r ON r.shift_id=s.id
        WHERE s.scope=? AND s.starts_at<=? AND s.ends_at>?
        AND COALESCE(r.corrected_in,r.checked_in)<=?
        AND COALESCE(r.corrected_out,r.checked_out) IS NULL'
        . ($staffId !== null ? ' AND s.staff_id=?' : '') . ' ORDER BY s.starts_at DESC', $params)->fetchAll();
    $users = array_column(MyParkData::$records['users'], null, 'id');
    $lots = array_column(active_parking_locations(), null, 'id');
    $holidays = operational_holidays($db, date('Y-m-d', $now-86400), date('Y-m-d', $now+86400));
    return array_values(array_filter($rows, static function (array $row) use ($now,$users,$lots,$holidays): bool {
        $staff = $users[$row['staff_id']] ?? [];
        return ($staff['role'] ?? '') === 'staff' && empty($staff['blocked']) && isset($lots[$row['lot_id']])
            && !attendance_leave($row) && !shift_operational_holiday($holidays,$row['starts_at'],$row['ends_at']);
    }));
}

function patrol_on_break(array $shift, int $now): bool {
    return $shift['break_starts_at'] !== null && $now >= $shift['break_starts_at'] && $now < $shift['break_ends_at'];
}

function patrol_cutoff(array $p, int $now): int {
    $stop = min($now, (int)$p['lease_until']);
    if (isset($p['ends_at'])) $stop = min($stop, (int)$p['ends_at']);
    if (isset($p['checked_out'])) $stop = min($stop, (int)$p['checked_out']);
    if (isset($p['break_starts_at']) && $p['segment_started'] < $p['break_starts_at']) {
        $stop = min($stop, (int)$p['break_starts_at']);
    }
    return max((int)$p['segment_started'], $stop);
}

function patrol_status(array $p, ?array $shift, int $now): string {
    if ($p['state'] === 'finished' || !$shift || $p['shift_id'] !== $shift['id']) return 'finished';
    if ($p['state'] === 'paused' || patrol_on_break($shift,$now) || patrol_cutoff($p,$now) < $now) return 'paused';
    return 'active';
}

function patrol_current(PDO $db, int $id): ?array {
    return attendance_query($db,"SELECT p.*,s.ends_at,s.break_starts_at,
        COALESCE(r.corrected_out,r.checked_out) AS checked_out FROM work_patrols p
        JOIN attendance_shifts s ON s.id=p.shift_id JOIN attendance_records r ON r.shift_id=s.id
        WHERE p.scope=? AND p.staff_id=? AND p.finished_at IS NULL ORDER BY p.id DESC LIMIT 1",
        [MyParkData::workspace(),$id])->fetch() ?: null;
}

function patrol_close_segment(PDO $db, array $p, string $state, int $now): void {
    $end = patrol_cutoff($p,$now);
    $seconds = $p['state'] === 'active' ? ($end-$p['segment_started']) : 0;
    attendance_query($db, 'UPDATE work_patrols SET state=?, finished_at=?, seconds_worked=seconds_worked+?,
        device_hash=NULL, lease_until=? WHERE id=?',
        [$state,$state==='finished'?$end:null,$seconds,$end,$p['id']]);
}

function patrol_payload(?array $p, ?array $shift, int $now): array {
    $state = $p ? patrol_status($p,$shift,$now) : 'ready';
    $mode = $p['mode'] ?? null;
    return ['id'=>$p['id']??null,'state'=>$state,'mode'=>$mode,'simulated'=>(bool)($p['simulated']??false),
        'eligible'=>$shift!==null && !patrol_on_break($shift,$now),
        'lease'=>$state==='active' ? max(0,$p['lease_until']-$now) : 0,
        'sharing'=>$state==='active' && $mode==='gps' && isset($p['last_point_at'])
            && $p['last_point_at'] >= max($p['segment_started'],$now-PATROL_LEASE_SECONDS),
        'seconds'=>$p ? $p['seconds_worked']+($p['state']==='active'?patrol_cutoff($p,$now)-$p['segment_started']:0) : 0,
        'metres'=>(int)round($p['metres']??0)];
}

function patrol_point(PDO $db, array $p, array $data, int $now): bool {
    $lat = filter_var($data['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($data['lng'] ?? null, FILTER_VALIDATE_FLOAT);
    $accuracy = filter_var($data['accuracy'] ?? null, FILTER_VALIDATE_FLOAT);
    $timestamp = filter_var($data['captured_at'] ?? null, FILTER_VALIDATE_INT);
    if ($lat===false || $lng===false || $accuracy===false || $timestamp===false
        || abs($lat)>90 || abs($lng)>180 || $accuracy<0 || $accuracy>80 || abs($timestamp-$now)>20) return false;
    $prev = attendance_query($db,'SELECT * FROM work_patrol_points WHERE patrol_id=? AND segment=? ORDER BY recorded_at DESC LIMIT 1',
        [$p['id'],$p['segment']])->fetch();
    $metres = 0;
    if ($prev) {
        $elapsed = $now-$prev['recorded_at'];
        if ($elapsed<8) return false;
        $metres = attendance_distance($prev['lat'],$prev['lng'],$lat,$lng);
        if ($metres/$elapsed>4) return false;
        if ($metres<5) $metres = 0;
    }
    attendance_query($db,'INSERT INTO work_patrol_points(patrol_id,recorded_at,segment,lat,lng) VALUES (?,?,?,?,?)',
        [$p['id'],$now,$p['segment'],$lat,$lng]);
    attendance_query($db,'UPDATE work_patrols SET metres=metres+?,last_point_at=? WHERE id=?',[$metres,$now,$p['id']]);
    return true;
}

function patrol_change(PDO $db, array $actor, array $data, int $now): array {
    $shift = patrol_duty($db,$now,(int)$actor['id'])[0] ?? null;
    $p = patrol_current($db,(int)$actor['id']);
    $action = $data['action'] ?? '';
    $device = preg_match('/^[a-f0-9]{64}$/D',$data['device']??'') ? hash('sha256',$data['device']) : null;
    $sameTab = $p && $device && hash_equals($p['device_hash']??'', $device);
    $id = (int)($data['id']??0);
    if ($p && $id && $id!==$p['id']) throw new RuntimeException('This patrol has changed. Reload to see the current patrol.',409);
    $state = $p ? patrol_status($p,$shift,$now) : 'ready';
    if ($p && $state !== $p['state']) {
        patrol_close_segment($db,$p,$state,$now);
        $p = patrol_current($db,(int)$actor['id']);
        $sameTab = false;
    }
    if ($action==='status') return patrol_payload($p,$shift,$now);
    if ($action==='finish' || $action==='pause') {
        if ($p && $id===$p['id'] && ($action==='finish' || ($sameTab && $p['state']==='active'))) {
            patrol_close_segment($db,$p,$action==='finish'?'finished':'paused',$now);
        }
        return patrol_payload(patrol_current($db,(int)$actor['id']),$shift,$now);
    }
    if (!$shift || patrol_on_break($shift,$now)) throw new RuntimeException('Check in for your assigned shift and wait until your break ends.',409);
    if (in_array($action,['start','resume'],true)) {
        $mode=$data['mode']??'';
        if (!$device || !in_array($mode,['gps','manual'],true)) throw new RuntimeException('Choose how to start your patrol.',422);
        if ($p && ($p['state']==='active' || $action!=='resume' || $id!==$p['id'])) {
            throw new RuntimeException('There is already an open patrol. Pause or finish it first.',409);
        }
        if ($p) {
            attendance_query($db,'UPDATE work_patrols SET state="active", mode=?, segment=segment+1, segment_started=?,
                lease_until=?, device_hash=?, last_point_at=NULL WHERE id=?',[$mode,$now,$now+PATROL_LEASE_SECONDS,$device,$p['id']]);
        } elseif ($action==='start') {
            attendance_query($db,'INSERT INTO work_patrols(scope,staff_id,shift_id,lot_id,started_at,state,mode,
                segment_started,lease_until,device_hash) VALUES (?,?,?,?,?,"active",?,?,?,?)',
                [MyParkData::workspace(),$actor['id'],$shift['id'],$shift['lot_id'],$now,$mode,$now,$now+PATROL_LEASE_SECONDS,$device]);
        }
        attendance_query($db,'DELETE pp FROM work_patrol_points pp JOIN work_patrols p ON p.id=pp.patrol_id
            WHERE p.scope=? AND pp.recorded_at<?',[MyParkData::workspace(),$now-PATROL_POINT_RETENTION]);
        return patrol_payload(patrol_current($db,(int)$actor['id']),$shift,$now);
    }
    if (!$sameTab || !$p || $p['state']!=='active' || $id!==$p['id']) {
        throw new RuntimeException('Resume this patrol from this tab before recording activity.',409);
    }
    if ($action==='tick') {
        if ($p['mode']==='gps' && isset($data['lat'])) patrol_point($db,$p,$data,$now);
        attendance_query($db,'UPDATE work_patrols SET lease_until=? WHERE id=?',[$now+PATROL_LEASE_SECONDS,$p['id']]);
        return patrol_payload(patrol_current($db,(int)$actor['id']),$shift,$now);
    }
    if ($action==='inspect' && preg_match('/^[a-f0-9]{32}$/D',$data['request']??'')) {
        $check = staff_parking_check($data['plate']??null,$p['lot_id'],$now);
        attendance_query($db,'INSERT INTO work_patrol_inspections(patrol_id,checked_at,request_key,result,booking_id)
            VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',
            [$p['id'],$now,$data['request'],$check['status'],$check['session']['id']??null]);
        return patrol_payload($p,$shift,$now)+['inspection'=>STAFF_PARKING_CHECK_LABELS[$check['status']]];
    }
    throw new RuntimeException('Choose a patrol action.',422);
}

function patrol_routes(PDO $db, int $id, int $now): array {
    return attendance_query($db,'SELECT segment,lat,lng,recorded_at FROM work_patrol_points WHERE patrol_id=?
        AND recorded_at>=? ORDER BY recorded_at',[$id,$now-PATROL_POINT_RETENTION])->fetchAll();
}

function patrol_list(PDO $db, array $actor, array $sites, int $from, int $to, int $staff = 0): array {
    if (!$sites) return [];
    $slots=implode(',',array_fill(0,count($sites),'?'));
    $params=[MyParkData::workspace(),$from,$to,...$sites];
    if ($staff) $params[]=$staff;
    return attendance_query($db,"SELECT p.*,s.ends_at,s.break_starts_at,COALESCE(r.corrected_out,r.checked_out) AS checked_out,
        (SELECT COUNT(*) FROM work_patrol_inspections i WHERE i.patrol_id=p.id) AS inspections
        FROM work_patrols p JOIN attendance_shifts s ON s.id=p.shift_id LEFT JOIN attendance_records r ON r.shift_id=s.id
        WHERE p.scope=? AND p.started_at>=? AND p.started_at<? AND p.lot_id IN ($slots)"
        . ($staff?' AND p.staff_id=?':'') . ' ORDER BY p.started_at DESC,p.id DESC LIMIT 100',$params)->fetchAll();
}

function patrol_duration(int $seconds): string {
    return sprintf('%dh %02dm',intdiv($seconds,3600),intdiv($seconds%3600,60));
}

/** Attach newly created work records for this shift and site while the patrol is open. */
function patrol_activity_id(PDO $db, int $staff, int $site, int $now): ?int {
    if (!patrol_ready($db)) return null;
    $p=patrol_current($db,$staff);
    $shift=patrol_duty($db,$now,$staff)[0]??null;
    return $p && $shift && !$p['simulated'] && $p['shift_id']===$shift['id']
        && $site===$p['lot_id'] && !patrol_on_break($shift,$now) ? $p['id'] : null;
}
