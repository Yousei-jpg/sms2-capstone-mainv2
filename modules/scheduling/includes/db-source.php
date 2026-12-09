<?php
/**
 * SMS 2 - Class Schedule - database sources (back-end phase, step 2).
 *
 * Each schedDbX() function here returns the SAME array shape as the matching
 * "source" function in page-data.php, read from the tables of
 * database/2026-12-03-scheduling-schema.sql (+ the 2026-12-08 changes).
 *
 * Which one the pages use is a switch, so the sample keeps working until the
 * forms save real data (step 3):
 *   SCHED_DATA_SOURCE = 'sample'   (default) the sample in page-data.php
 *   SCHED_DATA_SOURCE = 'database' these queries
 * Set it in config/local.php (define('SCHED_DATA_SOURCE', 'database');) or with
 * the environment variable SMS2_SCHED_DATA=database.
 *
 * tools/check-db-source.php loads the sample into a scratch database and checks
 * that every schedDbX() returns exactly what the sample function returns.
 *
 * Every result is kept for the rest of the request (schedDbMemo): the derived
 * helpers call the sources many times, and each query to a remote database is slow.
 */
declare(strict_types=1);

/** True when the pages read the database instead of the sample. */
function schedUsesDatabase(): bool
{
    static $on = null;
    if ($on === null) {
        $value = defined('SCHED_DATA_SOURCE') ? (string) SCHED_DATA_SOURCE : (string) getenv('SMS2_SCHED_DATA');
        $on = $value === 'database';
    }
    return $on;
}

/** The shared connection of config/database.php. */
function schedDb(): PDO
{
    if (!function_exists('getDatabaseConnection')) {
        require_once __DIR__ . '/../../../config/database.php';
    }
    return getDatabaseConnection();
}

/**
 * Runs $load once per request and key, then returns the kept result.
 * schedDbForget() empties the store (used by the checker between loads).
 */
function schedDbMemo(string $key, callable $load): mixed
{
    $store = &schedDbMemoStore();
    if (!array_key_exists($key, $store)) {
        $store[$key] = $load();
    }
    return $store[$key];
}

function schedDbForget(): void
{
    $store = &schedDbMemoStore();
    $store = [];
}

function &schedDbMemoStore(): array
{
    static $store = [];
    return $store;
}

/** Rows of a query with optional bound values. */
function schedDbRows(string $sql, array $params = []): array
{
    $stmt = schedDb()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** 'HH:MM:SS' (TIME column) => 'HH:MM'. */
function schedDbTime(?string $time): string
{
    return substr((string) $time, 0, 5);
}

/** DATETIME => 'Y-m-d H:i' (the pages' format), or null. */
function schedDbMinute(?string $datetime): ?string
{
    return $datetime === null ? null : substr($datetime, 0, 16);
}

/** A DECIMAL value as the pages use it: 3.0 => 3 (int), 1.5 => 1.5 (float). */
function schedDbNumber(mixed $value): int|float
{
    $f = (float) $value;
    return $f === floor($f) ? (int) $f : $f;
}

// ================================================================ terms

function schedDbCurrentTerm(): ?array
{
    return schedDbMemo('current_term', static fn(): ?array => schedDbTermRow(
        "SELECT * FROM scheduling_academic_terms WHERE status = 'active' ORDER BY classes_start DESC, id DESC LIMIT 1"
    ));
}

/** Any term by id (P03 shows a closed term read-only), or null. */
function schedDbTermById(int $id): ?array
{
    return schedDbMemo('term_' . $id, static fn(): ?array => schedDbTermRow('SELECT * FROM scheduling_academic_terms WHERE id = ?', [$id]));
}

/** The first term row of a query, in the shape of schedCurrentTerm(). */
function schedDbTermRow(string $sql, array $params = []): ?array
{
    $rows = schedDbRows($sql, $params);
    if (!$rows) {
        return null;
    }
    $t = $rows[0];
    return [
        'id' => (int) $t['id'],
        'academic_year' => (string) $t['academic_year'],
        'semester' => (string) $t['semester'],
        'campus' => (string) ($t['campus'] ?? ''),
        'classes_start' => (string) $t['classes_start'],
        'classes_end' => (string) $t['classes_end'],
        'max_units_full_time' => (float) $t['max_units_full_time'],
        'max_units_part_time' => (float) $t['max_units_part_time'],
        'status' => (string) $t['status'],
    ];
}

/** Id of the open term, or 0 when there is none. */
function schedDbTermId(): int
{
    return (int) (schedDbCurrentTerm()['id'] ?? 0);
}

function schedDbTerms(): array
{
    return schedDbMemo('terms', static fn(): array => array_map(
        static fn(array $t): array => [
            'id' => (int) $t['id'],
            'academic_year' => (string) $t['academic_year'],
            'semester' => (string) $t['semester'],
            'status' => (string) $t['status'],
        ],
        schedDbRows(
            "SELECT id, academic_year, semester, status
               FROM scheduling_academic_terms
              ORDER BY academic_year DESC, FIELD(semester, 'Summer', '2nd', '1st')"
        )
    ));
}

/**
 * The five deadlines of the open term in workflow order. A type with no row
 * comes back with an empty due date (the term setup form fills it in).
 */
function schedDbTermDeadlines(): array
{
    return schedDbDeadlinesOf(schedDbTermId());
}

/** The five deadlines of any term (0 = none saved: every date empty). */
function schedDbDeadlinesOf(int $termId): array
{
    return schedDbMemo('term_deadlines_' . $termId, static function () use ($termId): array {
        $due = [];
        if ($termId) {
            foreach (schedDbRows('SELECT deadline_type, due_date FROM scheduling_term_deadlines WHERE term_id = ?', [$termId]) as $d) {
                $due[$d['deadline_type']] = (string) $d['due_date'];
            }
        }
        $out = [];
        foreach (SCHED_DEADLINE_STEPS as $type => [$phase, $owner]) {
            $date = $due[$type] ?? '';
            $out[] = ['deadline_type' => $type, 'phase' => $phase, 'owner' => $owner, 'due_date' => $date,
                      'status' => schedDeadlineStatus($type, $date)];
        }
        return $out;
    });
}

// ================================================================ time blocks

function schedDbTimeBlockRows(): array
{
    return schedDbMemo('time_blocks', static fn(): array => array_map(
        static fn(array $b): array => [
            'id' => (int) $b['id'],
            'label' => (string) $b['label'],
            'days' => $b['days'] === null ? [] : array_map('intval', explode(',', (string) $b['days'])),
            'start_time' => schedDbTime($b['start_time']),
            'end_time' => schedDbTime($b['end_time']),
            'block_type' => (string) $b['block_type'],
            'is_active' => (int) $b['is_active'],
        ],
        schedDbRows(
            'SELECT b.id, b.label, b.block_type, b.start_time, b.end_time, b.is_active,
                    GROUP_CONCAT(d.day_of_week ORDER BY d.day_of_week) AS days
               FROM scheduling_time_blocks b
               LEFT JOIN scheduling_time_block_days d ON d.time_block_id = b.id
              WHERE b.term_id = ?
              GROUP BY b.id
              ORDER BY b.id',
            [schedDbTermId()]
        )
    ));
}

// ================================================================ rooms

function schedDbRoomTypes(): array
{
    return schedDbMemo('room_types', static fn(): array => array_map(
        static fn(array $r): array => ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name']],
        schedDbRows('SELECT id, code, name FROM scheduling_room_types ORDER BY id')
    ));
}

function schedDbBuildings(): array
{
    return schedDbMemo('buildings', static fn(): array => array_map(
        static fn(array $r): array => ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name']],
        schedDbRows('SELECT id, code, name FROM scheduling_buildings ORDER BY id')
    ));
}

function schedDbRoomRows(): array
{
    return schedDbMemo('rooms', static fn(): array => array_map(
        static fn(array $r): array => [
            'id' => (int) $r['id'],
            'code' => (string) $r['code'],
            'building_id' => (int) $r['building_id'],
            'building' => (string) $r['building'],
            'floor' => (int) $r['floor'],
            'room_type_id' => (int) $r['room_type_id'],
            'room_type' => (string) $r['room_type'],
            'capacity' => (int) $r['capacity'],
            'status' => (string) $r['status'],
            'unavailable_until' => $r['unavailable_until'] === null ? null : (string) $r['unavailable_until'],
            'note' => (string) ($r['note'] ?? ''),
        ],
        schedDbRows(
            'SELECT r.id, r.code, r.building_id, b.name AS building, r.floor, r.room_type_id, t.name AS room_type,
                    r.capacity, r.status, r.unavailable_until, r.note
               FROM scheduling_rooms r
               JOIN scheduling_buildings b ON b.id = r.building_id
               JOIN scheduling_room_types t ON t.id = r.room_type_id
              ORDER BY r.id'
        )
    ));
}

// ================================================================ programs, subjects, curriculum

function schedDbPrograms(): array
{
    return schedDbMemo('programs', static fn(): array => array_column(
        schedDbRows('SELECT code, name FROM scheduling_programs WHERE is_active = 1 ORDER BY id'),
        'name',
        'code'
    ));
}

/** Hours a week: 1 per lecture unit, 3 per lab unit (CHED contact hours). */
function schedDbSubjects(): array
{
    return schedDbMemo('subjects', static function (): array {
        $out = [];
        foreach (schedDbRows(
            'SELECT s.code, s.title, s.lecture_units, s.lab_units, s.kind, t.name AS room_type
               FROM scheduling_subjects s
               LEFT JOIN scheduling_room_types t ON t.id = s.room_type_id
              ORDER BY s.id'
        ) as $s) {
            $out[(string) $s['code']] = [
                'name' => (string) $s['title'],
                'units' => schedDbNumber((float) $s['lecture_units'] + (float) $s['lab_units']),
                'hours' => (float) $s['lecture_units'] + 3 * (float) $s['lab_units'],
                'kind' => (string) $s['kind'],
                'room_type' => (string) ($s['room_type'] ?? ''),
            ];
        }
        return $out;
    });
}

/**
 * program => year level => subject codes, from the subjects given to the open
 * term's sections, in the order they were first given.
 */
function schedDbCurriculum(): array
{
    return schedDbMemo('curriculum', static function (): array {
        $out = [];
        foreach (schedDbRows(
            'SELECT p.code AS program, sec.year_level, s.code AS subject
               FROM scheduling_section_subjects ss
               JOIN scheduling_sections sec ON sec.id = ss.section_id
               JOIN scheduling_programs p ON p.id = sec.program_id
               JOIN scheduling_subjects s ON s.id = ss.subject_id
              WHERE sec.term_id = ?
              GROUP BY p.id, p.code, sec.year_level, s.id, s.code
              ORDER BY p.id, sec.year_level, MIN(ss.id)',
            [schedDbTermId()]
        ) as $r) {
            $out[(string) $r['program']][(int) $r['year_level']][] = (string) $r['subject'];
        }
        return $out;
    });
}

// ================================================================ schedule version

/** Id of the open term's latest schedule version, or 0 when there is none. */
function schedDbScheduleId(): int
{
    return schedDbMemo('schedule_id', static function (): int {
        $rows = schedDbRows(
            'SELECT id FROM scheduling_schedules WHERE term_id = ? ORDER BY version_no DESC LIMIT 1',
            [schedDbTermId()]
        );
        return $rows ? (int) $rows[0]['id'] : 0;
    });
}

/** The working version's number and status (version 1, status none when the term has none). */
function schedDbWorkingVersion(): array
{
    return schedDbMemo('working_version', static function (): array {
        $id = schedDbScheduleId();
        $v = $id ? schedDbRows('SELECT version_no, status FROM scheduling_schedules WHERE id = ?', [$id]) : [];
        return $v ? ['version' => (int) $v[0]['version_no'], 'status' => (string) $v[0]['status']] : ['version' => 1, 'status' => 'none'];
    });
}

/** Every version that was published, newest first. */
function schedDbPublishedVersions(): array
{
    return schedDbMemo('published_versions', static fn(): array => array_map(
        static fn(array $v): array => [
            'term' => schedTermLabel(['academic_year' => (string) $v['academic_year'], 'semester' => (string) $v['semester']], true),
            'term_id' => (int) $v['term_id'],
            'version' => (int) $v['version_no'],
            'published_at' => (string) schedDbMinute($v['published_at']),
            'published_by' => (string) ($v['published_by'] ?? ''),
        ],
        schedDbRows(
            'SELECT s.term_id, t.academic_year, t.semester, s.version_no, s.published_at, u.full_name AS published_by
               FROM scheduling_schedules s
               JOIN scheduling_academic_terms t ON t.id = s.term_id
               LEFT JOIN users u ON u.id = s.published_by
              WHERE s.published_at IS NOT NULL
              ORDER BY s.published_at DESC, s.id DESC'
        )
    ));
}

// ================================================================ sections

function schedDbSectionRows(): array
{
    return schedDbMemo('sections', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT sec.code, p.code AS program, sec.year_level, sec.expected_students, staff.full_name AS assigned_to,
                    sub.status, sub.submitted_at, reviewer.full_name AS reviewed_by, sub.reviewed_at,
                    sub.review_comment, sub.return_reason,
                    (SELECT MAX(e.updated_at) FROM scheduling_schedule_entries e
                       JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
                      WHERE ss.section_id = sec.id AND e.schedule_id = ?) AS rows_updated_at
               FROM scheduling_sections sec
               JOIN scheduling_programs p ON p.id = sec.program_id
               LEFT JOIN users staff ON staff.id = sec.assigned_staff_id
               LEFT JOIN scheduling_section_submissions sub ON sub.section_id = sec.id AND sub.schedule_id = ?
               LEFT JOIN users reviewer ON reviewer.id = sub.reviewed_by
              WHERE sec.term_id = ?
              ORDER BY sec.id",
            [schedDbScheduleId(), schedDbScheduleId(), schedDbTermId()]
        ) as $s) {
            // Last change: the latest of the rows, the submission and the review (null without rows).
            $times = array_filter([$s['rows_updated_at'], $s['submitted_at'], $s['reviewed_at']], static fn($t): bool => $t !== null);
            $out[(string) $s['code']] = [
                'program' => (string) $s['program'],
                'year_level' => (int) $s['year_level'],
                'max_students' => (int) $s['expected_students'],
                'status' => match ($s['status']) {
                    null => 'not_started',
                    'in_progress' => 'draft',
                    default => (string) $s['status'],
                },
                'assigned_to' => $s['assigned_to'] === null ? null : (string) $s['assigned_to'],
                'submitted_at' => schedDbMinute($s['submitted_at']),
                'reviewed_by' => $s['reviewed_by'] === null ? null : (string) $s['reviewed_by'],
                'reviewed_at' => schedDbMinute($s['reviewed_at']),
                'review_comment' => $s['review_comment'] === null ? null : (string) $s['review_comment'],
                'return_reason' => $s['return_reason'] === null ? null : (string) $s['return_reason'],
                'updated_at' => $s['rows_updated_at'] === null ? null : schedDbMinute(max($times)),
            ];
        }
        return $out;
    });
}

