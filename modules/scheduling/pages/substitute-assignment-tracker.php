<?php
/**
 * SMS 2 - Class Schedule - Substitute Assignment Tracker (P17, mockup p36 + the two new mockups of 10 Dec 2026)
 *
 * The process: an absence arrives on its own, approved leave from Faculty Management
 * (leave.approved: only the leave category, documents stay there) or a missed class
 * recorded by Attendance (attendance.no_show). Every class it touches needs a cover:
 * a substitute (Assign and Notify: a dated duty in My Schedule, a notice, and
 * substitution.assigned to Faculty Management) or a make-up class (Special Class
 * Scheduling). When every class is covered, the teacher is told.
 * List: cards (substitutions in the month, needed, assigned, hours covered) and one row per
 * class to cover, with the reason; ?month=YYYY-MM picks the month.
 * One absence (?absence=ID; &class=DATE:ROW marks one class): the reason in full (as a table)
 * and its classes.
 *   Academic Officer (full): Assign / Change (modal: the teachers qualified for the subject,
 *   free then or not, and the other free teachers), make-up class, room availability.
 *   Super Admin (view only): the list and each absence.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Substitute Assignment Tracker';
$activeModule = 'scheduling';
$activePage   = 'substitute-assignment-tracker';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Substitute Assignment Tracker', 'url' => null],
];
$pageBannerIcon = 'ti-arrows-exchange';
$pageBannerDescription = 'Cover the classes of absent teachers.';

schedPreflight('substitute-assignment-tracker');
schedHandlePost('substitute-assignment-tracker', ['assign_substitute' => 'schedActAssignSubstitute']);

$selfUrl = BASE_URL . '/modules/scheduling/pages/substitute-assignment-tracker.php';

// One absence: it must still be listed (Faculty Management may have cancelled the leave).
$open = null;
if (isset($_GET['absence']) && schedAccess('substitute-assignment-tracker') !== null && schedCurrentTerm() !== null) {
    $open = schedAbsences()[(int) $_GET['absence']] ?? null;
    if ($open === null) {
        if (empty($_SESSION['sched_flash'])) {
            schedFlash('info', 'That absence is not listed any more: Faculty Management may have cancelled the leave.');
        }
        schedRedirect($selfUrl);
    }
    $breadcrumbs = [
        ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
        ['label' => 'Substitute Assignment Tracker', 'url' => $selfUrl],
        ['label' => $open['teacher'] . ' · ' . $open['dates_label'], 'url' => null],
    ];
}

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('substitute-assignment-tracker');

$isOfficer = schedCanEdit('substitute-assignment-tracker');
$teachers = schedTeachers();
$absences = schedAbsences();
$allRows = schedSubstituteClassRows($absences);
$ctx = $isOfficer ? schedSubstituteContext() : null;
$modals = [];   // [absence, class] of every Assign / Change button on the page

/** Initials avatar + name (+ a second line). */
$person = static fn(string $name, string $sub = ''): string =>
    '<span class="sched-person"><span class="sched-avatar" aria-hidden="true">' . e(schedInitials($name)) . '</span><span>'
    . '<span class="fw-semibold">' . e($name) . '</span>' . ($sub !== '' ? '<small class="d-block text-muted">' . e($sub) . '</small>' : '') . '</span></span>';
$empNo = static fn(?int $id): string => $id === null ? '' : (string) ($teachers[$id]['employee_no'] ?? '');
/** The reason as the officer sees it: the leave category, or a missed class. */
$reason = static fn(array $a): string => $a['source'] === 'leave' ? ((string) ($a['category'] ?? '') ?: 'Leave') : 'Missed class';
$reasonKey = static fn(array $a): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($reason($a))), '-');
$reasonFrom = static fn(array $a): string => $a['source'] === 'leave' ? 'Approved leave' : 'Recorded by Attendance';
$statusBadge = static fn(array $c): string => $c['substitute_id'] !== null
    ? '<span class="badge-sms badge-sms--success">Assigned</span>' : '<span class="badge-sms badge-sms--warning">Pending</span>';
