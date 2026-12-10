<?php
/**
 * SMS 2 - Class Schedule - faculty actions (step 3, Group 4 pages):
 *   P23 Availability & Preferences: submit the form (painted hours, ranked subjects, load, note)
 *   P25 Calendar Integration: make the private link, reset it, save what the feed includes
 * P21 Faculty Home, P22 My Schedule and P24 My Absences have no form (leave is filed in
 * Faculty Management). A teacher changes only their own data: the teacher is always the
 * signed-in user's faculty record, never a posted id.
 * Each handler runs inside the transaction of schedHandlePost() (actions.php).
 */
declare(strict_types=1);

/** The signed-in user's faculty id, or a SchedInputError when the account has no faculty record. */
function schedNeedOwnTeacher(): int
{
    $id = schedDbCurrentTeacherId();
    if ($id <= 0) {
        throw new SchedInputError('Your account is not linked to a faculty record yet. Ask the Admin to link it.');
    }
    return $id;
}

// ================================================================ P23 availability

/**
 * The painted cells of the P23 grid, checked: day => [minute => kind]. The page posts
 * [[day, "HH:MM", kind], …] for every painted cell (unpainted = not available).
 * $grid = schedAvailGrid(); cells on a Faculty Management duty cannot be painted.
 */
function schedAvailabilityCells(string $json, array $grid, array $duties): array
{
    $list = json_decode($json, true);
    if (!is_array($list)) {
        throw new SchedInputError('The availability grid was not sent. Reload the page and try again.');
    }
    [$from, $to, $step] = $grid;
    $cells = [];
    foreach ($list as $c) {
        $c = is_array($c) ? array_values($c) : [];
        [$day, $time, $kind] = count($c) === 3 ? $c : [0, '', ''];
        $m = is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? schedMinutes($time) : -1;
        if (!is_int($day) || $day < 1 || $day > 6 || !is_string($kind) || !isset(SCHED_AVAIL_KINDS[$kind])
            || $m < $from || $m >= $to || ($m - $from) % $step !== 0) {
            throw new SchedInputError('The availability grid has a cell that is not on the grid. Reload the page and try again.');
        }
        foreach ($duties as [$days, $start, $end, $what]) {
            if (in_array($day, $days, true) && schedMinutes($start) <= $m && $m < schedMinutes($end)) {
                throw new SchedInputError(SCHED_DAY_NAMES[$day] . ' ' . schedTime($time) . ' is your ' . $what
                    . ' duty from Faculty Management, so it cannot be painted.');
            }
        }
        $cells[$day][$m] = $kind;
    }
    ksort($cells);
    return $cells;
}

/** Joins the cells of a day that follow each other with the same kind: [[day, start, end, kind], …]. */
function schedAvailabilitySlots(array $cells, int $step): array
{
    $slots = [];
    foreach ($cells as $day => $row) {
        ksort($row);
        $open = null;
        foreach ($row as $m => $kind) {
            if ($open !== null && $open[2] === $m && $open[3] === $kind) {
                $open[2] = $m + $step;
                continue;
            }
            if ($open !== null) {
                $slots[] = $open;
            }
            $open = [$day, $m, $m + $step, $kind];
        }
        if ($open !== null) {
            $slots[] = $open;
        }
    }
    return $slots;
}

/** The ranked subject codes, checked against the active subjects: rank (from 1) => subject id. */
function schedPreferredSubjectIds(string $json): array
{
    $codes = $json === '' ? [] : json_decode($json, true);
    if (!is_array($codes) || array_filter($codes, static fn($c): bool => !is_string($c) || $c === '')) {
        throw new SchedInputError('The preferred subjects were not sent. Reload the page and try again.');
    }
    $codes = array_values(array_unique($codes));
    if (count($codes) > 20) {
        throw new SchedInputError('Rank 20 subjects at most.');
    }
    if (!$codes) {
        return [];
    }
    $ids = array_column(schedDbRows(
        "SELECT id, code FROM scheduling_subjects WHERE status = 'active' AND code IN (" . implode(',', array_fill(0, count($codes), '?')) . ')',
        $codes
    ), 'id', 'code');
    $out = [];
    foreach ($codes as $i => $code) {
        if (!isset($ids[$code])) {
            throw new SchedInputError($code . ' is not an active subject.');
        }
        $out[$i + 1] = (int) $ids[$code];
    }
    return $out;
}

