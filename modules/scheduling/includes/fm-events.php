<?php
/**
 * SMS 2 - Class Schedule - events from Faculty Management (API phase, slice 2).
 *
 * Faculty Management writes its events to the shared queue (sys_integration_events);
 * Class Scheduling keeps one row per event in sys_integration_event_deliveries
 * (consumer_module 'scheduling') and acts on five of them (the integration design,
 * page 3):
 *
 *   leave.approved      leave_id, faculty_id, date_from, date_to, half_day (none|am|pm), category
 *                       (sick|official|personal|other): an absence to cover in P17.
 *   leave.cancelled     leave_id: the absence is cancelled; substitutes of classes still
 *                       to come are taken off and told.
 *   attendance.no_show  faculty_id, meeting_id, class_date (attendance_id when sent): one missed
 *                       class of the published schedule, to cover in P17.
 *   faculty.updated     faculty_id and any of status (active|on_leave|inactive), unit_limit
 *                       (null = the term limit), department (code or name), qualified_subjects
 *                       (subject codes): the teacher's record; the draft is checked again.
 *   duty.updated        faculty_id, term_id, duties: [{day 1-7, start, end, type, duty_id}]:
 *                       every non-teaching duty of the teacher in that term (an empty list
 *                       removes them); locked hours in P23, "Teacher not available" in P15.
 *
 * faculty_id is the id of scheduling_faculty (the one faculty record; see the design).
 * Each event runs in its own transaction (a savepoint when the caller already has one,
 * as the checker does). An event that cannot be used (unknown teacher,
 * bad dates, …) is marked failed with the reason in last_error and is not tried again;
 * any other error is tried again on the next run, at most SCHED_EVENT_MAX_ATTEMPTS times.
 * An event received twice changes nothing the second time.
 *
 * Run by tools/fm-events.php and by the job worker (includes/worker.php, slice 4).
 */
declare(strict_types=1);

require_once __DIR__ . '/page-data.php';
require_once __DIR__ . '/actions.php';

const SCHED_EVENT_CONSUMER = 'scheduling';
const SCHED_EVENT_MAX_ATTEMPTS = 5;
const SCHED_FM_EVENT_HANDLERS = [
    'leave.approved' => 'schedFmLeaveApproved',
    'leave.cancelled' => 'schedFmLeaveCancelled',
    'attendance.no_show' => 'schedFmNoShow',
    'faculty.updated' => 'schedFmFacultyUpdated',
    'duty.updated' => 'schedFmDutyUpdated',
];

/** The event cannot be used as sent: it is marked failed and not tried again. */
final class SchedEventRejected extends RuntimeException
{
}

/**
 * Processes the waiting events, oldest first. Returns one item per event looked at:
 * ['id', 'type', 'status' => done | failed | retry | skipped, 'note'].
 */