$hoursText = static fn(float $h): string => rtrim(rtrim(number_format($h, 1, '.', ''), '0'), '.');
$modalId = static fn(array $a, array $c): string => 'schedAssign-' . $a['id'] . '-' . preg_replace('/[^0-9A-Za-z]+/', '-', $c['key']);
$makeUpUrl = static fn(array $a, array $c): ?string => schedPageUrl('special-class-scheduling',
    ['kind' => 'makeup', 'subject' => $c['subject'], 'group' => $c['section'], 'teacher' => $a['teacher_id'], 'missed' => $c['date']]);
$assignButton = static function (array $a, array $c, string $class = 'btn btn-primary btn-sm') use ($modalId): string {
    $change = $c['substitute_id'] !== null;
    return '<button type="button" class="' . e($change ? 'btn btn-light border btn-sm' : $class) . ' text-nowrap" data-bs-toggle="modal" data-bs-target="#' . e($modalId($a, $c)) . '"'
        . ' aria-label="' . e(($change ? 'Change the substitute of ' : 'Assign a substitute to ') . $c['subject'] . ' ' . $c['section'] . ' on ' . date('D j M', strtotime($c['date']))) . '">'
        . smsIcon($change ? 'ti-replace' : 'ti-user-plus', ['aria-hidden' => 'true']) . ' ' . ($change ? 'Change' : 'Assign') . '</button>';
};
?>

<div class="sched-page">
<?php schedViewOnlyNotice('substitute-assignment-tracker'); ?>

