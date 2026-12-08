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

// ================================================================ terms

function schedDbCurrentTerm(): ?array
{
    return schedDbMemo('current_term', static function (): ?array {
        $rows = schedDbRows(
            "SELECT id, academic_year, semester, campus, classes_start, classes_end,
                    max_units_full_time, max_units_part_time, status
               FROM scheduling_academic_terms
              WHERE status = 'active'
              ORDER BY classes_start DESC, id DESC
              LIMIT 1"
        );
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
    });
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
    return schedDbMemo('term_deadlines', static function (): array {
        $due = [];
        $termId = schedDbTermId();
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