// ================================================================ faculty

/**
 * Teachers who can be scheduled, plus any inactive teacher still holding a
 * class in the latest version. load_units = units in that version
 * (scheduling_v_faculty_load). availability = the slots of a submitted (or
 * locked) form for the open term, one entry per run of days with the same
 * hours and kind.
 */
function schedDbTeacherRows(): array
{
    return schedDbMemo('teachers', static function (): array {
        $scheduleId = schedDbScheduleId();
        $termId = schedDbTermId();
        $out = [];
        foreach (schedDbRows(
            "SELECT f.id, TRIM(CONCAT_WS(' ', f.title, f.first_name, f.last_name)) AS name, f.employee_no, d.name AS department,
                    f.employment_type, f.status, COALESCE(l.assigned_units, 0) AS load_units
               FROM scheduling_faculty f
               JOIN scheduling_departments d ON d.id = f.department_id
               LEFT JOIN scheduling_v_faculty_load l ON l.faculty_id = f.id AND l.schedule_id = ?
              WHERE f.status <> 'inactive'
                 OR f.id IN (SELECT faculty_id FROM scheduling_schedule_entries WHERE schedule_id = ? AND faculty_id IS NOT NULL)
              ORDER BY f.id",
            [$scheduleId, $scheduleId]
        ) as $f) {
            $out[(int) $f['id']] = [
                'name' => (string) $f['name'],
                'employee_no' => (string) $f['employee_no'],
                'department' => (string) $f['department'],
                'employment_type' => (string) $f['employment_type'],
                'status' => (string) $f['status'],
                'load_units' => schedDbNumber($f['load_units']),
                'subjects' => [],
                'availability' => [],
            ];
        }
        foreach (schedDbRows(
            'SELECT q.faculty_id, s.code
               FROM scheduling_faculty_qualifications q
               JOIN scheduling_subjects s ON s.id = q.subject_id
              ORDER BY q.faculty_id, s.code'
        ) as $q) {
            if (isset($out[(int) $q['faculty_id']])) {
                $out[(int) $q['faculty_id']]['subjects'][] = (string) $q['code'];
            }
        }
        foreach (schedDbRows(
            "SELECT a.faculty_id, sl.start_time, sl.end_time, sl.kind,
                    GROUP_CONCAT(sl.day_of_week ORDER BY sl.day_of_week) AS days
               FROM scheduling_availability_submissions a
               JOIN scheduling_availability_slots sl ON sl.submission_id = a.id
              WHERE a.term_id = ? AND a.status IN ('submitted', 'locked')
              GROUP BY a.faculty_id, sl.start_time, sl.end_time, sl.kind
              ORDER BY a.faculty_id, MIN(sl.id)",
            [$termId]
        ) as $sl) {
            if (isset($out[(int) $sl['faculty_id']])) {
                $out[(int) $sl['faculty_id']]['availability'][] = [
                    array_map('intval', explode(',', (string) $sl['days'])),
                    schedDbTime($sl['start_time']),
                    schedDbTime($sl['end_time']),
                    (string) $sl['kind'],
                ];
            }
        }
        return $out;
    });
}