function schedFmConsume(int $limit = 100): array
{
    $types = array_keys(SCHED_FM_EVENT_HANDLERS);
    $ids = array_map('intval', array_column(schedDbRows(
        "SELECT e.id
           FROM sys_integration_events e
           LEFT JOIN sys_integration_event_deliveries d ON d.event_id = e.id AND d.consumer_module = ?
          WHERE e.event_type IN (" . implode(', ', array_fill(0, count($types), '?')) . ")
            AND (d.event_id IS NULL OR (d.status = 'pending' AND d.attempts < ?))
          ORDER BY e.id
          LIMIT " . max(1, $limit),
        array_merge([SCHED_EVENT_CONSUMER], $types, [SCHED_EVENT_MAX_ATTEMPTS])
    ), 'id'));

    $out = [];
    foreach ($ids as $id) {
        schedDbForget();
        $type = (string) (schedDbRow('SELECT event_type FROM sys_integration_events WHERE id = ?', [$id])['event_type'] ?? '');
        try {
            $note = schedFmAtomic(static function () use ($id): ?string {
                schedDbExec('INSERT IGNORE INTO sys_integration_event_deliveries (event_id, consumer_module) VALUES (?, ?)', [$id, SCHED_EVENT_CONSUMER]);
                $d = schedDbRow('SELECT status, attempts FROM sys_integration_event_deliveries WHERE event_id = ? AND consumer_module = ? FOR UPDATE',
                    [$id, SCHED_EVENT_CONSUMER]);
                $e = schedDbRow('SELECT id, event_type, payload, created_at FROM sys_integration_events WHERE id = ?', [$id]);
                if ($d === null || $e === null || $d['status'] !== 'pending' || (int) $d['attempts'] >= SCHED_EVENT_MAX_ATTEMPTS) {
                    return null;
                }
                $payload = json_decode((string) $e['payload'], true);
                if (!is_array($payload)) {
                    throw new SchedEventRejected('The payload is not a JSON object.');
                }
                $note = (SCHED_FM_EVENT_HANDLERS[(string) $e['event_type']])($payload, (string) $e['created_at']);
                schedDbExec(
                    "UPDATE sys_integration_event_deliveries SET status = 'done', attempts = attempts + 1, processed_at = ?, last_error = NULL
                      WHERE event_id = ? AND consumer_module = ?",
                    [schedStamp(), $id, SCHED_EVENT_CONSUMER]
                );
                return $note;
            });
            if ($note === null) {
                $out[] = ['id' => $id, 'type' => $type, 'status' => 'skipped', 'note' => 'Already handled by another run.'];
                continue;
            }
            $out[] = ['id' => $id, 'type' => $type, 'status' => 'done', 'note' => $note];
            logActivity('update', 'Class Schedule: ' . $type . ' event ' . $id . ' from Faculty Management: ' . $note, 'scheduling',
                null, 'Faculty Management', null, false);
        } catch (Throwable $x) {
            $rejected = $x instanceof SchedEventRejected;
            $reason = $rejected ? $x->getMessage() : 'Error: ' . $x->getMessage();
            $status = schedFmRecordFailure($id, $rejected, $reason);
            $out[] = ['id' => $id, 'type' => $type, 'status' => $status === 'failed' ? 'failed' : 'retry', 'note' => $reason];
            if ($status === 'failed') {
                logActivity('update', 'Class Schedule: ' . ($type !== '' ? $type . ' ' : '') . 'event ' . $id . ' from Faculty Management failed: ' . $reason,
                    'scheduling', null, 'Faculty Management', null, false);
            }
        }
    }
    schedDbForget();
    return $out;
}

/**
 * Runs $work in its own transaction, or inside a savepoint when the caller already has a
 * transaction open (the checker runs everything in one it rolls back). Any error undoes $work.
 */
function schedFmAtomic(callable $work): mixed
{
    $pdo = schedDb();
    $outer = $pdo->inTransaction();
    $outer ? $pdo->exec('SAVEPOINT sched_fm_event') : $pdo->beginTransaction();
    try {
        $result = $work();
        $outer ? $pdo->exec('RELEASE SAVEPOINT sched_fm_event') : $pdo->commit();
        return $result;
    } catch (Throwable $x) {
        if ($outer) {
            $pdo->exec('ROLLBACK TO SAVEPOINT sched_fm_event');
        } elseif ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $x;
    }
}

/** One more failed try of an event: failed at once when rejected, else after the last attempt. Returns the new status. */
function schedFmRecordFailure(int $id, bool $rejected, string $reason): string
{
    try {
        return schedFmAtomic(static function () use ($id, $rejected, $reason): string {
            schedDbExec('INSERT IGNORE INTO sys_integration_event_deliveries (event_id, consumer_module) VALUES (?, ?)', [$id, SCHED_EVENT_CONSUMER]);
            $d = schedDbRow('SELECT attempts FROM sys_integration_event_deliveries WHERE event_id = ? AND consumer_module = ? FOR UPDATE', [$id, SCHED_EVENT_CONSUMER]);
            $attempts = (int) ($d['attempts'] ?? 0) + 1;
            $status = $rejected || $attempts >= SCHED_EVENT_MAX_ATTEMPTS ? 'failed' : 'pending';
            schedDbExec(
                'UPDATE sys_integration_event_deliveries SET status = ?, attempts = ?, processed_at = ?, last_error = ?
                  WHERE event_id = ? AND consumer_module = ?',
                [$status, min($attempts, 255), schedStamp(), mb_substr($reason, 0, 255), $id, SCHED_EVENT_CONSUMER]
            );
            return $status;
        });
    } catch (Throwable $x) {
        error_log('SMS2 Class Schedule: could not record the failure of event ' . $id . ': ' . $x->getMessage());
        return 'pending';
    }
}