/** P23 Submit Availability: replaces the teacher's hours and ranked subjects for the open term. */
function schedActSaveAvailability(array $in): array
{
    $term = schedNeedTerm();
    $teacherId = schedNeedOwnTeacher();
    // The conflict check reads availability, so the working version is locked first (the lock order of every schedule save).
    $version = schedDbScheduleId() ? schedLockVersion() : null;
    $due = array_column(schedDbTermDeadlines(), 'due_date', 'deadline_type')['faculty_availability'] ?? '';
    if ($due === '') {
        throw new SchedInputError('The availability deadline is not set yet, so the form is closed. The Super Admin sets it in Academic Term Setup.');
    }
    if (schedToday() > $due) {
        throw new SchedInputError('Availability was due ' . date('D, j M', (int) strtotime($due)) . ', so it is read-only now. Ask the Academic Officer for a change.');
    }
    $grid = schedAvailGrid(schedDbTimeBlockRows(), schedDbTeacherRows()[$teacherId]['availability'] ?? []);
    $cells = schedAvailabilityCells(schedIn($in, 'availability'), $grid, schedFacultyDutyRows()[$teacherId] ?? []);
    $teach = 0;
    array_walk_recursive($cells, static function (string $kind) use (&$teach): void {
        $teach += in_array($kind, ['preferred', 'available'], true) ? 1 : 0;
    });
    if ($teach === 0) {
        throw new SchedInputError('Paint the hours you can teach (Preferred or Available) first.');
    }
    $subjects = schedPreferredSubjectIds(schedIn($in, 'preferred_subjects'));
    $load = schedIn($in, 'load_preference');
    if (!isset(SCHED_LOAD_PREFERENCES[$load])) {
        throw new SchedInputError('Choose a load preference.');
    }
    $note = schedIn($in, 'note');
    if (mb_strlen($note) > 255) {
        throw new SchedInputError('The note can be at most 255 characters.');
    }

    $stamp = schedStamp();
    $sub = schedDbRow('SELECT id, status FROM scheduling_availability_submissions WHERE faculty_id = ? AND term_id = ? FOR UPDATE',
                      [$teacherId, (int) $term['id']]);
    if ($sub !== null && $sub['status'] === 'locked') {
        throw new SchedInputError('Your availability is locked. Ask the Academic Officer for a change.');
    }
    if ($sub !== null) {
        $subId = (int) $sub['id'];
        schedDbExec("UPDATE scheduling_availability_submissions SET status = 'submitted', submitted_at = ?, load_preference = ?, note = ? WHERE id = ?",
                    [$stamp, $load, $note === '' ? null : $note, $subId]);
        schedDbExec('DELETE FROM scheduling_availability_slots WHERE submission_id = ?', [$subId]);
        schedDbExec('DELETE FROM scheduling_subject_preferences WHERE submission_id = ?', [$subId]);
    } else {
        $subId = schedDbInsert('scheduling_availability_submissions', [
            'faculty_id' => $teacherId, 'term_id' => (int) $term['id'], 'status' => 'submitted', 'submitted_at' => $stamp,
            'load_preference' => $load, 'note' => $note === '' ? null : $note,
        ]);
    }
    foreach (schedAvailabilitySlots($cells, $grid[2]) as [$day, $start, $end, $kind]) {
        schedDbInsert('scheduling_availability_slots', ['submission_id' => $subId, 'day_of_week' => $day,
            'start_time' => schedHm($start) . ':00', 'end_time' => schedHm($end) . ':00', 'kind' => $kind]);
    }
    foreach ($subjects as $rank => $subjectId) {
        schedDbInsert('scheduling_subject_preferences', ['submission_id' => $subId, 'subject_id' => $subjectId, 'preference_rank' => $rank]);
    }

    $isUpdate = $sub !== null && $sub['status'] !== 'draft';   // a draft form being sent is a first submission
    $message = 'Your availability for ' . schedTermLabel($term) . ' is saved: ' . schedUnitsText($teach / 2) . ' teaching hour' . ($teach === 2 ? '' : 's')
        . ', ' . count($subjects) . ' preferred subject' . (count($subjects) === 1 ? '' : 's') . '.';
    if ($version !== null && $version['status'] === 'draft') {
        $sync = schedSyncConflicts(schedCheckDataDb());
        if ($sync['new'] > 0) {
            $message .= ' ' . $sync['new'] . ' of your assigned classes now ' . ($sync['new'] === 1 ? 'clashes' : 'clash')
                . ' with it; the Academic Officer sees ' . ($sync['new'] === 1 ? 'it' : 'them') . ' in the Conflict Checker.';
        }
    }
    // Hand-off (Sitemap): the Academic Officer sees it on the teacher in Teacher Schedule Mapping.
    $name = (string) (schedDbTeacherRows()[$teacherId]['name'] ?? 'A teacher');
    schedNotifyRoles(['academic_officer'], 'submission', $name . ($isUpdate ? ' updated' : ' submitted') . ' their availability',
        schedUnitsText($teach / 2) . ' teaching hour' . ($teach === 2 ? '' : 's') . ', ' . count($subjects) . ' preferred subject' . (count($subjects) === 1 ? '' : 's')
        . ', ' . strtolower(explode(' (', SCHED_LOAD_PREFERENCES[$load])[0]) . '.'
        . (isset($sync) && $sync['new'] > 0 ? ' ' . $sync['new'] . ' assigned class' . ($sync['new'] === 1 ? ' now clashes' : 'es now clash') . ' with it.' : ''),
        schedModuleUrl('pages/teacher-schedule-mapping.php?teacher=' . $teacherId));
    return ['message' => $message];
}