// ================================================================ schedule rows

/** Rows of the latest version. A row's block is the block of its meetings. */
function schedDbScheduleRowsSource(): array
{
    return schedDbMemo('schedule_rows', static fn(): array => array_map(
        static fn(array $r): array => [
            'id' => (int) $r['id'],
            'section' => (string) $r['section'],
            'subject' => (string) $r['subject'],
            'teacher_id' => $r['faculty_id'] === null ? null : (int) $r['faculty_id'],
            'room' => (string) ($r['room'] ?? ''),
            'block' => (string) ($r['block'] ?? ''),
            'is_locked' => (bool) $r['is_locked'],
        ],
        schedDbRows(
            'SELECT e.id, sec.code AS section, s.code AS subject, e.faculty_id, r.code AS room, tb.label AS block, e.is_locked
               FROM scheduling_schedule_entries e
               JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
               JOIN scheduling_sections sec ON sec.id = ss.section_id
               JOIN scheduling_subjects s ON s.id = ss.subject_id
               LEFT JOIN scheduling_rooms r ON r.id = e.room_id
               LEFT JOIN (SELECT entry_id, MIN(time_block_id) AS time_block_id
                            FROM scheduling_schedule_entry_meetings GROUP BY entry_id) m ON m.entry_id = e.id
               LEFT JOIN scheduling_time_blocks tb ON tb.id = m.time_block_id
              WHERE e.schedule_id = ?
              ORDER BY e.id',
            [schedDbScheduleId()]
        )
    ));
}

// ================================================================ conflicts

/** Conflict rules about the teacher / the room of the row (they fill teacher_id / room). */
const SCHED_TEACHER_CONFLICTS = ['teacher_overlap', 'faculty_unavailable', 'load_limit', 'missing_qualification', 'outside_preferred_hours'];
const SCHED_ROOM_CONFLICTS = ['room_overlap', 'room_capacity', 'room_type_mismatch', 'room_unavailable', 'room_nearly_full'];

/** Open and accepted conflicts of the latest version's rows (resolved ones are history). */
function schedDbConflictRows(): array
{
    return schedDbMemo('conflicts', static fn(): array => array_map(
        static fn(array $c): array => [
            'id' => (int) $c['id'],
            'type' => (string) $c['type'],
            'entry_id' => (int) $c['entry_id'],
            'other_entry_id' => $c['other_entry_id'] === null ? null : (int) $c['other_entry_id'],
            'teacher_id' => in_array($c['type'], SCHED_TEACHER_CONFLICTS, true) && $c['faculty_id'] !== null ? (int) $c['faculty_id'] : null,
            'room' => in_array($c['type'], SCHED_ROOM_CONFLICTS, true) && $c['room'] !== null ? (string) $c['room'] : null,
            'status' => (string) $c['status'],
            'detail' => (string) $c['detail'],
            'detected_at' => (string) schedDbMinute($c['detected_at']),
            'staff_reason' => $c['staff_reason'] === null ? null : (string) $c['staff_reason'],
            'resolution_note' => $c['resolution_note'] === null ? null : (string) $c['resolution_note'],
            'fixes' => [],
        ],
        schedDbRows(
            "SELECT c.id, c.conflict_type_code AS type, c.entry_id, c.other_entry_id, e.faculty_id, r.code AS room,
                    c.status, c.detail, c.detected_at, c.staff_reason, c.resolution_note
               FROM scheduling_conflicts c
               JOIN scheduling_schedule_entries e ON e.id = c.entry_id
               LEFT JOIN scheduling_rooms r ON r.id = e.room_id
              WHERE e.schedule_id = ? AND c.status IN ('open', 'accepted')
              ORDER BY c.id",
            [schedDbScheduleId()]
        )
    ));
}

/** code => [name, severity]; hard rules first. */
function schedDbConflictTypes(): array
{
    return schedDbMemo('conflict_types', static function (): array {
        $out = [];
        foreach (schedDbRows("SELECT code, name, severity FROM scheduling_conflict_types ORDER BY FIELD(severity, 'hard', 'soft'), name") as $t) {
            $out[(string) $t['code']] = [(string) $t['name'], (string) $t['severity']];
        }
        return $out;
    });
}

/** 'Y-m-d H:i' of the latest version's last full check, '' when it has not run. */
function schedDbLastConflictCheck(): string
{
    return schedDbMemo('last_conflict_check', static function (): string {
        $rows = schedDbRows('SELECT last_conflict_check_at FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()]);
        return (string) schedDbMinute($rows[0]['last_conflict_check_at'] ?? null);
    });
}

// ================================================================ faculty self-service

/** teacher id => [submitted_at, load_preference, note, preferred_subjects in rank order]. */
function schedDbAvailabilitySubmissionRows(): array
{
    return schedDbMemo('availability_submissions', static function (): array {
        $teachers = schedDbTeacherRows();
        $out = [];
        $ids = [];
        foreach (schedDbRows(
            "SELECT id, faculty_id, submitted_at, load_preference, note
               FROM scheduling_availability_submissions
              WHERE term_id = ? AND status IN ('submitted', 'locked')
              ORDER BY faculty_id",
            [schedDbTermId()]
        ) as $a) {
            if (!isset($teachers[(int) $a['faculty_id']])) {
                continue;
            }
            $ids[(int) $a['id']] = (int) $a['faculty_id'];
            $out[(int) $a['faculty_id']] = [
                'submitted_at' => (string) schedDbMinute($a['submitted_at']),
                'load_preference' => (string) $a['load_preference'],
                'note' => (string) ($a['note'] ?? ''),
                'preferred_subjects' => [],
            ];
        }
        if ($ids) {
            foreach (schedDbRows(
                'SELECT p.submission_id, s.code
                   FROM scheduling_subject_preferences p
                   JOIN scheduling_subjects s ON s.id = p.subject_id
                  WHERE p.submission_id IN (' . implode(',', array_keys($ids)) . ')
                  ORDER BY p.submission_id, p.preference_rank'
            ) as $p) {
                $out[$ids[(int) $p['submission_id']]]['preferred_subjects'][] = (string) $p['code'];
            }
        }
        return $out;
    });
}

// ================================================================ special classes

/** Word after the subject code in a special class's title. */
const SCHED_SPECIAL_TITLE_WORDS = ['laboratory' => 'lab', 'makeup' => 'make-up', 'petition' => 'petition', 'irregular' => 'irregular'];

/**
 * Special classes of the open term. group = the section, or "N students"; students = the
 * section's size, else the students listed, else the count given on the petition. One-time
 * meetings give the date; weekly ones none.
 */
function schedDbSpecialClassRows(): array
{
    return schedDbMemo('special_classes', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT sc.id, sc.class_type, sc.status, sc.reason, sc.attachment_path, sc.requested_at, sc.decided_at,
                    sc.review_comment, sc.return_reason, sc.faculty_id, sc.student_count,
                    s.code AS subject, s.title AS subject_name, sec.code AS section, sec.expected_students,
                    r.code AS room, tb.label AS block, m.meeting_date,
                    (SELECT COUNT(*) FROM scheduling_special_class_students st WHERE st.special_class_id = sc.id) AS listed,
                    enc.full_name AS encoder, rev.full_name AS reviewer
               FROM scheduling_special_classes sc
               JOIN scheduling_subjects s ON s.id = sc.subject_id
               LEFT JOIN scheduling_sections sec ON sec.id = sc.section_id
               LEFT JOIN scheduling_rooms r ON r.id = sc.room_id
               LEFT JOIN (SELECT special_class_id, MIN(time_block_id) AS time_block_id, MIN(meeting_date) AS meeting_date
                            FROM scheduling_special_class_meetings GROUP BY special_class_id) m ON m.special_class_id = sc.id
               LEFT JOIN scheduling_time_blocks tb ON tb.id = m.time_block_id
               LEFT JOIN users enc ON enc.id = sc.requested_by
               LEFT JOIN users rev ON rev.id = sc.decided_by
              WHERE sc.term_id = ? AND sc.status IN ('draft', 'pending', 'returned', 'approved')
              ORDER BY sc.id",
            [schedDbTermId()]
        ) as $r) {
            $students = $r['section'] !== null ? (int) $r['expected_students']
                : ((int) $r['listed'] > 0 ? (int) $r['listed'] : (int) ($r['student_count'] ?? 0));
            $out[(int) $r['id']] = [
                'title' => $r['subject'] . ' ' . (SCHED_SPECIAL_TITLE_WORDS[$r['class_type']] ?? $r['class_type']),
                'kind' => (string) $r['class_type'],
                'group' => $r['section'] !== null ? (string) $r['section'] : $students . ' students',
                'students' => $students,
                'subject' => (string) $r['subject'],
                'subject_name' => (string) $r['subject_name'],
                'teacher_id' => $r['faculty_id'] === null ? null : (int) $r['faculty_id'],
                'room' => (string) ($r['room'] ?? ''),
                'block' => (string) ($r['block'] ?? ''),
                'date' => $r['meeting_date'] === null ? null : (string) $r['meeting_date'],
                'encoder' => (string) ($r['encoder'] ?? ''),
                'submitted_at' => $r['status'] === 'draft' ? null : schedDbMinute($r['requested_at']),
                'status' => $r['status'] === 'pending' ? 'submitted' : (string) $r['status'],
                'reason' => (string) $r['reason'],
                'attachment' => $r['attachment_path'] === null ? null : basename((string) $r['attachment_path']),
                'reviewed_by' => $r['reviewer'] === null ? null : (string) $r['reviewer'],
                'reviewed_at' => schedDbMinute($r['decided_at']),
                'review_comment' => $r['review_comment'] === null ? null : (string) $r['review_comment'],
                'return_reason' => $r['return_reason'] === null ? null : (string) $r['return_reason'],
            ];
        }
        return $out;
    });
}