<?php if ($open === null):
    // ------------------------------------------------------------------ the list
    $months = array_values(array_unique(array_map(static fn(array $r): string => substr($r['date'], 0, 7), $allRows)));
    sort($months);
    $thisMonth = substr(schedToday(), 0, 7);
    $month = (string) ($_GET['month'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        $later = array_values(array_filter($months, static fn(string $m): bool => $m >= $thisMonth));
        $month = $later[0] ?? ($months ? end($months) : $thisMonth);
    }
    $monthChoices = array_values(array_unique(array_merge($months, [$thisMonth, $month])));
    sort($monthChoices);
    $monthName = static fn(string $m): string => date('F Y', strtotime($m . '-01'));
    $rows = array_values(array_filter($allRows, static fn(array $r): bool => str_starts_with($r['date'], $month)));
    $needed = count(array_filter($rows, static fn(array $r): bool => $r['substitute_id'] === null));
    $hoursCovered = array_sum(array_map(static fn(array $r): float => $r['substitute_id'] !== null ? $r['hours'] : 0.0, $rows));
    $reasons = [];
    foreach ($rows as $r) {
        $reasons[$reasonKey($r)] = $reason($r);
    }
    ksort($reasons);
    ?>
    <div class="row g-3">
        <?php foreach ([
            ['ti-arrows-exchange', count($rows), $month === $thisMonth ? 'Substitutions this month' : 'Substitutions in ' . date('F', strtotime($month . '-01')), 'is-primary'],
            ['ti-alert-circle', $needed, 'Needed', 'is-soft'],
            ['ti-user-check', count($rows) - $needed, 'Assigned', 'is-ok'],
            ['ti-clock-hour-4', $hoursText($hoursCovered), 'Hours covered', 'is-info'],
        ] as [$icon, $n, $label, $tone]): ?>
            <div class="col-6 col-lg-3"><div class="sched-mini-stat <?= $tone ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?><strong><?= e((string) $n) ?></strong><span><?= e($label) ?></span></div></div>
        <?php endforeach; ?>
    </div>

    <section class="card sched-card" aria-labelledby="sched-subs-h">
        <div class="card-body">
            <div class="sched-card-head flex-wrap gap-2">
                <h2 id="sched-subs-h"><?= smsIcon('ti-arrows-exchange', ['aria-hidden' => 'true']) ?> Substitutes
                    <span class="sched-sub fw-normal"><?= e($monthName($month)) ?></span></h2>
                <form method="get" action="<?= e($selfUrl) ?>" class="d-flex align-items-center gap-2">
                    <label class="small text-muted mb-0" for="fMonth">Month</label>
                    <select class="form-select form-select-sm w-auto" id="fMonth" name="month" data-sched-autosubmit>
                        <?php foreach ($monthChoices as $m): ?><option value="<?= e($m) ?>" <?= $m === $month ? 'selected' : '' ?>><?= e($monthName($m)) ?></option><?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-light border btn-sm sched-noscript-only">Show</button>
                </form>
            </div>

            <?php if ($rows): ?>
            <div class="sched-list-tools" data-sched-list-filters="#schedSubs">
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-4 col-xl-3">
                        <label class="form-label small mb-1" for="fStatus">Status</label>
                        <select class="form-select form-select-sm" id="fStatus" data-filter-key="status">
                            <option value="">All</option><option value="pending">Pending</option><option value="assigned">Assigned</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl-3">
                        <label class="form-label small mb-1" for="fReason">Reason</label>
                        <select class="form-select form-select-sm" id="fReason" data-filter-key="reason">
                            <option value="">All</option>
                            <?php foreach ($reasons as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-xl-6 text-md-end small text-muted" data-sched-count="#schedSubs" data-total="<?= count($rows) ?>">Showing <?= count($rows) ?> of <?= count($rows) ?></div>
                </div>
            </div>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedSubs">
                    <thead><tr>
                        <th scope="col">Date</th><th scope="col">Absent Teacher</th><th scope="col">Subject / Section</th>
                        <th scope="col">Substitute</th><th scope="col">Reason</th><th scope="col">Status</th>
                        <th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $a = $absences[$r['absence_id']];
                            $detailUrl = $selfUrl . '?' . http_build_query(['absence' => $a['id'], 'class' => $r['key']]); ?>
                            <tr data-row-filter data-status="<?= $r['substitute_id'] !== null ? 'assigned' : 'pending' ?>" data-reason="<?= e($reasonKey($r)) ?>">
                                <td class="text-nowrap"><span class="fw-semibold"><?= e(date('D j M', strtotime($r['date']))) ?></span>
                                    <small class="d-block text-muted"><?= e(schedTimeRange($r['start'], $r['end'])) ?></small></td>
                                <td><?= $person($r['absent_teacher'], $empNo($r['absent_teacher_id'])) ?></td>
                                <td class="text-nowrap"><span class="fw-semibold"><?= e($r['subject']) ?></span> / <?= e($r['section']) ?>
                                    <small class="d-block text-muted"><?= e($r['room']) ?></small></td>
                                <td><?= $r['substitute_id'] !== null ? $person((string) $r['substitute'], $empNo($r['substitute_id'])) : '<span class="text-muted">—</span>' ?></td>
                                <td><span class="fw-semibold"><?= e($reason($r)) ?></span>
                                    <small class="d-block text-muted"><?= e($reasonFrom($r)) ?><?= $a['half_day'] ? ' · ' . e($a['half_day']) . ' only' : '' ?></small></td>
                                <td><?= $statusBadge($r) ?></td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-light border btn-sm" href="<?= e($detailUrl) ?>" title="View details"
                                       aria-label="<?= e('View the details of ' . $r['absent_teacher'] . '\'s absence') ?>"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?></a>
                                    <?php if ($isOfficer && $r['substitute_id'] === null):
                                        $modals[] = [$a, $r]; ?>
                                        <?= $assignButton($a, $r) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="sched-empty" <?= $rows ? 'hidden' : '' ?>><td colspan="7" class="text-center text-muted py-4">
                            <?= $rows ? 'No class matches the filters.' : 'No absences in ' . e($monthName($month)) . '. Approved leave and missed classes appear here automatically.' ?></td></tr>
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mb-0 mt-2"><?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
                Absences arrive on their own: approved leave from Faculty Management and missed classes recorded by Attendance.
                Only the leave category reaches Class Scheduling; documents stay in Faculty Management. Each class gets a substitute or a make-up class.</p>
        </div>
    </section>

<?php else:
    // ------------------------------------------------------------------ one absence
    $classes = $open['classes'];
    $want = (string) ($_GET['class'] ?? '');
    $covered = (int) $open['covered_count'];
    $total = count($classes);
    $allCovered = $open['status'] === 'covered';
    $t = $teachers[$open['teacher_id']] ?? [];
    $backUrl = $selfUrl . '?' . http_build_query(['month' => substr($open['date'], 0, 7)]);
    $isLeave = $open['source'] === 'leave';
    ?>
    <div>
        <a class="btn btn-light border btn-sm" href="<?= e($backUrl) ?>"><?= smsIcon('ti-arrow-left', ['aria-hidden' => 'true']) ?> Back to Substitutes</a>
    </div>

    <section class="card sched-card" aria-labelledby="sched-reason-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-reason-h"><?= smsIcon('ti-file-text', ['aria-hidden' => 'true']) ?> Reason for the absence</h2>
                <?= $allCovered ? schedStatusBadge('Covered') : '<span class="badge-sms badge-sms--warning">Pending</span>' ?>
            </div>
            <div class="table-responsive">
                <table class="table sched-table sched-kv-table mb-3" id="schedReason">
                    <tbody>
                        <tr><th scope="row">Absent teacher</th><td><?= $person($open['teacher'], trim($empNo($open['teacher_id']) . ' · ' . ($t['department'] ?? ''), ' ·')) ?></td></tr>
                        <tr><th scope="row">Reason</th><td class="fw-semibold"><?= e($reason($open)) ?></td></tr>
                        <tr><th scope="row">Type</th><td><?= $isLeave ? 'Approved leave' : 'Missed class (no-show)' ?></td></tr>
                        <tr><th scope="row">Date<?= $open['date'] !== $open['date_to'] ? 's' : '' ?></th><td><?= e($open['dates_label']) ?><?= $open['half_day'] ? ' · ' . e($open['half_day']) . ' only' : '' ?></td></tr>
                        <tr><th scope="row">From</th><td><?= $isLeave ? 'Faculty Management' : 'Attendance' ?></td></tr>
                        <tr><th scope="row"><?= $isLeave ? 'Approved' : 'Recorded' ?></th><td><?= e(schedWhen($open['approved_at'] ?? $open['received_at'])) ?></td></tr>
                        <tr><th scope="row">Received here</th><td><?= e(schedWhen($open['received_at'])) ?></td></tr>
                        <tr><th scope="row">Classes affected</th><td><?= $total ?> · <?= $covered ?> covered</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="sched-note small mb-0"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?>
                <span><?= $isLeave
                    ? 'Only the leave category reaches Class Scheduling. The teacher\'s note and documents stay in Faculty Management, where the leave was approved.'
                    : 'Attendance sends the class that was missed. The reason, if any, is kept in Faculty Management.' ?></span></p>
        </div>
    </section>

    <section class="card sched-card" aria-labelledby="sched-classes-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-classes-h"><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> Classes to cover</h2>
                <span class="sched-sub"><?= e($open['dates_label']) ?></span>
            </div>
            <?php if (!$classes): ?>
                <p class="text-muted mb-0">The teacher has no classes on these dates.</p>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedAbsClasses">
                    <thead><tr>
                        <th scope="col">Date and Time</th><th scope="col">Subject / Section</th><th scope="col">Room</th>
                        <th scope="col">Substitute</th><th scope="col">Status</th>
                        <?php if ($isOfficer): ?><th scope="col" class="text-end">Action</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($classes as $c):
                            $makeUp = $c['substitute_id'] === null ? $makeUpUrl($open, $c) : null; ?>
                            <tr class="<?= $c['key'] === $want ? 'is-selected' : '' ?>" <?= $c['key'] === $want ? 'aria-current="true"' : '' ?>>
                                <td class="text-nowrap"><span class="fw-semibold"><?= e(date('D j M', strtotime($c['date']))) ?></span>
                                    <small class="d-block text-muted"><?= e(schedTimeRange($c['start'], $c['end'])) ?></small></td>
                                <td class="text-nowrap"><span class="fw-semibold"><?= e($c['subject']) ?></span> / <?= e($c['section']) ?></td>
                                <td class="text-nowrap"><?= e($c['room']) ?></td>
                                <td><?= $c['substitute_id'] !== null ? $person((string) $c['substitute'], $empNo($c['substitute_id'])) : '<span class="text-muted">—</span>' ?></td>
                                <td><?= $statusBadge($c) ?></td>
                                <?php if ($isOfficer): $modals[] = [$open, $c]; ?>
                                    <td class="text-end"><span class="d-inline-flex flex-wrap justify-content-end gap-2">
                                        <?= $assignButton($open, $c) ?>
                                        <?php if ($makeUp): ?>
                                            <a class="btn btn-light border btn-sm text-nowrap" href="<?= e($makeUp) ?>"><?= smsIcon('ti-calendar-plus', ['aria-hidden' => 'true']) ?> Make-up class</a>
                                        <?php endif; ?>
                                    </span></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mb-0 mt-2">No substitute? Schedule a make-up class in Special Class Scheduling instead.
                When every class is covered, <?= e($open['teacher']) ?> is notified.</p>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
</div>

<?php
// ---------------------------------------------------------------------- Assign Substitute modals
foreach ($modals as [$a, $c]):
    $id = $modalId($a, $c);
    $change = $c['substitute_id'] !== null;
    $cands = schedSubstituteCandidates($a, $c, $ctx);
    $qualified = array_values(array_filter($cands, static fn(array $x): bool => $x['qualified']));
    $others = array_slice(array_values(array_filter($cands, static fn(array $x): bool => !$x['qualified'] && $x['free'])), 0, 5);
    $pickable = static fn(array $x): bool => $x['free'] && $x['teacher_id'] !== $c['substitute_id'];
    $best = null;
    foreach ($cands as $x) {
        if ($pickable($x)) { $best = $x['teacher_id']; break; }
    }
    $makeUp = $makeUpUrl($a, $c);
    $roomUrl = schedPageUrl('room-availability-checker', ['day' => (int) date('N', strtotime($c['date'])), 'from' => $c['start'], 'to' => $c['end'],
        'type' => schedRoomByCode($c['room'])['room_type'] ?? '', 'seats' => (int) (schedSectionRows()[$c['section']]['max_students'] ?? 0)]);
    $what = $c['subject'] . ' ' . $c['section'];
    $candRow = static function (array $x) use ($id, $c, $best, $pickable, $person, $empNo): string {
        $rid = $id . '-t' . $x['teacher_id'];
        $notes = [];
        if ($x['free'] && $x['prefer_not']) { $notes[] = 'marked \'prefer not\''; }
        if ($x['free'] && $x['no_availability']) { $notes[] = 'no availability submitted'; }
        if (!$x['free']) { $notes[] = $x['why']; }
        $isCurrent = $x['teacher_id'] === $c['substitute_id'];
        $over = $x['load'] >= $x['max'];
        $html = '<tr class="' . ($pickable($x) ? 'is-pickable' : 'is-muted') . '">'
            . '<td>' . ($pickable($x) ? '<label class="m-0" for="' . e($rid) . '">' : '') . $person($x['name'], $empNo($x['teacher_id']) . ($x['teacher_id'] === $best ? ' · Suggested' : ''))
            . ($pickable($x) ? '</label>' : '') . '</td>'
            . '<td>' . ($x['free'] ? '<span class="badge-sms badge-sms--success">Available</span>' : '<span class="badge-sms badge-sms--danger">Unavailable</span>')
            . ($notes ? '<small class="d-block text-muted mt-1">' . e(ucfirst(implode(' · ', $notes))) . '</small>' : '') . '</td>'
            . '<td class="text-nowrap' . ($over ? ' text-danger fw-semibold' : '') . '"><span class="text-nowrap">' . (int) $x['load'] . '/' . (int) $x['max'] . '</span> <small class="text-muted fw-normal">units</small></td>'
            . '<td class="text-center">';
        if ($isCurrent) {
            $html .= '<span class="badge-sms badge-sms--info">Assigned now</span>';
        } elseif ($pickable($x)) {
            $html .= '<input class="form-check-input" type="radio" name="teacher" required id="' . e($rid) . '" value="' . (int) $x['teacher_id'] . '"'
                . ($x['teacher_id'] === $best ? ' checked' : '') . ' aria-label="' . e('Pick ' . $x['name']) . '">';
        } else {
            $html .= '<span class="text-muted" aria-label="Cannot be picked">—</span>';
        }
        return $html . '</td></tr>';
    };
    $head = '<thead><tr><th scope="col">Teacher</th><th scope="col">Free at this time</th><th scope="col">Load</th><th scope="col" class="text-center">Pick</th></tr></thead>';
    ?>
<div class="modal fade sched-assign-modal" id="<?= e($id) ?>" tabindex="-1" aria-labelledby="<?= e($id) ?>-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable sched-assign-dialog">
        <form class="modal-content" method="post" data-no-loader data-sched-close <?= schedFormMode('Preview only: the substitute is not assigned yet. When assigned, they get a dated duty in My Schedule and a notice, and Faculty Management receives substitution.assigned.') ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="<?= e($id) ?>-title"><?= smsIcon($change ? 'ti-replace' : 'ti-user-plus', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?>
                    <?= $change ? 'Change Substitute' : 'Assign Substitute' ?> · <?= e($what) ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('assign_substitute') ?>
                <input type="hidden" name="absence" value="<?= (int) $a['id'] ?>"><input type="hidden" name="class" value="<?= e($c['key']) ?>">
                <dl class="sched-facts sched-facts-line mb-3">
                    <div><dt>Date and time</dt><dd><?= e(date('D j M', strtotime($c['date']))) ?> · <?= e(schedTimeRange($c['start'], $c['end'])) ?></dd></div>
                    <div><dt>Room</dt><dd><?= e($c['room']) ?></dd></div>
                    <div><dt>Absent teacher</dt><dd><?= e($a['teacher']) ?> · <?= e($reason($a)) ?></dd></div>
                    <?php if ($change): ?><div><dt>Covered now by</dt><dd><?= e((string) $c['substitute']) ?></dd></div><?php endif; ?>
                </dl>

                <h3 class="h6 mb-2">Available teachers <span class="fw-normal text-muted">(qualified for <?= e($c['subject']) ?>)</span></h3>
                <div class="table-responsive">
                    <table class="table table-sm sched-table sched-pick-table mb-2">
                        <?= $head ?>
                        <tbody>
                            <?php foreach ($qualified as $x): ?><?= $candRow($x) ?><?php endforeach; ?>
                            <?php if (!$qualified): ?><tr><td colspan="4" class="text-muted small">No other teacher is qualified for <?= e($c['subject']) ?>.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($qualified && !array_filter($qualified, $pickable)): ?>
                    <p class="small text-muted mb-2">No other qualified teacher is free then. Pick a free teacher below, or schedule a make-up class.</p>
                <?php endif; ?>

                <?php if ($others): ?>
                    <h3 class="h6 mt-3 mb-2">Other free teachers <span class="fw-normal text-muted">(not qualified for <?= e($c['subject']) ?>)</span></h3>
                    <div class="table-responsive">
                        <table class="table table-sm sched-table sched-pick-table mb-2">
                            <?= $head ?>
                            <tbody><?php foreach ($others as $x): ?><?= $candRow($x) ?><?php endforeach; ?></tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($best === null): ?>
                    <div class="alert alert-warning sched-alert d-flex gap-2 mb-2" role="status"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                        <span>No teacher is free then. Schedule a make-up class instead.</span></div>
                <?php endif; ?>
                <p class="small text-muted mb-2">Ranked: free at that time, then qualified for the subject, then under the unit limit, then the lightest load.
                    Assign and Notify gives the teacher a dated duty in My Schedule and a notice; Faculty Management receives substitution.assigned.</p>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($makeUp && !$change): ?><a class="btn btn-light border btn-sm" href="<?= e($makeUp) ?>"><?= smsIcon('ti-calendar-plus', ['aria-hidden' => 'true']) ?> Schedule a make-up class instead</a><?php endif; ?>
                    <?php if ($roomUrl): ?><a class="btn btn-light border btn-sm" href="<?= e($roomUrl) ?>"><?= smsIcon('ti-door-enter', ['aria-hidden' => 'true']) ?> Check room availability</a><?php endif; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" <?= $best === null ? 'disabled' : '' ?>><?= smsIcon('ti-send', ['aria-hidden' => 'true']) ?> Assign and Notify</button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
