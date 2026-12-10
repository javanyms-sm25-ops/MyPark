<?php
require_once __DIR__ . '/staff-leave.php';
require_once __DIR__ . '/maintenance-photos.php';
require_once __DIR__ . '/staff-parking-check.php';

// Private parking prototype. Fines and maintenance start with no records.
const STAFF_FINE_STATUSES = ['unpaid' => 'Unpaid', 'paid' => 'Paid', 'void' => 'Void'];
const STAFF_FINE_MIN_CENTS = 1000;
const STAFF_FINE_MAX_CENTS = 100000;
const STAFF_MAINTENANCE_CATEGORIES = [
    'obstruction' => 'Fallen tree or blocked access',
    'surface' => 'Road or surface damage',
    'markings' => 'Damaged bay markings',
    'lighting' => 'Lighting or equipment issue',
    'other' => 'Other issue',
];
const STAFF_MAINTENANCE_PRIORITIES = ['routine' => 'Routine', 'soon' => 'High', 'urgent' => 'Urgent'];
const STAFF_MAINTENANCE_STATUSES = ['open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed'];

class StaffValidationException extends RuntimeException {
    public function __construct(public array $fields) { parent::__construct('Please check the highlighted fields.', 422); }
}

function staff_actor(): array {
    if (!me()) throw new RuntimeException('Please sign in again.', 401);
    foreach (MyParkData::$records['users'] as $user) {
        if ($user['id'] === me()['id'] && $user['role'] === 'staff' && !$user['blocked']) return $user;
    }
    throw new RuntimeException('This portal is available to active Staff accounts only.', 403);
}

function staff_store(): void {
    MyParkData::$records['staff_fines'] ??= [];
    MyParkData::$records['staff_maintenance'] ??= [];
    MyParkData::$records['staff_audit'] ??= [];
    MyParkData::$records['staff_counters'] ??= ['fine' => 0, 'maintenance' => 0];
    MyParkData::$records['staff_revision'] ??= 0;
    MyParkData::$records['staff_requests'] ??= [];
}

function staff_now(): string { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format(DATE_ATOM); }
function staff_plate_key(string $plate): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper($plate)); }
function staff_money(int $cents): string { return 'RM ' . number_format($cents / 100, 2); }

function staff_text(array $input, string $key, string $label, int $max, array &$errors, bool $required = true): string {
    $value = trim($input[$key] ?? '');
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($required && $value === '') $errors[$key] = 'Please enter ' . strtolower($label) . '.';
    elseif ($length > $max) $errors[$key] = $label . ' must be ' . $max . ' characters or fewer.';
    return $value;
}

function staff_fine_fields(array $input, ?int $existingAmountCents = null): array {
    $errors = [];
    $plate = vehicle_plate_text($input['plate'] ?? null);
    if ($plate === null) $errors['plate'] = VEHICLE_PLATE_ERROR;
    $violation = staff_text($input, 'violation', 'Violation type', 100, $errors);
    $notes = staff_text($input, 'notes', 'Notes', 2000, $errors, false);
    $amount = trim($input['amount'] ?? '');
    $cents = 0;
    if ($amount === '') {
        $errors['amount'] = t('Enter a compound amount');
    } elseif (!preg_match('/^\d{1,5}(?:\.\d{1,2})?$/', $amount)) {
        $errors['amount'] = t('Enter an amount with up to two decimal places');
    } else {
        $parts = explode('.', $amount);
        $cents = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
        if ($cents !== $existingAmountCents && $cents < STAFF_FINE_MIN_CENTS) {
            $errors['amount'] = t('Minimum compound amount is {amount}', ['amount' => staff_money(STAFF_FINE_MIN_CENTS)]);
        } elseif ($cents !== $existingAmountCents && $cents > STAFF_FINE_MAX_CENTS) {
            $errors['amount'] = t('Maximum compound amount is {amount}', ['amount' => staff_money(STAFF_FINE_MAX_CENTS)]);
        }
    }
    $date = $input['occurred_at'] ?? '';
    $occurred = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $date, new DateTimeZone('Asia/Kuala_Lumpur'));
    if (!$occurred || $occurred->format('Y-m-d\TH:i') !== $date || $occurred->getTimestamp() > time() + 60) $errors['occurred_at'] = 'Enter a valid date and time that is not in the future.';
    if ($errors) throw new StaffValidationException($errors);
    return ['plate' => $plate, 'plate_key' => staff_plate_key($plate), 'violation' => $violation,
        'amount_cents' => $cents, 'occurred_at' => $occurred->format('Y-m-d\TH:i'),
        'occurred_ts' => $occurred->getTimestamp(), 'notes' => $notes];
}

