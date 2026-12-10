<?php
/**
 * SMS 2 - Class Schedule - cloning and exams (step 3, Group 5 pages):
 *   P10 Schedule Cloning Tool: Clone as Draft (Admin / Super Admin)
 *   P14 Exam Timetable Generator: Generate (queues an exam solver job), Publish Exams (Academic Officer)
 * Edit Slot on P14 stays a preview: the timetable is worked out from the job's settings
 * (schedExamTimetable()) until the solver stores its own result (API phase).
 * Each handler runs inside the transaction of schedHandlePost() (actions.php).
 */
declare(strict_types=1);

// ================================================================ P10 schedule cloning

/** The version a closed term is copied from: its published version, else its latest one (as schedDbCloneSource()). */
function schedCloneSourceVersion(int $termId): ?int
{
    $row = schedDbRow(
        "SELECT s.id FROM scheduling_schedules s
           JOIN scheduling_academic_terms t ON t.id = s.term_id
          WHERE s.term_id = ? AND t.status = 'closed'
          ORDER BY (s.published_at IS NOT NULL) DESC, s.version_no DESC
          LIMIT 1",
        [$termId]
    );
    return $row === null ? null : (int) $row['id'];
}

/**
 * P10 Clone as Draft: copies the sections, subjects and rows of a closed term into the
 * working version of the open term. Sections that already have rows are skipped; every row
 * arrives as a draft, with the teacher, room or time block left empty when it was not kept
 * or no longer exists (inactive teacher or room, block label missing in the open term).
 */
