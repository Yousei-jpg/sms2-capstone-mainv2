<?php
/**
 * SMS 2 - Class Schedule - Substitute Assignment Tracker (P17, mockup p36)
 *
 * Absence requests arrive automatically: approved leave (leave.approved from
 * Faculty Management) and missed classes (attendance.no_show). Each lists the
 * classes the absence affects; the officer covers each with a substitute or a
 * make-up class. The officer sees only the leave category.
 *   Academic Officer (full): requests, detail, suggested substitutes, Assign.
 *   Super Admin (view only): requests and detail.
 * ?absence=ID opens a request; &class=DATE:ROW picks the class to cover.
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
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('substitute-assignment-tracker');

$isOfficer = schedCanEdit('substitute-assignment-tracker');
$absences = array_values(schedAbsences());
// Pending first, then by first date.
usort($absences, static fn(array $a, array $b): int => [$a['status'] === 'covered' ? 1 : 0, $a['date']] <=> [$b['status'] === 'covered' ? 1 : 0, $b['date']]);
$byId = array_column($absences, null, 'id');
$openId = (int) ($_GET['absence'] ?? 0);
$open = $byId[$openId] ?? ($absences[0] ?? null);

// The class being covered: the one asked for, else the first one still needing a substitute.
$pick = null;
if ($open) {
    $want = (string) ($_GET['class'] ?? '');
    foreach ($open['classes'] as $c) {
        if ($c['key'] === $want) { $pick = $c; }
    }
    if ($pick === null) {
        foreach ($open['classes'] as $c) {
            if ($c['substitute_id'] === null) { $pick = $c; break; }
        }
    }
}
$suggestions = $open && $pick && $isOfficer ? schedSubstituteSuggestions($open, $pick) : [];
$sourceLabel = static fn(array $a): string => $a['source'] === 'leave' ? 'Leave · ' . $a['category'] : 'Missed class · recorded by Attendance';
$pageUrl = static fn(array $q): string => (string) schedPageUrl('substitute-assignment-tracker', $q);
?>

<div class="sched-page">
<?php schedViewOnlyNotice('substitute-assignment-tracker'); ?>

<div class="row g-3">
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-abs-list-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-abs-list-h"><?= smsIcon('ti-user-x', ['aria-hidden' => 'true']) ?> Absence requests</h2>
                    <span class="sched-sub"><?= schedOpenAbsenceRequests() ?> pending</span>
                </div>
                <?php if (!$absences): ?>
                    <p class="text-muted mb-0">No absences. Approved leave and missed classes appear here automatically.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm sched-table submodule-table" id="schedAbsences">
                            <thead><tr><th scope="col">Teacher</th><th scope="col">Dates</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($absences as $a):
                                    $isOpen = $open && $a['id'] === $open['id']; ?>
                                    <tr class="<?= $isOpen ? 'is-selected' : '' ?>">
                                        <td class="sched-code"><a href="<?= e($pageUrl(['absence' => $a['id']])) ?>" <?= $isOpen ? 'aria-current="true"' : '' ?>><?= e($a['teacher']) ?></a>
                                            <small class="d-block text-muted"><?= count($a['classes']) ?> class<?= count($a['classes']) === 1 ? '' : 'es' ?> · <?= (int) $a['covered_count'] ?> covered</small></td>
                                        <td class="text-nowrap"><?= e($a['dates_label']) ?></td>
                                        <td class="text-nowrap"><?= $a['status'] === 'covered' ? schedStatusBadge('Covered') : '<span class="badge-sms badge-sms--warning">Pending</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mb-0">Created automatically from approved leave in Faculty Management and missed classes recorded by Attendance.
                        A request stays <strong>Pending</strong> until every class is covered.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-7">
        <?php if ($open): ?>
        <section class="card sched-card" aria-labelledby="sched-abs-detail-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-abs-detail-h"><?= smsIcon('ti-arrows-exchange', ['aria-hidden' => 'true']) ?> <?= e($open['teacher']) ?> · <?= e($open['dates_label']) ?></h2>
                    <?= $open['status'] === 'covered' ? schedStatusBadge('Covered') : '<span class="badge-sms badge-sms--warning">Pending</span>' ?>
                </div>
                <p class="small text-muted"><?= e($sourceLabel($open)) ?><?= $open['half_day'] ? ' · ' . e($open['half_day']) : '' ?>
                    · <?= $open['source'] === 'leave' ? 'approved in Faculty Management' : 'received' ?> <?= e(schedWhen($open['approved_at'] ?? $open['received_at'])) ?></p>

                <?php if (!$open['classes']): ?>
                    <p class="text-muted mb-0">The teacher has no classes on these dates.</p>
                <?php endif; ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($open['classes'] as $c):
                        $isPick = $pick && $c['key'] === $pick['key'];
                        $makeUp = schedPageUrl('special-class-scheduling', ['kind' => 'makeup', 'subject' => $c['subject'], 'group' => $c['section'],
                                                                           'teacher' => $open['teacher_id'], 'missed' => $c['date']]); ?>
                        <div class="sched-cover<?= $isPick ? ' is-picked' : '' ?>">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <strong><?= e($c['subject'] . ' · ' . $c['section']) ?></strong>
                                <span class="small text-muted"><?= e(date('D j M', strtotime($c['date']))) ?> · <?= e(schedTimeRange($c['start'], $c['end'])) ?> · <?= e($c['room']) ?></span>
                                <span class="ms-auto"><?= $c['substitute_id'] !== null ? schedStatusBadge('Covered') : '<span class="badge-sms badge-sms--warning">Needs substitute</span>' ?></span>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                <span class="small">Substitute: <?= $c['substitute'] ? '<strong>' . e($c['substitute']) . '</strong>' : '—' ?></span>
                                <?php if ($isOfficer): ?>
                                    <span class="ms-auto d-flex flex-wrap gap-2">
                                        <?php if (!$isPick): ?>
                                            <a class="btn btn-light btn-sm" href="<?= e($pageUrl(['absence' => $open['id'], 'class' => $c['key']])) ?>">
                                                <?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> <?= $c['substitute_id'] !== null ? 'Change' : 'Find substitute' ?></a>
                                        <?php endif; ?>
                                        <?php if ($c['substitute_id'] === null && $makeUp): ?>
                                            <a class="btn btn-light btn-sm" href="<?= e($makeUp) ?>"><?= smsIcon('ti-star', ['aria-hidden' => 'true']) ?> Schedule a make-up class</a>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($isOfficer && $pick): ?>
                    <h3 class="h6 mt-4 mb-2"><?= smsIcon('ti-list-numbers', ['aria-hidden' => 'true']) ?> Suggested substitutes for <?= e($pick['subject']) ?> · <?= e(date('D j M', strtotime($pick['date']))) ?> <?= e(schedTime($pick['start'])) ?></h3>
                    <?php if (!$suggestions): ?>
                        <p class="text-muted small">No teacher is free at that time. Schedule a make-up class instead.</p>
                    <?php else: ?>
                        <ol class="sched-subs">
                            <?php foreach ($suggestions as $i => $s):
                                $notes = ['Free ' . schedTimeRange($pick['start'], $pick['end']),
                                          $s['qualified'] ? 'qualified for ' . $pick['subject'] : 'not qualified for ' . $pick['subject'],
                                          $s['load'] . '/' . $s['max'] . ' u'];
                                if ($s['prefer_not']) { $notes[] = 'marked \'prefer not\''; }
                                if ($s['no_availability']) { $notes[] = 'no availability submitted'; }
                                $isCurrent = $pick['substitute_id'] === $s['teacher_id']; ?>
                                <li>
                                    <span class="sched-subs-rank"><?= $i + 1 ?></span>
                                    <span class="flex-grow-1"><strong><?= e($s['name']) ?></strong><small class="d-block text-muted"><?= e(implode(' · ', $notes)) ?></small></span>
                                    <?php if ($isCurrent): ?>
                                        <span class="badge-sms badge-sms--success">Assigned</span>
                                    <?php else: ?>
                                        <?= schedActionButton('assign_substitute', ['absence' => $open['id'], 'class' => $pick['key'], 'teacher' => $s['teacher_id']],
                                            'Preview only: ' . $s['name'] . ' is not assigned yet. When assigned, they get a dated duty in My Schedule and a notice, and Faculty Management receives substitution.assigned.',
                                            'btn btn-sm text-nowrap flex-shrink-0 ' . ($i === 0 ? 'btn-primary' : 'btn-light'), 'Assign ' . $s['name'], 'Assign') ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <p class="small text-muted">Ranked: free at that time, then qualified for the subject, then under the unit limit, then the lightest load.</p>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <?php $roomUrl = schedPageUrl('room-availability-checker', ['day' => (int) date('N', strtotime($pick['date'])), 'from' => $pick['start'], 'to' => $pick['end'],
                            'type' => schedRoomByCode($pick['room'])['room_type'] ?? '', 'seats' => (int) (schedSectionRows()[$pick['section']]['max_students'] ?? 0)]); ?>
                        <?php if ($roomUrl): ?>
                            <a class="btn btn-light btn-sm" href="<?= e($roomUrl) ?>"><?= smsIcon('ti-door-enter', ['aria-hidden' => 'true']) ?> Check room availability</a>
                        <?php endif; ?>
                        <span class="small text-muted">No substitute? Schedule a make-up class (Special Class Scheduling).</span>
                    </div>
                <?php endif; ?>
                <p class="small text-muted mt-3 mb-0">When every class is covered, <?= e($open['teacher']) ?> is notified. Only the leave category reaches Class Scheduling; documents stay in Faculty Management.</p>
            </div>
        </section>
        <?php else: ?>
            <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0">Pick a request to see the classes it affects.</p></div></section>
        <?php endif; ?>
    </div>
</div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
