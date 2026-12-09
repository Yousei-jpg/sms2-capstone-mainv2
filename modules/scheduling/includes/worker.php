<?php
/**
 * SMS 2 - Class Schedule - the job worker (API phase, slices 4 and 5).
 *
 * tools/worker.php runs one pass (every minute with --every=60; the container starts it,
 * on Windows keep it running in a window or start it from Task Scheduler):
 *   1. the events from Faculty Management (schedFmConsume(), slice 2);
 *   2. a job still running after SCHED_JOB_TIMEOUT_MINUTES is marked failed;
 *   3. the queued jobs of scheduling_solver_jobs, oldest first:
 *        auto_assign     schedSolveAutoAssign(): the proposal P11 shows (result_payload);
 *        exam_timetable  schedExamTimetable() with the job's settings: the timetable P14 shows;
 *        ai_training     failed: training needs the Python training service (not connected).
 *      Whoever queued the job gets a notice when it finishes or fails;
 *   4. the deadline reminders due today (schedDeadlineReminders(), slice 5);
 *   5. the e-mails of the notices that wait (schedMailPending(), slice 5).
 * Only one worker runs at a time (a database lock), and a job is taken with one UPDATE
 * (queued -> running), so a job never runs twice. A job that publishing failed meanwhile
 * keeps that status.
 *
 * The design gives Auto-Assign and the exam timetable to an OR-Tools CP-SAT service. Until
 * one is connected, the built-in search here does the work and writes the same
 * result_payload, so the pages stay the same when the service takes over.
 */
declare(strict_types=1);

require_once __DIR__ . '/fm-events.php';
require_once __DIR__ . '/notices.php';

const SCHED_JOB_TIMEOUT_MINUTES = 15;
const SCHED_WORKER_LOCK = 'sms2_sched_worker';
const SCHED_WORKER_NAME = 'Class Schedule worker';
/** Auto-Assign tries the most constrained order, then this many other orders (fixed seed). */
const SCHED_AUTO_ASSIGN_TRIES = 30;
const SCHED_AUTO_ASSIGN_SEED = 20260720;
const SCHED_JOB_NAMES = ['auto_assign' => 'Auto-Assign job', 'exam_timetable' => 'Exam job', 'ai_training' => 'Training job'];

/** The job cannot run as asked: it is marked failed with this reason (jobs are not tried again). */
final class SchedJobFailed extends RuntimeException
{
}

/**
 * Takes the worker lock of this database (false when another worker holds it; two copies of
 * the app on one MariaDB server with their own databases do not block each other).
 * Released by schedWorkerUnlock() or when the connection closes.
 */
function schedWorkerLock(): bool
{
    return (int) (schedDbRow("SELECT GET_LOCK(CONCAT(?, ':', DATABASE()), 0) AS ok", [SCHED_WORKER_LOCK])['ok'] ?? 0) === 1;
}

function schedWorkerUnlock(): void
{
    schedDbRow("SELECT RELEASE_LOCK(CONCAT(?, ':', DATABASE())) AS ok", [SCHED_WORKER_LOCK]);
}

/**
 * One pass: the events, the jobs that timed out, the queued jobs, the deadline reminders, the
 * e-mails. Returns ['events' => schedFmConsume() items, 'jobs' => [['id', 'type', 'status' =>
 * done | failed | skipped, 'note']], 'reminders' => schedDeadlineReminders() items (or one
 * with 'error'), 'mail' => schedMailPending() items]. $send: see schedMailPending().
 */