function schedActClone(array $in): array
{
    $scheduleId = schedNeedDraftVersion();
    $term = schedNeedTerm();
    $termId = (int) $term['id'];
    $flag = static fn(string $k): bool => schedIn($in, $k) === '1';
    $keep = ['teachers' => $flag('teachers'), 'rooms' => $flag('rooms'), 'blocks' => $flag('blocks')];
    $keepAll = $keep['teachers'] && $keep['rooms'] && $keep['blocks'];
    if (!$flag('sections')) {
        throw new SchedInputError('Tick "Copy sections and subjects": without it nothing is copied.');
    }
    $fromId = schedInInt($in, 'from');
    $source = $fromId !== null && $fromId !== $termId ? schedCloneSourceVersion($fromId) : null;
    if ($source === null) {
        throw new SchedInputError('Choose a closed term to copy from.');
    }
    $program = schedIn($in, 'program');
    $programs = [];
    foreach (schedDbRows('SELECT id, code FROM scheduling_programs WHERE is_active = 1 ORDER BY id') as $p) {
        if ($program === '' || $p['code'] === $program) {
            $programs[(int) $p['id']] = (string) $p['code'];
        }
    }
    if (!$programs) {
        throw new SchedInputError('Program ' . $program . ' is not an active program.');
    }

    // What the open term has: active blocks by label (with their days), teachers, rooms, active users.
    $blocks = [];
    foreach (schedDbRows(
        'SELECT b.id, b.label, d.day_of_week FROM scheduling_time_blocks b
           JOIN scheduling_time_block_days d ON d.time_block_id = b.id
          WHERE b.term_id = ? AND b.is_active = 1',
        [$termId]
    ) as $b) {
        $blocks[(string) $b['label']]['id'] = (int) $b['id'];
        $blocks[(string) $b['label']]['days'][] = (int) $b['day_of_week'];
    }
    $teacherOk = array_fill_keys(array_map('intval', array_column(schedDbRows("SELECT id FROM scheduling_faculty WHERE status <> 'inactive'"), 'id')), true);
    $roomOk = array_fill_keys(array_map('intval', array_column(schedDbRows("SELECT id FROM scheduling_rooms WHERE status <> 'inactive'"), 'id')), true);
    $userOk = array_fill_keys(array_map('intval', array_column(schedDbRows("SELECT id FROM users WHERE status = 'active'"), 'id')), true);
    // A meeting of the closed term, moved onto the open term's block with the same label.
    $meetingsOf = static function (array $meetings) use ($blocks, $keep): array {
        $out = [];
        foreach ($meetings as $m) {
            $b = $blocks[(string) $m['label']] ?? null;
            if ($keep['blocks'] && $b !== null && in_array((int) $m['day_of_week'], $b['days'], true)) {
                $out[] = [$b['id'], (int) $m['day_of_week']];
            }
        }
        return $out;
    };
    $meetingRows = [];
    foreach (schedDbRows(
        'SELECT m.entry_id, m.day_of_week, b.label FROM scheduling_schedule_entry_meetings m
           JOIN scheduling_schedule_entries e ON e.id = m.entry_id
           JOIN scheduling_time_blocks b ON b.id = m.time_block_id
          WHERE e.schedule_id = ? ORDER BY m.id',
        [$source]
    ) as $m) {
        $meetingRows[(int) $m['entry_id']][] = $m;
    }

    $now = schedStamp();
    $copied = 0;
    $review = 0;
    $skipped = [];
    $newSections = 0;
    $place = implode(', ', array_fill(0, count($programs), '?'));
    foreach (schedDbRows(
        "SELECT * FROM scheduling_sections WHERE term_id = ? AND program_id IN ($place) ORDER BY id",
        [$fromId, ...array_keys($programs)]
    ) as $src) {
        $sec = schedDbRow('SELECT id FROM scheduling_sections WHERE term_id = ? AND code = ? FOR UPDATE', [$termId, $src['code']]);
        if ($sec === null) {
            $staff = $src['assigned_staff_id'] !== null && isset($userOk[(int) $src['assigned_staff_id']]) ? (int) $src['assigned_staff_id'] : null;
            $secId = schedDbInsert('scheduling_sections', [
                'term_id' => $termId, 'program_id' => (int) $src['program_id'], 'code' => $src['code'], 'year_level' => (int) $src['year_level'],
                'expected_students' => (int) $src['expected_students'], 'enrollment_section_key' => $src['enrollment_section_key'],
                'assigned_staff_id' => $staff,
            ]);
            $newSections++;
        } else {
            $secId = (int) $sec['id'];
        }
        $entries = schedDbRows(
            'SELECT e.id, e.faculty_id, e.room_id, ss.subject_id, ss.component
               FROM scheduling_schedule_entries e
               JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
              WHERE e.schedule_id = ? AND ss.section_id = ?
              ORDER BY e.id',
            [$source, (int) $src['id']]
        );
        $has = (int) schedDbRow(
            'SELECT COUNT(*) AS n FROM scheduling_schedule_entries e
               JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
              WHERE e.schedule_id = ? AND ss.section_id = ?',
            [$scheduleId, $secId]
        )['n'];
        if ($has > 0) {
            if ($entries) {
                $skipped[] = (string) $src['code'];
            }
            continue;
        }
        // The subjects of the section, then its rows.
        $ssId = [];
        foreach (schedDbRows('SELECT * FROM scheduling_section_subjects WHERE section_id = ? ORDER BY id', [(int) $src['id']]) as $ss) {
            $have = schedDbRow('SELECT id FROM scheduling_section_subjects WHERE section_id = ? AND subject_id = ? AND component = ?',
                [$secId, (int) $ss['subject_id'], $ss['component']]);
            $ssId[$ss['subject_id'] . '|' . $ss['component']] = $have !== null ? (int) $have['id'] : schedDbInsert('scheduling_section_subjects', [
                'section_id' => $secId, 'subject_id' => (int) $ss['subject_id'], 'component' => $ss['component'],
                'weekly_minutes' => (int) $ss['weekly_minutes'], 'sessions_per_week' => (int) $ss['sessions_per_week'],
                'required_room_type_id' => (int) $ss['required_room_type_id'],
            ]);
        }
        foreach ($entries as $e) {
            $teacher = $e['faculty_id'] !== null && $keep['teachers'] && isset($teacherOk[(int) $e['faculty_id']]) ? (int) $e['faculty_id'] : null;
            $room = $e['room_id'] !== null && $keep['rooms'] && isset($roomOk[(int) $e['room_id']]) ? (int) $e['room_id'] : null;
            $srcMeetings = $meetingRows[(int) $e['id']] ?? [];
            $meetings = $meetingsOf($srcMeetings);
            $entryId = schedDbInsert('scheduling_schedule_entries', [
                'schedule_id' => $scheduleId, 'section_subject_id' => $ssId[$e['subject_id'] . '|' . $e['component']],
                'faculty_id' => $teacher, 'room_id' => $room, 'source' => 'cloned', 'created_at' => $now,
            ]);
            foreach ($meetings as [$blockId, $day]) {
                schedDbInsert('scheduling_schedule_entry_meetings', ['entry_id' => $entryId, 'time_block_id' => $blockId, 'day_of_week' => $day]);
            }
            $copied++;
            $lost = ($e['faculty_id'] !== null && $teacher === null) || ($e['room_id'] !== null && $room === null)
                || (count($srcMeetings) > 0 && count($meetings) < count($srcMeetings));
            if (!$keepAll || $lost) {
                $review++;
            }
        }
        if ($entries && schedDbRow('SELECT id FROM scheduling_section_submissions WHERE schedule_id = ? AND section_id = ?', [$scheduleId, $secId]) === null) {
            schedDbInsert('scheduling_section_submissions', ['schedule_id' => $scheduleId, 'section_id' => $secId, 'status' => 'in_progress']);
        }
    }

    $specials = $flag('special') ? schedCloneSpecials($fromId, $termId, $keep, $blocks, $teacherOk, $roomOk, $userOk) : 0;
    if ($copied === 0 && $specials === 0) {
        throw new SchedInputError($skipped
            ? 'Nothing was copied: every section of ' . ($program === '' ? 'these programs' : $program) . ' already has rows in this term.'
            : 'Nothing was copied: the closed term has no rows for ' . ($program === '' ? 'these programs' : $program) . '.');
    }
    if ($copied > 0) {
        schedDbExec('UPDATE scheduling_schedules SET cloned_from_schedule_id = ?, created_by = ?, created_at = ? WHERE id = ?',
            [$source, schedUserId(), $now, $scheduleId]);
        schedBumpRevision();
        schedSyncConflicts(schedCheckDataDb());
    }
    $from = schedDbRow('SELECT academic_year, semester FROM scheduling_academic_terms WHERE id = ?', [$fromId]);
    $what = $copied . ' row' . ($copied === 1 ? '' : 's') . ($specials ? ' and ' . $specials . ' special class' . ($specials === 1 ? '' : 'es') : '');
    schedNotifyRoles(['staff'], 'system', 'Cloned drafts are ready',
        $what . ' were copied from ' . ($from !== null ? schedTermLabel($from) : 'a closed term') . ' as drafts.' . ($review ? ' ' . $review . ' need review.' : ''),
        schedModuleUrl('pages/section-assignment-tool.php'));
    return ['message' => 'Copied ' . $what . ' as drafts'
        . ($newSections ? ' (' . $newSections . ' new section' . ($newSections === 1 ? '' : 's') . ')' : '') . '. '
        . ($review ? $review . ' row' . ($review === 1 ? ' needs' : 's need') . ' review. ' : '')
        . ($skipped ? count($skipped) . ' section' . (count($skipped) === 1 ? ' that already has' : 's that already have') . ' rows ' . (count($skipped) === 1 ? 'was' : 'were') . ' skipped. ' : '')
        . 'Staff are notified.'];
}

