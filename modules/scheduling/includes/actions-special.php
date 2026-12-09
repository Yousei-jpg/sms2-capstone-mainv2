<?php
/**
 * SMS 2 - Class Schedule - special classes and substitutes (step 3, Group 5 pages):
 *   P13 Special Class Scheduling: Save Draft, Submit for Approval (Staff), Approve and add (Academic Officer)
 *   P17 Substitute Assignment Tracker: Assign a substitute to one class of an absence
 * Every handler of the schedule locks the working version first (schedLockVersion()), then
 * reads what the check needs fresh from the database. Special classes and substitutes can
 * still be added after publishing (make-up classes, leave during the term).
 * Each handler runs inside the transaction of schedHandlePost() (actions.php).
 */
declare(strict_types=1);

// ================================================================ P13 special classes

/** Files a request can carry (extension => MIME type the file must really have), and the size limit. */
const SCHED_ATTACHMENT_TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
const SCHED_ATTACHMENT_MAX_BYTES = 5 * 1024 * 1024;

/**
 * The fields of the P13 form, checked. $full: Submit or Approve (every field needed);
 * otherwise a draft (the subject and class type are enough). Returns the request as the
 * special class check reads it, plus the ids to store.
 */
function schedSpecialInput(array $in, bool $full, array $ctx): array
{
    $kind = schedIn($in, 'kind');
    if (!isset(SCHED_SPECIAL_KINDS[$kind])) {
        throw new SchedInputError('Choose the class type.');
    }
    $code = schedIn($in, 'subject');
    $subject = $code === '' ? null : schedDbRow("SELECT id FROM scheduling_subjects WHERE code = ? AND status = 'active'", [$code]);
    if ($subject === null) {
        throw new SchedInputError('Choose a subject.');
    }
    $group = schedIn($in, 'group');
    $section = null;
    if ($group !== '') {
        $section = schedDbRow('SELECT id, expected_students FROM scheduling_sections WHERE code = ? AND term_id = ?', [$group, schedDbTermId()]);
        if ($section === null) {
            throw new SchedInputError($group . ' is not a section of the open term.');
        }
    }
    if ($kind === 'makeup' && $section === null) {
        throw new SchedInputError('A make-up class is for a section: choose the section.');
    }
    $students = $section !== null ? (int) $section['expected_students'] : schedInInt($in, 'students');
    if ($section === null && $students === 0 && !$full) {
        $students = null;   // a draft may leave the students not counted yet
    }
    if ($section === null && ($students !== null || $full) && ($students === null || $students < 1 || $students > 200)) {
        throw new SchedInputError('Enter the number of students (1 to 200).');
    }

    $teacherId = schedInInt($in, 'teacher');
    $teacher = $teacherId !== null ? ($ctx['teachers'][$teacherId] ?? null) : null;
    if (($teacherId !== null && $teacher === null) || ($full && $teacher === null)) {
        throw new SchedInputError('Choose a teacher.');
    }
    if ($teacher !== null && !$teacher['active']) {
        throw new SchedInputError(schedTeacherAwayText($teacher) . ': choose another teacher.');
    }
    $roomCode = schedIn($in, 'room');
    $room = $roomCode !== '' ? ($ctx['rooms'][$roomCode] ?? null) : null;
    if (($roomCode !== '' && $room === null) || ($full && $room === null)) {
        throw new SchedInputError('Choose a room.');
    }
    $label = schedIn($in, 'block');
    $block = $label !== '' ? ($ctx['blocks'][$label] ?? null) : null;
    if (($label !== '' && ($block === null || !$block['is_active'])) || ($full && $block === null)) {
        throw new SchedInputError('Choose a time block.');
    }
    $date = null;
    if (schedIn($in, 'meets') === 'once') {
        $date = schedInDate($in, 'date');
        if ($date === null && $full) {
            throw new SchedInputError('Enter the date of the class.');
        }
        if ($date !== null && $block !== null && !in_array((int) date('N', strtotime($date)), $block['days'], true)) {
            throw new SchedInputError(date('D j M', strtotime($date)) . ' is not a day of block ' . $label . ' (' . schedDaysShort($block['days']) . ').');
        }
    }
    $reason = schedIn($in, 'reason');
    if (mb_strlen($reason) > 500 || ($full && mb_strlen($reason) < 10)) {
        throw new SchedInputError('The reason needs 10 to 500 characters.');
    }
    return [
        'kind' => $kind, 'subject' => $code, 'group' => $section !== null ? $group : '', 'students' => (int) $students,
        'teacher_id' => $teacher !== null ? $teacherId : null, 'room' => $room !== null ? $roomCode : '', 'block' => $block !== null ? $label : '',
        'date' => $date, 'reason' => $reason,
        'ids' => ['subject' => (int) $subject['id'], 'section' => $section !== null ? (int) $section['id'] : null,
                  'room' => $room['id'] ?? null, 'block' => $block['id'] ?? null, 'days' => $block === null ? [] : ($date !== null ? [(int) date('N', strtotime($date))] : $block['days'])],
        'student_count' => $section === null ? $students : null,
    ];
}

