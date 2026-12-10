<?php
/**
 * SMS 2 - Class Schedule - setup actions (step 3, Group 1 pages):
 *   P03 Academic Term Setup: open a term, save the open term, close it
 *   P08 Time Block Customizer: add / edit, deactivate, reactivate, delete a block
 *   P09 Room Management: add / edit a room (closing a room flags its draft rows)
 * Each handler runs inside the transaction of schedHandlePost() (actions.php).
 */
declare(strict_types=1);

// ================================================================ P03 terms

/** Roles told about a new term: the deadlines each one owns and the page the notice opens. */
const SCHED_TERM_NOTICE_ROLES = [
    'sms_admin' => [['setup_data'], 'index.php'],
    'faculty' => [['faculty_availability'], 'pages/availability-preferences.php'],
    'staff' => [['staff_drafts'], 'pages/section-assignment-tool.php'],
    'academic_officer' => [['officer_review', 'publishing'], 'index.php'],
];

/** The term fields and deadlines of the P03 form, checked. */
function schedTermInput(array $in): array
{
    $ay = schedIn($in, 'academic_year');
    if (!preg_match('/^(\d{4})-(\d{4})$/', $ay, $m) || (int) $m[2] !== (int) $m[1] + 1) {
        throw new SchedInputError('Choose the academic year, e.g. 2026-2027.');
    }
    $semester = schedIn($in, 'semester');
    if (!in_array($semester, ['1st', '2nd', 'Summer'], true)) {
        throw new SchedInputError('Choose the semester.');
    }
    $campus = schedIn($in, 'campus');
    if (mb_strlen($campus) > 100) {
        throw new SchedInputError('The campus name is too long (100 characters at most).');
    }
    $start = schedInDate($in, 'classes_start');
    $end = schedInDate($in, 'classes_end');
    if ($start === null || $end === null) {
        throw new SchedInputError('Enter the dates classes start and end.');
    }
    if ($end <= $start) {
        throw new SchedInputError('Classes must end after they start.');
    }
    $units = [];
    foreach (['max_units_full_time' => 'full-time', 'max_units_part_time' => 'part-time'] as $key => $label) {
        $v = schedIn($in, $key);
        if (!is_numeric($v) || (float) $v < 1 || (float) $v > 40 || fmod((float) $v * 2, 1.0) !== 0.0) {
            throw new SchedInputError('The ' . $label . ' maximum must be 1 to 40 units, in steps of 0.5.');
        }
        $units[$key] = (float) $v;
    }
    $posted = is_array($in['deadlines'] ?? null) ? $in['deadlines'] : [];
    $deadlines = [];
    $previous = null;
    foreach (SCHED_DEADLINE_STEPS as $type => [$phase]) {
        $date = schedInDate($posted, $type);
        if ($date === null) {
            throw new SchedInputError('Enter the deadline of "' . $phase . '".');
        }
        if ($previous !== null && $date < $previous[1]) {
            throw new SchedInputError('"' . $phase . '" cannot be due before "' . $previous[0] . '": the deadlines follow the workflow order.');
        }
        $deadlines[$type] = $date;
        $previous = [$phase, $date];
    }
    return ['academic_year' => $ay, 'semester' => $semester, 'campus' => $campus === '' ? null : $campus,
            'classes_start' => $start, 'classes_end' => $end] + $units + ['deadlines' => $deadlines];
}

/** Refuses a year and semester that another term already uses. */
function schedTermMustBeFree(array $t, int $exceptId): ?array
{
    $other = schedDbRow(
        'SELECT id, status FROM scheduling_academic_terms WHERE academic_year = ? AND semester = ? AND id <> ?',
        [$t['academic_year'], $t['semester'], $exceptId]
    );
    if ($other !== null && $other['status'] !== 'planning') {
        throw new SchedInputError(schedTermLabel($t) . ' already exists. Each year and semester has one term.');
    }
    return $other;
}

