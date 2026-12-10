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
// The scratch database never sends e-mail: the dump's SMTP settings are blanked (the e-mail
// checks of API slice 5 pass their own sender).
$pdo->exec("UPDATE system_settings SET setting_value = '' WHERE setting_key IN ('smtp_host', 'smtp_username', 'smtp_password')");
unset($GLOBALS['__sms_settings_cache'], $GLOBALS['__sms_settings_rows']);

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
    'schedFacultyDutyRows' => 'schedDbFacultyDutyRows',
    'schedScheduleRowsSource' => 'schedDbScheduleRowsSource',
    'schedConflictRows' => 'schedDbConflictRows',
    'schedConflictTypes' => 'schedDbConflictTypes',
    'schedLastConflictCheck' => 'schedDbLastConflictCheck',
    'schedAvailabilitySubmissionRows' => 'schedDbAvailabilitySubmissionRows',
    'schedPublishedVersions' => 'schedDbPublishedVersions',
    'schedWorkingVersion' => 'schedDbWorkingVersion',
    'schedSpecialClassRows' => 'schedDbSpecialClassRows',
    'schedAbsenceRows' => 'schedDbAbsenceRows',
    'schedTeacherNoticeRows' => 'schedDbTeacherNoticeRows',
    'schedLastClone' => 'schedDbLastClone',
    'schedExamPeriods' => 'schedDbExamPeriods',
    'schedExamJob' => 'schedDbExamJob',
    'schedExamJobPending' => 'schedDbExamJobPending',
    'schedSetupChecklist' => 'schedDbSetupChecklist',
    'schedAutoAssignProposal' => 'schedDbAutoAssignProposal',
    'schedAccountCounts' => 'schedDbAccountCounts',
    'schedSignInsPerDay' => 'schedDbSignInsPerDay',
    'schedAuditCountsByRole' => 'schedDbAuditCountsByRole',
    'schedFailedSignIns' => 'schedDbFailedSignIns',
    'schedAccountRequests' => 'schedDbAccountRequests',
    'schedRoomClosureHistory' => 'schedDbRoomClosureHistory',
    'schedRoomUseHistory' => 'schedDbRoomUseHistory',
    'schedReturnStats' => 'schedDbReturnStats',
    'schedAiModels' => 'schedDbAiModels',
    'schedAiModelDetails' => 'schedDbAiModelDetails',
    'schedAiTrainingJobs' => 'schedDbAiTrainingJobs',
    'schedSectionForecast' => 'schedDbSectionForecast',
    'schedReturnRiskScores' => 'schedDbReturnRiskScores',
    'schedTeacherSuggestions' => 'schedDbTeacherSuggestions',
    'schedTeacherMatchBest' => 'schedDbTeacherMatchBest',
];

// ---------------------------------------------------------------- 2. empty tables