// ================================================================ reading the payload

/** A positive whole number (a JSON number or a string of digits). */
function schedFmId(array $p, string $key): int
{
    $v = $p[$key] ?? null;
    if (is_int($v) && $v > 0) {
        return $v;
    }
    if (is_string($v) && preg_match('/^[1-9][0-9]{0,9}$/', $v)) {
        return (int) $v;
    }
    throw new SchedEventRejected($key . ' is missing or not a positive whole number.');
}

/** A reference of the sender (number or text, at most 40 characters). */
function schedFmRef(array $p, string $key): string
{
    $v = $p[$key] ?? null;
    $v = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');
    if ($v === '' || mb_strlen($v) > 40) {
        throw new SchedEventRejected($key . ' is missing or longer than 40 characters.');
    }
    return $v;
}

/** A date as Y-m-d. */
function schedFmDate(array $p, string $key): string
{
    $v = $p[$key] ?? null;
    $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
    if ($d === false || $d->format('Y-m-d') !== $v) {
        throw new SchedEventRejected($key . ' is missing or not a date (YYYY-MM-DD).');
    }
    return $v;
}

/** A time as HH:MM (HH:MM:SS is accepted; seconds must be 00). */
function schedFmTime(array $d, string $key, string $where): string
{
    $v = $d[$key] ?? null;
    if (!is_string($v) || !preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(:00)?$/', $v, $m)) {
        throw new SchedEventRejected($where . ': ' . $key . ' is missing or not a time (HH:MM).');
    }
    return $m[1] . ':' . $m[2];
}

/** The teacher of the event, locked for the change. */
function schedFmFaculty(array $p): array
{
    $id = schedFmId($p, 'faculty_id');
    $f = schedDbRow(
        "SELECT id, user_id, status, TRIM(CONCAT_WS(' ', title, first_name, last_name)) AS name
           FROM scheduling_faculty WHERE id = ? FOR UPDATE",
        [$id]
    );
    if ($f === null) {
        throw new SchedEventRejected('Faculty ' . $id . ' is not in Class Scheduling.');
    }
    return ['id' => (int) $f['id'], 'user_id' => $f['user_id'] === null ? null : (int) $f['user_id'],
            'status' => (string) $f['status'], 'name' => (string) $f['name']];
}

/** "Wed 26 Aug" or "Thu 27 Aug – Fri 28 Aug" */
function schedFmDates(string $from, string $to): string
{
    $one = static fn(string $d): string => date('D j M', strtotime($d));
    return $from === $to ? $one($from) : $one($from) . ' – ' . $one($to);
}

/**
 * Runs the full conflict check of the open term's working version again (as Run Check
 * Now does) when it is still a draft; a published schedule is left as published.
 * $termId = only when the change is about that term. Returns a sentence for the note.
 */
function schedFmRecheck(?int $termId = null): string
{
    schedDbForget();
    $term = schedDbCurrentTerm();
    $scheduleId = schedDbScheduleId();
    if ($term === null || $scheduleId === 0 || ($termId !== null && $termId !== (int) $term['id'])) {
        return '';
    }
    $v = schedDbRow('SELECT status FROM scheduling_schedules WHERE id = ? FOR UPDATE', [$scheduleId]);
    if (($v['status'] ?? '') !== 'draft') {
        return ' The schedule is published, so the draft check did not run.';
    }
    $r = schedSyncConflicts(schedCheckDataDb(true));
    return ' Conflict check: ' . $r['hard'] . ' hard and ' . $r['soft'] . ' soft open (' . $r['new'] . ' new, ' . $r['cleared'] . ' cleared).';
}

/** The open term's class dates touch the range. */
function schedFmInTerm(string $from, string $to): bool
{
    $term = schedDbCurrentTerm();
    return $term !== null && $to >= $term['classes_start'] && $from <= $term['classes_end'];
}