/** The uploaded petition or memo, checked (null when none was attached). The file is stored after the request is saved. */
function schedSpecialUpload(?array $file): ?array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($file === null || $error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) ($file['size'] ?? 0) > SCHED_ATTACHMENT_MAX_BYTES) {
        throw new SchedInputError('The attached file is larger than 5 MB.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_file((string) ($file['tmp_name'] ?? ''))) {
        throw new SchedInputError('The attached file did not upload. Attach it again.');
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
    if (!isset(SCHED_ATTACHMENT_TYPES[$ext]) || SCHED_ATTACHMENT_TYPES[$ext] !== $mime) {
        throw new SchedInputError('Attach a PDF, JPG or PNG file.');
    }
    $name = preg_replace('/[^A-Za-z0-9._ -]+/', '_', basename((string) $file['name']));
    $name = mb_substr(trim((string) $name, '. '), -100) ?: 'attachment.' . $ext;
    return ['tmp' => (string) $file['tmp_name'], 'name' => $name];
}

/** Stores an upload under storage/uploads/special-classes/ (not served by the web server); returns the path saved in the row. */
function schedStoreSpecialUpload(array $upload, int $id): string
{
    $rel = 'uploads/special-classes/' . $id . '-' . bin2hex(random_bytes(6));
    $dir = dirname(__DIR__, 3) . '/storage/' . $rel;
    if (!is_uploaded_file($upload['tmp']) || !mkdir($dir, 0775, true) || !move_uploaded_file($upload['tmp'], $dir . '/' . $upload['name'])) {
        throw new RuntimeException('Could not store the attachment of special class ' . $id);
    }
    return $rel . '/' . $upload['name'];
}

/** 'IT311 petition · 12 students' / 'NSTP2 make-up · BSIT-42003'. */
function schedSpecialTitle(array $v): string
{
    return $v['subject'] . ' ' . (SCHED_SPECIAL_TITLE_WORDS[$v['kind']] ?? $v['kind']) . ' · '
        . ($v['group'] !== '' ? $v['group'] : ($v['students'] > 0 ? $v['students'] . ' students' : 'students not counted yet'));
}

/** Save Draft / Submit for Approval / Approve and add: one request, new or edited. */
function schedSaveSpecial(array $in, bool $full): array
{
    // The Academic Officer is the only role with full access to P13 (SCHED_PAGE_ACCESS); Staff draft.
    $officer = ($_SESSION['user_role_key'] ?? '') === 'academic_officer';
    $term = schedNeedTerm();
    schedLockVersion();
    $id = schedInInt($in, 'request');
    if ($id !== null) {
        $row = schedDbRow('SELECT id, status, requested_by FROM scheduling_special_classes WHERE id = ? AND term_id = ? FOR UPDATE', [$id, (int) $term['id']]);
        if ($row === null) {
            throw new SchedInputError('That request is not in the open term.');
        }
        if ($officer) {
            throw new SchedInputError('Staff change their own requests; decide a submitted one in the Approval Queue.');
        }
        if ((int) $row['requested_by'] !== schedUserId()) {
            throw new SchedInputError('You can change only your own requests.');
        }
        if (!in_array($row['status'], ['draft', 'returned'], true)) {
            throw new SchedInputError('This request is ' . ($row['status'] === 'pending' ? 'submitted' : $row['status']) . ', so it can\'t be changed.');
        }
    }
    $ctx = schedSpecialCheckContextDb();
    $v = schedSpecialInput($in, $full, $ctx);
    $title = schedSpecialTitle($v);
    if ($full) {
        $check = schedSpecialClassCheck($v, $id, $ctx);
        $hard = array_values(array_filter($check['lines'], static fn(array $l): bool => $l['status'] === 'hard'));
        if ($hard) {
            throw new SchedInputError('Fix the hard conflict first: ' . schedSentence($hard[0]['text']));
        }
    }
    $upload = schedSpecialUpload($_FILES['attachment'] ?? null);

    $now = schedStamp();
    $status = !$full ? 'draft' : ($officer ? 'approved' : 'pending');
    $fields = [
        'class_type' => $v['kind'], 'subject_id' => $v['ids']['subject'], 'section_id' => $v['ids']['section'],
        'faculty_id' => $v['teacher_id'], 'room_id' => $v['ids']['room'], 'student_count' => $v['student_count'],
        'reason' => $v['reason'], 'status' => $status,
        'decided_by' => $status === 'approved' ? schedUserId() : null, 'decided_at' => $status === 'approved' ? $now : null,
    ];
    if ($full) {
        $fields['requested_at'] = $now;
    }
    if ($id === null) {
        $id = schedDbInsert('scheduling_special_classes', $fields + ['term_id' => (int) $term['id'], 'requested_by' => schedUserId(), 'requested_at' => $now]);
    } else {
        schedDbExec('UPDATE scheduling_special_classes SET ' . implode(', ', array_map(static fn(string $c): string => $c . ' = ?', array_keys($fields)))
            . ' WHERE id = ?', [...array_values($fields), $id]);
        schedDbExec('DELETE FROM scheduling_special_class_meetings WHERE special_class_id = ?', [$id]);
    }
    foreach ($v['ids']['days'] as $day) {
        schedDbInsert('scheduling_special_class_meetings', ['special_class_id' => $id, 'time_block_id' => $v['ids']['block'],
                                                            'day_of_week' => $day, 'meeting_date' => $v['date']]);
    }
    if ($upload !== null) {
        schedDbExec('UPDATE scheduling_special_classes SET attachment_path = ? WHERE id = ?', [schedStoreSpecialUpload($upload, $id), $id]);
    }

    $link = schedModuleUrl('pages/special-class-scheduling.php?request=' . $id);
    if ($status === 'pending') {
        schedNotifyRoles(['academic_officer'], 'submission', $title . ' is waiting for approval',
            'Staff ' . ($_SESSION['user_name'] ?? '') . ' submitted ' . $title . '.', schedModuleUrl('pages/approval-queue.php?item=sc-' . $id));
        $message = $title . ' is submitted to the Approval Queue.';
    } elseif ($status === 'approved') {
        $teacherUser = (int) (schedDbRow('SELECT user_id FROM scheduling_faculty WHERE id = ?', [$v['teacher_id']])['user_id'] ?? 0);
        schedNotifyUsers([$teacherUser], 'approval', 'New special class: ' . $title, $title . ' is added to your classes.', $link);
        schedNotifyRoles(['staff'], 'approval', 'Special class added: ' . $title, 'The Academic Officer added ' . $title . '.', $link);
        $message = $title . ' is approved and added. The teacher and Staff are notified.';
    } else {
        $message = $title . ' is saved as a draft.';
    }
    return ['message' => $message, 'to' => $link];
}

/**
 * P13 live check asked of the server (API phase, slice 3: live-check.php): the request as
 * the form has it now, checked by schedSpecialClassCheck() on the schedule as saved now
 * (the same rules and lines as special-class.js). Nothing is written. A form still missing
 * its date gets the page's "Choose the date" line; a teacher, room or time block that is no
 * longer in the lists throws SchedInputError with the same message as Save.
 * $in: kind, subject, group, students, teacher, room, block, meets, date, request.
 */
function schedLiveSpecialCheck(array $in): array
{
    schedNeedTerm();
    $ctx = schedSpecialCheckContextDb();
    $date = null;
    if (schedIn($in, 'meets') === 'once') {
        $date = schedInDate($in, 'date');
        if ($date === null) {
            return ['lines' => [['label' => 'Date', 'status' => 'info', 'text' => 'Choose the date of the class.']], 'hard' => 0, 'soft' => 0];
        }
    }
    $teacherId = schedInInt($in, 'teacher');
    $teacher = $teacherId !== null ? ($ctx['teachers'][$teacherId] ?? null) : null;
    if ($teacherId !== null && $teacher === null) {
        throw new SchedInputError('Choose a teacher.');
    }
    if ($teacher !== null && !$teacher['active']) {
        throw new SchedInputError(schedTeacherAwayText($teacher) . ': choose another teacher.');
    }
    $room = schedIn($in, 'room');
    if ($room !== '' && !isset($ctx['rooms'][$room])) {
        throw new SchedInputError('Choose a room.');
    }
    $block = schedIn($in, 'block');
    if ($block !== '' && !($ctx['blocks'][$block]['is_active'] ?? false)) {
        throw new SchedInputError('Choose a time block.');
    }
    $group = schedIn($in, 'group');
    $students = isset($ctx['sections'][$group]) ? (int) $ctx['sections'][$group]['max_students'] : max(0, schedInInt($in, 'students') ?? 0);
    // No teacher yet: 0 (no such teacher) gives the "Choose a subject, teacher …" line.
    return schedSpecialClassCheck(['subject' => schedIn($in, 'subject'), 'group' => $group, 'students' => $students,
                                   'teacher_id' => $teacherId ?? 0, 'room' => $room, 'block' => $block, 'date' => $date],
        schedInInt($in, 'request'), $ctx);
}

/** P13 Save Draft. */
function schedActSpecialDraft(array $in): array
{
    return schedSaveSpecial($in, false);
}

/** P13 Submit for Approval (Staff) / Approve and add (Academic Officer). */
function schedActSpecialSubmit(array $in): array
{
    return schedSaveSpecial($in, true);
}

// ================================================================ P17 substitutes

/** P17 Assign: one class of an absence is covered by a teacher who is free then. */
function schedActAssignSubstitute(array $in): array
{
    schedNeedTerm();
    schedLockVersion();
    $absId = schedInInt($in, 'absence') ?? 0;
    $row = schedDbRow("SELECT id, status FROM scheduling_absence_requests WHERE id = ? AND status <> 'cancelled' FOR UPDATE", [$absId]);
    $ctx = schedSubstituteContextDb();
    $absence = $row !== null ? ($ctx['absences'][$absId] ?? null) : null;
    if ($absence === null) {
        throw new SchedInputError('That absence is not open any more (Faculty Management may have cancelled the leave).');
    }
    $key = schedIn($in, 'class');
    $classes = array_column($absence['classes'], null, 'key');
    $class = $classes[$key] ?? null;
    if ($class === null) {
        throw new SchedInputError('Pick a class of this absence.');
    }
    $subId = schedInInt($in, 'teacher') ?? 0;
    $sub = $ctx['teachers'][$subId] ?? null;
    if ($sub === null || !$sub['active'] || $subId === $absence['teacher_id']) {
        throw new SchedInputError('Pick a teacher to cover the class.');
    }
    $what = $class['subject'] . ' · ' . $class['section'] . ' on ' . date('D j M', strtotime($class['date'])) . ' ' . schedTime($class['start']);
    if ($class['substitute_id'] === $subId) {
        throw new SchedInputError($sub['name'] . ' already covers ' . $what . '.');
    }
    [$free, $why] = schedTeacherFreeOn($subId, $class['date'], $class['start'], $class['end'], $key, $ctx);
    if (!$free) {
        throw new SchedInputError($sub['name'] . ' cannot cover ' . $what . ': ' . $why . '.');
    }
    $meeting = schedDbRow('SELECT id FROM scheduling_schedule_entry_meetings WHERE entry_id = ? AND day_of_week = ?',
                          [(int) $class['id'], (int) date('N', strtotime($class['date']))]);
    if ($meeting === null) {
        throw new SchedInputError($what . ' has no meeting that day any more. Reload the page.');
    }
    $now = schedStamp();
    schedDbExec(
        'INSERT INTO scheduling_substitutions (absence_request_id, meeting_id, class_date, substitute_faculty_id, assigned_by, assigned_at)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE absence_request_id = VALUES(absence_request_id), substitute_faculty_id = VALUES(substitute_faculty_id),
                                 assigned_by = VALUES(assigned_by), assigned_at = VALUES(assigned_at)',
        [$absId, (int) $meeting['id'], $class['date'], $subId, schedUserId(), $now]
    );
    $covered = count(array_filter($absence['classes'], static fn(array $c): bool => $c['substitute_id'] !== null)) + ($class['substitute_id'] === null ? 1 : 0);
    $all = $covered === count($absence['classes']);
    schedDbExec('UPDATE scheduling_absence_requests SET status = ? WHERE id = ?', [$all ? 'covered' : 'partially_covered', $absId]);

    $userOf = static fn(?int $tid): int => $tid === null ? 0 : (int) (schedDbRow('SELECT user_id FROM scheduling_faculty WHERE id = ?', [$tid])['user_id'] ?? 0);
    $mySchedule = schedModuleUrl('pages/my-teaching-schedule.php');
    schedNotifyUsers([$userOf($subId)], 'substitution', 'You cover ' . $what, 'You are the substitute for ' . $what . ' in ' . $class['room'] . '.', $mySchedule);
    if ($class['substitute_id'] !== null) {
        schedNotifyUsers([$userOf($class['substitute_id'])], 'substitution', 'You no longer cover ' . $what, 'Another teacher covers ' . $what . '.', $mySchedule);
    }
    if ($all) {
        schedNotifyUsers([$userOf($absence['teacher_id'])], 'substitution', 'Your classes are covered',
            'Every class of your absence (' . $absence['dates_label'] . ') has a substitute.', schedModuleUrl('pages/my-absences-coverage.php'));
    }
    schedDbInsert('sys_integration_events', [
        'event_type' => 'substitution.assigned', 'source_module' => 'scheduling', 'aggregate_type' => 'absence_request', 'aggregate_id' => $absId,
        'payload' => json_encode(['absence_request_id' => $absId, 'entry_id' => (int) $class['id'], 'meeting_id' => (int) $meeting['id'],
                                  'class_date' => $class['date'], 'substitute_faculty_id' => $subId, 'replaced_faculty_id' => $class['substitute_id'],
                                  'assigned_by' => schedUserId(), 'assigned_at' => $now], JSON_UNESCAPED_SLASHES),
        'created_at' => $now,
    ]);
    return ['message' => $sub['name'] . ' covers ' . $what . '.' . ($all ? ' Every class of ' . $absence['teacher'] . '\'s absence is covered.' : ''),
            'to' => schedModuleUrl('pages/substitute-assignment-tracker.php?absence=' . $absId)];
}