function staff_maintenance_assignees(): array {
    $staff = array_filter(MyParkData::$records['users'], static fn(array $account): bool =>
        $account['role'] === 'staff' && !$account['blocked']);
    return array_column($staff, 'name', 'id');
}

function staff_maintenance_fields(array $input, ?array $before = null): array {
    $errors = [];
    $category = $input['category'] ?? ($before['category'] ?? 'other');
    $priority = $input['priority'] ?? ($before['priority'] ?? 'routine');
    if (!isset(STAFF_MAINTENANCE_CATEGORIES[$category])) $errors['category'] = 'Choose an issue category.';
    if (!isset(STAFF_MAINTENANCE_PRIORITIES[$priority])) $errors['priority'] = 'Choose a priority.';
    $title = staff_text($input, 'title', 'Issue title', 120, $errors, $category === 'other');
    if ($title === '') $title = STAFF_MAINTENANCE_CATEGORIES[$category] ?? '';
    $description = staff_text($input, 'description', 'Description', 2000, $errors, false);
    $rawAssignee = $input['assignee_id'] ?? (string)($before['assignee_id'] ?? '');
    $assignee = $rawAssignee === '' ? null : filter_var($rawAssignee, FILTER_VALIDATE_INT);
    $staff = staff_maintenance_assignees();
    if ($assignee !== null && !isset($staff[$assignee]) && $assignee !== ($before['assignee_id'] ?? null)) {
        $errors['assignee_id'] = 'Choose an active staff member.';
    }
    $progress = staff_text($input, 'progress_note', 'Progress update', 500, $errors, false);
    $lot = null;
    $requestedId = (int)($input['lot_id'] ?? 0);
    foreach (MyParkData::$records['lots'] as $candidate) {
        if ($candidate['id'] !== $requestedId || (isset($candidate['deleted_at']) && $requestedId !== ($before['lot_id'] ?? null))) continue;
        $lot = $candidate;
        break;
    }
    if (!$lot) $errors['lot_id'] = 'Select an existing parking location.';
    $status = $before === null ? 'open' : ($input['status'] ?? $before['status']);
    if (!array_key_exists($status, STAFF_MAINTENANCE_STATUSES)) $errors['status'] = 'Select a valid maintenance status.';
    if ($errors) throw new StaffValidationException($errors);
    $record = ['title' => $title, 'description' => $description, 'lot_id' => $lot['id'], 'location' => $lot['name'], 'status' => $status,
        'category' => $category, 'priority' => $priority, 'assignee_id' => $assignee,
        'assignee_name' => $assignee === null ? '' : ($staff[$assignee] ?? $before['assignee_name'] ?? '')];
    if ($progress !== '') $record['progress_note'] = $progress;
    return $record;
}

function staff_audit(string $kind, int $id, string $action, array $actor, ?array $before, array $after, string $reason = ''): void {
    MyParkData::$records['staff_audit'][$kind . ':' . $id][] = ['action' => $action, 'at' => staff_now(), 'actor_id' => $actor['id'],
        'actor_name' => $actor['name'], 'reason' => $reason, 'before' => $before, 'after' => $after];
    MyParkData::$records['staff_revision']++;
}

