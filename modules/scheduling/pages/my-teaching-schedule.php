<?php
/**
 * SMS 2 - Class Schedule - My Schedule (P22, mockup p42)
 *
 * The Faculty member's own classes, week by week, with dated changes
 * (leave and who covers it) and proctor duties from published exams (P14
 * Publish Exams: Proctor duties card, the week grid and the list). Published classes only; before publication the
 * draft is shown as Tentative (SCHED_FACULTY_SEES_TENTATIVE). Own data only.
 * GET: week = Monday of the week (Y-m-d), view = week | list.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'My Schedule';
$activeModule = 'scheduling';
$activePage   = 'my-teaching-schedule';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'My Schedule', 'url' => null],
];
$pageBannerIcon = 'ti-calendar-week';
$pageBannerDescription = 'Your published classes, with dated changes such as leave and who covers it, and your exam proctor duties.';

schedPreflight('my-teaching-schedule');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('my-teaching-schedule');

$teacherId = schedCurrentTeacherId();
$teacher = schedTeacher($teacherId);
$today = schedToday();
$published = schedIsPublished();
$rows = $teacher ? schedTeacherScheduleRows($teacherId) : [];
$selfUrl = BASE_URL . '/modules/scheduling/pages/my-teaching-schedule.php';

// Week: the one asked for, else this week while classes run, else the first week.
$weeks = schedTermWeeks();
$thisMonday = date('Y-m-d', strtotime($today . ' -' . ((int) date('N', strtotime($today)) - 1) . ' days'));
$monday = (string) ($_GET['week'] ?? '');
if (!in_array($monday, $weeks, true)) {
    $monday = in_array($thisMonday, $weeks, true) ? $thisMonday : ($weeks[0] ?? $thisMonday);
}
$view = ($_GET['view'] ?? 'week') === 'list' ? 'list' : 'week';
$i = array_search($monday, $weeks, true);
$prev = $i !== false && $i > 0 ? $weeks[$i - 1] : null;
$next = $i !== false && $i < count($weeks) - 1 ? $weeks[$i + 1] : null;
$saturday = date('Y-m-d', strtotime($monday . ' +5 days'));
$items = $teacher ? array_merge(schedTeacherWeek($teacherId, $monday), schedProctorWeek($teacherId, $monday)) : [];
usort($items, static fn(array $x, array $y): int => [$x['date'], $x['start']] <=> [$y['date'], $y['start']]);
$duties = $teacher ? schedProctorDuties($teacherId) : [];
$weekOf = static fn(string $date): string => date('Y-m-d', strtotime($date . ' -' . ((int) date('N', strtotime($date)) - 1) . ' days'));

// Colour per subject, in the order the subjects first appear.
$subjects = array_values(array_unique(array_column($rows, 'subject')));
sort($subjects);
$tone = static function (array $it) use ($subjects, $published): string {
    if (in_array($it['kind'], ['leave', 'proctor', 'no_class'], true)) {
        return $it['kind'] === 'no_class' ? 'off' : $it['kind'];
    }
    $n = array_search($it['code'] ?? $it['subject'], $subjects, true);
    return 'subj-' . ((int) $n % 4) . ($published ? '' : ' is-tentative');
};
$dayHeads = [];
for ($d = 1; $d <= 6; $d++) {
    $dayHeads[$d] = SCHED_DAY_SHORT[$d] . ' ' . date('j', strtotime($monday . ' +' . ($d - 1) . ' days'));
}
$todayInWeek = $today >= $monday && $today <= $saturday ? (int) date('N', strtotime($today)) : null;
// Grid label: "IT301 · BSIT-41001" for classes, "Leave · pending" for dated changes.
$gridItems = array_map(static function (array $it): array {
    $it['code'] = $it['subject'];
    if ($it['kind'] === 'leave') {
        $it['subject'] = 'Leave · ' . ($it['substitute'] ? 'covered' : 'pending');
    } elseif ($it['kind'] === 'proctor') {
        $it['subject'] = 'Proctor · ' . $it['subject'] . ' · ' . $it['section'];
    } elseif ($it['kind'] === 'no_class') {
        $it['subject'] = 'No class · ' . $it['subject'] . ' · ' . $it['section'];
    } else {
        $it['subject'] = $it['subject'] . ' · ' . $it['section'];
    }
    return $it;
}, $items);
$caption = static fn(array $it): string => match ($it['kind']) {
    'leave' => ($it['substitute'] ? 'sub: ' . $it['substitute'] : 'needs substitute') . ' · ' . $it['room'],
    'proctor' => $it['exam'] . ' exam · ' . $it['room'],
    'no_class' => $it['reason'],
    default => $it['room'],
};

// Load: units per subject.
$load = [];
foreach ($rows as $r) {
    $load[$r['subject']] ??= ['sections' => 0, 'units' => 0];
    $load[$r['subject']]['sections']++;
    $load[$r['subject']]['units'] += $r['units'];
}
ksort($load);
// Exam days in this week: no regular classes.
$examDaysHere = array_filter(schedExamBreakDates(), static fn(string $reason, string $date): bool => $date >= $monday && $date <= $saturday, ARRAY_FILTER_USE_BOTH);
$weekLabel = 'Week of ' . date('D j', strtotime($monday)) . ' – ' . date('D j M Y', strtotime($saturday));
$weekNo = $i !== false ? $i + 1 : null;
?>

<div class="sched-page">
<?php if (!$teacher): ?>
    <div class="alert alert-warning sched-alert" role="status">Your account is not linked to a faculty record yet. Ask the Admin to link it.</div>
<?php else: ?>
<?php schedTentativeNotice(); ?>

<div class="d-flex flex-wrap align-items-center gap-2 sched-no-print">
    <?php if ($prev): ?>
        <a class="sched-icon-btn" href="<?= e($selfUrl . '?' . http_build_query(['week' => $prev, 'view' => $view])) ?>" aria-label="Previous week"><?= smsIcon('ti-chevron-left', ['aria-hidden' => 'true']) ?></a>
    <?php else: ?>
        <span class="sched-icon-btn is-off" aria-hidden="true"><?= smsIcon('ti-chevron-left', ['aria-hidden' => 'true']) ?></span>
    <?php endif; ?>
    <strong class="sched-week-label"><?= e($weekLabel) ?></strong>
    <?php if ($next): ?>
        <a class="sched-icon-btn" href="<?= e($selfUrl . '?' . http_build_query(['week' => $next, 'view' => $view])) ?>" aria-label="Next week"><?= smsIcon('ti-chevron-right', ['aria-hidden' => 'true']) ?></a>
    <?php else: ?>
        <span class="sched-icon-btn is-off" aria-hidden="true"><?= smsIcon('ti-chevron-right', ['aria-hidden' => 'true']) ?></span>
    <?php endif; ?>
    <?php if ($weekNo): ?><span class="small text-muted">week <?= $weekNo ?> of <?= count($weeks) ?></span><?php endif; ?>
    <span class="sched-chips ms-2" role="group" aria-label="View">
        <a class="sched-chip<?= $view === 'week' ? ' is-on' : '' ?>" href="<?= e($selfUrl . '?' . http_build_query(['week' => $monday])) ?>" <?= $view === 'week' ? 'aria-current="true"' : '' ?>>Week</a>
        <a class="sched-chip<?= $view === 'list' ? ' is-on' : '' ?>" href="<?= e($selfUrl . '?' . http_build_query(['week' => $monday, 'view' => 'list'])) ?>" <?= $view === 'list' ? 'aria-current="true"' : '' ?>>List</a>
    </span>
    <span class="ms-auto d-flex gap-2">
        <button type="button" class="btn btn-light btn-sm" data-sched-print><?= smsIcon('ti-printer', ['aria-hidden' => 'true']) ?> Print</button>
        <?php $u = schedPageUrl('my-absences-coverage'); if ($u): ?>
            <a class="btn btn-light btn-sm" href="<?= e($u) ?>"><?= smsIcon('ti-user-x', ['aria-hidden' => 'true']) ?> My absences</a>
        <?php endif; ?>
    </span>
</div>
<?php if ($examDaysHere): ?>
    <div class="alert alert-info sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-file-certificate', ['aria-hidden' => 'true']) ?>
        <span><strong><?= e(implode(', ', array_unique($examDaysHere))) ?>:</strong> no regular classes on
            <?= e(schedDateSpan((string) array_key_first($examDaysHere), (string) array_key_last($examDaysHere))) ?>. Your proctor duties for those days are listed on the right.</span>
    </div>
<?php endif; ?>
<h2 class="h5 d-none sched-print-only"><?= e($teacher['name']) ?> · <?= e($weekLabel) ?></h2>

<div class="row g-3">
    <div class="col-12 col-xl-9">
        <section class="card sched-card" aria-label="Timetable">
            <div class="card-body">
                <?php if (!$rows): ?>
                    <p class="text-muted mb-0">No classes to show.</p>
                <?php elseif ($view === 'week'): ?>
                    <?php schedRenderWeekGrid($gridItems, [], 'Your classes, ' . $weekLabel, $caption, $tone, $dayHeads, $todayInWeek); ?>
                    <div class="sched-legend mt-2">
                        <?php foreach ($subjects as $n => $code): ?>
                            <span><i class="sched-subj-key is-subj-<?= $n % 4 ?>"></i><?= e($code) ?></span>
                        <?php endforeach; ?>
                        <span><i class="sched-subj-key is-leave"></i>Dated change (leave or substitute)</span>
                        <?php if ($duties): ?><span><i class="sched-subj-key is-proctor"></i>Proctor duty (exam)</span><?php endif; ?>
                        <?php if ($examDaysHere): ?><span><i class="sched-subj-key is-off"></i>No class (exam day)</span><?php endif; ?>
                        <?php if (!$published): ?><span><i class="sched-subj-key is-tentative-key"></i>Tentative (not published)</span><?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table sched-table submodule-table">
                            <thead><tr><th scope="col">Date</th><th scope="col">Time</th><th scope="col">Class</th><th scope="col">Room</th><th scope="col">Note</th></tr></thead>
                            <tbody>
                                <?php foreach ($items as $it): ?>
                                    <tr class="<?= ['leave' => 'sched-row-soft', 'proctor' => 'sched-row-proctor', 'no_class' => 'sched-row-off'][$it['kind']] ?? '' ?>">
                                        <td class="text-nowrap"><?= e(date('D j M', strtotime($it['date']))) ?></td>
                                        <td class="text-nowrap"><?= e(schedTimeRange($it['start'], $it['end'])) ?></td>
                                        <td><span class="sched-code"><?= e($it['subject']) ?></span> · <?= e($it['section']) ?><small class="d-block text-muted"><?= e($it['subject_name']) ?></small></td>
                                        <td><?= e($it['room']) ?></td>
                                        <td><?= match ($it['kind']) {
                                            'leave' => 'On leave · ' . ($it['substitute'] ? 'covered by ' . e($it['substitute']) : 'needs substitute'),
                                            'proctor' => 'Proctor duty · ' . e($it['exam']) . ' exam',
                                            'no_class' => 'No class · ' . e($it['reason']),
                                            default => $published ? '—' : 'Tentative',
                                        } ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$items): ?><tr><td colspan="5" class="text-center text-muted py-3">No classes or duties this week.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-3 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-load-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-load-h"><?= smsIcon('ti-scale', ['aria-hidden' => 'true']) ?> Load</h2></div>
                <p class="mb-2"><span class="sched-big-num"><?= (int) $teacher['load_units'] ?></span> <span class="text-muted">/ <?= (int) $teacher['max_units'] ?> units</span></p>
                <?php $t = $teacher['load_units'] > $teacher['max_units'] ? 'over' : ($teacher['load_units'] === $teacher['max_units'] ? 'full' : 'ok'); ?>
                <span class="sched-load-bar is-<?= $t ?> mb-3" role="img" aria-label="<?= (int) $teacher['load_units'] ?> of <?= (int) $teacher['max_units'] ?> units">
                    <span style="width: <?= min(100, round($teacher['load_units'] / max(1, $teacher['max_units']) * 100)) ?>%"></span></span>
                <table class="table table-sm sched-table mb-0">
                    <thead><tr><th scope="col">Class</th><th scope="col" class="text-end">Units</th></tr></thead>
                    <tbody>
                        <?php foreach ($load as $code => $l): ?>
                            <tr><td><?= e($code) ?> × <?= (int) $l['sections'] ?> section<?= $l['sections'] === 1 ? '' : 's' ?></td><td class="text-end"><?= (int) $l['units'] ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="card sched-card" aria-labelledby="sched-proctor-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-proctor-h"><?= smsIcon('ti-clipboard-check', ['aria-hidden' => 'true']) ?> Proctor duties</h2></div>
                <?php if ($duties): ?>
                    <ul class="sched-duty-list">
                        <?php foreach ($duties as $x): ?>
                            <li>
                                <a class="sched-duty-date" href="<?= e($selfUrl . '?' . http_build_query(['week' => $weekOf($x['date']), 'view' => $view])) ?>"
                                   aria-label="<?= e('Show the week of ' . date('D j M', strtotime($x['date']))) ?>"><?= e(date('D j M', strtotime($x['date']))) ?></a>
                                <span><?= e(schedTimeRange($x['start'], $x['end'])) ?> · <strong><?= e($x['subject']) ?></strong>
                                    <small class="d-block text-muted"><?= e($x['exam'] . ' exam · ' . $x['section'] . ' · ' . $x['room']) ?></small></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else:
                    $upcoming = array_filter(schedExamPeriods(), static fn(array $p): bool => $p['to'] >= $today); ?>
                    <p class="small text-muted mb-0">None yet. Your proctor duties appear here, in the week view and in your calendar feed when the
                        Academic Officer publishes the exams<?= $upcoming ? ' (' . e(implode(', ', array_map(static fn(array $p): string => $p['name'] . ' ' . date('j', strtotime($p['from'])) . '–' . date('j M', strtotime($p['to'])), $upcoming))) . ')' : '' ?>.
                        You also get a notice.</p>
                <?php endif; ?>
            </div>
        </section>
        <section class="card sched-card sched-no-print" aria-labelledby="sched-cal-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-cal-h"><?= smsIcon('ti-calendar-share', ['aria-hidden' => 'true']) ?> Calendar</h2></div>
                <p class="small mb-3">Your classes and duties can appear in Google, Outlook or Apple Calendar once the schedule is published.</p>
                <?= schedPageLink('calendar-integration', 'Calendar options', 'btn btn-primary btn-sm') ?>
            </div>
        </section>
    </div>
</div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
