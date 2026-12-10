<?php
/**
 * Class Schedule demo: a small database to show how data passes between the roles.
 *
 *   php modules/scheduling/tools/demo.php reset    build sms2_demo again (a copy of sms2_db for the accounts,
 *                                                  then a small term made with the module's own handlers)
 *   php modules/scheduling/tools/demo.php on       this copy of the site uses sms2_demo, saving for real
 *   php modules/scheduling/tools/demo.php off      back to sms2_db (the demo database stays until the next reset)
 *   php modules/scheduling/tools/demo.php leave    Faculty Management sends an approved leave (as it will once connected)
 *   php modules/scheduling/tools/demo.php worker   one pass of the job worker (exam timetable, events, e-mail queue)
 *   php modules/scheduling/tools/demo.php events   what the module sent to the other departments
 *   php modules/scheduling/tools/demo.php status   is the demo on, and what is in it
 *
 * The real database (sms2_db) is only read, to copy the accounts: no demo row is ever written there.
 * The demo never sends e-mail: its SMTP settings are blanked, so e-mails wait in the queue.
 * The demo dates follow the day "reset" runs: run it again before presenting.
 * "on" writes config/demo.php (not committed); config/config.php loads it when present.
 * The database names can be changed (a borrowed laptop keeps its own sms2_db untouched):
 * config/local.php may set the environment values SMS2_DEMO_SOURCE_DB (default sms2_db) and
 * SMS2_DEMO_DB (default sms2_demo); the USB setup does that.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ob_start();   // config/session.php starts a session: nothing may be printed before
require __DIR__ . '/cli-base.php';   // config/config.php: the demo switch, then config/local.php (which may name the databases)
define('DEMO_DB', getenv('SMS2_DEMO_DB') ?: 'sms2_demo');
define('DEMO_SOURCE_DB', getenv('SMS2_DEMO_SOURCE_DB') ?: 'sms2_db');
ob_end_flush();
$root = dirname(__DIR__, 3);
$switchFile = $root . '/config/demo.php';
$command = $argv[1] ?? 'status';

// ---------------------------------------------------------------- on / off (no database needed)
if ($command === 'on') {
    if (is_readable($root . '/config/local.php')) {
        $local = (string) file_get_contents($root . '/config/local.php');
        if (preg_match("/define\\(\\s*'DB_NAME'/", $local)) {
            fwrite(STDERR, "config/local.php sets DB_NAME, so this switch cannot change it.\n"
                . "Change DB_NAME there to '" . DEMO_DB . "' and add define('SCHED_DATA_SOURCE', 'database'); instead (and back after the demo).\n");
            exit(2);
        }
    }
    file_put_contents($switchFile, "<?php\n"
        . "// Class Schedule demo switch, written by modules/scheduling/tools/demo.php on.\n"
        . "// Delete it (or run \"demo.php off\") to use the real database again. Not committed.\n"
        . "// A value already set (the checkers set their own) is kept.\n"
        . "if (getenv('SMS2_DB_NAME') === false) { putenv('SMS2_DB_NAME=" . DEMO_DB . "'); }\n"
        . "if (getenv('SMS2_SCHED_DATA') === false) { putenv('SMS2_SCHED_DATA=database'); }\n");
    echo "Demo is ON: the site now uses " . DEMO_DB . " and saves for real. Reload the pages (sign in again if asked).\n";
    exit(0);
}
if ($command === 'off') {
    if (is_file($switchFile)) {
        unlink($switchFile);
    }
    echo "Demo is OFF: the site uses " . DEMO_SOURCE_DB . " again. " . DEMO_DB . " stays until the next reset.\n";
    exit(0);
}

// ---------------------------------------------------------------- everything else works on the demo database
ob_start();
putenv('SMS2_DB_NAME=' . DEMO_DB);
putenv('SMS2_SCHED_DATA=database');

if ($command === 'worker') {
    ob_end_flush();
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/worker.php'), $code);   // inherits the demo database
    exit($code);
}

require_once $root . '/config/database.php';
if (DB_NAME !== DEMO_DB) {
    fwrite(STDERR, 'DB_NAME is "' . DB_NAME . "\" (config/local.php defines it?): refusing to continue.\n");
    exit(2);
}
if ($command === 'reset') {
    demoCopyDatabase();   // before anything connects to the demo database
}
require_once dirname(__DIR__) . '/includes/scheduling.php';
require_once dirname(__DIR__) . '/includes/worker.php';
ob_end_flush();
if (DB_NAME !== DEMO_DB || schedDb()->query('SELECT DATABASE()')->fetchColumn() !== DEMO_DB) {
    fwrite(STDERR, "Not connected to " . DEMO_DB . ": refusing to continue.\n");
    exit(2);
}

match ($command) {
    'reset' => demoSeed(),
    'leave' => demoLeave(),
    'events' => demoEvents(),
    'status' => demoStatus($switchFile),
    default => (static function () use ($command): void {
        fwrite(STDERR, "Unknown command \"$command\". Use reset, on, off, leave, worker, events or status.\n");
        exit(2);
    })(),
};
exit(0);

// ================================================================ the copy

/** sms2_demo = a fresh copy of sms2_db (mysqldump), so every account signs in as it does on the real site. */
function demoCopyDatabase(): void
{
    $bin = static function (string $name): string {
        foreach (['C:/xampp/mysql/bin/' . $name . '.exe', '/usr/bin/' . $name, '/usr/local/bin/' . $name] as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        return $name;
    };
    $server = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $exists = $server->query("SHOW DATABASES LIKE '" . DEMO_SOURCE_DB . "'")->fetchColumn();
    if ($exists === false) {
        fwrite(STDERR, DEMO_SOURCE_DB . " does not exist: nothing to copy the accounts from.\n");
        exit(2);
    }
    echo "Copying " . DEMO_SOURCE_DB . " (read only) into " . DEMO_DB . "…\n";
    $server->exec('DROP DATABASE IF EXISTS `' . DEMO_DB . '`');
    $server->exec('CREATE DATABASE `' . DEMO_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

    $file = tempnam(sys_get_temp_dir(), 'sms2demo');
    if (DB_PASS !== '') {
        putenv('MYSQL_PWD=' . DB_PASS);   // not on the command line
    }
    $conn = ' -h ' . escapeshellarg((string) DB_HOST) . ' -P ' . escapeshellarg((string) DB_PORT) . ' -u ' . escapeshellarg((string) DB_USER);
    $dump = escapeshellarg($bin('mysqldump')) . $conn . ' --single-transaction --routines --triggers --default-character-set=utf8mb4'
        . ' --result-file=' . escapeshellarg($file) . ' ' . DEMO_SOURCE_DB;
    exec($dump . ' 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "mysqldump failed:\n" . implode("\n", $out) . "\n");
        exit(1);
    }
    $load = escapeshellarg($bin('mysql')) . $conn . ' --default-character-set=utf8mb4 ' . DEMO_DB
        . ' -e ' . escapeshellarg('source ' . str_replace('\\', '/', $file));
    exec($load . ' 2>&1', $out2, $code2);
    unlink($file);
    putenv('MYSQL_PWD');
    if ($code2 !== 0) {
        fwrite(STDERR, "Loading the copy failed:\n" . implode("\n", $out2) . "\n");
        exit(1);
    }
    // The demo never sends e-mail, and starts with no Class Schedule data.
    $demo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DEMO_DB . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $demo->exec("UPDATE system_settings SET setting_value = '' WHERE setting_key IN ('smtp_host', 'smtp_username', 'smtp_password')");
    if ((int) $demo->query('SELECT COUNT(*) FROM scheduling_academic_terms')->fetchColumn() > 0) {
        fwrite(STDERR, DEMO_SOURCE_DB . " already has Class Schedule terms: the demo needs an empty module. Stopped.\n");
        exit(2);
    }
}

// ================================================================ the small term

/** First active account of a role in the copy. */
function demoUser(string $role): ?array
{
    return schedDbRow("SELECT id, full_name FROM users WHERE status = 'active' AND role_key = ? ORDER BY id LIMIT 1", [$role]);
}

function demoAs(string $role): void
{
    $u = demoUser($role);
    $_SESSION = ['user_id' => (int) $u['id'], 'user_role_key' => $role, 'user_name' => (string) $u['full_name']];
    schedDbForget();
}

/** Runs a handler as a role the way schedHandlePost() does (one transaction), and says what it did. */
function demoStep(string $role, string $label, callable $handler, array $in): void
{
    demoAs($role);
    $pdo = schedDb();
    $pdo->beginTransaction();
    try {
        $r = $handler($in);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "  FAILED  $label: " . $e->getMessage() . "\n");
        exit(1);
    }
    schedDbForget();
    echo '  ' . str_pad($role, 17) . $label . ' → ' . (is_array($r) ? ($r['message'] ?? '') : (string) $r) . "\n";
}

function demoSeed(): void
{
    foreach (['superadmin', 'sms_admin', 'academic_officer', 'staff', 'faculty'] as $role) {
        if (demoUser($role) === null) {
            fwrite(STDERR, "No active $role account in " . DEMO_SOURCE_DB . ": add one in User Management first.\n");
            exit(2);
        }
    }
    $day = static fn(string $base, int $n): string => date('Y-m-d', strtotime($base . ' ' . ($n >= 0 ? '+' : '') . $n . ' days'));
    $today = date('Y-m-d');
    // Classes start on the first Monday of the month after two weeks from now; 16 weeks of classes.
    $start = date('Y-m-d', strtotime('first monday of next month', strtotime($day($today, 14))));
    $end = $day($start, 16 * 7 - 2);
    $m = (int) date('n', strtotime($start));
    $y = (int) date('Y', strtotime($start));
    [$ay, $sem] = match (true) {
        $m >= 6 && $m <= 11 => [$y . '-' . ($y + 1), '1st'],
        $m === 12 => [$y . '-' . ($y + 1), '2nd'],
        default => [($y - 1) . '-' . $y, '2nd'],
    };
    $deadlines = ['setup_data' => $day($today, 1), 'faculty_availability' => $day($today, 3), 'staff_drafts' => $day($today, 5),
                  'officer_review' => $day($today, 7), 'publishing' => $day($today, 9)];

    echo "\nOpening the demo term (" . "AY $ay · $sem Semester, classes " . date('j M', strtotime($start)) . ' – ' . date('j M Y', strtotime($end)) . "):\n";
    demoStep('superadmin', 'P03 Open Term', 'schedActOpenTerm', [
        'term_id' => '', 'academic_year' => $ay, 'semester' => $sem, 'campus' => 'Main (Novaliches)',
        'classes_start' => $start, 'classes_end' => $end, 'max_units_full_time' => '24', 'max_units_part_time' => '12', 'deadlines' => $deadlines,
    ]);
    $termId = schedDbTermId();
    $ins = static fn(string $table, array $row): int => schedDbInsert($table, $row);

    // ---- setup data (kept by the Admin): 2 departments, 1 program, 4 subjects, 5 rooms, 8 time blocks
    $pdo = schedDb();
    $pdo->beginTransaction();
    $dept = ['CCS' => $ins('scheduling_departments', ['code' => 'CCS', 'name' => 'College of Computer Studies']),
             'GE' => $ins('scheduling_departments', ['code' => 'GE', 'name' => 'General Education'])];
    $program = $ins('scheduling_programs', ['department_id' => $dept['CCS'], 'code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology']);
    $type = ['Lecture' => $ins('scheduling_room_types', ['code' => 'LEC', 'name' => 'Lecture']),
             'Computer lab' => $ins('scheduling_room_types', ['code' => 'CLAB', 'name' => 'Computer lab'])];
    $building = $ins('scheduling_buildings', ['code' => 'MB', 'name' => 'Main Building']);
    foreach ([['MB-101', 'Lecture', 1, 45], ['MB-102', 'Lecture', 1, 45], ['MB-103', 'Lecture', 1, 40],
              ['CL-201', 'Computer lab', 2, 40], ['CL-202', 'Computer lab', 2, 40]] as [$code, $t, $floor, $cap]) {
        $ins('scheduling_rooms', ['building_id' => $building, 'room_type_id' => $type[$t], 'code' => $code, 'floor' => $floor, 'capacity' => $cap, 'status' => 'available']);
    }
    $subjects = [
        'IT101' => ['Introduction to Computing', 'Major', 'CCS', 'Computer lab'],
        'IT102' => ['Computer Programming 1', 'Major', 'CCS', 'Computer lab'],
        'GE101' => ['Understanding the Self', 'GE', 'GE', 'Lecture'],
        'GE102' => ['Purposive Communication', 'GE', 'GE', 'Lecture'],
    ];
    $subjectId = [];
    foreach ($subjects as $code => [$title, $kind, $d, $t]) {
        $subjectId[$code] = $ins('scheduling_subjects', ['department_id' => $dept[$d], 'code' => $code, 'title' => $title, 'kind' => $kind,
            'lecture_units' => 3, 'lab_units' => 0, 'room_type_id' => $type[$t]]);
    }
    foreach ([['MWF-A', [1, 3, 5], '07:30', '08:30'], ['MWF-B', [1, 3, 5], '08:30', '09:30'], ['MWF-C', [1, 3, 5], '09:30', '10:30'],
              ['MWF-D', [1, 3, 5], '10:30', '11:30'], ['TTh-A', [2, 4], '07:30', '09:00'], ['TTh-B', [2, 4], '09:00', '10:30'],
              ['TTh-C', [2, 4], '10:30', '12:00'], ['TTh-E', [2, 4], '13:00', '14:30']] as [$label, $days, $from, $to]) {
        $block = $ins('scheduling_time_blocks', ['term_id' => $termId, 'label' => $label, 'block_type' => 'lecture',
            'start_time' => $from . ':00', 'end_time' => $to . ':00', 'is_active' => 1]);
        foreach ($days as $dw) {
            $ins('scheduling_time_block_days', ['time_block_id' => $block, 'day_of_week' => $dw]);
        }
    }

    // ---- teachers (Faculty Management's records): the Faculty account is Prof. Mark Villanueva
    $faculty = demoUser('faculty');
    $teachers = [
        'villanueva' => ['EMP-0412', 'Prof.', 'Mark', 'Villanueva', 'CCS', ['IT101', 'IT102'], (int) $faculty['id']],
        'flores' => ['EMP-0429', 'Ms.', 'Rina', 'Flores', 'CCS', ['IT101', 'IT102'], null],
        'garcia' => ['EMP-0403', 'Mr.', 'Paolo', 'Garcia', 'GE', ['GE101', 'GE102'], null],
        'ramirez' => ['EMP-0356', 'Engr.', 'Leo', 'Ramirez', 'GE', ['GE101', 'GE102'], null],
    ];
    $teacherId = [];
    foreach ($teachers as $key => [$no, $title, $first, $last, $d, $subs, $user]) {
        $teacherId[$key] = $ins('scheduling_faculty', ['user_id' => $user, 'employee_no' => $no, 'title' => $title, 'first_name' => $first,
            'last_name' => $last, 'department_id' => $dept[$d], 'employment_type' => 'full_time', 'status' => 'active']);
        foreach ($subs as $s) {
            $ins('scheduling_faculty_qualifications', ['faculty_id' => $teacherId[$key], 'subject_id' => $subjectId[$s]]);
        }
        if ($key !== 'villanueva') {   // Prof. Villanueva submits his availability during the demo
            $sub = $ins('scheduling_availability_submissions', ['faculty_id' => $teacherId[$key], 'term_id' => $termId, 'status' => 'submitted',
                'submitted_at' => schedStamp(), 'load_preference' => 'regular']);
            foreach ([1, 2, 3, 4, 5] as $dw) {
                $ins('scheduling_availability_slots', ['submission_id' => $sub, 'day_of_week' => $dw, 'start_time' => '07:00:00', 'end_time' => '17:00:00', 'kind' => 'available']);
            }
            foreach ($subs as $rank => $s) {
                $ins('scheduling_subject_preferences', ['submission_id' => $sub, 'subject_id' => $subjectId[$s], 'preference_rank' => $rank + 1]);
            }
        }
    }

    // ---- 3 sections of BSIT 1st year, each with the 4 subjects, encoded by the Staff account
    $staff = demoUser('staff');
    $scheduleId = schedDbScheduleId();
    foreach (['BSIT-1101', 'BSIT-1102', 'BSIT-1103'] as $code) {
        $sec = $ins('scheduling_sections', ['term_id' => $termId, 'program_id' => $program, 'code' => $code, 'year_level' => 1,
            'expected_students' => 40, 'assigned_staff_id' => (int) $staff['id']]);
        foreach ($subjects as $s => [, , , $t]) {
            $ins('scheduling_section_subjects', ['section_id' => $sec, 'subject_id' => $subjectId[$s], 'component' => 'lecture',
                'weekly_minutes' => 180, 'sessions_per_week' => 1, 'required_room_type_id' => $type[$t]]);
        }
        $ins('scheduling_section_submissions', ['schedule_id' => $scheduleId, 'section_id' => $sec, 'status' => 'in_progress']);
    }

    // ---- exam periods (set with the term): Prelim in week 6, Midterm in week 10
    foreach (['prelim' => 5, 'midterm' => 9] as $period => $week) {
        $from = $day($start, $week * 7);
        $ins('scheduling_exam_periods', ['term_id' => $termId, 'period' => $period, 'start_date' => $from, 'end_date' => $day($from, 5),
            'exam_minutes' => 90, 'max_exams_per_day' => 2]);
    }
    $pdo->commit();
    schedDbForget();
    echo "  (setup)          2 departments, BSIT, 4 subjects, 5 rooms, 8 time blocks, 4 teachers, 3 sections, Prelim + Midterm dates\n";

    // ---- the Staff encodes the rows (each checked by the conflict check, like the page)
    echo "\nStaff encodes the sections (P11 Save row, checked like the page):\n";
    $rows = [
        // section, subject, teacher, room, block
        ['BSIT-1101', 'IT101', 'villanueva', 'CL-201', 'MWF-A'], ['BSIT-1101', 'IT102', 'flores', 'CL-201', 'MWF-B'],
        ['BSIT-1101', 'GE101', 'garcia', 'MB-101', 'TTh-A'],
        // BSIT-1101 GE102 is left for the demo: Mr. Paolo Garcia, MB-102, TTh-B is free.
        ['BSIT-1102', 'IT101', 'villanueva', 'CL-202', 'MWF-B'], ['BSIT-1102', 'IT102', 'flores', 'CL-202', 'MWF-A'],
        ['BSIT-1102', 'GE101', 'ramirez', 'MB-101', 'TTh-B'], ['BSIT-1102', 'GE102', 'garcia', 'MB-101', 'TTh-C'],
        ['BSIT-1103', 'IT101', 'flores', 'CL-201', 'MWF-C'], ['BSIT-1103', 'IT102', 'villanueva', 'CL-201', 'MWF-D'],
        ['BSIT-1103', 'GE101', 'ramirez', 'MB-102', 'TTh-C'], ['BSIT-1103', 'GE102', 'ramirez', 'MB-102', 'TTh-A'],
    ];
    foreach ($rows as [$sec, $sub, $t, $room, $block]) {
        demoStep('staff', "$sec $sub", 'schedActSaveRow', ['section' => $sec, 'subject' => $sub, 'teacher_id' => (string) $teacherId[$t],
            'room' => $room, 'block' => $block, 'reason' => '']);
    }

    echo "\nThe hand-offs that already happened before the demo:\n";
    demoStep('staff', 'P11 Submit BSIT-1102', 'schedActSubmitSection', ['section' => 'BSIT-1102']);
    demoStep('staff', 'P11 Submit BSIT-1103', 'schedActSubmitSection', ['section' => 'BSIT-1103']);
    demoStep('academic_officer', 'P18 Approve BSIT-1103', 'schedActApproveSection', ['section' => 'BSIT-1103']);
    $_SESSION = [];
    demoStatus(null);
}

// ================================================================ during the demo

/** Faculty Management approves Ms. Rina Flores's leave on her next Monday of classes (an event, as it will send once connected). */
function demoLeave(): void
{
    $term = schedDbCurrentTerm();
    $f = schedDbRow("SELECT id FROM scheduling_faculty WHERE employee_no = 'EMP-0429'");
    if ($term === null || $f === null) {
        fwrite(STDERR, "Run \"demo.php reset\" first.\n");
        exit(2);
    }
    $monday = max($term['classes_start'], date('Y-m-d', strtotime('next monday')));
    $monday = date('N', strtotime($monday)) === '1' ? $monday : date('Y-m-d', strtotime('next monday', strtotime($monday)));
    $breaks = schedExamBreakDates();
    while (isset($breaks[$monday])) {
        $monday = date('Y-m-d', strtotime($monday . ' +7 days'));
    }
    $ref = 'LV-DEMO-' . date('His');
    schedDbInsert('sys_integration_events', [
        'event_type' => 'leave.approved', 'source_module' => 'faculty', 'aggregate_type' => 'leave', 'aggregate_id' => (int) date('His'),
        'payload' => json_encode(['leave_id' => $ref, 'faculty_id' => (int) $f['id'], 'date_from' => $monday, 'date_to' => $monday,
                                  'half_day' => 'none', 'category' => 'sick']),
        'created_at' => schedStamp(),
    ]);
    echo "Faculty Management sent leave.approved: Ms. Rina Flores, sick leave on " . date('D j M Y', strtotime($monday)) . ".\n";
    foreach (schedFmConsume() as $r) {
        echo '  event ' . $r['id'] . ' (' . $r['type'] . '): ' . $r['status'] . ' · ' . $r['note'] . "\n";
    }
    echo "The Academic Officer now has a notice in the bell and the classes in the Substitute Assignment Tracker.\n";
}

/** The events the module wrote for other departments (sys_integration_events). */
function demoEvents(): void
{
    $who = ['schedule.published' => 'Registrar / Student Portal, Faculty Management, LMS', 'exams.published' => 'Registrar / Student Portal',
            'substitution.assigned' => 'Faculty Management'];
    $rows = schedDbRows("SELECT id, event_type, payload, created_at FROM sys_integration_events WHERE source_module = 'scheduling' ORDER BY id");
    if (!$rows) {
        echo "No event yet. Publishing the schedule, assigning a substitute and publishing the exams each send one.\n";
        return;
    }
    foreach ($rows as $e) {
        echo '#' . $e['id'] . '  ' . $e['created_at'] . '  ' . $e['event_type'] . '  → ' . ($who[$e['event_type']] ?? 'other modules') . "\n";
        echo '    ' . mb_strimwidth((string) $e['payload'], 0, 220, '…') . "\n";
    }
}

function demoStatus(?string $switchFile): void
{
    if ($switchFile !== null) {
        echo 'Demo switch: ' . (is_file($switchFile) ? 'ON (the site uses ' . DEMO_DB . ')' : 'OFF (the site uses ' . DEMO_SOURCE_DB . ')') . "\n";
    }
    $term = schedDbCurrentTerm();
    if ($term === null) {
        echo DEMO_DB . " has no open term: run \"demo.php reset\".\n";
        return;
    }
    $count = static fn(string $sql, array $p = []): int => (int) (schedDbRow($sql, $p)['n'] ?? 0);
    echo "\n" . DEMO_DB . ': ' . schedTermLabel($term) . ', classes ' . date('j M', strtotime($term['classes_start'])) . ' – ' . date('j M Y', strtotime($term['classes_end'])) . "\n";
    foreach (schedDbRows("SELECT sec.code, COALESCE(sub.status, 'not started') AS status, COUNT(e.id) AS n_rows
                            FROM scheduling_sections sec
                            LEFT JOIN scheduling_section_submissions sub ON sub.section_id = sec.id AND sub.schedule_id = ?
                            LEFT JOIN scheduling_section_subjects ss ON ss.section_id = sec.id
                            LEFT JOIN scheduling_schedule_entries e ON e.section_subject_id = ss.id AND e.schedule_id = ?
                           WHERE sec.term_id = ? GROUP BY sec.id ORDER BY sec.code",
        [schedDbScheduleId(), schedDbScheduleId(), schedDbTermId()]) as $s) {
        echo '  ' . $s['code'] . ': ' . str_replace('_', ' ', $s['status']) . ', ' . $s['n_rows'] . " of 4 subjects placed\n";
    }
    echo '  Open conflicts: ' . $count("SELECT COUNT(*) AS n FROM scheduling_conflicts c JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
                                         JOIN scheduling_schedule_entries e ON e.id = c.entry_id WHERE c.status = 'open' AND t.severity = 'hard' AND e.schedule_id = ?", [schedDbScheduleId()])
        . ' hard, ' . $count("SELECT COUNT(*) AS n FROM scheduling_conflicts c JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
                              JOIN scheduling_schedule_entries e ON e.id = c.entry_id WHERE c.status = 'open' AND t.severity = 'soft' AND e.schedule_id = ?", [schedDbScheduleId()]) . " soft\n";
    echo "  Unread notices per role:\n";
    foreach (schedDbRows("SELECT u.role_key, COUNT(n.id) AS n FROM users u LEFT JOIN scheduling_notifications n ON n.recipient_user_id = u.id AND n.is_read = 0
                           WHERE u.status = 'active' AND u.role_key IN ('superadmin', 'sms_admin', 'academic_officer', 'staff', 'faculty', 'registrar')
                           GROUP BY u.role_key ORDER BY FIELD(u.role_key, 'superadmin', 'sms_admin', 'academic_officer', 'staff', 'faculty', 'registrar')") as $r) {
        echo '    ' . str_pad($r['role_key'], 18) . $r['n'] . "\n";
    }
}