function schedSaveDeadlines(int $termId, array $deadlines): void
{
    foreach ($deadlines as $type => $date) {
        schedDbExec(
            'INSERT INTO scheduling_term_deadlines (term_id, deadline_type, due_date) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE due_date = VALUES(due_date)',
            [$termId, $type, $date]
        );
    }
}

/** P03 Save changes: the open term's details and deadlines. */
function schedActSaveTerm(array $in): string
{
    $term = schedNeedTerm();
    if (schedInInt($in, 'term_id') !== $term['id']) {
        throw new SchedInputError('The open term changed while the page was open. Reload the page and try again.');
    }
    $t = schedTermInput($in);
    if (schedTermMustBeFree($t, $term['id']) !== null) {
        throw new SchedInputError(schedTermLabel($t) . ' is already planned as another term.');
    }
    schedDbExec(
        'UPDATE scheduling_academic_terms
            SET academic_year = ?, semester = ?, campus = ?, classes_start = ?, classes_end = ?,
                max_units_full_time = ?, max_units_part_time = ?
          WHERE id = ?',
        [$t['academic_year'], $t['semester'], $t['campus'], $t['classes_start'], $t['classes_end'],
         $t['max_units_full_time'], $t['max_units_part_time'], $term['id']]
    );
    $before = array_column(schedDbTermDeadlines(), 'due_date', 'deadline_type');
    schedSaveDeadlines($term['id'], $t['deadlines']);

    // Tell each role whose deadline moved, and everyone who teaches or encodes when the class dates moved.
    $label = schedTermLabel($t);
    $told = 0;
    foreach (SCHED_TERM_NOTICE_ROLES as $role => [$types, $page]) {
        $moved = array_values(array_filter($types, static fn(string $type): bool => (string) ($before[$type] ?? '') !== $t['deadlines'][$type]));
        if ($moved) {
            $told += schedNotifyRoles([$role], 'deadline', 'Deadline changed: ' . $label,
                'New deadline: ' . implode('; ', array_map(static fn(string $type): string => SCHED_DEADLINE_STEPS[$type][0] . ' by '
                    . date('D, j M Y', strtotime($t['deadlines'][$type])), $moved)) . '.', schedModuleUrl($page), true, true);
        }
    }
    if ($t['classes_start'] !== (string) $term['classes_start'] || $t['classes_end'] !== (string) $term['classes_end']) {
        $told += schedNotifyRoles(['academic_officer', 'staff', 'faculty'], 'system', 'Class dates changed: ' . $label,
            'Classes now run from ' . date('D, j M Y', strtotime($t['classes_start'])) . ' to ' . date('D, j M Y', strtotime($t['classes_end'])) . '.',
            schedModuleUrl('index.php'), true, true);
    }
    return 'Saved ' . $label . ': term details and deadlines.' . ($told ? ' ' . $told . ' user' . ($told === 1 ? ' was' : 's were') . ' told what changed.' : '');
}

/**
 * P03 Open Term: the new term (a planned one with the same year and semester is
 * opened instead), its deadlines, schedule version 1 (draft) and a notice to every
 * role about its deadline.
 */
