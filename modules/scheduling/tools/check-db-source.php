<?php
/**
 * Checks the database sources (includes/db-source.php) against the sample in
 * includes/page-data.php. Run from the project folder, with MariaDB running:
 *
 *     php modules/scheduling/tools/check-db-source.php [--db=sms2_sched_test] [--keep]
 *
 * 1. Builds a scratch database from scratch: sms2_db.sql, then every Class
 *    Schedule migration (sms2SchedulingMigrations() in database/migrate-lib.php).
 *    The name must end in _test, so the real database is never touched.
 * 2. Calls every schedDbX() on the empty tables: none may fail.
 * 3. Writes the sample into the tables and checks that each schedDbX() returns
 *    exactly (same keys, order, types) what the sample function returns.
 *    A few values are compared after one stated adjustment ($normalise below):
 *    the database works them out, the sample states them.
 * 4. Drops the scratch database (--keep leaves it, e.g. to open the pages with
 *    SMS2_DB_NAME=<db> SMS2_SCHED_DATA=database).
 *
 * The sample rows exist only in the scratch database: never load them into the real one.
 * Exit code 0 = every check passed.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$opts = getopt('', ['db:', 'keep']);
$dbName = (string) ($opts['db'] ?? 'sms2_sched_test');
if (!preg_match('/^[a-z0-9_]+_test$/', $dbName)) {
    fwrite(STDERR, "The scratch database name must end in _test (got \"$dbName\").\n");
    exit(2);
}
putenv('SMS2_DB_NAME=' . $dbName);
putenv('SMS2_SCHED_DATA=sample');

$root = dirname(__DIR__, 3);
require $root . '/config/database.php';
require $root . '/database/migrate-lib.php';
require __DIR__ . '/../includes/page-data.php';

if (DB_NAME !== $dbName) {
    fwrite(STDERR, 'DB_NAME is "' . DB_NAME . "\" (config/local.php defines it?): refusing to continue.\n");
    exit(2);
}
if (schedUsesDatabase()) {
    fwrite(STDERR, "SCHED_DATA_SOURCE is 'database' here: the sample functions must read the sample.\n");
    exit(2);
}

$failures = 0;
$say = static function (bool $ok, string $label, string $detail = '') use (&$failures): void {
    if (!$ok) {
        $failures++;
    }
    echo ($ok ? '  ok    ' : '  FAIL  ') . $label . ($detail !== '' ? "\n        $detail" : '') . "\n";
};

/** First place where two values differ, or '' when they are identical (===). */
function firstDiff(mixed $a, mixed $b, string $path = '$'): string
{
    if (is_array($a) && is_array($b)) {
        if (array_keys($a) !== array_keys($b)) {
            return "$path keys: sample [" . implode(', ', array_keys($a)) . '] vs database [' . implode(', ', array_keys($b)) . ']';
        }
        foreach ($a as $k => $v) {
            $d = firstDiff($v, $b[$k], $path . '[' . var_export($k, true) . ']');
            if ($d !== '') {
                return $d;
            }
        }
        return '';
    }
    return $a === $b ? '' : "$path: sample " . var_export($a, true) . ' vs database ' . var_export($b, true);
}

// ---------------------------------------------------------------- 1. build

echo "Building $dbName from the migrations…\n";
$targets = ['sms2_db' => '2026_08_28_sms2_db_dump'];
foreach (array_keys(sms2SchedulingMigrations()) as $file) {
    $targets[$file] = str_replace('-', '_', $file);
}
$first = true;
foreach ($targets as $file => $key) {
    sms2MigrateOneDatabase([
        'label' => $file, 'migration_key' => $key,
        'host' => DB_HOST, 'port' => DB_PORT, 'database' => $dbName,
        'user' => DB_USER, 'pass' => DB_PASS, 'charset' => DB_CHARSET,
        'sql_file' => $root . '/database/' . $file . '.sql',
    ], ['fresh' => $first, 'force' => false], static fn(string $line) => null);
    $first = false;
}
$pdo = schedDb();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $dbName) {
    fwrite(STDERR, "Connected to the wrong database: refusing to continue.\n");
    exit(2);
}