// ================================================================ the five events

/** leave.approved: an absence to cover (source leave). The same leave again changes nothing. */
function schedFmLeaveApproved(array $p, string $sentAt): string
{
    $ref = schedFmRef($p, 'leave_id');
    $f = schedFmFaculty($p);
    $from = schedFmDate($p, 'date_from');
    $to = schedFmDate($p, 'date_to');
    if ($to < $from) {
        throw new SchedEventRejected('date_to is before date_from.');
    }
    $half = $p['half_day'] ?? 'none';
    $half = $half === null ? 'none' : $half;
    if (!in_array($half, ['none', 'am', 'pm'], true)) {
        throw new SchedEventRejected('half_day must be none, am or pm.');
    }
    if ($half !== 'none' && $from !== $to) {
        throw new SchedEventRejected('A half-day leave is one day: date_from and date_to must be the same.');
    }
    $category = $p['category'] ?? null;
    if (!is_string($category) || !isset(SCHED_LEAVE_CATEGORIES[$category])) {
        throw new SchedEventRejected('category must be one of ' . implode(', ', array_keys(SCHED_LEAVE_CATEGORIES)) . '.');
    }
    $old = schedDbRow("SELECT id FROM scheduling_absence_requests WHERE source = 'leave' AND fms_ref = ? FOR UPDATE", [$ref]);
    if ($old !== null) {
        return 'Leave ' . $ref . ' was received before (absence ' . (int) $old['id'] . '); nothing changed.';
    }
    $id = schedDbInsert('scheduling_absence_requests', [
        'faculty_id' => $f['id'], 'source' => 'leave', 'fms_ref' => $ref, 'date_from' => $from, 'date_to' => $to,
        'half_day' => $half, 'reason' => $category, 'status' => 'submitted', 'submitted_at' => $sentAt,
    ]);
    $dates = schedFmDates($from, $to);
    if (schedFmInTerm($from, $to)) {
        schedNotifyRoles(['academic_officer'], 'substitution', $f['name'] . ' is on leave ' . $dates,
            'Leave approved in Faculty Management (' . SCHED_LEAVE_CATEGORIES[$category] . ($half !== 'none' ? ', ' . strtoupper($half) . ' only' : '')
            . '). Assign substitutes in the Substitute Assignment Tracker.',
            schedModuleUrl('pages/substitute-assignment-tracker.php'));
    }
    return 'Absence ' . $id . ': ' . $f['name'] . ' on leave ' . $dates . ' (leave ' . $ref . ').';
}

/** leave.cancelled: the absence is cancelled; substitutes of classes still to come are taken off and told. */
function schedFmLeaveCancelled(array $p, string $sentAt): string
{
    $ref = schedFmRef($p, 'leave_id');
    $a = schedDbRow(
        "SELECT a.id, a.status, a.date_from, a.date_to, TRIM(CONCAT_WS(' ', f.title, f.first_name, f.last_name)) AS name
           FROM scheduling_absence_requests a
           JOIN scheduling_faculty f ON f.id = a.faculty_id
          WHERE a.source = 'leave' AND a.fms_ref = ? FOR UPDATE",
        [$ref]
    );
    if ($a === null) {
        return 'Leave ' . $ref . ' was never received; nothing to cancel.';
    }
    if ($a['status'] === 'cancelled') {
        return 'Leave ' . $ref . ' was cancelled before; nothing changed.';
    }
    schedDbExec("UPDATE scheduling_absence_requests SET status = 'cancelled' WHERE id = ?", [(int) $a['id']]);
    $subs = schedDbRows(
        'SELECT sb.id, sb.class_date, sf.user_id, s.code AS subject, sec.code AS section
           FROM scheduling_substitutions sb
           JOIN scheduling_faculty sf ON sf.id = sb.substitute_faculty_id
           JOIN scheduling_schedule_entry_meetings m ON m.id = sb.meeting_id
           JOIN scheduling_schedule_entries e ON e.id = m.entry_id
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_subjects s ON s.id = ss.subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
          WHERE sb.absence_request_id = ? AND sb.class_date >= ?
          ORDER BY sb.class_date, sb.id',
        [(int) $a['id'], schedToday()]
    );
    foreach ($subs as $s) {
        schedDbExec('DELETE FROM scheduling_substitutions WHERE id = ?', [(int) $s['id']]);
        if ($s['user_id'] !== null) {
            schedNotifyUsers([(int) $s['user_id']], 'substitution', 'Substitute class cancelled: ' . $s['subject'] . ' ' . $s['section'],
                $a['name'] . "'s leave was cancelled, so you no longer cover " . $s['subject'] . ' ' . $s['section'] . ' on '
                . date('D j M', strtotime((string) $s['class_date'])) . '.',
                schedModuleUrl('pages/my-teaching-schedule.php'));
        }
    }
    $dates = schedFmDates((string) $a['date_from'], (string) $a['date_to']);
    if (schedFmInTerm((string) $a['date_from'], (string) $a['date_to'])) {
        schedNotifyRoles(['academic_officer'], 'substitution', 'Leave cancelled: ' . $a['name'] . ', ' . $dates,
            'The leave was cancelled in Faculty Management.' . ($subs ? ' ' . count($subs) . ' substitute' . (count($subs) === 1 ? ' was' : 's were')
            . ' taken off and told.' : ''), schedModuleUrl('pages/substitute-assignment-tracker.php'));
    }
    return 'Absence ' . (int) $a['id'] . ' (' . $a['name'] . ', ' . $dates . ') cancelled; ' . count($subs) . ' substitute'
        . (count($subs) === 1 ? '' : 's') . ' taken off.';
}

