<?php

const STAFF_LEAVE_STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];
const STAFF_LEAVE_REASON_REQUIRED = 'Please enter a reason for your leave request.';
const STAFF_LEAVE_REASON_TOO_LONG = 'Enter a leave reason of 500 characters or fewer.';

const STAFF_LEAVE_EVIDENCE_LIMIT = 5_000_000;
const STAFF_LEAVE_EVIDENCE_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function staff_leave_evidence_upload(?array $file): ?array {
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new RuntimeException('Leave evidence must be 5 MB or smaller.', 422);
    }
    $path = $file['tmp_name'] ?? null;
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new RuntimeException('Could not upload leave evidence. Choose the file again.', 422);
    }
    $bytes = @file_get_contents($path, false, null, 0, STAFF_LEAVE_EVIDENCE_LIMIT + 1);
    if ($bytes === false) throw new RuntimeException('Could not upload leave evidence. Choose the file again.', 422);
    if (strlen($bytes) > STAFF_LEAVE_EVIDENCE_LIMIT) {
        throw new RuntimeException('Leave evidence must be 5 MB or smaller.', 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    $valid = $mime === 'application/pdf'
        ? str_starts_with($bytes, '%PDF-')
        : isset(STAFF_LEAVE_EVIDENCE_TYPES[$mime]) && (@getimagesizefromstring($bytes)['mime'] ?? null) === $mime;
    if (!$valid) throw new RuntimeException('Attach a valid PDF, JPG, PNG or WebP file.', 422);
    return ['mime' => $mime, 'bytes' => $bytes];
}

function staff_leave_evidence_link(array $request): string {
    if (empty($request['evidence'])) return '';
    $url = 'api/leave-evidence.php?id=' . (int)$request['id'] . '&view=1';
    $label = empty($request['evidence_sample']) ? 'View attachment' : 'View sample attachment';
    return '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . te($label) . '</a>';
}

function staff_leave_store_evidence(int $id, array $evidence): void {
    // The request transaction commits the leave record and its attachment together.
    $insert = mypark_database()->prepare('INSERT INTO staff_leave_evidence_parts
        (workspace_id, leave_request_id, part_number, mime, bytes) VALUES (?, ?, ?, ?, ?)');
    foreach (str_split($evidence['bytes'], MYPARK_DATABASE_PART_BYTES) as $part => $bytes) {
        $insert->execute([MyParkData::workspace(), $id, $part, $evidence['mime'], $bytes]);
    }
}

function staff_leave_attach_evidence(array $staff, array $input, ?array $evidenceFile): string {
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $request = $id === false ? null : (MyParkData::$records['staff_leave_requests'][$id] ?? null);
    if (!$request || $request['staff_id'] !== $staff['id']) {
        throw new RuntimeException('Leave request not found.', 404);
    }
    if ($request['status'] !== 'pending' || !empty($request['evidence'])) {
        throw new RuntimeException('Evidence can only be added to a pending request without an attachment.', 409);
    }
    $evidence = staff_leave_evidence_upload($evidenceFile);
    if ($evidence === null) throw new RuntimeException('Choose a file to attach.', 422);

    staff_leave_store_evidence($id, $evidence);
    MyParkData::$records['staff_leave_requests'][$id]['evidence'] = true;
    return 'Leave evidence attached.';
}

function staff_leave_date_is_valid(string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function staff_leave_submit(array $staff, array $input, ?array $evidenceFile = null): string {
    $start = $input['start_date'] ?? '';
    $end = $input['end_date'] ?? '';
    if (!staff_leave_date_is_valid($start) || !staff_leave_date_is_valid($end) || $end < $start) {
        throw new RuntimeException('Enter valid leave dates. The end date must be on or after the start date.', 422);
    }
    if ($start < date('Y-m-d')) {
        throw new RuntimeException('Choose leave dates from today onward (Malaysia time).', 422);
    }

    $reason = preg_replace('/\A[\x09-\x0D\p{Z}\x{FEFF}]+|[\x09-\x0D\p{Z}\x{FEFF}]+\z/u', '', $input['reason'] ?? '');
    if ($reason === '') {
        throw new RuntimeException(STAFF_LEAVE_REASON_REQUIRED, 422);
    }
    if ($reason === null || preg_match('/\A.{1,500}\z/us', $reason) !== 1) {
        throw new RuntimeException(STAFF_LEAVE_REASON_TOO_LONG, 422);
    }

    $requests = MyParkData::$records['staff_leave_requests'] ?? [];
    foreach ($requests as $request) {
        if ($request['staff_id'] === $staff['id'] && $request['status'] !== 'rejected'
            && $request['start_date'] === $start && $request['end_date'] === $end) {
            throw new RuntimeException('A leave request already exists for these dates.', 409);
        }
    }

    $id = max(array_keys($requests) ?: [0]) + 1;
    $evidence = staff_leave_evidence_upload($evidenceFile);
    if ($evidence !== null) staff_leave_store_evidence($id, $evidence);
    MyParkData::$records['staff_leave_requests'][$id] = [
        'id' => $id,
        'staff_id' => $staff['id'],
        'staff_name' => $staff['name'],
        'start_date' => $start,
        'end_date' => $end,
        'reason' => $reason,
        'status' => 'pending',
        'submitted_at' => date(DATE_ATOM),
    ] + ($evidence === null ? [] : ['evidence' => true]);
    return 'Leave request created.';
}

function staff_leave_review(array $actor, array $input): string {
    if (!in_array($actor['role'], ['admin', 'superadmin'], true)) {
        throw new RuntimeException('Only Operations Admins and Management can review leave requests.', 403);
    }
    $decision = $input['decision'] ?? '';
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        throw new RuntimeException('Choose a valid leave decision.', 422);
    }

    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $request = $id === false ? null : (MyParkData::$records['staff_leave_requests'][$id] ?? null);
    if (!$request) throw new RuntimeException('Leave request not found.', 404);
    if ($request['status'] !== 'pending') {
        throw new RuntimeException('This leave request has already been reviewed.', 409);
    }

    $request['status'] = $decision;
    $request['reviewer_id'] = $actor['id'];
    $request['reviewer_name'] = $actor['name'];
    $request['reviewed_at'] = date(DATE_ATOM);
    MyParkData::$records['staff_leave_requests'][$id] = $request;
    return $decision === 'approved' ? 'Leave approval recorded.' : 'Leave rejection recorded.';
}

function staff_leave_rows(array $actor): array {
    $requests = array_reverse(MyParkData::$records['staff_leave_requests'] ?? []);
    return match ($actor['role']) {
        'admin', 'superadmin' => $requests,
        'staff' => array_filter($requests, static fn($request) => $request['staff_id'] === $actor['id']),
        default => [],
    };
}