function schedActOpenTerm(array $in): array
{
    $open = schedDbCurrentTerm();
    if ($open !== null) {
        throw new SchedInputError('Close ' . schedTermLabel($open) . ' first: only one term can be open at a time.');
    }
    $t = schedTermInput($in);
    $planned = schedTermMustBeFree($t, 0);
    $values = [$t['campus'], $t['classes_start'], $t['classes_end'], $t['max_units_full_time'], $t['max_units_part_time']];
    if ($planned !== null) {
        $termId = (int) $planned['id'];
        schedDbExec(
            "UPDATE scheduling_academic_terms
                SET campus = ?, classes_start = ?, classes_end = ?, max_units_full_time = ?, max_units_part_time = ?, status = 'active'
              WHERE id = ?",
            [...$values, $termId]
        );
    } else {
        $termId = schedDbInsert('scheduling_academic_terms', [
            'academic_year' => $t['academic_year'], 'semester' => $t['semester'], 'campus' => $t['campus'],
            'classes_start' => $t['classes_start'], 'classes_end' => $t['classes_end'],
            'max_units_full_time' => $t['max_units_full_time'], 'max_units_part_time' => $t['max_units_part_time'],
            'status' => 'active', 'created_by' => schedUserId(),
        ]);
    }
    schedSaveDeadlines($termId, $t['deadlines']);
    if (schedDbRow('SELECT id FROM scheduling_schedules WHERE term_id = ? LIMIT 1', [$termId]) === null) {
        schedDbInsert('scheduling_schedules', ['term_id' => $termId, 'version_no' => 1, 'status' => 'draft', 'created_by' => schedUserId()]);
    }

    $label = schedTermLabel($t);
    $told = 0;
    foreach (SCHED_TERM_NOTICE_ROLES as $role => [$types, $page]) {
        $due = array_map(
            static fn(string $type): string => SCHED_DEADLINE_STEPS[$type][0] . ' by ' . date('j M Y', strtotime($t['deadlines'][$type])),
            $types
        );
        $told += schedNotifyRoles([$role], 'deadline', $label . ' is open',
            'Scheduling for ' . $label . ' has started. Your deadline: ' . implode('; ', $due) . '.',
            schedModuleUrl($page), true);
    }
    return ['message' => 'Opened ' . $label . '. ' . $told . ' user' . ($told === 1 ? ' was' : 's were') . ' told their deadlines.',
            'log' => 'create', 'to' => schedModuleUrl('pages/academic-term-setup.php')];
}

/**
 * P03 Close term: saves the term's room use (scheduling_term_room_use, read by the
 * dashboards' "same term last year") and closes it; its schedule becomes read-only.
 */
function schedActCloseTerm(array $in): array
{
    $term = schedNeedTerm();
    if (schedInInt($in, 'term_id') !== $term['id']) {
        throw new SchedInputError('The open term changed while the page was open. Reload the page and try again.');
    }
    $keys = array_flip(SCHED_ROOM_GROUP_NAMES);
    foreach (schedRoomUseNow()['groups'] as $name => $g) {
        schedDbExec(
            'INSERT INTO scheduling_term_room_use (term_id, room_group, booked_hours, open_hours) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE booked_hours = VALUES(booked_hours), open_hours = VALUES(open_hours), saved_at = CURRENT_TIMESTAMP',
            [$term['id'], $keys[$name], round($g['booked'], 1), round($g['open'], 1)]
        );
    }
    schedDbExec("UPDATE scheduling_academic_terms SET status = 'closed' WHERE id = ?", [$term['id']]);
    schedNotifyRoles(array_merge(array_keys(SCHED_TERM_NOTICE_ROLES), ['superadmin', 'registrar']), 'system', schedTermLabel($term) . ' is closed',
        'The ' . schedTermLabel($term) . ' term is closed: its schedule is read-only now. The next term opens in Academic Term Setup.',
        schedModuleUrl('index.php'), false, true);
    return ['message' => 'Closed ' . schedTermLabel($term) . '. Its schedule is now read-only; open the next term when it is ready.',
            'to' => schedModuleUrl('pages/academic-term-setup.php')];
}

// ================================================================ P08 time blocks

/** A block of the open term (FOR UPDATE), or a SchedInputError. */
function schedBlockOfTerm(int $termId, ?int $id): array
{
    $b = $id === null ? null : schedDbRow('SELECT id, label, start_time, end_time, is_active FROM scheduling_time_blocks WHERE id = ? AND term_id = ? FOR UPDATE', [$id, $termId]);
    if ($b === null) {
        throw new SchedInputError('That time block is not in the open term. Reload the page.');
    }
    return $b;
}

/** Days ([day => true]) that class rows or special classes meet on in a block. */
function schedBlockUsedDays(int $blockId): array
{
    $used = [];
    foreach (schedDbRows(
        'SELECT day_of_week FROM scheduling_schedule_entry_meetings WHERE time_block_id = ?
         UNION SELECT day_of_week FROM scheduling_special_class_meetings WHERE time_block_id = ?',
        [$blockId, $blockId]
    ) as $r) {
        $used[(int) $r['day_of_week']] = true;
    }
    return $used;
}