/** sample function => database function, in the order they are checked. */
$pairs = [
    'schedCurrentTerm' => 'schedDbCurrentTerm',
    'schedTerms' => 'schedDbTerms',
    'schedTermDeadlines' => 'schedDbTermDeadlines',
    'schedTimeBlockRows' => 'schedDbTimeBlockRows',
    'schedRoomTypes' => 'schedDbRoomTypes',
    'schedBuildings' => 'schedDbBuildings',
    'schedRoomRows' => 'schedDbRoomRows',
    'schedPrograms' => 'schedDbPrograms',
    'schedSubjects' => 'schedDbSubjects',
    'schedCurriculum' => 'schedDbCurriculum',
    'schedSectionRows' => 'schedDbSectionRows',
    'schedTeacherRows' => 'schedDbTeacherRows',
    'schedScheduleRowsSource' => 'schedDbScheduleRowsSource',
    'schedConflictRows' => 'schedDbConflictRows',
    'schedConflictTypes' => 'schedDbConflictTypes',
    'schedLastConflictCheck' => 'schedDbLastConflictCheck',
    'schedAvailabilitySubmissionRows' => 'schedDbAvailabilitySubmissionRows',
    'schedPublishedVersions' => 'schedDbPublishedVersions',
    'schedSpecialClassRows' => 'schedDbSpecialClassRows',
    'schedAbsenceRows' => 'schedDbAbsenceRows',
    'schedTeacherNoticeRows' => 'schedDbTeacherNoticeRows',
];

// ---------------------------------------------------------------- 2. empty tables

echo "\nEmpty tables (no term yet):\n";
foreach ($pairs as $sampleFn => $dbFn) {
    try {
        $value = $dbFn();
        $ok = match ($dbFn) {
            'schedDbCurrentTerm' => $value === null,
            'schedDbTermDeadlines' => count($value) === 5 && array_column($value, 'due_date') === array_fill(0, 5, ''),
            'schedDbConflictTypes' => count($value) === 13, // reference rows from the schema migration
            'schedDbLastConflictCheck' => $value === '',
            default => $value === [],
        };
        $say($ok, "$dbFn() on empty tables", $ok ? '' : 'unexpected: ' . json_encode($value));
    } catch (Throwable $e) {
        $say(false, "$dbFn() on empty tables", $e->getMessage());
    }
}

// ---------------------------------------------------------------- 3. load the sample

$insert = static function (string $table, array $row) use ($pdo): void {
    $cols = array_keys($row);
    $pdo->prepare(
        'INSERT INTO `' . $table . '` (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')'
    )->execute(array_values($row));
};

/** Closed terms in the sample carry no dates: give each the usual months of its semester. */
$termDates = static function (array $t): array {
    $y1 = (int) substr($t['academic_year'], 0, 4);
    return match ($t['semester']) {
        '1st' => [$y1 . '-08-11', $y1 . '-12-13'],
        '2nd' => [($y1 + 1) . '-01-12', ($y1 + 1) . '-05-16'],
        default => [($y1 + 1) . '-06-08', ($y1 + 1) . '-07-18'],
    };
};