/** attendance.no_show: one missed class of the published schedule, to cover (source no_show). */
function schedFmNoShow(array $p, string $sentAt): string
{
    $f = schedFmFaculty($p);
    $meetingId = schedFmId($p, 'meeting_id');
    $date = schedFmDate($p, 'class_date');
    $m = schedDbRow(
        "SELECT m.id, m.day_of_week, e.faculty_id, sch.status, t.classes_start, t.classes_end,
                s.code AS subject, sec.code AS section, tb.start_time, tb.end_time
           FROM scheduling_schedule_entry_meetings m
           JOIN scheduling_schedule_entries e ON e.id = m.entry_id
           JOIN scheduling_schedules sch ON sch.id = e.schedule_id
           JOIN scheduling_academic_terms t ON t.id = sch.term_id
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_subjects s ON s.id = ss.subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
           JOIN scheduling_time_blocks tb ON tb.id = m.time_block_id
          WHERE m.id = ?",
        [$meetingId]
    );
    if ($m === null || $m['status'] !== 'published') {
        throw new SchedEventRejected('Meeting ' . $meetingId . ' is not in a published schedule.');
    }
    if ((int) $m['faculty_id'] !== $f['id']) {
        throw new SchedEventRejected('Meeting ' . $meetingId . ' is not taught by faculty ' . $f['id'] . '.');
    }
    if ((int) date('N', strtotime($date)) !== (int) $m['day_of_week'] || $date < $m['classes_start'] || $date > $m['classes_end']) {
        throw new SchedEventRejected('Meeting ' . $meetingId . ' does not meet on ' . $date . '.');
    }
    $ref = isset($p['attendance_id']) ? schedFmRef($p, 'attendance_id') : $meetingId . '@' . $date;
    $old = schedDbRow("SELECT id FROM scheduling_absence_requests WHERE source = 'no_show' AND fms_ref = ? FOR UPDATE", [$ref]);
    if ($old !== null) {
        return 'No-show ' . $ref . ' was received before (absence ' . (int) $old['id'] . '); nothing changed.';
    }
    $leave = schedDbRow(
        "SELECT id FROM scheduling_absence_requests
          WHERE faculty_id = ? AND source = 'leave' AND status <> 'cancelled' AND ? BETWEEN date_from AND date_to",
        [$f['id'], $date]
    );
    if ($leave !== null) {
        return $f['name'] . ' is on approved leave that day (absence ' . (int) $leave['id'] . '); the no-show adds nothing.';
    }
    $id = schedDbInsert('scheduling_absence_requests', [
        'faculty_id' => $f['id'], 'source' => 'no_show', 'fms_ref' => $ref, 'meeting_id' => $meetingId,
        'date_from' => $date, 'date_to' => $date, 'half_day' => 'none', 'reason' => 'other', 'status' => 'submitted', 'submitted_at' => $sentAt,
    ]);
    $class = $m['subject'] . ' ' . $m['section'];
    schedNotifyRoles(['academic_officer'], 'substitution', 'Missed class: ' . $class . ', ' . date('D j M', strtotime($date)),
        $f['name'] . ' did not hold ' . $class . ' (' . schedTimeRange(schedDbTime($m['start_time']), schedDbTime($m['end_time']))
        . '), as recorded by Attendance. Assign a substitute or a make-up class.',
        schedModuleUrl('pages/substitute-assignment-tracker.php'));
    return 'Absence ' . $id . ': ' . $f['name'] . ' missed ' . $class . ' on ' . date('D j M', strtotime($date)) . '.';
}

