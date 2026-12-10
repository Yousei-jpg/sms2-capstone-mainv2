<?php
/**
 * SMS 2 - Class Schedule - saving forms, slice 2 (Group 2): P11 Section Assignment Tool,
 * P12 Teacher Schedule Mapping and P15 Conflict Checker. See includes/actions.php for how
 * a handler runs (one transaction, SchedInputError = refused, nothing saved).
 *
 * Every change of a row:
 *   1. locks the working version (schedCheckDataDb(true)), so two saves run one after the other;
 *   2. runs the live check of includes/conflict-check.php and refuses a hard conflict, as the
 *      Edit Assignment modal does (a soft warning needs a reason from Staff);
 *   3. writes the row (scheduling_schedule_entries + one meeting per day of the block),
 *      adds 1 to the version's data_revision;
 *   4. runs the full conflict check and updates scheduling_conflicts (schedSyncConflicts()).
 * The Edit Assignment modal asks the server for the same check while the user picks
 * (live-check.php → schedLiveRowCheck()): steps 1 and 2 without the locks, nothing written.
 */
declare(strict_types=1);

// ================================================================ shared

/**
 * Locks the working version (the open term's newest) and returns its id and status. Every
 * handler of the schedule takes this lock first (then the section's), so two saves cannot
 * deadlock and run one after the other. $lock = false only reads it (the live check).
 */
