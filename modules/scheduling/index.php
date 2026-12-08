<?php
/**
 * SMS 2 - Class Schedule - Overview (P07)
 *
 * The home page of the module. Each role sees its own view:
 *   Admin            - dashboard: room use, heatmap, use by room type, next-term
 *                      forecast (AI), insights, setup checklist, deadlines (Dashboards and AI 04)
 *   Super Admin      - the Admin view, read only
 *   Staff            - my sections and what was returned   (p21)
 *   Academic Officer - queues waiting for a decision        (p28)
 *   Registrar        - the Academic Officer view, read only
 * Faculty members are sent to Faculty Home (P21).
 * ?export=csv downloads the Admin dashboard (Admin and Super Admin).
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

// A Faculty member's home in this module is Faculty Home.
if ($view === 'faculty') {
    header('Location: ' . BASE_URL . '/modules/scheduling/pages/faculty-home.php', true, 302);
    exit;
}

$pageBannerIcon = 'ti-chart-pie';
$pageBannerDescription = match ($view) {
    'staff' => 'Home page of the scheduling module. Your sections and what needs attention.',
    'officer' => 'Home page of the scheduling module. What is waiting for your decision.',
    'admin' => 'Rooms, time blocks and setup: scorecards, graphs, forecast and insights.',
    default => 'Home page of the scheduling module.',
};

schedPreflight('overview');

// ------------------------------------------------------------------ Admin dashboard data (page and CSV)
$adm = null;
$term = schedCurrentTerm();
if ($view === 'admin' && $term !== null) {
    $adm = ['use' => schedRoomUseNow(), 'map' => schedRoomHeatmap(), 'forecast' => schedRoomForecast(),
            'insights' => schedAdminOverviewInsights(), 'last_year_term' => schedSameTermLastYear($term),
            'sections_now' => schedSectionCounts()['total'], 'demand_version' => schedAiModels()['demand']['version'] ?? 0];
    $counts = schedSectionCounts();
    $stillComing = $counts['approved'] < $counts['total'] ? 'drafts still coming in' : 'all sections approved';
    $ly = $adm['last_year_term'] ? schedRoomUseOfTerm($adm['last_year_term']['id']) : null;
    $lyLabel = $adm['last_year_term'] ? schedTermLabel($adm['last_year_term'], true) : '';
    $adm['note_all'] = ($ly ? $ly['all'] . '% in ' . $lyLabel . ' · ' : '') . $stillComing;
    $adm['note_labs'] = $ly ? ($ly['groups']['Computer labs'] ?? 0) . '% in ' . $lyLabel : $stillComing;
    // Trend: closed 1st and 2nd Semesters (oldest first), then this term so far.
    $trendAll = [];
    $trendLabs = [];
    foreach (array_reverse(schedTerms()) as $t) {
        $u = $t['status'] === 'closed' && $t['semester'] !== 'Summer' ? schedRoomUseOfTerm($t['id']) : null;
        if ($u) {
            $trendAll[] = $u['all'];
            $trendLabs[] = $u['groups']['Computer labs'] ?? 0;
        }
    }
    $trendAll[] = $adm['use']['all']['pct'];
    $trendLabs[] = $adm['use']['groups']['Computer labs']['pct'];
    $adm['spark_all'] = count($trendAll) > 1 ? schedSparkline($trendAll) : null;
    $adm['spark_labs'] = count($trendLabs) > 1 ? schedSparkline($trendLabs) : null;
    $f = schedSectionForecast();
    $adm['forecast_term'] = schedTermLabel($f['term']);
    $lastT = null;
    foreach (schedTerms() as $t) {
        if ($t['id'] === $f['same_term_last_year']) { $lastT = $t; }
    }
    $adm['forecast_last_year_label'] = $lastT ? schedTermLabel($lastT, true) : 'the same term last year';
}

// ------------------------------------------------------------------ Export CSV (Admin dashboard)
// Runs before layout-start.php, which checks sign-in, and schedPreflight() only sets the 403
// code, so sign-in and access are checked here.
if (($_GET['export'] ?? '') === 'csv') {
    requireAuth();
}
if (($_GET['export'] ?? '') === 'csv' && $adm !== null && schedAccess('overview') !== null) {
    $termLabel = schedTermLabel($term);
    $flags = schedSetupFlags();
    $repair = array_filter(schedRooms(), static fn(array $r): bool => $r['status'] === 'under_repair');
    $out = [['Section', 'Item', 'Value', 'Detail']];
    $out[] = ['Scorecards · ' . $termLabel, 'Room use', $adm['use']['all']['pct'] . '%', $adm['note_all']];
    $out[] = ['Scorecards · ' . $termLabel, 'Computer lab use', $adm['use']['groups']['Computer labs']['pct'] . '%', $adm['note_labs']];
    $out[] = ['Scorecards · ' . $termLabel, 'Rooms under maintenance', count($repair), implode(', ', array_column($repair, 'code'))];
    $out[] = ['Scorecards · ' . $termLabel, 'Rows flagged by setup changes', $flags['flagged'], $flags['detail']];
    foreach ($adm['map']['cells'] as $d => $byHour) {
        foreach ($byHour as $h => $codes) {
            $out[] = ['Rooms in use by day and hour', SCHED_DAY_SHORT[$d] . ' ' . schedTimeRange(sprintf('%02d:00', $h), sprintf('%02d:00', $h + 1)),
                (int) round(count($codes) / max(1, $adm['map']['open_rooms']) * 100) . '%', count($codes) . ' of ' . $adm['map']['open_rooms'] . ' rooms' . ($codes ? ': ' . implode(' ', $codes) : '')];
        }
    }
    foreach ($adm['use']['groups'] as $g => $x) {
        $out[] = ['Use by room type', $g . ' (' . $x['rooms'] . ')', $x['pct'] . '%', round($x['booked'], 1) . ' of ' . round($x['open']) . ' hours a week'];
    }
    $out[] = ['Use by room type', 'All rooms together', $adm['use']['all']['pct'] . '%', round($adm['use']['all']['booked'], 1) . ' of ' . round($adm['use']['all']['open']) . ' hours a week'];
    if ($adm['forecast']) {
        $fc = $adm['forecast'];
        $out[] = ['Next term forecast (AI · Demand v' . $adm['demand_version'] . ') · ' . $adm['forecast_term'], 'Sections', $fc['total'], 'range ' . $fc['low'] . '–' . $fc['high'] . ' · ' . $fc['last_year'] . ' in ' . $adm['forecast_last_year_label']];
        foreach (schedSectionForecast()['programs'] as $prog => [$p, $lo, $hi]) {
            $out[] = ['Next term forecast · sections per program', $prog, $p, 'range ' . $lo . '–' . $hi];
        }
        foreach ($fc['groups'] as $g => $x) {
            $out[] = ['Next term forecast · rooms needed', $g . ' (' . $x['rooms'] . ')', $x['pct'] . '%', 'of open hours'];
        }
        $out[] = ['Next term forecast · rooms needed', 'All rooms together', $fc['all'] . '%', 'of open hours'];
    }
    foreach ($adm['insights'] as $i) {
        $out[] = ['Insights (rule-based)', '', '', $i['text']];
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="overview-admin-' . schedToday() . '.csv"');
    header('Cache-Control: no-store');
    $fh = fopen('php://output', 'wb');
    fwrite($fh, "\xEF\xBB\xBF");
    foreach ($out as $r) {
        fputcsv($fh, $r, ',', '"', '');
    }
    fclose($fh);
    exit;
}

require_once __DIR__ . '/../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);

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
    <?php require __DIR__ . '/includes/partials/overview-admin.php'; ?>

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
