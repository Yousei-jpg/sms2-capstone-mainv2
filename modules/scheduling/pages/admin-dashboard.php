<?php
/**
 * SMS 2 - Class Schedule - Admin Dashboard (P01 v2, Dashboards and AI screen 01)
 *
 * The Super Admin's home: scorecards, scheduling progress, sign-ins per day,
 * actions by role, AI model health and rule-based insights, with a term filter
 * and Export CSV. Every count agrees with the other pages of this date.
 *   Accounts tile      → User Accounts (User Management)
 *   Failed sign-ins    → Security Settings (User Management → Module Security)
 *   Actions by role    → Audit Logs (User Management → Activity Logs)
 *   Progress rows      → Overview, Approval Queue or Publish Schedule
 *   Manage models      → AI Model Training (P26)
 * Super Admin only. ?term=<id> picks the term; ?export=csv downloads the data.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Admin Dashboard';
$activeModule = 'scheduling';
$activePage   = 'admin-dashboard';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Admin Dashboard', 'url' => null],
];
$pageBannerIcon = 'ti-gauge';
$pageBannerDescription = 'Scorecards, graphs, AI model health and insights for the whole system.';

schedPreflight('admin-dashboard');

// ------------------------------------------------------------------ data (page and CSV)
$openTerm = schedCurrentTerm();
$terms = schedTerms();
$termId = isset($_GET['term']) ? (int) $_GET['term'] : (int) ($openTerm['id'] ?? 0);
$term = null;
foreach ($terms as $t) {
    if ($t['id'] === $termId) { $term = $t; }
}
$term ??= $openTerm;
$isOpenTerm = $term !== null && $openTerm !== null && $term['id'] === $openTerm['id'];

$accounts = schedAccountCounts();
$totalAccounts = array_sum($accounts);
$signIns = schedSignInsPerDay();
$signSum = schedSignInSummary();
$failed = schedFailedSignInSummary();
$models = schedAiModels();
$activeModels = array_filter($models, static fn(array $m): bool => $m['status'] === 'active');
$lowData = array_filter($activeModels, 'schedAiModelLowData');
$byRole = schedAuditCountsByRole();
arsort($byRole);
$progress = $isOpenTerm ? schedSchedulingProgress() : [];
$insights = $isOpenTerm ? schedAdminInsights() : [];
$requests = schedAccountRequests();
$forwarded = count(array_filter($requests, static fn(array $r): bool => $r['forwarded']));

$days = array_keys($signIns);
$weekFrom = date('j', strtotime($days[7])) . ' - ' . date('j M', strtotime(end($days)));
$change = $signSum['change_pct'] === null ? 'no sign-ins the 7 days before'
    : ($signSum['change_pct'] >= 0 ? '+' : '') . $signSum['change_pct'] . '% vs prior 7 days';
$failedNote = $failed['total'] === 0 ? 'none in the last 24 h'
    : ($failed['accounts'] > 1 && $failed['top_attempts'] * 2 > $failed['total']
        ? $failed['top_attempts'] . ' from one account' . ($failed['top_locked'] ? ', now locked' : '')
        : 'from ' . $failed['accounts'] . ' account' . ($failed['accounts'] === 1 ? '' : 's'));
$modelsNote = $lowData ? count($lowData) . ' with a low-data warning' : 'all trained on enough data';
$modelStatus = static fn(array $m): string => $m['status'] !== 'active' ? 'Off' : (schedAiModelLowData($m) ? 'Low data' : 'Active');

// ------------------------------------------------------------------ Export CSV
// Only for a signed-in Super Admin: the export runs before layout-start.php (which checks
// sign-in) and schedPreflight() only sets the 403 code, so check both here.
if (($_GET['export'] ?? '') === 'csv') {
    requireAuth();
}
if (($_GET['export'] ?? '') === 'csv' && schedAccess('admin-dashboard') !== null) {
    $rows = [['Section', 'Item', 'Value', 'Detail']];
    $rows[] = ['Scorecards', 'Active accounts', $totalAccounts, 'across ' . count($accounts) . ' roles'];
    $rows[] = ['Scorecards', 'Sign-ins, last 7 days', $signSum['last7'], $change];
    $rows[] = ['Scorecards', 'Failed sign-ins, 24 h', $failed['total'], $failedNote];
    $rows[] = ['Scorecards', 'AI models active', count($activeModels) . ' / ' . count($models), $modelsNote];
    if ($isOpenTerm) {
        foreach ($progress as $p) {
            $rows[] = ['Scheduling progress · ' . schedTermLabel($term), $p['phase'] . ' (' . $p['owner'] . ')', $p['pct'] . '%', $p['note']];
        }
    } else {
        $rows[] = ['Scheduling progress · ' . ($term ? schedTermLabel($term) : '-'), 'Closed term', '', 'Read from the database in the back-end phase'];
    }
    foreach ($signIns as $d => $n) {
        $rows[] = ['Sign-ins per day', date('D j M Y', strtotime($d)), $n, $d === schedToday() ? 'today so far' : ''];
    }
    foreach ($byRole as $role => $n) {
        $rows[] = ['Actions by role (' . $weekFrom . ')', schedRoleLabel($role), $n, 'audit entries'];
    }
    foreach ($models as $m) {
        $rows[] = ['AI model health', $m['name'] . ' v' . $m['version'], schedAiScoreText($m),
            $modelStatus($m) . ' · ' . schedAiMetricLabel($m['metric']) . ' · rule: ' . $m['rule']];
    }
    foreach ($insights as $i) {
        $rows[] = ['Insights (rule-based)', '', '', $i['text']];
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="admin-dashboard-' . schedToday() . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fputcsv($out, $r, ',', '"', '');
    }
    fclose($out);
    exit;
}

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('admin-dashboard');

// Pages of the User Management module, when this account can open it.
$um = static fn(string $page, array $q = []): ?string => userCanAccessModule('user-management')
    ? BASE_URL . '/modules/user-management/pages/' . $page . '.php' . ($q ? '?' . http_build_query($q) : '') : null;
$usersUrl = $um('user-accounts');
$logsUrl = $um('activity-logs');
$securityUrl = $um('module-security', ['focus' => 'scheduling']);
$link = static function (?string $url, string $label): string {
    return $url === null ? '' : '<a class="sched-link" href="' . e($url) . '">' . e($label) . ' ' . smsIcon('ti-arrow-right', ['aria-hidden' => 'true']) . '</a>';
};
$when = static function (string $at): string {
    $d = date('Y-m-d', strtotime($at));
    if ($d === schedToday()) { return date('g:i A', strtotime($at)); }
    if ($d === date('Y-m-d', strtotime(schedToday() . ' -1 day'))) { return 'Yesterday ' . date('g:i A', strtotime($at)); }
    return date('D, j M', strtotime($at));
};
$tone = static fn(int $pct): string => $pct >= 100 ? 'is-done' : ($pct >= 40 ? 'is-on' : ($pct > 0 ? 'is-low' : 'is-none'));
$exportUrl = '?' . http_build_query(['term' => $term['id'] ?? null, 'export' => 'csv']);

$points = [];
foreach ($days as $i => $d) {
    $ts = strtotime($d);
    $points[] = ['label' => $i === 0 || $i === count($days) - 1 ? date('j M', $ts) : ($i % 2 === 0 && $i < count($days) - 2 ? date('j', $ts) : ''),
                 'tip' => date('D j M', $ts), 'value' => $signIns[$d]];
}
$insightLink = [
    'pace' => schedPageLink('section-assignment-tool', 'Section Assignment Tool'),
    'availability' => schedPageLink('teacher-schedule-mapping', 'Teacher Schedule Mapping'),
    'security' => $link($securityUrl, 'Security Settings'),
];
?>

<div class="sched-page">

<div class="sched-dash-toolbar">
    <form method="get" class="d-flex align-items-center gap-2 flex-wrap">
        <label for="schedDashTerm" class="small text-muted mb-0">Term</label>
        <select id="schedDashTerm" name="term" class="form-select form-select-sm w-auto" data-sched-autosubmit>
            <?php foreach ($terms as $t): ?>
                <option value="<?= (int) $t['id'] ?>" <?= $term && $t['id'] === $term['id'] ? 'selected' : '' ?>><?= e(schedTermLabel($t)) ?><?= $t['status'] === 'active' ? ' (open)' : '' ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-outline-secondary sched-noscript-only">Show</button>
    </form>
    <a class="btn btn-sm btn-outline-primary" href="<?= e($exportUrl) ?>" download>
        <?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export CSV
    </a>
</div>

<div class="row g-3">
    <?php
    $tiles = [
        ['ti-users', 'info', (string) $totalAccounts, 'Active accounts', 'across ' . count($accounts) . ' roles', null, $usersUrl ? [$usersUrl, 'Manage users'] : null],
        ['ti-login', 'success', (string) $signSum['last7'], 'Sign-ins, last 7 days', $change, schedSparkline(array_values($signIns)), null],
        ['ti-shield-x', 'danger', (string) $failed['total'], 'Failed sign-ins, 24 h', $failedNote, null, $securityUrl ? [$securityUrl, 'Security Settings'] : null],
        ['ti-brain', 'warning', count($activeModels) . ' / ' . count($models), 'AI models active', $modelsNote, null, null],
    ];
    foreach ($tiles as [$icon, $kind, $value, $label, $note, $spark, $go]): ?>
        <div class="col-12 col-sm-6 col-xl-3">
            <section class="card sched-card sched-kpi <?= e($kind) ?> h-100">
                <div class="card-body d-flex align-items-start gap-3">
                    <span class="stat-icon flex-shrink-0" style="width:2.6rem;height:2.6rem"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></span>
                    <div class="flex-grow-1">
                        <div class="small text-muted"><?= e($label) ?></div>
                        <div class="d-flex align-items-end justify-content-between gap-2">
                            <div class="sched-dash-value <?= $kind === 'danger' && $value !== '0' ? 'text-danger' : '' ?>"><?= e($value) ?></div>
                            <?= $spark ?? '' ?>
                        </div>
                        <div class="sched-kpi-note"><?= e($note) ?></div>
                        <?php if ($go): ?><a class="small fw-semibold" href="<?= e($go[0]) ?>"><?= e($go[1]) ?></a><?php endif; ?>
                    </div>
                </div>
            </section>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-dash-prog-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-dash-prog-h"><?= smsIcon('ti-chart-bar', ['aria-hidden' => 'true']) ?> Scheduling progress<?= $term ? ' · ' . e(schedTermLabel($term)) : '' ?></h2>
                    <span class="sched-sub">Each phase against its deadline</span>
                </div>
                <?php if (!$term): ?>
                    <p class="text-muted mb-0">No term is open. Open one in <?= schedPageLink('academic-term-setup', 'Academic Term Setup') ?>.</p>
                <?php elseif (!$isOpenTerm): ?>
                    <p class="text-muted mb-0"><?= e(schedTermLabel($term)) ?> is closed. Its progress is read from the database in the back-end phase; the sample data covers the open term only.</p>
                <?php else: ?>
                    <ul class="sched-phases">
                        <?php foreach ($progress as $p):
                            $url = schedPageUrl($p['page'], $p['query']); ?>
                            <li>
                                <a class="sched-phase" href="<?= e((string) $url) ?>" aria-label="<?= e($p['phase'] . ': ' . $p['pct'] . '% · ' . $p['note']) ?>">
                                    <span class="sched-phase-name"><?= e($p['phase']) ?> <small class="text-muted">· <?= e($p['owner']) ?></small></span>
                                    <span class="sched-phase-bar <?= $tone($p['pct']) ?>" aria-hidden="true"><span style="width: <?= max(0, min(100, $p['pct'])) ?>%"></span></span>
                                    <span class="sched-phase-pct"><?= (int) $p['pct'] ?>%</span>
                                    <span class="sched-phase-note"><?= e($p['note']) ?></span>
                                    <?= smsIcon('ti-chevron-right', ['aria-hidden' => 'true', 'class' => 'text-muted']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-dash-sign-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-dash-sign-h"><?= smsIcon('ti-chart-line', ['aria-hidden' => 'true']) ?> Sign-ins per day</h2>
                        <span class="sched-sub">Last 14 days · today so far</span>
                    </div>
                    <?= schedChartToggle('schedSignChart', 'schedSignTable') ?>
                </div>
                <?= schedLineChart('schedSignChart', $points, ['unit' => 'sign-ins', 'partial_last' => true,
                    'aria' => 'Sign-ins per day, ' . date('j M', strtotime($days[0])) . ' to ' . date('j M', strtotime(end($days)))]) ?>
                <div id="schedSignTable" class="table-responsive sched-chart-table" hidden>
                    <table class="table table-sm sched-table mb-0">
                        <caption class="visually-hidden">Sign-ins per day, last 14 days</caption>
                        <thead><tr><th scope="col">Day</th><th scope="col" class="text-end">Sign-ins</th></tr></thead>
                        <tbody>
                            <?php foreach (array_reverse($signIns, true) as $d => $n): ?>
                                <tr><td><?= e(date('D, j M', strtotime($d))) ?><?= $d === schedToday() ? ' <small class="text-muted">(so far)</small>' : '' ?></td><td class="text-end fw-semibold"><?= (int) $n ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-6 col-xl-4">
        <section class="card sched-card h-100" aria-labelledby="sched-dash-role-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-dash-role-h"><?= smsIcon('ti-list-details', ['aria-hidden' => 'true']) ?> Actions by role</h2>
                        <span class="sched-sub">Audit entries, <?= e($weekFrom) ?></span>
                    </div>
                    <?= $link($logsUrl, 'Audit Logs') ?>
                </div>
                <?= schedBarList(array_map(static fn(string $role, int $n): array => ['label' => schedRoleLabel($role), 'value' => $n],
                    array_keys($byRole), array_values($byRole)), 'audit entries') ?>
            </div>
        </section>
    </div>
    <div class="col-12 col-lg-6 col-xl-4">
        <section class="card sched-card h-100" aria-labelledby="sched-dash-ai-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-dash-ai-h"><?= smsIcon('ti-brain', ['aria-hidden' => 'true']) ?> AI model health</h2>
                        <span class="sched-sub">Each model must beat its simple rule to stay active</span>
                    </div>
                </div>
                <table class="table table-sm sched-table mb-2">
                    <thead><tr><th scope="col">Model</th><th scope="col">Model vs rule</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($models as $m):
                            $status = $modelStatus($m);
                            $beats = schedAiModelBeatsRule($m); ?>
                            <tr>
                                <td class="fw-semibold text-nowrap"><?= e($m['short']) ?> v<?= (int) $m['version'] ?></td>
                                <td class="text-nowrap">
                                    <span title="<?= e(ucfirst(schedAiMetricLabel($m['metric'])) . '. Rule: ' . $m['rule']) ?>"><?= e(schedAiScoreText($m)) ?></span>
                                    <?= $beats ? '' : '<span class="sched-ai-status is-off ms-1">below rule</span>' ?>
                                </td>
                                <td><span class="sched-ai-status <?= $status === 'Active' ? 'is-active' : ($status === 'Low data' ? 'is-low' : 'is-off') ?>">
                                    <?= smsIcon($status === 'Active' ? 'ti-circle-check' : ($status === 'Low data' ? 'ti-alert-triangle' : 'ti-circle-off'), ['aria-hidden' => 'true']) ?> <?= e($status) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?= schedPageLink('ai-model-training', 'Manage models') ?>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-4">
        <section class="card sched-card h-100" aria-labelledby="sched-dash-ins-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-dash-ins-h"><?= smsIcon('ti-bulb', ['aria-hidden' => 'true']) ?> Insights</h2>
                        <span class="sched-sub">Computed from this term's data</span>
                    </div>
                    <span class="badge rounded-pill text-bg-light border">Rule-based</span>
                </div>
                <?php if (!$isOpenTerm): ?>
                    <p class="text-muted small mb-0">Insights are computed for the open term only.</p>
                <?php elseif (!$insights): ?>
                    <p class="text-muted small mb-0">Nothing stands out today.</p>
                <?php else: ?>
                    <ul class="sched-insights">
                        <?php foreach ($insights as $i): ?>
                            <li class="is-<?= e($i['tone']) ?>"><?= smsIcon($i['icon'], ['aria-hidden' => 'true']) ?>
                                <span><?= e($i['text']) ?><?php if (($insightLink[$i['key']] ?? '') !== ''): ?> <small class="d-block mt-1"><?= $insightLink[$i['key']] ?></small><?php endif; ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?php if ($requests): ?>
<section class="card sched-card" aria-labelledby="sched-dash-req-h">
    <div class="card-body">
        <div class="sched-card-head">
            <h2 id="sched-dash-req-h"><?= smsIcon('ti-user-plus', ['aria-hidden' => 'true']) ?> Account requests</h2>
            <span class="sched-sub"><?= $forwarded ?> forwarded by Admin need your decision</span>
        </div>
        <ul class="sched-notices mb-0">
            <?php foreach ($requests as $r): ?>
                <li><?= smsIcon($r['forwarded'] ? 'ti-arrow-forward-up' : 'ti-clock', ['aria-hidden' => 'true']) ?>
                    <span><strong><?= e($r['type']) ?></strong> · <?= e($r['for']) ?>
                        <small class="d-block text-muted"><?= $r['forwarded'] ? 'Forwarded by Admin' : 'With the Admin' ?> · <?= e($when($r['at'])) ?></small></span></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($usersUrl): ?><p class="small text-muted mt-2 mb-0">Create or change the accounts in <?= $link($usersUrl, 'User Accounts') ?></p><?php endif; ?>
    </div>
</section>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