function staff_change(array $actor, array $input, ?array $photoFile = null): string {
    staff_store();
    foreach ($input as $value) if (!is_string($value) || str_contains($value, "\0")) throw new RuntimeException('Invalid request fields.', 400);
    if (empty($_SESSION['csrf']) || !isset($input['csrf']) || !hash_equals($_SESSION['csrf'], $input['csrf'])) throw new RuntimeException('Your session token has expired. Refresh and try again.', 403);
    // Recheck the actor against the current store on every write.
    $currentActor = staff_actor();
    if ($currentActor['id'] !== $actor['id']) throw new RuntimeException('Staff identity mismatch.', 403);
    $action = $input['action'] ?? '';
    if ($action === 'leave_submit') return staff_leave_submit($currentActor, $input, $photoFile);
    if ($action === 'leave_attach') return staff_leave_attach_evidence($currentActor, $input, $photoFile);
    $allowed = ['fine_create', 'fine_update', 'fine_paid', 'fine_void', 'maintenance_create', 'maintenance_update', 'maintenance_delete'];
    if (!in_array($action, $allowed, true)) throw new RuntimeException('Unknown staff operation.', 400);
    $kind = str_starts_with($action, 'fine_') ? 'fine' : 'maintenance';
    $store = $kind === 'fine' ? 'staff_fines' : 'staff_maintenance';
    if (str_ends_with($action, '_create')) {
        $requestId = $input['request_id'] ?? '';
        if (!preg_match('/^[a-f0-9]{32}$/', $requestId)) throw new RuntimeException('Invalid submission token. Reopen the form and try again.', 400);
        $requestKey = $actor['id'] . ':' . $requestId;
        $photo = staff_record_photo_upload($photoFile);
        if ($kind === 'fine' && $photo === null) {
            throw new StaffValidationException(['photo' => 'Attach a photo showing the vehicle plate and the compound notice.']);
        }
        $fingerprintInput = $input;
        unset($fingerprintInput['csrf'], $fingerprintInput['photo_sha256']);
        if ($photo !== null) $fingerprintInput['photo_sha256'] = hash('sha256', $photo['bytes']);
        ksort($fingerprintInput);
        $fingerprint = hash('sha256', json_encode($fingerprintInput, JSON_THROW_ON_ERROR));
        if (isset(MyParkData::$records['staff_requests'][$requestKey])) {
            $previous = MyParkData::$records['staff_requests'][$requestKey];
            if ($previous['fingerprint'] !== $fingerprint) throw new RuntimeException('This submission was already used. Reopen the form for a new record.', 409);
            return $kind === 'fine' && str_starts_with($previous['message'], 'Fine ')
                ? 'Compound ' . substr($previous['message'], strlen('Fine '))
                : $previous['message'];
        }
        $record = $kind === 'fine' ? staff_new_fine_fields($input) : staff_maintenance_fields($input);
        $id = ++MyParkData::$records['staff_counters'][$kind];
        $record += ['id' => $id, 'code' => ($kind === 'fine' ? 'F-' : 'M-') . str_pad((string)$id, 6, '0', STR_PAD_LEFT),
            'created_at' => staff_now(), 'updated_at' => staff_now(), 'created_by' => $actor['id'], 'created_by_name' => $actor['name'], 'version' => 1];
        if ($kind === 'fine') $record += ['status' => 'unpaid', 'paid_at' => null, 'payment_reference' => '', 'paid_amount_cents' => 0, 'voided_at' => null, 'void_reason' => ''];
        else $record['deleted_at'] = null;
        require_once __DIR__ . '/work-patrol.php';
        $patrol = patrol_activity_id(mypark_database(),$actor['id'],(int)$record['lot_id'],time());
        if ($patrol !== null) $record['patrol_id'] = $patrol;
        if ($photo !== null) {
            staff_record_photo_write($kind, $id, $photo);
            $record['photo_version'] = $record['version'];
        }
        MyParkData::$records[$store][$id] = $record;
        staff_audit($kind, $id, 'created', $actor, null, $record);
        $message = ($kind === 'fine' ? 'Compound ' : 'Maintenance record ') . $record['code'] . ' created.';
        MyParkData::$records['staff_requests'][$requestKey] = ['fingerprint' => $fingerprint, 'message' => $message];
        return $message;
    }
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    $before = MyParkData::$records[$store][$id] ?? null;
    if (!$before || !empty($before['deleted_at'])) throw new RuntimeException('Record not found.', 404);
    $ownsRecord = $before['created_by'] === $actor['id'];
    $assignedUpdate = $action === 'maintenance_update' && ($before['assignee_id'] ?? null) === $actor['id'];
    if (!$ownsRecord && !$assignedUpdate) throw new RuntimeException('You can only change records created by your Staff account.', 403);
    if ((int)($input['version'] ?? 0) !== $before['version']) throw new RuntimeException('This record has changed. Refresh it before trying again.', 409);
    $record = $before; $reason = '';
    if ($action === 'fine_update') {
        if ($before['status'] !== 'unpaid') throw new RuntimeException('Paid and void compounds cannot be edited. Their financial history is retained.', 409);
        if (isset($before['approved_rate_cents'])) {
            $input['amount'] = number_format($before['amount_cents'] / 100, 2, '.', '');
        }
        if (isset($before['parking_evidence'])) {
            // Keep the observed plate, reason and time tied to the original parking check.
            $changes = staff_fine_fields(array_replace($input, array_intersect_key($before, array_flip(['plate', 'violation', 'occurred_at']))),
                (int)$before['amount_cents']);
            $changes = array_intersect_key($changes, array_flip(['amount_cents', 'notes']));
        } else {
            $changes = staff_fine_fields($input, (int)$before['amount_cents']);
        }
        $errors = [];
        $reason = staff_text($input, 'reason', 'Reason for correction', 500, $errors);
        if ($errors) throw new StaffValidationException($errors);
        $record = array_replace($record, $changes);
    } elseif ($action === 'fine_paid') {
        if ($before['status'] !== 'unpaid') throw new RuntimeException('Only unpaid compounds can be marked as paid.', 409);
        $errors = []; $reference = staff_text($input, 'payment_reference', 'Payment reference', 120, $errors);
        if (($input['confirmed'] ?? '') !== '1') $errors['confirmed'] = 'Confirm that this payment has already been received.';
        if ($errors) throw new StaffValidationException($errors);
        $record = array_replace($record, ['status' => 'paid', 'paid_at' => staff_now(), 'payment_reference' => $reference, 'paid_amount_cents' => $before['amount_cents']]);
    } elseif ($action === 'fine_void') {
        if ($before['status'] === 'void') throw new RuntimeException('This compound is already void.', 409);
        $errors = []; $reason = staff_text($input, 'reason', 'Reason for voiding', 500, $errors);
        if ($errors) throw new StaffValidationException($errors);
        // Never delete financial records, erase payment evidence or imply a refund.
        $record = array_replace($record, ['status' => 'void', 'voided_at' => staff_now(), 'void_reason' => $reason]);
    } elseif ($action === 'maintenance_update') {
        if (!$ownsRecord) {
            $allowedFields = array_intersect_key($input, array_flip(['status', 'progress_note']));
            $input = $allowedFields + $before;
            $photoFile = null;
        }
        $changes = staff_maintenance_fields($input, $before);
        if (!$ownsRecord) $changes = array_intersect_key($changes, array_flip(['status', 'progress_note']));
        $record = array_replace($record, $changes);
        $reason = trim($input['progress_note'] ?? '');
        $photo = staff_record_photo_upload($photoFile);
        if ($photo !== null) {
            staff_record_photo_write($kind, $id, $photo);
            $record['photo_version'] = $record['version'] + 1;
        }
    } elseif ($action === 'maintenance_delete') {
        $errors = []; $reason = staff_text($input, 'reason', 'Reason for removal', 500, $errors);
        if ($errors) throw new StaffValidationException($errors);
        if (!empty($before['photo_version'])) staff_record_photo_write($kind, $id, null);
        $record['deleted_at'] = staff_now();
    }
    $record['version']++; $record['updated_at'] = staff_now();
    MyParkData::$records[$store][$id] = $record;
    staff_audit($kind, $id, substr($action, strlen($kind) + 1), $actor, $before, $record, $reason);
    return $record['code'] . match ($action) { 'fine_paid' => ' payment recorded.', 'fine_void' => ' voided. Audit history retained.', 'maintenance_delete' => ' removed. Audit history retained.', default => ' updated.' };
}