/** faculty.updated: the teacher's record as Faculty Management keeps it; the draft is checked again. */
function schedFmFacultyUpdated(array $p, string $sentAt): string
{
    $f = schedFmFaculty($p);
    $set = [];
    $done = [];
    if (array_key_exists('status', $p)) {
        if (!in_array($p['status'], ['active', 'on_leave', 'inactive'], true)) {
            throw new SchedEventRejected('status must be active, on_leave or inactive.');
        }
        $set['status'] = $p['status'];
        $done[] = 'status ' . str_replace('_', ' ', $p['status']);
    }
    if (array_key_exists('unit_limit', $p)) {
        $u = $p['unit_limit'];
        if ($u !== null && (!(is_int($u) || is_float($u)) || $u <= 0 || $u > 99.5 || fmod((float) $u * 2, 1.0) !== 0.0)) {
            throw new SchedEventRejected('unit_limit must be null or a number of units above 0, at most 99.5, in halves.');
        }
        $set['max_units_override'] = $u;
        $done[] = $u === null ? 'unit limit from the term' : 'unit limit ' . schedUnitsText((float) $u);
    }
    if (array_key_exists('department', $p)) {
        $dep = is_string($p['department']) ? trim($p['department']) : '';
        $row = $dep === '' ? null : schedDbRow('SELECT id, name FROM scheduling_departments WHERE code = ? OR name = ? ORDER BY code = ? DESC LIMIT 1', [$dep, $dep, $dep]);
        if ($row === null) {
            throw new SchedEventRejected('Department "' . mb_substr($dep, 0, 60) . '" is not in Class Scheduling.');
        }
        $set['department_id'] = (int) $row['id'];
        $done[] = 'department ' . $row['name'];
    }
    $subjects = null;
    if (array_key_exists('qualified_subjects', $p)) {
        $codes = $p['qualified_subjects'];
        if (!is_array($codes) || !array_is_list($codes) || array_filter($codes, static fn($c): bool => !is_string($c) || trim($c) === '')) {
            throw new SchedEventRejected('qualified_subjects must be a list of subject codes.');
        }
        $codes = array_values(array_unique(array_map('trim', $codes)));
        $subjects = [];
        if ($codes) {
            foreach (schedDbRows('SELECT id, code FROM scheduling_subjects WHERE code IN (' . implode(', ', array_fill(0, count($codes), '?')) . ')', $codes) as $s) {
                $subjects[(string) $s['code']] = (int) $s['id'];
            }
        }
        $unknown = array_diff($codes, array_keys($subjects));
        if ($unknown) {
            throw new SchedEventRejected('Unknown subject code' . (count($unknown) === 1 ? '' : 's') . ': ' . implode(', ', array_slice($unknown, 0, 5)) . '.');
        }
        $done[] = count($subjects) . ' qualified subject' . (count($subjects) === 1 ? '' : 's');
    }
    if ($done === []) {
        throw new SchedEventRejected('Nothing to update: send status, unit_limit, department or qualified_subjects.');
    }
    if ($set) {
        schedDbExec('UPDATE scheduling_faculty SET ' . implode(', ', array_map(static fn(string $c): string => $c . ' = ?', array_keys($set)))
            . ' WHERE id = ?', array_merge(array_values($set), [$f['id']]));
    }
    if ($subjects !== null) {
        $keep = array_values($subjects);
        schedDbExec('DELETE FROM scheduling_faculty_qualifications WHERE faculty_id = ?'
            . ($keep ? ' AND subject_id NOT IN (' . implode(', ', array_fill(0, count($keep), '?')) . ')' : ''), array_merge([$f['id']], $keep));
        foreach ($keep as $sid) {
            schedDbExec('INSERT IGNORE INTO scheduling_faculty_qualifications (faculty_id, subject_id) VALUES (?, ?)', [$f['id'], $sid]);
        }
    }
    $note = $f['name'] . ': ' . implode(', ', $done) . '.';
    $newStatus = $set['status'] ?? $f['status'];
    if ($newStatus !== 'active' && $f['status'] === 'active') {
        $rows = (int) (schedDbRow(
            "SELECT COUNT(*) AS n FROM scheduling_schedule_entries e
               JOIN scheduling_schedules sch ON sch.id = e.schedule_id
              WHERE e.faculty_id = ? AND e.schedule_id = ? AND sch.status = 'draft'",
            [$f['id'], schedDbScheduleId()]
        )['n'] ?? 0);
        if ($rows > 0) {
            schedNotifyRoles(['academic_officer'], 'system', $f['name'] . ' is now ' . str_replace('_', ' ', $newStatus),
                'Faculty Management changed the status. ' . $rows . ' class' . ($rows === 1 ? '' : 'es') . ' of the draft '
                . ($rows === 1 ? 'is' : 'are') . ' flagged in the Conflict Checker.', schedModuleUrl('pages/conflict-checker.php'));
        }
    }
    return $note . schedFmRecheck();
}

