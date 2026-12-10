<?php
/**
 * SMS 2 - Class Schedule - Faculty Home (P21, Dashboards and AI screen 08)
 *
 * A Faculty member's dashboard, own data only:
 *   1 scorecards: teaching load against the limit, class meetings this week, contact hours,
 *     substitute duties     2 teaching hours per day (the longest day stands out)
 *   3 today's classes (before classes start: the first day of classes)
 *   4 load by subject       5 rule-based insights       6 data and AI notice
 * Below: quick links and the latest notices. The deadline or published banner stays on top.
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
$pageBannerDescription = 'Your load, your week in numbers, and what stands out.';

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

// The week to count: this week while classes run, otherwise the first week of classes.
$weeks = schedTermWeeks();
$thisMonday = date('Y-m-d', strtotime($today . ' -' . ((int) date('N', strtotime($today)) - 1) . ' days'));
$isCurrentWeek = in_array($thisMonday, $weeks, true);
$monday = $isCurrentWeek ? $thisMonday : ($weeks[0] ?? $thisMonday);
$items = $teacher ? schedTeacherWeek($teacherId, $monday) : [];
$onLeave = count(array_filter($items, static fn(array $it): bool => $it['kind'] === 'leave'));
$examOff = count(array_filter($items, static fn(array $it): bool => $it['kind'] === 'no_class'));   // exam days: no class

// The day to show: today while classes run, the first day of classes before they start.
$dayDate = null;
if ($term) {
    if ($today >= $term['classes_start'] && $today <= $term['classes_end']) {
        $dayDate = $today;
    } elseif ($today < $term['classes_start']) {
        $dayDate = $term['classes_start'];
    }
}
$dayItems = [];
if ($teacher && $dayDate !== null) {
    $dayMonday = date('Y-m-d', strtotime($dayDate . ' -' . ((int) date('N', strtotime($dayDate)) - 1) . ' days'));
    $dayItems = array_values(array_filter(array_merge(schedTeacherWeek($teacherId, $dayMonday), schedProctorWeek($teacherId, $dayMonday)),
        static fn(array $it): bool => $it['date'] === $dayDate));
    usort($dayItems, static fn(array $x, array $y): int => strcmp($x['start'], $y['start']));
}

$notices = schedTeacherNoticeRows()[$teacherId] ?? [];
$contactHours = schedContactHours($rows);
$tentative = !$published && SCHED_FACULTY_SEES_TENTATIVE;
?>

<div class="sched-page">
<?php if (!$teacher): ?>
    <div class="alert alert-warning sched-alert" role="status">Your account is not linked to a faculty record yet. Ask the Admin to link it.</div>
<?php else:
    $hours = schedTeacherDayHours($teacherId);
    $longest = null;
    foreach ($hours as $d => $h) {
        if ($h['hours'] > 0 && ($longest === null || $h['hours'] > $hours[$longest]['hours'])) { $longest = $d; }
    }
    $dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];
    $colRows = [];
    foreach ($hours as $d => $h) {
        $colRows[] = ['label' => SCHED_DAY_SHORT[$d], 'value' => $h['hours'], 'display' => schedNum($h['hours']) . ' h', 'highlight' => $d === $longest,
            'aria' => $dayNames[$d] . ': ' . schedNum($h['hours']) . ' teaching hour' . ($h['hours'] == 1 ? '' : 's') . ', ' . $h['classes'] . ' class' . ($h['classes'] === 1 ? '' : 'es')
                . ($d === $longest ? ' (longest day)' : '')];
    }
    $bySubject = schedTeacherLoadBySubject($teacherId);
    $subjectRows = array_map(static fn(string $code, array $s): array => ['label' => $code . ' · ' . $s['sections'] . ' section' . ($s['sections'] === 1 ? '' : 's'),
        'value' => $s['units'], 'display' => (string) $s['units']], array_keys($bySubject), array_values($bySubject));
    $loadPct = (int) min(100, round($teacher['load_units'] / max(1, $teacher['max_units']) * 100));
    $over = $teacher['load_units'] > $teacher['max_units'];
    $insights = schedFacultyInsights($teacherId);
    $insightLink = [
        'prefer_not' => schedPageLink('availability-preferences', 'Availability & Preferences'),
        'leave' => schedPageLink('my-absences-coverage', 'My Absences & Coverage'),
    ];
    $weekEnd = date('Y-m-d', strtotime($monday . ' +5 days'));
    $duties = schedSubstituteDutyCount($teacherId);
    ?>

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

<?php if (!$rows): ?>
    <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0"><?= !$published && !SCHED_FACULTY_SEES_TENTATIVE ? 'Your classes and load appear here when the schedule is published.' : 'No classes to show yet. Your load appears here once you are assigned to classes.' ?></p></div></section>
<?php else: ?>

<!-- 1. Scorecards -->
<div class="row g-3">
    <?php
    echo schedDashTile('ti-scale', $over ? 'danger' : 'primary', $teacher['load_units'] . ' / ' . $teacher['max_units'], 'Teaching load',
        'units · ' . count($rows) . ' class' . (count($rows) === 1 ? '' : 'es'), null, null,
        '<div class="progress mt-1" style="height:6px" role="progressbar" aria-label="Units of the limit" aria-valuenow="' . $loadPct . '" aria-valuemin="0" aria-valuemax="100">'
        . '<div class="progress-bar ' . ($over ? 'bg-danger' : '') . '" style="width:' . $loadPct . '%"></div></div>');
    echo schedDashTile('ti-calendar-event', 'info', (string) (count($items) - $examOff), $isCurrentWeek ? 'Class meetings this week' : 'Class meetings, first week',
        date('D j', strtotime($monday)) . ' – ' . date('D j M', strtotime($weekEnd)) . ($onLeave ? ' · ' . $onLeave . ' on leave' : '') . ($examOff ? ' · ' . $examOff . ' off for exams' : ''));
    echo schedDashTile('ti-clock-hour-4', 'success', schedNum($contactHours) . ' h', 'Contact hours per week', 'same every week this term');
    echo schedDashTile('ti-user-plus', 'warning', (string) $duties, 'Substitute duties', $duties ? 'classes you cover this term' : 'none this term so far',
        null, $duties && ($u = schedPageUrl('my-absences-coverage')) ? [$u, 'My Absences & Coverage'] : null);
    ?>
</div>

<div class="row g-3">
    <!-- 2. Teaching hours per day -->
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-fh-hours-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-fh-hours-h"><?= smsIcon('ti-chart-bar', ['aria-hidden' => 'true']) ?> Teaching hours per day</h2>
                        <span class="sched-sub">A usual week this term<?= $longest !== null ? ' · ' . e($dayNames[$longest]) . ' is the longest day' : '' ?></span>
                    </div>
                </div>
                <?= schedColumnChart('schedFacultyHours', $colRows) ?>
            </div>
        </section>
    </div>
    <!-- 3. Today, or the first day of classes -->
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-fh-today-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-fh-today-h"><?= smsIcon('ti-calendar-time', ['aria-hidden' => 'true']) ?>
                            <?= $dayDate === $today ? 'Today' : 'First day of classes' ?><?= $dayDate !== null ? ' · ' . e(date('D j M', strtotime($dayDate))) : '' ?></h2>
                        <?php if ($dayDate !== null && $dayDate !== $today): ?><span class="sched-sub">Classes start <?= e(schedShortDate($dayDate)) ?></span><?php endif; ?>
                    </div>
                    <?php if ($tentative): ?><span class="badge rounded-pill text-bg-light border">Tentative</span><?php endif; ?>
                </div>
                <?php if ($dayDate === null): ?>
                    <p class="small text-muted mb-0">Classes for this term have ended.</p>
                <?php elseif (!$dayItems): ?>
                    <p class="small text-muted mb-0">No classes or duties on this day.</p>
                <?php else: ?>
                    <ul class="sched-daylist">
                        <?php foreach ($dayItems as $it): ?>
                            <li>
                                <span class="sched-daylist-time"><?= e(schedTimeRange($it['start'], $it['end'])) ?></span>
                                <span class="flex-grow-1"><?= e($it['subject'] . ' ' . $it['subject_name']) ?>
                                    <small class="d-block text-muted"><?= e($it['section']) ?> · <?= e($it['room']) ?></small>
                                    <?php if ($it['kind'] === 'no_class'): ?>
                                        <small class="d-block text-muted"><?= smsIcon('ti-calendar-off', ['aria-hidden' => 'true']) ?> No class · <?= e($it['reason']) ?></small>
                                    <?php elseif ($it['kind'] === 'proctor'): ?>
                                        <small class="d-block sched-proctor-note"><?= smsIcon('ti-clipboard-check', ['aria-hidden' => 'true']) ?> Proctor duty · <?= e($it['exam']) ?> exam</small>
                                    <?php elseif ($it['kind'] === 'leave'): ?>
                                        <small class="d-block sched-leave-note"><?= smsIcon('ti-plane-departure', ['aria-hidden' => 'true']) ?> On leave · <?= $it['substitute'] ? 'covered by ' . e($it['substitute']) : 'substitute not yet assigned' ?></small>
                                    <?php endif; ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="mb-0 mt-3"><?= schedPageLink('my-teaching-schedule', 'View full schedule', 'sched-link', $dayDate !== null ? ['week' => date('Y-m-d', strtotime($dayDate . ' -' . ((int) date('N', strtotime($dayDate)) - 1) . ' days'))] : []) ?></p>
            </div>
        </section>
    </div>
</div>

<div class="row g-3">
    <!-- 4. Load by subject -->
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-fh-subj-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-fh-subj-h"><?= smsIcon('ti-books', ['aria-hidden' => 'true']) ?> Load by subject</h2>
                        <span class="sched-sub">Units this term</span>
                    </div>
                </div>
                <?= schedBarList($subjectRows, 'units') ?>
                <p class="small text-muted mb-0 mt-3"><?= e(implode(' · ', array_map(static fn(string $code, array $s): string => $code . ' ' . $s['name'], array_keys($bySubject), array_values($bySubject)))) ?></p>
            </div>
        </section>
    </div>
    <!-- 5. Insights -->
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-fh-ins-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-fh-ins-h"><?= smsIcon('ti-bulb', ['aria-hidden' => 'true']) ?> Insights</h2>
                        <span class="sched-sub">About your own week, load and preferences</span>
                    </div>
                    <span class="badge rounded-pill text-bg-light border">Rule-based</span>
                </div>
                <ul class="sched-insights">
                    <?php foreach ($insights as $ins): ?>
                        <li class="is-<?= e($ins['tone']) ?>"><?= smsIcon($ins['icon'], ['aria-hidden' => 'true']) ?>
                            <span><?= e($ins['text']) ?><?php if (($insightLink[$ins['key']] ?? '') !== ''): ?> <small class="d-block mt-1"><?= $insightLink[$ins['key']] ?></small><?php endif; ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    </div>
</div>

<!-- 6. Data and AI notice (Data Privacy Act of 2012) -->
<div class="sched-ai-notice" role="note">
    <?= smsIcon('ti-shield-lock', ['aria-hidden' => 'true']) ?>
    <span><strong>Your data and AI:</strong> your availability, subjects and load help the teacher-match and substitute models rank suggestions for the
        Academic Officer. You never get an AI score, and no AI result decides your schedule.
        <span class="sched-link sched-link--soon" title="The privacy notice page is not built yet">Privacy notice</span></span>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-quick-h">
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
    </div>
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-notice-h">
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