function schedLockVersion(bool $lock = true): array
{
    schedNeedTerm();
    $id = schedDbScheduleId();
    $v = $id ? schedDbRow('SELECT id, status, version_no FROM scheduling_schedules WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]) : null;
    if ($v === null) {
        throw new SchedInputError('The open term has no schedule version yet.');
    }
    return ['id' => (int) $v['id'], 'status' => (string) $v['status'], 'version' => (int) $v['version_no']];
}

/** The id of the working version, which must still be a draft (locked by schedLockVersion()). */
function schedNeedDraftVersion(bool $lock = true): int
{
    $v = schedLockVersion($lock);
    $id = $v['id'];
    if ($v['status'] !== 'draft') {
        throw new SchedInputError('The schedule is published, so it cannot be changed here.');
    }
    return $id;
}

/** A section of the open term with the state of its submission, locked for the change ($lock = false: only read). */
function schedSectionLocked(string $code, bool $lock = true): array
{
    $s = schedDbRow(
        'SELECT sec.id, sec.code, sec.assigned_staff_id, sec.expected_students,
                sub.id AS submission_id, sub.status, sub.submitted_at
           FROM scheduling_sections sec
           LEFT JOIN scheduling_section_submissions sub ON sub.section_id = sec.id AND sub.schedule_id = ?
          WHERE sec.term_id = ? AND sec.code = ?' . ($lock ? ' FOR UPDATE' : ''),
        [schedDbScheduleId(), schedDbTermId(), $code]
    );
    if ($s === null) {
        throw new SchedInputError('Section ' . ($code === '' ? '(none)' : $code) . ' is not in the open term.');
    }
    $s['state'] = match ($s['status']) { null => 'not_started', 'in_progress' => 'draft', default => (string) $s['status'] };
    return $s;
}

/** Staff change their own sections while Draft or Returned; the Academic Officer any section not approved. */
function schedMayChangeSection(array $sec): void
{
    if (schedActorIsStaff()) {
        if ((int) $sec['assigned_staff_id'] !== schedUserId()) {
            throw new SchedInputError($sec['code'] . ' is assigned to another Staff member.');
        }
        if (!in_array($sec['state'], ['not_started', 'draft', 'returned'], true)) {
            throw new SchedInputError($sec['code'] . ' is ' . schedSectionStateWord($sec['state'])
                . ': it is read-only for you until the Academic Officer approves it or returns it.');
        }
        return;
    }
    if ($sec['state'] === 'approved') {
        throw new SchedInputError($sec['code'] . ' is approved: approved sections are final.');
    }
}

function schedSectionStateWord(string $state): string
{
    return ['not_started' => 'not started', 'draft' => 'a draft', 'submitted' => 'submitted', 'returned' => 'returned', 'approved' => 'approved'][$state] ?? $state;
}

/** "Engr. Ramon Dela Cruz is on leave" / "… is inactive" (a teacher of the check data who cannot be assigned). */
function schedTeacherAwayText(array $t): string
{
    return $t['name'] . ' is ' . (($t['status'] ?? '') === 'on_leave' ? 'on leave' : 'inactive');
}

/** One subject of a section (its first component), with what the check needs. */
function schedSectionSubjectOf(array $sec, string $subject): array
{
    $ss = schedDbRow(
        "SELECT ss.id, s.code AS subject, s.kind, s.lecture_units + 3 * s.lab_units AS hours,
                CASE ss.component WHEN 'lecture' THEN s.lecture_units ELSE s.lab_units END AS units,
                COALESCE(st.name, rt.name) AS room_type
           FROM scheduling_section_subjects ss
           JOIN scheduling_subjects s ON s.id = ss.subject_id
           LEFT JOIN scheduling_room_types st ON st.id = s.room_type_id
           LEFT JOIN scheduling_room_types rt ON rt.id = ss.required_room_type_id
          WHERE ss.section_id = ? AND s.code = ?
          ORDER BY ss.id
          LIMIT 1",
        [(int) $sec['id'], $subject]
    );
    if ($ss === null) {
        throw new SchedInputError(($subject === '' ? 'That subject' : $subject) . ' is not a subject of ' . $sec['code'] . '.');
    }
    return ['id' => (int) $ss['id'], 'subject' => (string) $ss['subject'], 'kind' => (string) $ss['kind'], 'hours' => (float) $ss['hours'],
            'units' => (float) $ss['units'], 'room_type' => (string) ($ss['room_type'] ?? ''),
            'section' => (string) $sec['code'], 'students' => (int) $sec['expected_students']];
}

/** The row of a section-subject in the working version, or null (locked unless $lock = false). */
function schedEntryOf(int $sectionSubjectId, bool $lock = true): ?array
{
    return schedDbRow(
        'SELECT id, faculty_id, room_id, is_locked FROM scheduling_schedule_entries WHERE schedule_id = ? AND section_subject_id = ?' . ($lock ? ' FOR UPDATE' : ''),
        [schedDbScheduleId(), $sectionSubjectId]
    );
}

/**
 * The candidate row for the check, after the fields are checked the way the Edit modal lists
 * them: a teacher qualified for the subject, an active block giving the subject's hours
 * (PE / NSTP blocks for PE), a room of the subject's type (or the room the row has now).
 */
function schedCandidateOf(array $data, array $ss, ?int $teacherId, string $block, string $room, ?array $current): array
{
    $t = $teacherId !== null ? ($data['teachers'][$teacherId] ?? null) : null;
    if ($t === null) {
        throw new SchedInputError('Choose a teacher from the list.');
    }
    if (!$t['active']) {
        throw new SchedInputError(schedTeacherAwayText($t) . ': choose another teacher.');
    }
    if (!in_array($ss['subject'], $t['subjects'], true)) {
        throw new SchedInputError($t['name'] . ' is not qualified for ' . $ss['subject'] . '.');
    }
    $b = $data['blocks'][$block] ?? null;
    if ($b === null || !$b['is_active']) {
        throw new SchedInputError('Choose an active time block.');
    }
    if (!schedBlockFits($b, $ss)) {
        throw new SchedInputError('Block ' . $b['label'] . ' does not fit ' . $ss['subject'] . ' (' . schedUnitsText($ss['hours']) . ' h a week'
            . ($ss['kind'] === 'PE' ? ', PE / NSTP blocks only' : '') . ').');
    }
    $r = $data['rooms'][$room] ?? null;
    if ($r === null) {
        throw new SchedInputError('Choose a room from the list.');
    }
    if ($r['room_type'] !== $ss['room_type'] && $room !== ($current['room'] ?? null)) {
        throw new SchedInputError($ss['subject'] . ' needs a ' . $ss['room_type'] . ' room; ' . $r['code'] . ' is a ' . $r['room_type'] . ' room.');
    }
    return ['section' => $ss['section'], 'subject' => $ss['subject'], 'units' => $ss['units'], 'students' => $ss['students'],
            'teacher_id' => $t['id'], 'room' => $r['code'], 'block' => $b['label']];
}

/** Creates or changes a row: teacher, room, and one meeting per day of the block. Returns the row id. */
function schedWriteRow(array $data, int $sectionSubjectId, int $sectionId, ?int $entryId, array $cand, string $source = 'manual'): int
{
    $roomId = $data['rooms'][$cand['room']]['id'];
    $block = $data['blocks'][$cand['block']];
    if ($entryId === null) {
        $entryId = schedDbInsert('scheduling_schedule_entries', [
            'schedule_id' => schedDbScheduleId(), 'section_subject_id' => $sectionSubjectId, 'faculty_id' => $cand['teacher_id'],
            'room_id' => $roomId, 'source' => $source, 'encoded_by' => schedUserId(),
        ]);
    } else {
        schedDbExec('UPDATE scheduling_schedule_entries SET faculty_id = ?, room_id = ? WHERE id = ?', [$cand['teacher_id'], $roomId, $entryId]);
        schedDbExec('DELETE FROM scheduling_schedule_entry_meetings WHERE entry_id = ?', [$entryId]);
    }
    foreach ($block['days'] as $day) {
        schedDbInsert('scheduling_schedule_entry_meetings', ['entry_id' => $entryId, 'time_block_id' => $block['id'], 'day_of_week' => $day]);
    }
    // A section's first row starts its draft.
    schedDbExec(
        "INSERT INTO scheduling_section_submissions (schedule_id, section_id, status) VALUES (?, ?, 'in_progress')
         ON DUPLICATE KEY UPDATE id = id",
        [schedDbScheduleId(), $sectionId]
    );
    return $entryId;
}

/** The conflicts a row carries are history once the row changes (the check finds the new ones). */
function schedClearRowConflicts(int $entryId, string $note): void
{
    schedDbExec(
        "UPDATE scheduling_conflicts SET status = 'resolved', resolved_by = ?, resolved_at = ?, resolution_note = ?
          WHERE entry_id = ? AND status IN ('open', 'accepted') AND special_class_id IS NULL",
        [schedUserId(), schedStamp(), $note, $entryId]
    );
}

/** The key of tools/check-sample-data.php and schedFindConflicts() for a stored conflict. */
function schedConflictKey(string $type, int $entryId, ?int $otherId, ?int $teacherId, string $section): string
{
    return match (true) {
        in_array($type, SCHED_PAIR_CONFLICTS, true) && $otherId !== null => $type . '|' . min($entryId, $otherId) . '-' . max($entryId, $otherId),
        $type === 'load_limit' => 'load_limit|t' . (int) $teacherId,
        $type === 'long_section_gap' => 'long_section_gap|' . $section,
        default => $type . '|' . $entryId,
    };
}

/**
 * Brings scheduling_conflicts in line with the full check of the working version: a conflict
 * still found stays (an accepted warning stays accepted; an open one gets the new detail);
 * one no longer found is resolved; a new one is added as open. Conflicts with special classes
 * are left alone. Returns new, cleared, and the open hard and soft counts.
 */
function schedSyncConflicts(array $data): array
{
    $found = schedFindConflicts($data);
    $severity = array_map(static fn(array $t): string => $t[1], schedDbConflictTypes());
    $roomId = static fn(?string $code): ?int => $code !== null ? ($data['rooms'][$code]['id'] ?? null) : null;
    $kept = [];
    $accepted = [];
    $cleared = 0;
    foreach (schedDbRows(
        "SELECT c.id, c.conflict_type_code AS type, c.entry_id, c.other_entry_id, c.status, c.detail, c.room_id,
                e.faculty_id, sec.code AS section
           FROM scheduling_conflicts c
           JOIN scheduling_schedule_entries e ON e.id = c.entry_id
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
          WHERE e.schedule_id = ? AND c.status IN ('open', 'accepted') AND c.special_class_id IS NULL
          ORDER BY c.id",
        [schedDbScheduleId()]
    ) as $c) {
        $key = schedConflictKey((string) $c['type'], (int) $c['entry_id'], $c['other_entry_id'] === null ? null : (int) $c['other_entry_id'],
                                $c['faculty_id'] === null ? null : (int) $c['faculty_id'], (string) $c['section']);
        if (isset($found[$key]) && !isset($kept[$key])) {
            $kept[$key] = true;
            if ($c['status'] === 'accepted') {
                $accepted[$key] = true;
            } else {
                $f = $found[$key];
                $room = $roomId($f['room']);
                if ((string) $c['detail'] !== $f['detail'] || ($c['room_id'] === null ? null : (int) $c['room_id']) !== $room) {
                    schedDbExec('UPDATE scheduling_conflicts SET detail = ?, room_id = ? WHERE id = ?', [$f['detail'], $room, (int) $c['id']]);
                }
            }
            continue;
        }
        schedDbExec(
            "UPDATE scheduling_conflicts SET status = 'resolved', resolved_by = ?, resolved_at = ?, resolution_note = ? WHERE id = ?",
            [schedUserId(), schedStamp(), 'No longer found by the conflict check.', (int) $c['id']]
        );
        $cleared++;
    }
    $new = 0;
    $open = ['hard' => 0, 'soft' => 0];
    foreach ($found as $key => $f) {
        if (!isset($accepted[$key])) {
            $open[$severity[$f['type']] ?? 'hard']++;
        }
        if (isset($kept[$key])) {
            continue;
        }
        schedDbInsert('scheduling_conflicts', [
            'conflict_type_code' => $f['type'], 'entry_id' => $f['entry_id'], 'other_entry_id' => $f['other_entry_id'],
            'room_id' => $roomId($f['room']), 'detail' => mb_substr($f['detail'], 0, 500), 'status' => 'open', 'detected_at' => schedStamp(),
        ]);
        $new++;
    }
    return ['new' => $new, 'cleared' => $cleared] + $open;
}

/** Staff's reason for the 'prefer not' warning of a row (kept with the open warning). */
function schedSetStaffReason(int $entryId, string $reason): void
{
    schedDbExec(
        "UPDATE scheduling_conflicts SET staff_reason = ?
          WHERE entry_id = ? AND conflict_type_code = 'outside_preferred_hours' AND status = 'open'",
        [$reason, $entryId]
    );
}

/** Open hard conflicts carried by the rows of a section (what its Hard count shows). */
function schedSectionHardCount(int $sectionId): int
{
    return (int) (schedDbRow(
        "SELECT COUNT(*) AS n FROM scheduling_conflicts c
           JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
           JOIN scheduling_schedule_entries e ON e.id = c.entry_id
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
          WHERE e.schedule_id = ? AND ss.section_id = ? AND c.status = 'open' AND t.severity = 'hard'",
        [schedDbScheduleId(), $sectionId]
    )['n'] ?? 0);
}

/** Subjects of a section without a full row (teacher, room and a time block). */
function schedSectionMissing(int $sectionId): array
{
    return array_column(schedDbRows(
        'SELECT DISTINCT s.code
           FROM scheduling_section_subjects ss
           JOIN scheduling_subjects s ON s.id = ss.subject_id
           LEFT JOIN scheduling_schedule_entries e ON e.section_subject_id = ss.id AND e.schedule_id = ?
          WHERE ss.section_id = ?
            AND (e.id IS NULL OR e.faculty_id IS NULL OR e.room_id IS NULL
                 OR NOT EXISTS (SELECT 1 FROM scheduling_schedule_entry_meetings m WHERE m.entry_id = e.id))
          ORDER BY s.code',
        [schedDbScheduleId(), $sectionId]
    ), 'code');
}

/** Tells the Staff member who encodes a section that someone else changed it. */
function schedNotifyEncoder(array $sec, string $title, string $message): void
{
    $staff = $sec['assigned_staff_id'] === null ? null : (int) $sec['assigned_staff_id'];
    if ($staff !== null && $staff !== schedUserId()) {
        schedNotifyUsers([$staff], 'system', $title, $message,
            schedModuleUrl('pages/section-assignment-tool.php?section=' . rawurlencode((string) $sec['code'])));
    }
}

/** "MB-301, MWF 7:30 – 8:30 AM" */
function schedCandidateWhere(array $data, array $cand): string
{
    $b = $data['blocks'][$cand['block']];
    return $cand['room'] . ', ' . schedDaysShort($b['days']) . ' ' . schedTimeRange($b['start_time'], $b['end_time']);
}

/** A first sentence ending with a full stop. */
function schedSentence(string $text): string
{
    return rtrim($text, '.') . '.';
}

// ================================================================ P11 Section Assignment Tool

/**
 * The posted row checked the way the Edit Assignment modal lists it: the version is a draft,
 * the user may change the section, the row is not locked, the fields are from the lists.
 * $lock: the save locks what it reads; the live check (schedLiveRowCheck()) only reads.
 * Returns [check data, section, section subject, the row now or null, the candidate row].
 */
function schedRowCandidate(array $in, bool $lock): array
{
    schedNeedDraftVersion($lock);
    $data = schedCheckDataDb($lock);
    $sec = schedSectionLocked(schedIn($in, 'section'), $lock);
    schedMayChangeSection($sec);
    $ss = schedSectionSubjectOf($sec, schedIn($in, 'subject'));
    $entry = schedEntryOf($ss['id'], $lock);
    $current = $entry !== null ? ($data['rows'][(int) $entry['id']] ?? null) : null;
    if ($entry !== null && (int) $entry['is_locked'] === 1) {
        throw new SchedInputError($sec['code'] . ' ' . $ss['subject'] . ' is locked by the Academic Officer: it cannot be changed until it is unlocked.');
    }
    $cand = schedCandidateOf($data, $ss, schedInInt($in, 'teacher_id'), schedIn($in, 'block'), schedIn($in, 'room'), $current);
    return [$data, $sec, $ss, $current, $cand];
}

/**
 * P11 live check asked of the server (API phase, slice 3: live-check.php): the lines of
 * schedCheckCandidate() for the row the Edit Assignment modal shows, on the schedule as
 * saved now, so a row another user saved after the page opened is seen. Nothing is locked
 * or written: Save row locks the version and checks again. A row that cannot be saved at
 * all (another Staff member's section, a locked row, a published schedule, a teacher no
 * longer in the list, …) throws SchedInputError with the same message as Save row.
 */
function schedLiveRowCheck(array $in): array
{
    [$data, , , $current, $cand] = schedRowCandidate($in, false);
    return schedCheckCandidate($data, $cand, $current['id'] ?? null, $current['teacher_id'] ?? null);
}

/** P11 Save row (Edit / Add Assignment): Staff on their own Draft or Returned section, the Academic Officer on any section not approved. */
function schedActSaveRow(array $in): array
{
    [$data, $sec, $ss, $current, $cand] = schedRowCandidate($in, true);
    $worst = schedCheckWorst(schedCheckCandidate($data, $cand, $current['id'] ?? null, $current['teacher_id'] ?? null));
    if ($worst['status'] === 'hard') {
        throw new SchedInputError('Not saved: ' . schedSentence($worst['message']));
    }
    $reason = schedIn($in, 'reason');
    if ($worst['status'] === 'soft' && $reason === '') {
        throw new SchedInputError('Give a reason for the soft warning (' . schedSentence($worst['message']) . ')');
    }
    if (mb_strlen($reason) > 300) {
        throw new SchedInputError('The reason can be at most 300 characters.');
    }
    $same = $current !== null && $current['teacher_id'] === $cand['teacher_id'] && $current['room'] === $cand['room'] && $current['block'] === $cand['block'];
    $entryId = $current['id'] ?? null;
    if (!$same) {
        $entryId = schedWriteRow($data, $ss['id'], (int) $sec['id'], $entryId, $cand);
        if ($current !== null) {
            schedClearRowConflicts($entryId, 'The row was changed.');
        }
        schedBumpRevision();
    }
    schedSyncConflicts(schedCheckDataDb());
    if ($worst['status'] === 'soft') {
        schedSetStaffReason($entryId, $reason);
    }
    $what = $sec['code'] . ' ' . $ss['subject'];
    $where = $data['teachers'][$cand['teacher_id']]['name'] . ', ' . schedCandidateWhere($data, $cand);
    if (!schedActorIsStaff() && !$same) {
        schedNotifyEncoder($sec, $what . ' was changed', 'The Academic Officer changed ' . $what . ': ' . $where . '.');
    }
    return ['message' => $what . ' saved: ' . $where . ($worst['status'] === 'soft' ? ' (soft warning, with your reason)' : '') . '.',
            'log' => $current === null ? 'create' : 'update'];
}

/** P11 Lock / Unlock a row (Academic Officer): a locked row is kept by Staff and Auto-Assign. */
function schedActToggleLock(array $in): string
{
    schedNeedDraftVersion();
    $id = schedInInt($in, 'entry_id') ?? 0;
    $row = schedDbRow(
        'SELECT e.id, e.is_locked, sec.code AS section, s.code AS subject
           FROM scheduling_schedule_entries e
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
           JOIN scheduling_subjects s ON s.id = ss.subject_id
          WHERE e.id = ? AND e.schedule_id = ?
            FOR UPDATE',
        [$id, schedDbScheduleId()]
    );
    if ($row === null) {
        throw new SchedInputError('That row is not in the working schedule.');
    }
    schedMayChangeSection(schedSectionLocked((string) $row['section']));
    $lock = schedIn($in, 'lock') === '1';
    if ((int) $row['is_locked'] === (int) $lock) {
        throw new SchedInputError($row['section'] . ' ' . $row['subject'] . ' is already ' . ($lock ? 'locked' : 'unlocked') . '.');
    }
    schedDbExec('UPDATE scheduling_schedule_entries SET is_locked = ?, locked_by = ? WHERE id = ?', [(int) $lock, $lock ? schedUserId() : null, $id]);
    schedBumpRevision();
    return $row['section'] . ' ' . $row['subject'] . ($lock ? ' is locked: Staff and Auto-Assign cannot change it.' : ' is unlocked.');
}

/** P11 Submit for Review (Staff): every subject has a row, no hard conflict, a reason for every soft warning. */
function schedActSubmitSection(array $in): array
{
    schedNeedDraftVersion();
    $data = schedCheckDataDb(true);
    $sec = schedSectionLocked(schedIn($in, 'section'));
    schedMayChangeSection($sec);
    if ($sec['state'] === 'not_started') {
        throw new SchedInputError($sec['code'] . ' has no rows yet.');
    }
    $missing = schedSectionMissing((int) $sec['id']);
    if ($missing) {
        throw new SchedInputError('Every subject needs a teacher, room and time first: ' . implode(', ', $missing) . '.');
    }
    schedSyncConflicts($data);
    $hard = schedSectionHardCount((int) $sec['id']);
    if ($hard > 0) {
        throw new SchedInputError($sec['code'] . ' has ' . $hard . ' hard conflict' . ($hard === 1 ? '' : 's') . ': fix ' . ($hard === 1 ? 'it' : 'them') . ' first.');
    }
    $reasons = schedInList($in, 'reason');
    foreach (schedDbRows(
        "SELECT c.id, s.code AS subject
           FROM scheduling_conflicts c
           JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
           JOIN scheduling_schedule_entries e ON e.id = c.entry_id
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_subjects s ON s.id = ss.subject_id
          WHERE e.schedule_id = ? AND ss.section_id = ? AND c.status = 'open' AND t.severity = 'soft'
            AND (c.staff_reason IS NULL OR c.staff_reason = '')
          ORDER BY c.id",
        [schedDbScheduleId(), (int) $sec['id']]
    ) as $c) {
        $reason = $reasons[(string) $c['subject']] ?? '';
        if ($reason === '') {
            throw new SchedInputError('Give a reason for the soft warning on ' . $c['subject'] . '.');
        }
        if (mb_strlen($reason) > 300) {
            throw new SchedInputError('The reason for ' . $c['subject'] . ' can be at most 300 characters.');
        }
        schedDbExec('UPDATE scheduling_conflicts SET staff_reason = ? WHERE id = ?', [$reason, (int) $c['id']]);
    }
    schedDbExec(
        "UPDATE scheduling_section_submissions SET status = 'submitted', submitted_by = ?, submitted_at = ? WHERE id = ?",
        [schedUserId(), schedStamp(), (int) $sec['submission_id']]
    );
    $who = (string) ($_SESSION['user_name'] ?? 'Staff');
    schedNotifyRoles(['academic_officer'], 'submission', $sec['code'] . ' submitted for review',
        $who . ' submitted ' . $sec['code'] . ' for review.', schedModuleUrl('pages/approval-queue.php'));
    return ['message' => $sec['code'] . ' is submitted for review. It is read-only for you until the Academic Officer approves it or returns it.'];
}

/** The submitted section an Academic Officer reviews. */
function schedSectionToReview(array $in): array
{
    schedNeedDraftVersion();
    $sec = schedSectionLocked(schedIn($in, 'section'));
    if ($sec['state'] !== 'submitted') {
        throw new SchedInputError($sec['code'] . ' is ' . schedSectionStateWord($sec['state']) . ', not submitted.');
    }
    return $sec;
}

/** One row of scheduling_section_reviews (the review history). */
function schedRecordReview(array $sec, string $decision, ?string $reason, ?string $comment): string
{
    $now = schedStamp();
    $sent = (string) $sec['submitted_at'];
    schedDbInsert('scheduling_section_reviews', [
        'submission_id' => (int) $sec['submission_id'], 'decision' => $decision, 'return_reason' => $reason, 'review_comment' => $comment,
        'submitted_at' => $sent, 'reviewed_by' => schedUserId(), 'reviewed_at' => max($now, $sent),
    ]);
    return max($now, $sent);
}

/** P11 / P18 Return to Staff (Academic Officer): the main reason and a comment of 10 to 500 characters (email = 1: also by email). */
function schedActReturnSection(array $in): array
{
    $sec = schedSectionToReview($in);
    $comment = schedIn($in, 'comment');
    $reason = schedIn($in, 'return_reason');
    if (!isset(SCHED_RETURN_REASONS[$reason])) {
        throw new SchedInputError('Choose the main reason for returning.');
    }
    if (mb_strlen($comment) < 10 || mb_strlen($comment) > 500) {
        throw new SchedInputError('The comment to Staff needs 10 to 500 characters.');
    }
    $at = schedRecordReview($sec, 'returned', $reason, $comment);
    schedDbExec(
        "UPDATE scheduling_section_submissions
            SET status = 'returned', reviewed_by = ?, reviewed_at = ?, review_comment = ?, return_reason = ?
          WHERE id = ?",
        [schedUserId(), $at, $comment, $reason, (int) $sec['submission_id']]
    );
    schedNotifyUsers([(int) $sec['assigned_staff_id']], 'return', $sec['code'] . ' was returned', $comment,
        schedModuleUrl('pages/section-assignment-tool.php?section=' . rawurlencode((string) $sec['code'])), schedIn($in, 'email') === '1');
    return ['message' => $sec['code'] . ' is returned to Staff with your comment.'];
}

/** P11 Approve Section (Academic Officer): submitted, every subject filled, no hard conflict. */
function schedActApproveSection(array $in): array
{
    $sec = schedSectionToReview($in);
    $missing = schedSectionMissing((int) $sec['id']);
    if ($missing) {
        throw new SchedInputError($sec['code'] . ' cannot be approved: ' . implode(', ', $missing) . ' ' . (count($missing) === 1 ? 'has' : 'have') . ' no full row.');
    }
    schedSyncConflicts(schedCheckDataDb(true));
    $hard = schedSectionHardCount((int) $sec['id']);
    if ($hard > 0) {
        throw new SchedInputError($sec['code'] . ' cannot be approved: it has ' . $hard . ' hard conflict' . ($hard === 1 ? '' : 's') . '.');
    }
    $at = schedRecordReview($sec, 'approved', null, null);
    schedDbExec(
        "UPDATE scheduling_section_submissions SET status = 'approved', reviewed_by = ?, reviewed_at = ? WHERE id = ?",
        [schedUserId(), $at, (int) $sec['submission_id']]
    );
    schedNotifyUsers([(int) $sec['assigned_staff_id']], 'approval', $sec['code'] . ' was approved',
        $sec['code'] . ' is approved by the Academic Officer.',
        schedModuleUrl('pages/section-assignment-tool.php?section=' . rawurlencode((string) $sec['code'])));
    return ['message' => $sec['code'] . ' is approved.'];
}

/** Queues an Auto-Assign job (the OR-Tools solver service picks it up and writes its proposal). */
function schedQueueAutoAssign(array $sectionIds, array $settings): int
{
    $running = schedDbRow(
        "SELECT id FROM scheduling_solver_jobs WHERE job_type = 'auto_assign' AND schedule_id = ? AND status IN ('queued', 'running') LIMIT 1",
        [schedDbScheduleId()]
    );
    if ($running !== null) {
        throw new SchedInputError('Auto-Assign job #' . $running['id'] . ' has not finished yet. Start another one when it is done.');
    }
    $revision = (int) (schedDbRow('SELECT data_revision FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()])['data_revision'] ?? 0);
    $job = schedDbInsert('scheduling_solver_jobs', [
        'job_type' => 'auto_assign', 'schedule_id' => schedDbScheduleId(), 'status' => 'queued', 'input_revision' => $revision,
        'settings_json' => json_encode($settings), 'requested_by' => schedUserId(), 'created_at' => schedStamp(),
    ]);
    foreach (array_unique($sectionIds) as $sid) {
        schedDbInsert('scheduling_solver_job_sections', ['job_id' => $job, 'section_id' => $sid]);
    }
    return $job;
}

/** P11 Auto-Assign (Hybrid) for the ticked sections (Academic Officer). */
function schedActStartAutoAssign(array $in): array
{
    schedNeedDraftVersion();
    $codes = array_values(array_unique(array_filter(schedInList($in, 'sections'), static fn(string $c): bool => $c !== '')));
    if (!$codes) {
        throw new SchedInputError('Tick the sections Auto-Assign should fill.');
    }
    $ids = [];
    foreach ($codes as $code) {
        $sec = schedSectionLocked($code);
        if ($sec['state'] === 'approved') {
            throw new SchedInputError($code . ' is approved: Auto-Assign does not change approved sections.');
        }
        $ids[] = (int) $sec['id'];
    }
    $job = schedQueueAutoAssign($ids, ['scope' => 'sections']);
    $n = count($ids);
    return ['message' => 'Auto-Assign job #' . $job . ' is queued for ' . $n . ' section' . ($n === 1 ? '' : 's') . '. The proposal shows here when the solver has finished.',
            'log' => 'create'];
}

/** P11 Accept selected rows of the Auto-Assign proposal: each is checked again before it is written. */
function schedActAcceptProposal(array $in): array
{
    schedNeedDraftVersion();
    $proposal = schedDbAutoAssignProposal();
    if ($proposal === null || (schedInInt($in, 'job_id') ?? 0) !== $proposal['job_id']) {
        throw new SchedInputError('This proposal is no longer the latest one. Reload the page.');
    }
    $picked = array_values(array_unique(array_map('intval', array_filter(schedInList($in, 'accept'), static fn(string $v): bool => ctype_digit($v)))));
    $written = 0;
    $skipped = [];
    foreach ($picked as $n) {
        $p = $proposal['rows'][$n] ?? null;
        if ($p === null || $p[5] === 'locked') {
            continue;
        }
        [$code, $subject, $teacherId, $room, $block] = $p;
        $what = $code . ' ' . $subject;
        $data = schedCheckDataDb(true);
        try {
            $sec = schedSectionLocked($code);
            schedMayChangeSection($sec);
            $ss = schedSectionSubjectOf($sec, $subject);
            $entry = schedEntryOf($ss['id']);
            if ($entry !== null && (int) $entry['is_locked'] === 1) {
                throw new SchedInputError('the row is locked');
            }
            $current = $entry !== null ? ($data['rows'][(int) $entry['id']] ?? null) : null;
            $cand = schedCandidateOf($data, $ss, $teacherId, $block, $room, $current);
            $worst = schedCheckWorst(schedCheckCandidate($data, $cand, $current['id'] ?? null, $current['teacher_id'] ?? null));
            if ($worst['status'] === 'hard') {
                throw new SchedInputError($worst['message']);
            }
        } catch (SchedInputError $e) {
            $skipped[] = $what . ' (' . rtrim($e->getMessage(), '.') . ')';
            continue;
        }
        $id = schedWriteRow($data, $ss['id'], (int) $sec['id'], $current['id'] ?? null, $cand, 'auto_assign');
        if ($current !== null) {
            schedClearRowConflicts($id, 'The row was changed.');
        }
        $written++;
    }
    if ($written === 0 && !$skipped) {
        throw new SchedInputError('Tick the proposal rows to accept.');
    }
    if ($written > 0) {
        schedBumpRevision();
        schedSyncConflicts(schedCheckDataDb());
    }
    $msg = $written . ' proposal row' . ($written === 1 ? '' : 's') . ' written';
    if ($skipped) {
        $msg .= '; ' . count($skipped) . ' skipped because the check now fails: ' . implode('; ', array_slice($skipped, 0, 3)) . (count($skipped) > 3 ? '; …' : '');
    }
    return ['message' => $msg . '.', 'log' => 'create'];
}

// ================================================================ P12 Teacher Schedule Mapping

/**
 * P12 Assign (Academic Officer): gives an unassigned subject of a section to the selected teacher.
 * A row that already has a room and a time keeps them; otherwise the first time block and room
 * that pass the live check are picked (one without a warning if there is one).
 */
function schedActAssignTeacher(array $in): array
{
    schedNeedDraftVersion();
    $data = schedCheckDataDb(true);
    $sec = schedSectionLocked(schedIn($in, 'section'));
    schedMayChangeSection($sec);
    $ss = schedSectionSubjectOf($sec, schedIn($in, 'subject'));
    $entry = schedEntryOf($ss['id']);
    $current = $entry !== null ? ($data['rows'][(int) $entry['id']] ?? null) : null;
    if ($entry !== null && (int) $entry['is_locked'] === 1) {
        throw new SchedInputError($sec['code'] . ' ' . $ss['subject'] . ' is locked.');
    }
    if ($current !== null && $current['teacher_id'] !== null) {
        throw new SchedInputError($sec['code'] . ' ' . $ss['subject'] . ' already has a teacher.');
    }
    $teacherId = schedInInt($in, 'teacher_id');
    $tries = [];
    if ($current !== null && $current['room'] !== '' && $current['block'] !== '') {
        $tries[] = [$current['block'], $current['room']];
    } else {
        $rooms = array_filter($data['rooms'], static fn(array $r): bool => schedRoomFits($r, $ss));
        usort($rooms, static fn(array $a, array $b): int => [$a['capacity'], $a['code']] <=> [$b['capacity'], $b['code']]);
        foreach ($data['blocks'] as $b) {
            if ($b['is_active'] && schedBlockFits($b, $ss)) {
                foreach ($rooms as $r) {
                    $tries[] = [$b['label'], $r['code']];
                }
            }
        }
    }
    $best = null;
    $firstHard = null;
    foreach ($tries as [$block, $room]) {
        $cand = schedCandidateOf($data, $ss, $teacherId, $block, $room, $current);
        $lines = schedCheckCandidate($data, $cand, $current['id'] ?? null, null);
        $load = array_values(array_filter($lines, static fn(array $l): bool => $l[0] === 'Teacher load' && $l[1] === 'hard'));
        if ($load) {
            // The load does not depend on the time or the room: no other try can pass.
            throw new SchedInputError($data['teachers'][$cand['teacher_id']]['name'] . ' cannot take ' . $sec['code'] . ' ' . $ss['subject']
                . ': ' . schedSentence($load[0][2]));
        }
        $worst = schedCheckWorst($lines);
        if ($worst['status'] === 'ok') {
            $best = $cand;
            break;
        }
        if ($worst['status'] === 'soft') {
            $best ??= $cand;
        } else {
            $firstHard ??= $worst['message'];
        }
    }
    if ($best === null) {
        $name = $teacherId !== null ? ($data['teachers'][$teacherId]['name'] ?? 'the teacher') : 'the teacher';
        $kept = count($tries) === 1 && $current !== null && $current['block'] !== '';
        throw new SchedInputError(($kept
                ? $name . ' cannot take ' . $sec['code'] . ' ' . $ss['subject'] . ' at its time and room (' . schedCandidateWhere($data, $cand) . ')'
                : 'No time and room work for ' . $sec['code'] . ' ' . $ss['subject'] . ' with ' . $name)
            . ($firstHard !== null ? ': ' . schedSentence($firstHard) : '. No time block or room fits it.'));
    }
    $id = schedWriteRow($data, $ss['id'], (int) $sec['id'], $current['id'] ?? null, $best);
    if ($current !== null) {
        schedClearRowConflicts($id, 'The row was changed.');
    }
    schedBumpRevision();
    schedSyncConflicts(schedCheckDataDb());
    $what = $sec['code'] . ' ' . $ss['subject'];
    $where = schedCandidateWhere($data, $best);
    schedNotifyEncoder($sec, $what . ' was assigned', 'The Academic Officer assigned ' . $what . ' to '
        . $data['teachers'][$best['teacher_id']]['name'] . ': ' . $where . '.');
    return ['message' => $what . ' is assigned to ' . $data['teachers'][$best['teacher_id']]['name'] . ': ' . $where . '.', 'log' => 'create'];
}

/**
 * P12 Auto-Assign (teachers only) for the department's unassigned rows: subjects of the
 * open term's sections with no teacher yet that a teacher of the department can teach.
 */
function schedActAutoAssignTeachers(array $in): array
{
    schedNeedDraftVersion();
    $dept = schedIn($in, 'dept');
    $codes = array_column(schedDbRows(
        "SELECT DISTINCT sec.code
           FROM scheduling_section_subjects ss
           JOIN scheduling_sections sec ON sec.id = ss.section_id
           LEFT JOIN scheduling_schedule_entries e ON e.section_subject_id = ss.id AND e.schedule_id = ?
          WHERE sec.term_id = ? AND (e.id IS NULL OR e.faculty_id IS NULL)
            AND EXISTS (SELECT 1 FROM scheduling_faculty_qualifications q
                          JOIN scheduling_faculty f ON f.id = q.faculty_id
                          JOIN scheduling_departments d ON d.id = f.department_id
                         WHERE q.subject_id = ss.subject_id AND f.status <> 'inactive' AND d.name = ?)
          ORDER BY sec.code",
        [schedDbScheduleId(), schedDbTermId(), $dept]
    ), 'code');
    if (!$codes) {
        throw new SchedInputError('Every row of this department has a teacher.');
    }
    $ids = [];
    foreach ($codes as $code) {
        $sec = schedSectionLocked((string) $code);
        if ($sec['state'] !== 'approved') {
            $ids[] = (int) $sec['id'];
        }
    }
    if (!$ids) {
        throw new SchedInputError('The sections with unassigned rows are all approved.');
    }
    $job = schedQueueAutoAssign($ids, ['scope' => 'teachers', 'department' => $dept]);
    return ['message' => 'Auto-Assign job #' . $job . ' (teachers only) is queued for ' . count($ids) . ' section' . (count($ids) === 1 ? '' : 's')
        . '. The proposal shows in the Section Assignment Tool when the solver has finished.', 'log' => 'create'];
}

// ================================================================ P15 Conflict Checker

/** P15 Run Check Now (Academic Officer): re-checks every row of the working version. */
function schedActRunCheck(array $in): string
{
    schedNeedDraftVersion();
    $r = schedSyncConflicts(schedCheckDataDb(true));
    schedDbExec('UPDATE scheduling_schedules SET last_conflict_check_at = ? WHERE id = ?', [schedStamp(), schedDbScheduleId()]);
    return 'Check done: ' . $r['hard'] . ' hard conflict' . ($r['hard'] === 1 ? '' : 's') . ' and ' . $r['soft'] . ' soft warning' . ($r['soft'] === 1 ? '' : 's')
        . ' open (' . $r['new'] . ' new, ' . $r['cleared'] . ' cleared).';
}

/** An open conflict of the working version, locked for the change. */
function schedOpenConflict(array $in, string $severity): array
{
    $c = schedDbRow(
        "SELECT c.id, c.conflict_type_code AS type, c.entry_id, c.other_entry_id, t.name, t.severity
           FROM scheduling_conflicts c
           JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
           JOIN scheduling_schedule_entries e ON e.id = c.entry_id
          WHERE c.id = ? AND e.schedule_id = ? AND c.status = 'open'
            FOR UPDATE",
        [schedInInt($in, 'conflict_id') ?? 0, schedDbScheduleId()]
    );
    if ($c === null) {
        throw new SchedInputError('That conflict is no longer open. Reload the page.');
    }
    if ($c['severity'] !== $severity) {
        throw new SchedInputError($severity === 'soft' ? 'Only soft warnings can be accepted; hard conflicts must be fixed.' : 'Soft warnings are accepted with a reason, not fixed.');
    }
    return ['id' => (int) $c['id'], 'type' => (string) $c['type'], 'name' => (string) $c['name'], 'entry_id' => (int) $c['entry_id'],
            'other_entry_id' => $c['other_entry_id'] === null ? null : (int) $c['other_entry_id']];
}

/** P15 Apply fix (Academic Officer): one of the suggested fixes, checked again before it is saved. */
function schedActApplyFix(array $in): array
{
    schedNeedDraftVersion();
    $data = schedCheckDataDb(true);
    $c = schedOpenConflict($in, 'hard');
    $key = schedIn($in, 'fix');
    $fix = null;
    foreach (schedConflictFixes($data, $c) as $f) {
        if ($f['key'] === $key) {
            $fix = $f;
        }
    }
    if ($fix === null) {
        throw new SchedInputError('That fix no longer passes the check. Reload the page to see the fixes that do.');
    }
    $row = $data['rows'][$fix['entry_id']];
    $cand = ['section' => $row['section'], 'subject' => $row['subject'], 'units' => $row['units'], 'students' => $row['students'],
             'teacher_id' => $row['teacher_id'], 'room' => $row['room'], 'block' => $row['block']];
    $cand[$fix['change'] === 'teacher' ? 'teacher_id' : $fix['change']] = $fix['change'] === 'teacher' ? (int) $fix['to'] : $fix['to'];
    $sec = schedSectionLocked($row['section']);
    schedMayChangeSection($sec);
    $ssId = (int) schedDbRow('SELECT section_subject_id FROM scheduling_schedule_entries WHERE id = ?', [$row['id']])['section_subject_id'];
    schedWriteRow($data, $ssId, (int) $sec['id'], $row['id'], $cand);
    schedClearRowConflicts($row['id'], 'Fixed in the Conflict Checker.');
    schedBumpRevision();
    $r = schedSyncConflicts(schedCheckDataDb());
    $what = $row['section'] . ' ' . $row['subject'];
    $now = match ($fix['change']) {
        'teacher' => 'teacher ' . $data['teachers'][(int) $fix['to']]['name'],
        'room' => 'room ' . $fix['to'],
        default => 'time ' . schedDaysShort($data['blocks'][$fix['to']]['days']) . ' ' . schedTimeRange($data['blocks'][$fix['to']]['start_time'], $data['blocks'][$fix['to']]['end_time']),
    };
    schedNotifyEncoder($sec, $what . ' was changed', 'The Academic Officer fixed a ' . strtolower($c['name']) . ' conflict: ' . $what . ' now has ' . $now . '.');
    return ['message' => 'Fix applied: ' . $what . ' now has ' . $now . '. ' . $r['hard'] . ' hard conflict' . ($r['hard'] === 1 ? ' is' : 's are') . ' still open.'];
}

/** P15 Accept warning (Academic Officer): a soft warning stays, with the reason on file. */
function schedActAcceptWarning(array $in): string
{
    schedNeedDraftVersion();
    $c = schedOpenConflict($in, 'soft');
    $reason = schedIn($in, 'reason');
    if ($reason === '' || mb_strlen($reason) > 500) {
        throw new SchedInputError('Say why the warning is acceptable (at most 500 characters).');
    }
    schedDbExec(
        "UPDATE scheduling_conflicts SET status = 'accepted', resolved_by = ?, resolved_at = ?, resolution_note = ? WHERE id = ?",
        [schedUserId(), schedStamp(), $reason, $c['id']]
    );
    $sec = schedDbRow(
        'SELECT sec.code, sec.assigned_staff_id, s.code AS subject
           FROM scheduling_schedule_entries e
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
           JOIN scheduling_subjects s ON s.id = ss.subject_id
          WHERE e.id = ?',
        [$c['entry_id']]
    );
    if ($sec !== null) {
        schedNotifyEncoder($sec, $sec['code'] . ' ' . $sec['subject'] . ': warning accepted',
            'The Academic Officer accepted the ' . strtolower($c['name']) . ' warning: ' . schedSentence($reason));
    }
    return $c['name'] . ' warning #' . $c['id'] . ' is accepted with your reason.';
}