$current = schedCurrentTerm();
foreach (array_reverse(schedTerms()) as $t) {
    $full = $t['id'] === $current['id'] ? $current : null;
    [$start, $end] = $full ? [$full['classes_start'], $full['classes_end']] : $termDates($t);
    $insert('scheduling_academic_terms', [
        'id' => $t['id'], 'academic_year' => $t['academic_year'], 'semester' => $t['semester'],
        'campus' => $full['campus'] ?? null, 'classes_start' => $start, 'classes_end' => $end,
        'max_units_full_time' => $full['max_units_full_time'] ?? 24.0, 'max_units_part_time' => $full['max_units_part_time'] ?? 12.0,
        'status' => $t['status'],
    ]);
}
foreach (schedTermDeadlines() as $d) {
    $insert('scheduling_term_deadlines', ['term_id' => $current['id'], 'deadline_type' => $d['deadline_type'], 'due_date' => $d['due_date']]);
}
foreach (schedTimeBlockRows() as $b) {
    $insert('scheduling_time_blocks', [
        'id' => $b['id'], 'term_id' => $current['id'], 'label' => $b['label'], 'block_type' => $b['block_type'],
        'start_time' => $b['start_time'], 'end_time' => $b['end_time'], 'is_active' => $b['is_active'],
    ]);
    foreach ($b['days'] as $day) {
        $insert('scheduling_time_block_days', ['time_block_id' => $b['id'], 'day_of_week' => $day]);
    }
}
// A block of another term must not show up in the open term.
$insert('scheduling_time_blocks', ['term_id' => 2, 'label' => 'OLD-1', 'block_type' => 'lecture', 'start_time' => '07:00', 'end_time' => '08:00', 'is_active' => 1]);
foreach (schedRoomTypes() as $r) {
    $insert('scheduling_room_types', $r);
}
foreach (schedBuildings() as $r) {
    $insert('scheduling_buildings', $r);
}
foreach (schedRoomRows() as $r) {
    $insert('scheduling_rooms', [
        'id' => $r['id'], 'building_id' => $r['building_id'], 'room_type_id' => $r['room_type_id'], 'code' => $r['code'],
        'floor' => $r['floor'], 'capacity' => $r['capacity'], 'status' => $r['status'],
        'unavailable_until' => $r['unavailable_until'], 'note' => $r['note'] === '' ? null : $r['note'],
    ]);
}

$oldTermId = 0;
foreach (schedTerms() as $t) {
    if ($t['id'] !== $current['id']) {
        $oldTermId = $t['id'];
        break;
    }
}
$lastId = static fn(): int => (int) $pdo->lastInsertId();

// Departments: the teachers' departments, plus Education for BSEd.
$deptId = [];
$deptCodes = ['College of Computer Studies' => 'CCS', 'General Education' => 'GE', 'College of Business Administration' => 'CBA',
              'College of Hospitality Management' => 'CHM', 'College of Criminology' => 'CCJ', 'College of Education' => 'COE'];
foreach ($deptCodes as $name => $code) {
    $insert('scheduling_departments', ['code' => $code, 'name' => $name]);
    $deptId[$name] = $lastId();
}
$programDept = ['BSIT' => 'College of Computer Studies', 'BSCS' => 'College of Computer Studies', 'BSBA' => 'College of Business Administration',
                'BSHM' => 'College of Hospitality Management', 'BSCrim' => 'College of Criminology', 'BSEd' => 'College of Education'];
$programId = [];
foreach (schedPrograms() as $code => $name) {
    $insert('scheduling_programs', ['department_id' => $deptId[$programDept[$code]], 'code' => $code, 'name' => $name]);
    $programId[$code] = $lastId();
}
// A program no longer offered must not show up.
$insert('scheduling_programs', ['department_id' => $deptId['College of Education'], 'code' => 'BSOLD', 'name' => 'Old program', 'is_active' => 0]);

$roomTypeId = array_column(schedRoomTypes(), 'id', 'name');
$subjectDept = static fn(string $code): string => match (true) {
    str_starts_with($code, 'IT'), str_starts_with($code, 'CS') => 'College of Computer Studies',
    str_starts_with($code, 'BA') => 'College of Business Administration',
    str_starts_with($code, 'HM') => 'College of Hospitality Management',
    str_starts_with($code, 'CR'), str_starts_with($code, 'CJ') => 'College of Criminology',
    default => 'General Education',
};
$subjectId = [];
foreach (schedSubjects() as $code => $s) {
    if ($s['hours'] !== (float) $s['units']) {
        throw new RuntimeException("$code: the loader stores lecture units only, so hours must equal units");
    }
    $insert('scheduling_subjects', [
        'department_id' => $deptId[$subjectDept($code)], 'code' => $code, 'title' => $s['name'], 'kind' => $s['kind'],
        'lecture_units' => $s['units'], 'lab_units' => 0, 'room_type_id' => $roomTypeId[$s['room_type']],
    ]);
    $subjectId[$code] = $lastId();
}