function schedWorkerPass(int $eventLimit = 100, int $jobLimit = 20, int $mailLimit = SCHED_MAIL_PER_PASS, ?callable $send = null): array
{
    $events = schedFmConsume($eventLimit);
    $jobs = schedJobTimeouts();
    $queued = array_map('intval', array_column(schedDbRows(
        "SELECT id FROM scheduling_solver_jobs WHERE status = 'queued' ORDER BY created_at, id LIMIT " . max(1, $jobLimit)), 'id'));
    foreach ($queued as $id) {
        $jobs[] = schedRunJob($id);
    }
    schedDbForget();
    try {
        $reminders = schedFmAtomic(static fn(): array => schedDeadlineReminders());
        foreach ($reminders as $r) {
            logActivity('create', 'Class Schedule: ' . $r['title'] . ' (reminder to ' . $r['users'] . ' user' . ($r['users'] === 1 ? '' : 's') . ')',
                'scheduling', null, SCHED_WORKER_NAME, null, false);
        }
    } catch (Throwable $e) {
        error_log('SMS2 Class Schedule worker, deadline reminders: ' . $e->getMessage());
        $reminders = [['type' => '', 'title' => '', 'users' => 0, 'error' => $e->getMessage()]];
    }
    schedDbForget();
    try {
        $mail = schedMailPending($mailLimit, $send);
    } catch (Throwable $e) {
        error_log('SMS2 Class Schedule worker, e-mails: ' . $e->getMessage());
        $mail = [['id' => 0, 'status' => 'failed', 'note' => 'The e-mails stopped with an error: ' . $e->getMessage()]];
    }
    $count = array_count_values(array_column($mail, 'status'));
    if (($count['sent'] ?? 0) + ($count['failed'] ?? 0) > 0) {
        logActivity('update', 'Class Schedule: e-mails of the notices: ' . ($count['sent'] ?? 0) . ' sent, ' . ($count['failed'] ?? 0) . ' failed'
            . (isset($count['retry']) ? ', ' . $count['retry'] . ' to try again' : ''), 'scheduling', null, SCHED_WORKER_NAME, null, false);
    }
    return ['events' => $events, 'jobs' => $jobs, 'reminders' => $reminders, 'mail' => $mail];
}

/** Jobs still running after SCHED_JOB_TIMEOUT_MINUTES (the run stopped): failed, and their owners told. */
function schedJobTimeouts(): array
{
    $out = [];
    $before = date('Y-m-d H:i:s', (int) strtotime(schedStamp()) - SCHED_JOB_TIMEOUT_MINUTES * 60);
    foreach (schedDbRows(
        "SELECT id, job_type, model_key, requested_by FROM scheduling_solver_jobs WHERE status = 'running' AND started_at < ? ORDER BY id", [$before]) as $job) {
        $reason = 'The job stopped before it finished (no result after ' . SCHED_JOB_TIMEOUT_MINUTES . ' minutes). Start it again.';
        $failed = schedFmAtomic(static function () use ($job, $reason): bool {
            $n = schedDbExec("UPDATE scheduling_solver_jobs SET status = 'failed', failure_reason = ?, finished_at = ? WHERE id = ? AND status = 'running'",
                [$reason, schedStamp(), (int) $job['id']]);
            if ($n === 1) {
                schedJobNotify($job, SCHED_JOB_NAMES[$job['job_type']] . ' #' . $job['id'] . ' could not finish', $reason);
            }
            return $n === 1;
        });
        if ($failed) {
            $out[] = ['id' => (int) $job['id'], 'type' => (string) $job['job_type'], 'status' => 'failed', 'note' => $reason];
            schedJobLog($job, 'failed', $reason);
        }
    }
    return $out;
}

