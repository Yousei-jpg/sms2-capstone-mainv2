<?php
/**
 * SMS 2 - Class Schedule - saving forms, slice 3 (Group 3): P18 Approval Queue and
 * P19 Publish Schedule. P20 Submitted Drafts only shows Staff's own items (no form).
 * See includes/actions.php for how a handler runs (one transaction, SchedInputError =
 * refused, nothing saved).
 *
 * P18 decides sections with the P11 handlers (schedActApproveSection(), schedActReturnSection())
 * and special class requests here, with the same check as P13 (schedSpecialClassCheck(),
 * reading the database fresh). Publishing re-runs the full conflict check and the five
 * readiness checks of P19 on fresh data before it changes anything.
 */
declare(strict_types=1);

// ================================================================ P18 Approval Queue

/** An item key of the queue: ['section', code] for "sec-CODE", ['special', id] for "sc-ID". */
function schedQueueItem(string $key): array
{
    if (str_starts_with($key, 'sec-') && strlen($key) > 4) {
        return ['section', substr($key, 4)];
    }
    if (str_starts_with($key, 'sc-') && ctype_digit(substr($key, 3))) {
        return ['special', (int) substr($key, 3)];
    }
    throw new SchedInputError('Pick an item of the queue.');
}

/** The main reason and the comment of a return (both required, as for a section). */
function schedReturnInput(array $in): array
{
    $reason = schedIn($in, 'return_reason');
    $comment = schedIn($in, 'comment');
    if (!isset(SCHED_RETURN_REASONS[$reason])) {
        throw new SchedInputError('Choose the main reason for returning.');
    }
    if (mb_strlen($comment) < 10 || mb_strlen($comment) > 500) {
        throw new SchedInputError('The comment to Staff needs 10 to 500 characters.');
    }
    return [$reason, $comment];
}

/**
 * A special class request of the open term waiting for a decision, locked for the change,
 * with its check context read fresh. Returns [request as schedSpecialClasses() gives it, context].
 */
