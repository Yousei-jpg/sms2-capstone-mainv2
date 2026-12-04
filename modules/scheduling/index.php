<?php
/**
 * SMS 2 - Class Schedule - Overview (P07)
 *
 * The home page of the module. Each role sees its own view:
 *   Admin            - setup checklist and term deadlines   (mockup p17)
 *   Super Admin      - the Admin view, read only            (p17)
 *   Staff            - my sections and what was returned   (p21)
 *   Academic Officer - queues waiting for a decision        (p28)
 *   Registrar        - the Academic Officer view, read only
 * Faculty members get a short notice; their own pages come later.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/includes/scheduling.php';

$pageTitle    = 'Class Schedule Overview';
$activeModule = 'scheduling';
$activePage   = '';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Overview', 'url' => null],
];

$role = schedRole();
$view = match ($role) {
    'staff' => 'staff',
    'academic_officer', 'registrar' => 'officer',
    'sms_admin', 'superadmin' => 'admin',
    'faculty' => 'faculty',
    default => 'none',
};

$pageBannerIcon = 'ti-chart-pie';
$pageBannerDescription = match ($view) {
    'staff' => 'Home page of the scheduling module. Your sections and what needs attention.',
    'officer' => 'Home page of the scheduling module. What is waiting for your decision.',
    'admin' => 'Home page of the scheduling module. Your setup tasks for the term.',
    default => 'Home page of the scheduling module.',
};

if ($view !== 'faculty') {
    schedPreflight('overview');
}
require_once __DIR__ . '/../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);

if ($view === 'faculty') {
    ?>
    <div class="sched-page">
        <div class="alert alert-info sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
            <span>Your teaching schedule, availability and absence pages are being built. They will appear in this menu when ready.
                Meanwhile you can look up free rooms in <?= schedPageLink('room-availability-checker', 'Room Availability Checker') ?>.</span>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/layout-end.php';
    return;
}

schedRequirePage('overview');

$term = schedCurrentTerm();
if ($term === null) {
    ?>
    <div class="sched-page">
        <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
            <span>No term is open. The Super Admin opens a term in <?= schedPageLink('academic-term-setup', 'Academic Term Setup') ?>.</span>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/layout-end.php';
    return;
}

$termLabel = schedTermLabel($term);
$deadlines = schedTermDeadlines();
$today = schedToday();

/** Days from $today until $ymd (negative when past). */
$daysLeft = static fn(string $ymd): int => (int) floor((strtotime($ymd) - strtotime($today)) / 86400);
?>

<div class="sched-page">
<?php schedViewOnlyNotice('overview'); ?>