// ================================================================ faculty self-service (2)

/** The signed-in user's teacher record, or 0. */
function schedDbCurrentTeacherId(): int
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return 0;
    }
    return schedDbMemo('current_teacher_' . $userId, static function () use ($userId): int {
        $rows = schedDbRows('SELECT id FROM scheduling_faculty WHERE user_id = ?', [$userId]);
        return $rows ? (int) $rows[0]['id'] : 0;
    });
}

/**
 * Absences whose days touch the open term's classes, with the substitutes
 * assigned so far ('Y-m-d:row id' => teacher id). A leave arrives when it is
 * approved, so approved_at = received_at for leave; a missed class has none.
 */
function schedDbAbsenceRows(): array
{
    return schedDbMemo('absences', static function (): array {
        $term = schedDbCurrentTerm();
        if ($term === null) {
            return [];
        }
        $out = [];
        foreach (schedDbRows(
            "SELECT a.id, a.faculty_id, a.source, a.date_from, a.date_to, a.half_day, a.reason, a.submitted_at, m.entry_id
               FROM scheduling_absence_requests a
               LEFT JOIN scheduling_schedule_entry_meetings m ON m.id = a.meeting_id
              WHERE a.status <> 'cancelled' AND a.date_to >= ? AND a.date_from <= ?
              ORDER BY a.id",
            [$term['classes_start'], $term['classes_end']]
        ) as $a) {
            $received = (string) schedDbMinute($a['submitted_at']);
            $out[(int) $a['id']] = [
                'teacher_id' => (int) $a['faculty_id'],
                'date' => (string) $a['date_from'],
                'date_to' => (string) $a['date_to'],
                'half_day' => $a['half_day'] === 'none' ? null : strtoupper((string) $a['half_day']),
                'source' => (string) $a['source'],
                'entry_id' => $a['entry_id'] === null ? null : (int) $a['entry_id'],
                'category' => SCHED_LEAVE_CATEGORIES[$a['reason']] ?? (string) $a['reason'],
                'received_at' => $received,
                'approved_at' => $a['source'] === 'leave' ? $received : null,
                'substitutes' => [],
            ];
        }
        if ($out) {
            foreach (schedDbRows(
                'SELECT sb.absence_request_id, sb.class_date, m.entry_id, sb.substitute_faculty_id
                   FROM scheduling_substitutions sb
                   JOIN scheduling_schedule_entry_meetings m ON m.id = sb.meeting_id
                  WHERE sb.absence_request_id IN (' . implode(',', array_keys($out)) . ')
                  ORDER BY sb.class_date, sb.id'
            ) as $s) {
                $out[(int) $s['absence_request_id']]['substitutes'][$s['class_date'] . ':' . $s['entry_id']] = (int) $s['substitute_faculty_id'];
            }
        }
        return $out;
    });
}

/**
 * teacher id => [[days, start, end, label]]: the open term's Faculty Management duties
 * (scheduling_faculty_duties, kept by duty.updated), one entry per duty type and hours.
 */
function schedDbFacultyDutyRows(): array
{
    return schedDbMemo('faculty_duties', static function (): array {
        $out = [];
        foreach (schedDbRows(
            'SELECT faculty_id, start_time, end_time, duty_type, GROUP_CONCAT(DISTINCT day_of_week ORDER BY day_of_week) AS days
               FROM scheduling_faculty_duties
              WHERE term_id = ?
              GROUP BY faculty_id, start_time, end_time, duty_type
              ORDER BY faculty_id, MIN(day_of_week), start_time, MIN(id)',
            [schedDbTermId()]
        ) as $d) {
            $out[(int) $d['faculty_id']][] = [array_map('intval', explode(',', (string) $d['days'])),
                schedDbTime($d['start_time']), schedDbTime($d['end_time']), (string) $d['duty_type']];
        }
        return $out;
    });
}

/** teacher id => the 20 latest notices of the teacher's login: [icon, text, at]. */
function schedDbTeacherNoticeRows(): array
{
    return schedDbMemo('teacher_notices', static function (): array {
        $out = [];
        foreach (schedDbRows(
            'SELECT faculty_id, category, title, created_at
               FROM (SELECT f.id AS faculty_id, n.category, n.title, n.created_at,
                            ROW_NUMBER() OVER (PARTITION BY f.id ORDER BY n.created_at DESC, n.id DESC) AS rn
                       FROM scheduling_notifications n
                       JOIN scheduling_faculty f ON f.user_id = n.recipient_user_id) x
              WHERE rn <= 20
              ORDER BY faculty_id, rn'
        ) as $n) {
            $out[(int) $n['faculty_id']][] = [
                'icon' => SCHED_NOTICE_ICONS[$n['category']] ?? 'ti-bell',
                'text' => (string) $n['title'],
                'at' => (string) schedDbMinute($n['created_at']),
            ];
        }
        return $out;
    });
}

// ================================================================ schedule cloning

/**
 * What cloning a closed term would copy: sections and rows per active program of
 * the term's source version, its weekly approved special classes, and the rows that
 * need review. null when the term is not closed or has no version.
 */
function schedDbCloneSource(int $termId): ?array
{
    return schedDbMemo('clone_source_' . $termId, static function () use ($termId): ?array {
        $src = schedDbRows(
            "SELECT s.id FROM scheduling_schedules s
               JOIN scheduling_academic_terms t ON t.id = s.term_id
              WHERE s.term_id = ? AND t.status = 'closed'
              ORDER BY (s.published_at IS NOT NULL) DESC, s.version_no DESC
              LIMIT 1",
            [$termId]
        );
        if (!$src) {
            return null;
        }
        $scheduleId = (int) $src[0]['id'];
        $programs = [];
        foreach (schedDbRows(
            'SELECT p.code,
                    (SELECT COUNT(*) FROM scheduling_sections sec WHERE sec.term_id = ? AND sec.program_id = p.id) AS sections,
                    (SELECT COUNT(*) FROM scheduling_schedule_entries e
                       JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
                       JOIN scheduling_sections sec ON sec.id = ss.section_id
                      WHERE e.schedule_id = ? AND sec.program_id = p.id) AS entries
               FROM scheduling_programs p
              WHERE p.is_active = 1
              ORDER BY p.id',
            [$termId, $scheduleId]
        ) as $p) {
            $programs[(string) $p['code']] = [(int) $p['sections'], (int) $p['entries']];
        }
        $special = (int) schedDbRows(
            "SELECT COUNT(*) AS n FROM scheduling_special_classes sc
              WHERE sc.term_id = ? AND sc.status = 'approved'
                AND NOT EXISTS (SELECT 1 FROM scheduling_special_class_meetings m
                                 WHERE m.special_class_id = sc.id AND m.meeting_date IS NOT NULL)",
            [$termId]
        )[0]['n'];
        $review = [];
        foreach (schedDbRows(
            "SELECT p.code AS program, sec.code AS section, s.code AS subject,
                    f.status AS teacher_status, TRIM(CONCAT_WS(' ', f.title, f.first_name, f.last_name)) AS teacher,
                    r.status AS room_status, r.code AS room, tb.label, tb.start_time, tb.end_time,
                    EXISTS (SELECT 1 FROM scheduling_time_blocks cb
                             WHERE cb.term_id = ? AND cb.label = tb.label AND cb.is_active = 1) AS block_ok
               FROM scheduling_schedule_entries e
               JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
               JOIN scheduling_sections sec ON sec.id = ss.section_id
               JOIN scheduling_programs p ON p.id = sec.program_id
               JOIN scheduling_subjects s ON s.id = ss.subject_id
               LEFT JOIN scheduling_faculty f ON f.id = e.faculty_id
               LEFT JOIN scheduling_rooms r ON r.id = e.room_id
               LEFT JOIN (SELECT entry_id, MIN(time_block_id) AS time_block_id
                            FROM scheduling_schedule_entry_meetings GROUP BY entry_id) m ON m.entry_id = e.id
               LEFT JOIN scheduling_time_blocks tb ON tb.id = m.time_block_id
              WHERE e.schedule_id = ?
              ORDER BY p.id, sec.code, e.id",
            [schedDbTermId(), $scheduleId]
        ) as $r) {
            $reason = match (true) {
                $r['teacher_status'] === 'inactive' => 'Teacher ' . $r['teacher'] . ' is inactive',
                $r['label'] !== null && !(int) $r['block_ok'] => 'Time block ' . $r['label'] . ' ('
                    . schedTimeRange(schedDbTime($r['start_time']), schedDbTime($r['end_time'])) . ') no longer exists',
                $r['room_status'] === 'inactive' => 'Room ' . $r['room'] . ' is inactive',
                default => null,
            };
            if ($reason !== null) {
                $review[] = ['program' => (string) $r['program'], 'section' => (string) $r['section'],
                             'subject' => (string) $r['subject'], 'reason' => $reason];
            }
        }
        return ['programs' => $programs, 'special' => $special, 'review' => $review];
    });
}