echo "\nEmpty tables (no term yet):\n";
foreach ($pairs as $sampleFn => $dbFn) {
    try {
        $value = $dbFn();
        $ok = match ($dbFn) {
            'schedDbCurrentTerm', 'schedDbLastClone', 'schedDbExamJob', 'schedDbExamJobPending', 'schedDbAutoAssignProposal' => $value === null,
            'schedDbSetupChecklist' => array_column($value, 'done') === [false, false, false],
            'schedDbAccountCounts' => $value === array_fill_keys(SCHED_DASHBOARD_ROLES, 0),
            'schedDbSignInsPerDay' => count($value) === 14 && array_key_last($value) === schedToday() && array_sum($value) === 0,
            'schedDbTermDeadlines' => count($value) === 5 && array_column($value, 'due_date') === array_fill(0, 5, ''),
            'schedDbConflictTypes' => count($value) === 13, // reference rows from the schema migration
            'schedDbLastConflictCheck' => $value === '',
            'schedDbWorkingVersion' => $value === ['version' => 1, 'status' => 'none'],
            'schedDbReturnStats' => $value === ['label' => '', 'reviewed' => 0, 'returned' => 0, 'avg_review_days' => null, 'reasons' => []],
            'schedDbAiModels' => array_keys($value) === array_keys(SCHED_AI_MODEL_INFO) && array_unique(array_column($value, 'status')) === ['none'],
            'schedDbAiModelDetails' => array_keys($value) === array_keys(SCHED_AI_MODEL_INFO) && !array_filter($value, static fn(array $d): bool => $d['versions'] || $d['test']),
            'schedDbSectionForecast' => $value['term'] === null && $value['programs'] === [],
            // The empty rows come from the sections (sample-mode helpers here): none is ranked.
            'schedDbTeacherMatchBest' => array_filter($value, static fn(?int $v): bool => $v !== null) === [],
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
    $versionId[$v['term_id']][$v['version']] = $lastId();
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
// Sections of other terms (with subjects) come with the cloning sources below: they must not show up,
// nor change the curriculum.
// A submission of the archived version must not change a section's status.
$insert('scheduling_section_submissions', ['schedule_id' => $oldScheduleId, 'section_id' => $sectionId['BSIT-41008'], 'status' => 'submitted',
                                           'submitted_at' => '2026-07-01 08:00:00']);

// Teachers: "Title First Last"; one inactive teacher with no class must not show up.
$deptOfTeacher = [];
foreach (schedTeacherRows() as $id => $t) {
    [$title, $first, $last] = explode(' ', $t['name'], 3);
    $insert('scheduling_faculty', [
        'id' => $id, 'employee_no' => $t['employee_no'], 'title' => $title, 'first_name' => $first, 'last_name' => $last,
        'department_id' => $deptId[$t['department']], 'employment_type' => $t['employment_type'], 'status' => $t['status'],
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
// Faculty Management duties (as duty.updated keeps them): one row per day.
foreach (schedFacultyDutyRows() as $tid => $duties) {
    foreach ($duties as [$days, $start, $end, $label]) {
        foreach ($days as $day) {
            $insert('scheduling_faculty_duties', ['faculty_id' => $tid, 'term_id' => $current['id'], 'day_of_week' => $day,
                                                  'start_time' => $start, 'end_time' => $end, 'duty_type' => $label]);
        }
    }
}

// Schedule rows with one meeting per day of their block, last changed when their section was
// (the section's "Last Updated" is the latest of its rows, submission and review).
$blockByLabel = array_column(schedTimeBlockRows(), null, 'label');
$roomId = array_column(schedRoomRows(), 'id', 'code');
foreach (schedScheduleRowsSource() as $r) {
    $changed = schedSectionRows()[$r['section']]['updated_at'] . ':00';
    $insert('scheduling_schedule_entries', [
        'id' => $r['id'], 'schedule_id' => $scheduleId, 'section_subject_id' => $ssId[$r['section']][$r['subject']],
        'faculty_id' => $r['teacher_id'], 'room_id' => $roomId[$r['room']], 'is_locked' => (int) $r['is_locked'],
        'created_at' => $changed, 'updated_at' => $changed,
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
        'room_id' => str_starts_with($c['type'], 'room_') && ($c['room'] ?? null) !== null ? $roomId[$c['room']] : null,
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

// The teachers' logins and their notices, written oldest first as they arrived
// (teacher 2 also signs in: no notices, and only a revoked calendar link below).
$teacherUser = [];
foreach (schedTeacherNoticeRows() + [schedCurrentTeacherId() => [], 2 => []] as $tid => $notices) {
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

// Cloning sources: each closed term's sections and rows per program, its weekly special classes and the
// rows that need review. A room named only by a review row is outside the sample's rooms: it is added
// (inactive) and left out when comparing rooms.
$lastClone = schedLastClone();
$newSections = $lastClone['new_sections'] ?? [];
$activeBlock = array_values(array_filter(schedTimeBlockRows(), static fn(array $b): bool => (bool) $b['is_active']))[0];
$openRoom = array_values(array_filter(schedRoomRows(), static fn(array $r): bool => $r['status'] === 'available'))[0];
$parseRange = static function (string $range): array {
    [$a, $b] = explode(' – ', $range);
    if (!preg_match('/[AP]M$/', $a)) {
        $a .= substr($b, -3);
    }
    return [date('H:i', strtotime($a)), date('H:i', strtotime($b))];
};
$daysOfLabel = static fn(string $label): array => match (true) {
    str_starts_with($label, 'MWF') => [1, 3, 5], str_starts_with($label, 'TTh') => [2, 4], str_starts_with($label, 'SAT') => [6], default => [1],
};
$outsideRooms = [];
$inactiveTeacher = [];
$sourceScheduleId = [];
$sectionsOfProgram = [];
foreach (schedSectionRows() as $code => $s) {
    if (!in_array($code, $newSections, true)) {
        $sectionsOfProgram[$s['program']][] = $code;
    }
}
foreach (schedTerms() as $t) {
    $src = schedCloneSource($t['id']);
    if ($src === null) {
        continue;
    }
    $tid = $t['id'];
    if (!empty($versionId[$tid])) {
        krsort($versionId[$tid]);
        $sourceScheduleId[$tid] = reset($versionId[$tid]);
    } else {
        $insert('scheduling_schedules', ['term_id' => $tid, 'version_no' => 1, 'status' => 'archived']);
        $sourceScheduleId[$tid] = $lastId();
    }
    $blocks = [];
    $addBlock = static function (string $label, array $days, string $start, string $end) use (&$blocks, $insert, $lastId, $tid): void {
        $insert('scheduling_time_blocks', ['term_id' => $tid, 'label' => $label, 'block_type' => 'lecture', 'start_time' => $start, 'end_time' => $end, 'is_active' => 1]);
        $blocks[$label] = ['id' => $lastId(), 'days' => $days];
        foreach ($days as $day) {
            $insert('scheduling_time_block_days', ['time_block_id' => $blocks[$label]['id'], 'day_of_week' => $day]);
        }
    };
    $addBlock($activeBlock['label'], $activeBlock['days'], $activeBlock['start_time'], $activeBlock['end_time']);
    // What each review row needs: [teacher id, room id, block label].
    $problem = [];
    foreach ($src['review'] as $rv) {
        $need = [1, $roomId[$openRoom['code']], $activeBlock['label']];
        if (preg_match('/^Teacher (.+) is inactive$/', $rv['reason'], $m)) {
            if (!isset($inactiveTeacher[$m[1]])) {
                [$title, $first, $last] = explode(' ', $m[1], 3);
                $fid = 98 - count($inactiveTeacher);
                $insert('scheduling_faculty', ['id' => $fid, 'employee_no' => 'T-' . $fid, 'title' => $title, 'first_name' => $first, 'last_name' => $last,
                                               'department_id' => $deptId['College of Computer Studies'], 'status' => 'inactive']);
                $inactiveTeacher[$m[1]] = $fid;
            }
            $need[0] = $inactiveTeacher[$m[1]];
        } elseif (preg_match('/^Time block (\S+) \((.+)\) no longer exists$/', $rv['reason'], $m)) {
            if (!isset($blocks[$m[1]])) {
                [$start, $end] = $parseRange($m[2]);
                $addBlock($m[1], $daysOfLabel($m[1]), $start, $end);
            }
            $need[2] = $m[1];
        } elseif (preg_match('/^Room (\S+) is inactive$/', $rv['reason'], $m)) {
            if (!isset($roomId[$m[1]])) {
                $insert('scheduling_rooms', ['building_id' => $openRoom['building_id'], 'room_type_id' => $openRoom['room_type_id'], 'code' => $m[1],
                                             'floor' => 1, 'capacity' => 40, 'status' => 'inactive']);
                $roomId[$m[1]] = $lastId();
                $outsideRooms[] = $m[1];
            }
            $need[1] = $roomId[$m[1]];
        } else {
            throw new RuntimeException("Clone review reason not understood: {$rv['reason']}");
        }
        $problem[$rv['section'] . '|' . $rv['subject']] = $need;
    }
    $subjectCodes = array_keys(schedSubjects());
    foreach ($src['programs'] as $prog => [$nSec, $nRows]) {
        $codes = array_values(array_unique(array_merge(
            array_column(array_filter($src['review'], static fn(array $rv): bool => $rv['program'] === $prog), 'section'),
            $sectionsOfProgram[$prog] ?? []
        )));
        for ($i = count($codes) + 1; count($codes) < $nSec; $i++) {
            $codes[] = "$prog-T$tid-$i";
        }
        $codes = array_slice($codes, 0, $nSec);
        $secIds = [];
        foreach ($codes as $code) {
            $insert('scheduling_sections', ['term_id' => $tid, 'program_id' => $programId[$prog], 'code' => $code,
                                            'year_level' => preg_match('/-4(\d)/', $code, $m) ? (int) $m[1] : 1, 'expected_students' => 40]);
            $secIds[$code] = $lastId();
        }
        // Rows: the review rows first, then round-robin over the sections with subjects they do not have yet.
        $pairsOf = array_keys(array_filter($problem, static fn(string $k): bool => in_array(explode('|', $k)[0], $codes, true), ARRAY_FILTER_USE_KEY));
        $used = [];
        foreach ($pairsOf as $k) {
            $used[$k] = true;
        }
        for ($i = 0; count($pairsOf) < $nRows; $i++) {
            $code = $codes[$i % count($codes)];
            foreach ($subjectCodes as $sub) {
                if (!isset($used["$code|$sub"])) {
                    $used["$code|$sub"] = true;
                    $pairsOf[] = "$code|$sub";
                    break;
                }
            }
        }
        foreach ($pairsOf as $k) {
            [$code, $sub] = explode('|', $k);
            [$fid, $rid, $label] = $problem[$k] ?? [1, $roomId[$openRoom['code']], $activeBlock['label']];
            $insert('scheduling_section_subjects', ['section_id' => $secIds[$code], 'subject_id' => $subjectId[$sub], 'component' => 'lecture',
                                                    'weekly_minutes' => 180, 'sessions_per_week' => 1, 'required_room_type_id' => $openRoom['room_type_id']]);
            $ss = $lastId();
            $insert('scheduling_schedule_entries', ['schedule_id' => $sourceScheduleId[$tid], 'section_subject_id' => $ss, 'faculty_id' => $fid, 'room_id' => $rid]);
            $eid = $lastId();
            foreach ($blocks[$label]['days'] as $day) {
                $insert('scheduling_schedule_entry_meetings', ['entry_id' => $eid, 'time_block_id' => $blocks[$label]['id'], 'day_of_week' => $day]);
            }
            // A row in an older version of the term must not be counted.
            if (count($versionId[$tid] ?? []) > 1 && $k === $pairsOf[0]) {
                $older = array_values($versionId[$tid])[1];
                $insert('scheduling_schedule_entries', ['schedule_id' => $older, 'section_subject_id' => $ss, 'faculty_id' => 1, 'room_id' => $rid]);
            }
        }
    }
    // Weekly approved special classes count; a one-time one does not.
    $firstDay = $termDates($t)[0];
    for ($i = 0; $i <= $src['special']; $i++) {
        $oneTime = $i === $src['special'];
        $day = $activeBlock['days'][0];
        $date = $firstDay;
        while ((int) date('N', strtotime($date)) !== $day) {
            $date = date('Y-m-d', strtotime($date . ' +1 day'));
        }
        $insert('scheduling_special_classes', ['term_id' => $tid, 'class_type' => 'petition', 'subject_id' => $subjectId['GE301'], 'student_count' => 10,
                                               'reason' => $oneTime ? 'one-time' : 'weekly', 'status' => 'approved']);
        $insert('scheduling_special_class_meetings', ['special_class_id' => $lastId(), 'time_block_id' => $blocks[$activeBlock['label']]['id'],
                                                     'day_of_week' => $day, 'meeting_date' => $oneTime ? $date : null]);
    }
}
// The last clone into the open term: its working version was copied from the source term's version.
if ($lastClone) {
    $insert('users', ['username' => 'cloner', 'email' => 'cloner@example.test', 'password_hash' => '!', 'full_name' => $lastClone['by'], 'role_key' => 'sms_admin']);
    $pdo->prepare('UPDATE scheduling_schedules SET cloned_from_schedule_id = ?, created_at = ?, created_by = ? WHERE id = ?')
        ->execute([$sourceScheduleId[$lastClone['from_term_id']], $lastClone['at'], $lastId(), $scheduleId]);
}

// Closed rooms: each one's rows that were moved already are resolved room_unavailable conflicts
// (the room stays on the conflict while the row is now in another room). A fixed conflict of a room
// that is open again, and one of the archived version, must not count.
$openConflicts = [];
foreach (schedConflictRows() as $c) {
    if ($c['type'] === 'room_unavailable' && $c['status'] === 'open') {
        $openConflicts[$c['room']] = ($openConflicts[$c['room']] ?? 0) + 1;
    }
}
foreach (schedRoomClosureHistory() as $room => $total) {
    $moved = array_values(array_filter(schedScheduleRowsSource(), static fn(array $r): bool => $r['room'] !== $room));
    for ($i = 0; $i < $total - ($openConflicts[$room] ?? 0); $i++) {
        $insert('scheduling_conflicts', ['conflict_type_code' => 'room_unavailable', 'entry_id' => $moved[$i]['id'], 'room_id' => $roomId[$room],
                                         'detail' => "$room closed", 'status' => 'resolved', 'detected_at' => '2026-07-07 09:12', 'resolved_at' => '2026-07-08 10:00']);
    }
}
$insert('scheduling_conflicts', ['conflict_type_code' => 'room_unavailable', 'entry_id' => 101, 'room_id' => $roomId[$openRoom['code']],
                                 'detail' => 'reopened', 'status' => 'resolved', 'detected_at' => '2026-07-01 09:00', 'resolved_at' => '2026-07-02 09:00']);
foreach (array_keys(schedRoomClosureHistory()) as $room) {
    $insert('scheduling_conflicts', ['conflict_type_code' => 'room_unavailable', 'entry_id' => 9001, 'room_id' => $roomId[$room],
                                     'detail' => 'old version', 'detected_at' => '2026-07-01 09:00']);
    // Another kind of room conflict about the closed room is not a closure.
    $insert('scheduling_conflicts', ['conflict_type_code' => 'room_capacity', 'entry_id' => 101, 'room_id' => $roomId[$room],
                                     'detail' => 'too small', 'status' => 'resolved', 'detected_at' => '2026-07-01 09:00', 'resolved_at' => '2026-07-02 09:00']);
}

// Room use of the closed terms as Close Term saved it. A term counts all its sections, also those of a
// program no longer offered (cloning leaves them out): they are added here. A saved row of the open
// term must not show up.
$groupKey = array_flip(SCHED_ROOM_GROUP_NAMES);
$oldProgram = (int) $pdo->query("SELECT id FROM scheduling_programs WHERE code = 'BSOLD'")->fetchColumn();
foreach (schedRoomUseHistory() as $tid => $use) {
    $have = (int) $pdo->query('SELECT COUNT(*) FROM scheduling_sections WHERE term_id = ' . (int) $tid)->fetchColumn();
    if ($have > $use['sections']) {
        throw new RuntimeException("Term $tid already has $have sections, more than the room use history's {$use['sections']}");
    }
    for ($i = 1; $i <= $use['sections'] - $have; $i++) {
        $insert('scheduling_sections', ['term_id' => $tid, 'program_id' => $oldProgram,
                                        'code' => "BSOLD-T$tid-$i", 'year_level' => 1, 'expected_students' => 30]);
    }
    foreach ($use['groups'] as $group => [$booked, $open]) {
        $insert('scheduling_term_room_use', ['term_id' => $tid, 'room_group' => $groupKey[$group], 'booked_hours' => $booked, 'open_hours' => $open]);
    }
}
$insert('scheduling_term_room_use', ['term_id' => $current['id'], 'room_group' => 'lecture', 'booked_hours' => 1, 'open_hours' => 84]);

// Section reviews of the last full academic year: one approved submission per section of each of its
// closed terms, reviewed again and again (returned with the sample's reasons, then approved), the
// reviews taking 0.4 day less and more than the sample's average in turn. Reviews of the open term
// must not count.
$stats = schedReturnStats();
$statsYear = substr($stats['label'], 3);
$subIds = [];
foreach (schedTerms() as $t) {
    if ($t['academic_year'] !== $statsYear || !isset($sourceScheduleId[$t['id']])) {
        continue;
    }
    foreach ($pdo->query('SELECT id FROM scheduling_sections WHERE term_id = ' . (int) $t['id'] . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $sid) {
        $insert('scheduling_section_submissions', ['schedule_id' => $sourceScheduleId[$t['id']], 'section_id' => $sid, 'status' => 'approved']);
        $subIds[] = $lastId();
    }
}
if ($stats['reviewed'] > 0 && !$subIds) {
    throw new RuntimeException('No section of ' . $stats['label'] . ' to hang the reviews on');
}
$reviewSeconds = (int) round($stats['avg_review_days'] * 86400);
if (count(array_filter([$stats['reviewed'] % 2 === 0, $stats['avg_review_days'] > 0.4])) !== 2) {
    throw new RuntimeException('The review loader needs an even number of reviews and an average above 0.4 day');
}
$decisions = [];
foreach ($stats['reasons'] as $reason => $n) {
    $decisions = array_merge($decisions, array_fill(0, $n, $reason));
}
$decisions = array_merge($decisions, array_fill(0, $stats['reviewed'] - $stats['returned'], null));
$officer = $userId[array_values(array_filter(array_column(schedSectionRows(), 'reviewed_by')))[0]];
foreach ($decisions as $i => $reason) {
    $sent = strtotime('2025-08-01 08:00:00') + $i * 3600;
    $insert('scheduling_section_reviews', ['submission_id' => $subIds[$i % count($subIds)], 'decision' => $reason === null ? 'approved' : 'returned',
                                           'return_reason' => $reason, 'review_comment' => $reason === null ? null : 'Please fix',
                                           'submitted_at' => date('Y-m-d H:i:s', $sent), 'reviewed_by' => $officer,
                                           'reviewed_at' => date('Y-m-d H:i:s', $sent + $reviewSeconds + ($i % 2 ? 34560 : -34560))]);
}
$openSubmission = (int) $pdo->query('SELECT id FROM scheduling_section_submissions WHERE schedule_id = ' . (int) $scheduleId . ' ORDER BY id LIMIT 1')->fetchColumn();
$insert('scheduling_section_reviews', ['submission_id' => $openSubmission, 'decision' => 'returned', 'return_reason' => 'gap', 'review_comment' => 'this term',
                                       'submitted_at' => '2026-07-14 08:00:00', 'reviewed_by' => $officer, 'reviewed_at' => '2026-07-20 08:00:00']);

// Exam periods of the open term (and one of an earlier term, which must not show up).
$periodId = [];
foreach (schedExamPeriods() as $key => $ep) {
    if ((SCHED_EXAM_PERIOD_NAMES[$key] ?? null) !== $ep['name']) {
        throw new RuntimeException("Exam period $key: name {$ep['name']} is not the standard name");
    }
    $insert('scheduling_exam_periods', ['term_id' => $current['id'], 'period' => $key, 'start_date' => $ep['from'], 'end_date' => $ep['to']]);
    $periodId[$key] = $lastId();
}
$insert('scheduling_exam_periods', ['term_id' => 1, 'period' => 'prelim', 'start_date' => '2025-09-22', 'end_date' => '2025-09-27']);
$oldPeriod = $lastId();
// Exam jobs: the sample's latest, an older one, a later failed one and a later one of another term
// (test-only jobs are numbered away from the sample's other jobs: one table holds them all).
$examJob = schedExamJob();
if ($examJob) {
    $settings = $examJob['settings'];
    unset($settings['period']);
    $finished = $examJob['finished_at'] . ':00';
    $jobRow = static fn(int $id, int $period, string $status, string $finishedAt, int $seconds, array $settings): array => [
        'id' => $id, 'job_type' => 'exam_timetable', 'exam_period_id' => $period, 'status' => $status, 'input_revision' => 0,
        'settings_json' => json_encode($settings), 'created_at' => date('Y-m-d H:i:s', strtotime($finishedAt) - $seconds - 30),
        'started_at' => date('Y-m-d H:i:s', strtotime($finishedAt) - $seconds), 'finished_at' => $finishedAt,
    ];
    $insert('scheduling_solver_jobs', $jobRow($examJob['job_id'] + 101, $periodId['prelim'], 'done', date('Y-m-d H:i:s', strtotime($finished) - 86400), 9, ['slots_per_day' => 3] + $settings));
    $insert('scheduling_solver_jobs', $jobRow($examJob['job_id'], $periodId[$examJob['settings']['period']], 'done', $finished, $examJob['seconds'], $settings));
    $insert('scheduling_solver_jobs', $jobRow($examJob['job_id'] + 102, $periodId['prelim'], 'failed', date('Y-m-d H:i:s', strtotime($finished) + 600), 2, $settings));
    $insert('scheduling_solver_jobs', $jobRow($examJob['job_id'] + 103, $oldPeriod, 'done', date('Y-m-d H:i:s', strtotime($finished) + 900), 4, $settings));
}

// Calendar links: a teacher with a link has a revoked old one and the sample's current one;
// a teacher with a login but no link has only a revoked one (so has no link).
foreach (array_keys(schedTeacherRows()) as $tid) {
    $feed = schedCalendarFeed($tid);
    if ($feed === null) {
        if (isset($teacherUser[$tid])) {
            $insert('scheduling_calendar_tokens', ['user_id' => $teacherUser[$tid], 'scope' => 'faculty', 'token_hash' => hash('sha256', "gone-$tid"), 'token_hint' => 'gone',
                                                   'created_at' => '2026-07-10 08:00', 'revoked_at' => '2026-07-12 09:00']);
        }
        continue;
    }
    if (!isset($teacherUser[$tid])) {
        throw new RuntimeException("Teacher $tid has a calendar link but no login in the loader");
    }
    $insert('scheduling_calendar_tokens', ['user_id' => $teacherUser[$tid], 'scope' => 'faculty', 'token_hash' => hash('sha256', "old-$tid"), 'token_hint' => 'old1',
                                           'created_at' => '2026-06-01 08:00', 'revoked_at' => '2026-07-06 10:14']);
    $insert('scheduling_calendar_tokens', ['user_id' => $teacherUser[$tid], 'scope' => 'faculty', 'token_hash' => hash('sha256', "new-$tid"),
                                           'token_hint' => $feed['token_hint'], 'created_at' => $feed['created_at'], 'last_used_at' => $feed['last_used_at'],
                                           'include_substitute' => (int) $feed['include']['substitute'], 'include_proctor' => (int) $feed['include']['proctor'],
                                           'include_room_section' => (int) $feed['include']['room_section']]);
}

// Auto-Assign: the sample's job on the working version, with its sections and proposal (as ids,
// plus a row whose section subject is gone, which is left out); an older job, a later failed one
// and a later one of the archived version must not be the one shown.
$auto = schedAutoAssignProposal();
if ($auto) {
    $autoRow = static fn(int $id, int $schedule, string $status, string $finishedAt, int $seconds, ?array $payload): array => [
        'id' => $id, 'job_type' => 'auto_assign', 'schedule_id' => $schedule, 'status' => $status, 'input_revision' => 0,
        'result_payload' => $payload === null ? null : json_encode($payload), 'created_at' => date('Y-m-d H:i:s', strtotime($finishedAt) - $seconds - 20),
        'started_at' => date('Y-m-d H:i:s', strtotime($finishedAt) - $seconds), 'finished_at' => $finishedAt,
    ];
    $payload = ['rows_total' => $auto['rows_total'], 'proposed' => $auto['proposed'], 'locked_kept' => $auto['locked_kept'],
                'hard' => $auto['hard'], 'soft' => $auto['soft'], 'rows' => [],
                'unplaced' => array_map(static fn(array $u): array => ['section' => $u[0], 'subject' => $u[1], 'reason' => $u[2]], $auto['unplaced'])];
    foreach ($auto['rows'] as [$sec, $sub, $tid, $room, $block, $result]) {
        $payload['rows'][] = ['section_subject_id' => $ssId[$sec][$sub], 'faculty_id' => $tid, 'room_id' => $roomId[$room],
                              'time_block_id' => $blockByLabel[$block]['id'], 'result' => $result];
    }
    $payload['rows'][] = ['section_subject_id' => 999999, 'faculty_id' => 1, 'room_id' => $roomId[$auto['rows'][0][3]],
                          'time_block_id' => $blockByLabel[$auto['rows'][0][4]]['id'], 'result' => 'proposed'];
    $finished = $auto['finished_at'] . ':00';
    $insert('scheduling_solver_jobs', $autoRow($auto['job_id'] + 201, $scheduleId, 'done', date('Y-m-d H:i:s', strtotime($finished) - 86400), 30, ['rows' => []] + $payload));
    $insert('scheduling_solver_jobs', $autoRow($auto['job_id'], $scheduleId, 'done', $finished, $auto['seconds'], $payload));
    foreach (array_reverse($auto['sections']) as $code) {
        $insert('scheduling_solver_job_sections', ['job_id' => $auto['job_id'], 'section_id' => $sectionId[$code]]);
    }
    $insert('scheduling_solver_job_sections', ['job_id' => $auto['job_id'] + 201, 'section_id' => $sectionId['BSIT-41005']]);
    $insert('scheduling_solver_jobs', $autoRow($auto['job_id'] + 202, $scheduleId, 'failed', date('Y-m-d H:i:s', strtotime($finished) + 600), 3, null));
    $insert('scheduling_solver_jobs', $autoRow($auto['job_id'] + 203, $oldScheduleId, 'done', date('Y-m-d H:i:s', strtotime($finished) + 900), 5, $payload));
}

// AI models: every version of each model (the shown one carries its test results and drivers),
// made by the Super Admin who trained them; the pending training job and the version it made.
$aiModels = schedAiModels();
$aiDetails = schedAiModelDetails();
$trainer = [];
$trainerId = static function (string $name) use (&$trainer, $insert, $lastId): int {
    if (!isset($trainer[$name])) {
        $login = 'trainer' . (count($trainer) + 1);
        $insert('users', ['username' => $login, 'email' => $login . '@example.test', 'password_hash' => '!', 'full_name' => $name, 'role_key' => 'superadmin']);
        $trainer[$name] = $lastId();
    }
    return $trainer[$name];
};
$jobOfVersion = [];
foreach (schedAiTrainingJobs() as $job) {
    $jobOfVersion[$job['model'] . '|' . $job['version']] = $job;
    $insert('scheduling_solver_jobs', [
        'id' => $job['job_id'], 'job_type' => 'ai_training', 'model_key' => $job['model'], 'status' => $job['status'] === 'finished' ? 'done' : $job['status'],
        'input_revision' => 0, 'settings_json' => json_encode(['method' => $job['method']]),
        'result_payload' => json_encode(['measures' => $job['measures'], 'fair_share' => $job['fair_share']]),
        'requested_by' => $trainerId($job['by']), 'created_at' => $job['started_at'] . ':00', 'started_at' => $job['started_at'] . ':00',
        'finished_at' => $job['finished_at'] . ':00',
    ]);
}
$aiVersionId = [];
foreach ($aiModels as $key => $m) {
    $d = $aiDetails[$key];
    foreach (array_reverse($d['versions']) as $v) {
        $shown = $v['status'] === 'active';
        $job = $jobOfVersion[$key . '|' . $v['version']] ?? null;
        $insert('scheduling_ai_models', [
            'model_key' => $key, 'version' => $v['version'], 'method' => $m['method'], 'library' => $d['library'],
            'data_range' => $shown ? $d['data'] : 'older data', 'term_count' => $v['terms'], 'row_count' => $shown ? $m['rows'] : 50,
            'test_term' => $job['test_term'] ?? $d['test_term'], 'metric' => $m['metric'], 'score' => $v['score'], 'rule_score' => $m['rule_score'],
            'status' => $v['status'], 'training_job_id' => $job['job_id'] ?? null, 'trained_by' => $trainerId($v['by']),
            'trained_at' => $v['trained_at'] . ' 10:00:00', 'activated_at' => $v['status'] === 'candidate' ? null : $v['trained_at'] . ' 11:00:00',
            'file_path' => "storage/ai/$key-v{$v['version']}.joblib",
            'test_results_json' => $shown ? json_encode($d['test']) : null, 'drivers_json' => $shown ? json_encode($d['drivers']) : null,
        ]);
        $aiVersionId[$key][$v['status']][] = $lastId();
    }
}
$activeAi = static fn(string $key): int => $aiVersionId[$key]['active'][0];
$olderAi = static fn(string $key): ?int => $aiVersionId[$key]['previous'][0] ?? $aiVersionId[$key]['retired'][0] ?? $aiVersionId[$key]['candidate'][0] ?? null;
$predict = static function (int $model, string $type, int $target, float $score, array $extra = []) use ($insert): void {
    $insert('scheduling_ai_predictions', ['model_id' => $model, 'target_type' => $type, 'target_id' => $target, 'score' => $score] + $extra);
};
// Section forecast of the active demand version; an older version's forecast must not show up.
foreach (schedSectionForecast()['programs'] as $prog => [$p, $lo, $hi]) {
    $predict($activeAi('demand'), 'program', $programId[$prog], $p, ['range_low' => $lo, 'range_high' => $hi]);
    if ($olderAi('demand')) {
        $predict($olderAi('demand'), 'program', $programId[$prog], $p + 5, ['range_low' => $lo + 5, 'range_high' => $hi + 5]);
    }
}
// Return risk of the working version's submissions; a score on the archived version must not show up.
$submissionOf = $pdo->query('SELECT sec.code, sub.id FROM scheduling_section_submissions sub JOIN scheduling_sections sec ON sec.id = sub.section_id WHERE sub.schedule_id = '
                            . (int) $scheduleId)->fetchAll(PDO::FETCH_KEY_PAIR);
foreach (schedReturnRiskScores() as $code => $pct) {
    $predict($activeAi('return_risk'), 'section_submission', (int) $submissionOf[$code], $pct, ['term_id' => $current['id']]);
}
$oldSubmission = (int) $pdo->query('SELECT id FROM scheduling_section_submissions WHERE schedule_id = ' . (int) $oldScheduleId . ' LIMIT 1')->fetchColumn();
$predict($activeAi('return_risk'), 'section_submission', $oldSubmission, 99, ['term_id' => $current['id']]);
// Teacher match for empty rows: the sample's suggestions, then a top candidate for one empty row of
// every other scored subject. A higher score on a row that has a teacher, and one by an older
// version, must not count.
$tm = $activeAi('teacher_match');
$scored = [];
foreach (schedTeacherSuggestions() as $g) {
    foreach ($g['candidates'] as $rank => [$tid, $match, $termsTaught]) {
        $predict($tm, 'section_subject', $ssId[$g['section']][$g['subject']], $match,
                 ['faculty_id' => $tid, 'rank_no' => $rank + 1, 'reasons_json' => json_encode(['terms_taught' => $termsTaught])]);
    }
    $scored[$g['subject']] = true;
}
foreach (schedTeacherMatchBest() as $sub => $best) {
    if ($best === null || isset($scored[$sub])) {
        continue;
    }
    foreach (schedUnassignedRows() as $u) {
        if ($u['subject'] === $sub) {
            $predict($tm, 'section_subject', $ssId[$u['section']][$sub], $best, ['faculty_id' => 1, 'rank_no' => 1, 'reasons_json' => json_encode(['terms_taught' => 1])]);
            if ($olderAi('teacher_match')) {
                $predict($olderAi('teacher_match'), 'section_subject', $ssId[$u['section']][$sub], 99, ['faculty_id' => 1, 'rank_no' => 1]);
            }
            break;
        }
    }
    $scored[$sub] = true;
}
$filledRow = schedScheduleRowsSource()[array_key_first(schedScheduleRowsSource())];
$predict($tm, 'section_subject', $ssId[$filledRow['section']][$filledRow['subject']], 99, ['faculty_id' => 1, 'rank_no' => 1]);
schedDbForget();

// Users of the dashboard: the accounts named by failed sign-ins and requests, then enough
// active accounts per role to match the sample's counts; an inactive account and a
// Registrar (not one of the dashboard's roles) must not be counted.
$emailUser = [];
$accountUser = static function (string $email) use (&$emailUser, $insert, $lastId): int {
    if (!isset($emailUser[$email])) {
        $insert('users', ['username' => strtok($email, '@'), 'email' => $email, 'password_hash' => '!', 'full_name' => $email, 'role_key' => 'faculty']);
        $emailUser[$email] = $lastId();
    }
    return $emailUser[$email];
};
foreach (schedFailedSignIns() as $f) {
    $accountUser($f['account']);
}
foreach (schedAccountRequests() as $r) {
    if ($r['type'] === 'Password reset') {
        $accountUser($r['for']);
    }
}
$insert('users', ['username' => 'gone', 'email' => 'gone@example.test', 'password_hash' => '!', 'full_name' => 'Gone', 'role_key' => 'faculty', 'status' => 'inactive']);
$insert('users', ['username' => 'registrar', 'email' => 'registrar@example.test', 'password_hash' => '!', 'full_name' => 'Registrar', 'role_key' => 'registrar']);
$have = $pdo->query("SELECT role_key, COUNT(*) FROM users WHERE status = 'active' GROUP BY role_key")->fetchAll(PDO::FETCH_KEY_PAIR);
foreach (schedAccountCounts() as $role => $n) {
    $need = $n - (int) ($have[$role] ?? 0);
    if ($need < 0) {
        throw new RuntimeException("The loader made more active $role accounts than the sample counts");
    }
    for ($i = 1; $i <= $need; $i++) {
        $insert('users', ['username' => "$role-$i", 'email' => "$role-$i@example.test", 'password_hash' => '!', 'full_name' => "$role $i", 'role_key' => $role]);
    }
}

// The activity log. Sign-ins per day (each a Staff login), with one sign-in the day before the
// 14 days and a sign-out today, which must not count.
$log = static function (string $action, ?int $user, ?string $role, string $at, string $detail = 'test') use ($insert): void {
    $insert('activity_logs', ['user_id' => $user, 'user_name' => $user === null ? 'Unknown' : 'user ' . $user, 'role_key' => $role,
                              'action' => $action, 'module_key' => 'System', 'detail' => $detail, 'created_at' => $at]);
};
$staffUser = $userId['Ana Cruz'];
foreach (schedSignInsPerDay() as $day => $n) {
    for ($i = 0; $i < $n; $i++) {
        $log('login', $staffUser, 'staff', $day . ' ' . sprintf('08:%02d:00', $i));
    }
}
$log('login', $staffUser, 'staff', date('Y-m-d 23:00:00', strtotime(array_key_first(schedSignInsPerDay()) . ' -1 day')));
$log('logout', $staffUser, 'staff', schedToday() . ' 08:59:00');
// Actions per role over the 7 days; one the day before, one by a Registrar and one by the
// system must not count (nor the sign-ins above).
$i = 0;
foreach (schedAuditCountsByRole() as $role => $n) {
    for ($k = 0; $k < $n; $k++, $i++) {
        $log('update', $staffUser, $role, date('Y-m-d', strtotime(schedToday() . ' -' . ($i % 7) . ' days')) . ' 08:30:00');
    }
}
$log('update', $staffUser, 'staff', date('Y-m-d 23:59:00', strtotime(schedToday() . ' -7 days')));
$log('update', $emailUser ? reset($emailUser) : null, 'registrar', schedToday() . ' 08:31:00');
$log('update', null, null, schedToday() . ' 08:32:00');
// Failed sign-ins: one log entry per attempt, ending at the sample's time, and the lockout;
// an unknown login the day before the 7 days must not show up.
foreach (schedFailedSignIns() as $f) {
    $end = strtotime($f['at'] . ':00');
    for ($k = $f['attempts'] - 1; $k >= 0; $k--) {
        $log('login_failed', $emailUser[$f['account']], 'faculty', date('Y-m-d H:i:s', $end - $k * 40), 'Invalid password');
    }
    if ($f['locked']) {
        $log('lockout', $emailUser[$f['account']], 'faculty', date('Y-m-d H:i:s', $end), 'Login locked after failed attempts');
    }
}
$log('login_failed', null, null, date('Y-m-d 22:00:00', strtotime(schedToday() . ' -7 days')), 'Invalid login attempt (unknown credentials)');
// Password-reset requests waiting for the Admin; one already approved must not show up.
foreach (schedAccountRequests() as $r) {
    if ($r['type'] === 'Password reset') {
        $insert('password_reset_requests', ['user_id' => $emailUser[$r['for']], 'module_key' => 'scheduling', 'reason' => 'test', 'created_at' => $r['at'] . ':00']);
    }
}
$insert('password_reset_requests', ['user_id' => $staffUser, 'module_key' => 'scheduling', 'reason' => 'done', 'status' => 'approved',
                                    'created_at' => '2026-07-15 08:00:00', 'resolved_at' => '2026-07-15 09:00:00']);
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
 * - schedRoomRows: an inactive room named only by a cloning review row is left out.
 * - schedLastClone: a section outside the slice is not listed as new.
 * - schedAccountRequests: the system keeps only password-reset requests (no forwarding),
 *   so only the sample's password resets are compared.
 * - schedAiModelDetails: the Train form's data choices come from the Python service's training
 *   data (API phase), so they are empty in the database: the sample's are left out.
 * - schedTeacherSuggestions: the sample lists only the row the Staff dashboard shows; the
 *   database has one for every ranked empty row, so only the sample's rows are compared.
 * - schedTeacherMatchBest: pages look subjects up by code (no order), so keys are compared sorted.
 * - schedWorkingVersion: the loader keeps an unpublished version 1 (archived), so the working
 *   draft is version 2 in the database: the sample side gets version 2.
 */
$normalise = [
    'schedWorkingVersion' => static fn(array $v, bool $sample): array => $sample ? ['version' => 2] + $v : $v,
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
    'schedLastClone' => static fn(?array $c, bool $sample): ?array => $c === null ? null
        : ['new_sections' => array_values(array_diff($c['new_sections'], $outsideSlice))] + $c,
    'schedRoomRows' => static fn(array $rows, bool $sample): array => array_values(array_filter($rows, static fn(array $r): bool => !in_array($r['code'], $outsideRooms, true))),
    'schedAccountRequests' => static fn(array $rows, bool $sample): array => array_values(array_filter($rows, static fn(array $r): bool => $r['type'] === 'Password reset')),
    'schedAiModelDetails' => static fn(array $models, bool $sample): array => array_map(static function (array $d): array {
        $d['train']['data'] = [];
        return $d;
    }, $models),
    'schedTeacherMatchBest' => static function (array $best, bool $sample): array {
        ksort($best);
        return $best;
    },
    'schedTeacherSuggestions' => static function (array $rows, bool $sample): array {
        $shown = array_map(static fn(array $g): string => $g['section'] . '|' . $g['subject'], schedTeacherSuggestions());
        return array_values(array_filter($rows, static fn(array $g): bool => in_array($g['section'] . '|' . $g['subject'], $shown, true)));
    },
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

// Functions that take an argument: every term's cloning source, every teacher's calendar link.
foreach (schedTerms() as $t) {
    $diff = firstDiff(schedCloneSource($t['id']), schedDbCloneSource($t['id']));
    $say($diff === '', "schedDbCloneSource({$t['id']}) = schedCloneSource({$t['id']})", $diff);
}
foreach (array_keys(schedTeacherRows()) as $tid) {
    $diff = firstDiff(schedCalendarFeed($tid), schedDbCalendarFeed($tid));
    if ($diff !== '' || $tid === 1) {
        $say($diff === '', "schedDbCalendarFeed($tid) = schedCalendarFeed($tid)" . ($tid === 1 ? ' (and every other teacher)' : ''), $diff);
    }
}

// The signed-in teacher: the login linked to the sample's teacher, then nobody.
$_SESSION['user_id'] = $teacherUser[schedCurrentTeacherId()];
$say(schedDbCurrentTeacherId() === schedCurrentTeacherId(), 'schedDbCurrentTeacherId() = schedCurrentTeacherId() for that teacher\'s login');
$_SESSION['user_id'] = $userId['Ana Cruz'];
$say(schedDbCurrentTeacherId() === 0, 'schedDbCurrentTeacherId() is 0 for a login with no teacher record');
unset($_SESSION['user_id']);

// Edge cases the sample cannot show, each inside a transaction that is rolled back.
$edge = static function (string $label, callable $change, callable $check) use ($pdo, $say): void {
    $pdo->beginTransaction();
    try {
        $change();
        schedDbForget();
        $say((bool) $check(), $label);
    } catch (Throwable $e) {
        $say(false, $label, $e->getMessage());
    } finally {
        $pdo->rollBack();
        schedDbForget();
    }
};
$edge('Setup checklist: time blocks not done when every block of the open term is switched off',
    static fn() => $pdo->prepare('UPDATE scheduling_time_blocks SET is_active = 0 WHERE term_id = ?')->execute([$current['id']]),
    static fn(): bool => schedDbSetupChecklist()[0]['done'] === false && schedDbSetupChecklist()[1]['done'] === true);
$edge('Setup checklist: rooms not done when no room can be booked',
    static fn() => $pdo->exec("UPDATE scheduling_rooms SET status = 'under_repair' WHERE status = 'available'"),
    static fn(): bool => schedDbSetupChecklist()[1]['done'] === false && schedDbSetupChecklist()[0]['done'] === true);
$firstFail = schedFailedSignIns()[0] ?? null;
if ($firstFail) {
    $earlier = date('Y-m-d 10:00:00', strtotime(schedToday() . ' -3 days'));
    $edge('Failed sign-ins: the same account on an earlier day is a line of its own',
        static fn() => $insert('activity_logs', ['user_id' => $emailUser[$firstFail['account']], 'role_key' => 'faculty', 'action' => 'login_failed',
                                                 'detail' => 'Invalid password', 'created_at' => $earlier]),
        static fn(): bool => schedDbFailedSignIns() === array_merge(
            array_values(array_filter(schedFailedSignIns(), static fn(array $f): bool => $f['at'] > substr($earlier, 0, 16))),
            [['at' => substr($earlier, 0, 16), 'account' => $firstFail['account'], 'attempts' => 1, 'locked' => false]],
            array_values(array_filter(schedFailedSignIns(), static fn(array $f): bool => $f['at'] < substr($earlier, 0, 16))),
        ));
}

// AI models: a roll back (an older version active again), a model switched off, and the Super
// Admin's decision on a training job (activate, or keep the old version).
$setAi = static function (int $id, string $status, bool $activated = true) use ($pdo): void {
    $pdo->prepare('UPDATE scheduling_ai_models SET status = ?, activated_at = ' . ($activated ? 'COALESCE(activated_at, NOW())' : 'NULL') . ' WHERE id = ?')
        ->execute([$status, $id]);
};
if ($olderAi('demand')) {
    $edge('AI: after a roll back the model shows the older active version',
        static function () use ($setAi, $activeAi, $olderAi): void {
            $setAi($activeAi('demand'), 'previous');
            $setAi($olderAi('demand'), 'active');
        },
        static fn(): bool => schedDbAiModels()['demand']['status'] === 'active'
            && schedDbAiModels()['demand']['version'] === $aiModels['demand']['version'] - 1);
}
$edge('AI: a switched-off model shows Off with its last version, and makes no forecast',
    static fn() => $setAi($activeAi('demand'), 'previous'),
    static fn(): bool => schedDbAiModels()['demand']['status'] === 'off'
        && schedDbAiModels()['demand']['version'] === $aiModels['demand']['version'] && schedDbSectionForecast()['programs'] === []);
$pendingJob = schedAiTrainingJobs()[0] ?? null;
if ($pendingJob && $pendingJob['decision'] === null) {
    $made = $aiVersionId[$pendingJob['model']]['candidate'][0];
    $edge('AI: an activated training job is decided (activated) and the model shows the new version',
        static function () use ($setAi, $activeAi, $made, $pendingJob): void {
            $setAi($activeAi($pendingJob['model']), 'previous');
            $setAi($made, 'active');
        },
        static fn(): bool => schedDbAiTrainingJobs()[0]['decision'] === 'activated'
            && schedDbAiModels()[$pendingJob['model']]['version'] === $pendingJob['version']);
    $edge('AI: a training job whose version was not used is decided (kept)',
        static fn() => $setAi($made, 'retired', false),
        static fn(): bool => schedDbAiTrainingJobs()[0]['decision'] === 'kept'
            && schedDbAiModels()[$pendingJob['model']]['version'] === $aiModels[$pendingJob['model']]['version']);
}

// ---------------------------------------------------------------- step 3: saving forms
// Each handler of includes/actions-setup.php runs in a transaction that is rolled back.
require_once __DIR__ . '/../includes/actions.php';
$act = static function (string $label, callable $run, callable $check) use ($pdo, $say): void {
    $pdo->beginTransaction();
    try {
        schedDbForget();
        try {
            $result = $run();
        } catch (SchedInputError $e) {
            $result = 'refused: ' . $e->getMessage();
        }
        schedDbForget();
        $ok = (bool) $check($result);
        $say($ok, $label, $ok ? '' : (is_string($result) ? $result : (string) json_encode($result, JSON_UNESCAPED_UNICODE)));
    } catch (Throwable $e) {
        $say(false, $label, get_class($e) . ': ' . $e->getMessage());
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        schedDbForget();
    }
};
$refused = static fn(string $start): callable => static fn($r): bool => is_string($r) && str_starts_with($r, 'refused: ' . $start);
$count = static fn(string $sql, array $params = []): int => (int) schedDbRows($sql, $params)[0]['n'];
$termIn = static fn(array $over = []): array => array_replace([
    'term_id' => (string) $current['id'], 'academic_year' => $current['academic_year'], 'semester' => $current['semester'],
    'campus' => $current['campus'], 'classes_start' => $current['classes_start'], 'classes_end' => $current['classes_end'],
    'max_units_full_time' => '24', 'max_units_part_time' => '12',
    'deadlines' => array_column(schedTermDeadlines(), 'due_date', 'deadline_type'),
], $over);

$act('P03 Save changes: the term details and deadlines are saved',
    static fn() => schedActSaveTerm($termIn(['max_units_full_time' => '25.5', 'deadlines' => ['publishing' => '2026-08-09'] + $termIn()['deadlines']])),
    static fn(): bool => schedDbCurrentTerm()['max_units_full_time'] === 25.5
        && array_column(schedDbTermDeadlines(), 'due_date', 'deadline_type')['publishing'] === '2026-08-09');
$act('P03 Save changes: deadlines out of workflow order are refused',
    static fn() => schedActSaveTerm($termIn(['deadlines' => ['faculty_availability' => '2026-07-01'] + $termIn()['deadlines']])),
    $refused('"Faculty availability" cannot be due before "Setup data"'));
$act('P03 Save changes: a year and semester of another term are refused',
    static fn() => schedActSaveTerm($termIn(['academic_year' => schedTerms()[1]['academic_year'], 'semester' => schedTerms()[1]['semester']])),
    $refused(schedTermLabel(schedTerms()[1]) . ' already exists'));
$act('P03 Open Term: refused while a term is open',
    static fn() => schedActOpenTerm($termIn(['academic_year' => '2027-2028'])),
    $refused('Close ' . schedTermLabel($current)));
$act('P03 Close term: closes the term and saves its room use',
    static fn() => schedActCloseTerm(['term_id' => (string) $current['id']]),
    static fn(): bool => schedDbCurrentTerm() === null
        && schedDbRoomUseHistory()[$current['id']]['groups'] == array_map(
            static fn(array $g): array => [round($g['booked'], 1), round($g['open'], 1)], schedRoomUseNow()['groups']));
$act('P03 Open Term: the year and semester of a closed term are refused (it is not opened again)',
    static function () use ($current, $termIn) {
        schedActCloseTerm(['term_id' => (string) $current['id']]);
        schedDbForget();
        return schedActOpenTerm($termIn(['term_id' => '', 'academic_year' => schedTerms()[1]['academic_year'], 'semester' => schedTerms()[1]['semester']]));
    },
    $refused(schedTermLabel(schedTerms()[1]) . ' already exists'));
$noticeUsers = $count("SELECT COUNT(*) AS n FROM users WHERE status = 'active' AND role_key IN ('sms_admin', 'faculty', 'staff', 'academic_officer')");
$act('P03 Open Term after closing: the term, its deadlines, version 1 and a notice per user (also by e-mail)',
    static function () use ($current, $termIn) {
        schedActCloseTerm(['term_id' => (string) $current['id']]);
        schedDbForget();
        return schedActOpenTerm($termIn(['term_id' => '', 'academic_year' => '2027-2028', 'classes_start' => '2027-08-16', 'classes_end' => '2027-12-11',
            'deadlines' => ['setup_data' => '2027-07-01', 'faculty_availability' => '2027-07-08', 'staff_drafts' => '2027-07-15',
                            'officer_review' => '2027-07-22', 'publishing' => '2027-07-29']]));
    },
    static fn(): bool => schedDbCurrentTerm()['academic_year'] === '2027-2028'
        && !in_array('', array_column(schedDbTermDeadlines(), 'due_date'), true)
        && schedDbRows("SELECT version_no, status FROM scheduling_schedules WHERE id = ?", [schedDbScheduleId()]) === [['version_no' => 1, 'status' => 'draft']]
        && $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE title = 'AY 2027-2028 · 1st Semester is open' AND email_status = 'pending'") === $noticeUsers);

$blocks = schedTimeBlocks();
$usedBlock = array_values(array_filter($blocks, static fn(array $b): bool => $b['in_use'] && count($b['days']) > 1))[0];
$freeBlock = array_values(array_filter($blocks, static fn(array $b): bool => !$b['in_use'] && !$b['is_active']))[0] ?? null;
$blockIn = static fn(array $b, array $over = []): array => array_replace(['block_id' => (string) $b['id'], 'label' => $b['label'],
    'days' => array_map('strval', $b['days']), 'start_time' => $b['start_time'], 'end_time' => $b['end_time'], 'block_type' => $b['block_type']], $over);
$act('P08 Add Time Block: the block and its days are saved',
    static fn() => schedActSaveBlock(['block_id' => '', 'label' => 'TST-1', 'days' => ['2', '4'], 'start_time' => '19:30', 'end_time' => '21:00', 'block_type' => 'lecture']),
    static fn(): bool => array_slice(schedDbTimeBlockRows(), -1)[0]['label'] === 'TST-1'
        && array_slice(schedDbTimeBlockRows(), -1)[0]['days'] === [2, 4] && array_slice(schedDbTimeBlockRows(), -1)[0]['end_time'] === '21:00');
$act('P08 Add Time Block: a code used this term is refused (any case)',
    static fn() => schedActSaveBlock($blockIn($blocks[0], ['block_id' => '', 'label' => strtolower($blocks[0]['label']), 'start_time' => '20:00', 'end_time' => '21:00', 'days' => ['6']])),
    $refused('Block code'));
$act('P08 Add Time Block: an overlap with an active block is refused',
    static fn() => schedActSaveBlock($blockIn($blocks[0], ['block_id' => '', 'label' => 'TST-2'])),
    $refused('Overlaps ' . $blocks[0]['label']));
$act('P08 Save Time Block: a day classes meet on cannot be removed',
    static fn() => schedActSaveBlock($blockIn($usedBlock, ['days' => array_map('strval', array_slice($usedBlock['days'], 0, -1))])),
    $refused('Classes meet on'));
$act('P08 Save Time Block: moving a used block marks the version as changed',
    static fn() => schedActSaveBlock($blockIn($usedBlock, ['start_time' => '06:00', 'end_time' => '07:00'])),
    static fn($r): bool => is_string($r) && str_contains($r, 'run the Conflict Checker')
        && $count('SELECT data_revision AS n FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()]) === 1);
$act('P08 delete: a block that classes use is refused',
    static fn() => schedActDeleteBlock(['block_id' => (string) $usedBlock['id']]),
    $refused($usedBlock['label'] . ' is used by classes'));
if ($freeBlock) {
    $act('P08 delete: a block no class used is deleted',
        static fn() => schedActDeleteBlock(['block_id' => (string) $freeBlock['id']]),
        static fn(): bool => !in_array($freeBlock['label'], array_column(schedDbTimeBlockRows(), 'label'), true));
    $act('P08 reactivate: refused when an active block now overlaps it',
        static function () use ($freeBlock, $blockIn) {
            schedActSaveBlock($blockIn($freeBlock, ['block_id' => '', 'label' => 'TST-3']));
            return schedActReactivateBlock(['block_id' => (string) $freeBlock['id']]);
        },
        $refused('Overlaps TST-3'));
}
$act('P08 deactivate: the block is switched off',
    static fn() => schedActDeactivateBlock(['block_id' => (string) $usedBlock['id']]),
    static fn(): bool => array_column(schedDbTimeBlockRows(), 'is_active', 'label')[$usedBlock['label']] === 0);

// The open room with the most rows of sections not yet approved.
$draftRows = [];
foreach (schedScheduleRows() as $r) {
    if ($r['room'] !== '' && $r['section_status'] !== 'approved') {
        $draftRows[$r['room']] = ($draftRows[$r['room']] ?? 0) + 1;
    }
}
$openRooms = array_column(array_filter(schedRoomRows(), static fn(array $r): bool => $r['status'] === 'available'), null, 'code');
$draftRows = array_intersect_key($draftRows, $openRooms);
arsort($draftRows);
$flagRoom = $openRooms[array_key_first($draftRows)];
$roomIn = static fn(array $r, array $over = []): array => array_replace(['room_id' => (string) $r['id'], 'code' => $r['code'],
    'capacity' => (string) $r['capacity'], 'building_id' => (string) $r['building_id'], 'floor' => (string) $r['floor'],
    'room_type_id' => (string) $r['room_type_id'], 'status' => $r['status'], 'unavailable_until' => '', 'note' => ''], $over);
$roomFlags = static fn(string $status): int => (int) schedDbRows(
    "SELECT COUNT(*) AS n FROM scheduling_conflicts WHERE room_id = ? AND conflict_type_code = 'room_unavailable' AND status = ? AND entry_id < 9000",
    [$flagRoom['id'], $status])[0]['n'];
$act('P09 Save room: closing a room flags the rows of sections not yet approved; opening it clears them',
    static function () use ($roomIn, $flagRoom, $roomFlags): array {
        $before = $roomFlags('resolved');
        schedActSaveRoom($roomIn($flagRoom, ['status' => 'under_repair', 'unavailable_until' => '2026-09-15']));
        $open = $roomFlags('open');
        schedActSaveRoom($roomIn($flagRoom, ['status' => 'inactive']));
        $again = $roomFlags('open');
        schedActSaveRoom($roomIn($flagRoom, ['status' => 'available']));
        return [$open, $again, $roomFlags('open'), $roomFlags('resolved') - $before,
                (int) schedDbRows('SELECT data_revision FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()])[0]['data_revision']];
    },
    static fn($r): bool => $r === [$draftRows[$flagRoom['code']], $draftRows[$flagRoom['code']], 0, $draftRows[$flagRoom['code']], 2]);
$act('P09 Add room: a used room code is refused (any case)',
    static fn() => schedActSaveRoom($roomIn($flagRoom, ['room_id' => '', 'code' => strtolower($flagRoom['code'])])),
    $refused('Room code'));
$act('P09 Add room: an empty floor is the 1st floor',
    static fn() => schedActSaveRoom($roomIn($flagRoom, ['room_id' => '', 'code' => 'TST-101', 'floor' => ''])),
    static fn(): bool => array_column(schedDbRoomRows(), 'floor', 'code')['TST-101'] === 1);

// ---------------------------------------------------------------- step 3, slice 2: P11, P12, P15
// (includes/actions-assign.php and the conflict check of includes/conflict-check.php)

// The check reads the same data from the database as from the sample. Stated adjustments: the
// database counts the units of its own rows (the sample's loads are term-wide totals), qualified
// subjects are compared sorted, and the inactive room named only by a cloning review row is left out (as for schedRoomRows).
$checkSample = schedCheckDataSample();
foreach ($checkSample['teachers'] as $tid => &$t) {
    $t['load_units'] = 0.0;
    foreach ($checkSample['rows'] as $r) {
        $t['load_units'] += $r['teacher_id'] === $tid ? $r['units'] : 0.0;
    }
    sort($t['subjects']);
}
unset($t);
$checkDb = schedCheckDataDb();
foreach ($checkDb['teachers'] as &$t) {
    sort($t['subjects']);
}
unset($t);
$checkDb['rooms'] = array_intersect_key($checkDb['rooms'], $checkSample['rooms']);
$diffKeys = [];
foreach (['rows', 'teachers', 'rooms', 'blocks'] as $part) {
    if ($checkSample[$part] != $checkDb[$part]) {
        foreach ($checkSample[$part] as $k => $v) {
            if (($checkDb[$part][$k] ?? null) != $v) { $diffKeys[] = "$part/$k"; }
        }
        foreach (array_diff_key($checkDb[$part], $checkSample[$part]) as $k => $v) { $diffKeys[] = "$part/$k (database only)"; }
    }
}
$say($diffKeys === [], 'schedCheckDataDb() reads the same rows, teachers, rooms and blocks as the sample', implode(', ', array_slice($diffKeys, 0, 6)));

$as = static function (string $role, string $name) use ($userId): void {
    $_SESSION = ['user_id' => $userId[$name], 'user_role_key' => $role, 'user_name' => $name];
};
$officer = schedSectionRows()['BSIT-41001']['reviewed_by'];
$ana = schedCurrentStaffName();
$entryOf = static fn(string $section, string $subject): array => array_values(array_filter(schedScheduleRowsSource(),
    static fn(array $r): bool => $r['section'] === $section && $r['subject'] === $subject))[0];
/** A teacher, block and room that pass the live check with no warning ($soft: one with a warning instead). */
$pick = static function (string $section, string $subject, bool $soft = false): array {
    $data = schedCheckDataDb();
    $row = array_values(array_filter($data['rows'], static fn(array $r): bool => $r['section'] === $section && $r['subject'] === $subject))[0] ?? null;
    $sub = schedSubjects()[$subject] + ['section' => $section, 'students' => schedSectionRows()[$section]['max_students']];
    foreach ($data['teachers'] as $t) {
        foreach (in_array($subject, $t['subjects'], true) ? $data['blocks'] : [] as $b) {
            foreach ($b['is_active'] && schedBlockFits($b, $sub) ? $data['rooms'] : [] as $room) {
                if (!schedRoomFits($room, $sub)) { continue; }
                $cand = ['section' => $section, 'subject' => $subject, 'units' => (float) $sub['units'], 'students' => $sub['students'],
                         'teacher_id' => $t['id'], 'room' => $room['code'], 'block' => $b['label']];
                if (schedCheckWorst(schedCheckCandidate($data, $cand, $row['id'] ?? null, $row['teacher_id'] ?? null))['status'] === ($soft ? 'soft' : 'ok')) {
                    return ['section' => $section, 'subject' => $subject, 'teacher_id' => (string) $t['id'], 'block' => $b['label'], 'room' => $room['code']];
                }
            }
        }
    }
    throw new RuntimeException("No " . ($soft ? 'soft' : 'clean') . " slot for $section $subject in the sample");
};
$conflictIds = static fn(): array => array_map('intval', array_column(schedDbRows(
    "SELECT c.id FROM scheduling_conflicts c JOIN scheduling_schedule_entries e ON e.id = c.entry_id
      WHERE e.schedule_id = ? AND c.status IN ('open', 'accepted') ORDER BY c.id", [schedDbScheduleId()]), 'id'));
$status = static fn(string $section): ?string => schedDbRows(
    'SELECT sub.status FROM scheduling_section_submissions sub JOIN scheduling_sections sec ON sec.id = sub.section_id
      WHERE sub.schedule_id = ? AND sec.code = ?', [schedDbScheduleId(), $section])[0]['status'] ?? null;
$revision = static fn(): int => (int) schedDbRows('SELECT data_revision FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()])[0]['data_revision'];
$hardOf = static fn(int $entry): int => $count(
    "SELECT COUNT(*) AS n FROM scheduling_conflicts c JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
      WHERE c.entry_id = ? AND c.status = 'open' AND t.severity = 'hard'", [$entry]);
$loadIds = array_column(array_filter(schedConflictRows(), static fn(array $c): bool => $c['type'] === 'load_limit'), 'id');
$keptIds = array_values(array_diff(array_column(schedConflictRows(), 'id'), $loadIds));
$clash = schedConflictRows()[0];   // the teacher overlap of the sample
$clashRow = schedScheduleRows()[$clash['entry_id']];
$aoCount = $count("SELECT COUNT(*) AS n FROM users WHERE status = 'active' AND role_key = 'academic_officer'");

$act('P15 Run Check Now: the listed conflicts stay (ids kept); the loads the database does not reach are cleared',
    static function () use ($as, $officer, $conflictIds): array {
        $as('academic_officer', $officer);
        $msg = schedActRunCheck([]);
        return [$msg, $conflictIds(), schedDbLastConflictCheck() === schedNow()];
    },
    static fn($r): bool => is_array($r) && str_contains($r[0], '(0 new, ' . count($loadIds) . ' cleared)') && $r[1] === $keptIds && $r[2]);
$act('P11 Save row (Staff): a hard conflict is refused, as the Edit modal refuses it',
    static function () use ($as, $ana, $clashRow) {
        $as('staff', $ana);
        return schedActSaveRow(['section' => $clashRow['section'], 'subject' => $clashRow['subject'], 'teacher_id' => (string) $clashRow['teacher_id'],
                                'block' => $clashRow['block'], 'room' => $clashRow['room']]);
    },
    $refused('Not saved: ' . $clashRow['teacher'] . ' already teaches'));
$act('P11 Save row (Staff): a clean change is saved, its conflict cleared, the version marked changed',
    static function () use ($as, $ana, $clashRow, $pick, $revision): array {
        $as('staff', $ana);
        $before = $revision();
        $in = $pick($clashRow['section'], $clashRow['subject']);
        schedActSaveRow($in);
        schedDbForget();
        $row = schedDbScheduleRowsSource();
        $row = array_values(array_filter($row, static fn(array $r): bool => $r['id'] === $clashRow['id']))[0];
        return [$row['teacher_id'] === (int) $in['teacher_id'] && $row['block'] === $in['block'] && $row['room'] === $in['room'],
                $revision() - $before];
    },
    static fn($r): bool => $r === [true, 1]
        && schedDbRows('SELECT status FROM scheduling_conflicts WHERE id = ?', [$clash['id']])[0]['status'] === 'resolved');
$other = array_key_first(array_filter(schedSectionRows(), static fn(array $s, string $code): bool => $s['assigned_to'] !== null
    && $s['assigned_to'] !== $ana && $s['status'] === 'draft' && schedSection($code)['stats']['filled'] > 0, ARRAY_FILTER_USE_BOTH));
$act('P11 Save row (Staff): a section of another Staff member is refused',
    static function () use ($as, $ana, $other) {
        $as('staff', $ana);
        $row = array_values(array_filter(schedScheduleRows(), static fn(array $r): bool => $r['section'] === $other))[0];
        return schedActSaveRow(['section' => $other, 'subject' => $row['subject'], 'teacher_id' => (string) $row['teacher_id'], 'block' => $row['block'], 'room' => $row['room']]);
    },
    $refused($other . ' is assigned to another Staff member'));
$lockedRow = array_values(array_filter(schedScheduleRows(), static fn(array $r): bool => $r['is_locked'] && $r['section_status'] === 'submitted'))[0];
$act('P11 Save row (Officer): a locked row is refused until it is unlocked',
    static function () use ($as, $officer, $lockedRow) {
        $as('academic_officer', $officer);
        return schedActSaveRow(['section' => $lockedRow['section'], 'subject' => $lockedRow['subject'], 'teacher_id' => (string) $lockedRow['teacher_id'],
                                'block' => $lockedRow['block'], 'room' => $lockedRow['room']]);
    },
    $refused($lockedRow['section'] . ' ' . $lockedRow['subject'] . ' is locked'));
$softRow = schedScheduleRows()[schedConflictRows()[6]['entry_id']];   // the first 'prefer not' warning (no reason yet)
$act('P11 Save row (Staff): a soft warning needs a reason; with one, the reason is kept with the warning',
    static function () use ($as, $ana, $softRow): array {
        $as('staff', $ana);
        $in = ['section' => $softRow['section'], 'subject' => $softRow['subject'], 'teacher_id' => (string) $softRow['teacher_id'],
               'block' => $softRow['block'], 'room' => $softRow['room']];
        try {
            schedActSaveRow($in);
            $first = 'saved';
        } catch (SchedInputError $e) {
            $first = $e->getMessage();
        }
        schedActSaveRow($in + ['reason' => 'The only lab with the DB server.']);
        return [$first, schedDbRows("SELECT staff_reason FROM scheduling_conflicts WHERE entry_id = ? AND status = 'open'", [$softRow['id']])[0]['staff_reason'] ?? null];
    },
    static fn($r): bool => str_starts_with($r[0], 'Give a reason for the soft warning') && $r[1] === 'The only lab with the DB server.');
$act('P11 Submit for Review: refused with a hard conflict, then until each soft warning has a reason; then submitted, with a notice per Academic Officer',
    static function () use ($as, $ana, $clashRow, $pick, $status): array {
        $as('staff', $ana);
        $out = [];
        $reasons = array_fill_keys(array_column(schedSection($clashRow['section'])['subjects'], 'code'), 'Only free lab slot.');
        foreach ([[], 'fix', ['reason' => []], ['reason' => $reasons]] as $step) {
            if ($step === 'fix') {
                schedActSaveRow($pick($clashRow['section'], $clashRow['subject']));
                continue;
            }
            try {
                $out[] = schedActSubmitSection(['section' => $clashRow['section']] + $step)['message'];
            } catch (SchedInputError $e) {
                $out[] = 'refused: ' . $e->getMessage();
            }
        }
        $out[] = $status($clashRow['section']);
        $out[] = (int) schedDbRows("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'submission' AND title = ?", [$clashRow['section'] . ' submitted for review'])[0]['n'];
        return $out;
    },
    static fn($r): bool => str_starts_with($r[0], 'refused: ' . $clashRow['section'] . ' has 1 hard conflict')
        && str_starts_with($r[1], 'refused: Give a reason for the soft warning on ')
        && str_starts_with($r[2], $clashRow['section'] . ' is submitted') && $r[3] === 'submitted' && $r[4] === $aoCount);
$submitted = array_keys(array_filter(schedSectionRows(), static fn(array $s): bool => $s['status'] === 'submitted'));
$act('P11 Return to Staff: needs the main reason and 10+ characters; saves the review and tells the Staff member',
    static function () use ($as, $officer, $submitted, $status, $count): array {
        $as('academic_officer', $officer);
        $out = [];
        foreach ([['comment' => 'Too short', 'return_reason' => 'room'], ['comment' => 'Move IT302 to a lab with 45 seats.', 'return_reason' => 'nope'],
                  ['comment' => 'Move IT302 to a lab with 45 seats.', 'return_reason' => 'room']] as $in) {
            try {
                $out[] = schedActReturnSection(['section' => $submitted[0]] + $in)['message'];
            } catch (SchedInputError $e) {
                $out[] = 'refused: ' . $e->getMessage();
            }
        }
        $out[] = $status($submitted[0]);
        $out[] = schedDbRows("SELECT decision, return_reason, review_comment FROM scheduling_section_reviews ORDER BY id DESC LIMIT 1")[0];
        $out[] = $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'return' AND title = ?", [$submitted[0] . ' was returned']);
        return $out;
    },
    static fn($r): bool => str_starts_with($r[0], 'refused: The comment') && str_starts_with($r[1], 'refused: Choose the main reason')
        && $r[3] === 'returned' && $r[4] === ['decision' => 'returned', 'return_reason' => 'room', 'review_comment' => 'Move IT302 to a lab with 45 seats.'] && $r[5] === 1);
$cleanSubmitted = array_values(array_filter($submitted, static fn(string $code): bool => schedSection($code)['stats']['hard'] === 0))[0];
$act('P11 Approve: a submitted section with no hard conflict is approved, with a review row',
    static function () use ($as, $officer, $cleanSubmitted, $status): array {
        $as('academic_officer', $officer);
        schedActApproveSection(['section' => $cleanSubmitted]);
        return [$status($cleanSubmitted), schedDbRows('SELECT decision FROM scheduling_section_reviews ORDER BY id DESC LIMIT 1')[0]['decision']];
    },
    static fn($r): bool => $r === ['approved', 'approved']);
$act('P11 Approve: a section that is not submitted is refused',
    static function () use ($as, $officer, $clashRow) {
        $as('academic_officer', $officer);
        return schedActApproveSection(['section' => $clashRow['section']]);
    },
    $refused($clashRow['section'] . ' is a draft, not submitted'));
$act('P11 Lock: the Academic Officer locks a row; Staff then cannot change it',
    static function () use ($as, $officer, $ana, $clashRow, $entryOf) {
        $row = schedScheduleRows()[$entryOf($clashRow['section'], 'GE301')['id']];
        $as('academic_officer', $officer);
        schedActToggleLock(['entry_id' => (string) $row['id'], 'lock' => '1']);
        $as('staff', $ana);
        return schedActSaveRow(['section' => $row['section'], 'subject' => $row['subject'], 'teacher_id' => (string) $row['teacher_id'], 'block' => $row['block'], 'room' => $row['room']]);
    },
    $refused($clashRow['section'] . ' GE301 is locked'));
$act('P11 Auto-Assign: queues a job for the ticked sections; approved sections and a second job are refused',
    static function () use ($as, $officer): array {
        $as('academic_officer', $officer);
        $out = [];
        foreach ([['BSIT-41001'], ['BSIT-41006', 'BSIT-41008'], ['BSIT-41004']] as $codes) {
            try {
                $out[] = schedActStartAutoAssign(['sections' => $codes])['message'];
            } catch (SchedInputError $e) {
                $out[] = 'refused: ' . $e->getMessage();
            }
        }
        $out[] = schedDbRows("SELECT j.status, j.settings_json, COUNT(js.section_id) AS n FROM scheduling_solver_jobs j
                                JOIN scheduling_solver_job_sections js ON js.job_id = j.id WHERE j.status = 'queued' GROUP BY j.id")[0] ?? null;
        return $out;
    },
    static fn($r): bool => str_starts_with($r[0], 'refused: BSIT-41001 is approved') && str_contains($r[1], 'is queued for 2 sections')
        && str_contains($r[2], 'has not finished yet') && $r[3] == ['status' => 'queued', 'settings_json' => '{"scope":"sections"}', 'n' => 2]);
$act('P11 Accept proposal: each ticked row is checked again; rows that pass are written by Auto-Assign, the rest skipped',
    static function () use ($as, $officer, $hardOf): array {
        $as('academic_officer', $officer);
        $p = schedDbAutoAssignProposal();
        try {
            schedActAcceptProposal(['job_id' => (string) ($p['job_id'] + 1), 'accept' => ['0']]);
            $stale = 'accepted';
        } catch (SchedInputError $e) {
            $stale = $e->getMessage();
        }
        $msg = schedActAcceptProposal(['job_id' => (string) $p['job_id'], 'accept' => array_map('strval', array_keys($p['rows']))])['message'];
        $rows = schedDbRows("SELECT id FROM scheduling_schedule_entries WHERE source = 'auto_assign'");
        return [$stale, $msg, count($rows), array_sum(array_map(static fn(array $r): int => $hardOf((int) $r['id']), $rows)),
                count(array_filter($p['rows'], static fn(array $r): bool => $r[5] !== 'locked'))];
    },
    static fn($r): bool => str_starts_with($r[0], 'This proposal is no longer the latest one')
        && preg_match('/^(\d+) proposal rows? written(; (\d+) skipped)?/', $r[1], $m) === 1
        && (int) $m[1] === $r[2] && $r[2] + (int) ($m[3] ?? 0) === $r[4] && $r[2] > 0 && $r[3] === 0);
$act('P11 Accept proposal: a row whose time and room were taken after the solver ran is skipped, not written',
    static function () use ($as, $officer): array {
        $as('academic_officer', $officer);
        $p = schedDbAutoAssignProposal();
        $n = array_key_first(array_filter($p['rows'], static fn(array $r): bool => $r[5] !== 'locked'));
        [$code, , , $room, $block] = $p['rows'][$n];
        $data = schedCheckDataDb();
        $other = array_values(array_filter($data['rows'], static fn(array $r): bool => $r['section'] !== $code && $r['block'] !== ''))[0];
        $ids = schedDbRows('SELECT ss.id, ss.section_id FROM scheduling_schedule_entries e JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
                             WHERE e.id = ?', [$other['id']])[0];
        schedWriteRow($data, (int) $ids['id'], (int) $ids['section_id'], $other['id'],
            ['teacher_id' => $other['teacher_id'], 'room' => $room, 'block' => $block] + $other);
        $msg = schedActAcceptProposal(['job_id' => (string) $p['job_id'], 'accept' => [(string) $n]])['message'];
        return [$msg, $room, $other['section'], $p['rows'][$n][0] . ' ' . $p['rows'][$n][1]];
    },
    static fn($r): bool => str_starts_with($r[0], '0 proposal rows written; 1 skipped because the check now fails: ' . $r[3] . ' (')
        && preg_match('/(' . preg_quote($r[1], '/') . ' is used by|already teaches) ' . preg_quote($r[2], '/') . ' /', $r[0]) === 1);
$freeSection = array_key_first(array_filter(schedSectionRows(), static fn(array $s, string $code): bool =>
    $s['status'] === 'draft' && schedSection($code)['stats']['filled'] === 0, ARRAY_FILTER_USE_BOTH));
$freeSubject = schedSection($freeSection)['subjects'][0]['code'];
$qualified = array_values(array_filter(schedTeachers(), static fn(array $t): bool => in_array($freeSubject, $t['subjects'], true)));
$unqualified = array_values(array_filter(schedTeachers(), static fn(array $t): bool => !in_array($freeSubject, $t['subjects'], true)))[0];
$act('P12 Assign: a teacher not qualified for the subject is refused',
    static function () use ($as, $officer, $freeSection, $freeSubject, $unqualified) {
        $as('academic_officer', $officer);
        return schedActAssignTeacher(['section' => $freeSection, 'subject' => $freeSubject, 'teacher_id' => (string) $unqualified['id']]);
    },
    $refused($unqualified['name'] . ' is not qualified for ' . $freeSubject));
$act('P12 Assign: a teacher with no units to spare is refused with the load, whatever the time',
    static function () use ($as, $officer, $freeSection, $freeSubject, $qualified) {
        $as('academic_officer', $officer);
        $load = schedCheckDataDb()['teachers'][$qualified[0]['id']]['load_units'];
        schedDbExec('UPDATE scheduling_faculty SET max_units_override = ? WHERE id = ?', [$load, $qualified[0]['id']]);
        return schedActAssignTeacher(['section' => $freeSection, 'subject' => $freeSubject, 'teacher_id' => (string) $qualified[0]['id']]);
    },
    $refused($qualified[0]['name'] . ' cannot take ' . $freeSection . ' ' . $freeSubject . ': '));
$act('P12 Assign: the row gets the teacher and a free time and room picked with the live check',
    static function () use ($as, $officer, $freeSection, $freeSubject, $qualified, $hardOf, $status, $count): array {
        $as('academic_officer', $officer);
        $msg = schedActAssignTeacher(['section' => $freeSection, 'subject' => $freeSubject, 'teacher_id' => (string) $qualified[0]['id']])['message'];
        $row = schedDbRows("SELECT e.id, e.faculty_id FROM scheduling_schedule_entries e JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
                              JOIN scheduling_sections sec ON sec.id = ss.section_id JOIN scheduling_subjects s ON s.id = ss.subject_id
                             WHERE e.schedule_id = ? AND sec.code = ? AND s.code = ?", [schedDbScheduleId(), $freeSection, $freeSubject])[0];
        return [$msg, (int) $row['faculty_id'], $count('SELECT COUNT(*) AS n FROM scheduling_schedule_entry_meetings WHERE entry_id = ?', [$row['id']]) > 0,
                $hardOf((int) $row['id']), $status($freeSection)];
    },
    static fn($r): bool => str_contains($r[0], 'is assigned to ' . $qualified[0]['name']) && $r[1] === $qualified[0]['id'] && $r[2] && $r[3] === 0 && $r[4] === 'in_progress');
$act('P12 Auto-Assign (teachers only): queues a job for the sections with unassigned rows of the department',
    static function () use ($as, $officer): array {
        $as('academic_officer', $officer);
        $msg = schedActAutoAssignTeachers(['dept' => 'College of Computer Studies'])['message'];
        return [$msg, schedDbRows("SELECT settings_json FROM scheduling_solver_jobs WHERE status = 'queued'")[0]['settings_json'] ?? null];
    },
    static fn($r): bool => str_contains($r[0], '(teachers only) is queued') && $r[1] === '{"scope":"teachers","department":"College of Computer Studies"}');
$softOpen = array_values(array_filter(schedConflicts(), static fn(array $c): bool => $c['severity'] === 'soft' && $c['status'] === 'open'))[0];
$act('P15 Accept warning: a reason is needed; a hard conflict cannot be accepted; then the warning is accepted',
    static function () use ($as, $officer, $softOpen, $clash): array {
        $as('academic_officer', $officer);
        $out = [];
        foreach ([['conflict_id' => (string) $softOpen['id'], 'reason' => ''], ['conflict_id' => (string) $clash['id'], 'reason' => 'Fine.'],
                  ['conflict_id' => (string) $softOpen['id'], 'reason' => 'The teacher agreed to it.']] as $in) {
            try {
                $out[] = schedActAcceptWarning($in);
            } catch (SchedInputError $e) {
                $out[] = 'refused: ' . $e->getMessage();
            }
        }
        $out[] = schedDbRows('SELECT status, resolution_note FROM scheduling_conflicts WHERE id = ?', [$softOpen['id']])[0];
        return $out;
    },
    static fn($r): bool => str_starts_with($r[0], 'refused: Say why') && str_starts_with($r[1], 'refused: Only soft warnings')
        && $r[3] === ['status' => 'accepted', 'resolution_note' => 'The teacher agreed to it.']);
$roomClash = array_values(array_filter(schedConflictRows(), static fn(array $c): bool => $c['type'] === 'room_overlap'))[0];
$act('P15 Apply fix: a suggested fix is applied, clears the conflict and tells the encoder; a made-up fix is refused',
    static function () use ($as, $officer, $roomClash, $hardOf, $count): array {
        $as('academic_officer', $officer);
        $fixes = schedConflictFixes(schedCheckDataDb(), $roomClash);
        try {
            schedActApplyFix(['conflict_id' => (string) $roomClash['id'], 'fix' => $roomClash['entry_id'] . '|room|NOPE']);
            $fake = 'applied';
        } catch (SchedInputError $e) {
            $fake = $e->getMessage();
        }
        $msg = schedActApplyFix(['conflict_id' => (string) $roomClash['id'], 'fix' => $fixes[0]['key']])['message'];
        return [$fake, $msg, count($fixes), schedDbRows('SELECT status FROM scheduling_conflicts WHERE id = ?', [$roomClash['id']])[0]['status'],
                $hardOf($fixes[0]['entry_id']), $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'system' AND title LIKE '% was changed'")];
    },
    static fn($r): bool => str_starts_with($r[0], 'That fix no longer passes') && str_starts_with($r[1], 'Fix applied:') && $r[2] > 0
        && $r[3] === 'resolved' && $r[4] === 0 && $r[5] >= 1);
// Every suggested fix of every open hard conflict passes the live check (warnings: only over the unit limit).
$fixData = schedCheckDataDb();
$badFix = '';
$fixCount = 0;
foreach (schedDbConflictRows() as $c) {
    if ($c['status'] !== 'open' || schedDbConflictTypes()[$c['type']][1] !== 'hard') { continue; }
    foreach (schedConflictFixes($fixData, $c) as $f) {
        $fixCount++;
        $row = $fixData['rows'][$f['entry_id']];
        $cand = ['section' => $row['section'], 'subject' => $row['subject'], 'units' => $row['units'], 'students' => $row['students'],
                 'teacher_id' => $f['change'] === 'teacher' ? (int) $f['to'] : $row['teacher_id'],
                 'room' => $f['change'] === 'room' ? $f['to'] : $row['room'], 'block' => $f['change'] === 'block' ? $f['to'] : $row['block']];
        $lines = schedCheckCandidate($fixData, $cand, $row['id'], $row['teacher_id']);
        $bad = array_column(array_filter($lines, static fn(array $l): bool => $l[1] === 'hard' || $l[1] === 'soft'), 0);
        if (($f['result'] === 'ok' && $bad !== []) || ($f['result'] === 'warn' && $bad !== ['Teacher load'])) {
            $badFix = "conflict #{$c['id']}: {$f['key']} ({$f['result']}) has " . implode(', ', $bad);
        }
    }
}
$say($badFix === '' && $fixCount > 0, "Suggested fixes pass the live check ($fixCount fixes)", $fixCount > 0 ? $badFix : 'no fixes found');
$act('Saving needs a draft version: rows of a published version are refused',
    static function () use ($as, $officer, $clashRow) {
        $as('academic_officer', $officer);
        schedDbExec("UPDATE scheduling_schedules SET status = 'published', published_at = NOW() WHERE id = ?", [schedDbScheduleId()]);
        return schedActSaveRow(['section' => $clashRow['section'], 'subject' => $clashRow['subject'], 'teacher_id' => '1', 'block' => 'MWF-A', 'room' => 'CL-201']);
    },
    $refused('The schedule is published'));
$_SESSION = [];

// ---------------------------------------------------------------- step 3, slice 3: P18, P19
// (includes/actions-review.php; P20 Submitted Drafts has no form)

// The special class check reads the same from the database as from the sample, for every
// request and every teacher, time block, room and date tried. Stated adjustments: the loads
// of the slice 2 comparison (each teacher's availability stays their own submitted hours: the
// check reads the duties on their own), and the section
// named only by a special class (outside the sample's slice) exists in the database.
$dbCtx = schedSpecialCheckContextDb();
$adjCtx = schedSpecialCheckContext();
$adjCtx['teachers'] = $checkSample['teachers'];
foreach ($adjCtx['teachers'] as $tid => &$t) {
    $t['availability'] = schedTeacherRows()[$tid]['availability'] ?? [];
}
unset($t);
$adjCtx['sections'] = $dbCtx['sections'];
$specialDiff = '';
$specialCases = 0;
foreach ($adjCtx['specials'] as $sc) {
    $specialCases++;
    if (schedSpecialClassCheck($sc, $sc['id'], $adjCtx) != schedSpecialClassCheck($sc, $sc['id'], $dbCtx)) {
        $specialDiff = "request {$sc['id']} as saved";
    }
    foreach (array_keys($adjCtx['teachers']) as $tid) {
        foreach (array_keys($adjCtx['blocks']) as $b) {
            foreach (array_keys($adjCtx['rooms']) as $room) {
                foreach (array_unique([null, $sc['date'], '2026-08-27'], SORT_REGULAR) as $date) {
                    $req = ['teacher_id' => $tid, 'block' => $b, 'room' => $room, 'date' => $date] + $sc;
                    $specialCases++;
                    $a = schedSpecialClassCheck($req, $sc['id'], $adjCtx);
                    $d = schedSpecialClassCheck($req, $sc['id'], $dbCtx);
                    if ($a != $d && $specialDiff === '') {
                        $specialDiff = "request {$sc['id']} with teacher $tid, $b, $room, " . ($date ?? 'weekly') . ': sample '
                            . json_encode(array_column($a['lines'], 'text')) . ' vs database ' . json_encode(array_column($d['lines'], 'text'));
                    }
                }
            }
        }
    }
}
$say($specialDiff === '', "schedSpecialCheckContextDb() gives the special class check the same data as the sample ($specialCases cases)", $specialDiff);

$special = schedSpecialClasses();
$clean = array_key_first(array_filter($special, static fn(array $r): bool => $r['status'] === 'submitted'));
$cleanTitle = $special[$clean]['title'] . ' · ' . $special[$clean]['group'];
$returnSpecial = array_keys(array_filter($special, static fn(array $r): bool => $r['status'] === 'submitted'))[1];
$draftSpecial = array_key_first(array_filter($special, static fn(array $r): bool => $r['status'] === 'draft'));
$waitingClean = array_values(array_filter(schedReviewItems(), static fn(array $i): bool => $i['kind'] === 'section' && $i['status'] === 'submitted' && $i['hard'] === 0));
$notice = static fn(string $name, string $category): ?array => schedDbRows(
    'SELECT title, email_status FROM scheduling_notifications WHERE recipient_user_id = ? AND category = ? ORDER BY id DESC LIMIT 1',
    [$userId[$name], $category])[0] ?? null;

$act('P18 Approve: a submitted section with no hard conflict is approved (the P11 handler)',
    static function () use ($as, $officer, $waitingClean, $status): array {
        $as('academic_officer', $officer);
        return [schedActQueueApprove(['item' => $waitingClean[0]['key']])['message'], $status($waitingClean[0]['code'])];
    },
    static fn($r): bool => $r === [$waitingClean[0]['code'] . ' is approved.', 'approved']);
$act('P18 Approve: a clean special class request is approved and its encoder notified',
    static function () use ($as, $officer, $clean, $special, $notice): array {
        $as('academic_officer', $officer);
        $msg = schedActQueueApprove(['item' => 'sc-' . $clean])['message'];
        $row = schedDbRows('SELECT status, decided_by, decided_at IS NOT NULL AS decided FROM scheduling_special_classes WHERE id = ?', [$clean])[0];
        return [$msg, $row['status'], (int) $row['decided_by'], (int) $row['decided'], $notice($special[$clean]['encoder'], 'approval')];
    },
    static fn($r): bool => $r[0] === $cleanTitle . ' is approved.' && $r[1] === 'approved' && $r[2] === $userId[$officer] && $r[3] === 1
        && $r[4] === ['title' => $cleanTitle . ' was approved', 'email_status' => 'not_required']);
$unqualified = array_values(array_filter(schedTeachers(), static fn(array $t): bool => !in_array($special[$clean]['subject'], $t['subjects'], true)))[0];
$act('P18 Approve: a request that fails the special class check (teacher not qualified) is refused',
    static function () use ($as, $officer, $clean, $unqualified) {
        $as('academic_officer', $officer);
        schedDbExec('UPDATE scheduling_special_classes SET faculty_id = ? WHERE id = ?', [$unqualified['id'], $clean]);
        return schedActQueueApprove(['item' => 'sc-' . $clean]);
    },
    $refused($cleanTitle . ' cannot be approved: '));
$act('P18 Approve: a request that is still a draft is refused',
    static function () use ($as, $officer, $draftSpecial) {
        $as('academic_officer', $officer);
        return schedActQueueApprove(['item' => 'sc-' . $draftSpecial]);
    },
    $refused($special[$draftSpecial]['title'] . ' · ' . $special[$draftSpecial]['group'] . ' is a draft, not waiting for a decision'));
$act('P18 Return (special class): the main reason is needed; then the request is returned with the comment, by email too',
    static function () use ($as, $officer, $returnSpecial, $special, $notice): array {
        $as('academic_officer', $officer);
        $out = [];
        foreach ([['item' => 'sc-' . $returnSpecial, 'comment' => 'Use the Saturday lab block instead.'],
                  ['item' => 'sc-' . $returnSpecial, 'return_reason' => 'lab_split', 'comment' => 'Use the Saturday lab block instead.', 'email' => '1']] as $in) {
            try {
                $out[] = schedActQueueReturn($in)['message'];
            } catch (SchedInputError $e) {
                $out[] = 'refused: ' . $e->getMessage();
            }
        }
        $out[] = schedDbRows('SELECT status, return_reason, review_comment FROM scheduling_special_classes WHERE id = ?', [$returnSpecial])[0];
        $out[] = $notice($special[$returnSpecial]['encoder'], 'return')['email_status'] ?? null;
        return $out;
    },
    static fn($r): bool => $r[0] === 'refused: Choose the main reason for returning.' && str_ends_with($r[1], ' is returned to Staff with your comment.')
        && $r[2] === ['status' => 'returned', 'return_reason' => 'lab_split', 'review_comment' => 'Use the Saturday lab block instead.'] && $r[3] === 'pending');
$act('P18 Return (section): returned with a review row; without the email tick the notice is in-app only',
    static function () use ($as, $officer, $waitingClean, $status, $notice): array {
        $as('academic_officer', $officer);
        $code = $waitingClean[1]['code'];
        $msg = schedActQueueReturn(['item' => 'sec-' . $code, 'return_reason' => 'gap', 'comment' => 'Close the long gap on Tuesday.'])['message'];
        return [$msg, $status($code), schedDbRows('SELECT decision, return_reason FROM scheduling_section_reviews ORDER BY id DESC LIMIT 1')[0],
                $notice($waitingClean[1]['encoder'], 'return')['email_status'] ?? null];
    },
    static fn($r): bool => $r === [$waitingClean[1]['code'] . ' is returned to Staff with your comment.', 'returned',
                                   ['decision' => 'returned', 'return_reason' => 'gap'], 'not_required']);
$act('P18 Approve selected: items that pass are approved, the others are skipped and named (savepoint each)',
    static function () use ($as, $officer, $waitingClean, $clean, $draftSpecial, $status): array {
        $as('academic_officer', $officer);
        $msg = schedActQueueApproveSelected(['items' => ['sec-' . $waitingClean[0]['code'], 'sc-' . $draftSpecial, 'sc-' . $clean, 'nonsense']])['message'];
        return [$msg, $status($waitingClean[0]['code']), schedDbRows('SELECT status FROM scheduling_special_classes WHERE id = ?', [$clean])[0]['status'],
                schedDbRows('SELECT status FROM scheduling_special_classes WHERE id = ?', [$draftSpecial])[0]['status']];
    },
    static fn($r): bool => str_starts_with($r[0], '2 approved: ' . $waitingClean[0]['code'] . ', ' . $cleanTitle . '. Not approved: ')
        && str_contains($r[0], 'is a draft, not waiting') && str_contains($r[0], 'Pick an item of the queue') && array_slice($r, 1) === ['approved', 'approved', 'draft']);
$act('P18 Approve selected: when nothing passes, nothing is saved',
    static function () use ($as, $officer, $draftSpecial) {
        $as('academic_officer', $officer);
        return schedActQueueApproveSelected(['items' => ['sc-' . $draftSpecial]]);
    },
    $refused('Nothing approved: '));
$act('P19 Publish: the typed word must be PUBLISH',
    static function () use ($as, $officer) {
        $as('academic_officer', $officer);
        return schedActPublish(['confirm' => 'publish']);
    },
    $refused('Type PUBLISH to confirm.'));
$act('P19 Publish: refused while checks fail (the database counts its own rows: the unit limit passes)',
    static function () use ($as, $officer) {
        $as('academic_officer', $officer);
        return schedActPublish(['confirm' => 'PUBLISH']);
    },
    $refused('Not published: All sections approved, No hard conflicts do not pass yet.'));
$hardEntries = array_values(array_unique(array_column(array_filter(schedConflicts(),
    static fn(array $c): bool => $c['severity'] === 'hard' && $c['status'] === 'open' && $c['type'] !== 'load_limit'), 'entry_id')));
$act('P19 Publish: when every check passes the version is published, jobs stopped, people notified and the event written',
    static function () use ($as, $officer, $hardEntries, $count): array {
        $as('academic_officer', $officer);
        $id = schedDbScheduleId();
        $in = implode(', ', array_map('intval', $hardEntries));
        schedDbExec("DELETE sub FROM scheduling_substitutions sub JOIN scheduling_schedule_entry_meetings m ON m.id = sub.meeting_id WHERE m.entry_id IN ($in)");
        schedDbExec("DELETE FROM scheduling_schedule_entries WHERE id IN ($in)");
        schedDbExec("INSERT INTO scheduling_section_submissions (schedule_id, section_id, status)
                     SELECT ?, id, 'approved' FROM scheduling_sections WHERE term_id = ?
                     ON DUPLICATE KEY UPDATE status = 'approved'", [$id, schedDbTermId()]);
        $job = schedDbInsert('scheduling_solver_jobs', ['job_type' => 'auto_assign', 'schedule_id' => $id, 'status' => 'queued', 'input_revision' => 0,
                                                       'requested_by' => schedUserId(), 'created_at' => schedStamp()]);
        $msg = schedActPublish(['confirm' => 'PUBLISH'])['message'];
        $v = schedDbRows('SELECT status, published_by, published_at IS NOT NULL AS stamped FROM scheduling_schedules WHERE id = ?', [$id])[0];
        $event = schedDbRows("SELECT aggregate_id, payload FROM sys_integration_events WHERE event_type = 'schedule.published' ORDER BY id DESC LIMIT 1")[0] ?? null;
        $again = [];
        foreach ([static fn() => schedActPublish(['confirm' => 'PUBLISH']),
                  static fn() => schedActRunCheck([])] as $try) {
            try {
                $again[] = $try();
            } catch (SchedInputError $e) {
                $again[] = $e->getMessage();
            }
        }
        return [$msg, $v['status'], (int) $v['published_by'], (int) $v['stamped'],
                schedDbRows('SELECT status, failure_reason FROM scheduling_solver_jobs WHERE id = ?', [$job])[0],
                (int) ($event['aggregate_id'] ?? 0), json_decode((string) ($event['payload'] ?? ''), true)['version'] ?? null,
                $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'publish' AND email_status = 'pending'"),
                $again, $id];
    },
    static fn($r): bool => preg_match('/^AY .+ is published as version 2\. (\d+) people were notified\.$/', $r[0], $m) === 1
        && (int) $m[1] === $r[7] && $r[7] > 0 && $r[1] === 'published' && $r[2] === $userId[$officer] && $r[3] === 1
        && $r[4] === ['status' => 'failed', 'failure_reason' => 'The schedule was published before the job finished.']
        && $r[5] === $r[9] && $r[6] === 2 && $r[8] === ['The schedule is published, so it cannot be changed here.', 'The schedule is published, so it cannot be changed here.']);
$_SESSION = [];

// ---------------------------------------------------------------- step 3, slice 4: P23, P25 (Group 4)
/** Signs in as a teacher; a teacher without a login gets one (inside the rolled-back test). */
$asTeacher = static function (int $tid) use ($teacherUser): int {
    $uid = $teacherUser[$tid] ?? null;
    if ($uid === null) {
        $uid = schedDbInsert('users', ['username' => 'grp4-' . $tid, 'email' => 'grp4-' . $tid . '@example.test', 'password_hash' => '!',
                                       'full_name' => schedTeacherRows()[$tid]['name'], 'role_key' => 'faculty']);
        schedDbExec('UPDATE scheduling_faculty SET user_id = ? WHERE id = ?', [$uid, $tid]);
    }
    $_SESSION = ['user_id' => $uid, 'user_role_key' => 'faculty', 'user_name' => schedTeacherRows()[$tid]['name']];
    return $uid;
};
/** Availability as the grid cells the page posts: [[day, "HH:MM", kind], …]; cells on a duty are locked on the page, so not posted. */
$cellsOf = static function (array $availability, array $duties = []): array {
    $onDuty = static function (int $day, int $m) use ($duties): bool {
        foreach ($duties as [$days, $start, $end]) {
            if (in_array($day, $days, true) && schedMinutes($start) <= $m && $m < schedMinutes($end)) {
                return true;
            }
        }
        return false;
    };
    $cells = [];
    foreach ($availability as [$days, $start, $end, $kind]) {
        foreach ($days as $day) {
            for ($m = schedMinutes($start); $m < schedMinutes($end); $m += SCHED_AVAIL_GRID[2]) {
                if (!$onDuty($day, $m)) {
                    $cells[$day . '|' . schedHm($m)] = [$day, schedHm($m), $kind];
                }
            }
        }
    }
    ksort($cells);
    return array_values($cells);
};
$availIn = static function (int $tid, array $over = []) use ($cellsOf): array {
    $form = schedAvailabilitySubmissionRows()[$tid] ?? ['preferred_subjects' => [], 'load_preference' => 'full', 'note' => ''];
    return array_replace(['availability' => json_encode($cellsOf(schedTeacherRows()[$tid]['availability'], schedFacultyDutyRows()[$tid] ?? [])),
                          'preferred_subjects' => json_encode($form['preferred_subjects']),
                          'load_preference' => $form['load_preference'], 'note' => $form['note']], $over);
};
/** Every cell of the grid painted $kind (the teacher's duty cells left out, as the page does). */
$fullGrid = static function (string $kind, int $tid) use ($cellsOf): array {
    $grid = schedAvailGrid(schedTimeBlocks(), []);
    return $cellsOf([[[1, 2, 3, 4, 5, 6], schedHm($grid[0]), schedHm($grid[1]), $kind]], schedFacultyDutyRows()[$tid] ?? []);
};
$say(schedAvailGrid(schedTimeBlocks(), [])[1] >= max(array_map(static fn(array $b): int => schedMinutes($b['end_time']), schedTimeBlocks()))
     && schedAvailGrid([], [[[2], '16:00', '18:00', 'prefer_not']]) === [7 * 60, 18 * 60, 30],
     'schedAvailGrid() covers every time block (evening blocks too) and the teacher\'s own hours');

foreach ([1, 7] as $tid) {
    $act("P23 Submit Availability: teacher $tid's own hours, subjects, load and note saved again come back the same",
        static function () use ($tid, $asTeacher, $availIn) {
            $asTeacher($tid);
            return schedActSaveAvailability($availIn($tid));
        },
        static fn($r): bool => is_array($r) && str_starts_with($r['message'], 'Your availability for ' . schedTermLabel(schedCurrentTerm()) . ' is saved: ')
            && $cellsOf(schedDbTeacherRows()[$tid]['availability']) === $cellsOf(schedTeacherRows()[$tid]['availability'], schedFacultyDutyRows()[$tid] ?? [])
            && array_diff_key(schedDbAvailabilitySubmissionRows()[$tid], ['submitted_at' => 1]) === array_diff_key(schedAvailabilitySubmissionRows()[$tid], ['submitted_at' => 1])
            && schedDbAvailabilitySubmissionRows()[$tid]['submitted_at'] === schedNow());
}
$act('P23 Submit Availability: an evening block can be painted, new subjects ranked, load and note saved',
    static function () use ($asTeacher, $availIn) {
        $asTeacher(1);
        return schedActSaveAvailability($availIn(1, ['availability' => json_encode([[6, '18:00', 'available'], [6, '18:30', 'available'], [6, '19:00', 'available'], [1, '07:00', 'preferred']]),
            'preferred_subjects' => json_encode(array_slice(array_keys(schedSubjects()), 0, 3)), 'load_preference' => 'light', 'note' => 'Evenings on Saturday only.']));
    },
    static fn($r): bool => is_array($r) && str_contains($r['message'], ' is saved: 2 teaching hours, 3 preferred subjects.')
        && schedDbTeacherRows()[1]['availability'] === [[[1], '07:00', '07:30', 'preferred'], [[6], '18:00', '19:30', 'available']]
        && schedDbAvailabilitySubmissionRows()[1]['preferred_subjects'] === array_slice(array_keys(schedSubjects()), 0, 3)
        && schedDbAvailabilitySubmissionRows()[1]['load_preference'] === 'light'
        && schedDbAvailabilitySubmissionRows()[1]['note'] === 'Evenings on Saturday only.');
$act('P23 Submit Availability: a draft form is submitted and its old slots replaced (teacher 9)',
    static function () use ($asTeacher) {
        $asTeacher(9);
        return schedActSaveAvailability(['availability' => json_encode([[2, '13:00', 'available'], [2, '13:30', 'available']]),
                                         'preferred_subjects' => '[]', 'load_preference' => 'regular', 'note' => '']);
    },
    static fn($r): bool => is_array($r) && str_contains($r['message'], ' is saved: 1 teaching hour, 0 preferred subjects.')
        && schedDbTeacherRows()[9]['availability'] === [[[2], '13:00', '14:00', 'available']]
        && $count("SELECT COUNT(*) AS n FROM scheduling_availability_submissions WHERE faculty_id = 9 AND status = 'submitted'") === 1
        && $count('SELECT COUNT(*) AS n FROM scheduling_availability_slots s JOIN scheduling_availability_submissions a ON a.id = s.submission_id WHERE a.faculty_id = 9') === 1);
$act('P23 Submit Availability: marking the class hours not available adds the conflicts and says so',
    static function () use ($asTeacher, $availIn, $fullGrid, $count) {
        $asTeacher(1);
        $cells = $fullGrid('unavailable', 1);
        $cells[0][2] = 'available';
        $open = static fn(): int => $count("SELECT COUNT(*) AS n FROM scheduling_conflicts c JOIN scheduling_schedule_entries e ON e.id = c.entry_id
                                            WHERE c.conflict_type_code = 'faculty_unavailable' AND c.status = 'open' AND e.faculty_id = 1");
        $before = $open();
        $msg = schedActSaveAvailability($availIn(1, ['availability' => json_encode($cells)]))['message'];
        return [$msg, $open() - $before];
    },
    static fn($r): bool => is_array($r) && preg_match('/ (\d+) of your assigned classes now clash(es)? with it; the Academic Officer sees/', $r[0], $m) === 1
        && (int) $m[1] === $r[1] && $r[1] > 0);
foreach ([
    'a cell off the grid' => [['availability' => '[[1,"07:15","preferred"]]'], 'The availability grid has a cell that is not on the grid'],
    'Sunday' => [['availability' => '[[7,"08:00","preferred"]]'], 'The availability grid has a cell that is not on the grid'],
    'an unknown kind' => [['availability' => '[[1,"08:00","maybe"]]'], 'The availability grid has a cell that is not on the grid'],
    'a grid that is not sent' => [['availability' => ''], 'The availability grid was not sent'],
    'no teaching hours' => [['availability' => '[[1,"08:00","prefer_not"],[1,"08:30","unavailable"]]'], 'Paint the hours you can teach'],
    'an unknown subject' => [['preferred_subjects' => '["XX999"]'], 'XX999 is not an active subject.'],
    'a subject list that is not a list of codes' => [['preferred_subjects' => '[1]'], 'The preferred subjects were not sent'],
    'an unknown load' => [['load_preference' => 'huge'], 'Choose a load preference.'],
    'a note over 255 characters' => [['note' => str_repeat('a', 256)], 'The note can be at most 255 characters.'],
] as $what => [$over, $start]) {
    $act("P23 Submit Availability: $what is refused",
        static function () use ($asTeacher, $availIn, $over) {
            $asTeacher(1);
            return schedActSaveAvailability($availIn(1, $over));
        },
        $refused($start));
}
// Notices between roles (10 Dec 2026): who is told when something is submitted or changed.
$toldRole = static fn(string $role, string $title): int => $count(
    'SELECT COUNT(*) AS n FROM scheduling_notifications n JOIN users u ON u.id = n.recipient_user_id WHERE u.role_key = ? AND n.title = ?', [$role, $title]);
$roleCount = static fn(string $role): int => $count("SELECT COUNT(*) AS n FROM users WHERE status = 'active' AND role_key = ?", [$role]);
$act('Notices: P23 Submit Availability tells every Academic Officer, with a link to the teacher (first time: "submitted", again: "updated")',
    static function () use ($asTeacher, $availIn, $toldRole, $roleCount): array {
        $asTeacher(9);
        schedActSaveAvailability(['availability' => json_encode([[2, '13:00', 'available'], [2, '13:30', 'available']]),
                                  'preferred_subjects' => '[]', 'load_preference' => 'regular', 'note' => '']);
        $first = $toldRole('academic_officer', schedTeacherRows()[9]['name'] . ' submitted their availability');
        $asTeacher(1);
        schedActSaveAvailability($availIn(1));
        $name = schedTeacherRows()[1]['name'];
        $link = schedDbRow('SELECT link_url, message FROM scheduling_notifications WHERE title = ? ORDER BY id DESC LIMIT 1', [$name . ' updated their availability']);
        return [$first, $toldRole('academic_officer', $name . ' updated their availability'), $roleCount('academic_officer'), $link];
    },
    static fn($r): bool => $r[2] > 0 && $r[0] === $r[2] && $r[1] === $r[2]
        && str_ends_with((string) $r[3]['link_url'], 'pages/teacher-schedule-mapping.php?teacher=1') && str_contains((string) $r[3]['message'], ' preferred subject'));
$act('Notices: P09 closing a room in use tells the Academic Officers and the Staff of each flagged section; opening it again tells the officers',
    static function () use ($roomIn, $flagRoom, $toldRole, $roleCount, $count): array {
        $_SESSION = [];
        schedActSaveRoom($roomIn($flagRoom, ['status' => 'under_repair', 'unavailable_until' => '2026-09-15']));
        $title = 'Room ' . $flagRoom['code'] . ' is closed';
        $staffWant = $count(
            "SELECT COUNT(DISTINCT sec.assigned_staff_id) AS n FROM scheduling_conflicts c
               JOIN scheduling_schedule_entries e ON e.id = c.entry_id
               JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
               JOIN scheduling_sections sec ON sec.id = ss.section_id
              WHERE c.room_id = ? AND c.conflict_type_code = 'room_unavailable' AND c.status = 'open' AND sec.assigned_staff_id IS NOT NULL",
            [$flagRoom['id']]);
        $staffTold = $count('SELECT COUNT(DISTINCT n.recipient_user_id) AS n FROM scheduling_notifications n JOIN users u ON u.id = n.recipient_user_id
                              WHERE u.role_key = \'staff\' AND n.title = ?', [$title]);
        schedActSaveRoom($roomIn($flagRoom, ['status' => 'available']));
        return [$toldRole('academic_officer', $title), $staffTold, $staffWant, $toldRole('academic_officer', 'Room ' . $flagRoom['code'] . ' is open again'), $roleCount('academic_officer')];
    },
    static fn($r): bool => $r[4] > 0 && $r[0] === $r[4] && $r[2] > 0 && $r[1] === $r[2] && $r[3] === $r[4]);
$act('Notices: P03 Save changes tells only the role whose deadline moved, and the officers, Staff and Faculty when the class dates move',
    static function () use ($termIn, $toldRole, $roleCount, $current): array {
        $_SESSION = [];
        $label = schedTermLabel($current);
        $deadlines = ['publishing' => '2026-08-09'] + $termIn()['deadlines'];
        schedActSaveTerm($termIn(['deadlines' => $deadlines]));
        $out = [$toldRole('academic_officer', 'Deadline changed: ' . $label), $toldRole('staff', 'Deadline changed: ' . $label),
                $toldRole('faculty', 'Deadline changed: ' . $label), $toldRole('sms_admin', 'Deadline changed: ' . $label)];
        schedDbForget();
        schedActSaveTerm($termIn(['deadlines' => $deadlines, 'classes_end' => date('Y-m-d', strtotime($current['classes_end'] . ' +7 days'))]));
        foreach (['academic_officer', 'staff', 'faculty', 'sms_admin'] as $role) {
            $out[] = [$toldRole($role, 'Class dates changed: ' . $label), $roleCount($role)];
        }
        $out[] = $toldRole('academic_officer', 'Deadline changed: ' . $label);   // unchanged deadlines: no second notice
        return $out;
    },
    static fn($r): bool => $r[4][1] > 0 && $r[0] === $r[4][1] && $r[1] === 0 && $r[2] === 0 && $r[3] === 0
        && $r[4][0] === $r[4][1] && $r[5][0] === $r[5][1] && $r[6][0] === $r[6][1] && $r[7][0] === 0 && $r[8] === $r[0]);
$act('Notices: P03 Close term tells every role of the module',
    static function () use ($current, $toldRole, $roleCount): array {
        $_SESSION = [];
        schedActCloseTerm(['term_id' => (string) $current['id']]);
        $out = [];
        foreach (['superadmin', 'sms_admin', 'academic_officer', 'staff', 'faculty', 'registrar'] as $role) {
            $out[$role] = [$toldRole($role, schedTermLabel($current) . ' is closed'), $roleCount($role)];
        }
        return $out;
    },
    static fn($r): bool => $r['faculty'][1] > 0 && array_filter($r, static fn(array $x): bool => $x[0] !== $x[1]) === []);
$act('Notices: P15 Accept warning tells the Staff member who encodes the section',
    static function () use ($as, $officer, $softOpen, $count): array {
        $as('academic_officer', $officer);
        $c = schedDbRow('SELECT entry_id FROM scheduling_conflicts WHERE id = ?', [$softOpen['id']]);
        schedActAcceptWarning(['conflict_id' => (string) $softOpen['id'], 'reason' => 'The teacher agreed to it.']);
        $sec = schedDbRow('SELECT sec.code, sec.assigned_staff_id, s.code AS subject FROM scheduling_schedule_entries e
                             JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
                             JOIN scheduling_sections sec ON sec.id = ss.section_id JOIN scheduling_subjects s ON s.id = ss.subject_id WHERE e.id = ?', [$c['entry_id']]);
        return [$sec['assigned_staff_id'], $count('SELECT COUNT(*) AS n FROM scheduling_notifications WHERE recipient_user_id = ? AND title = ?',
            [(int) $sec['assigned_staff_id'], $sec['code'] . ' ' . $sec['subject'] . ': warning accepted'])];
    },
    static fn($r): bool => $r[0] !== null && $r[1] === 1);
$act('Notices: P19 Publish also tells every Admin and Registrar',
    static function () use ($as, $officer, $hardEntries, $toldRole, $roleCount): array {
        $as('academic_officer', $officer);
        $id = schedDbScheduleId();
        $in = implode(', ', array_map('intval', $hardEntries));
        schedDbExec("DELETE sub FROM scheduling_substitutions sub JOIN scheduling_schedule_entry_meetings m ON m.id = sub.meeting_id WHERE m.entry_id IN ($in)");
        schedDbExec("DELETE FROM scheduling_schedule_entries WHERE id IN ($in)");
        schedDbExec("INSERT INTO scheduling_section_submissions (schedule_id, section_id, status)
                     SELECT ?, id, 'approved' FROM scheduling_sections WHERE term_id = ?
                     ON DUPLICATE KEY UPDATE status = 'approved'", [$id, schedDbTermId()]);
        schedActPublish(['confirm' => 'PUBLISH']);
        $title = schedTermLabel(schedDbCurrentTerm()) . ' schedule is published';
        return [[$toldRole('sms_admin', $title), $roleCount('sms_admin')], [$toldRole('registrar', $title), $roleCount('registrar')],
                [$toldRole('superadmin', $title), $roleCount('superadmin')]];
    },
    static fn($r): bool => $r[0][0] === $r[0][1] && $r[1][0] === $r[1][1] && $r[2][1] > 0 && $r[2][0] === $r[2][1]);
$_SESSION = [];
$act('P23 Submit Availability: refused after the deadline',
    static function () use ($asTeacher, $availIn) {
        $asTeacher(1);
        schedDbExec("UPDATE scheduling_term_deadlines SET due_date = ? WHERE term_id = ? AND deadline_type = 'faculty_availability'",
                    [date('Y-m-d', strtotime(schedToday() . ' -1 day')), schedDbTermId()]);
        return schedActSaveAvailability($availIn(1));
    },
    $refused('Availability was due ' . date('D, j M', strtotime(schedToday() . ' -1 day')) . ', so it is read-only now.'));
$act('P23 Submit Availability: refused for an account with no faculty record',
    static function () use ($userId, $ana, $availIn) {
        $_SESSION = ['user_id' => $userId[$ana], 'user_role_key' => 'faculty', 'user_name' => $ana];
        return schedActSaveAvailability($availIn(1));
    },
    $refused('Your account is not linked to a faculty record yet.'));
$dutyRefusal = '';
try {
    schedAvailabilityCells('[[5,"15:30","preferred"]]', SCHED_AVAIL_GRID, [[[5], '15:00', '17:00', 'Consultation']]);
} catch (SchedInputError $e) {
    $dutyRefusal = $e->getMessage();
}
$say($dutyRefusal === 'Friday 3:30 PM is your Consultation duty from Faculty Management, so it cannot be painted.',
     'P23 Submit Availability: a cell on a Faculty Management duty is refused', $dutyRefusal);
$say(schedAvailabilitySlots([1 => [480 => 'preferred', 510 => 'preferred', 540 => 'available', 600 => 'available'], 3 => [420 => 'prefer_not']], 30)
     === [[1, 480, 540, 'preferred'], [1, 540, 570, 'available'], [1, 600, 630, 'available'], [3, 420, 450, 'prefer_not']],
     'schedAvailabilitySlots() joins cells that follow each other with the same kind');

$activeLinks = static fn(int $uid): int => $count("SELECT COUNT(*) AS n FROM scheduling_calendar_tokens WHERE user_id = ? AND scope = 'faculty' AND revoked_at IS NULL", [$uid]);
$act('P25 Make my link: refused when the teacher already has one',
    static function () use ($asTeacher) {
        $asTeacher(1);
        return schedActMakeFeedLink([]);
    },
    $refused('You already have a private link.'));
$act('P25 Make my link: stores only the hash and the last 4 characters; the session keeps the link to show once',
    static function () use ($asTeacher, $activeLinks) {
        $uid = $asTeacher(2);
        return [schedActMakeFeedLink([])['message'], (string) ($_SESSION['sched_new_feed_token'] ?? ''), $activeLinks($uid),
                schedDbRows("SELECT token_hash, token_hint, include_substitute + include_proctor + include_room_section AS flags
                               FROM scheduling_calendar_tokens WHERE user_id = ? AND revoked_at IS NULL", [$uid])[0] ?? null];
    },
    static fn($r): bool => $r[0] === 'Your private link is made. Copy it now: it is shown only this once.'
        && preg_match('/^[0-9a-f]{48}$/', $r[1]) === 1 && $r[2] === 1
        && $r[3] === ['token_hash' => hash('sha256', $r[1]), 'token_hint' => substr($r[1], -4), 'flags' => 3]
        && schedDbCalendarFeed(2)['token_hint'] === substr($r[1], -4));
$act('P25 Reset link: the old link stops, the new one keeps the feed settings',
    static function () use ($asTeacher, $activeLinks, $count) {
        $uid = $asTeacher(1);
        schedDbExec("UPDATE scheduling_calendar_tokens SET include_proctor = 0 WHERE user_id = ? AND revoked_at IS NULL", [$uid]);
        $msg = schedActResetFeedLink([])['message'];
        return [$msg, (string) ($_SESSION['sched_new_feed_token'] ?? ''), $activeLinks($uid),
                $count("SELECT COUNT(*) AS n FROM scheduling_calendar_tokens WHERE token_hash = ? AND revoked_at IS NOT NULL", [hash('sha256', 'new-1')])];
    },
    static fn($r): bool => str_starts_with($r[0], 'Your link is reset and the old one stopped working.')
        && $r[2] === 1 && $r[3] === 1 && schedDbCalendarFeed(1)['token_hint'] === substr($r[1], -4)
        && schedDbCalendarFeed(1)['include'] === ['classes' => true, 'substitute' => true, 'proctor' => false, 'room_section' => true]);
$act('P25 Save feed settings: the ticked parts are saved (classes are always in)',
    static function () use ($asTeacher) {
        $asTeacher(1);
        return schedActSaveFeedSettings(['include' => ['classes', 'proctor']]);
    },
    static fn($r): bool => is_array($r) && $r['message'] === 'The feed settings are saved: Published classes, proctor duties.'
        && schedDbCalendarFeed(1)['include'] === ['classes' => true, 'substitute' => false, 'proctor' => true, 'room_section' => false]);
foreach ([
    'Save feed settings with an unknown part' => [1, static fn() => schedActSaveFeedSettings(['include' => ['everything']]), 'The feed settings were not understood.'],
    'Save feed settings without a link' => [2, static fn() => schedActSaveFeedSettings(['include' => ['proctor']]), 'Make your private link first'],
    'Reset link without a link' => [2, static fn() => schedActResetFeedLink([]), 'You don\'t have a private link yet.'],
] as $what => [$tid, $run, $start]) {
    $act("P25 $what is refused",
        static function () use ($asTeacher, $tid, $run) {
            $asTeacher($tid);
            return $run();
        },
        $refused($start));
}
$_SESSION = [];

// ---------------------------------------------------------------- step 3, slice 5: P13, P17, P10, P14 (Group 5)
// (includes/actions-special.php and includes/actions-clone-exams.php)

// P13: Save Draft, Submit (Staff), Approve and add (Academic Officer), and the refusals.
$specialIn = static fn(array $over = []): array => array_replace(['kind' => 'petition', 'subject' => 'IT311', 'group' => '', 'students' => '9',
    'teacher' => '3', 'room' => 'CL-201', 'block' => 'SAT-L2', 'meets' => 'weekly', 'date' => '',
    'reason' => '9 graduating students need IT311 this term (petition signed by the students and the Dean).'], $over);
/** A teacher, block and room where a new IT311 petition has no hard conflict (read from the database). */
$cleanSpecial = static function () use ($specialIn): array {
    $ctx = schedSpecialCheckContextDb();
    foreach ($ctx['teachers'] as $tid => $t) {
        foreach ($ctx['blocks'] as $label => $b) {
            foreach ($ctx['rooms'] as $code => $r) {
                if (!$t['active'] || !$b['is_active'] || $r['status'] !== 'available') {
                    continue;
                }
                $in = $specialIn(['teacher' => (string) $tid, 'block' => $label, 'room' => $code]);
                $v = schedSpecialInput($in, true, $ctx);
                if (!array_filter(schedSpecialClassCheck($v, null, $ctx)['lines'], static fn(array $l): bool => $l['status'] === 'hard')) {
                    return $in;
                }
            }
        }
    }
    throw new RuntimeException('No clean place for a test petition');
};
$act('P13 Save Draft (Staff): a new request needs only the subject and is saved as the Staff\'s draft',
    static function () use ($as, $ana) {
        $as('staff', $ana);
        return schedActSpecialDraft(['kind' => 'petition', 'subject' => 'GE301']);
    },
    static fn($r): bool => is_array($r) && $r['message'] === 'GE301 petition · students not counted yet is saved as a draft.'
        && schedDbRow("SELECT status, requested_by FROM scheduling_special_classes WHERE id = (SELECT MAX(id) FROM scheduling_special_classes)")
            == ['status' => 'draft', 'requested_by' => schedUserId()]);
$act('P13 Submit for Approval (Staff): Ana\'s IT311 draft, moved off its hard conflict, is submitted and the Academic Officer is notified',
    static function () use ($as, $ana, $cleanSpecial, $count) {
        $as('staff', $ana);
        $before = $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'submission' AND link_url LIKE '%item=sc-304'");
        $in = $cleanSpecial();
        $r = schedActSpecialSubmit(['request' => '304'] + $in);
        return [$r['message'], $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'submission' AND link_url LIKE '%item=sc-304'") - $before,
                schedDbRow('SELECT status, faculty_id FROM scheduling_special_classes WHERE id = 304'), (int) $in['teacher']];
    },
    static fn($r): bool => is_array($r) && $r[0] === 'IT311 petition · 9 students is submitted to the Approval Queue.' && $r[1] >= 1
        && $r[2]['status'] === 'pending' && (int) $r[2]['faculty_id'] === $r[3]);
$act('P13 Approve and add (Academic Officer): a request with no hard conflict is approved at once and the teacher is told',
    static function () use ($as, $officer, $cleanSpecial) {
        $as('academic_officer', $officer);
        $in = $cleanSpecial();
        $r = schedActSpecialSubmit($in);
        $row = schedDbRow('SELECT status, decided_by, faculty_id FROM scheduling_special_classes WHERE id = (SELECT MAX(id) FROM scheduling_special_classes)');
        return [$r['message'], $row, $in['teacher'], (int) schedDbRow('SELECT COUNT(*) AS n FROM scheduling_special_class_meetings WHERE special_class_id = (SELECT MAX(id) FROM scheduling_special_classes)')['n']];
    },
    static fn($r): bool => is_array($r) && str_ends_with($r[0], 'is approved and added. The teacher and Staff are notified.')
        && $r[1]['status'] === 'approved' && (int) $r[1]['decided_by'] === schedUserId() && (int) $r[1]['faculty_id'] === (int) $r[2] && $r[3] >= 1);
$firstRow = array_values(schedScheduleRows())[0];
foreach ([
    'Ana\'s IT311 draft as it is (the hard conflict P13 shows)' => ['staff', $ana, $specialIn(['request' => '304']), true, 'Fix the hard conflict first: Engr. Ramon Dela Cruz already teaches IT303'],
    'a hard conflict (the teacher already teaches then)' => ['staff', $ana, $specialIn(['teacher' => (string) $firstRow['teacher_id'], 'block' => $firstRow['block'], 'room' => $firstRow['room']]), true, 'Fix the hard conflict first'],
    'a make-up class without a section' => ['staff', $ana, $specialIn(['kind' => 'makeup']), true, 'A make-up class is for a section'],
    'a date that is not a day of the block' => ['staff', $ana, $specialIn(['meets' => 'once', 'date' => '2026-08-24']), true, 'Mon 24 Aug is not a day of block SAT-L2'],
    'a short reason' => ['staff', $ana, $specialIn(['reason' => 'needed']), true, 'The reason needs 10 to 500 characters.'],
    'an inactive or unknown teacher' => ['staff', $ana, $specialIn(['teacher' => '9999']), false, 'Choose a teacher.'],
    'a change to another Staff\'s request' => ['staff', $ana, $specialIn(['request' => '301']), false, 'You can change only your own requests.'],
    'a change to a submitted request' => ['staff', $ana, $specialIn(['request' => '302']), false, 'This request is submitted, so it can\'t be changed.'],
    'a change by the Academic Officer' => ['academic_officer', $officer, $specialIn(['request' => '304']), true, 'Staff change their own requests'],
] as $what => [$role, $name, $in, $full, $start]) {
    $act("P13 $what is refused",
        static function () use ($as, $role, $name, $in, $full) {
            $as($role, $name);
            return $full ? schedActSpecialSubmit($in) : schedActSpecialDraft($in);
        },
        $refused($start));
}
// The attachment: only a real PDF, JPG or PNG up to 5 MB; the name is made safe.
$tmpDir = sys_get_temp_dir();
$png = tempnam($tmpDir, 'sch');
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$txt = tempnam($tmpDir, 'sch');
file_put_contents($txt, 'not a pdf');
$upload = static function (array $file): string {
    try {
        $u = schedSpecialUpload($file);
        return $u === null ? 'none' : 'ok: ' . $u['name'];
    } catch (SchedInputError $e) {
        return 'refused: ' . $e->getMessage();
    }
};
$uploads = [
    $upload(['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE]),
    $upload(['name' => 'petition <signed>.png', 'tmp_name' => $png, 'size' => filesize($png), 'error' => UPLOAD_ERR_OK]),
    $upload(['name' => 'memo.pdf', 'tmp_name' => $txt, 'size' => filesize($txt), 'error' => UPLOAD_ERR_OK]),
    $upload(['name' => 'memo.pdf', 'tmp_name' => $png, 'size' => SCHED_ATTACHMENT_MAX_BYTES + 1, 'error' => UPLOAD_ERR_OK]),
    $upload(['name' => 'memo.pdf', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_PARTIAL]),
];
unlink($png);
unlink($txt);
$say($uploads === ['none', 'ok: petition _signed_.png', 'refused: Attach a PDF, JPG or PNG file.', 'refused: The attached file is larger than 5 MB.',
                   'refused: The attached file did not upload. Attach it again.'],
    'P13 attachment: no file is fine; a real PNG passes with a safe name; a text file named .pdf, a file over 5 MB and a broken upload are refused',
    json_encode($uploads));

// P17: the free check and the suggestions read the same from the database as from the sample, for
// every class of every absence and every teacher (stated adjustment: the loads of the slice 2
// comparison: the database counts the units of its own rows).
$subSample = schedSubstituteContext();
foreach ($subSample['teachers'] as $tid => &$t) {
    $t['load_units'] = $checkSample['teachers'][$tid]['load_units'] ?? $t['load_units'];
}
unset($t);
$subDb = schedSubstituteContextDb();
$subDiff = '';
$subCases = 0;
foreach ($subSample['absences'] as $absence) {
    foreach ($absence['classes'] as $class) {
        $subCases++;
        if (schedSubstituteSuggestions($absence, $class, 3, $subSample) != schedSubstituteSuggestions($subDb['absences'][$absence['id']], $class, 3, $subDb)) {
            $subDiff = "suggestions for {$class['key']}";
        }
        foreach (array_keys($subSample['teachers']) as $tid) {
            $subCases++;
            $a = schedTeacherFreeOn($tid, $class['date'], $class['start'], $class['end'], $class['key'], $subSample);
            $d = schedTeacherFreeOn($tid, $class['date'], $class['start'], $class['end'], $class['key'], $subDb);
            if ($a !== $d && $subDiff === '') {
                $subDiff = "teacher $tid for {$class['key']}: sample " . json_encode($a) . ' vs database ' . json_encode($d);
            }
        }
    }
}
// The absences agree on what the check and the Assign handler read of each class (the database
// rows carry the fields of the conflict check instead of the display fields of the sample rows).
$classFields = array_flip(['id', 'key', 'date', 'start', 'end', 'subject', 'section', 'room', 'teacher_id', 'substitute_id', 'substitute']);
$absView = static fn(array $list): array => array_map(static fn(array $a): array => ['classes' => array_map(
    static fn(array $c): array => array_intersect_key($c, $classFields), $a['classes'])] + $a, $list);
$say($subDiff === '' && $absView($subSample['absences']) == $absView($subDb['absences']),
    "schedSubstituteContextDb() gives the substitute check the same data as the sample ($subCases cases)", $subDiff !== '' ? $subDiff : ($absView($subSample['absences']) == $absView($subDb['absences']) ? '' : 'the absences differ'));

$abs401 = $subDb['absences'][401];
$coverIn = static fn(int $absence, string $key, int $teacher): array => ['absence' => (string) $absence, 'class' => $key, 'teacher' => (string) $teacher];
$act('P17 Assign: the first suggestion covers one class; the absence is partly covered and the event is raised',
    static function () use ($as, $officer, $abs401, $coverIn, $count) {
        $as('academic_officer', $officer);
        $class = $abs401['classes'][0];
        $pick = schedSubstituteSuggestions($abs401, $class, 3, schedSubstituteContextDb())[0]['teacher_id'];
        $r = schedActAssignSubstitute($coverIn(401, $class['key'], $pick));
        return [$r['message'], schedDbRow('SELECT status FROM scheduling_absence_requests WHERE id = 401')['status'],
                $count('SELECT COUNT(*) AS n FROM scheduling_substitutions WHERE absence_request_id = 401 AND substitute_faculty_id = ?', [$pick]),
                $count("SELECT COUNT(*) AS n FROM sys_integration_events WHERE event_type = 'substitution.assigned' AND aggregate_id = 401")];
    },
    static fn($r): bool => is_array($r) && str_contains($r[0], ' covers IT301 · BSIT-41001 on Wed 26 Aug') && $r[1] === 'partially_covered' && $r[2] === 1 && $r[3] === 1);
$act('P17 Assign: when every class has a substitute the absence is covered',
    static function () use ($as, $officer, $abs401, $coverIn) {
        $as('academic_officer', $officer);
        $ctx = schedSubstituteContextDb();
        foreach ($abs401['classes'] as $class) {
            $last = schedActAssignSubstitute($coverIn(401, $class['key'], schedSubstituteSuggestions($ctx['absences'][401], $class, 3, $ctx)[0]['teacher_id']));
            schedDbForget();
            $ctx = schedSubstituteContextDb();
        }
        return [$last['message'], schedDbRow('SELECT status FROM scheduling_absence_requests WHERE id = 401')['status']];
    },
    static fn($r): bool => is_array($r) && str_ends_with($r[0], 'Every class of Prof. Mark Villanueva\'s absence is covered.') && $r[1] === 'covered');
$busy = null;
foreach ($abs401['classes'] as $class) {
    foreach (array_keys($subDb['teachers']) as $tid) {
        if ($busy === null && $tid !== $abs401['teacher_id'] && $subDb['teachers'][$tid]['active']
            && !schedTeacherFreeOn($tid, $class['date'], $class['start'], $class['end'], $class['key'], $subDb)[0]) {
            $busy = [$class['key'], $tid];
        }
    }
}
$abs402 = $subDb['absences'][402];
$coveredClass = array_values(array_filter($abs402['classes'], static fn(array $c): bool => $c['substitute_id'] !== null))[0];
foreach ([
    'a teacher who is not free then' => [$coverIn(401, $busy[0], $busy[1]), ' cannot cover '],
    'the absent teacher' => [$coverIn(401, $abs401['classes'][0]['key'], $abs401['teacher_id']), 'Pick a teacher to cover the class.'],
    'the same substitute again' => [$coverIn(402, $coveredClass['key'], $coveredClass['substitute_id']), ' already covers '],
    'a class outside the absence' => [$coverIn(401, '2026-08-27:134', 3), 'Pick a class of this absence.'],
    'an unknown absence' => [$coverIn(499, $abs401['classes'][0]['key'], 3), 'That absence is not open any more'],
] as $what => [$in, $part]) {
    $act("P17 Assign $what is refused",
        static function () use ($as, $officer, $in) {
            $as('academic_officer', $officer);
            return schedActAssignSubstitute($in);
        },
        static fn($r): bool => is_string($r) && str_starts_with($r, 'refused: ') && str_contains($r, $part));
}

// P10 Clone as Draft. Cloning copies only into sections with no rows yet: the expected count is
// worked out from the tables, independently of the handler.
$admin = (int) schedDbRow("SELECT id FROM users WHERE role_key = 'sms_admin' AND status = 'active' ORDER BY id LIMIT 1")['id'];
$asAdmin = static function () use ($admin): void {
    $_SESSION = ['user_id' => $admin, 'user_role_key' => 'sms_admin', 'user_name' => 'Admin'];
};
$cloneIn = static fn(array $over = []): array => array_replace(['from' => '1', 'program' => '', 'sections' => '1', 'teachers' => '1',
                                                                  'rooms' => '1', 'blocks' => '1', 'special' => '0'], $over);
$cloneable = static fn(int $from): int => (int) schedDbRow(
    'SELECT COUNT(*) AS n FROM scheduling_schedule_entries e
       JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
       JOIN scheduling_sections sec ON sec.id = ss.section_id
       JOIN scheduling_programs p ON p.id = sec.program_id AND p.is_active = 1
      WHERE e.schedule_id = ?
        AND NOT EXISTS (SELECT 1 FROM scheduling_sections t
                          JOIN scheduling_section_subjects tss ON tss.section_id = t.id
                          JOIN scheduling_schedule_entries te ON te.section_subject_id = tss.id AND te.schedule_id = ?
                         WHERE t.term_id = ? AND t.code = sec.code)',
    [schedCloneSourceVersion($from), schedDbScheduleId(), schedDbTermId()]
)['n'];
$cloned = static fn(): array => schedDbRow(
    "SELECT COUNT(*) AS n,
            COALESCE(SUM(e.faculty_id IS NULL OR e.room_id IS NULL
                         OR NOT EXISTS (SELECT 1 FROM scheduling_schedule_entry_meetings m WHERE m.entry_id = e.id)), 0) AS empty
       FROM scheduling_schedule_entries e WHERE e.schedule_id = ? AND e.source = 'cloned'",
    [schedDbScheduleId()]
);
$act('P10 Clone as Draft: the rows of sections with no rows yet are copied as drafts, the rest are skipped, Staff are told',
    static function () use ($asAdmin, $cloneIn, $cloneable, $cloned, $count) {
        $asAdmin();
        $expect = $cloneable(1);
        $before = $cloned();
        $r = schedActClone($cloneIn());
        schedDbForget();
        $after = $cloned();
        return [$r['message'], $expect, (int) $after['n'] - (int) $before['n'], (int) $after['empty'] - (int) $before['empty'],
                schedDbRow('SELECT cloned_from_schedule_id FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()])['cloned_from_schedule_id'],
                schedDbLastClone()['by'] ?? null,
                $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE title = 'Cloned drafts are ready'")];
    },
    static fn($r): bool => is_array($r) && $r[1] > 0 && $r[2] === $r[1] && str_starts_with($r[0], 'Copied ' . $r[1] . ' rows as drafts')
        && str_contains($r[0], ' were skipped.') && ($r[3] === 0 ? !str_contains($r[0], 'review') : str_contains($r[0], $r[3] . ' row'))
        && (int) $r[4] === schedCloneSourceVersion(1) && $r[5] === 'Admin' && $r[6] >= 1);
$act('P10 Clone as Draft twice: the second time nothing is left to copy, so it is refused',
    static function () use ($asAdmin, $cloneIn) {
        $asAdmin();
        schedActClone($cloneIn());
        schedDbForget();
        return schedActClone($cloneIn());
    },
    $refused('Nothing was copied: every section of these programs already has rows in this term.'));
$act('P10 Clone without teachers: every copied row arrives without a teacher and needs review',
    static function () use ($asAdmin, $cloneIn, $count) {
        $asAdmin();
        $r = schedActClone($cloneIn(['teachers' => '0']));
        return [$r['message'], $count("SELECT COUNT(*) AS n FROM scheduling_schedule_entries WHERE schedule_id = ? AND source = 'cloned' AND faculty_id IS NOT NULL", [schedDbScheduleId()]),
                $count("SELECT COUNT(*) AS n FROM scheduling_schedule_entries WHERE schedule_id = ? AND source = 'cloned'", [schedDbScheduleId()])];
    },
    static fn($r): bool => is_array($r) && $r[1] === 0 && $r[2] > 0 && str_contains($r[0], $r[2] . ' row' . ($r[2] === 1 ? ' needs' : 's need') . ' review'));
$act('P10 Copy special classes: the weekly approved one is copied as a draft request (a one-time one is not)',
    static function () use ($asAdmin, $cloneIn, $count) {
        $asAdmin();
        $before = $count("SELECT COUNT(*) AS n FROM scheduling_special_classes WHERE term_id = ? AND status = 'draft'", [schedDbTermId()]);
        $r = schedActClone($cloneIn(['special' => '1']));
        return [$r['message'], $count("SELECT COUNT(*) AS n FROM scheduling_special_classes WHERE term_id = ? AND status = 'draft'", [schedDbTermId()]) - $before];
    },
    static fn($r): bool => is_array($r) && $r[1] === schedCloneSource(1)['special'] && str_contains($r[0], ' and ' . $r[1] . ' special class'));
foreach ([
    'without "Copy sections and subjects"' => [['sections' => '0'], 'Tick "Copy sections and subjects"'],
    'from the open term' => [['from' => (string) schedDbTermId()], 'Choose a closed term to copy from.'],
    'from a term that does not exist' => [['from' => '999'], 'Choose a closed term to copy from.'],
    'of an unknown program' => [['program' => 'XYZ'], 'Program XYZ is not an active program.'],
] as $what => [$over, $start]) {
    $act("P10 Clone $what is refused",
        static function () use ($asAdmin, $cloneIn, $over) {
            $asAdmin();
            return schedActClone($cloneIn($over));
        },
        $refused($start));
}

// P14 Generate (queues a job) and Publish Exams (stores the timetable of a job made after publishing).
$examIn = static fn(array $over = []): array => array_replace(['period' => 'prelim', 'program' => '', 'year_levels' => ['1', '2', '3', '4'],
                                                                 'days' => ['1', '2', '3', '4', '5', '6'], 'start_time' => '07:30', 'end_time' => '18:30',
                                                                 'length_hours' => '1', 'length_minutes' => '30', 'rooms' => 'lecture_lab',
                                                                 'own_teacher_proctors' => '1', 'max_two' => '1'], $over);
$act('P14 Generate: before publishing, a trial job is queued with the chosen settings and shows as running',
    static function () use ($as, $officer, $examIn) {
        $as('academic_officer', $officer);
        $r = schedActGenerateExams($examIn(['program' => 'BSIT', 'year_levels' => ['2', '1'], 'days' => ['1', '3', '5'], 'start_time' => '07:00',
                                              'end_time' => '18:00', 'length_hours' => '2', 'length_minutes' => '30', 'max_two' => '0']));
        $row = schedDbRow("SELECT id, status, settings_json FROM scheduling_solver_jobs WHERE id = (SELECT MAX(id) FROM scheduling_solver_jobs)");
        schedDbForget();
        return [$r['message'], $row, schedDbExamJobPending()];
    },
    static fn($r): bool => is_array($r) && str_contains($r[0], 'is queued for the Prelim exams (a trial on the draft).') && $r[1]['status'] === 'queued'
        && json_decode($r[1]['settings_json'], true) === ['slots_per_day' => 3, 'rooms' => 'lecture_lab', 'own_teacher_proctors' => true, 'max_per_day' => 3,
                                                            'program' => 'BSIT', 'year_levels' => [1, 2], 'days' => [1, 3, 5],
                                                            'window' => ['start' => '07:00', 'end' => '18:00', 'length' => 150]]
        && ($r[2]['job_id'] ?? null) === (int) $r[1]['id'] && $r[2]['status'] === 'queued' && $r[2]['period'] === 'prelim');
$act('P14 Generate with every year level stores no year filter',
    static function () use ($as, $officer, $examIn) {
        $as('academic_officer', $officer);
        schedActGenerateExams($examIn());
        return json_decode((string) schedDbRow("SELECT settings_json FROM scheduling_solver_jobs WHERE id = (SELECT MAX(id) FROM scheduling_solver_jobs)")['settings_json'], true);
    },
    static fn($r): bool => is_array($r) && $r['year_levels'] === [] && $r['program'] === '' && $r['slots_per_day'] === 5 && $r['max_per_day'] === 2);
$act('P14 Generate while a job of the same exam is queued is refused',
    static function () use ($as, $officer, $examIn) {
        $as('academic_officer', $officer);
        schedActGenerateExams($examIn());
        return schedActGenerateExams($examIn());
    },
    static fn($r): bool => is_string($r) && str_starts_with($r, 'refused: Exam job #') && str_ends_with($r, 'has not finished yet. Start another one when it is done.'));
foreach ([
    'for an exam with no dates' => [['period' => 'prefinal'], 'The Pre-final exam has no dates yet.'],
    'with no year level' => [['year_levels' => []], 'Choose at least one year level.'],
    'with a year level not in the list' => [['year_levels' => ['1', '6']], 'Choose year levels from the list.'],
    'with no section in the scope' => [['program' => 'BSIT', 'year_levels' => ['4']], 'No section of BSIT is in the chosen year levels.'],
    'with an unknown program' => [['program' => 'XYZ'], 'Program XYZ is not an active program.'],
    'with no exam day' => [['days' => []], 'Choose the days the exams may fall on'],
    'with Sunday' => [['days' => ['7']], 'Choose the days the exams may fall on'],
    'with the last end before the start' => [['start_time' => '12:00', 'end_time' => '09:00'], 'Choose an early start before the last end.'],
    'with a 20-minute exam' => [['length_hours' => '0', 'length_minutes' => '20'], 'An exam lasts between 30 minutes and 4 hours.'],
    'with an exam longer than the window' => [['start_time' => '07:00', 'end_time' => '09:00', 'length_hours' => '3', 'length_minutes' => '0'], 'A 3 h exam does not fit between 7:00 AM and 9:00 AM.'],
    'with an unknown room set' => [['rooms' => 'gym'], 'Choose the rooms the exams may use.'],
] as $what => [$over, $start]) {
    $act("P14 Generate $what is refused",
        static function () use ($as, $officer, $examIn, $over) {
            $as('academic_officer', $officer);
            return schedActGenerateExams($examIn($over));
        },
        $refused($start));
}
$act('P14 Publish Exams before the class schedule is published is refused',
    static function () use ($as, $officer) {
        $as('academic_officer', $officer);
        return schedActPublishExams([]);
    },
    $refused('The class schedule is not published yet'));
/** The working version published at 09:00 (inside the rolled-back test); $job: also a finished exam job made after it. */
$publishedWithJob = static function (bool $job) use ($periodId, $userId, $officer): void {
    schedDbExec("UPDATE scheduling_schedules SET status = 'published', published_at = '2026-07-20 09:00:00', published_by = ? WHERE id = ?",
        [$userId[$officer], schedDbScheduleId()]);
    if ($job) {
        $settings = schedExamJob()['settings'];
        unset($settings['period']);
        schedDbInsert('scheduling_solver_jobs', ['job_type' => 'exam_timetable', 'exam_period_id' => $periodId['prelim'], 'status' => 'done',
            'input_revision' => 0, 'settings_json' => json_encode($settings), 'requested_by' => $userId[$officer],
            'created_at' => '2026-07-20 09:05:00', 'started_at' => '2026-07-20 09:05:00', 'finished_at' => '2026-07-20 09:05:06']);
    }
    schedDbForget();
};
$act('P14 Publish Exams with a timetable made on the draft is refused (generate it again first)',
    static function () use ($as, $officer, $publishedWithJob) {
        $as('academic_officer', $officer);
        $publishedWithJob(false);
        return schedActPublishExams([]);
    },
    $refused('This timetable was made on the draft.'));
$examTt = schedExamTimetable(schedExamJob()['settings']);
$act('P14 Publish Exams: the timetable is stored, the exam is published, proctors are told (also by e-mail) and the event is raised',
    static function () use ($as, $officer, $publishedWithJob, $periodId, $count) {
        $as('academic_officer', $officer);
        $publishedWithJob(true);
        $r = schedActPublishExams([]);
        schedDbForget();
        return [$r['message'], $count('SELECT COUNT(*) AS n FROM scheduling_exams WHERE exam_period_id = ?', [$periodId['prelim']]),
                $count('SELECT COUNT(*) AS n FROM scheduling_exam_rooms r JOIN scheduling_exams x ON x.id = r.exam_id WHERE x.exam_period_id = ?', [$periodId['prelim']]),
                schedDbRow('SELECT status FROM scheduling_exam_periods WHERE id = ?', [$periodId['prelim']])['status'], schedDbExamJob()['published_at'] !== null,
                $count("SELECT COUNT(*) AS n FROM sys_integration_events WHERE event_type = 'exams.published' AND aggregate_id = ?", [$periodId['prelim']]),
                $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'exam' AND title = 'Your Prelim proctor duties'"),
                $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'exam' AND title = 'Your Prelim proctor duties' AND email_status = 'pending'")];
    },
    static fn($r): bool => is_array($r) && str_starts_with($r[0], 'The Prelim exams are published: ' . count($examTt['exams']) . ' exams, ' . $examTt['sittings'] . ' section sittings.')
        && $r[1] === count($examTt['exams']) && $r[2] === $examTt['sittings'] && $r[3] === 'published' && $r[4] && $r[5] === 1
        && $r[6] > 0 && $r[7] === $r[6]);
$act('P14 Publish Exams hands each proctor their duties (P22 My Schedule, P21 Faculty Home): every sitting they proctor, nothing else',
    static function () use ($as, $officer, $publishedWithJob, $examTt): array {
        $as('academic_officer', $officer);
        $publishedWithJob(true);
        schedActPublishExams([]);
        schedDbForget();
        $want = [];
        foreach ($examTt['exams'] as $x) {
            foreach ($x['sittings'] as $st) {
                $want[(int) $st['proctor_id']][] = implode('|', [$x['date'], $x['start'], $x['end'], $x['subject'], $st['section'], $st['room']]);
            }
        }
        $bad = [];
        foreach (array_keys(schedTeachers()) as $tid) {
            $have = array_map(static fn(array $d): string => implode('|', [$d['date'], $d['start'], $d['end'], $d['subject'], $d['section'], $d['room']]), schedDbProctorDuties($tid));
            $exp = $want[$tid] ?? [];
            sort($have);
            sort($exp);
            if ($have !== $exp) { $bad[] = $tid; }
        }
        return [$bad, count($want)];
    },
    static fn($r): bool => is_array($r) && $r[0] === [] && $r[1] > 1);
$act('Notices: P14 Publish Exams also tells every Super Admin',
    static function () use ($as, $officer, $publishedWithJob, $count): array {
        $as('academic_officer', $officer);
        $publishedWithJob(true);
        schedActPublishExams([]);
        return [$count("SELECT COUNT(*) AS n FROM scheduling_notifications n JOIN users u ON u.id = n.recipient_user_id
                         WHERE u.role_key = 'superadmin' AND n.title = 'The Prelim exams are published'"),
                $count("SELECT COUNT(*) AS n FROM users WHERE status = 'active' AND role_key = 'superadmin'")];
    },
    static fn($r): bool => $r[1] > 0 && $r[0] === $r[1]);
$act('P14 after publishing the exams, Publish and Generate of the same exam are refused',
    static function () use ($as, $officer, $publishedWithJob, $examIn) {
        $as('academic_officer', $officer);
        $publishedWithJob(true);
        schedActPublishExams([]);
        $out = [];
        foreach ([static fn() => schedActPublishExams([]), static fn() => schedActGenerateExams($examIn())] as $run) {
            try {
                $run();
                $out[] = 'saved';
            } catch (SchedInputError $e) {
                $out[] = $e->getMessage();
            }
        }
        return $out;
    },
    static fn($r): bool => $r === ['The Prelim exams are published already.', 'The Prelim exams are published already, so they are not generated again.']);
$_SESSION = [];

// ---------------------------------------------------------------- step 3, slice 6: P26 (Group 6)
// (includes/actions-ai.php; P01, P07 and P21 have no saving form: the term filter and CSV are GET)
$superadmin = (int) schedDbRow("SELECT id FROM users WHERE role_key = 'superadmin' AND status = 'active' ORDER BY id LIMIT 1")['id'];
$asSuper = static function () use ($superadmin): void {
    $_SESSION = ['user_id' => $superadmin, 'user_role_key' => 'superadmin', 'user_name' => 'Super Admin'];
};
$pendingAi = schedAiPendingJob('teacher_match');
$aiStatus = static fn(string $model): array => array_column(schedDbRows('SELECT version, status FROM scheduling_ai_models WHERE model_key = ? ORDER BY version', [$model]), 'status', 'version');
$tmName = SCHED_AI_MODEL_INFO['teacher_match']['name'];
$demandName = SCHED_AI_MODEL_INFO['demand']['name'];
$act('P26 Activate: the new teacher match version is switched on, the old one can be rolled back to, the Academic Officer is told',
    static function () use ($asSuper, $pendingAi, $aiStatus, $count) {
        $asSuper();
        $r = schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'activate']);
        schedDbForget();
        return [$r['message'], $aiStatus('teacher_match'),
                count(array_filter(schedDbAiTrainingJobs(), static fn(array $j): bool => $j['model'] === 'teacher_match' && $j['status'] === 'finished' && $j['decision'] === null)),
                array_column(schedDbAiTrainingJobs(), 'decision', 'job_id')[$pendingAi['job_id']], $count("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE title LIKE ?", ['% is switched on'])];
    },
    static fn($r): bool => is_array($r) && $r[0] === $tmName . ' v3 is active. v2 stays available for roll back.'
        && $r[1] === [1 => 'retired', 2 => 'previous', 3 => 'active'] && $r[2] === 0 && $r[3] === 'activated' && $r[4] >= 1);
$act('P26 Keep: the new version is not used and the active one stays',
    static function () use ($asSuper, $pendingAi, $aiStatus) {
        $asSuper();
        $r = schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'keep']);
        schedDbForget();
        return [$r['message'], $aiStatus('teacher_match'), array_column(schedDbAiTrainingJobs(), 'decision', 'job_id')[$pendingAi['job_id']]];
    },
    static fn($r): bool => is_array($r) && $r[0] === $tmName . ': v3 is not used; v2 stays active.'
        && $r[1] === [1 => 'retired', 2 => 'active', 3 => 'retired'] && $r[2] === 'kept');
foreach ([
    'a second decision on the same version' => [static function () use ($pendingAi) {
        schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'keep']);
        return schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'activate']);
    }, 'This version was decided already.'],
    'Activate when the fairness check failed' => [static function () use ($pendingAi) {
        schedDbExec("UPDATE scheduling_solver_jobs SET result_payload = JSON_SET(result_payload, '$.fair_share', 14) WHERE id = ?", [$pendingAi['job_id']]);
        return schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'activate']);
    }, 'The fairness check failed: one teacher gets 14% of all suggestions (limit 10%)'],
    'Activate a version that does not beat its rule' => [static function () use ($pendingAi) {
        schedDbExec('UPDATE scheduling_ai_models SET score = rule_score - 1 WHERE training_job_id = ?', [$pendingAi['job_id']]);
        return schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'activate']);
    }, $tmName . ' v3 does not beat its simple rule'],
    'a decision on an unknown job' => [static fn() => schedActAiDecide(['job_id' => '999999', 'decision' => 'keep']), 'That training job has not finished.'],
    'a decision that is neither Activate nor Keep' => [static fn() => schedActAiDecide(['job_id' => (string) $pendingAi['job_id'], 'decision' => 'delete']), 'Choose Activate or Keep.'],
    'Roll back to a retired version' => [static fn() => schedActAiRollBack(['model' => 'demand', 'roll_back' => '1']), $demandName . ' v1 cannot be rolled back to'],
    'Roll back of an unknown model' => [static fn() => schedActAiRollBack(['model' => 'weather', 'roll_back' => '1']), 'Choose a model.'],
    'Start training while a new version waits for a decision' => [static fn() => schedActAiTrain(['model' => 'teacher_match']), $tmName . ' v3 is waiting for your decision.'],
    'Start training with too little data' => [static fn() => schedActAiTrain(['model' => 'demand', 'data' => 'every term ever', 'method' => SCHED_AI_MODEL_INFO['demand']['methods'][0]]), 'Choose training data with at least 100 rows.'],
    'Start training with an unknown method' => [static fn() => schedActAiTrain(['model' => 'demand', 'data' => array_key_first(schedAiModelDetails()['demand']['train']['data']), 'method' => 'Magic']), 'Choose a method.'],
] as $what => [$run, $start]) {
    $act("P26 $what is refused",
        static function () use ($asSuper, $run) {
            $asSuper();
            return $run();
        },
        $refused($start));
}
$act('P26 Roll back: the demand forecast goes back to v2 and v3 can be rolled back to',
    static function () use ($asSuper, $aiStatus) {
        $asSuper();
        $r = schedActAiRollBack(['model' => 'demand', 'roll_back' => '2']);
        schedDbForget();
        return [$r['message'], $aiStatus('demand'), schedDbAiModels()['demand']['version']];
    },
    static fn($r): bool => is_array($r) && $r[0] === $demandName . ' is back on v2. v3 stays available for roll back.'
        && $r[1] === [1 => 'retired', 2 => 'active', 3 => 'previous'] && $r[2] === 2);
$act('P26 Start training (with the sample\'s training data): a job is queued; a second one waits until it finishes',
    static function () use ($asSuper) {
        $asSuper();
        $in = ['model' => 'demand', 'data' => array_key_first(schedAiModelDetails()['demand']['train']['data']),
               'method' => SCHED_AI_MODEL_INFO['demand']['methods'][0], 'test_term' => 'AY 2025-2026 · 2nd Semester'];
        $r = schedActAiTrain($in);
        $job = schedDbRow("SELECT status, model_key, settings_json FROM scheduling_solver_jobs WHERE id = (SELECT MAX(id) FROM scheduling_solver_jobs)");
        try {
            schedActAiTrain($in);
            $again = 'saved';
        } catch (SchedInputError $e) {
            $again = $e->getMessage();
        }
        return [$r['message'], $job, json_decode($job['settings_json'], true) === ['method' => $in['method'], 'data' => $in['data'], 'test_term' => $in['test_term']], $again];
    },
    static fn($r): bool => is_array($r) && str_contains($r[0], ' is queued (' . SCHED_AI_MODEL_INFO['demand']['methods'][0] . ').')
        && $r[1]['status'] === 'queued' && $r[1]['model_key'] === 'demand' && $r[2] && str_starts_with($r[3], 'Training job #'));
$_SESSION = [];

// ---------------------------------------------------------------- API phase, slice 1: the calendar feed
// (ics.php and includes/feed.php; proctor duties of published exams: schedProctorDuties())
require_once __DIR__ . '/../includes/feed.php';
$dutyDiff = [];
foreach (array_keys(schedTeacherRows()) as $tid) {
    if (schedProctorDuties($tid) !== schedDbProctorDuties($tid)) {
        $dutyDiff[] = $tid;
    }
}
$say($dutyDiff === [], 'schedDbProctorDuties() = schedProctorDuties() for every teacher (none: the sample exams are a trial)', implode(', ', $dutyDiff));
$act('Feed: a new link (Reset link) opens teacher 1\'s feed with the P25 settings; a wrong, short or upper-case token opens nothing',
    static function () use ($asTeacher) {
        $asTeacher(1);
        schedActResetFeedLink([]);
        $token = (string) $_SESSION['sched_new_feed_token'];
        schedDbExec('UPDATE scheduling_calendar_tokens SET include_room_section = 0 WHERE token_hash = ?', [hash('sha256', $token)]);
        return [schedFeedLookup($token), schedFeedLookup(str_repeat('0', 48)), schedFeedLookup(substr($token, 1)), schedFeedLookup(strtoupper($token)), schedFeedLookup('')];
    },
    static fn($r): bool => is_array($r) && ($r[0]['teacher_id'] ?? 0) === 1
        && $r[0]['include'] === ['classes' => true, 'substitute' => true, 'proctor' => true, 'room_section' => false]
        && $r[1] === null && $r[2] === null && $r[3] === null && $r[4] === null);
$act('Feed: after Reset link the old link stops and the new one works; a revoked link or an inactive account opens nothing',
    static function () use ($asTeacher) {
        $uid = $asTeacher(1);
        schedActResetFeedLink([]);
        $old = (string) $_SESSION['sched_new_feed_token'];
        schedActResetFeedLink([]);
        $new = (string) $_SESSION['sched_new_feed_token'];
        $out = [schedFeedLookup($old), schedFeedLookup($new)['teacher_id'] ?? null];
        schedDbExec("UPDATE users SET status = 'inactive' WHERE id = ?", [$uid]);
        $out[] = schedFeedLookup($new);
        schedDbExec("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
        schedDbExec('UPDATE scheduling_calendar_tokens SET revoked_at = NOW() WHERE token_hash = ?', [hash('sha256', $new)]);
        $out[] = schedFeedLookup($new);
        return $out;
    },
    static fn($r): bool => is_array($r) && $r[0] === null && $r[1] === 1 && $r[2] === null && $r[3] === null);
$act('Feed: reading the link records "last used", at most once every 10 minutes',
    static function () use ($asTeacher) {
        $asTeacher(1);
        schedActResetFeedLink([]);
        $token = (string) $_SESSION['sched_new_feed_token'];
        $first = schedFeedTouch(schedFeedLookup($token), '2026-07-20 09:00:00');
        $soon = schedFeedTouch(schedFeedLookup($token), '2026-07-20 09:05:00');
        $later = schedFeedTouch(schedFeedLookup($token), '2026-07-20 09:11:00');
        return [$first, $soon, $later, schedFeedLookup($token)['last_used_at']];
    },
    static fn($r): bool => $r === [true, false, true, '2026-07-20 09:11:00']);
$act('Feed: after the exams are published, each proctor\'s duties are in their feed (every sitting once)',
    static function () use ($as, $officer, $publishedWithJob) {
        $as('academic_officer', $officer);
        $publishedWithJob(true);
        schedActPublishExams([]);
        schedDbForget();
        $n = 0;
        $shape = true;
        foreach (array_keys(schedTeacherRows()) as $tid) {
            foreach (schedDbProctorDuties($tid) as $x) {
                $n++;
                $shape = $shape && $x['exam'] === 'Prelim' && preg_match('/^\d\d:\d\d$/', $x['start']) && $x['date'] >= '2026-09-21' && $x['date'] <= '2026-09-26';
            }
        }
        return [$n, $shape];
    },
    static fn($r): bool => $r === [$examTt['sittings'], true]);
$_SESSION = [];

// ---------------------------------------------------------------- API phase, slice 2: events from Faculty Management
// (includes/fm-events.php). Each test writes events to sys_integration_events and runs the
// consumer inside the rolled-back transaction (it then uses savepoints).
require_once __DIR__ . '/../includes/fm-events.php';
$fmEvent = static function (string $type, array|string $payload, string $at = '2026-07-20 09:05:00'): int {
    return schedDbInsert('sys_integration_events', [
        'event_type' => $type, 'source_module' => 'faculty', 'aggregate_type' => explode('.', $type)[0],
        'aggregate_id' => is_array($payload) ? (int) ($payload['faculty_id'] ?? 0) : 0,
        'payload' => is_array($payload) ? json_encode($payload) : $payload, 'created_at' => $at,
    ]);
};
$delivery = static function (int $id): ?array {
    $d = schedDbRow('SELECT status, attempts, last_error FROM sys_integration_event_deliveries WHERE event_id = ? AND consumer_module = ?',
        [$id, SCHED_EVENT_CONSUMER]);
    return $d === null ? null : ['status' => (string) $d['status'], 'attempts' => (int) $d['attempts'], 'last_error' => $d['last_error']];
};
$aoNotices = static fn(string $like): int => (int) schedDbRow(
    "SELECT COUNT(*) AS n FROM scheduling_notifications n JOIN users u ON u.id = n.recipient_user_id
      WHERE u.role_key = 'academic_officer' AND n.title LIKE ?", [$like])['n'];
$openOf = static fn(string $type, string $where, array $params = []): array => schedDbRows(
    "SELECT c.entry_id, c.detail FROM scheduling_conflicts c JOIN scheduling_schedule_entries e ON e.id = c.entry_id
      WHERE c.conflict_type_code = ? AND c.status = 'open' AND e.schedule_id = ? AND $where ORDER BY c.entry_id",
    array_merge([$type, schedDbScheduleId()], $params));
$absencesDb = static fn(): array => schedAbsencesFrom(schedDbAbsenceRows(), schedScheduleRows(), schedTeacherRows());
$weekAll = [1, 2, 3, 4, 5, 6, 7];
$say(schedCheckAvailability([], []) === [] && schedCheckAvailability([], [[[7], '08:00', '09:00', 'Office hours']])
        === [[$weekAll, '00:00', '24:00', 'available'], [[7], '08:00', '09:00', 'unavailable']],
    'schedCheckAvailability(): a teacher with duties but no submitted hours is available except on the duties');

$act('Faculty Management events: none waiting = nothing done; events of other types (Class Scheduling\'s own) are left alone',
    static function () use ($fmEvent) {
        $fmEvent('schedule.published', ['schedule_id' => 1]);
        return [schedFmConsume(), (int) schedDbRow('SELECT COUNT(*) AS n FROM sys_integration_event_deliveries')['n']];
    },
    static fn($r): bool => $r === [[], 0]);
$act('leave.approved: an absence to cover in P17 (teacher 1, Thu 3 Sep: 2 classes), the Academic Officer is told; the event again and a repeat of the leave change nothing',
    static function () use ($fmEvent, $delivery, $aoNotices, $absencesDb) {
        $e1 = $fmEvent('leave.approved', ['leave_id' => 'LV-9001', 'faculty_id' => 1, 'date_from' => '2026-09-03', 'date_to' => '2026-09-03',
                                          'half_day' => 'none', 'category' => 'sick']);
        $first = schedFmConsume();
        $again = schedFmConsume();
        $e2 = $fmEvent('leave.approved', ['leave_id' => 'LV-9001', 'faculty_id' => 1, 'date_from' => '2026-09-03', 'date_to' => '2026-09-03', 'category' => 'sick']);
        $repeat = schedFmConsume();
        $abs = array_values(array_filter($absencesDb(), static fn(array $a): bool => $a['date'] === '2026-09-03'));
        return [array_column($first, 'status'), $again, array_column($repeat, 'status'), (string) ($repeat[0]['note'] ?? ''), count($abs),
                $abs[0]['category'] ?? '', array_column($abs[0]['classes'] ?? [], 'id'), $abs[0]['status'] ?? '', $abs[0]['received_at'] ?? '',
                $delivery($e1), $delivery($e2)['status'] ?? '', $aoNotices('% is on leave Thu 3 Sep'),
                (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_absence_requests WHERE fms_ref = 'LV-9001'")['n']];
    },
    static fn($r): bool => $r[0] === ['done'] && $r[1] === [] && $r[2] === ['done'] && str_contains($r[3], 'received before')
        && $r[4] === 1 && $r[5] === 'Sick leave' && $r[6] === [103, 113] && $r[7] === 'pending' && $r[8] === '2026-07-20 09:05'
        && $r[9] === ['status' => 'done', 'attempts' => 1, 'last_error' => null] && $r[10] === 'done' && $r[11] === $aoCount && $r[12] === 1);
$act('leave.approved that cannot be used (unknown teacher, dates, half day, category, no leave_id, not an object) is failed with the reason, not tried again, nothing added',
    static function () use ($fmEvent, $delivery) {
        $base = ['leave_id' => 'LV-9100', 'faculty_id' => 1, 'date_from' => '2026-09-03', 'date_to' => '2026-09-03', 'category' => 'sick'];
        $ids = [
            $fmEvent('leave.approved', ['faculty_id' => 4242] + $base),
            $fmEvent('leave.approved', ['date_from' => '2026-09-04'] + $base),
            $fmEvent('leave.approved', ['date_to' => '2026-09-04', 'half_day' => 'am'] + $base),
            $fmEvent('leave.approved', ['category' => 'vacation'] + $base),
            $fmEvent('leave.approved', ['date_from' => '2026-02-30'] + $base),
            $fmEvent('leave.approved', array_diff_key($base, ['leave_id' => 1])),
            $fmEvent('leave.approved', '"approved"'),
        ];
        $run = schedFmConsume();
        return [array_column($run, 'status'), array_map(static fn(int $id): string => (string) $delivery($id)['last_error'], $ids), schedFmConsume(),
                (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_absence_requests WHERE fms_ref = 'LV-9100'")['n']];
    },
    static fn($r): bool => $r[0] === array_fill(0, 7, 'failed') && $r[2] === [] && $r[3] === 0
        && $r[1][0] === 'Faculty 4242 is not in Class Scheduling.' && $r[1][1] === 'date_to is before date_from.'
        && str_starts_with($r[1][2], 'A half-day leave is one day') && str_starts_with($r[1][3], 'category must be one of sick, official, personal, other')
        && $r[1][4] === 'date_from is missing or not a date (YYYY-MM-DD).' && $r[1][5] === 'leave_id is missing or longer than 40 characters.'
        && $r[1][6] === 'The payload is not a JSON object.');
$act('An event that fails for another reason (e.g. a lost connection) is tried again, at most 5 times; one still pending is then done normally',
    static function () use ($fmEvent, $delivery) {
        $id = $fmEvent('leave.cancelled', ['leave_id' => 'LV-NONE']);
        $statuses = [];
        for ($i = 0; $i < SCHED_EVENT_MAX_ATTEMPTS; $i++) {
            $statuses[] = schedFmRecordFailure($id, false, 'Error: lost connection');
        }
        $id2 = $fmEvent('leave.cancelled', ['leave_id' => 'LV-NONE-2']);
        schedFmRecordFailure($id2, false, 'Error: lost connection');
        return [$statuses, $delivery($id), schedFmConsume(), $delivery($id2)];
    },
    static fn($r): bool => $r[0] === ['pending', 'pending', 'pending', 'pending', 'failed']
        && $r[1] === ['status' => 'failed', 'attempts' => 5, 'last_error' => 'Error: lost connection']
        && array_column($r[2], 'status') === ['done'] && str_contains($r[2][0]['note'], 'never received')
        && $r[3] === ['status' => 'done', 'attempts' => 2, 'last_error' => null]);
$act('leave.cancelled: absence 402 is cancelled; its substitute still to come (teacher 2, Fri 28 Aug) is taken off and told, the Academic Officer too',
    static function () use ($fmEvent, $teacherUser, $aoNotices) {
        $fmEvent('leave.cancelled', ['leave_id' => 'LV-402']);
        $run = schedFmConsume();
        $fmEvent('leave.cancelled', ['leave_id' => 'LV-402']);
        $again = schedFmConsume();
        return [array_column($run, 'status'), (string) ($run[0]['note'] ?? ''), (string) ($again[0]['note'] ?? ''),
                schedDbRow('SELECT status FROM scheduling_absence_requests WHERE id = 402')['status'],
                (int) schedDbRow('SELECT COUNT(*) AS n FROM scheduling_substitutions WHERE absence_request_id = 402')['n'],
                isset(schedDbAbsenceRows()[402]),
                (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE recipient_user_id = ? AND title LIKE 'Substitute class cancelled:%'",
                    [$teacherUser[2]])['n'],
                $aoNotices('Leave cancelled: %')];
    },
    static fn($r): bool => $r[0] === ['done'] && str_ends_with($r[1], 'cancelled; 1 substitute taken off.') && str_contains($r[2], 'cancelled before')
        && $r[3] === 'cancelled' && $r[4] === 0 && $r[5] === false && $r[6] === 1 && $r[7] === $aoCount);
$act('attendance.no_show: one missed class of the published schedule (teacher 1, IT301 BSIT-41005, Tue 1 Sep) is one class to cover, not the whole day',
    static function () use ($fmEvent, $publishedWithJob, $meetingId, $aoNotices, $absencesDb, $delivery) {
        $draft = $fmEvent('attendance.no_show', ['faculty_id' => 1, 'meeting_id' => $meetingId[103][2], 'class_date' => '2026-09-01']);
        $beforePublish = schedFmConsume();
        $publishedWithJob(false);
        $fmEvent('attendance.no_show', ['faculty_id' => 1, 'meeting_id' => $meetingId[103][2], 'class_date' => '2026-09-01', 'attendance_id' => 'AT-77']);
        $run = schedFmConsume();
        $abs = array_values(array_filter($absencesDb(), static fn(array $a): bool => $a['source'] === 'no_show'));
        return [array_column($beforePublish, 'status'), (string) $delivery($draft)['last_error'], array_column($run, 'status'), count($abs),
                array_column($abs[0]['classes'] ?? [], 'id'), $abs[0]['entry_id'] ?? null, $abs[0]['dates_label'] ?? '',
                $aoNotices('Missed class: IT301 BSIT-41005, Tue 1 Sep'),
                schedDbRow("SELECT fms_ref, reason FROM scheduling_absence_requests WHERE source = 'no_show'")];
    },
    static fn($r): bool => $r[0] === ['failed'] && $r[1] === 'Meeting ' . $meetingId[103][2] . ' is not in a published schedule.'
        && $r[2] === ['done'] && $r[3] === 1 && $r[4] === [103] && $r[5] === 103 && $r[7] === $aoCount
        && $r[8] === ['fms_ref' => 'AT-77', 'reason' => 'other']);
$act('attendance.no_show that cannot be used (wrong day, after the last class day, another teacher\'s class) fails; on a day of approved leave it adds nothing',
    static function () use ($fmEvent, $publishedWithJob, $meetingId, $delivery) {
        $publishedWithJob(false);
        $ids = [
            $fmEvent('attendance.no_show', ['faculty_id' => 1, 'meeting_id' => $meetingId[103][2], 'class_date' => '2026-09-02']),
            $fmEvent('attendance.no_show', ['faculty_id' => 1, 'meeting_id' => $meetingId[103][2], 'class_date' => '2026-12-15']),
            $fmEvent('attendance.no_show', ['faculty_id' => 2, 'meeting_id' => $meetingId[103][2], 'class_date' => '2026-09-01']),
            $fmEvent('attendance.no_show', ['faculty_id' => 1, 'meeting_id' => $meetingId[123][3], 'class_date' => '2026-08-26']),
        ];
        $run = schedFmConsume();
        return [array_column($run, 'status'), array_map(static fn(int $id): ?string => $delivery($id)['last_error'], $ids), (string) ($run[3]['note'] ?? ''),
                (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_absence_requests WHERE source = 'no_show'")['n']];
    },
    static fn($r): bool => $r[0] === ['failed', 'failed', 'failed', 'done'] && str_ends_with((string) $r[1][0], 'does not meet on 2026-09-02.')
        && str_ends_with((string) $r[1][1], 'does not meet on 2026-12-15.') && str_ends_with((string) $r[1][2], 'is not taught by faculty 2.')
        && $r[1][3] === null && str_contains($r[2], 'on approved leave that day') && $r[3] === 0);
$act('faculty.updated: teacher 3 on leave, unit limit 18, one subject; the draft is checked again: each of their 4 classes is flagged "on leave" in P15',
    static function () use ($fmEvent, $aoNotices, $openOf) {
        $fmEvent('faculty.updated', ['faculty_id' => 3, 'status' => 'on_leave', 'unit_limit' => 18, 'department' => 'College of Computer Studies',
                                     'qualified_subjects' => ['IT302']]);
        $run = schedFmConsume();
        $f = schedDbRow('SELECT status, max_units_override FROM scheduling_faculty WHERE id = 3');
        $q = array_column(schedDbRows('SELECT s.code FROM scheduling_faculty_qualifications q JOIN scheduling_subjects s ON s.id = q.subject_id WHERE q.faculty_id = 3'), 'code');
        $flag = $openOf('faculty_unavailable', 'e.faculty_id = 3');
        return [array_column($run, 'status'), (string) ($run[0]['note'] ?? ''), (string) $f['status'], (float) $f['max_units_override'], $q,
                count($flag), array_unique(array_map(static fn(array $c): string => substr((string) $c['detail'], -12), $flag)),
                $aoNotices('% is now on leave')];
    },
    static fn($r): bool => $r[0] === ['done'] && str_contains($r[1], 'status on leave, unit limit 18, department College of Computer Studies, 1 qualified subject.')
        && str_contains($r[1], 'Conflict check:') && $r[2] === 'on_leave' && $r[3] === 18.0 && $r[4] === ['IT302']
        && $r[5] === 4 && $r[6] === [' is on leave'] && $r[7] === $aoCount);
$act('faculty.updated that cannot be used (unknown subject, unknown status, nothing to update, unit limit 0) fails and changes nothing',
    static function () use ($fmEvent, $delivery) {
        $ids = [
            $fmEvent('faculty.updated', ['faculty_id' => 3, 'status' => 'on_leave', 'qualified_subjects' => ['IT302', 'ZZ999']]),
            $fmEvent('faculty.updated', ['faculty_id' => 3, 'status' => 'retired']),
            $fmEvent('faculty.updated', ['faculty_id' => 3]),
            $fmEvent('faculty.updated', ['faculty_id' => 3, 'unit_limit' => 0]),
        ];
        $run = schedFmConsume();
        return [array_column($run, 'status'), array_map(static fn(int $id): string => (string) $delivery($id)['last_error'], $ids),
                schedDbRow('SELECT status FROM scheduling_faculty WHERE id = 3')['status'],
                (int) schedDbRow('SELECT COUNT(*) AS n FROM scheduling_faculty_qualifications WHERE faculty_id = 3')['n']];
    },
    static fn($r): bool => $r[0] === array_fill(0, 4, 'failed') && $r[1][0] === 'Unknown subject code: ZZ999.'
        && $r[1][1] === 'status must be active, on_leave or inactive.' && str_starts_with($r[1][2], 'Nothing to update')
        && str_starts_with($r[1][3], 'unit_limit must be null or') && $r[2] === 'active' && $r[3] === 3);
$act('duty.updated: teacher 1\'s duties are replaced (Tue 13:00-14:30 committee): IT301 BSIT-41005 then is "Teacher not available"; another term\'s duties do not show; an empty list removes them',
    static function () use ($fmEvent, $current, $openOf) {
        $other = (int) schedDbRow('SELECT id FROM scheduling_academic_terms WHERE id <> ? ORDER BY id LIMIT 1', [$current['id']])['id'];
        $fmEvent('duty.updated', ['faculty_id' => 1, 'term_id' => (int) $current['id'],
                                  'duties' => [['day' => 2, 'start' => '13:00', 'end' => '14:30', 'type' => 'Committee', 'duty_id' => 'D-1']]]);
        $fmEvent('duty.updated', ['faculty_id' => 1, 'term_id' => $other, 'duties' => [['day' => 1, 'start' => '07:00', 'end' => '09:00', 'type' => 'Old duty']]]);
        $run = schedFmConsume();
        schedDbForget();
        $duties = schedDbFacultyDutyRows()[1] ?? null;
        $avail = schedCheckDataDb()['teachers'][1]['availability'];
        $flag = $openOf('faculty_unavailable', 'c.entry_id = 103');
        $fmEvent('duty.updated', ['faculty_id' => 1, 'term_id' => (int) $current['id'], 'duties' => []]);
        $cleared = schedFmConsume();
        schedDbForget();
        return [array_column($run, 'status'), $duties, end($avail), count($flag), array_column($cleared, 'status'),
                isset(schedDbFacultyDutyRows()[1]), count($openOf('faculty_unavailable', 'c.entry_id = 103'))];
    },
    static fn($r): bool => $r[0] === ['done', 'done'] && $r[1] === [[[2], '13:00', '14:30', 'Committee']] && $r[2] === [[2], '13:00', '14:30', 'unavailable']
        && $r[3] === 1 && $r[4] === ['done'] && $r[5] === false && $r[6] === 0);
$act('duty.updated for a teacher with no submitted hours (teacher 10, Sunday office hours) flags none of their classes; bad duties fail',
    static function () use ($fmEvent, $current, $openOf, $delivery, $weekAll) {
        $before = count($openOf('faculty_unavailable', 'e.faculty_id = 10'));
        $fmEvent('duty.updated', ['faculty_id' => 10, 'term_id' => (int) $current['id'], 'duties' => [['day' => 7, 'start' => '08:00', 'end' => '09:00', 'type' => 'Office hours']]]);
        $bad = [];
        foreach ([['day' => 8, 'start' => '08:00', 'end' => '09:00', 'type' => 'X'], ['day' => 1, 'start' => '09:00', 'end' => '08:00', 'type' => 'X'],
                  ['day' => 1, 'start' => '25:00', 'end' => '26:00', 'type' => 'X'], ['day' => 1, 'start' => '08:00', 'end' => '09:00']] as $d) {
            $bad[] = $fmEvent('duty.updated', ['faculty_id' => 10, 'term_id' => (int) $current['id'], 'duties' => [$d]]);
        }
        $bad[] = $fmEvent('duty.updated', ['faculty_id' => 10, 'term_id' => 4242, 'duties' => []]);
        $run = schedFmConsume();
        schedDbForget();
        return [array_column($run, 'status'), schedCheckDataDb()['teachers'][10]['availability'], $before, count($openOf('faculty_unavailable', 'e.faculty_id = 10')),
                array_map(static fn(int $id): string => (string) $delivery($id)['last_error'], $bad), schedDbFacultyDutyRows()[10] ?? null];
    },
    static fn($r): bool => $r[0] === ['done', 'failed', 'failed', 'failed', 'failed', 'failed']
        && $r[1] === [[$weekAll, '00:00', '24:00', 'available'], [[7], '08:00', '09:00', 'unavailable']] && $r[3] === $r[2]
        && $r[4] === ['duty 1: day must be 1 (Monday) to 7 (Sunday).', 'duty 1: end must be after start.', 'duty 1: start is missing or not a time (HH:MM).',
                      'duty 1: type is missing or longer than 60 characters.', 'Term 4242 is not in Class Scheduling.']
        && $r[5] === [[[7], '08:00', '09:00', 'Office hours']]);

// ---------------------------------------------------------------- API phase, slice 3: the live checks as server calls
// (live-check.php: schedLiveRowCheck() for P11's Edit Assignment, schedLiveSpecialCheck() for P13)

// P11: the server's lines equal the page's own check (schedCheckCandidate() on the sample, with
// the loads of the slice 2 comparison) for every subject of every section the Academic Officer
// can change, with each teacher, time block and room the Edit modal offers, one at a time.
$as('academic_officer', $officer);
$rowDiff = '';
$rowCases = 0;
$sampleRowOf = [];
foreach ($checkSample['rows'] as $r) {
    $sampleRowOf[$r['section'] . '|' . $r['subject']] = $r;
}
foreach (schedSectionRows() as $code => $secRow) {
    if ($secRow['status'] === 'approved') {
        continue;
    }
    $sec = schedSectionLocked($code, false);
    $codes = array_column(schedDbRows(
        'SELECT DISTINCT s.code FROM scheduling_section_subjects ss JOIN scheduling_subjects s ON s.id = ss.subject_id WHERE ss.section_id = ? ORDER BY s.code',
        [(int) $sec['id']]), 'code');
    foreach ($codes as $subject) {
        $ss = schedSectionSubjectOf($sec, $subject);
        $row = $sampleRowOf["$code|$subject"] ?? null;
        if ($row !== null && $row['is_locked']) {
            continue;
        }
        $tIds = array_keys(array_filter($checkSample['teachers'], static fn(array $t): bool => $t['active'] && in_array($subject, $t['subjects'], true)));
        $bLabels = array_keys(array_filter($checkSample['blocks'], static fn(array $b): bool => $b['is_active'] && schedBlockFits($b, $ss)));
        $rCodes = array_keys(array_filter($checkSample['rooms'], static fn(array $x): bool => $x['room_type'] === $ss['room_type']));
        if ($row !== null && !in_array($row['room'], $rCodes, true)) {
            $rCodes[] = $row['room'];
        }
        if ($tIds === [] || $bLabels === [] || $rCodes === []) {
            continue;
        }
        $base = $row !== null ? [$row['teacher_id'], $row['block'], $row['room']] : [$tIds[0], $bLabels[0], $rCodes[0]];
        $tries = [$base];
        foreach ($tIds as $t) { $tries[] = [$t, $base[1], $base[2]]; }
        foreach ($bLabels as $b) { $tries[] = [$base[0], $b, $base[2]]; }
        foreach ($rCodes as $x) { $tries[] = [$base[0], $base[1], $x]; }
        foreach (array_unique($tries, SORT_REGULAR) as [$t, $b, $x]) {
            $rowCases++;
            try {
                $server = schedLiveRowCheck(['section' => $code, 'subject' => $subject, 'teacher_id' => (string) $t, 'block' => $b, 'room' => $x]);
            } catch (SchedInputError $e) {
                $server = 'refused: ' . $e->getMessage();
            }
            $page = schedCheckCandidate($checkSample, ['section' => $code, 'subject' => $subject,
                'units' => $row['units'] ?? (float) schedSubjects()[$subject]['units'], 'students' => (int) $secRow['max_students'],
                'teacher_id' => $t, 'room' => $x, 'block' => $b], $row['id'] ?? null, $row['teacher_id'] ?? null);
            if ($server !== $page && $rowDiff === '') {
                $rowDiff = "$code $subject with teacher $t, $b, $x: page " . json_encode($page, JSON_UNESCAPED_UNICODE)
                    . ' vs server ' . json_encode($server, JSON_UNESCAPED_UNICODE);
            }
        }
    }
}
$_SESSION = [];
$say($rowDiff === '' && $rowCases > 0, "schedLiveRowCheck() (P11 live check on the server) gives the page's lines ($rowCases cases)", $rowDiff);

$act('P11 live check on the server: a class another user saved after the page opened is seen; the check writes nothing',
    static function () use ($as, $ana, $pick, $clashRow, $revision): array {
        $as('staff', $ana);
        $in = $pick($clashRow['section'], $clashRow['subject']);
        $entry = static fn(): ?array => schedDbRow('SELECT faculty_id, room_id FROM scheduling_schedule_entries WHERE id = ?', [$clashRow['id']]);
        $was = [$revision(), $entry()];
        $before = schedLiveRowCheck($in);
        $written = [$revision(), $entry()] !== $was;
        // Another user moves a class of another section into the same room at the same time.
        $data = schedCheckDataDb();
        $moved = array_values(array_filter($data['rows'], static fn(array $r): bool => $r['section'] !== $in['section']))[0];
        $block = $data['blocks'][$in['block']];
        schedDbExec('UPDATE scheduling_schedule_entries SET room_id = ? WHERE id = ?', [$data['rooms'][$in['room']]['id'], $moved['id']]);
        schedDbExec('DELETE FROM scheduling_schedule_entry_meetings WHERE entry_id = ?', [$moved['id']]);
        foreach ($block['days'] as $d) {
            schedDbInsert('scheduling_schedule_entry_meetings', ['entry_id' => $moved['id'], 'time_block_id' => $block['id'], 'day_of_week' => $d]);
        }
        schedDbForget();
        return [schedCheckWorst($before)['status'], $written, schedLiveRowCheck($in),
                ['Room', 'hard', $in['room'] . ' is used by ' . $moved['section'] . ' (' . $moved['subject'] . ') at that time']];
    },
    static fn($r): bool => is_array($r) && $r[0] === 'ok' && $r[1] === false && in_array($r[3], $r[2], true));
$act('P11 live check on the server: a section of another Staff member is refused, as Save refuses it',
    static function () use ($as, $ana, $other) {
        $as('staff', $ana);
        $row = array_values(array_filter(schedScheduleRows(), static fn(array $r): bool => $r['section'] === $other))[0];
        return schedLiveRowCheck(['section' => $other, 'subject' => $row['subject'], 'teacher_id' => (string) $row['teacher_id'], 'block' => $row['block'], 'room' => $row['room']]);
    },
    $refused($other . ' is assigned to another Staff member'));
$act('P11 live check on the server: a locked row is refused',
    static function () use ($as, $officer, $lockedRow) {
        $as('academic_officer', $officer);
        return schedLiveRowCheck(['section' => $lockedRow['section'], 'subject' => $lockedRow['subject'], 'teacher_id' => (string) $lockedRow['teacher_id'],
                                  'block' => $lockedRow['block'], 'room' => $lockedRow['room']]);
    },
    $refused($lockedRow['section'] . ' ' . $lockedRow['subject'] . ' is locked'));
$act('P11 live check on the server: a teacher on leave is refused with the reason',
    static function () use ($as, $ana, $pick, $clashRow) {
        $as('staff', $ana);
        $in = $pick($clashRow['section'], $clashRow['subject']);
        schedDbExec("UPDATE scheduling_faculty SET status = 'on_leave' WHERE id = ?", [(int) $in['teacher_id']]);
        return schedLiveRowCheck($in);
    },
    static fn($r): bool => is_string($r) && str_starts_with($r, 'refused: ') && str_ends_with($r, ' is on leave: choose another teacher.'));
$act('P11 live check on the server: a published schedule is refused',
    static function () use ($as, $officer, $clashRow) {
        $as('academic_officer', $officer);
        schedDbExec("UPDATE scheduling_schedules SET status = 'published', published_at = NOW() WHERE id = ?", [schedDbScheduleId()]);
        return schedLiveRowCheck(['section' => $clashRow['section'], 'subject' => $clashRow['subject'], 'teacher_id' => (string) $clashRow['teacher_id'],
                                  'block' => $clashRow['block'], 'room' => $clashRow['room']]);
    },
    $refused('The schedule is published'));
$_SESSION = [];

// P13: the server's lines equal the page's check (schedSpecialClassCheck() on the sample, with the
// adjustments of the step 3 comparison) for every request with each teacher, time block, room and
// date in turn, the form's fields posted as the page posts them.
$specialLiveDiff = '';
$specialLiveCases = 0;
foreach ($adjCtx['specials'] as $sc) {
    $tries = [[$sc['teacher_id'], $sc['block'], $sc['room'], $sc['date']]];
    foreach ($adjCtx['teachers'] as $tid => $t) {
        if ($t['active']) { $tries[] = [$tid, $sc['block'], $sc['room'], $sc['date']]; }
    }
    foreach ($adjCtx['blocks'] as $label => $b) {
        if ((int) $b['is_active'] === 1) { $tries[] = [$sc['teacher_id'], (string) $label, $sc['room'], $sc['date']]; }
    }
    foreach (array_keys($adjCtx['rooms']) as $code) { $tries[] = [$sc['teacher_id'], $sc['block'], (string) $code, $sc['date']]; }
    foreach ([null, '2026-08-27'] as $date) { $tries[] = [$sc['teacher_id'], $sc['block'], $sc['room'], $date]; }
    foreach (array_unique($tries, SORT_REGULAR) as [$tid, $b, $room, $date]) {
        $specialLiveCases++;
        $in = ['kind' => $sc['kind'], 'subject' => $sc['subject'], 'group' => $sc['group'], 'students' => (string) $sc['students'], 'teacher' => (string) $tid,
               'room' => $room, 'block' => $b, 'meets' => $date === null ? 'weekly' : 'once', 'date' => $date ?? '', 'request' => (string) $sc['id']];
        try {
            $server = schedLiveSpecialCheck($in);
        } catch (SchedInputError $e) {
            $server = 'refused: ' . $e->getMessage();
        }
        $page = schedSpecialClassCheck(['teacher_id' => $tid, 'block' => $b, 'room' => $room, 'date' => $date] + $sc, $sc['id'], $adjCtx);
        if ($server !== $page && $specialLiveDiff === '') {
            $specialLiveDiff = "request {$sc['id']} with teacher $tid, $b, $room, " . ($date ?? 'weekly') . ': page '
                . json_encode($page, JSON_UNESCAPED_UNICODE) . ' vs server ' . json_encode($server, JSON_UNESCAPED_UNICODE);
        }
    }
}
$say($specialLiveDiff === '' && $specialLiveCases > 0, "schedLiveSpecialCheck() (P13 live check on the server) gives the page's lines ($specialLiveCases cases)", $specialLiveDiff);

$act('P13 live check on the server: the Date line until a date is chosen, the Check line until the form is complete, refusals for an unknown teacher, room or block',
    static function () use ($specialIn): array {
        $out = [];
        foreach ([['meets' => 'once', 'date' => ''], ['teacher' => ''], ['teacher' => '9999'], ['room' => 'NOPE-1'], ['block' => 'NOPE']] as $over) {
            try {
                $out[] = array_column(schedLiveSpecialCheck($specialIn($over))['lines'], 'text', 'label');
            } catch (SchedInputError $e) {
                $out[] = $e->getMessage();
            }
        }
        return $out;
    },
    static fn($r): bool => $r === [['Date' => 'Choose the date of the class.'], ['Check' => 'Choose a subject, teacher, time block and room to run the check.'],
                                   'Choose a teacher.', 'Choose a room.', 'Choose a time block.']);
$act('P13 live check on the server: a teacher on leave is refused with the reason',
    static function () use ($specialIn) {
        schedDbExec("UPDATE scheduling_faculty SET status = 'on_leave' WHERE id = 3");
        return schedLiveSpecialCheck($specialIn());
    },
    static fn($r): bool => is_string($r) && str_starts_with($r, 'refused: ') && str_ends_with($r, ' is on leave: choose another teacher.'));
$act('P13 live check on the server: a special class the Academic Officer added after the page opened is seen',
    static function () use ($as, $officer, $cleanSpecial): array {
        $as('academic_officer', $officer);
        $in = $cleanSpecial();
        $before = schedLiveSpecialCheck($in)['hard'];
        schedActSpecialSubmit($in);   // approved and added at once
        $after = schedLiveSpecialCheck($in);
        return [$before, $after['hard'], array_values(array_filter($after['lines'], static fn(array $l): bool => $l['label'] === 'Teacher'))[0] ?? null];
    },
    static fn($r): bool => is_array($r) && $r[0] === 0 && $r[1] > 0 && $r[2]['status'] === 'hard' && str_contains($r[2]['text'], 'already teaches IT311'));
$_SESSION = [];

// ---------------------------------------------------------------- API phase, slice 4: the job worker
// (includes/worker.php: the events, jobs that stopped, the queued jobs; the Auto-Assign search)

require_once __DIR__ . '/../includes/worker.php';
$jobOf = static fn(int $id): ?array => schedDbRow(
    'SELECT status, result_status, result_payload, failure_reason, started_at, finished_at FROM scheduling_solver_jobs WHERE id = ?', [$id]);
$newestJob = static fn(string $type): int => (int) schedDbRow('SELECT MAX(id) AS id FROM scheduling_solver_jobs WHERE job_type = ?', [$type])['id'];
$noticeOf = static fn(int $user, string $title): ?array => schedDbRow(
    'SELECT category, message, link_url FROM scheduling_notifications WHERE recipient_user_id = ? AND title = ? ORDER BY id DESC LIMIT 1', [$user, $title]);
/** The rows of the working version: id => [section, subject, teacher, room, block, locked]. */
$versionRows = static function (): array {
    $out = [];
    foreach (schedCheckDataDb()['rows'] as $id => $r) {
        $out[$id] = [$r['section'], $r['subject'], $r['teacher_id'], $r['room'], $r['block'], $r['is_locked']];
    }
    return $out;
};
/** Open hard conflicts on the unlocked rows of the sections. */
$hardIn = static fn(array $codes): array => array_map(static fn(array $r): string => $r['code'] . ' ' . $r['subject'] . ' ' . $r['conflict_type_code'], schedDbRows(
    "SELECT sec.code, s.code AS subject, c.conflict_type_code
       FROM scheduling_conflicts c
       JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
       JOIN scheduling_schedule_entries e ON e.id = c.entry_id
       JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
       JOIN scheduling_sections sec ON sec.id = ss.section_id
       JOIN scheduling_subjects s ON s.id = ss.subject_id
      WHERE e.schedule_id = ? AND e.is_locked = 0 AND c.status = 'open' AND t.severity = 'hard'
        AND sec.code IN (" . implode(', ', array_fill(0, count($codes), '?')) . ')', array_merge([schedDbScheduleId()], $codes)));
/** Runs the job as the worker does (no one signed in), then signs the officer in again. */
$runJob = static function (int $job) use ($as, $officer): array {
    $_SESSION = [];
    $r = schedRunJob($job);
    $as('academic_officer', $officer);
    schedDbForget();
    return $r;
};
$autoSections = array_values(array_unique(['BSIT-41006', 'BSIT-41008', 'BSIT-42001', 'BSIT-42005', $clashRow['section']]));
$act('Worker, Auto-Assign (P11): the proposal fills or fixes the sections; every row is accepted (each checked again) and the sections have no hard conflict left; locked rows and other sections stay',
    static function () use ($as, $officer, $autoSections, $versionRows, $hardIn, $runJob, $newestJob, $jobOf, $noticeOf, $userId): array {
        $as('academic_officer', $officer);
        $hardBefore = $hardIn($autoSections);
        schedActStartAutoAssign(['sections' => $autoSections]);
        $job = $newestJob('auto_assign');
        $before = $versionRows();
        $run = $runJob($job);
        $p = json_decode((string) $jobOf($job)['result_payload'], true);
        $proposal = schedDbAutoAssignProposal();
        $accept = array_keys(array_filter($proposal['rows'], static fn(array $r): bool => $r[5] !== 'locked'));
        $msg = schedActAcceptProposal(['job_id' => (string) $job, 'accept' => array_map('strval', $accept)])['message'];
        schedDbForget();
        $after = $versionRows();
        $moved = [];
        foreach ($before as $id => $r) {
            if ((!in_array($r[0], $autoSections, true) || $r[5]) && ($after[$id] ?? null) !== $r) {
                $moved[] = $r[0] . ' ' . $r[1];
            }
        }
        $missing = [];
        foreach ($autoSections as $code) {
            foreach (schedSectionMissing((int) schedSectionLocked($code, false)['id']) as $s) {
                $missing[] = $code . ' ' . $s;
            }
        }
        sort($missing);
        $unplaced = array_map(static fn(array $u): string => $u['section'] . ' ' . $u['subject'], $p['unplaced']);
        sort($unplaced);
        $shown = $proposal['unplaced'] === array_map(static fn(array $u): array => [$u['section'], $u['subject'], $u['reason']], $p['unplaced'])
            && !array_filter($proposal['unplaced'], static fn(array $u): bool => $u[2] === '');
        return ['run' => $run['status'], 'proposal_job' => $proposal['job_id'] === $job, 'shown' => $shown, 'proposed' => $p['proposed'], 'rows' => count($accept),
                'locked' => $p['locked_kept'], 'locked_listed' => count($proposal['rows']) - count($accept), 'total' => $p['rows_total'],
                'msg' => $msg, 'moved' => $moved, 'missing' => $missing, 'unplaced' => $unplaced, 'hard_before' => count($hardBefore),
                'hard_after' => $hardIn($autoSections), 'notice' => $noticeOf($userId[$officer], 'Auto-Assign job #' . $job . ' finished'),
                'status' => $jobOf($job)['result_status']];
    },
    static fn($r): bool => is_array($r) && $r['run'] === 'done' && $r['proposal_job'] && $r['shown'] && $r['proposed'] > 0 && $r['rows'] === $r['proposed']
        && $r['locked'] > 0 && $r['locked_listed'] === $r['locked'] && $r['total'] >= $r['proposed'] + $r['locked']
        && $r['msg'] === $r['proposed'] . ' proposal rows written.' && $r['moved'] === [] && $r['missing'] === $r['unplaced']
        && $r['hard_before'] > 0 && $r['hard_after'] === [] && $r['status'] === ($r['unplaced'] === [] ? 'feasible' : 'infeasible')
        && $r['notice'] !== null && $r['notice']['category'] === 'system' && str_starts_with($r['notice']['message'], $r['proposed'] . ' rows proposed for '));
$act('Worker, Auto-Assign (P12, teachers only): only subjects with no row get one, each with a teacher of the department; no other row moves',
    static function () use ($as, $officer, $versionRows, $runJob, $newestJob, $jobOf): array {
        $as('academic_officer', $officer);
        schedActAutoAssignTeachers(['dept' => 'College of Computer Studies']);
        $job = $newestJob('auto_assign');
        $before = $versionRows();
        $had = array_flip(array_map(static fn(array $r): string => $r[0] . ' ' . $r[1], $before));
        $dept = array_map('intval', array_column(schedDbRows(
            "SELECT f.id FROM scheduling_faculty f JOIN scheduling_departments d ON d.id = f.department_id WHERE d.name = 'College of Computer Studies'"), 'id'));
        $run = $runJob($job);
        $p = json_decode((string) $jobOf($job)['result_payload'], true);
        $proposal = schedDbAutoAssignProposal();
        $bad = [];
        foreach ($proposal['rows'] as [$sec, $sub, $tid, , , $result]) {
            if ($result !== 'locked' && (isset($had[$sec . ' ' . $sub]) || !in_array($tid, $dept, true))) {
                $bad[] = $sec . ' ' . $sub;
            }
        }
        $accept = array_keys(array_filter($proposal['rows'], static fn(array $r): bool => $r[5] !== 'locked'));
        $msg = schedActAcceptProposal(['job_id' => (string) $job, 'accept' => array_map('strval', $accept)])['message'];
        schedDbForget();
        $after = $versionRows();
        $changed = array_keys(array_filter($before, static fn(array $r, int $id): bool => ($after[$id] ?? null) !== $r, ARRAY_FILTER_USE_BOTH));
        return [$run['status'], $p['scope'], count($accept), $bad, $msg, $changed];
    },
    static fn($r): bool => is_array($r) && $r[0] === 'done' && $r[1] === 'teachers' && $r[2] > 0 && $r[3] === []
        && $r[4] === $r[2] . ' proposal rows written.' && $r[5] === []);
$act('Worker, Auto-Assign: a subject no active teacher can take is left out with the reason; the job still finishes (infeasible) and the notice says so',
    static function () use ($as, $officer, $runJob, $newestJob, $jobOf, $noticeOf, $userId): array {
        $as('academic_officer', $officer);
        schedDbExec("UPDATE scheduling_faculty SET status = 'on_leave' WHERE id IN (
            SELECT q.faculty_id FROM scheduling_faculty_qualifications q JOIN scheduling_subjects s ON s.id = q.subject_id WHERE s.code = 'IT301')");
        schedActStartAutoAssign(['sections' => ['BSIT-41006']]);
        $job = $newestJob('auto_assign');
        $run = $runJob($job);
        $j = $jobOf($job);
        $p = json_decode((string) $j['result_payload'], true);
        return [$run['status'], $j['result_status'], $p['unplaced'], (string) $j['failure_reason'],
                $noticeOf($userId[$officer], 'Auto-Assign job #' . $job . ' finished')['message'] ?? ''];
    },
    static fn($r): bool => is_array($r) && $r[0] === 'done' && $r[1] === 'infeasible'
        && in_array(['section' => 'BSIT-41006', 'subject' => 'IT301', 'reason' => 'no active teacher is qualified for IT301'], $r[2], true)
        && str_contains($r[3], 'could not be placed: ') && str_contains($r[4], 'BSIT-41006 IT301 (no active teacher is qualified for IT301)'));
$act('Worker, exam job (P14): the job finishes with the timetable of its settings, P14 shows it, and the officer gets a notice',
    static function () use ($as, $officer, $examIn, $runJob, $newestJob, $jobOf, $noticeOf, $userId): array {
        $as('academic_officer', $officer);
        schedActGenerateExams($examIn());
        $job = $newestJob('exam_timetable');
        $run = $runJob($job);
        $j = $jobOf($job);
        $t = schedExamTimetable(schedExamSettings('prelim', json_decode((string) schedDbRow('SELECT settings_json FROM scheduling_solver_jobs WHERE id = ?', [$job])['settings_json'], true)));
        return [$run['status'], $j['result_status'], json_decode((string) $j['result_payload'], true), count($t['exams']), $t['sittings'], $t['unplaced'],
                schedDbExamJob()['job_id'] ?? null, $job, $noticeOf($userId[$officer], 'Exam job #' . $job . ' finished')];
    },
    static fn($r): bool => is_array($r) && $r[0] === 'done' && $r[1] === ($r[5] === [] ? 'feasible' : 'infeasible')
        && $r[2] === ['exams' => $r[3], 'sittings' => $r[4], 'unplaced' => $r[5], 'on' => 'draft'] && $r[6] === $r[7]
        && $r[8] !== null && $r[8]['category'] === 'exam' && str_starts_with($r[8]['message'], 'The Prelim timetable is ready (a trial on the draft): ' . $r[3] . ' exams'));
$act('Worker, training job (P26): failed with the reason (no training service yet); whoever started it is told',
    static function () use ($officer, $userId, $runJob, $jobOf, $noticeOf): array {
        $job = schedDbInsert('scheduling_solver_jobs', ['job_type' => 'ai_training', 'model_key' => 'demand', 'status' => 'queued', 'input_revision' => 0,
            'settings_json' => '{"method":"gradient_boosting"}', 'requested_by' => $userId[$officer], 'created_at' => schedStamp()]);
        $run = $runJob($job);
        return [$run['status'], $jobOf($job), $noticeOf($userId[$officer], 'Training job #' . $job . ' could not finish')];
    },
    static fn($r): bool => is_array($r) && $r[0] === 'failed' && $r[1]['status'] === 'failed' && $r[1]['result_payload'] === null
        && str_starts_with((string) $r[1]['failure_reason'], 'Training needs the Python training service') && $r[1]['finished_at'] !== null
        && $r[2] !== null && $r[2]['category'] === 'system' && str_ends_with((string) $r[2]['link_url'], 'ai-model-training.php?model=demand'));
$act('Worker: a job running for more than 15 minutes is failed and its owner told; a newer one keeps running; a job no longer queued is skipped',
    static function () use ($officer, $userId, $jobOf, $noticeOf): array {
        $period = (int) schedDbRow("SELECT id FROM scheduling_exam_periods WHERE term_id = ? AND period = 'prelim'", [schedDbTermId()])['id'];
        $job = static fn(string $status, ?string $started): int => schedDbInsert('scheduling_solver_jobs', ['job_type' => 'exam_timetable',
            'exam_period_id' => $period, 'status' => $status, 'input_revision' => 0, 'requested_by' => $userId[$officer],
            'created_at' => date('Y-m-d H:i:s', strtotime(schedStamp()) - 3600), 'started_at' => $started]);
        $old = $job('running', date('Y-m-d H:i:s', strtotime(schedStamp()) - 16 * 60));
        $new = $job('running', date('Y-m-d H:i:s', strtotime(schedStamp()) - 5 * 60));
        $gone = $job('failed', null);
        $_SESSION = [];
        $timedOut = schedJobTimeouts();
        $skip = schedRunJob($gone);
        return [array_column($timedOut, 'id'), $jobOf($old)['status'], $jobOf($new)['status'], $skip['status'], $jobOf($gone)['status'],
                $noticeOf($userId[$officer], 'Exam job #' . $old . ' could not finish')['message'] ?? null, $old];
    },
    static fn($r): bool => is_array($r) && $r[0] === [$r[6]] && $r[1] === 'failed' && $r[2] === 'running' && $r[3] === 'skipped' && $r[4] === 'failed'
        && $r[5] === 'The job stopped before it finished (no result after 15 minutes). Start it again.');
$act('Worker pass: the waiting Faculty Management events, then the queued jobs',
    static function () use ($as, $officer, $examIn, $fmEvent, $current): array {
        $as('academic_officer', $officer);
        schedActGenerateExams($examIn());
        $event = $fmEvent('duty.updated', ['faculty_id' => 10, 'term_id' => (int) $current['id'], 'duties' => []]);
        $_SESSION = [];
        $run = schedWorkerPass();
        return [array_column($run['events'], 'status', 'id'), array_column($run['jobs'], 'status', 'type'), $event,
                schedDbRow("SELECT COUNT(*) AS n FROM scheduling_solver_jobs WHERE status IN ('queued', 'running')")['n']];
    },
    static fn($r): bool => is_array($r) && $r[0] === [$r[2] => 'done'] && $r[1] === ['exam_timetable' => 'done'] && (int) $r[3] === 0);
$_SESSION = [];

// ---------------------------------------------------------------- API phase, slice 5: e-mail of the notices
// (includes/notices.php: the waiting e-mails, with a sender that keeps what it is given; the deadline reminders)

/** A sender that keeps each e-mail in $sent and answers with $answers in turn (then ok). */
$fakeSend = static function (array &$sent, array $answers = []): callable {
    return static function (string $to, string $subject, string $html, string $text) use (&$sent, &$answers): array {
        $sent[] = ['to' => $to, 'subject' => $subject, 'html' => $html, 'text' => $text];
        return array_shift($answers) ?? ['ok' => true, 'error' => ''];
    };
};
/** Only the e-mails a check makes wait. */
$onlyMail = static fn() => schedDbExec("UPDATE scheduling_notifications SET email_status = 'not_required' WHERE email_status = 'pending'");
$newNotice = static function (int $user, string $title): int {
    schedNotifyUsers([$user], 'publish', $title, 'Body of ' . $title . '.', schedModuleUrl('pages/publish-schedule.php'), true);
    return (int) schedDbRow('SELECT MAX(id) AS id FROM scheduling_notifications')['id'];
};
$mailRow = static fn(int $id): ?array => schedDbRow(
    'SELECT email_status, email_attempts, email_error, emailed_at IS NOT NULL AS emailed FROM scheduling_notifications WHERE id = ?', [$id]);
$officerUser = $userId[$officer];
$staffUser5 = $userId['Ana Cruz'];

$say((static function (): bool {
    $before = getenv('SMS2_APP_URL');
    putenv('SMS2_APP_URL=https://sms2.example.test/');
    $set = [schedMailLink('/sms2/modules/scheduling/index.php'), schedMailLink('https://other.example.test/x'), schedMailLink(null), schedMailLink('')];
    putenv('SMS2_APP_URL=not a url');
    $bad = schedMailLink('/x');
    $before === false ? putenv('SMS2_APP_URL') : putenv('SMS2_APP_URL=' . $before);
    return $set === ['https://sms2.example.test/sms2/modules/scheduling/index.php', 'https://other.example.test/x', null, null]
        && $bad === 'http://localhost/x';
})(), 'E-mail links: the site address (SMS2_APP_URL) + the notice link; a full link stays; a bad address falls back to http://localhost');

$act('E-mail (slice 5): a waiting notice goes through the mailer to the account address, with its title, message and full link; it is marked sent',
    static function () use ($onlyMail, $newNotice, $mailRow, $fakeSend, $officerUser): array {
        $onlyMail();
        $id = $newNotice($officerUser, 'Schedule is published');
        $sent = [];
        $items = schedMailPending(30, $fakeSend($sent));
        return [$items, $sent, $mailRow($id), $id, schedDbRow('SELECT email FROM users WHERE id = ?', [$officerUser])['email'],
                schedMailLink(schedModuleUrl('pages/publish-schedule.php'))];
    },
    static fn($r): bool => is_array($r) && $r[0] === [['id' => $r[3], 'status' => 'sent', 'note' => 'to user #' . $officerUser . ': Schedule is published']]
        && count($r[1]) === 1 && $r[1][0]['to'] === $r[4] && $r[1][0]['subject'] === 'Class Schedule: Schedule is published'
        && str_contains($r[1][0]['text'], 'Body of Schedule is published.') && str_contains($r[1][0]['text'], 'Open in SMS 2: ' . $r[5])
        && str_contains($r[1][0]['html'], 'href="' . htmlspecialchars($r[5], ENT_QUOTES) . '"') && str_starts_with($r[5], 'http')
        && $r[2] == ['email_status' => 'sent', 'email_attempts' => 0, 'email_error' => null, 'emailed' => 1]);
$act('E-mail: a send the server refuses is tried again on the next pass, and failed after the third',
    static function () use ($onlyMail, $newNotice, $mailRow, $fakeSend, $officerUser): array {
        $onlyMail();
        $id = $newNotice($officerUser, 'Retry me');
        $sent = [];
        $no = ['ok' => false, 'error' => 'Unexpected SMTP response: 550 mailbox unavailable'];
        $send = $fakeSend($sent, [$no, $no, $no]);
        $out = [];
        for ($i = 0; $i < 4; $i++) {
            $out[] = array_column(schedMailPending(30, $send), 'status');
            $out[] = $mailRow($id)['email_attempts'];
        }
        return [$out, count($sent), $mailRow($id)];
    },
    static fn($r): bool => is_array($r) && $r[0] == [['retry'], 1, ['retry'], 2, ['failed'], 3, [], 3] && $r[1] === 3
        && $r[2]['email_status'] === 'failed' && $r[2]['email_error'] === 'Unexpected SMTP response: 550 mailbox unavailable' && !$r[2]['emailed']);
$act('E-mail: when the server cannot be reached the pass stops, nothing counts against the e-mails, and the next pass sends them',
    static function () use ($onlyMail, $newNotice, $mailRow, $fakeSend, $officerUser, $staffUser5): array {
        $onlyMail();
        $a = $newNotice($officerUser, 'First');
        $b = $newNotice($staffUser5, 'Second');
        $sent = [];
        $first = schedMailPending(30, $fakeSend($sent, [['ok' => false, 'error' => 'SMTP connect failed: Connection refused (111)']]));
        $rows = [$mailRow($a), $mailRow($b)];
        $sent2 = [];
        $second = array_column(schedMailPending(30, $fakeSend($sent2)), 'status', 'id');
        return [array_column($first, 'status', 'id'), count($sent), $rows, $second, [$a, $b]];
    },
    static fn($r): bool => is_array($r) && $r[0] === [$r[4][0] => 'retry'] && $r[1] === 1
        && $r[2][0]['email_status'] === 'pending' && (int) $r[2][0]['email_attempts'] === 0 && str_starts_with((string) $r[2][0]['email_error'], 'SMTP connect failed')
        && $r[2][1]['email_status'] === 'pending' && $r[2][1]['email_error'] === null
        && $r[3] === [$r[4][0] => 'sent', $r[4][1] => 'sent']);
$act('E-mail: no valid address, an account no longer active and an e-mail older than 7 days fail without a send',
    static function () use ($onlyMail, $newNotice, $mailRow, $fakeSend, $officerUser, $staffUser5): array {
        $onlyMail();
        $noAddress = $newNotice($officerUser, 'No address');
        $inactive = $newNotice($staffUser5, 'Inactive');
        $old = $newNotice($staffUser5, 'Old');
        schedDbExec("UPDATE users SET email = 'not-an-address' WHERE id = ?", [$officerUser]);
        schedDbExec("UPDATE users SET status = 'inactive' WHERE id = ?", [$staffUser5]);
        schedDbExec('UPDATE scheduling_notifications SET created_at = NOW() - INTERVAL 8 DAY WHERE id = ?', [$old]);
        $sent = [];
        $items = array_column(schedMailPending(30, $fakeSend($sent)), 'note', 'id');
        return [$items, count($sent), $mailRow($noAddress)['email_status'], $mailRow($inactive)['email_status'], $mailRow($old), [$noAddress, $inactive, $old]];
    },
    static fn($r): bool => is_array($r) && $r[1] === 0 && $r[2] === 'failed' && $r[3] === 'failed'
        && $r[4]['email_status'] === 'failed' && $r[4]['email_error'] === 'Not sent within 7 days.'
        && $r[0] === [$r[5][2] => 'Not sent within 7 days.', $r[5][0] => 'User #' . $officerUser . ' has no valid e-mail address.',
                       $r[5][1] => 'The account of user #' . $staffUser5 . ' is not active.']);
$act('E-mail: while SMTP is not set up (System Settings) the e-mails wait and are not tried',
    static function () use ($onlyMail, $newNotice, $mailRow, $officerUser): array {
        $onlyMail();
        $id = $newNotice($officerUser, 'Waiting');
        return [schedMailReady(), schedMailPending(), $mailRow($id)['email_status']];
    },
    static fn($r): bool => is_array($r) && $r[0] === false && $r[2] === 'pending'
        && $r[1] === [['id' => 0, 'status' => 'waiting', 'note' => 'E-mail is not set up (System Settings → Notifications / Email): 1 e-mail waits.']]);

/** The notices of a deadline reminder: user => [title, message, email_status, link ends with the page]. */
$reminderRows = static fn(string $title): array => array_column(array_map(static fn(array $n): array => [
    (int) $n['recipient_user_id'], [$n['message'], $n['email_status'], (string) $n['link_url']]], schedDbRows(
    "SELECT recipient_user_id, message, email_status, link_url FROM scheduling_notifications WHERE category = 'deadline' AND title = ? ORDER BY recipient_user_id",
    [$title])), 1, 0);
$setDeadline = static function (string $type, string $date) use ($current): void {
    schedDbExec('UPDATE scheduling_term_deadlines SET due_date = ? WHERE term_id = ? AND deadline_type = ?', [$date, (int) $current['id'], $type]);
    schedDbForget();
};
$act('Deadline reminders: 3 or 2 days before and on the last day, by e-mail, only to whoever still has work left; not twice for the same date',
    static function () use ($setDeadline, $reminderRows, $teacherUser, $userId, $count): array {
        // Today is 20 Jul (the sample). Setup data is done (no reminder); teacher 1's form goes back to draft.
        $setDeadline('setup_data', '2026-07-22');
        $setDeadline('faculty_availability', '2026-07-22');
        $setDeadline('staff_drafts', '2026-07-21');
        $setDeadline('officer_review', '2026-07-20');
        $setDeadline('publishing', '2026-07-23');
        schedDbExec("UPDATE scheduling_availability_submissions SET status = 'draft' WHERE faculty_id = 1");
        $first = schedDeadlineReminders();
        $again = schedDeadlineReminders();
        // Faculty: each teacher with a login and no submitted form.
        $faculty = [];
        foreach ($teacherUser as $tid => $uid) {
            if ($tid === 1 || !isset(schedAvailabilitySubmissionRows()[$tid])) {
                $faculty[$uid] = ['Faculty availability closes Wed, 22 Jul (in 2 days). Your availability and preferences are not submitted yet.', 'pending'];
            }
        }
        ksort($faculty);
        // Staff: their sections not submitted (draft, not started, returned).
        $open = [];
        foreach (schedSectionRows() as $code => $s) {
            if (in_array($s['status'], ['draft', 'not_started', 'returned'], true) && $s['assigned_to'] !== null) {
                $open[$userId[$s['assigned_to']]][] = $code;
            }
        }
        $staff = [];
        foreach ($reminderRows('Deadline tomorrow: Section drafts submitted') as $uid => [$message, $mail, $link]) {
            $staff[$uid] = [$mail, (int) preg_replace('/^.*\(tomorrow\)\. (\d+) of your sections.*$/', '$1', $message),
                            str_starts_with($message, 'Section drafts submitted closes Tue, 21 Jul (tomorrow). '), str_ends_with($link, 'pages/section-assignment-tool.php')];
        }
        $expectStaff = array_map(static fn(array $codes): array => ['pending', count($codes), true, true], $open);
        ksort($expectStaff);
        ksort($staff);
        $officers = $count("SELECT COUNT(*) AS n FROM users WHERE status = 'active' AND role_key = 'academic_officer'");
        $waiting = count(array_filter(schedSectionRows(), static fn(array $s): bool => $s['status'] === 'submitted'));
        $special = count(array_filter(schedSpecialClasses(), static fn(array $s): bool => $s['status'] === 'submitted'));
        $review = array_values(array_unique(array_map(static fn(array $n): string => $n[0], $reminderRows('Deadline today: Review & approval'))));
        // A deadline moved to another date reminds again; a schedule already published is not reminded.
        $setDeadline('officer_review', '2026-07-21');
        schedDbExec("UPDATE scheduling_schedules SET status = 'published', published_at = ? WHERE id = ?", [schedStamp(), schedDbScheduleId()]);
        $setDeadline('publishing', '2026-07-22');
        $moved = schedDeadlineReminders();
        return [
            'first' => array_column($first, 'title', 'type'), 'counts' => array_column($first, 'users', 'type'), 'again' => $again,
            'faculty' => array_map(static fn(array $n): array => [$n[0], $n[1]], $reminderRows('Deadline reminder: Faculty availability')), 'expect_faculty' => $faculty,
            'staff' => $staff, 'expect_staff' => $expectStaff, 'officers' => $officers,
            'review' => $review, 'expect_review' => [$waiting . ' section' . ($waiting === 1 ? '' : 's') . ' and ' . $special . ' special class request' . ($special === 1 ? '' : 's')],
            'publish' => count($reminderRows('Deadline reminder: Publish schedule')), 'moved' => array_column($moved, 'title', 'type'),
        ];
    },
    static fn($r): bool => is_array($r)
        && $r['first'] === ['faculty_availability' => 'Deadline reminder: Faculty availability', 'staff_drafts' => 'Deadline tomorrow: Section drafts submitted',
                            'officer_review' => 'Deadline today: Review & approval', 'publishing' => 'Deadline reminder: Publish schedule']
        && $r['again'] === [] && $r['faculty'] === $r['expect_faculty'] && $r['faculty'] !== []
        && $r['staff'] === $r['expect_staff'] && count($r['staff']) > 0 && $r['counts']['staff_drafts'] === count($r['staff'])
        && $r['officers'] > 0 && $r['counts']['officer_review'] === $r['officers'] && $r['counts']['publishing'] === $r['officers'] && $r['publish'] === $r['officers']
        && $r['review'] === ['Review & approval closes Mon, 20 Jul (today). ' . $r['expect_review'][0] . ' wait for review.']
        && $r['moved'] === ['officer_review' => 'Deadline tomorrow: Review & approval']);
$act('Worker pass with e-mail: the deadline reminders made in the pass are e-mailed in the same pass',
    static function () use ($onlyMail, $fakeSend): array {
        $onlyMail();
        schedDbExec("UPDATE scheduling_availability_submissions SET status = 'draft' WHERE faculty_id = 1");
        $_SESSION = [];
        $sent = [];
        $run = schedWorkerPass(100, 20, 30, $fakeSend($sent));
        return [array_column($run['reminders'], 'users', 'type'), array_count_values(array_column($run['mail'], 'status')), count($sent),
                (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE category = 'deadline' AND email_status = 'sent'")['n'],
                array_unique(array_map(static fn(array $m): string => $m['subject'], $sent))];
    },
    static fn($r): bool => is_array($r) && ($r[0]['faculty_availability'] ?? 0) > 0 && $r[1] === ['sent' => array_sum($r[0])] && $r[2] === array_sum($r[0])
        && $r[3] === array_sum($r[0]) && in_array('Class Schedule: Deadline reminder: Faculty availability', $r[4], true));
$_SESSION = [];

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