/** duty.updated: every non-teaching duty of the teacher in that term (replaces the earlier list). */
function schedFmDutyUpdated(array $p, string $sentAt): string
{
    $f = schedFmFaculty($p);
    $termId = schedFmId($p, 'term_id');
    if (schedDbRow('SELECT id FROM scheduling_academic_terms WHERE id = ?', [$termId]) === null) {
        throw new SchedEventRejected('Term ' . $termId . ' is not in Class Scheduling.');
    }
    $list = $p['duties'] ?? null;
    if (!is_array($list) || !array_is_list($list)) {
        throw new SchedEventRejected('duties must be a list (an empty list removes every duty).');
    }
    $rows = [];
    foreach ($list as $i => $d) {
        $where = 'duty ' . ($i + 1);
        if (!is_array($d)) {
            throw new SchedEventRejected($where . ' is not an object.');
        }
        $day = $d['day'] ?? null;
        if (!is_int($day) || $day < 1 || $day > 7) {
            throw new SchedEventRejected($where . ': day must be 1 (Monday) to 7 (Sunday).');
        }
        $start = schedFmTime($d, 'start', $where);
        $end = schedFmTime($d, 'end', $where);
        if ($end <= $start) {
            throw new SchedEventRejected($where . ': end must be after start.');
        }
        $type = is_string($d['type'] ?? null) ? trim($d['type']) : '';
        if ($type === '' || mb_strlen($type) > 60) {
            throw new SchedEventRejected($where . ': type is missing or longer than 60 characters.');
        }
        $rows[] = ['faculty_id' => $f['id'], 'term_id' => $termId, 'day_of_week' => $day, 'start_time' => $start . ':00', 'end_time' => $end . ':00',
                   'duty_type' => $type, 'fms_ref' => isset($d['duty_id']) ? schedFmRef($d, 'duty_id') : null, 'received_at' => $sentAt];
    }
    schedDbExec('DELETE FROM scheduling_faculty_duties WHERE faculty_id = ? AND term_id = ?', [$f['id'], $termId]);
    foreach ($rows as $r) {
        schedDbInsert('scheduling_faculty_duties', $r);
    }
    return $f['name'] . ': ' . count($rows) . ' ' . (count($rows) === 1 ? 'duty' : 'duties') . ' for term ' . $termId . '.'
        . schedFmRecheck($termId);
}