function schedDbLastClone(): ?array
{
    return schedDbMemo('last_clone', static function (): ?array {
        $termId = schedDbTermId();
        $rows = schedDbRows(
            'SELECT s.created_at, u.full_name AS created_by, src.term_id AS from_term_id
               FROM scheduling_schedules s
               JOIN scheduling_schedules src ON src.id = s.cloned_from_schedule_id
               LEFT JOIN users u ON u.id = s.created_by
              WHERE s.term_id = ?
              ORDER BY s.created_at DESC, s.id DESC
              LIMIT 1',
            [$termId]
        );
        if (!$rows) {
            return null;
        }
        $c = $rows[0];
        return [
            'from_term_id' => (int) $c['from_term_id'],
            'at' => (string) schedDbMinute($c['created_at']),
            'by' => (string) ($c['created_by'] ?? ''),
            'new_sections' => array_map('strval', array_column(schedDbRows(
                'SELECT code FROM scheduling_sections
                  WHERE term_id = ? AND code NOT IN (SELECT code FROM scheduling_sections WHERE term_id = ?)
                  ORDER BY id',
                [$termId, (int) $c['from_term_id']]
            ), 'code')),
        ];
    });
}

// ================================================================ exams

function schedDbExamPeriods(): array
{
    return schedDbMemo('exam_periods', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT period, start_date, end_date FROM scheduling_exam_periods
              WHERE term_id = ? ORDER BY FIELD(period, 'prelim', 'midterm', 'prefinal', 'final')",
            [schedDbTermId()]
        ) as $p) {
            $out[(string) $p['period']] = ['name' => SCHED_EXAM_PERIOD_NAMES[$p['period']] ?? ucfirst((string) $p['period']),
                                           'from' => (string) $p['start_date'], 'to' => (string) $p['end_date']];
        }
        return $out;
    });
}

function schedDbExamJob(): ?array
{
    return schedDbMemo('exam_job', static function (): ?array {
        $rows = schedDbRows(
            "SELECT j.id, j.finished_at, TIMESTAMPDIFF(SECOND, j.started_at, j.finished_at) AS seconds, j.settings_json,
                    p.period, p.published_at, p.max_exams_per_day,
                    EXISTS (SELECT 1 FROM scheduling_schedules s
                             WHERE s.term_id = p.term_id AND s.published_at IS NOT NULL AND s.published_at <= j.created_at) AS on_published
               FROM scheduling_solver_jobs j
               JOIN scheduling_exam_periods p ON p.id = j.exam_period_id
              WHERE j.job_type = 'exam_timetable' AND j.status = 'done' AND p.term_id = ?
              ORDER BY j.finished_at DESC, j.id DESC
              LIMIT 1",
            [schedDbTermId()]
        );
        if (!$rows) {
            return null;
        }
        $j = $rows[0];
        $s = json_decode((string) ($j['settings_json'] ?? ''), true);
        $s = is_array($s) ? $s : [];
        return [
            'job_id' => (int) $j['id'],
            'finished_at' => (string) schedDbMinute($j['finished_at']),
            'seconds' => (int) ($j['seconds'] ?? 0),
            'on' => (int) $j['on_published'] ? 'published' : 'draft',
            'published_at' => schedDbMinute($j['published_at']),
            'settings' => schedExamSettings((string) $j['period'], $s, $j['max_exams_per_day'] !== null ? (int) $j['max_exams_per_day'] : null),
        ];
    });
}

/** The newest exam timetable job of the open term that is still queued or running (P14 shows it as running). */
function schedDbExamJobPending(): ?array
{
    return schedDbMemo('exam_job_pending', static function (): ?array {
        $rows = schedDbRows(
            "SELECT j.id, j.status, j.created_at, j.started_at, j.settings_json, p.period, p.max_exams_per_day
               FROM scheduling_solver_jobs j
               JOIN scheduling_exam_periods p ON p.id = j.exam_period_id
              WHERE j.job_type = 'exam_timetable' AND j.status IN ('queued', 'running') AND p.term_id = ?
              ORDER BY j.created_at DESC, j.id DESC
              LIMIT 1",
            [schedDbTermId()]
        );
        if (!$rows) {
            return null;
        }
        $j = $rows[0];
        return [
            'job_id' => (int) $j['id'],
            'status' => (string) $j['status'],
            'period' => (string) $j['period'],
            'created_at' => (string) schedDbMinute($j['created_at']),
            'started_at' => schedDbMinute($j['started_at']),
            'settings' => schedExamSettings((string) $j['period'], is_array($s = json_decode((string) ($j['settings_json'] ?? ''), true)) ? $s : [], (int) $j['max_exams_per_day']),
        ];
    });
}

// ================================================================ calendar

function schedDbCalendarFeed(int $teacherId): ?array
{
    return schedDbMemo('calendar_feed_' . $teacherId, static function () use ($teacherId): ?array {
        $rows = schedDbRows(
            "SELECT t.token_hint, t.created_at, t.last_used_at, t.include_substitute, t.include_proctor, t.include_room_section
               FROM scheduling_calendar_tokens t
               JOIN scheduling_faculty f ON f.user_id = t.user_id
              WHERE f.id = ? AND t.scope = 'faculty' AND t.revoked_at IS NULL
              ORDER BY t.created_at DESC, t.id DESC
              LIMIT 1",
            [$teacherId]
        );
        if (!$rows) {
            return null;
        }
        $t = $rows[0];
        return [
            'token_hint' => (string) $t['token_hint'],
            'created_at' => (string) schedDbMinute($t['created_at']),
            'last_used_at' => schedDbMinute($t['last_used_at']),
            'include' => ['classes' => true, 'substitute' => (bool) $t['include_substitute'],
                          'proctor' => (bool) $t['include_proctor'], 'room_section' => (bool) $t['include_room_section']],
        ];
    });
}

function schedDbProctorDuties(int $teacherId): array
{
    return schedDbMemo('proctor_duties_' . $teacherId, static function () use ($teacherId): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT er.id, x.exam_date, x.start_time, x.end_time, p.period, s.code AS subject, s.title AS subject_name,
                    sec.code AS section, r.code AS room
               FROM scheduling_exam_rooms er
               JOIN scheduling_exams x ON x.id = er.exam_id
               JOIN scheduling_exam_periods p ON p.id = x.exam_period_id
               JOIN scheduling_subjects s ON s.id = x.subject_id
               JOIN scheduling_sections sec ON sec.id = er.section_id
               JOIN scheduling_rooms r ON r.id = er.room_id
              WHERE er.proctor_faculty_id = ? AND p.term_id = ? AND p.status = 'published'
              ORDER BY x.exam_date, x.start_time, er.id",
            [$teacherId, schedDbTermId()]
        ) as $x) {
            $out[] = ['exam_room_id' => (int) $x['id'], 'date' => (string) $x['exam_date'],
                      'start' => schedDbTime($x['start_time']), 'end' => schedDbTime($x['end_time']),
                      'exam' => SCHED_EXAM_PERIOD_NAMES[$x['period']] ?? ucfirst((string) $x['period']),
                      'subject' => (string) $x['subject'], 'subject_name' => (string) $x['subject_name'],
                      'section' => (string) $x['section'], 'room' => (string) $x['room']];
        }
        return $out;
    });
}

