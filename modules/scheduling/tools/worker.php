<?php
/**
 * The Class Schedule job worker (includes/worker.php). Run from the project folder:
 *
 *     php modules/scheduling/tools/worker.php              one pass, then stop
 *     php modules/scheduling/tools/worker.php --every=60   a pass every 60 seconds until stopped (Ctrl+C)
 *
 * A pass applies the waiting Faculty Management events, marks jobs that stopped as failed,
 * runs the queued jobs (Auto-Assign, exam timetable, AI training), sends the deadline
 * reminders due today and the e-mails of the notices (the SMTP of System Settings →
 * Notifications / Email; while it is not set up the e-mails wait). --every starts each pass
 * as a new PHP process, so nothing is kept between passes. Other options: --limit=N
 * (jobs per pass, default 20), --quiet (print only what happened).
 *
 * Needs the database mode (SCHED_DATA_SOURCE = database in config/local.php or
 * SMS2_SCHED_DATA=database). Only one worker runs at a time.
 * Exit code 0 = nothing failed, 1 = an event, a job, the reminders or an e-mail failed,
 * 2 = not in database mode, 3 = another worker is running.
 */
declare(strict_types=1);

require __DIR__ . '/cli-base.php';   // 404 on the web, the site address for links, config/config.php
require dirname(__DIR__) . '/includes/worker.php';

if (!schedUsesDatabase()) {
    fwrite(STDERR, "Class Schedule uses the sample data: set SCHED_DATA_SOURCE = database (or SMS2_SCHED_DATA=database) first.\n");
    exit(2);
}
$opts = getopt('', ['every:', 'limit:', 'quiet']);
$limit = max(1, min(200, (int) ($opts['limit'] ?? 20)));
$quiet = isset($opts['quiet']);

if (isset($opts['every'])) {
    $every = max(10, (int) $opts['every']);
    $pass = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --quiet --limit=' . $limit;
    echo 'Class Schedule worker: a pass every ' . $every . " seconds. Stop with Ctrl+C.\n";
    if (!schedMailReady()) {
        echo "E-mail is not set up (System Settings → Notifications / Email): the e-mails of the notices wait until it is.\n";
    }
    while (true) {
        $started = time();
        passthru($pass, $code);
        if ($code === 2) {
            exit(2);
        }
        sleep(max(1, $every - (time() - $started)));
    }
}

if (!schedWorkerLock()) {
    if (!$quiet) {
        echo "Another worker is running: nothing done.\n";
    }
    exit(3);
}
$run = schedWorkerPass(100, $limit);
schedWorkerUnlock();

$failed = 0;
$lines = [];
foreach ($run['events'] as $i) {
    $failed += $i['status'] === 'failed' ? 1 : 0;
    $lines[] = str_pad($i['status'], 8) . ' event #' . $i['id'] . ' ' . ($i['type'] !== '' ? $i['type'] : '?') . ': ' . $i['note'];
}
foreach ($run['jobs'] as $j) {
    $failed += $j['status'] === 'failed' ? 1 : 0;
    $lines[] = str_pad($j['status'], 8) . ' job #' . $j['id'] . ' ' . $j['type'] . ': ' . $j['note'];
}
foreach ($run['reminders'] as $r) {
    if (isset($r['error'])) {
        $failed++;
        $lines[] = 'failed   deadline reminders: ' . $r['error'];
        continue;
    }
    $lines[] = 'sent     reminder ' . $r['type'] . ': ' . $r['title'] . ' (' . $r['users'] . ' user' . ($r['users'] === 1 ? '' : 's') . ')';
}
$waiting = '';
foreach ($run['mail'] as $m) {
    if ($m['status'] === 'waiting') {
        $waiting = $m['note'];   // e-mail not set up: --every says it once at the start
        continue;
    }
    $failed += $m['status'] === 'failed' ? 1 : 0;
    $lines[] = str_pad($m['status'], 8) . ' e-mail #' . $m['id'] . ': ' . $m['note'];
}
if ($lines) {
    echo '[' . date('Y-m-d H:i:s') . "]\n" . implode("\n", $lines) . "\n";
}
if (!$quiet) {
    if ($waiting !== '') {
        echo $waiting . "\n";
    } elseif (!$lines) {
        echo "No events, jobs or e-mails waiting.\n";
    }
}
exit($failed > 0 ? 1 : 0);
