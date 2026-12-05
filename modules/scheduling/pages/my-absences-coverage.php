<?php
/**
 * SMS 2 - Class Schedule - My Absences & Coverage (P24, mockup p44)
 *
 * Approved leave (leave.approved from Faculty Management) and missed classes
 * (attendance.no_show) arrive here automatically, with the classes they affect
 * and who covers each. Leave itself is filed in Faculty Management; Class
 * Scheduling has no absence form. Own data only.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'My Absences & Coverage';
$activeModule = 'scheduling';
$activePage   = 'my-absences-coverage';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'My Absences & Coverage', 'url' => null],
];
$pageBannerIcon = 'ti-user-x';
$pageBannerDescription = 'Your approved leave and missed classes, and who covers each class.';

schedPreflight('my-absences-coverage');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('my-absences-coverage');

$teacherId = schedCurrentTeacherId();
$teacher = schedTeacher($teacherId);
$absences = $teacher ? array_values(schedAbsences($teacherId)) : [];
usort($absences, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));
$published = schedIsPublished();
// Leave is filed in Faculty Management; link there only when this account can open it.
$leaveUrl = userCanAccessModule('faculty') ? BASE_URL . '/modules/faculty/pages/leave-application-approval.php' : null;
$sourceLabel = static fn(array $a): string => $a['source'] === 'leave'
    ? 'Leave · ' . $a['category']
    : 'Missed class · Attendance';
?>

<div class="sched-page">
<?php if (!$teacher): ?>
    <div class="alert alert-warning sched-alert" role="status">Your account is not linked to a faculty record yet. Ask the Admin to link it.</div>
<?php else: ?>

<div class="row g-3">
    <div class="col-12 col-xl-7 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-abs-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-abs-h"><?= smsIcon('ti-user-x', ['aria-hidden' => 'true']) ?> My absences</h2></div>
                <?php if (!$absences): ?>
                    <p class="text-muted mb-0">No absences. Approved leave and missed classes appear here automatically.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table sched-table submodule-table">
                            <thead><tr><th scope="col">Dates</th><th scope="col">Source</th><th scope="col">Classes</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($absences as $a): ?>
                                    <tr>
                                        <td class="sched-code"><?= e($a['dates_label']) ?><?= $a['half_day'] ? ' · ' . e($a['half_day']) : '' ?></td>
                                        <td><?= e($sourceLabel($a)) ?></td>
                                        <td><?= count($a['classes']) ?></td>
                                        <td><?= $a['status'] === 'covered' ? schedStatusBadge('Covered') : '<span class="badge-sms badge-sms--warning">Pending</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mb-0">Approved leave and missed classes arrive here automatically from Faculty Management and Attendance.</p>
                <?php endif; ?>
            </div>
        </section>

        <?php foreach ($absences as $a): ?>
            <section class="card sched-card" aria-label="Affected classes on <?= e($a['dates_label']) ?>">
                <div class="card-body">
                    <div class="sched-card-head"><h2><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> Affected classes · <?= e($a['dates_label']) ?></h2></div>
                    <?php if (!$a['classes']): ?>
                        <p class="text-muted mb-0">You have no classes on <?= $a['date'] === $a['date_to'] ? 'that day' : 'those days' ?>.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table sched-table submodule-table">
                                <thead><tr><th scope="col">Date</th><th scope="col">Class</th><th scope="col">Time</th><th scope="col">Room</th><th scope="col">Substitute</th></tr></thead>
                                <tbody>
                                    <?php foreach ($a['classes'] as $c): ?>
                                        <tr>
                                            <td class="text-nowrap"><?= e(date('D j M', strtotime($c['date']))) ?></td>
                                            <td><strong><?= e($c['subject']) ?></strong> · <?= e($c['section']) ?></td>
                                            <td class="text-nowrap"><?= e(schedTimeRange($c['start'], $c['end'])) ?></td>
                                            <td><?= e($c['room']) ?></td>
                                            <td><?= $c['substitute'] ? e($c['substitute']) : '<span class="badge-sms badge-sms--warning">Not yet assigned</span>' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mb-0"><?= $published
                            ? 'Found automatically from your published schedule. You get a notice when every class is covered.'
                            : 'Found from your tentative schedule; matched again when the schedule is published. You get a notice when every class is covered.' ?></p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <div class="col-12 col-xl-5 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-need-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-need-h"><?= smsIcon('ti-plane-departure', ['aria-hidden' => 'true']) ?> Need to be absent?</h2></div>
                <p class="small">File leave once, in <strong>Faculty Management</strong>. When it is approved, your classes are sent to the Academic Officer for cover.</p>
                <?php if ($leaveUrl): ?>
                    <a class="btn btn-primary" href="<?= e($leaveUrl) ?>"><?= smsIcon('ti-external-link', ['aria-hidden' => 'true']) ?> File leave in Faculty Management</a>
                <?php else: ?>
                    <span class="btn btn-primary disabled" aria-disabled="true"><?= smsIcon('ti-external-link', ['aria-hidden' => 'true']) ?> File leave in Faculty Management</span>
                    <p class="small text-muted mt-2 mb-0">Your account can't open Faculty Management yet. Ask the Admin to give your role access to it.</p>
                <?php endif; ?>
            </div>
        </section>
        <section class="card sched-card" aria-labelledby="sched-recv-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-recv-h"><?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?> What Class Scheduling receives</h2></div>
                <div class="alert alert-info sched-alert d-flex gap-2">
                    <?= smsIcon('ti-shield-lock', ['aria-hidden' => 'true']) ?>
                    <span>Only the dates, half day and leave category. Certificates and other documents stay in Faculty Management.</span>
                </div>
                <p class="small text-muted mt-2 mb-0">To change or cancel leave, use Faculty Management; a cancelled leave removes the request here.</p>
            </div>
        </section>
    </div>
</div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
