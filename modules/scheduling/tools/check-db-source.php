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
];

// ---------------------------------------------------------------- 2. empty tables

echo "\nEmpty tables (no term yet):\n";
foreach ($pairs as $sampleFn => $dbFn) {
    try {
        $value = $dbFn();
        $ok = match ($dbFn) {
            'schedDbCurrentTerm' => $value === null,
            'schedDbTermDeadlines' => count($value) === 5 && array_column($value, 'due_date') === array_fill(0, 5, ''),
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
schedDbForget();

// ---------------------------------------------------------------- 4. compare

echo "\nSample written to the tables; database sources against the sample:\n";
foreach ($pairs as $sampleFn => $dbFn) {
    try {
        $diff = firstDiff($sampleFn(), $dbFn());
        $say($diff === '', "$dbFn() = $sampleFn()", $diff);
    } catch (Throwable $e) {
        $say(false, "$dbFn() = $sampleFn()", $e->getMessage());
    }
}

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