/** Takes one queued job, runs it and stores its result. Returns ['id', 'type', 'status', 'note']. */
function schedRunJob(int $id): array
{
    schedDbForget();
    $claimed = schedFmAtomic(static fn(): int => schedDbExec(
        "UPDATE scheduling_solver_jobs SET status = 'running', started_at = ? WHERE id = ? AND status = 'queued'", [schedStamp(), $id]));
    $job = schedDbRow('SELECT * FROM scheduling_solver_jobs WHERE id = ?', [$id]);
    $type = (string) ($job['job_type'] ?? '');
    if ($claimed !== 1 || $job === null) {
        return ['id' => $id, 'type' => $type, 'status' => 'skipped', 'note' => 'Taken by another run.'];
    }
    $name = (SCHED_JOB_NAMES[$type] ?? 'Job') . ' #' . $id;
    try {
        $r = match ($type) {
            'auto_assign' => schedJobAutoAssign($job),
            'exam_timetable' => schedJobExamTimetable($job),
            'ai_training' => throw new SchedJobFailed('Training needs the Python training service, which is not connected yet. No new version was made.'),
            default => throw new SchedJobFailed('Unknown job type.'),
        };
        $status = 'done';
    } catch (SchedJobFailed $e) {
        $r = ['failure' => $e->getMessage()];
        $status = 'failed';
    } catch (Throwable $e) {
        error_log('SMS2 Class Schedule worker, job ' . $id . ': ' . $e->getMessage());
        $r = ['failure' => 'The job stopped with an error: ' . $e->getMessage()];
        $status = 'failed';
    }
    $title = $status === 'done' ? $name . ' finished' : $name . ' could not finish';
    $note = $status === 'done' ? $r['notice'] : $r['failure'];
    $stored = schedFmAtomic(static function () use ($id, $job, $status, $r, $title, $note): bool {
        $now = schedDbRow('SELECT status FROM scheduling_solver_jobs WHERE id = ? FOR UPDATE', [$id]);
        if (($now['status'] ?? '') !== 'running') {
            return false;   // publishing failed it meanwhile: that status stays
        }
        schedDbExec(
            'UPDATE scheduling_solver_jobs SET status = ?, result_status = ?, result_payload = ?, failure_reason = ?, finished_at = ? WHERE id = ?',
            [$status, $r['result_status'] ?? null,
             isset($r['payload']) ? json_encode($r['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
             isset($r['failure']) ? mb_substr($r['failure'], 0, 500) : null, schedStamp(), $id]
        );
        schedJobNotify($job, $title, $note);
        return true;
    });
    if (!$stored) {
        return ['id' => $id, 'type' => $type, 'status' => 'skipped', 'note' => 'The job was stopped while it ran (the schedule was published).'];
    }
    schedJobLog($job, $status, $note);
    return ['id' => $id, 'type' => $type, 'status' => $status, 'note' => $note];
}

/** The notice to whoever queued the job (none when that account is gone). */
function schedJobNotify(array $job, string $title, string $message): void
{
    $link = match ((string) $job['job_type']) {
        'auto_assign' => schedModuleUrl('pages/section-assignment-tool.php'),
        'exam_timetable' => schedModuleUrl('pages/exam-timetable-generator.php'),
        default => schedModuleUrl('pages/ai-model-training.php' . (($job['model_key'] ?? null) !== null ? '?model=' . $job['model_key'] : '')),
    };
    if ($job['requested_by'] !== null) {
        schedNotifyUsers([(int) $job['requested_by']], $job['job_type'] === 'exam_timetable' ? 'exam' : 'system', $title, $message, $link);
    }
}

function schedJobLog(array $job, string $status, string $note): void
{
    logActivity('update', 'Class Schedule: ' . (SCHED_JOB_NAMES[$job['job_type']] ?? 'job') . ' #' . $job['id'] . ' ' . $status . ': ' . $note,
        'scheduling', null, SCHED_WORKER_NAME, null, false);
}

// ================================================================ the exam timetable

/** An exam job: the timetable of its settings, worked out on the rows as they are now. */
function schedJobExamTimetable(array $job): array
{
    $p = schedDbRow('SELECT term_id, period, status FROM scheduling_exam_periods WHERE id = ?', [(int) $job['exam_period_id']]);
    if ($p === null || (int) $p['term_id'] !== schedDbTermId()) {
        throw new SchedJobFailed('The exam period is not in the open term any more.');
    }
    $name = SCHED_EXAM_PERIOD_NAMES[$p['period']] ?? 'exam';
    if ($p['status'] === 'published') {
        throw new SchedJobFailed('The ' . $name . ' exams are published already.');
    }
    $s = json_decode((string) ($job['settings_json'] ?? ''), true);
    $s = is_array($s) ? $s : [];
    $settings = ['period' => (string) $p['period'], 'slots_per_day' => (int) ($s['slots_per_day'] ?? count(SCHED_EXAM_SLOTS)),
                 'rooms' => (string) ($s['rooms'] ?? 'lecture_lab'), 'own_teacher_proctors' => (bool) ($s['own_teacher_proctors'] ?? true),
                 'max_per_day' => (int) ($s['max_per_day'] ?? count(SCHED_EXAM_SLOTS))];
    $t = schedExamTimetable($settings);
    if ($t['period'] === null) {
        throw new SchedJobFailed('The ' . $name . ' exam has no dates yet.');
    }
    $draft = (schedDbRow('SELECT status FROM scheduling_schedules WHERE id = ?', [schedDbScheduleId()])['status'] ?? 'draft') !== 'published';
    $n = count($t['exams']);
    $notice = 'The ' . $name . ' timetable is ready' . ($draft ? ' (a trial on the draft)' : '') . ': ' . $n . ' exam' . ($n === 1 ? '' : 's')
        . ' in ' . $t['sittings'] . ' sitting' . ($t['sittings'] === 1 ? '' : 's') . '.';
    $failure = null;
    if ($t['unplaced']) {
        $u = count($t['unplaced']);
        $failure = $u . ' subject' . ($u === 1 ? ' has' : 's have') . ' no exam slot: ' . implode(', ', $t['unplaced'])
            . '. Allow more slots per day or more rooms, then generate again.';
        $notice .= ' ' . $failure;
    }
    return [
        'result_status' => $t['unplaced'] ? 'infeasible' : 'feasible',
        'failure' => $failure,
        'payload' => ['exams' => $n, 'sittings' => $t['sittings'], 'unplaced' => $t['unplaced'], 'on' => $draft ? 'draft' : 'published'],
        'notice' => $notice,
    ];
}

// ================================================================ Auto-Assign (Hybrid)

/**
 * An Auto-Assign job. Scope "sections" (P11): every subject of the job's sections that is
 * empty, half filled, or breaks a hard rule (or whose teacher is no longer active or
 * qualified) is placed again; locked rows are kept and listed; rows that pass stay as they
 * are. Scope "teachers" (P12): only subjects with no teacher get one from the department;
 * a row with a room and time keeps them. Approved sections are left out. Every other row of
 * the version stays where it is and is respected.
 */
function schedJobAutoAssign(array $job): array
{
    if (schedDbCurrentTerm() === null) {
        throw new SchedJobFailed('No term is open.');
    }
    $version = schedDbRow('SELECT id, status FROM scheduling_schedules WHERE id = ?', [(int) $job['schedule_id']]);
    if ($version === null || (int) $version['id'] !== schedDbScheduleId()) {
        throw new SchedJobFailed('The job is for an older version of the schedule.');
    }
    if ($version['status'] !== 'draft') {
        throw new SchedJobFailed('The schedule is published, so Auto-Assign does not change it.');
    }
    $settings = json_decode((string) ($job['settings_json'] ?? ''), true);
    $teachersOnly = is_array($settings) && ($settings['scope'] ?? 'sections') === 'teachers';
    $pool = null;
    if ($teachersOnly) {
        $pool = array_map('intval', array_column(schedDbRows(
            'SELECT f.id FROM scheduling_faculty f JOIN scheduling_departments d ON d.id = f.department_id WHERE d.name = ?',
            [(string) ($settings['department'] ?? '')]), 'id'));
    }

    $data = schedCheckDataDb();
    $items = [];
    $locked = [];
    $kept = 0;
    $total = 0;
    $sections = [];
    $approved = [];
    foreach (schedDbRows(
        'SELECT sec.code FROM scheduling_solver_job_sections js JOIN scheduling_sections sec ON sec.id = js.section_id
          WHERE js.job_id = ? ORDER BY sec.code', [(int) $job['id']]) as $s) {
        $sec = schedSectionLocked((string) $s['code'], false);
        if ($sec['state'] === 'approved') {
            $approved[] = (string) $sec['code'];
            continue;
        }
        $sections[] = (string) $sec['code'];
        $subjects = array_column(schedDbRows(
            'SELECT DISTINCT s.code FROM scheduling_section_subjects ss JOIN scheduling_subjects s ON s.id = ss.subject_id
              WHERE ss.section_id = ? ORDER BY s.code', [(int) $sec['id']]), 'code');
        foreach ($subjects as $code) {
            $ss = schedSectionSubjectOf($sec, (string) $code);
            $total++;
            $entry = schedEntryOf($ss['id'], false);
            $row = $entry !== null ? ($data['rows'][(int) $entry['id']] ?? null) : null;
            if ($entry !== null && (int) $entry['is_locked'] === 1) {
                $locked[] = [$ss, $row];
                continue;
            }
            $item = schedAutoAssignItem($data, $ss, $row, $teachersOnly, $pool);
            if ($item === null) {
                $kept++;
                continue;
            }
            $items[] = $item;
            if ($row !== null) {
                // The row moves: it no longer holds its place while the others are placed.
                $data = schedCheckDataWithout($data, $row);
            }
        }
    }
    if ($sections === []) {
        throw new SchedJobFailed('Every section of the job is approved now, so there is nothing to fill.');
    }

    $solved = schedSolveAutoAssign($data, $items);
    $rows = [];
    $soft = 0;
    foreach ($solved['placed'] as [$item, $cand, $result]) {
        $soft += $result === 'soft' ? 1 : 0;
        $rows[] = ['section' => $item['ss']['section'], 'subject' => $item['ss']['subject'], 'section_subject_id' => $item['ss']['id'],
                   'faculty_id' => $cand['teacher_id'], 'room_id' => $data['rooms'][$cand['room']]['id'],
                   'time_block_id' => $data['blocks'][$cand['block']]['id'], 'result' => $result];
    }
    foreach ($locked as [$ss, $row]) {
        if ($row !== null && $row['teacher_id'] !== null && $row['room'] !== '' && $row['block'] !== '') {
            $rows[] = ['section' => $ss['section'], 'subject' => $ss['subject'], 'section_subject_id' => $ss['id'],
                       'faculty_id' => $row['teacher_id'], 'room_id' => $data['rooms'][$row['room']]['id'] ?? null,
                       'time_block_id' => $data['blocks'][$row['block']]['id'] ?? null, 'result' => 'locked'];
        }
    }
    usort($rows, static fn(array $a, array $b): int => [$a['section'], $a['subject']] <=> [$b['section'], $b['subject']]);
    $unplaced = array_map(static fn(array $u): array => ['section' => $u[0]['ss']['section'], 'subject' => $u[0]['ss']['subject'], 'reason' => $u[1]],
        $solved['unplaced']);

    $proposed = count($solved['placed']);
    $n = count($sections);
    $notice = $proposed . ' row' . ($proposed === 1 ? '' : 's') . ' proposed for ' . $n . ' section' . ($n === 1 ? '' : 's')
        . ($soft > 0 ? ' (' . $soft . ' with a soft warning)' : '')
        . ($locked ? '; ' . count($locked) . ' locked row' . (count($locked) === 1 ? '' : 's') . ' kept' : '') . '.';
    if ($proposed === 0 && !$unplaced) {
        $notice = 'Nothing to change: every subject of the ' . ($n === 1 ? 'section' : $n . ' sections') . ' is filled and passes the check.';
    }
    $failure = null;
    if ($unplaced) {
        $u = count($unplaced);
        $failure = $u . ' row' . ($u === 1 ? '' : 's') . ' could not be placed: ' . implode('; ', array_map(
            static fn(array $x): string => $x['section'] . ' ' . $x['subject'] . ' (' . $x['reason'] . ')', array_slice($unplaced, 0, 3)))
            . ($u > 3 ? '; and ' . ($u - 3) . ' more' : '') . '.';
        $notice .= ' ' . $failure;
    }
    if ($approved) {
        $notice .= ' Left out (approved now): ' . implode(', ', $approved) . '.';
    }
    if ($proposed > 0) {
        $notice .= ' Review and accept the rows in the Section Assignment Tool.';
    }
    return [
        'result_status' => $unplaced ? 'infeasible' : 'feasible',
        'failure' => $failure,
        'payload' => [
            'solver' => 'built-in search', 'scope' => $teachersOnly ? 'teachers' : 'sections',
            'rows_total' => $total, 'proposed' => $proposed, 'locked_kept' => count($locked), 'kept' => $kept,
            'hard' => 0, 'soft' => $soft, 'unplaced' => $unplaced, 'left_out' => $approved,
            'rows' => array_map(static fn(array $r): array => array_diff_key($r, ['section' => 0, 'subject' => 0]), $rows),
        ],
        'notice' => $notice,
    ];
}

/**
 * What Auto-Assign does with one subject: null = the row stays as it is, else the item to
 * place: ss, row (now, or null), pool (teacher ids allowed, null = any), the teacher, block
 * and room it has now (tried first), and strict = the block and room may not change.
 */
function schedAutoAssignItem(array $data, array $ss, ?array $row, bool $teachersOnly, ?array $pool): ?array
{
    $now = ['teacher' => $row['teacher_id'] ?? null,
            'block' => ($row['block'] ?? '') !== '' ? $row['block'] : null,
            'room' => ($row['room'] ?? '') !== '' ? $row['room'] : null];
    if ($teachersOnly) {
        if ($now['teacher'] !== null) {
            return null;
        }
        $strict = $now['block'] !== null && $now['room'] !== null;
        return ['ss' => $ss, 'row' => $row, 'pool' => $pool, 'strict' => $strict] + $now;
    }
    if ($now['teacher'] !== null && $now['block'] !== null && $now['room'] !== null
        && isset($data['blocks'][$now['block']], $data['rooms'][$now['room']])) {
        $t = $data['teachers'][$now['teacher']] ?? null;
        if ($t !== null && $t['active'] && in_array($ss['subject'], $t['subjects'], true)) {
            $lines = schedCheckCandidate($data, ['section' => $ss['section'], 'subject' => $ss['subject'], 'units' => $ss['units'],
                'students' => $ss['students'], 'teacher_id' => $now['teacher'], 'room' => $now['room'], 'block' => $now['block']],
                $row['id'], $now['teacher']);
            if (schedCheckWorst($lines)['status'] !== 'hard') {
                return null;
            }
        }
    }
    return ['ss' => $ss, 'row' => $row, 'pool' => null, 'strict' => false] + $now;
}

/** The check data without a row (its teacher's load goes down by its units). */
function schedCheckDataWithout(array $data, array $row): array
{
    unset($data['rows'][$row['id']]);
    if ($row['teacher_id'] !== null && isset($data['teachers'][$row['teacher_id']])) {
        $data['teachers'][$row['teacher_id']]['load_units'] -= $row['units'];
    }
    return $data;
}

/**
 * The built-in search of Auto-Assign: places each item where no hard rule of the live check
 * is broken, each in its best place: no 'prefer not' warning if possible, inside the
 * teacher's preferred hours, the lightest load, the smallest room that fits, and what the row
 * has now kept where it can. It tries the most constrained order first (the fewest free
 * places), then SCHED_AUTO_ASSIGN_TRIES other orders from a fixed seed (the same data gives
 * the same proposal), and keeps the run that places the most rows, then the one with the
 * fewest soft warnings, then the best score. Every place is checked last by
 * schedCheckCandidate() against all the others, so a proposal never holds a hard conflict.
 * Returns ['placed' => [[item, candidate, proposed | soft]], 'unplaced' => [[item, reason]]].
 */
function schedSolveAutoAssign(array $data, array $items): array
{
    if ($items === []) {
        return ['placed' => [], 'unplaced' => []];
    }
    $over = [];
    foreach ($data['blocks'] as $a => $x) {
        foreach ($data['blocks'] as $b => $y) {
            if (schedCheckOverlap(['days' => $x['days'], 'start' => $x['start_time'], 'end' => $x['end_time']],
                                  ['days' => $y['days'], 'start' => $y['start_time'], 'end' => $y['end_time']])) {
                $over[(string) $a][] = (string) $b;
            }
        }
    }
    $random = new Random\Randomizer(new Random\Engine\Mt19937(SCHED_AUTO_ASSIGN_SEED));
    $best = null;
    $order = null;
    for ($try = 0; $try <= SCHED_AUTO_ASSIGN_TRIES; $try++) {
        $run = schedAutoAssignRun($data, $items, $over, $order);
        if ($best === null || $run['rank'] < $best['rank']) {
            $best = $run;
        }
        if ($best['rank'][0] === 0 && $best['rank'][1] === 0) {
            break;   // every row placed with no warning: nothing better to find
        }
        $order = $random->shuffleArray(array_keys($items));
    }
    return ['placed' => $best['placed'], 'unplaced' => $best['unplaced']];
}

/**
 * One run of the search, in the given order of the items (null = the most constrained
 * first). Returns placed, unplaced (with the reason) and rank = [unplaced, soft, score].
 */
function schedAutoAssignRun(array $data, array $items, array $over, ?array $order): array
{
    // Who and what is busy in each block.
    $busy = ['t' => [], 'r' => [], 's' => []];
    $hold = static function (array $row) use (&$busy): void {
        if ($row['block'] === '') {
            return;
        }
        if ($row['teacher_id'] !== null) {
            $busy['t'][$row['teacher_id']][$row['block']] = true;
        }
        if ($row['room'] !== '') {
            $busy['r'][$row['room']][$row['block']] = true;
        }
        $busy['s'][$row['section']][$row['block']] = true;
    };
    foreach ($data['rows'] as $row) {
        $hold($row);
    }
    $busyAt = static function (array $held, string $label) use ($over): bool {
        foreach ($over[$label] ?? [] as $l) {
            if (isset($held[$l])) {
                return true;
            }
        }
        return false;
    };
    $kinds = [];
    $kindsOf = static function (int $tid, string $label) use (&$kinds, &$data): array {
        $b = $data['blocks'][$label];
        return $kinds["$tid|$label"] ??= schedCheckKinds($data['teachers'][$tid], $b['days'], $b['start_time'], $b['end_time']);
    };
    // Outside the hours the teacher gave (no hours submitted: any time).
    $outside = static function (int $tid, string $label) use (&$data, $kindsOf): bool {
        if (!$data['teachers'][$tid]['availability']) {
            return false;
        }
        $k = $kindsOf($tid, $label);
        return in_array('none', $k, true) || in_array('unavailable', $k, true);
    };
    $hasUnits = static function (int $tid, array $ss) use (&$data): bool {
        $t = $data['teachers'][$tid];
        return $t['load_units'] + $ss['units'] <= $t['max_units'];
    };
    // The room is open and has a seat for every student (its type is chosen by $choices).
    $roomOk = static fn(string $room, array $ss): bool =>
        $data['rooms'][$room]['status'] === 'available' && $data['rooms'][$room]['capacity'] >= $ss['students'];
    // A place where no hard rule is broken.
    $open = static function (array $item, int $tid, string $label, string $room) use (&$busy, $busyAt, $outside, $hasUnits, $roomOk): bool {
        return !$busyAt($busy['s'][$item['ss']['section']] ?? [], $label)
            && !$busyAt($busy['t'][$tid] ?? [], $label)
            && !$busyAt($busy['r'][$room] ?? [], $label)
            && $roomOk($room, $item['ss'])
            && $hasUnits($tid, $item['ss'])
            && !$outside($tid, $label);
    };
    $score = static function (array $item, int $tid, string $label, string $room) use (&$data, $kindsOf): float {
        $t = $data['teachers'][$tid];
        $s = 0.0;
        if (!$t['availability']) {
            $s += 200;   // no hours submitted: only when nothing better is free
        } else {
            $k = $kindsOf($tid, $label);
            $s += in_array('prefer_not', $k, true) ? 1000 : ($k === ['preferred'] ? -50 : 0);
        }
        $s += 100 * ($t['load_units'] + $item['ss']['units']) / max(1.0, $t['max_units']);
        $s += ($data['rooms'][$room]['capacity'] - $item['ss']['students']) / 10;
        $s -= ($item['teacher'] === $tid ? 300 : 0) + ($item['block'] === $label ? 150 : 0) + ($item['room'] === $room ? 60 : 0);
        return $s;
    };
    // The teachers, blocks and rooms an item may use.
    $choices = static function (array $item) use (&$data): array {
        $ss = $item['ss'];
        $tids = [];
        foreach ($data['teachers'] as $id => $t) {
            if ($t['active'] && in_array($ss['subject'], $t['subjects'], true) && ($item['pool'] === null || in_array($id, $item['pool'], true))) {
                $tids[] = (int) $id;
            }
        }
        if ($item['strict']) {
            $labels = isset($data['blocks'][$item['block']]) ? [$item['block']] : [];
            $rooms = isset($data['rooms'][$item['room']]) ? [$item['room']] : [];
        } else {
            $labels = array_keys(array_filter($data['blocks'], static fn(array $b): bool => $b['is_active'] && schedBlockFits($b, $ss)));
            $fit = array_filter($data['rooms'], static fn(array $r): bool => schedRoomFits($r, $ss));
            uasort($fit, static fn(array $a, array $b): int => [$a['capacity'], $a['code']] <=> [$b['capacity'], $b['code']]);
            $rooms = array_keys($fit);
        }
        return [$tids, array_map('strval', $labels), array_map('strval', $rooms)];
    };
    // Why no place is open: the rules one after the other, so the reason names the one that
    // closed the last places (the section's free times, the teachers' units, their hours,
    // their other classes, the rooms).
    $reason = static function (array $item, array $tids, array $labels, array $rooms) use (&$busy, &$data, $busyAt, $outside, $hasUnits, $roomOk): string {
        $ss = $item['ss'];
        $free = array_values(array_filter($labels, static fn(string $l): bool => !$busyAt($busy['s'][$ss['section']] ?? [], $l)));
        if ($free === []) {
            return $ss['section'] . ' has a class at every time that fits';
        }
        $spare = array_values(array_filter($tids, static fn(int $t): bool => $hasUnits($t, $ss)));
        if ($spare === []) {
            return schedAutoAssignNames($data, $tids, 'qualified teachers') . (count($tids) === 1 ? ' has' : ' have') . ' no units to spare';
        }
        $names = schedAutoAssignNames($data, $spare, 'qualified teachers with units to spare');
        $full = array_values(array_diff($tids, $spare));
        $also = $full === [] ? '' : ', and ' . schedAutoAssignNames($data, $full, 'other qualified teachers')
            . (count($full) === 1 ? ' has' : ' have') . ' no units to spare';
        $inHours = [];
        foreach ($spare as $t) {
            foreach ($free as $l) {
                if (!$outside($t, $l)) {
                    $inHours[] = [$t, $l];
                }
            }
        }
        if ($inHours === []) {
            return 'the times ' . $ss['section'] . ' is free are outside the available hours of ' . $names . $also;
        }
        $idle = array_values(array_filter($inHours, static fn(array $p): bool => !$busyAt($busy['t'][$p[0]] ?? [], $p[1])));
        if ($idle === []) {
            return $names . (count($spare) === 1 ? ' already teaches' : ' already teach') . ' at every time that is free for '
                . $ss['section'] . ' and inside the available hours' . $also;
        }
        if (!array_filter($rooms, static fn(string $r): bool => $roomOk($r, $ss))) {
            return 'its room is closed or too small';
        }
        return 'every open ' . $ss['room_type'] . ' room that seats ' . $ss['students'] . ' is in use at the times left';
    };

    if ($order === null) {
        // The most constrained first (the fewest open places now), then by section and subject.
        $rank = [];
        foreach ($items as $k => $item) {
            [$tids, $labels, $rooms] = $choices($item);
            $n = 0;
            foreach ($tids as $t) {
                foreach ($labels as $l) {
                    foreach ($rooms as $r) {
                        $n += $open($item, $t, $l, $r) ? 1 : 0;
                    }
                }
            }
            $rank[$k] = [$n, $item['ss']['section'], $item['ss']['subject']];
        }
        uasort($rank, static fn(array $a, array $b): int => $a <=> $b);
        $order = array_keys($rank);
    }

    $placed = [];
    $unplaced = [];
    $total = 0.0;
    foreach ($order as $k) {
        $item = $items[$k];
        $ss = $item['ss'];
        [$tids, $labels, $rooms] = $choices($item);
        if ($tids === []) {
            $unplaced[$k] = [$item, 'no active teacher' . ($item['pool'] !== null ? ' of the department' : '') . ' is qualified for ' . $ss['subject']];
            continue;
        }
        if ($labels === []) {
            $unplaced[$k] = [$item, 'no active time block fits ' . schedUnitsText($ss['hours']) . ' h a week' . ($ss['kind'] === 'PE' ? ' (PE / NSTP blocks)' : '')];
            continue;
        }
        if ($rooms === []) {
            $unplaced[$k] = [$item, 'no open ' . $ss['room_type'] . ' room has ' . $ss['students'] . ' seats'];
            continue;
        }
        $best = null;
        $bestScore = 0.0;
        foreach ($tids as $t) {
            foreach ($labels as $l) {
                foreach ($rooms as $r) {
                    if (!$open($item, $t, $l, $r)) {
                        continue;
                    }
                    $s = $score($item, $t, $l, $r);
                    if ($best === null || $s < $bestScore) {
                        [$best, $bestScore] = [[$t, $l, $r], $s];
                    }
                }
            }
        }
        if ($best === null) {
            $unplaced[$k] = [$item, $reason($item, $tids, $labels, $rooms)];
            continue;
        }
        [$t, $l, $r] = $best;
        $total += $bestScore;
        $b = $data['blocks'][$l];
        $cand = ['section' => $ss['section'], 'subject' => $ss['subject'], 'units' => $ss['units'], 'students' => $ss['students'],
                 'teacher_id' => $t, 'room' => $r, 'block' => $l];
        $id = -($k + 1);   // a new row, for the checks of the rows placed after it
        $data['rows'][$id] = ['id' => $id, 'section' => $ss['section'], 'subject' => $ss['subject'], 'teacher_id' => $t, 'room' => $r, 'block' => $l,
            'days' => $b['days'], 'start' => $b['start_time'], 'end' => $b['end_time'], 'units' => $ss['units'], 'is_locked' => false,
            'section_status' => 'draft', 'students' => $ss['students'], 'room_type' => $ss['room_type'], 'kind' => $ss['kind'], 'hours' => $ss['hours']];
        $data['teachers'][$t]['load_units'] += $ss['units'];
        $hold($data['rows'][$id]);
        $placed[$k] = $cand;
    }

    // The live check has the last word on every place, against all the others.
    $out = [];
    $soft = 0;
    ksort($placed);
    foreach ($placed as $k => $cand) {
        $w = schedCheckWorst(schedCheckCandidate($data, $cand, -($k + 1), $cand['teacher_id']));
        if ($w['status'] === 'hard') {
            $unplaced[$k] = [$items[$k], 'the check found: ' . rtrim($w['message'], '.')];
            continue;
        }
        $soft += $w['status'] === 'soft' ? 1 : 0;
        $out[] = [$items[$k], $cand, $w['status'] === 'soft' ? 'soft' : 'proposed'];
    }
    ksort($unplaced);
    return ['placed' => $out, 'unplaced' => array_values($unplaced), 'rank' => [count($unplaced), $soft, $total]];
}

/** "Ms. A", "Ms. A and Mr. B", "Ms. A, Mr. B and Mr. C", or "the 5 <noun>". */
function schedAutoAssignNames(array $data, array $tids, string $noun): string
{
    if (count($tids) > 3) {
        return 'the ' . count($tids) . ' ' . $noun;
    }
    $names = array_map(static fn(int $t): string => (string) $data['teachers'][$t]['name'], $tids);
    $last = array_pop($names);
    return $names === [] ? $last : implode(', ', $names) . ' and ' . $last;
}
