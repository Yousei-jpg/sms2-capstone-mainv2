<?php
/**
 * SMS 2 - Class Schedule - Faculty Home (P21, mockup p41)
 *
 * A Faculty member's home: deadline or schedule banner, this week's classes,
 * load summary, quick links and the latest notices. Own data only.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Faculty Home';
$activeModule = 'scheduling';
$activePage   = 'faculty-home';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Faculty Home', 'url' => null],
];
$pageBannerIcon = 'ti-home';
$pageBannerDescription = 'Your classes this week, your load and the latest notices.';

schedPreflight('faculty-home');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('faculty-home');

$teacherId = schedCurrentTeacherId();
$teacher = schedTeacher($teacherId);
$term = schedCurrentTerm();
$today = schedToday();
$published = schedIsPublished();
$rows = schedTeacherScheduleRows($teacherId);
$submission = schedAvailabilitySubmissionRows()[$teacherId] ?? null;
$availDeadline = schedDeadline('faculty_availability');

// The week to show: this week while classes run, otherwise the first week of classes.
$weeks = schedTermWeeks();
$thisMonday = date('Y-m-d', strtotime($today . ' -' . ((int) date('N', strtotime($today)) - 1) . ' days'));
$isCurrentWeek = in_array($thisMonday, $weeks, true);
$monday = $isCurrentWeek ? $thisMonday : ($weeks[0] ?? $thisMonday);
$items = $teacher ? schedTeacherWeek($teacherId, $monday) : [];
$byDay = [];
foreach ($items as $it) { $byDay[$it['day']][] = $it; }
$todayNum = (int) date('N', strtotime($today));
$openDay = $isCurrentWeek && $todayNum <= 6 ? $todayNum : (array_key_first($byDay) ?? 1);
$notices = schedTeacherNoticeRows()[$teacherId] ?? [];
$contactHours = schedContactHours($rows);
?>

<div class="sched-page">
<?php if (!$teacher): ?>
    <div class="alert alert-warning sched-alert" role="status">Your account is not linked to a faculty record yet. Ask the Admin to link it.</div>
<?php else: ?>

<?php if ($availDeadline && $availDeadline['due_date'] >= $today): ?>
    <div class="alert alert-warning sched-alert d-flex flex-wrap align-items-center gap-2" role="status">
        <?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?>
        <span>Submit your availability for <strong><?= e(schedTermLabel($term)) ?></strong> by <strong><?= e(schedShortDate($availDeadline['due_date'])) ?></strong>.
            <?= $submission ? 'You submitted on ' . e(date('j M, g:i A', strtotime($submission['submitted_at']))) . '; you can still change it.' : 'You have not submitted it yet.' ?></span>
        <span class="ms-auto"><?= schedPageLink('availability-preferences', $submission ? 'Review availability' : 'Submit availability') ?></span>
    </div>
<?php elseif ($published): ?>
    <div class="alert alert-info sched-alert d-flex gap-2" role="status">
        <?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?>
        <span>Your <strong><?= e(schedTermLabel($term)) ?></strong> schedule is published. Classes start <?= e(schedShortDate($term['classes_start'])) ?>.</span>
    </div>
<?php endif; ?>
<?php schedTentativeNotice(); ?>

<div class="row g-3">
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-week-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-week-h"><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> <?= $isCurrentWeek ? 'This week' : 'First week of classes' ?></h2>
                    <?= schedPageLink('my-teaching-schedule', 'View full schedule', 'sched-link', ['week' => $monday]) ?>
                </div>
                <?php if (!$rows): ?>
                    <p class="text-muted mb-0">No classes to show yet.</p>
                <?php else: ?>
                    <div class="sched-daytiles" role="tablist" aria-label="Days">
                        <?php for ($d = 1; $d <= 6; $d++):
                            $date = date('Y-m-d', strtotime($monday . ' +' . ($d - 1) . ' days'));
                            $n = count($byDay[$d] ?? []); ?>
                            <button type="button" class="sched-daytile<?= $d === $openDay ? ' is-on' : '' ?>" role="tab" aria-selected="<?= $d === $openDay ? 'true' : 'false' ?>"
                                    data-day-tile="<?= $d ?>" aria-controls="sched-day-<?= $d ?>">
                                <span><?= SCHED_DAY_SHORT[$d] ?></span>
                                <strong><?= (int) date('j', strtotime($date)) ?></strong>
                                <small><?= $n ?> class<?= $n === 1 ? '' : 'es' ?></small>
                            </button>
                        <?php endfor; ?>
                    </div>
                    <?php for ($d = 1; $d <= 6; $d++):
                        $date = date('Y-m-d', strtotime($monday . ' +' . ($d - 1) . ' days')); ?>
                        <div id="sched-day-<?= $d ?>" role="tabpanel" data-day-panel="<?= $d ?>" <?= $d === $openDay ? '' : 'hidden' ?>>
                            <h3 class="h6 mt-3 mb-2"><?= $date === $today ? 'Today · ' : '' ?><?= e(date('D j M', strtotime($date))) ?></h3>
                            <?php if (empty($byDay[$d])): ?>
                                <p class="small text-muted mb-0">No classes.</p>
                            <?php else: ?>
                                <ul class="sched-daylist">
                                    <?php foreach ($byDay[$d] as $it): ?>
                                        <li>
                                            <span class="sched-daylist-time"><?= e(schedTimeRange($it['start'], $it['end'])) ?></span>
                                            <span class="flex-grow-1"><?= e($it['subject'] . ' ' . $it['subject_name']) ?>
                                                <small class="d-block text-muted"><?= e($it['section']) ?> · <?= e($it['room']) ?></small>
                                                <?php if ($it['kind'] === 'leave'): ?>
                                                    <small class="d-block sched-leave-note"><?= smsIcon('ti-plane-departure', ['aria-hidden' => 'true']) ?> On leave · <?= $it['substitute'] ? 'covered by ' . e($it['substitute']) : 'substitute not yet assigned' ?></small>
                                                <?php endif; ?></span>
                                            <span class="sched-link sched-link--soon" title="Class lists come from the Registrar after enrolment">Class list</span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-5 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-load-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-load-h"><?= smsIcon('ti-scale', ['aria-hidden' => 'true']) ?> Load summary</h2></div>
                <p class="mb-2"><span class="sched-big-num"><?= (int) $teacher['load_units'] ?></span>
                    <span class="text-muted small">of <?= (int) $teacher['max_units'] ?> units · <?= count($rows) ?> class<?= count($rows) === 1 ? '' : 'es' ?> · <?= e(schedNum($contactHours)) ?> contact hours / week</span></p>
                <?php $tone = $teacher['load_units'] > $teacher['max_units'] ? 'over' : ($teacher['load_units'] === $teacher['max_units'] ? 'full' : 'ok'); ?>
                <span class="sched-load-bar is-<?= $tone ?>" role="img" aria-label="<?= (int) $teacher['load_units'] ?> of <?= (int) $teacher['max_units'] ?> units">
                    <span style="width: <?= min(100, round($teacher['load_units'] / max(1, $teacher['max_units']) * 100)) ?>%"></span></span>
            </div>
        </section>
        <section class="card sched-card" aria-labelledby="sched-quick-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-quick-h"><?= smsIcon('ti-bolt', ['aria-hidden' => 'true']) ?> Quick links</h2></div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ([['my-absences-coverage', 'ti-user-x', 'My absences & coverage'], ['availability-preferences', 'ti-hand-stop', 'Availability & preferences'],
                                    ['room-availability-checker', 'ti-door', 'Find a free room']] as [$slug, $icon, $label]):
                        $u = schedPageUrl($slug); if (!$u) { continue; } ?>
                        <a class="btn btn-light btn-sm sched-btn-soft" href="<?= e($u) ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <section class="card sched-card" aria-labelledby="sched-notice-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-notice-h"><?= smsIcon('ti-bell', ['aria-hidden' => 'true']) ?> Latest notices</h2></div>
                <?php if (!$notices): ?>
                    <p class="small text-muted mb-0">No notices yet.</p>
                <?php else: ?>
                    <ul class="sched-notices">
                        <?php foreach (array_slice($notices, 0, 5) as $n): ?>
                            <li><?= smsIcon($n['icon'], ['aria-hidden' => 'true']) ?><span class="flex-grow-1"><?= e($n['text']) ?></span>
                                <small class="text-muted text-nowrap"><?= e(date('j M', strtotime($n['at']))) ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