// Users: the Staff who encode sections and the officer who reviews them.
$userId = [];
foreach (schedSectionRows() as $s) {
    foreach (['assigned_to' => 'staff', 'reviewed_by' => 'academic_officer'] as $key => $role) {
        $name = $s[$key];
        if ($name !== null && !isset($userId[$name])) {
            $login = 'test' . (count($userId) + 1);
            $insert('users', ['username' => $login, 'email' => $login . '@example.test', 'password_hash' => '!', 'full_name' => $name, 'role_key' => $role]);
            $userId[$name] = $lastId();
        }
    }
}

// Schedule versions: an archived version 1 (must be ignored) and the working version 2.
$insert('scheduling_schedules', ['term_id' => $current['id'], 'version_no' => 1, 'status' => 'archived']);
$oldScheduleId = $lastId();
$insert('scheduling_schedules', ['term_id' => $current['id'], 'version_no' => 2, 'status' => 'draft',
                                 'last_conflict_check_at' => schedLastConflictCheck()]);
$scheduleId = $lastId();
// Published versions of earlier terms, oldest first as they happened: the newest
// of each term is published, the older ones archived.
$newest = [];
foreach (schedPublishedVersions() as $v) {
    $newest[$v['term_id']] ??= $v['version'];
}
foreach (array_reverse(schedPublishedVersions()) as $v) {
    $insert('scheduling_schedules', ['term_id' => $v['term_id'], 'version_no' => $v['version'],
                                     'status' => $newest[$v['term_id']] === $v['version'] ? 'published' : 'archived',
                                     'published_at' => $v['published_at'], 'published_by' => $userId[$v['published_by']]]);
}

$curriculum = schedCurriculum();
$sectionId = [];
$ssId = [];
foreach (schedSectionRows() as $code => $s) {
    $insert('scheduling_sections', [
        'term_id' => $current['id'], 'program_id' => $programId[$s['program']], 'code' => $code, 'year_level' => $s['year_level'],
        'expected_students' => $s['max_students'], 'assigned_staff_id' => $s['assigned_to'] === null ? null : $userId[$s['assigned_to']],
    ]);
    $sectionId[$code] = $lastId();
    foreach ($curriculum[$s['program']][$s['year_level']] ?? [] as $sub) {
        $insert('scheduling_section_subjects', [
            'section_id' => $sectionId[$code], 'subject_id' => $subjectId[$sub], 'component' => 'lecture',
            'weekly_minutes' => (int) (schedSubjects()[$sub]['hours'] * 60), 'sessions_per_week' => 1,
            'required_room_type_id' => $roomTypeId[schedSubjects()[$sub]['room_type']],
        ]);
        $ssId[$code][$sub] = $lastId();
    }
    if ($s['status'] !== 'not_started') {
        $insert('scheduling_section_submissions', [
            'schedule_id' => $scheduleId, 'section_id' => $sectionId[$code],
            'status' => $s['status'] === 'draft' ? 'in_progress' : $s['status'],
            'submitted_by' => $s['submitted_at'] === null || $s['assigned_to'] === null ? null : $userId[$s['assigned_to']],
            'submitted_at' => $s['submitted_at'], 'reviewed_by' => $s['reviewed_by'] === null ? null : $userId[$s['reviewed_by']],
            'reviewed_at' => $s['reviewed_at'], 'review_comment' => $s['review_comment'], 'return_reason' => $s['return_reason'],
        ]);
    }
}
// A section of another term (with a subject) must not show up, nor change the curriculum.
$insert('scheduling_sections', ['term_id' => $oldTermId, 'program_id' => $programId['BSIT'], 'code' => 'BSIT-OLD', 'year_level' => 1, 'expected_students' => 40]);
$insert('scheduling_section_subjects', ['section_id' => $lastId(), 'subject_id' => $subjectId['GE305'], 'component' => 'lecture',
                                        'weekly_minutes' => 180, 'sessions_per_week' => 1, 'required_room_type_id' => $roomTypeId['Lecture']]);