// ================================================================ P25 calendar link

/** Feed settings of P25 (form value => scheduling_calendar_tokens column). Published classes are always in the feed. */
const SCHED_FEED_FLAGS = [
    'substitute' => 'include_substitute',
    'proctor' => 'include_proctor',
    'room_section' => 'include_room_section',
];

/** The signed-in user's links that still work, newest first, locked. */
function schedOwnFeedTokens(): array
{
    return schedDbRows(
        "SELECT id, include_substitute, include_proctor, include_room_section
           FROM scheduling_calendar_tokens
          WHERE user_id = ? AND scope = 'faculty' AND revoked_at IS NULL
          ORDER BY created_at DESC, id DESC
            FOR UPDATE",
        [(int) schedUserId()]
    );
}

/**
 * Makes a new private link. Only its SHA-256 hash and last 4 characters are stored; the
 * token itself is kept in the session until P25 shows it once (decided 8 Dec 2026).
 */
function schedNewFeedToken(array $flags): void
{
    $token = bin2hex(random_bytes(24));
    $row = ['user_id' => (int) schedUserId(), 'scope' => 'faculty', 'token_hash' => hash('sha256', $token),
            'token_hint' => substr($token, -4), 'created_at' => schedStamp()];
    foreach (SCHED_FEED_FLAGS as $column) {
        $row[$column] = (int) ($flags[$column] ?? 1);
    }
    schedDbInsert('scheduling_calendar_tokens', $row);
    $_SESSION['sched_new_feed_token'] = $token;
}

/** P25 Make my link. */
function schedActMakeFeedLink(array $in): array
{
    schedNeedOwnTeacher();
    if (schedOwnFeedTokens()) {
        throw new SchedInputError('You already have a private link. Use Reset link to make a new one.');
    }
    schedNewFeedToken([]);
    return ['message' => 'Your private link is made. Copy it now: it is shown only this once.'];
}

/** P25 Reset link: the old link stops at once; the new one keeps the feed settings. */
function schedActResetFeedLink(array $in): array
{
    schedNeedOwnTeacher();
    $tokens = schedOwnFeedTokens();
    if (!$tokens) {
        throw new SchedInputError('You don\'t have a private link yet. Use Make my link.');
    }
    schedDbExec("UPDATE scheduling_calendar_tokens SET revoked_at = ? WHERE user_id = ? AND scope = 'faculty' AND revoked_at IS NULL",
                [schedStamp(), (int) schedUserId()]);
    schedNewFeedToken($tokens[0]);
    return ['message' => 'Your link is reset and the old one stopped working. Copy the new link now: it is shown only this once.'];
}

/** P25 What the feed includes: Save. */
function schedActSaveFeedSettings(array $in): array
{
    schedNeedOwnTeacher();
    if (!schedOwnFeedTokens()) {
        throw new SchedInputError('Make your private link first: these settings belong to it.');
    }
    $picked = schedInList($in, 'include');
    $unknown = array_diff($picked, array_merge(['classes'], array_keys(SCHED_FEED_FLAGS)));
    if ($unknown) {
        throw new SchedInputError('The feed settings were not understood. Reload the page and try again.');
    }
    $set = [];
    $params = [];
    $on = ['Published classes'];
    $labels = ['substitute' => 'substitute duties', 'proctor' => 'proctor duties', 'room_section' => 'room and section'];
    foreach (SCHED_FEED_FLAGS as $key => $column) {
        $set[] = $column . ' = ?';
        $params[] = in_array($key, $picked, true) ? 1 : 0;
        if (in_array($key, $picked, true)) {
            $on[] = $labels[$key];
        }
    }
    $params[] = (int) schedUserId();
    schedDbExec('UPDATE scheduling_calendar_tokens SET ' . implode(', ', $set) . " WHERE user_id = ? AND scope = 'faculty' AND revoked_at IS NULL", $params);
    return ['message' => 'The feed settings are saved: ' . implode(', ', $on) . '.'];
}