function staff_fine_payment_record(array $fine, array $actor): ?array {
    if ($actor['role'] !== 'staff' || $fine['created_by'] !== $actor['id']) return null;

    $paidAt = $fine['paid_at'] ?? '';
    $amount = $fine['paid_amount_cents'] ?? (($fine['status'] === 'paid' || $paidAt !== '') ? $fine['amount_cents'] : 0);
    if ($amount <= 0) return null;

    return ['code' => $fine['code'], 'plate' => $fine['plate'], 'amount' => $amount,
        'time' => strtotime($paidAt), 'reference' => $fine['payment_reference'] ?? '', 'void' => $fine['status'] === 'void'];
}

function staff_matches_maintenance_focus(array $record, string $focus): bool {
    if ($focus === '') return true;
    if ($record['status'] === 'completed') return false;
    return match ($focus) {
        'urgent' => ($record['priority'] ?? '') === 'urgent',
        'unassigned' => empty($record['assignee_id']),
        default => true,
    };
}

function staff_snapshot(array $actor): array {
    staff_store();
    $fines = array_values(MyParkData::$records['staff_fines']);
    $maintenance = array_values(array_filter(MyParkData::$records['staff_maintenance'], static fn($r) => !$r['deleted_at']));
    $withHistory = static function ($records, $kind) use ($actor) {
        return array_map(static function ($record) use ($kind, $actor) {
            $record['can_manage'] = $record['created_by'] === $actor['id'];
            if ($kind === 'maintenance') {
                $record += ['category' => 'other', 'priority' => 'routine', 'assignee_name' => '', 'progress_note' => ''];
                $record['can_update_progress'] = $record['can_manage'] || ($record['assignee_id'] ?? null) === $actor['id'];
            }
            $record['audit'] = MyParkData::$records['staff_audit'][$kind . ':' . $record['id']] ?? [];
            if ($kind === 'fine') {
                $record['has_payment_record'] = staff_fine_payment_record($record, $actor) !== null;
                if (!$record['can_manage']) {
                    unset($record['paid_at'], $record['paid_amount_cents'], $record['payment_reference']);
                    $record['audit'] = array_values(array_filter($record['audit'], static fn(array $entry): bool =>
                        !in_array($entry['action'], ['paid', 'fine_paid'], true)));
                    foreach ($record['audit'] as &$entry) {
                        foreach (['before', 'after'] as $version) {
                            if (!isset($entry[$version])) continue;
                            unset($entry[$version]['paid_at'], $entry[$version]['paid_amount_cents'], $entry[$version]['payment_reference']);
                        }
                    }
                    unset($entry);
                }
            }
            return $record;
        }, $records);
    };
    $unpaid = array_filter($fines, static fn($r) => $r['status'] === 'unpaid');
    return ['fines' => $withHistory($fines, 'fine'), 'maintenance' => $withHistory($maintenance, 'maintenance'),
        'bookings' => array_values(array_map(static fn($b) => ['id' => $b['id'], 'plate' => $b['plate'], 'plate_key' => staff_plate_key($b['plate']), 'location' => $b['lot'], 'hours' => $b['hours'], 'status' => $b['status'], 'created_at' => $b['created_at']], MyParkData::$records['bookings'])),
        'locations' => array_values(array_map(static fn($l) => [
            'id' => $l['id'], 'name' => $l['name'], 'archived' => isset($l['deleted_at']),
        ], MyParkData::$records['lots'])),
        'fine_statuses' => STAFF_FINE_STATUSES, 'fine_reasons' => STAFF_FINE_REASONS, 'fine_rates' => staff_fine_rates(),
        'parking_check_labels' => STAFF_PARKING_CHECK_LABELS, 'maintenance_statuses' => STAFF_MAINTENANCE_STATUSES,
        'csrf' => csrf(), 'revision' => MyParkData::$records['staff_revision'],
        'summary' => ['total_fines' => count($fines), 'unpaid_fines' => count($unpaid),
            'outstanding_cents' => array_sum(array_column($unpaid, 'amount_cents')),
            'urgent_maintenance' => count(array_filter($maintenance, static fn($r) => staff_matches_maintenance_focus($r, 'urgent'))),
            'unassigned_maintenance' => count(array_filter($maintenance, static fn($r) => staff_matches_maintenance_focus($r, 'unassigned'))),
            'open_maintenance' => count(array_filter($maintenance, static fn($r) => $r['status'] !== 'completed'))]];
}