// ================================================================ setup checklist and Auto-Assign

function schedDbSetupChecklist(): array
{
    return schedDbMemo('setup_checklist', static function (): array {
        $count = static fn(string $sql, array $params = []): int => (int) schedDbRows($sql, $params)[0]['n'];
        $clone = schedDbLastClone();
        $detail = null;
        if ($clone !== null) {
            $from = null;
            foreach (schedDbTerms() as $t) {
                if ($t['id'] === $clone['from_term_id']) {
                    $from = $t;
                }
            }
            $detail = ($from ? str_replace(' · ', ' ', schedTermLabel($from, true)) : 'Last term')
                . ' cloned as drafts · ' . date('j M', strtotime($clone['at']));
        }
        $blocks = $count('SELECT COUNT(*) AS n FROM scheduling_time_blocks WHERE term_id = ? AND is_active = 1', [schedDbTermId()]);
        $rooms = $count("SELECT COUNT(*) AS n FROM scheduling_rooms WHERE status = 'available'");
        return [
            ['task' => 'Time blocks', 'done' => $blocks > 0, 'page' => 'time-block-customizer', 'page_label' => 'Time Block Customizer', 'detail' => null],
            ['task' => 'Rooms', 'done' => $rooms > 0, 'page' => 'room-management', 'page_label' => 'Room Management', 'detail' => null],
            ['task' => 'Clone last term', 'done' => $clone !== null, 'page' => 'schedule-cloning-tool', 'page_label' => 'Schedule Cloning Tool', 'detail' => $detail],
        ];
    });
}

/**
 * The latest finished Auto-Assign job of the working version. Its result_payload (written by
 * the solver) holds the counts and the proposed rows as ids:
 *   {"rows_total": 26, "proposed": 24, "locked_kept": 2, "hard": 0, "soft": 3,
 *    "rows": [{"section_subject_id": 1, "faculty_id": 4, "room_id": 3, "time_block_id": 2,
 *              "result": "proposed" | "soft" | "locked"}, …],
 *    "unplaced": [{"section": "BSIT-41006", "subject": "IT303", "reason": "…"}, …]}
 * A row whose section subject, room or block no longer exists is left out.
 */
function schedDbAutoAssignProposal(): ?array
{
    return schedDbMemo('auto_assign', static function (): ?array {
        $jobs = schedDbRows(
            "SELECT id, finished_at, TIMESTAMPDIFF(SECOND, started_at, finished_at) AS seconds, result_payload
               FROM scheduling_solver_jobs
              WHERE job_type = 'auto_assign' AND status = 'done' AND schedule_id = ?
              ORDER BY finished_at DESC, id DESC
              LIMIT 1",
            [schedDbScheduleId()]
        );
        if (!$jobs) {
            return null;
        }
        $j = $jobs[0];
        $p = json_decode((string) ($j['result_payload'] ?? ''), true);
        $p = is_array($p) ? $p : [];
        $sectionSubject = [];
        foreach (schedDbRows(
            'SELECT ss.id, sec.code AS section, s.code AS subject
               FROM scheduling_section_subjects ss
               JOIN scheduling_sections sec ON sec.id = ss.section_id
               JOIN scheduling_subjects s ON s.id = ss.subject_id
              WHERE sec.term_id = ?',
            [schedDbTermId()]
        ) as $r) {
            $sectionSubject[(int) $r['id']] = [(string) $r['section'], (string) $r['subject']];
        }
        $rooms = array_column(schedDbRows('SELECT id, code FROM scheduling_rooms'), 'code', 'id');
        $blocks = array_column(schedDbRows('SELECT id, label FROM scheduling_time_blocks WHERE term_id = ?', [schedDbTermId()]), 'label', 'id');
        $rows = [];
        foreach (is_array($p['rows'] ?? null) ? $p['rows'] : [] as $r) {
            $ss = $sectionSubject[(int) ($r['section_subject_id'] ?? 0)] ?? null;
            $room = $rooms[(int) ($r['room_id'] ?? 0)] ?? null;
            $block = $blocks[(int) ($r['time_block_id'] ?? 0)] ?? null;
            if ($ss === null || $room === null || $block === null) {
                continue;
            }
            $rows[] = [$ss[0], $ss[1], (int) ($r['faculty_id'] ?? 0), (string) $room, (string) $block, (string) ($r['result'] ?? 'proposed')];
        }
        return [
            'job_id' => (int) $j['id'],
            'finished_at' => (string) schedDbMinute($j['finished_at']),
            'seconds' => (int) ($j['seconds'] ?? 0),
            'sections' => array_map('strval', array_column(schedDbRows(
                'SELECT sec.code FROM scheduling_solver_job_sections js
                   JOIN scheduling_sections sec ON sec.id = js.section_id
                  WHERE js.job_id = ?
                  ORDER BY sec.code',
                [(int) $j['id']]
            ), 'code')),
            'rows_total' => (int) ($p['rows_total'] ?? count($rows)),
            'proposed' => (int) ($p['proposed'] ?? 0),
            'locked_kept' => (int) ($p['locked_kept'] ?? 0),
            'hard' => (int) ($p['hard'] ?? 0),
            'soft' => (int) ($p['soft'] ?? 0),
            'rows' => $rows,
            'unplaced' => array_values(array_map(
                static fn(array $u): array => [(string) ($u['section'] ?? ''), (string) ($u['subject'] ?? ''), (string) ($u['reason'] ?? '')],
                array_filter(is_array($p['unplaced'] ?? null) ? $p['unplaced'] : [], 'is_array'))),
        ];
    });
}

// ================================================================ history (closed rooms, closed terms, reviews)

/** Room groups of scheduling_term_room_use, as the dashboards name them. */
const SCHED_ROOM_GROUP_NAMES = ['computer_lab' => 'Computer labs', 'lecture' => 'Lecture rooms', 'other' => 'Other rooms'];

function schedDbRoomClosureHistory(): array
{
    return schedDbMemo('room_closure_history', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT r.code, COUNT(*) AS n
               FROM scheduling_conflicts c
               JOIN scheduling_rooms r ON r.id = c.room_id
               JOIN scheduling_schedule_entries e ON e.id = c.entry_id
              WHERE c.conflict_type_code = 'room_unavailable' AND e.schedule_id = ? AND r.status <> 'available'
              GROUP BY r.id, r.code
              ORDER BY r.code",
            [schedDbScheduleId()]
        ) as $r) {
            $out[(string) $r['code']] = (int) $r['n'];
        }
        return $out;
    });
}

function schedDbRoomUseHistory(): array
{
    return schedDbMemo('room_use_history', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT u.term_id, u.room_group, u.booked_hours, u.open_hours,
                    (SELECT COUNT(*) FROM scheduling_sections s WHERE s.term_id = u.term_id) AS sections
               FROM scheduling_term_room_use u
               JOIN scheduling_academic_terms t ON t.id = u.term_id
              WHERE t.status = 'closed'
              ORDER BY u.term_id, u.room_group"
        ) as $r) {
            $tid = (int) $r['term_id'];
            $out[$tid] ??= ['sections' => (int) $r['sections'], 'groups' => []];
            $out[$tid]['groups'][SCHED_ROOM_GROUP_NAMES[$r['room_group']]] = [schedDbNumber($r['booked_hours']), schedDbNumber($r['open_hours'])];
        }
        return $out;
    });
}

function schedDbReturnStats(): array
{
    return schedDbMemo('return_stats', static function (): array {
        $term = schedDbCurrentTerm();
        if ($term === null) {
            return ['label' => '', 'reviewed' => 0, 'returned' => 0, 'avg_review_days' => null, 'reasons' => []];
        }
        $y = (int) substr((string) $term['academic_year'], 0, 4) - 1;
        $year = $y . '-' . ($y + 1);
        $from = 'FROM scheduling_section_reviews r
                 JOIN scheduling_section_submissions s ON s.id = r.submission_id
                 JOIN scheduling_schedules sch ON sch.id = s.schedule_id
                 JOIN scheduling_academic_terms t ON t.id = sch.term_id
                WHERE t.academic_year = ?';
        $all = schedDbRows(
            "SELECT COUNT(*) AS reviewed, COALESCE(SUM(r.decision = 'returned'), 0) AS returned,
                    AVG(TIMESTAMPDIFF(SECOND, r.submitted_at, r.reviewed_at)) AS seconds
             $from",
            [$year]
        )[0];
        $reasons = [];
        foreach (schedDbRows(
            "SELECT r.return_reason, COUNT(*) AS n $from AND r.decision = 'returned'
              GROUP BY r.return_reason
              ORDER BY n DESC, r.return_reason",
            [$year]
        ) as $r) {
            $reasons[(string) $r['return_reason']] = (int) $r['n'];
        }
        return [
            'label' => 'AY ' . $year,
            'reviewed' => (int) $all['reviewed'],
            'returned' => (int) $all['returned'],
            'avg_review_days' => $all['seconds'] === null ? null : round((float) $all['seconds'] / 86400, 1),
            'reasons' => $reasons,
        ];
    });
}