/** Refuses a block that overlaps an active block of the term on a shared day (the page's live check). */
function schedBlockMustNotOverlap(int $termId, int $exceptId, array $days, string $start, string $end): void
{
    foreach (schedDbRows(
        'SELECT b.label, b.start_time, b.end_time, GROUP_CONCAT(d.day_of_week) AS days
           FROM scheduling_time_blocks b JOIN scheduling_time_block_days d ON d.time_block_id = b.id
          WHERE b.term_id = ? AND b.is_active = 1 AND b.id <> ?
          GROUP BY b.id',
        [$termId, $exceptId]
    ) as $b) {
        $shared = array_intersect($days, array_map('intval', explode(',', (string) $b['days'])));
        if ($shared && $start < schedDbTime($b['end_time']) && schedDbTime($b['start_time']) < $end) {
            throw new SchedInputError('Overlaps ' . $b['label'] . ' ' . schedTimeRange(schedDbTime($b['start_time']), schedDbTime($b['end_time']))
                . ' on ' . schedDaysShort(array_values($shared)) . '. Change the time or the days.');
        }
    }
}

/** P08 Add Time Block / Save Time Block (block_id set = edit; the code cannot change). */
function schedActSaveBlock(array $in): string|array
{
    $term = schedNeedTerm();
    $id = schedIn($in, 'block_id') === '' ? null : schedInInt($in, 'block_id');
    $old = $id === null ? null : schedBlockOfTerm($term['id'], $id);
    $label = $old === null ? schedIn($in, 'label') : (string) $old['label'];
    if ($label === '' || mb_strlen($label) > 20) {
        throw new SchedInputError('Enter a block code of up to 20 characters.');
    }
    $days = [];
    foreach (is_array($in['days'] ?? null) ? $in['days'] : [] as $d) {
        if (is_string($d) && preg_match('/^[1-6]$/', $d)) {
            $days[(int) $d] = (int) $d;
        }
    }
    ksort($days);
    $days = array_values($days);
    if ($days === []) {
        throw new SchedInputError('Pick at least one day.');
    }
    $times = [];
    foreach (['start_time' => 'start', 'end_time' => 'end'] as $key => $word) {
        $v = schedIn($in, $key);
        if (!preg_match('/^(0[6-9]|1\d|2[01]):(00|30)$/', $v) || $v > '21:00') {
            throw new SchedInputError('Choose the ' . $word . ' time from the list (6:00 AM to 9:00 PM).');
        }
        $times[$word] = $v;
    }
    if ($times['end'] <= $times['start']) {
        throw new SchedInputError('The end time must be later than the start time.');
    }
    $type = schedIn($in, 'block_type');
    if (!isset(SCHED_BLOCK_TYPES[$type])) {
        throw new SchedInputError('Choose what the block is used for.');
    }
    if (schedDbRow('SELECT id FROM scheduling_time_blocks WHERE term_id = ? AND label = ? AND id <> ?', [$term['id'], $label, $id ?? 0]) !== null) {
        throw new SchedInputError('Block code ' . $label . ' is already used this term.');
    }
    schedBlockMustNotOverlap($term['id'], $id ?? 0, $days, $times['start'], $times['end']);

    if ($old === null) {
        $id = schedDbInsert('scheduling_time_blocks', ['term_id' => $term['id'], 'label' => $label, 'block_type' => $type,
                                                       'start_time' => $times['start'], 'end_time' => $times['end'], 'is_active' => 1]);
        foreach ($days as $d) {
            schedDbInsert('scheduling_time_block_days', ['time_block_id' => $id, 'day_of_week' => $d]);
        }
        return ['message' => 'Added time block ' . $label . ' (' . schedDaysShort($days) . ' ' . schedTimeRange($times['start'], $times['end']) . ').', 'log' => 'create'];
    }

    $used = schedBlockUsedDays($id);
    $dropped = array_diff(array_keys($used), $days);
    if ($dropped) {
        throw new SchedInputError('Classes meet on ' . schedDaysShort(array_values($dropped)) . ' in ' . $label
            . '. Move them to another block before removing ' . (count($dropped) === 1 ? 'that day' : 'those days') . '.');
    }
    schedDbExec('UPDATE scheduling_time_blocks SET block_type = ?, start_time = ?, end_time = ? WHERE id = ?',
        [$type, $times['start'], $times['end'], $id]);
    schedDbExec('DELETE FROM scheduling_time_block_days WHERE time_block_id = ? AND day_of_week NOT IN (' . implode(', ', $days) . ')', [$id]);
    foreach ($days as $d) {
        schedDbExec('INSERT IGNORE INTO scheduling_time_block_days (time_block_id, day_of_week) VALUES (?, ?)', [$id, $d]);
    }
    $moved = $used && ($times['start'] !== schedDbTime($old['start_time']) || $times['end'] !== schedDbTime($old['end_time']));
    if ($moved) {
        schedBumpRevision();
    }
    return 'Saved time block ' . $label . ' (' . schedDaysShort($days) . ' ' . schedTimeRange($times['start'], $times['end']) . ').'
        . ($moved ? ' Classes use this block: run the Conflict Checker to flag any new clash.' : '');
}