function schedSpecialToReview(int $id): array
{
    schedLockVersion();
    $row = schedDbRow('SELECT id, status, requested_by FROM scheduling_special_classes WHERE id = ? AND term_id = ? FOR UPDATE',
        [$id, schedDbTermId()]);
    if ($row === null) {
        throw new SchedInputError('That special class request is not in the open term.');
    }
    $ctx = schedSpecialCheckContextDb();
    $req = $ctx['specials'][$id] ?? null;
    $title = $req !== null ? $req['title'] . ' · ' . $req['group'] : 'Request #' . $id;
    if ($row['status'] !== 'pending') {
        $word = ['draft' => 'a draft', 'returned' => 'returned', 'approved' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled'];
        throw new SchedInputError($title . ' is ' . ($word[$row['status']] ?? $row['status']) . ', not waiting for a decision.');
    }
    return [$req + ['title_full' => $title, 'requested_by' => $row['requested_by'] === null ? null : (int) $row['requested_by']], $ctx];
}

/** P18 Approve a special class request: it must pass the P13 check with no hard line. */
function schedApproveSpecial(int $id): array
{
    [$req, $ctx] = schedSpecialToReview($id);
    $title = $req['title_full'];
    if ($req['teacher_id'] === null || $req['room'] === '' || $req['block'] === '') {
        throw new SchedInputError($title . ' cannot be approved: it has no teacher, time block or room yet.');
    }
    $check = schedSpecialClassCheck($req, $id, $ctx);
    $hard = array_values(array_filter($check['lines'], static fn(array $l): bool => $l['status'] === 'hard'));
    if ($hard) {
        throw new SchedInputError($title . ' cannot be approved: ' . schedSentence($hard[0]['text']));
    }
    schedDbExec("UPDATE scheduling_special_classes SET status = 'approved', decided_by = ?, decided_at = ? WHERE id = ?",
        [schedUserId(), schedStamp(), $id]);
    schedNotifyUsers([$req['requested_by']], 'approval', $title . ' was approved', $title . ' is approved by the Academic Officer.',
        schedModuleUrl('pages/special-class-scheduling.php?request=' . $id));
    return ['message' => $title . ' is approved.'];
}

/** P18 Return a special class request to Staff: the main reason and a comment, as for a section. */
function schedReturnSpecial(int $id, array $in): array
{
    [$reason, $comment] = schedReturnInput($in);
    [$req] = schedSpecialToReview($id);
    $title = $req['title_full'];
    schedDbExec(
        "UPDATE scheduling_special_classes
            SET status = 'returned', review_comment = ?, return_reason = ?, decided_by = ?, decided_at = ?
          WHERE id = ?",
        [$comment, $reason, schedUserId(), schedStamp(), $id]
    );
    schedNotifyUsers([$req['requested_by']], 'return', $title . ' was returned', $comment,
        schedModuleUrl('pages/special-class-scheduling.php?request=' . $id), schedIn($in, 'email') === '1');
    return ['message' => $title . ' is returned to Staff with your comment.'];
}

/** P18 Approve (one item). */
function schedActQueueApprove(array $in): array
{
    [$kind, $ref] = schedQueueItem(schedIn($in, 'item'));
    return $kind === 'section' ? schedActApproveSection(['section' => $ref]) : schedApproveSpecial($ref);
}

/** P18 Return to Staff (one item). */
function schedActQueueReturn(array $in): array
{
    [$kind, $ref] = schedQueueItem(schedIn($in, 'item'));
    if ($kind === 'section') {
        schedReturnInput($in);
        return schedActReturnSection(['section' => $ref] + $in);
    }
    return schedReturnSpecial($ref, $in);
}

/**
 * P18 Approve selected: each ticked item is approved on its own (a savepoint each), so an item
 * that no longer passes is skipped and named while the others are approved.
 */
function schedActQueueApproveSelected(array $in): array
{
    $keys = array_values(array_unique(array_filter(schedInList($in, 'items'), static fn(string $k): bool => $k !== '')));
    if (!$keys) {
        throw new SchedInputError('Tick the items to approve.');
    }
    $pdo = schedDb();
    $done = [];
    $skipped = [];
    foreach ($keys as $key) {
        $pdo->exec('SAVEPOINT sched_item');
        try {
            [$kind, $ref] = schedQueueItem($key);
            $r = $kind === 'section' ? schedActApproveSection(['section' => $ref]) : schedApproveSpecial($ref);
            $done[] = preg_replace('/ is approved\.$/', '', $r['message']);
            $pdo->exec('RELEASE SAVEPOINT sched_item');
        } catch (SchedInputError $e) {
            $pdo->exec('ROLLBACK TO SAVEPOINT sched_item');
            $skipped[] = rtrim($e->getMessage(), '.');
        }
    }
    if (!$done) {
        throw new SchedInputError('Nothing approved: ' . implode('; ', array_slice($skipped, 0, 3)) . (count($skipped) > 3 ? '; …' : '') . '.');
    }
    $msg = count($done) . ' approved: ' . implode(', ', $done);
    if ($skipped) {
        $msg .= '. Not approved: ' . implode('; ', array_slice($skipped, 0, 3)) . (count($skipped) > 3 ? '; …' : '');
    }
    return ['message' => $msg . '.'];
}

// ================================================================ P19 Publish Schedule

/**
 * P19 Publish (Academic Officer): typed PUBLISH; the full conflict check runs again and the five
 * readiness checks must pass on fresh data. Then the version is published (the term's earlier
 * published version is archived), unfinished Auto-Assign jobs of it are stopped, faculty, Staff
 * and the Super Admin get a notice (in-app + email), and the schedule.published integration
 * event is written for the other SMS 2 modules (read in the API phase).
 */
function schedActPublish(array $in): array
{
    if (schedIn($in, 'confirm') !== 'PUBLISH') {
        throw new SchedInputError('Type PUBLISH to confirm.');
    }
    $id = schedNeedDraftVersion();
    $version = schedLockVersion()['version'];
    schedSyncConflicts(schedCheckDataDb(true));
    $failing = array_column(array_filter(schedPublishChecks(schedPublishInputsDb()), static fn(array $c): bool => !$c['pass']), 'label');
    if ($failing) {
        throw new SchedInputError('Not published: ' . implode(', ', $failing) . (count($failing) === 1 ? ' does' : ' do') . ' not pass yet.');
    }
    $now = schedStamp();
    $termId = schedDbTermId();
    schedDbExec("UPDATE scheduling_schedules SET status = 'archived' WHERE term_id = ? AND status = 'published' AND id <> ?", [$termId, $id]);
    schedDbExec("UPDATE scheduling_schedules SET status = 'published', published_by = ?, published_at = ? WHERE id = ?", [schedUserId(), $now, $id]);
    schedDbExec(
        "UPDATE scheduling_solver_jobs SET status = 'failed', failure_reason = ?, finished_at = ?
          WHERE schedule_id = ? AND status IN ('queued', 'running')",
        ['The schedule was published before the job finished.', $now, $id]
    );

    $term = schedTermLabel(schedDbCurrentTerm());
    $title = $term . ' schedule is published';
    $body = 'Version ' . $version . ' of the ' . $term . ' class schedule is published.';
    $faculty = array_column(schedDbRows(
        "SELECT user_id FROM scheduling_faculty WHERE user_id IS NOT NULL AND status <> 'inactive'"), 'user_id');
    $staff = array_column(schedDbRows(
        'SELECT DISTINCT assigned_staff_id FROM scheduling_sections WHERE term_id = ? AND assigned_staff_id IS NOT NULL', [$termId]), 'assigned_staff_id');
    $sent = schedNotifyUsers($faculty, 'publish', $title, $body . ' Your classes are in My Schedule.', schedModuleUrl('pages/my-teaching-schedule.php'), true)
          + schedNotifyUsers($staff, 'publish', $title, $body, schedModuleUrl('index.php'), true)
          + schedNotifyRoles(['superadmin'], 'publish', $title, $body, schedModuleUrl('pages/publish-schedule.php'), true)
          + schedNotifyRoles(['sms_admin', 'registrar'], 'publish', $title, $body, schedModuleUrl('index.php'), true);

    $count = static fn(string $sql): int => (int) (schedDbRow($sql, [$id])['n'] ?? 0);
    schedDbInsert('sys_integration_events', [
        'event_type' => 'schedule.published', 'source_module' => 'scheduling', 'aggregate_type' => 'schedule', 'aggregate_id' => $id,
        'payload' => json_encode([
            'schedule_id' => $id, 'term_id' => $termId, 'version' => $version, 'published_at' => $now, 'published_by' => schedUserId(),
            'sections' => $count('SELECT COUNT(DISTINCT ss.section_id) AS n FROM scheduling_schedule_entries e
                                    JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id WHERE e.schedule_id = ?'),
            'entries' => $count('SELECT COUNT(*) AS n FROM scheduling_schedule_entries WHERE schedule_id = ?'),
        ], JSON_UNESCAPED_SLASHES),
        'created_at' => $now,
    ]);
    return ['message' => $term . ' is published as version ' . $version . '. ' . $sent . ' ' . ($sent === 1 ? 'person was' : 'people were')
        . ' notified.', 'log' => 'update'];
}