// ================================================================ Super Admin dashboard (system tables)

/** The module's roles the dashboard counts, in the order it lists them. */
const SCHED_DASHBOARD_ROLES = ['superadmin', 'sms_admin', 'academic_officer', 'staff', 'faculty'];

/** Activity-log actions of signing in and out (not counted as actions by role). */
const SCHED_SIGN_IN_ACTIONS = ['login', 'logout', 'login_failed', 'lockout'];

/** 'Y-m-d 00:00:00' of the day $days before today (negative = after). */
function schedDbDayStart(int $days): string
{
    return date('Y-m-d', strtotime(schedToday() . ' ' . ($days >= 0 ? '-' : '+') . abs($days) . ' days')) . ' 00:00:00';
}

function schedDbAccountCounts(): array
{
    return schedDbMemo('account_counts', static function (): array {
        $out = array_fill_keys(SCHED_DASHBOARD_ROLES, 0);
        foreach (schedDbRows(
            "SELECT role_key, COUNT(*) AS n FROM users
              WHERE status = 'active' AND role_key IN (" . implode(', ', array_fill(0, count(SCHED_DASHBOARD_ROLES), '?')) . ')
              GROUP BY role_key',
            SCHED_DASHBOARD_ROLES
        ) as $r) {
            $out[(string) $r['role_key']] = (int) $r['n'];
        }
        return $out;
    });
}

function schedDbSignInsPerDay(): array
{
    return schedDbMemo('sign_ins_per_day', static function (): array {
        $out = [];
        for ($i = 13; $i >= 0; $i--) {
            $out[substr(schedDbDayStart($i), 0, 10)] = 0;
        }
        foreach (schedDbRows(
            "SELECT DATE(created_at) AS d, COUNT(*) AS n FROM activity_logs
              WHERE action = 'login' AND created_at >= ? AND created_at < ?
              GROUP BY DATE(created_at)",
            [schedDbDayStart(13), schedDbDayStart(-1)]
        ) as $r) {
            $out[(string) $r['d']] = (int) $r['n'];
        }
        return $out;
    });
}

function schedDbAuditCountsByRole(): array
{
    return schedDbMemo('audit_counts_by_role', static function (): array {
        $out = [];
        foreach (schedDbRows(
            'SELECT role_key, COUNT(*) AS n FROM activity_logs
              WHERE created_at >= ? AND created_at < ?
                AND role_key IN (' . implode(', ', array_fill(0, count(SCHED_DASHBOARD_ROLES), '?')) . ')
                AND action NOT IN (' . implode(', ', array_fill(0, count(SCHED_SIGN_IN_ACTIONS), '?')) . ')
              GROUP BY role_key
              ORDER BY n DESC, role_key',
            array_merge([schedDbDayStart(6), schedDbDayStart(-1)], SCHED_DASHBOARD_ROLES, SCHED_SIGN_IN_ACTIONS)
        ) as $r) {
            $out[(string) $r['role_key']] = (int) $r['n'];
        }
        return $out;
    });
}

function schedDbFailedSignIns(): array
{
    return schedDbMemo('failed_sign_ins', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT MAX(l.created_at) AS at, u.email, SUM(l.action = 'login_failed') AS attempts, MAX(l.action = 'lockout') AS locked
               FROM activity_logs l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE l.action IN ('login_failed', 'lockout') AND l.created_at >= ? AND l.created_at < ?
              GROUP BY l.user_id, u.email, DATE(l.created_at)
             HAVING attempts > 0
              ORDER BY at DESC, l.user_id",
            [schedDbDayStart(6), schedDbDayStart(-1)]
        ) as $r) {
            $out[] = ['at' => (string) schedDbMinute($r['at']), 'account' => (string) ($r['email'] ?? 'Unknown account'),
                      'attempts' => (int) $r['attempts'], 'locked' => (bool) (int) $r['locked']];
        }
        return $out;
    });
}

function schedDbAccountRequests(): array
{
    return schedDbMemo('account_requests', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT r.created_at, u.email FROM password_reset_requests r
               JOIN users u ON u.id = r.user_id
              WHERE r.status = 'pending'
              ORDER BY r.created_at, r.id"
        ) as $r) {
            $out[] = ['type' => 'Password reset', 'for' => (string) $r['email'], 'at' => (string) schedDbMinute($r['created_at']), 'forwarded' => false];
        }
        return $out;
    });
}

// ================================================================ AI models (P26, dashboards)

/**
 * What each model is (not data): names, its simple rule, what it predicts, where its data comes
 * from, the methods the Train form offers (first = recommended), and the rows below which it
 * shows Low data. check-db-source.php checks this against the sample.
 */
const SCHED_AI_MODEL_INFO = [
    'demand' => ['name' => 'Section demand forecast', 'short' => 'Demand', 'rule' => 'Same term last year', 'rows_recommended' => 100,
                 'predicts' => 'How many sections each program needs next term, with a likely range',
                 'source' => 'Registrar enrolment counts (CSV import), then each closed term',
                 'methods' => ['Gradient boosting', 'Random forest', 'Linear regression']],
    'teacher_match' => ['name' => 'Teacher match recommender', 'short' => 'Teacher match', 'rule' => 'Qualified + lowest load', 'rows_recommended' => 1000,
                        'predicts' => 'The best 3 teachers for a subject row, with a match %',
                        'source' => 'Faculty Management Teaching History, then each closed term',
                        'methods' => ['Gradient boosting', 'Random forest', 'Logistic regression']],
    'return_risk' => ['name' => 'Return-risk prediction', 'short' => 'Return risk', 'rule' => 'Chance level', 'rows_recommended' => 1000,
                      'predicts' => 'Chance the Academic Officer returns a submitted section, with the main reason',
                      'source' => 'Every review in SMS 2 (added automatically)',
                      'methods' => ['Logistic regression', 'Gradient boosting']],
    'substitute' => ['name' => 'Substitute recommender', 'short' => 'Substitute', 'rule' => 'Free + qualified + lowest load', 'rows_recommended' => 100,
                     'predicts' => 'The best 3 substitutes for each class of an absent teacher',
                     'source' => 'Academic Affairs substitute log, then every coverage in SMS 2',
                     'methods' => ['Gradient boosting', 'Random forest', 'Logistic regression']],
];

/**
 * Every version of every model, newest first per model: model_key => rows. Joined with the
 * name of the Super Admin who trained it.
 */
function schedDbAiVersions(): array
{
    return schedDbMemo('ai_versions', static function (): array {
        $out = array_fill_keys(array_keys(SCHED_AI_MODEL_INFO), []);
        foreach (schedDbRows(
            'SELECT m.*, u.full_name AS trained_by_name
               FROM scheduling_ai_models m
               LEFT JOIN users u ON u.id = m.trained_by
              ORDER BY m.model_key, m.version DESC'
        ) as $r) {
            $out[(string) $r['model_key']][] = $r;
        }
        return $out;
    });
}

/**
 * The version a model shows: the active one; with none active, the newest that was in use
 * (previous or retired), else the newest. null = never trained.
 */
function schedDbAiShownVersion(string $model): ?array
{
    $versions = schedDbAiVersions()[$model] ?? [];
    foreach ($versions as $v) {
        if ($v['status'] === 'active') {
            return $v;
        }
    }
    foreach ($versions as $v) {
        if ($v['status'] !== 'candidate') {
            return $v;
        }
    }
    return $versions[0] ?? null;
}

/** Id of a model's active version, or 0 when the model is switched off. */
function schedDbAiActiveId(string $model): int
{
    $v = schedDbAiShownVersion($model);
    return $v !== null && $v['status'] === 'active' ? (int) $v['id'] : 0;
}

function schedDbAiModels(): array
{
    return schedDbMemo('ai_models', static function (): array {
        $out = [];
        foreach (SCHED_AI_MODEL_INFO as $key => $info) {
            $v = schedDbAiShownVersion($key);
            $out[$key] = [
                'name' => $info['name'], 'short' => $info['short'],
                'version' => (int) ($v['version'] ?? 0),
                'status' => $v === null ? 'none' : ($v['status'] === 'active' ? 'active' : 'off'),
                'metric' => (string) ($v['metric'] ?? ($key === 'demand' ? 'off_by' : ($key === 'return_risk' ? 'auc' : 'top3'))),
                'score' => schedDbNumber($v['score'] ?? 0), 'rule_score' => schedDbNumber($v['rule_score'] ?? 0),
                'rule' => $info['rule'], 'method' => (string) ($v['method'] ?? $info['methods'][0]),
                'rows' => (int) ($v['row_count'] ?? 0), 'rows_recommended' => $info['rows_recommended'],
                'predicts' => $info['predicts'],
            ];
        }
        return $out;
    });
}