/** P08 deactivate (ban) / reactivate. */
function schedActBlockActive(array $in, bool $active): string
{
    $term = schedNeedTerm();
    $b = schedBlockOfTerm($term['id'], schedInInt($in, 'block_id'));
    if ($active) {
        $days = array_map('intval', array_column(schedDbRows('SELECT day_of_week FROM scheduling_time_block_days WHERE time_block_id = ?', [$b['id']]), 'day_of_week'));
        schedBlockMustNotOverlap($term['id'], (int) $b['id'], $days, schedDbTime($b['start_time']), schedDbTime($b['end_time']));
    }
    schedDbExec('UPDATE scheduling_time_blocks SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $b['id']]);
    return $active
        ? 'Reactivated ' . $b['label'] . ': Staff can pick it again.'
        : 'Deactivated ' . $b['label'] . ': it is hidden from new assignments; classes already in it keep it.';
}

function schedActDeactivateBlock(array $in): string
{
    return schedActBlockActive($in, false);
}

function schedActReactivateBlock(array $in): string
{
    return schedActBlockActive($in, true);
}

/** P08 delete: only a block no class or special class ever used. */
function schedActDeleteBlock(array $in): array
{
    $term = schedNeedTerm();
    $b = schedBlockOfTerm($term['id'], schedInInt($in, 'block_id'));
    if (schedBlockUsedDays((int) $b['id'])) {
        throw new SchedInputError($b['label'] . ' is used by classes, so it cannot be deleted. Deactivate it instead.');
    }
    schedDbExec('DELETE FROM scheduling_time_blocks WHERE id = ?', [$b['id']]);
    return ['message' => 'Deleted time block ' . $b['label'] . '.', 'log' => 'delete'];
}

/** Marks the working version as changed (solver jobs started before it are not applied). */
function schedBumpRevision(): void
{
    $id = schedDbScheduleId();
    if ($id) {
        schedDbExec('UPDATE scheduling_schedules SET data_revision = data_revision + 1 WHERE id = ?', [$id]);
    }
}

// ================================================================ P09 rooms

/**
 * P09 Add room / Save room. Closing a room (Maintenance or Inactive) flags the rows of
 * sections not yet approved in the working version (open room_unavailable conflicts);
 * opening it again resolves them.
 */
function schedActSaveRoom(array $in): array
{
    $id = schedIn($in, 'room_id') === '' ? null : schedInInt($in, 'room_id');
    $old = null;
    if ($id !== null) {
        $old = schedDbRow('SELECT id, code, status FROM scheduling_rooms WHERE id = ? FOR UPDATE', [$id]);
        if ($old === null) {
            throw new SchedInputError('That room no longer exists. Reload the page.');
        }
    }
    $code = $old === null ? schedIn($in, 'code') : (string) $old['code'];
    if ($code === '' || mb_strlen($code) > 20) {
        throw new SchedInputError('Enter a room code of up to 20 characters.');
    }
    $capacity = schedInInt($in, 'capacity');
    if ($capacity === null || $capacity < 1 || $capacity > 500) {
        throw new SchedInputError('Capacity must be 1 to 500 seats.');
    }
    $building = schedInInt($in, 'building_id');
    if ($building === null || schedDbRow('SELECT id FROM scheduling_buildings WHERE id = ?', [$building]) === null) {
        throw new SchedInputError('Choose the building.');
    }
    $floor = schedIn($in, 'floor') === '' ? 1 : schedInInt($in, 'floor');
    if ($floor === null || $floor < 0 || $floor > 20) {
        throw new SchedInputError('Floor must be 0 to 20 (empty = 1st floor).');
    }
    $type = schedInInt($in, 'room_type_id');
    if ($type === null || schedDbRow('SELECT id FROM scheduling_room_types WHERE id = ?', [$type]) === null) {
        throw new SchedInputError('Choose the room type.');
    }
    $status = schedIn($in, 'status');
    if (!isset(SCHED_ROOM_STATUSES[$status])) {
        throw new SchedInputError('Choose the room status.');
    }
    $until = null;
    if ($status !== 'available' && schedIn($in, 'unavailable_until') !== '') {
        $until = schedInDate($in, 'unavailable_until');
        if ($until === null) {
            throw new SchedInputError('Enter a real date for "Unavailable until", or leave it empty.');
        }
    }
    $note = schedIn($in, 'note');
    if (mb_strlen($note) > 255) {
        throw new SchedInputError('The note is too long (255 characters at most).');
    }
    if (schedDbRow('SELECT id FROM scheduling_rooms WHERE code = ? AND id <> ?', [$code, $id ?? 0]) !== null) {
        throw new SchedInputError('Room code ' . $code . ' is already used. Room codes must be unique.');
    }

    $row = ['building_id' => $building, 'room_type_id' => $type, 'floor' => $floor, 'capacity' => $capacity,
            'status' => $status, 'unavailable_until' => $until, 'note' => $note === '' ? null : $note];
    if ($old === null) {
        $id = schedDbInsert('scheduling_rooms', ['code' => $code] + $row);
    } else {
        schedDbExec(
            'UPDATE scheduling_rooms SET ' . implode(', ', array_map(static fn(string $c): string => "`$c` = ?", array_keys($row))) . ' WHERE id = ?',
            [...array_values($row), $id]
        );
    }

    $flagged = $status === 'available' ? 0 : schedFlagClosedRoom($id, schedRoomClosedText($code, $status, $until));
    $freed = $status === 'available' && $old !== null && $old['status'] !== 'available' ? schedUnflagRoom($id) : 0;
    if ($flagged || $freed || ($old !== null && ($old['status'] === 'available') !== ($status === 'available'))) {
        schedBumpRevision();
    }
    $message = ($old === null ? 'Added room ' : 'Saved room ') . $code . '.';
    if ($status !== 'available') {
        $open = (int) (schedDbRow(
            "SELECT COUNT(*) AS n FROM scheduling_conflicts c JOIN scheduling_schedule_entries e ON e.id = c.entry_id
              WHERE c.room_id = ? AND c.conflict_type_code = 'room_unavailable' AND c.status = 'open' AND e.schedule_id = ?",
            [$id, schedDbScheduleId()]
        )['n'] ?? 0);
        $message .= $open ? ' ' . $open . ' draft row' . ($open === 1 ? ' is' : 's are') . ' flagged "Unavailable room" for the Academic Officer.' : ' No draft row uses it.';
        if ($flagged > 0) {
            schedNotifyRoomClosed($id, $code, schedRoomClosedText($code, $status, $until), $open);
        }
    } elseif ($freed) {
        $message .= ' ' . $freed . ' "Unavailable room" flag' . ($freed === 1 ? ' was' : 's were') . ' cleared.';
        schedNotifyRoles(['academic_officer'], 'system', 'Room ' . $code . ' is open again',
            'Room ' . $code . ' is available again: ' . $freed . ' "Unavailable room" flag' . ($freed === 1 ? ' was' : 's were') . ' cleared.',
            schedModuleUrl('pages/conflict-checker.php'), false, true);
    }
    return ['message' => $message, 'log' => $old === null ? 'create' : 'update'];
}

/**
 * P09 closing a room that draft rows use: the Academic Officer (Conflict Checker) and the
 * Staff member of each section with a flagged row (Section Assignment Tool) are told.
 */
function schedNotifyRoomClosed(int $roomId, string $code, string $why, int $open): void
{
    schedNotifyRoles(['academic_officer'], 'system', 'Room ' . $code . ' is closed',
        schedSentence($why) . ' ' . $open . ' draft row' . ($open === 1 ? ' is' : 's are') . ' flagged "Unavailable room" in the Conflict Checker.',
        schedModuleUrl('pages/conflict-checker.php'), false, true);
    $bySection = [];
    foreach (schedDbRows(
        "SELECT sec.code, sec.assigned_staff_id
           FROM scheduling_conflicts c
           JOIN scheduling_schedule_entries e ON e.id = c.entry_id
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
          WHERE c.room_id = ? AND c.conflict_type_code = 'room_unavailable' AND c.status = 'open' AND e.schedule_id = ?
            AND sec.assigned_staff_id IS NOT NULL",
        [$roomId, schedDbScheduleId()]
    ) as $r) {
        $bySection[(int) $r['assigned_staff_id']][$r['code']] = true;
    }
    foreach ($bySection as $staff => $sections) {
        $codes = array_keys($sections);
        sort($codes);
        schedNotifyUsers([$staff], 'system', 'Room ' . $code . ' is closed',
            schedSentence($why) . ' Your rows in ' . implode(', ', $codes) . ' need another room.',
            schedModuleUrl('pages/section-assignment-tool.php?section=' . rawurlencode($codes[0])));
    }
}

/**
 * Open room_unavailable conflicts for the room's rows of sections not yet approved in the
 * working version; rows already flagged get the new detail. Returns the rows newly flagged.
 */
function schedFlagClosedRoom(int $roomId, string $detail): int
{
    $scheduleId = schedDbScheduleId();
    if (!$scheduleId) {
        return 0;
    }
    $new = 0;
    foreach (schedDbRows(
        "SELECT e.id, (SELECT c.id FROM scheduling_conflicts c
                        WHERE c.entry_id = e.id AND c.room_id = e.room_id
                          AND c.conflict_type_code = 'room_unavailable' AND c.status = 'open' LIMIT 1) AS conflict_id
           FROM scheduling_schedule_entries e
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           LEFT JOIN scheduling_section_submissions sub ON sub.section_id = ss.section_id AND sub.schedule_id = e.schedule_id
          WHERE e.schedule_id = ? AND e.room_id = ? AND (sub.status IS NULL OR sub.status <> 'approved')",
        [$scheduleId, $roomId]
    ) as $r) {
        if ($r['conflict_id'] !== null) {
            schedDbExec('UPDATE scheduling_conflicts SET detail = ? WHERE id = ?', [$detail, $r['conflict_id']]);
            continue;
        }
        schedDbInsert('scheduling_conflicts', ['conflict_type_code' => 'room_unavailable', 'entry_id' => (int) $r['id'],
                                               'room_id' => $roomId, 'detail' => $detail, 'status' => 'open', 'detected_at' => schedStamp()]);
        $new++;
    }
    return $new;
}

/** Resolves the room's open room_unavailable conflicts (the room is available again). */
function schedUnflagRoom(int $roomId): int
{
    return schedDbExec(
        "UPDATE scheduling_conflicts SET status = 'resolved', resolved_by = ?, resolved_at = ?, resolution_note = 'The room is available again.'
          WHERE room_id = ? AND conflict_type_code = 'room_unavailable' AND status = 'open'",
        [schedUserId(), schedStamp(), $roomId]
    );
}