<?php if ($view === 'admin'): ?>
    <?php
    $setup = schedDeadline('setup_data');
    $counts = schedSectionCounts();
    $rooms = schedRooms();
    $roomsAvailable = count(array_filter($rooms, static fn(array $r): bool => $r['status'] === 'available'));
    $roomsRepair = count(array_filter($rooms, static fn(array $r): bool => $r['status'] === 'under_repair'));
    $blocks = schedTimeBlocks();
    $activeBlocks = array_values(array_filter($blocks, static fn(array $b): bool => (int) $b['is_active'] === 1));
    $blockDays = [];
    foreach ($activeBlocks as $b) { foreach ($b['days'] as $d) { $blockDays[$d] = true; } }
    ksort($blockDays);
    $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $dayKeys = array_keys($blockDays);
    $daySpan = $dayKeys ? $dayNames[$dayKeys[0]] . '–' . $dayNames[end($dayKeys)] : 'No days';
    $flags = schedSetupFlags();
    $checklist = schedSetupChecklist();
    $allDone = !in_array(false, array_column($checklist, 'done'), true);
    ?>
    <?php if ($setup !== null): ?>
        <div class="alert <?= $allDone ? 'alert-success' : 'alert-warning' ?> sched-alert d-flex gap-2" role="status">
            <?= smsIcon($allDone ? 'ti-circle-check' : 'ti-alert-triangle', ['aria-hidden' => 'true']) ?>
            <span>
                <strong><?= e($termLabel) ?></strong> is open. Setup data
                <?= $daysLeft($setup['due_date']) < 0 ? 'was' : 'is' ?> due <strong><?= e(schedShortDate($setup['due_date'])) ?></strong>
                <?php if ($allDone): ?>
                    — all tasks are done. Changes are still allowed; affected drafts are flagged automatically.
                <?php else: ?>
                    — finish the open tasks below.
                <?php endif; ?>
            </span>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <?php
        $kpis = [
            ['primary', 'ti-users-group', $counts['total'], 'Sections', $counts['approved'] . ' approved'],
            ['info', 'ti-door', count($rooms), 'Rooms', $roomsAvailable . ' available'],
            ['success', 'ti-clock', count($activeBlocks), 'Time blocks', $daySpan],
            ['warning', 'ti-alert-triangle', $flags['flagged'], 'Rows flagged by setup changes', $flags['detail']],
        ];
        foreach ($kpis as [$tone, $icon, $value, $label, $note]): ?>
            <div class="col-12 col-sm-6 col-xl-3">
                <section class="card stat-card sched-kpi <?= e($tone) ?> h-100">
                    <div class="card-body d-flex align-items-center">
                        <div class="stat-icon me-3"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></div>
                        <div>
                            <h4 class="mb-0 fw-bold"><?= e((string) $value) ?></h4>
                            <h6 class="text-muted mb-0 small"><?= e($label) ?></h6>
                            <p class="sched-kpi-note"><?= e($note) ?></p>
                        </div>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-5">
            <section class="card sched-card h-100" aria-labelledby="sched-checklist-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-checklist-h"><?= smsIcon('ti-list-check', ['aria-hidden' => 'true']) ?> Setup checklist</h2>
                    </div>
                    <ul class="sched-checklist">
                        <?php foreach ($checklist as $item):
                            $detail = $item['detail'];
                            if ($detail === null && $item['page'] === 'time-block-customizer') {
                                $detail = count($activeBlocks) . ' blocks for the term';
                            } elseif ($detail === null && $item['page'] === 'room-management') {
                                $detail = count($rooms) . ' rooms · ' . $roomsRepair . ' under maintenance';
                            }
                            ?>
                            <li>
                                <?= smsIcon($item['done'] ? 'ti-circle-check-filled' : 'ti-circle-dashed', ['class' => 'sched-check' . ($item['done'] ? '' : ' is-open'), 'aria-hidden' => 'true']) ?>
                                <div class="flex-grow-1">
                                    <strong><?= e($item['task']) ?> <span class="visually-hidden"><?= $item['done'] ? '(done)' : '(not done)' ?></span></strong>
                                    <small><?= e((string) $detail) ?></small>
                                </div>
                                <?= schedPageLink($item['page'], 'Open ' . $item['page_label']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-7">
            <?php require __DIR__ . '/includes/partials/term-deadlines.php'; ?>
        </div>
    </div>

<?php elseif ($view === 'staff'): ?>
    <?php
    $due = schedDeadline('staff_drafts');
    $sections = schedMySections();
    $statusOrder = ['Draft', 'Submitted', 'Returned', 'Approved', 'Not started'];
    $statusCounts = array_fill_keys($statusOrder, 0);
    foreach ($sections as $s) { $statusCounts[$s['status']] = ($statusCounts[$s['status']] ?? 0) + 1; }
    $returned = schedReturnedToMe();
    ?>
    <?php if ($due !== null):
        $left = $daysLeft($due['due_date']); ?>
        <div class="alert alert-info sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?>
            <span>
                Section drafts for <strong><?= e($termLabel) ?></strong> are due <strong><?= e(schedShortDate($due['due_date'])) ?></strong>
                (<?= $left > 0 ? $left . ' day' . ($left === 1 ? '' : 's') . ' left' : ($left === 0 ? 'due today' : 'past due') ?>).
                Submit each section for review when it has no hard conflicts.
            </span>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <section class="card sched-card h-100" aria-labelledby="sched-my-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-my-h"><?= smsIcon('ti-users-group', ['aria-hidden' => 'true']) ?> My sections (<?= count($sections) ?>)</h2>
                    </div>
                    <div class="sched-chips mb-3" data-sched-filter="#schedMySections" role="group" aria-label="Filter by status">
                        <button type="button" class="sched-chip" data-filter="all" aria-pressed="true">All<span class="sched-chip-count"><?= count($sections) ?></span></button>
                        <?php foreach ($statusCounts as $st => $n): ?>
                            <button type="button" class="sched-chip" data-filter="<?= e(strtolower(str_replace(' ', '-', $st))) ?>" aria-pressed="false"><?= e($st) ?><span class="sched-chip-count"><?= $n ?></span></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="table-responsive">
                        <table class="table sched-table submodule-table" id="schedMySections">
                            <thead>
                                <tr><th scope="col">Section</th><th scope="col">Year</th><th scope="col">Clean rows</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Action</span></th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sections as $s): ?>
                                    <tr data-group="<?= e(strtolower(str_replace(' ', '-', $s['status']))) ?>"<?= $s['status'] === 'Returned' ? ' class="sched-row-flag"' : '' ?>>
                                        <td class="sched-code"><?= e($s['code']) ?></td>
                                        <td><?= e($s['year_level']) ?></td>
                                        <td><?= (int) $s['rows_done'] ?> / <?= (int) $s['rows_total'] ?></td>
                                        <td><?= schedStatusBadge($s['status']) ?></td>
                                        <td class="text-end"><?= schedPageLink('section-assignment-tool', 'Open', 'sched-link', ['section' => $s['code']]) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="sched-empty" hidden><td colspan="5" class="text-center text-muted py-3">No sections with this status.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="sched-table-foot">
                        <span>Clean rows = rows with no hard conflict.</span>
                        <span data-sched-count="#schedMySections" data-total="<?= count($sections) ?>">Showing <?= count($sections) ?> of <?= count($sections) ?></span>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-4 d-flex flex-column gap-3">
            <section class="card sched-card" aria-labelledby="sched-ret-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-ret-h"><?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Returned to me</h2>
                    </div>
                    <?php if ($returned === []): ?>
                        <p class="text-muted small mb-0">Nothing returned. Sections the Academic Officer sends back appear here with the comment.</p>
                    <?php endif; ?>
                    <?php foreach ($returned as $r): ?>
                        <div class="sched-return mb-2">
                            <div class="d-flex align-items-center gap-2"><strong><?= e($r['code']) ?></strong> <?= schedStatusBadge('Returned') ?></div>
                            <small class="text-muted"><?= e($r['reviewer']) ?> · <?= e(date('j M', strtotime($r['returned_on']))) ?></small>
                            <blockquote>“<?= e($r['comment']) ?>”</blockquote>
                            <?= schedPageLink('submitted-drafts', 'Open in Submitted Drafts') ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <section class="card sched-card" aria-labelledby="sched-quick-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-quick-h"><?= smsIcon('ti-bolt', ['aria-hidden' => 'true']) ?> Quick links</h2>
                    </div>
                    <div class="d-grid gap-2">
                        <?php foreach ([['special-class-scheduling', 'ti-star', 'New special class'], ['room-availability-checker', 'ti-door', 'Find a free room']] as [$slug, $icon, $label]):
                            $url = schedPageUrl($slug); ?>
                            <?php if ($url !== null): ?>
                                <a class="btn btn-light sched-quick" href="<?= e($url) ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
                            <?php else: ?>
                                <span class="btn btn-light sched-quick disabled" aria-disabled="true" title="This page is not built yet"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </div>
    </div>