/**
 * The weekly approved special classes of the closed term, copied as draft requests (a
 * request already in the open term for the same subject, section and kind is not copied
 * again). Returns how many were copied.
 */
function schedCloneSpecials(int $fromId, int $termId, array $keep, array $blocks, array $teacherOk, array $roomOk, array $userOk): int
{
    $n = 0;
    foreach (schedDbRows(
        "SELECT sc.*, sec.code AS section_code FROM scheduling_special_classes sc
           LEFT JOIN scheduling_sections sec ON sec.id = sc.section_id
          WHERE sc.term_id = ? AND sc.status = 'approved'
            AND NOT EXISTS (SELECT 1 FROM scheduling_special_class_meetings m
                             WHERE m.special_class_id = sc.id AND m.meeting_date IS NOT NULL)
          ORDER BY sc.id",
        [$fromId]
    ) as $sc) {
        $sectionId = null;
        if ($sc['section_code'] !== null) {
            $sec = schedDbRow('SELECT id FROM scheduling_sections WHERE term_id = ? AND code = ?', [$termId, $sc['section_code']]);
            $sectionId = $sec === null ? null : (int) $sec['id'];
        }
        if ($sc['class_type'] === 'makeup' && $sectionId === null) {
            continue;
        }
        if (schedDbRow(
            "SELECT id FROM scheduling_special_classes
              WHERE term_id = ? AND subject_id = ? AND class_type = ? AND section_id <=> ? AND status NOT IN ('rejected', 'cancelled')",
            [$termId, (int) $sc['subject_id'], $sc['class_type'], $sectionId]
        ) !== null) {
            continue;
        }
        $by = $sc['requested_by'] !== null && isset($userOk[(int) $sc['requested_by']]) ? (int) $sc['requested_by'] : schedUserId();
        $id = schedDbInsert('scheduling_special_classes', [
            'term_id' => $termId, 'class_type' => $sc['class_type'], 'subject_id' => (int) $sc['subject_id'], 'section_id' => $sectionId,
            'faculty_id' => $sc['faculty_id'] !== null && $keep['teachers'] && isset($teacherOk[(int) $sc['faculty_id']]) ? (int) $sc['faculty_id'] : null,
            'room_id' => $sc['room_id'] !== null && $keep['rooms'] && isset($roomOk[(int) $sc['room_id']]) ? (int) $sc['room_id'] : null,
            'min_students' => $sc['min_students'], 'student_count' => $sc['student_count'], 'reason' => $sc['reason'],
            'status' => 'draft', 'requested_by' => $by, 'requested_at' => schedStamp(),
        ]);
        foreach (schedDbRows(
            'SELECT m.day_of_week, b.label FROM scheduling_special_class_meetings m
               JOIN scheduling_time_blocks b ON b.id = m.time_block_id
              WHERE m.special_class_id = ? ORDER BY m.id',
            [(int) $sc['id']]
        ) as $m) {
            $b = $blocks[(string) $m['label']] ?? null;
            if ($keep['blocks'] && $b !== null && in_array((int) $m['day_of_week'], $b['days'], true)) {
                schedDbInsert('scheduling_special_class_meetings', ['special_class_id' => $id, 'time_block_id' => $b['id'], 'day_of_week' => (int) $m['day_of_week']]);
            }
        }
        $n++;
    }
    return $n;
}

