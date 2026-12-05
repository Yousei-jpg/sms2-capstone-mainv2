<?php
/**
 * SMS 2 - Class Schedule - Admin Dashboard (P01, mockup p10)
 *
 * The Super Admin's home: system health and the scheduling progress of the
 * open term. Every count agrees with the other pages of this date.
 *   Users by role       → User Accounts (User Management)
 *   Recent activity     → Activity Logs (User Management)
 *   Failed sign-ins     → Security Settings (User Management → Module Security)
 *   Progress rows       → 'Section drafts' opens the Approval Queue, 'Publish'
 *                         opens Publish Schedule, the others the Overview.
 * Super Admin only.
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
$pageBannerDescription = 'System health and the scheduling progress of the current term.';

schedPreflight('admin-dashboard');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('admin-dashboard');

$term = schedCurrentTerm();
$accounts = schedAccountCounts();
$totalAccounts = array_sum($accounts);
$now = strtotime(schedNow());
$failed24 = array_sum(array_map(static fn(array $f): int => $f['attempts'],
    array_filter(schedFailedSignIns(), static fn(array $f): bool => strtotime($f['at']) >= $now - 86400)));
$requests = schedAccountRequests();
$forwarded = count(array_filter($requests, static fn(array $r): bool => $r['forwarded']));
$progress = schedSchedulingProgress();
$activity = array_slice(schedRecentActivity(), 0, 6);

// Pages of the User Management module, when this account can open it.
$um = static fn(string $page, array $q = []): ?string => userCanAccessModule('user-management')
    ? BASE_URL . '/modules/user-management/pages/' . $page . '.php' . ($q ? '?' . http_build_query($q) : '') : null;
$usersUrl = $um('user-accounts');
$logsUrl = $um('activity-logs');
$securityUrl = $um('module-security', ['focus' => 'scheduling']);
$when = static function (string $at) use ($now): string {
    $d = date('Y-m-d', strtotime($at));
    if ($d === date('Y-m-d', $now)) { return date('g:i A', strtotime($at)); }
    if ($d === date('Y-m-d', $now - 86400)) { return 'Yesterday ' . date('g:i A', strtotime($at)); }
    return date('D, j M', strtotime($at));
};
$tone = static fn(int $pct): string => $pct >= 100 ? 'is-done' : ($pct >= 40 ? 'is-on' : ($pct > 0 ? 'is-low' : 'is-none'));
$link = static function (?string $url, string $label): string {
    return $url === null ? '' : '<a class="sched-link" href="' . e($url) . '">' . e($label) . ' ' . smsIcon('arrow-right', ['aria-hidden' => 'true']) . '</a>';
};
?>

<div class="sched-page">
<div class="row g-3">
    <?php
    $tiles = [
        ['ti-users', 'info', (string) $totalAccounts, 'Active accounts', 'all roles', null],
        ['ti-calendar-check', 'success', $term ? 'Open' : 'None', 'Current term', $term ? schedTermLabel($term) : 'No term is open', null],
        ['ti-shield-x', 'danger', (string) $failed24, 'Failed sign-ins (24 h)', null, $securityUrl ? [$securityUrl, 'View in Security Settings'] : null],
        ['ti-user-plus', 'warning', (string) count($requests), 'Account requests', $forwarded . ' forwarded by Admin', null],
    ];
    foreach ($tiles as [$icon, $kind, $value, $label, $note, $go]): ?>
        <div class="col-12 col-sm-6 col-xl-3">
            <section class="card sched-card sched-kpi <?= e($kind) ?> h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <span class="stat-icon flex-shrink-0" style="width:2.6rem;height:2.6rem"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></span>
                    <div>
                        <div class="sched-dash-value <?= $kind === 'danger' && $value !== '0' ? 'text-danger' : '' ?>"><?= e($value) ?></div>
                        <div class="small"><?= e($label) ?></div>
                        <?php if ($note !== null): ?><div class="small <?= $kind === 'success' ? 'text-success fw-semibold' : 'text-muted' ?>"><?= e($note) ?></div><?php endif; ?>
                        <?php if ($go): ?><a class="small text-danger fw-semibold" href="<?= e($go[0]) ?>"><?= e($go[1]) ?></a><?php endif; ?>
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
                    <span class="sched-sub">Click a phase to open it</span>
                </div>
                <?php if (!$term): ?>
                    <p class="text-muted mb-0">No term is open. Open one in <?= schedPageLink('academic-term-setup', 'Academic Term Setup') ?>.</p>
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
        <section class="card sched-card h-100" aria-labelledby="sched-dash-users-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-dash-users-h"><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Users by role</h2>
                    <?= $link($usersUrl, 'Manage users') ?>
                </div>
                <table class="table sched-table mb-0">
                    <tbody>
                        <?php foreach ($accounts as $role => $n): ?>
                            <tr><td><?= e(schedRoleLabel($role)) ?></td><td class="text-end fw-semibold"><?= (int) $n ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td>Active accounts</td><td class="text-end text-primary"><?= (int) $totalAccounts ?></td></tr></tfoot>
                </table>
            </div>
        </section>
    </div>
</div>

<section class="card sched-card" aria-labelledby="sched-dash-act-h">
    <div class="card-body">
        <div class="sched-card-head">
            <h2 id="sched-dash-act-h"><?= smsIcon('ti-history', ['aria-hidden' => 'true']) ?> Recent system activity</h2>
            <?= $link($logsUrl, 'View all audit logs') ?>
        </div>
        <div class="table-responsive">
            <table class="table sched-table submodule-table mb-0">
                <thead><tr><th scope="col">Time</th><th scope="col">User</th><th scope="col">Role</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    <?php foreach ($activity as $a): ?>
                        <tr>
                            <td class="text-nowrap"><?= e($when($a['at'])) ?></td>
                            <td class="fw-semibold text-nowrap"><?= e($a['user']) ?></td>
                            <td class="text-nowrap"><?= $a['role'] ? e(schedRoleLabel($a['role'])) : '—' ?></td>
                            <td><?= e($a['action']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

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