<?php elseif ($view === 'officer'): ?>
    <?php
    $counts = schedSectionCounts();
    $special = schedSpecialClassesWaiting();
    $conflicts = schedConflictCounts();
    $ready = schedPublishReadiness();
    $publish = schedDeadline('publishing');
    $absences = schedOpenAbsenceRequests();
    $queues = [
        ['ti-inbox', 'primary', (string) ($counts['submitted'] + $special), 'Waiting for approval',
            $counts['submitted'] . ' sections · ' . $special . ' special classes', 'approval-queue', 'Approval Queue'],
        ['ti-circle-x', 'danger', (string) $conflicts['hard'], 'Hard conflicts',
            '+ ' . $conflicts['soft'] . ' soft warnings', 'conflict-checker', 'Conflict Checker'],
        ['ti-speakerphone', 'warning', $ready['passing'] . ' / ' . $ready['total'], 'Publish readiness',
            'checks passing' . ($publish ? ' · due ' . schedShortDate($publish['due_date']) : ''), 'publish-schedule', 'Publish Schedule'],
        ['ti-user-x', 'info', (string) $absences, 'Open absence requests',
            'classes start ' . schedShortDate($term['classes_start']), 'substitute-assignment-tracker', 'Substitute Tracker'],
    ];
    ?>
    <div class="row g-3">
        <?php foreach ($queues as [$icon, $tone, $value, $label, $note, $slug, $linkLabel]): ?>
            <div class="col-12 col-sm-6 col-xl-3">
                <section class="card sched-card sched-queue<?= $tone === 'danger' ? ' is-danger' : '' ?>">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="sched-kpi <?= e($tone) ?>"><span class="stat-icon" style="width:2.4rem;height:2.4rem"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></span></span>
                            <span class="sched-queue-value"><?= e($value) ?></span>
                        </div>
                        <span class="sched-queue-label mt-2"><?= e($label) ?></span>
                        <span class="sched-queue-note"><?= e($note) ?></span>
                        <?= schedPageLink($slug, $linkLabel) ?>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <section class="card sched-card h-100" aria-labelledby="sched-prog-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-prog-h"><?= smsIcon('ti-chart-bar', ['aria-hidden' => 'true']) ?> Progress by program</h2>
                        <span class="sched-sub"><?= (int) $counts['approved'] ?> of <?= (int) $counts['total'] ?> sections approved</span>
                    </div>
                    <?php
                    $segments = [
                        'approved' => ['sched-seg-approved', 'Approved'],
                        'submitted' => ['sched-seg-submitted', 'Submitted'],
                        'draft_or_returned' => ['sched-seg-draft', 'Draft / returned'],
                        'not_started' => ['sched-seg-none', 'Not started'],
                    ];
                    foreach (schedProgramProgress() as $p):
                        $title = $p['program'] . ': ' . $p['approved'] . ' approved, ' . $p['submitted'] . ' submitted, '
                            . $p['draft_or_returned'] . ' draft or returned, ' . $p['not_started'] . ' not started';
                        ?>
                        <div class="sched-progress-row">
                            <span class="sched-prog-name"><?= e($p['program']) ?></span>
                            <div class="sched-stack" role="img" aria-label="<?= e($title) ?>" title="<?= e($title) ?>">
                                <?php foreach ($segments as $key => [$class, $segLabel]):
                                    if ((int) $p[$key] === 0) { continue; } ?>
                                    <span class="<?= $class ?>" style="width: <?= round($p[$key] / max(1, $p['total']) * 100, 2) ?>%"></span>
                                <?php endforeach; ?>
                            </div>
                            <span class="sched-prog-note"><?= (int) $p['approved'] ?> of <?= (int) $p['total'] ?> approved</span>
                        </div>
                    <?php endforeach; ?>
                    <div class="sched-legend mt-3" aria-hidden="true">
                        <?php foreach ($segments as [$class, $segLabel]): ?>
                            <span><i class="<?= $class ?>"></i><?= e($segLabel) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <details class="mt-2 small">
                        <summary class="text-muted">Show as table</summary>
                        <table class="table sched-table mt-2">
                            <thead><tr><th scope="col">Program</th><th scope="col">Sections</th><th scope="col">Approved</th><th scope="col">Submitted</th><th scope="col">Draft / returned</th><th scope="col">Not started</th></tr></thead>
                            <tbody>
                                <?php foreach (schedProgramProgress() as $p): ?>
                                    <tr><td class="sched-code"><?= e($p['program']) ?></td><td><?= (int) $p['total'] ?></td><td><?= (int) $p['approved'] ?></td><td><?= (int) $p['submitted'] ?></td><td><?= (int) $p['draft_or_returned'] ?></td><td><?= (int) $p['not_started'] ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </details>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-5">
            <?php $hideOwner = true; require __DIR__ . '/includes/partials/term-deadlines.php'; ?>
        </div>
    </div>

<?php else: ?>
    <div class="alert alert-secondary sched-alert" role="status">There is nothing on this page for your role.</div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/layout-end.php'; ?>