// ================================================================ P14 exam timetable

/** An exam period of the open term, locked for the change. */
function schedExamPeriodLocked(string $period): array
{
    $p = schedDbRow('SELECT * FROM scheduling_exam_periods WHERE term_id = ? AND period = ? FOR UPDATE', [schedDbTermId(), $period]);
    if ($p === null) {
        throw new SchedInputError('The ' . (SCHED_EXAM_PERIOD_NAMES[$period] ?? 'chosen') . ' exam has no dates yet. Set them with the term in Academic Term Setup.');
    }
    return $p;
}

/**
 * P14 Generate: queues an exam solver job with the chosen settings. Before the class
 * schedule is published the job is a trial on the draft (SCHED_EXAMS_TRIAL_ON_DRAFT).
 * The page shows the last finished job until the solver finishes this one.
 */
function schedActGenerateExams(array $in): array
{
    $version = schedLockVersion();
    $published = $version['status'] === 'published';
    if (!$published && !SCHED_EXAMS_TRIAL_ON_DRAFT) {
        throw new SchedInputError('Exams are built from the published class schedule. Publish it first.');
    }
    $periodKey = schedIn($in, 'period');
    if (!isset(SCHED_EXAM_PERIOD_NAMES[$periodKey])) {
        throw new SchedInputError('Choose the exam.');
    }
    $period = schedExamPeriodLocked($periodKey);
    $name = SCHED_EXAM_PERIOD_NAMES[$periodKey];
    if ($period['status'] === 'published') {
        throw new SchedInputError('The ' . $name . ' exams are published already, so they are not generated again.');
    }
    // Scope: the program ('' = all) and the year levels (all levels = []).
    $program = schedIn($in, 'program');
    if ($program !== '' && !isset(schedPrograms()[$program])) {
        throw new SchedInputError('Program ' . $program . ' is not an active program.');
    }
    $sections = schedSectionRows();
    $levels = schedExamYearLevels();
    $years = array_values(array_unique(array_map('intval', array_filter(schedInList($in, 'year_levels'), 'ctype_digit'))));
    sort($years);
    if (!$years) {
        throw new SchedInputError('Choose at least one year level.');
    }
    if (array_diff($years, $levels)) {
        throw new SchedInputError('Choose year levels from the list.');
    }
    $inScope = array_filter($sections, static fn(array $s): bool => ($program === '' || $s['program'] === $program) && in_array((int) $s['year_level'], $years, true));
    if (!$inScope) {
        throw new SchedInputError('No section of ' . ($program === '' ? 'any program' : $program) . ' is in the chosen year levels.');
    }
    // Days and the daily time window: the slots of a day are made from it.
    $days = array_values(array_unique(array_map('intval', array_filter(schedInList($in, 'days'), 'ctype_digit'))));
    sort($days);
    if (!$days || array_diff($days, SCHED_EXAM_DAYS)) {
        throw new SchedInputError('Choose the days the exams may fall on (Monday to Saturday).');
    }
    $examPeriod = schedExamPeriods()[$periodKey] ?? null;
    $dates = $examPeriod ? array_filter(schedDateRange($examPeriod['from'], $examPeriod['to']),
        static fn(string $d): bool => in_array((int) date('N', strtotime($d)), $days, true)) : [];
    if (!$dates) {
        throw new SchedInputError('None of the ' . $name . ' exam dates falls on the chosen days.');
    }
    $start = schedIn($in, 'start_time');
    $end = schedIn($in, 'end_time');
    $hm = static fn(string $v): bool => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1;
    if (!$hm($start) || !$hm($end) || $start >= $end) {
        throw new SchedInputError('Choose an early start before the last end.');
    }
    $hours = schedInInt($in, 'length_hours');
    $minutes = schedInInt($in, 'length_minutes');
    $length = ($hours ?? -1) * 60 + ($minutes ?? -1);
    if ($hours === null || $minutes === null || $hours < 0 || $minutes < 0 || $minutes > 59 || $length < 30 || $length > 240) {
        throw new SchedInputError('An exam lasts between 30 minutes and 4 hours.');
    }
    $window = ['start' => $start, 'end' => $end, 'length' => $length];
    $slots = count(schedExamSlots(['window' => $window]));
    if ($slots === 0) {
        throw new SchedInputError('A ' . schedExamLengthText($length) . ' exam does not fit between ' . schedTime($start) . ' and ' . schedTime($end) . '.');
    }
    $rooms = schedIn($in, 'rooms');
    if (!isset(SCHED_EXAM_ROOM_SETS[$rooms])) {
        throw new SchedInputError('Choose the rooms the exams may use.');
    }
    $running = schedDbRow(
        "SELECT id FROM scheduling_solver_jobs WHERE job_type = 'exam_timetable' AND exam_period_id = ? AND status IN ('queued', 'running') LIMIT 1",
        [(int) $period['id']]
    );
    if ($running !== null) {
        throw new SchedInputError('Exam job #' . $running['id'] . ' has not finished yet. Start another one when it is done.');
    }
    $settings = ['slots_per_day' => $slots, 'rooms' => $rooms, 'own_teacher_proctors' => schedIn($in, 'own_teacher_proctors') === '1',
                 'max_per_day' => schedIn($in, 'max_two') === '1' ? min(2, $slots) : $slots,
                 'program' => $program, 'year_levels' => $years === $levels ? [] : $years, 'days' => $days, 'window' => $window];
    $revision = (int) (schedDbRow('SELECT data_revision FROM scheduling_schedules WHERE id = ?', [$version['id']])['data_revision'] ?? 0);
    $job = schedDbInsert('scheduling_solver_jobs', [
        'job_type' => 'exam_timetable', 'exam_period_id' => (int) $period['id'], 'status' => 'queued', 'input_revision' => $revision,
        'settings_json' => json_encode($settings), 'requested_by' => schedUserId(), 'created_at' => schedStamp(),
    ]);
    return ['message' => 'Exam job #' . $job . ' is queued for the ' . $name . ' exams' . ($published ? '' : ' (a trial on the draft)')
        . '. The solver runs it in the background and you get a notice when it finishes; until then the table shows the last finished job.'];
}

