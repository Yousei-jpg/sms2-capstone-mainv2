<?php
/**
 * Reads the events Faculty Management wrote to sys_integration_events (leave,
 * no-shows, faculty records, duties) and applies them to Class Scheduling
 * (includes/fm-events.php). Run from the project folder:
 *
 *     php modules/scheduling/tools/fm-events.php [--limit=100]
 *
 * Needs the database mode (SCHED_DATA_SOURCE = database in config/local.php or
 * SMS2_SCHED_DATA=database). Safe to run as often as you like (for example every
 * minute from Windows Task Scheduler or cron): an event is applied once.
 * Exit code 0 = no event failed in this run, 1 = at least one failed (see last_error
 * in sys_integration_event_deliveries), 2 = not in database mode.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 3);
require $root . '/config/config.php';
require dirname(__DIR__) . '/includes/fm-events.php';

if (!schedUsesDatabase()) {
    fwrite(STDERR, "Class Schedule uses the sample data: set SCHED_DATA_SOURCE = database (or SMS2_SCHED_DATA=database) first.\n");
    exit(2);
}
$opts = getopt('', ['limit:']);
$limit = max(1, min(1000, (int) ($opts['limit'] ?? 100)));

$items = schedFmConsume($limit);
$count = array_count_values(array_column($items, 'status'));
foreach ($items as $i) {
    echo str_pad($i['status'], 8) . ' #' . $i['id'] . ' ' . ($i['type'] !== '' ? $i['type'] : '?') . ': ' . $i['note'] . "\n";
}
echo count($items) === 0 ? "No events waiting.\n"
    : ($count['done'] ?? 0) . ' done, ' . ($count['failed'] ?? 0) . ' failed, ' . ($count['retry'] ?? 0) . ' to try again, '
      . ($count['skipped'] ?? 0) . " skipped.\n";
exit(($count['failed'] ?? 0) > 0 ? 1 : 0);