/** A JSON column as an array ([] when empty or not an array). */
function schedDbJson(?string $json): array
{
    $v = json_decode((string) $json, true);
    return is_array($v) ? $v : [];
}

/**
 * Details of each model for P26. The Train form's data choices come from the training data the
 * Python service holds (imported enrolment, Teaching History, the substitute log): the API phase
 * adds them, so the list is empty in database mode until then.
 */
function schedDbAiModelDetails(): array
{
    return schedDbMemo('ai_model_details', static function (): array {
        $out = [];
        foreach (SCHED_AI_MODEL_INFO as $key => $info) {
            $v = schedDbAiShownVersion($key);
            $versions = [];
            foreach (schedDbAiVersions()[$key] as $r) {
                $versions[] = ['version' => (int) $r['version'], 'trained_at' => substr((string) $r['trained_at'], 0, 10),
                               'by' => (string) ($r['trained_by_name'] ?? ''), 'terms' => (int) $r['term_count'],
                               'score' => schedDbNumber($r['score']), 'status' => (string) $r['status']];
            }
            $out[$key] = [
                'library' => (string) ($v['library'] ?? 'scikit-learn'),
                'data' => (string) ($v['data_range'] ?? 'no training data yet'),
                'source' => $info['source'],
                'test_term' => (string) ($v['test_term'] ?? ''),
                'test' => schedDbJson($v['test_results_json'] ?? null),
                'drivers' => schedDbJson($v['drivers_json'] ?? null),
                'versions' => $versions,
                'train' => ['data' => [], 'methods' => $info['methods']],
            ];
        }
        return $out;
    });
}

/**
 * Training jobs (job type ai_training), newest first. The job's settings_json holds the method;
 * its result_payload the measures and the fair share:
 *   {"measures": [{"label": …, "rule": 58, "active": 81, "new": 83, "unit": "%"}, …], "fair_share": 6}
 * decision: null while the version it made is a candidate; activated or kept after the Super Admin chose.
 */
function schedDbAiTrainingJobs(): array
{
    return schedDbMemo('ai_training_jobs', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT j.id, j.model_key, j.status, j.started_at, j.finished_at, j.settings_json, j.result_payload,
                    u.full_name AS requested_by, m.version, m.status AS version_status, m.activated_at, m.test_term
               FROM scheduling_solver_jobs j
               LEFT JOIN users u ON u.id = j.requested_by
               LEFT JOIN scheduling_ai_models m ON m.training_job_id = j.id
              WHERE j.job_type = 'ai_training'
              ORDER BY j.created_at DESC, j.id DESC
              LIMIT 20"
        ) as $j) {
            $settings = schedDbJson($j['settings_json']);
            $result = schedDbJson($j['result_payload']);
            $out[] = [
                'job_id' => (int) $j['id'], 'model' => (string) $j['model_key'], 'version' => (int) ($j['version'] ?? 0),
                'status' => $j['status'] === 'done' ? 'finished' : (string) $j['status'],
                'started_at' => (string) schedDbMinute($j['started_at']), 'finished_at' => (string) schedDbMinute($j['finished_at']),
                'by' => (string) ($j['requested_by'] ?? ''), 'method' => (string) ($settings['method'] ?? ''),
                'test_term' => (string) ($j['test_term'] ?? ($settings['test_term'] ?? '')),
                'decision' => $j['version'] === null || $j['version_status'] === 'candidate' ? null
                    : ($j['activated_at'] !== null ? 'activated' : 'kept'),
                'measures' => is_array($result['measures'] ?? null) ? $result['measures'] : [],
                'fair_share' => schedDbNumber($result['fair_share'] ?? 0),
            ];
        }
        return $out;
    });
}

// ================================================================ AI predictions

/**
 * Next term's section forecast: the active demand version's predictions per program (target
 * type program). The term is the regular term after the open one (1st → 2nd; 2nd and Summer →
 * the next year's 1st); same_term_last_year = that semester's closed term one year earlier.
 */
function schedDbSectionForecast(): array
{
    return schedDbMemo('section_forecast', static function (): array {
        $open = schedDbCurrentTerm();
        $term = null;
        $last = null;
        if ($open !== null) {
            $y = (int) substr((string) $open['academic_year'], 0, 4);
            $term = $open['semester'] === '1st'
                ? ['academic_year' => $open['academic_year'], 'semester' => '2nd']
                : ['academic_year' => ($y + 1) . '-' . ($y + 2), 'semester' => '1st'];
            $ty = (int) substr($term['academic_year'], 0, 4) - 1;
            foreach (schedDbTerms() as $t) {
                if ($t['academic_year'] === $ty . '-' . ($ty + 1) && $t['semester'] === $term['semester'] && $t['status'] === 'closed') {
                    $last = $t['id'];
                }
            }
        }
        $programs = [];
        foreach (schedDbRows(
            "SELECT p.code, pr.score, pr.range_low, pr.range_high
               FROM scheduling_ai_predictions pr
               JOIN scheduling_programs p ON p.id = pr.target_id
              WHERE pr.model_id = ? AND pr.target_type = 'program' AND p.is_active = 1
              ORDER BY p.id",
            [schedDbAiActiveId('demand')]
        ) as $r) {
            $p = (int) round((float) $r['score']);
            $programs[(string) $r['code']] = [$p, (int) round((float) ($r['range_low'] ?? $p)), (int) round((float) ($r['range_high'] ?? $p))];
        }
        return ['term' => $term, 'same_term_last_year' => $last, 'model' => 'demand', 'programs' => $programs];
    });
}

/** Return risk of the working version's sections (target type section_submission), riskiest first. */
function schedDbReturnRiskScores(): array
{
    return schedDbMemo('return_risk_scores', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT sec.code, pr.score
               FROM scheduling_ai_predictions pr
               JOIN scheduling_section_submissions sub ON sub.id = pr.target_id
               JOIN scheduling_sections sec ON sec.id = sub.section_id
              WHERE pr.model_id = ? AND pr.target_type = 'section_submission' AND sub.schedule_id = ?
              ORDER BY pr.score DESC, sec.code",
            [schedDbAiActiveId('return_risk'), schedDbScheduleId()]
        ) as $r) {
            $out[(string) $r['code']] = (int) round((float) $r['score']);
        }
        return $out;
    });
}

/**
 * The active teacher-match version's candidates per empty row (target type section_subject,
 * change 23): "section|subject" => [[teacher id, match %, terms taught], …] best first. Terms
 * taught come with the prediction (reasons_json.terms_taught, from Teaching History).
 */
function schedDbTeacherCandidates(): array
{
    return schedDbMemo('teacher_candidates', static function (): array {
        $out = [];
        foreach (schedDbRows(
            "SELECT sec.code AS section, s.code AS subject, pr.faculty_id, pr.score, pr.reasons_json
               FROM scheduling_ai_predictions pr
               JOIN scheduling_section_subjects ss ON ss.id = pr.target_id
               JOIN scheduling_sections sec ON sec.id = ss.section_id
               JOIN scheduling_subjects s ON s.id = ss.subject_id
              WHERE pr.model_id = ? AND pr.target_type = 'section_subject' AND sec.term_id = ? AND pr.faculty_id IS NOT NULL
              ORDER BY pr.rank_no, pr.score DESC, pr.id",
            [schedDbAiActiveId('teacher_match'), schedDbTermId()]
        ) as $r) {
            $out[$r['section'] . '|' . $r['subject']][] = [(int) $r['faculty_id'], (int) round((float) $r['score']),
                                                           (int) (schedDbJson($r['reasons_json'])['terms_taught'] ?? 0)];
        }
        return $out;
    });
}

/** Teacher suggestions for every empty row the model ranked, in the order of the empty rows. */
function schedDbTeacherSuggestions(): array
{
    return schedDbMemo('teacher_suggestions', static function (): array {
        $cand = schedDbTeacherCandidates();
        $out = [];
        foreach (schedUnassignedRows() as $u) {
            if (isset($cand[$u['section'] . '|' . $u['subject']])) {
                $out[] = ['section' => $u['section'], 'subject' => $u['subject'], 'candidates' => $cand[$u['section'] . '|' . $u['subject']]];
            }
        }
        return $out;
    });
}

/**
 * Best match % per subject of the empty rows: the highest top candidate among the subject's
 * empty rows; null = the model ranked nobody (no qualified teacher within the unit limit).
 */
function schedDbTeacherMatchBest(): array
{
    return schedDbMemo('teacher_match_best', static function (): array {
        $cand = schedDbTeacherCandidates();
        $out = [];
        foreach (schedUnassignedRows() as $u) {
            $top = $cand[$u['section'] . '|' . $u['subject']][0][1] ?? null;
            $out[$u['subject']] = $top === null ? ($out[$u['subject']] ?? null) : max($top, $out[$u['subject']] ?? 0);
        }
        return $out;
    });
}