/**
 * P14 Publish Exams: stores the timetable of the last finished job (made from the published
 * class schedule) in scheduling_exams and scheduling_exam_rooms, publishes the exam period
 * and tells each proctor. The timetable is worked out again here (schedExamTimetable()).
 */
function schedActPublishExams(array $in): array
{
    $version = schedLockVersion();
    if ($version['status'] !== 'published') {
        throw new SchedInputError('The class schedule is not published yet: a trial on the draft cannot be published.');
    }
    $job = schedDbRow(
        "SELECT j.id, j.created_at, j.settings_json, p.period, p.max_exams_per_day, s.published_at AS schedule_published_at
           FROM scheduling_solver_jobs j
           JOIN scheduling_exam_periods p ON p.id = j.exam_period_id
           JOIN scheduling_schedules s ON s.id = ?
          WHERE j.job_type = 'exam_timetable' AND j.status = 'done' AND p.term_id = ?
          ORDER BY j.finished_at DESC, j.id DESC
          LIMIT 1",
        [$version['id'], schedDbTermId()]
    );
    if ($job === null) {
        throw new SchedInputError('Generate the exam timetable first.');
    }
    $period = schedExamPeriodLocked((string) $job['period']);
    $name = SCHED_EXAM_PERIOD_NAMES[$job['period']] ?? 'exam';
    if ($period['status'] === 'published') {
        throw new SchedInputError('The ' . $name . ' exams are published already.');
    }
    if ($job['schedule_published_at'] === null || $job['created_at'] < $job['schedule_published_at']) {
        throw new SchedInputError('This timetable was made on the draft. Generate it again from the published schedule, then publish.');
    }
    $s = json_decode((string) ($job['settings_json'] ?? ''), true);
    $tt = schedExamTimetable(schedExamSettings((string) $job['period'], is_array($s) ? $s : [], (int) $job['max_exams_per_day']));
    if (!$tt['exams']) {
        throw new SchedInputError('The timetable has no exams to publish.');
    }
    if ($tt['unplaced']) {
        throw new SchedInputError(count($tt['unplaced']) . ' subject' . (count($tt['unplaced']) === 1 ? ' has' : 's have')
            . ' no exam slot yet (' . implode(', ', $tt['unplaced']) . '). Generate again with a wider time window, more days or more rooms.');
    }

    $idOf = static function (string $sql, array $params, string $what): int {
        $row = schedDbRow($sql, $params);
        if ($row === null) {
            throw new SchedInputError($what . ' is no longer in the database. Generate the timetable again.');
        }
        return (int) $row['id'];
    };
    $termId = schedDbTermId();
    schedDbExec('DELETE FROM scheduling_exams WHERE exam_period_id = ?', [(int) $period['id']]);
    $duties = [];
    foreach ($tt['exams'] as $x) {
        $examId = schedDbInsert('scheduling_exams', [
            'exam_period_id' => (int) $period['id'],
            'subject_id' => $idOf('SELECT id FROM scheduling_subjects WHERE code = ?', [$x['subject']], 'Subject ' . $x['subject']),
            'exam_date' => $x['date'], 'start_time' => $x['start'], 'end_time' => $x['end'],
        ]);
        foreach ($x['sittings'] as $st) {
            schedDbInsert('scheduling_exam_rooms', [
                'exam_id' => $examId,
                'section_id' => $idOf('SELECT id FROM scheduling_sections WHERE term_id = ? AND code = ?', [$termId, $st['section']], 'Section ' . $st['section']),
                'room_id' => $idOf('SELECT id FROM scheduling_rooms WHERE code = ?', [$st['room']], 'Room ' . $st['room']),
                'proctor_faculty_id' => $idOf('SELECT id FROM scheduling_faculty WHERE id = ?', [(int) $st['proctor_id']], 'Proctor ' . $st['proctor']),
            ]);
            $duties[(int) $st['proctor_id']] = ($duties[(int) $st['proctor_id']] ?? 0) + 1;
        }
    }
    $now = schedStamp();
    schedDbExec("UPDATE scheduling_exam_periods SET status = 'published', published_by = ?, published_at = ? WHERE id = ?",
        [schedUserId(), $now, (int) $period['id']]);

    $link = schedModuleUrl('pages/my-teaching-schedule.php');
    foreach ($duties as $tid => $n) {
        $user = schedDbRow('SELECT user_id FROM scheduling_faculty WHERE id = ? AND user_id IS NOT NULL', [$tid]);
        if ($user !== null) {
            schedNotifyUsers([(int) $user['user_id']], 'exam', 'Your ' . $name . ' proctor duties',
                'You proctor ' . $n . ' exam sitting' . ($n === 1 ? '' : 's') . ' of the ' . $name . ' exams. They are in My Schedule and your calendar feed.', $link, true);
        }
    }
    schedNotifyRoles(['superadmin'], 'exam', 'The ' . $name . ' exams are published',
        count($tt['exams']) . ' exams, ' . (int) $tt['sittings'] . ' section sittings, ' . count($duties) . ' proctor' . (count($duties) === 1 ? '' : 's') . ' told their duties.',
        schedModuleUrl('pages/exam-timetable-generator.php'));
    schedDbInsert('sys_integration_events', [
        'event_type' => 'exams.published', 'source_module' => 'scheduling', 'aggregate_type' => 'exam_period', 'aggregate_id' => (int) $period['id'],
        'payload' => json_encode(['exam_period_id' => (int) $period['id'], 'period' => (string) $job['period'], 'job_id' => (int) $job['id'],
                                  'exams' => count($tt['exams']), 'sittings' => (int) $tt['sittings'],
                                  'published_by' => schedUserId(), 'published_at' => $now], JSON_UNESCAPED_SLASHES),
        'created_at' => $now,
    ]);
    return ['message' => 'The ' . $name . ' exams are published: ' . count($tt['exams']) . ' exams, ' . (int) $tt['sittings'] . ' section sittings. '
        . count($duties) . ' proctor' . (count($duties) === 1 ? ' is' : 's are') . ' notified.'];
}