function staff_client_data(array $snapshot, string $page): array {
    $snapshot['maintenance_categories'] = STAFF_MAINTENANCE_CATEGORIES;
    $snapshot['maintenance_priorities'] = STAFF_MAINTENANCE_PRIORITIES;
    if ($page === 'maintenance') $snapshot['maintenance_staff'] = staff_maintenance_assignees();
    unset($snapshot['fines'], $snapshot['maintenance'], $snapshot['bookings']);
    return $snapshot;
}

function staff_table_page(array $snapshot, string $page, array $query): array {
    $table = $query['table'] ?? '';
    $allowed = ['dashboard' => ['recent-fines'], 'fines' => ['fines'], 'maintenance' => ['maintenance'],
        'vehicles' => ['vehicle-fines', 'vehicle-bookings']];
    if (!in_array($table, $allowed[$page] ?? [], true)) throw new RuntimeException('Table unavailable.', 404);
    $kind = match ($table) {
        'maintenance' => 'maintenance', 'vehicle-bookings' => 'bookings', default => 'fines',
    };
    $sorts = match ($kind) {
        'maintenance' => ['code', 'title', 'location', 'priority', 'assignee_name', 'status', 'updated_at'],
        'bookings' => ['id', 'plate', 'location', 'hours', 'created_at', 'status'],
        default => ['code', 'plate', 'violation', 'occurred_ts', 'amount_cents', 'status', 'created_at'],
    };
    $defaultSort = match ($table) {
        'recent-fines', 'vehicle-bookings' => 'created_at', 'maintenance' => 'updated_at', default => 'occurred_ts',
    };
    $sort = in_array($query['sort'] ?? '', $sorts, true) ? $query['sort'] : $defaultSort;
    $direction = ($query['dir'] ?? '') === 'asc' ? 'asc' : 'desc';
    $statusLabels = match ($kind) {
        'maintenance' => STAFF_MAINTENANCE_STATUSES,
        'bookings' => ['active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
        default => STAFF_FINE_STATUSES,
    };
    $plate = '';
    if ($page === 'vehicles') {
        $plateText = vehicle_plate_text($query['plate'] ?? null);
        if ($plateText === null) throw new RuntimeException(VEHICLE_PLATE_ERROR, 422);
        $plate = staff_plate_key($plateText);
    }
    $search = ajax_table_fold(trim($query['q'] ?? ''));
    $searchKey = staff_plate_key($search);
    $status = $query['status'] ?? '';
    $total = 0;
    $matches = [];
    foreach ($snapshot[$kind] as $record) {
        if ($plate !== '' && $record['plate_key'] !== $plate) continue;
        $total++;
        if ($status !== '' && $record['status'] !== $status) continue;
        if ($kind === 'maintenance' && !staff_matches_maintenance_focus($record, $query['focus'] ?? '')) continue;
        if ($search !== '') {
            $searchText = match ($kind) {
                'maintenance' => $record['code'] . ' ' . $record['title'] . ' ' . $record['location'] . ' ' . ($record['assignee_name'] ?? ''),
                'bookings' => '#' . $record['id'] . ' ' . $record['plate'] . ' ' . $record['location'],
                default => '',
            };
            $matchesSearch = $kind === 'fines'
                ? $searchKey !== '' && (str_contains(staff_plate_key($record['code']), $searchKey) || str_contains($record['plate_key'], $searchKey))
                : str_contains(ajax_table_fold($searchText), $search);
            if (!$matchesSearch) continue;
        }
        $value = match ($sort) {
            'priority' => array_search($record['priority'] ?? 'routine', array_keys(STAFF_MAINTENANCE_PRIORITIES), true),
            'status' => $statusLabels[$record['status']] ?? $record['status'],
            'updated_at', 'created_at' => strtotime($record[$sort] ?? '') ?: null,
            default => $record[$sort] ?? null,
        };
        $matches[] = ['record' => $record, 'value' => $value];
    }
    usort($matches, static fn(array $a, array $b): int =>
        ($kind === 'maintenance' && $sort === 'priority'
            ? (($a['record']['status'] === 'completed') <=> ($b['record']['status'] === 'completed')) : 0)
        ?: ajax_table_compare($a['value'], $b['value'], $direction)
        ?: ($kind === 'maintenance' && $sort === 'priority'
            ? strcmp($b['record']['updated_at'], $a['record']['updated_at']) : 0)
        ?: ($table === 'recent-fines' && $sort === 'created_at' && $direction === 'desc' ? -1 : 1) * ($a['record']['id'] <=> $b['record']['id']));
    return ajax_table_page(array_column($matches, 'record'), $query['row_page'] ?? null, $query['size'] ?? null) + ['unfiltered' => $total];
}

function staff_json(array $data, int $status = 200): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); exit;
}