// A submission of the archived version must not change a section's status.
$insert('scheduling_section_submissions', ['schedule_id' => $oldScheduleId, 'section_id' => $sectionId['BSIT-41008'], 'status' => 'submitted',
                                           'submitted_at' => '2026-07-01 08:00:00']);

// Teachers: "Title First Last"; one inactive teacher with no class must not show up.
$deptOfTeacher = [];
foreach (schedTeacherRows() as $id => $t) {
    [$title, $first, $last] = explode(' ', $t['name'], 3);
    $insert('scheduling_faculty', [
        'id' => $id, 'employee_no' => sprintf('T-%03d', $id), 'title' => $title, 'first_name' => $first, 'last_name' => $last,
        'department_id' => $deptId[$t['department']], 'employment_type' => $t['employment_type'],
    ]);
    foreach ($t['subjects'] as $sub) {
        $insert('scheduling_faculty_qualifications', ['faculty_id' => $id, 'subject_id' => $subjectId[$sub]]);
    }
    $form = schedAvailabilitySubmissionRows()[$id] ?? null;
    if ($t['availability'] || $form) {
        if ($form === null) {
            throw new RuntimeException("Teacher $id has availability hours but no submission in the sample");
        }
        $insert('scheduling_availability_submissions', ['faculty_id' => $id, 'term_id' => $current['id'], 'status' => 'submitted',
                                                       'submitted_at' => $form['submitted_at'], 'load_preference' => $form['load_preference'],
                                                       'note' => $form['note'] === '' ? null : $form['note']]);
        $subId = $lastId();
        foreach ($form['preferred_subjects'] as $rank => $sub) {
            $insert('scheduling_subject_preferences', ['submission_id' => $subId, 'subject_id' => $subjectId[$sub], 'preference_rank' => $rank + 1]);
        }
        foreach ($t['availability'] as [$days, $start, $end, $kind]) {
            foreach ($days as $day) {
                $insert('scheduling_availability_slots', ['submission_id' => $subId, 'day_of_week' => $day,
                                                         'start_time' => $start, 'end_time' => $end, 'kind' => $kind]);
            }
        }
    } elseif ($id === 9) {
        // A form still in draft is not submitted: its slots must not show up.
        $insert('scheduling_availability_submissions', ['faculty_id' => $id, 'term_id' => $current['id'], 'status' => 'draft']);
        $insert('scheduling_availability_slots', ['submission_id' => $lastId(), 'day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '12:00', 'kind' => 'preferred']);
    }
}
$insert('scheduling_faculty', ['id' => 99, 'employee_no' => 'T-099', 'title' => 'Mr.', 'first_name' => 'Old', 'last_name' => 'Teacher',
                               'department_id' => $deptId['General Education'], 'status' => 'inactive']);

// Schedule rows with one meeting per day of their block.
$blockByLabel = array_column(schedTimeBlockRows(), null, 'label');
$roomId = array_column(schedRoomRows(), 'id', 'code');
foreach (schedScheduleRowsSource() as $r) {
    $insert('scheduling_schedule_entries', [
        'id' => $r['id'], 'schedule_id' => $scheduleId, 'section_subject_id' => $ssId[$r['section']][$r['subject']],
        'faculty_id' => $r['teacher_id'], 'room_id' => $roomId[$r['room']], 'is_locked' => (int) $r['is_locked'],
    ]);
    foreach ($blockByLabel[$r['block']]['days'] as $day) {
        $insert('scheduling_schedule_entry_meetings', ['entry_id' => $r['id'], 'time_block_id' => $blockByLabel[$r['block']]['id'], 'day_of_week' => $day]);
        $meetingId[$r['id']][$day] = $lastId();
    }
}
// A row of the archived version (with a conflict) must not show up.
$insert('scheduling_schedule_entries', ['id' => 9001, 'schedule_id' => $oldScheduleId, 'section_subject_id' => $ssId['BSIT-41005']['GE301'],
                                        'faculty_id' => 99, 'room_id' => $roomId['MB-301']]);
$insert('scheduling_conflicts', ['id' => 9001, 'conflict_type_code' => 'load_limit', 'entry_id' => 9001, 'detail' => 'old version', 'detected_at' => '2026-07-01 08:00']);

foreach (schedConflictRows() as $c) {
    $insert('scheduling_conflicts', [
        'id' => $c['id'], 'conflict_type_code' => $c['type'], 'entry_id' => $c['entry_id'], 'other_entry_id' => $c['other_entry_id'],
        'detail' => $c['detail'], 'status' => $c['status'], 'detected_at' => $c['detected_at'],
        'staff_reason' => $c['staff_reason'] ?? null, 'resolution_note' => $c['resolution_note'] ?? null,
        'resolved_at' => $c['status'] === 'accepted' ? $c['detected_at'] : null,
    ]);
}
// A resolved conflict is history: it must not show up.
$insert('scheduling_conflicts', ['id' => 9002, 'conflict_type_code' => 'room_overlap', 'entry_id' => 101, 'other_entry_id' => 102, 'detail' => 'fixed',
                                 'status' => 'resolved', 'detected_at' => '2026-07-02 08:00', 'resolved_at' => '2026-07-03 08:00']);

// Special classes. A section named only by a special class is outside the sample's slice of
// 19 sections (the term has more): it is added to the term and left out when comparing sections.
$outsideSlice = [];
foreach (schedSpecialClassRows() as $id => $sc) {
    $sectionRef = null;
    $count = null;
    if (preg_match('/^(\d+) students$/', $sc['group'], $m)) {
        $count = (int) $m[1];
    } else {
        if (!isset($sectionId[$sc['group']])) {
            [$program, $num] = explode('-', $sc['group']);
            $insert('scheduling_sections', ['term_id' => $current['id'], 'program_id' => $programId[$program], 'code' => $sc['group'],
                                            'year_level' => (int) $num[1], 'expected_students' => $sc['students']]);
            $sectionId[$sc['group']] = $lastId();
            $outsideSlice[] = $sc['group'];
        }
        $sectionRef = $sectionId[$sc['group']];
    }
    $listed = $count !== null && $id === 304; // one petition lists its students, the other only counts them
    $insert('scheduling_special_classes', [
        'id' => $id, 'term_id' => $current['id'], 'class_type' => $sc['kind'], 'subject_id' => $subjectId[$sc['subject']],
        'section_id' => $sectionRef, 'faculty_id' => $sc['teacher_id'], 'room_id' => $roomId[$sc['room']],
        'student_count' => $listed ? null : $count, 'reason' => $sc['reason'],
        'attachment_path' => $sc['attachment'] === null ? null : 'special-classes/' . $sc['attachment'],
        'status' => $sc['status'] === 'submitted' ? 'pending' : $sc['status'],
        'requested_by' => $userId[$sc['encoder']], 'requested_at' => $sc['submitted_at'] ?? '2026-07-10 08:00',
        'decided_by' => $sc['reviewed_by'] === null ? null : $userId[$sc['reviewed_by']], 'decided_at' => $sc['reviewed_at'],
        'review_comment' => $sc['review_comment'], 'return_reason' => $sc['return_reason'],
    ]);
    if ($listed) {
        for ($i = 1; $i <= $count; $i++) {
            $insert('scheduling_special_class_students', ['special_class_id' => $id, 'student_no' => sprintf('2026-%06d', $i)]);
        }
    }
    $block = $blockByLabel[$sc['block']];
    foreach ($sc['date'] !== null ? [(int) date('N', strtotime($sc['date']))] : $block['days'] as $day) {
        $insert('scheduling_special_class_meetings', ['special_class_id' => $id, 'time_block_id' => $block['id'], 'day_of_week' => $day,
                                                     'meeting_date' => $sc['date']]);
    }
}
// A cancelled request is history: it must not show up.
$insert('scheduling_special_classes', ['id' => 399, 'term_id' => $current['id'], 'class_type' => 'petition', 'subject_id' => $subjectId['CJ311'],
                                       'student_count' => 5, 'reason' => 'withdrawn', 'status' => 'cancelled']);

// Absences and the substitutes assigned so far.
foreach (schedAbsenceRows() as $id => $a) {
    $reason = array_search($a['category'], SCHED_LEAVE_CATEGORIES, true);
    if ($reason === false || $a['half_day'] !== null || ($a['source'] === 'leave' && $a['approved_at'] !== $a['received_at'])) {
        throw new RuntimeException("Absence $id: the loader expects a known category, a full day and approved_at = received_at for leave");
    }
    $insert('scheduling_absence_requests', [
        'id' => $id, 'faculty_id' => $a['teacher_id'], 'source' => $a['source'], 'fms_ref' => 'LV-' . $id,
        'date_from' => $a['date'], 'date_to' => $a['date_to'], 'reason' => $reason, 'submitted_at' => $a['received_at'],
    ]);
    foreach ($a['substitutes'] as $key => $sub) {
        [$date, $rowId] = explode(':', $key);
        $insert('scheduling_substitutions', ['absence_request_id' => $id, 'meeting_id' => $meetingId[(int) $rowId][(int) date('N', strtotime($date))],
                                             'class_date' => $date, 'substitute_faculty_id' => $sub]);
    }
}
// A cancelled leave and a leave outside the term's class dates must not show up.
$insert('scheduling_absence_requests', ['id' => 498, 'faculty_id' => 2, 'source' => 'leave', 'fms_ref' => 'LV-498', 'date_from' => '2026-09-01',
                                        'date_to' => '2026-09-01', 'reason' => 'sick', 'status' => 'cancelled']);
$insert('scheduling_absence_requests', ['id' => 499, 'faculty_id' => 2, 'source' => 'leave', 'fms_ref' => 'LV-499', 'date_from' => '2026-01-15',
                                        'date_to' => '2026-01-16', 'reason' => 'sick']);

// The teachers' logins and their notices, written oldest first as they arrived.
$teacherUser = [];
foreach (schedTeacherNoticeRows() + [schedCurrentTeacherId() => []] as $tid => $notices) {
    $insert('users', ['username' => 'teacher' . $tid, 'email' => 'teacher' . $tid . '@example.test', 'password_hash' => '!',
                      'full_name' => schedTeacherRows()[$tid]['name'], 'role_key' => 'faculty']);
    $teacherUser[$tid] = $lastId();
    $pdo->prepare('UPDATE scheduling_faculty SET user_id = ? WHERE id = ?')->execute([$teacherUser[$tid], $tid]);
    foreach (array_reverse($notices) as $n) {
        $category = array_search($n['icon'], SCHED_NOTICE_ICONS, true);
        if ($category === false) {
            throw new RuntimeException("Notice icon {$n['icon']} has no category");
        }
        $insert('scheduling_notifications', ['recipient_user_id' => $teacherUser[$tid], 'category' => $category, 'title' => $n['text'],
                                             'message' => $n['text'], 'created_at' => $n['at']]);
    }
}
// A notice to a user who is not a teacher must not show up.
$insert('scheduling_notifications', ['recipient_user_id' => $userId['Ana Cruz'], 'category' => 'return', 'title' => 'not a teacher',
                                     'message' => 'x', 'created_at' => '2026-07-20 09:00']);
schedDbForget();

// ---------------------------------------------------------------- 4. compare

/*
 * Stated adjustments before comparing (sample, database):
 * - schedTeacherRows: the sample's load_units are term-wide totals while it holds
 *   only part of each teacher's classes; the database counts the rows it has, so
 *   the sample side gets the units of its own rows. Qualified subjects have no
 *   order in the database: both sides are sorted.
 * - schedConflictRows: suggested fixes are not stored (the server's check works
 *   them out in step 3); missing optional keys get their null default.
 * - schedConflictTypes: no page uses the order, so keys are compared sorted.
 * - schedSectionRows: a section named only by a special class (outside the sample's
 *   slice of sections) is left out.
 * - schedSpecialClassRows: the sample's rows list their keys in different orders, so
 *   keys are compared sorted.
 */
$normalise = [
    'schedTeacherRows' => static function (array $teachers, bool $sample): array {
        $units = [];
        foreach (schedScheduleRowsSource() as $r) {
            $units[$r['teacher_id']] = ($units[$r['teacher_id']] ?? 0) + schedSubjects()[$r['subject']]['units'];
        }
        foreach ($teachers as $id => &$t) {
            sort($t['subjects']);
            if ($sample) {
                $t['load_units'] = $units[$id] ?? 0;
            }
        }
        return $teachers;
    },
    'schedConflictRows' => static fn(array $rows, bool $sample): array => array_map(static function (array $c): array {
        $c = ['fixes' => []] + $c + ['staff_reason' => null, 'resolution_note' => null];
        $c['fixes'] = [];
        ksort($c);
        return $c;
    }, $rows),
    'schedConflictTypes' => static function (array $types, bool $sample): array {
        ksort($types);
        return $types;
    },
    'schedSectionRows' => static fn(array $rows, bool $sample): array => array_diff_key($rows, array_flip($outsideSlice)),
    'schedSpecialClassRows' => static fn(array $rows, bool $sample): array => array_map(static function (array $r): array {
        ksort($r);
        return $r;
    }, $rows),
];

echo "\nSample written to the tables; database sources against the sample:\n";
foreach ($pairs as $sampleFn => $dbFn) {
    try {
        $fix = $normalise[$sampleFn] ?? static fn(mixed $v, bool $sample): mixed => $v;
        $diff = firstDiff($fix($sampleFn(), true), $fix($dbFn(), false));
        $say($diff === '', "$dbFn() = $sampleFn()", $diff);
    } catch (Throwable $e) {
        $say(false, "$dbFn() = $sampleFn()", $e->getMessage());
    }
}

// The signed-in teacher: the login linked to the sample's teacher, then nobody.
$_SESSION['user_id'] = $teacherUser[schedCurrentTeacherId()];
$say(schedDbCurrentTeacherId() === schedCurrentTeacherId(), 'schedDbCurrentTeacherId() = schedCurrentTeacherId() for that teacher\'s login');
$_SESSION['user_id'] = $userId['Ana Cruz'];
$say(schedDbCurrentTeacherId() === 0, 'schedDbCurrentTeacherId() is 0 for a login with no teacher record');
unset($_SESSION['user_id']);

// The derived deadline status agrees with the sample's statuses.
$statusDiff = '';
foreach (schedTermDeadlines() as $d) {
    if (schedDeadlineStatus($d['deadline_type'], $d['due_date']) !== $d['status']) {
        $statusDiff = $d['deadline_type'] . ': ' . schedDeadlineStatus($d['deadline_type'], $d['due_date']) . ' vs sample ' . $d['status'];
    }
}
$say($statusDiff === '', 'schedDeadlineStatus() matches the sample statuses', $statusDiff);

if (!isset($opts['keep'])) {
    $pdo->exec('DROP DATABASE `' . $dbName . '`');
    echo "\nDropped $dbName.\n";
} else {
    echo "\nKept $dbName (drop it when done).\n";
}

echo $failures === 0
    ? 'Database sources match the sample: ' . count($pairs) . " functions.\n"
    : "$failures check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
