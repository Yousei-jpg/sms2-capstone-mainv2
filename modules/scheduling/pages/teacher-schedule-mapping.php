<?php
/**
 * SMS 2 - Class Schedule - Teacher Schedule Mapping (P12, mockup p31)
 *
 * Balance teaching loads on one page: faculty load bars, the selected
 * teacher's week over their submitted availability, and rows with no teacher.
 *   Academic Officer (full): Assign, Auto-Assign.
 *   Super Admin, Admin (view only).
 * GET: dept (department name), teacher (id).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Teacher Schedule Mapping';
$activeModule = 'scheduling';
$activePage   = 'teacher-schedule-mapping';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Teacher Schedule Mapping', 'url' => null],
];
$pageBannerIcon = 'ti-user-cog';
$pageBannerDescription = 'Balance teaching loads and match classes to teacher availability.';

schedPreflight('teacher-schedule-mapping');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('teacher-schedule-mapping');

$isOfficer = schedCanEdit('teacher-schedule-mapping');
$teachers = schedTeachers();
$departments = array_values(array_unique(array_column($teachers, 'department')));
sort($departments);

// A teacher asked for in the address opens their department.
$teacherId = (int) ($_GET['teacher'] ?? 0);
$dept = (string) ($_GET['dept'] ?? '');
if ($teacherId && isset($teachers[$teacherId]) && $dept === '') {
    $dept = $teachers[$teacherId]['department'];
}
if (!in_array($dept, $departments, true)) {
    $dept = in_array('College of Computer Studies', $departments, true) ? 'College of Computer Studies' : ($departments[0] ?? '');
}
$deptTeachers = array_values(array_filter($teachers, static fn(array $t): bool => $t['department'] === $dept));
if (!$teacherId || !isset($teachers[$teacherId]) || $teachers[$teacherId]['department'] !== $dept) {
    $teacherId = $deptTeachers[0]['id'] ?? 0;
}
$teacher = $teachers[$teacherId] ?? null;
$overLimit = array_filter($teachers, static fn(array $t): bool => $t['load_units'] > $t['max_units']);
$selfUrl = BASE_URL . '/modules/scheduling/pages/teacher-schedule-mapping.php';
$unassigned = schedUnassignedRows($dept);
// Rows the selected teacher can take come first.
if ($teacher) {
    usort($unassigned, static fn(array $a, array $b): int =>
        (int) !in_array($a['subject'], $teacher['subjects'], true) <=> (int) !in_array($b['subject'], $teacher['subjects'], true));
}

// Weekly grid: Mon–Sat, 7:00 AM to 6:00 PM (wider when a class runs later).
$gridStart = 7 * 60;
$gridEnd = 18 * 60;
$classes = [];
if ($teacher) {
    foreach (schedScheduleRows() as $r) {
        if ($r['teacher_id'] === $teacherId) {
            $classes[] = $r;
            $gridEnd = max($gridEnd, (int) ceil(schedMinutes($r['end']) / 60) * 60);
        }
    }
}
$span = $gridEnd - $gridStart;
$pct = static fn(int $m): float => round(($m - $gridStart) / $span * 100, 3);
?>

<div class="sched-page">
<?php schedViewOnlyNotice('teacher-schedule-mapping'); ?>
<?php if ($overLimit): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
        <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span><?= count($overLimit) ?> teacher<?= count($overLimit) === 1 ? ' is' : 's are' ?> over the unit limit
            (<?= e(implode(', ', array_map(static fn(array $t): string => $t['name'] . ' ' . $t['load_units'] . '/' . $t['max_units'], $overLimit))) ?>).
            This blocks the publish check until it is fixed.</span>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-xl-3">
        <section class="card sched-card h-100" aria-labelledby="sched-load-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-load-h"><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Faculty load</h2></div>
                <label class="visually-hidden" for="tDept">Department</label>
                <select class="form-select form-select-sm mb-3" id="tDept" data-sched-nav="<?= e($selfUrl) ?>?dept=">
                    <?php foreach ($departments as $d): ?><option <?= $d === $dept ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
                </select>
                <ul class="sched-load-list">
                    <?php foreach ($deptTeachers as $t):
                        $ratio = $t['load_units'] / max(1, $t['max_units']);
                        $tone = $t['load_units'] > $t['max_units'] ? 'over' : ($t['load_units'] === $t['max_units'] ? 'full' : 'ok'); ?>
                        <li>
                            <a href="<?= e($selfUrl . '?' . http_build_query(['dept' => $dept, 'teacher' => $t['id']])) ?>" class="sched-load-item<?= $t['id'] === $teacherId ? ' is-selected' : '' ?>"
                               <?= $t['id'] === $teacherId ? 'aria-current="true"' : '' ?>>
                                <span class="d-flex justify-content-between gap-2"><span><?= e($t['name']) ?></span>
                                    <strong class="sched-load-num is-<?= $tone ?>"><?= (int) $t['load_units'] ?>/<?= (int) $t['max_units'] ?></strong></span>
                                <span class="sched-load-bar is-<?= $tone ?>" role="img" aria-label="<?= (int) $t['load_units'] ?> of <?= (int) $t['max_units'] ?> units">
                                    <span style="width: <?= min(100, round($ratio * 100)) ?>%"></span></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="small text-muted mb-0">Bar = units against the <?= (int) ($deptTeachers[0]['max_units'] ?? 24) ?>-unit limit; red = over the limit.</p>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-6">
        <section class="card sched-card h-100" aria-labelledby="sched-grid-h">
            <div class="card-body">
                <?php if (!$teacher): ?>
                    <p class="text-muted mb-0">No teachers in this department.</p>
                <?php else: ?>
                    <div class="sched-card-head">
                        <h2 id="sched-grid-h"><?= smsIcon('ti-calendar-week', ['aria-hidden' => 'true']) ?> <?= e($teacher['name']) ?> · <?= (int) $teacher['load_units'] ?> / <?= (int) $teacher['max_units'] ?> units</h2>
                    </div>
                    <?php if (!$teacher['availability']): ?>
                        <p class="small text-muted mt-n2">Availability not submitted yet: no shading.</p>
                    <?php endif; ?>
                    <div class="sched-week" style="--sched-hours: <?= (int) ($span / 60) ?>" role="img" aria-label="Weekly classes of <?= e($teacher['name']) ?>">
                        <div class="sched-week-times">
                            <?php for ($m = $gridStart; $m < $gridEnd; $m += 60): ?>
                                <span style="top: <?= $pct($m) ?>%"><?= e(schedTime(schedHm($m))) ?></span>
                            <?php endfor; ?>
                        </div>
                        <?php for ($d = 1; $d <= 6; $d++):
                            $dayClasses = array_values(array_filter($classes, static fn(array $c): bool => in_array($d, $c['days'], true)));
                            usort($dayClasses, static fn(array $a, array $b): int => strcmp($a['start'], $b['start']));
                            // Side-by-side lanes for classes that overlap (a hard conflict).
                            $lanes = [];
                            foreach ($dayClasses as $i => $c) {
                                $lane = 0;
                                while (isset($lanes[$lane]) && schedMinutes($lanes[$lane]) > schedMinutes($c['start'])) { $lane++; }
                                $lanes[$lane] = $c['end'];
                                $dayClasses[$i]['lane'] = $lane;
                            }
                            $laneCount = max(1, count($lanes)); ?>
                            <div class="sched-week-day">
                                <div class="sched-week-head"><?= SCHED_DAY_SHORT[$d] ?></div>
                                <div class="sched-week-body">
                                    <?php foreach ($teacher['availability'] as [$days, $s, $eTime, $kind]):
                                        if (!in_array($d, $days, true)) { continue; }
                                        $a = max($gridStart, schedMinutes($s)); $b = min($gridEnd, schedMinutes($eTime));
                                        if ($b <= $a) { continue; } ?>
                                        <span class="sched-avail is-<?= e($kind) ?>" style="top: <?= $pct($a) ?>%; height: <?= round($pct($b) - $pct($a), 3) ?>%"></span>
                                    <?php endforeach; ?>
                                    <?php foreach ($dayClasses as $c):
                                        $chk = schedRowCheck($c['id']); ?>
                                        <span class="sched-week-class is-<?= e($chk['status']) ?><?= $laneCount > 1 ? ' is-narrow' : '' ?>"
                                              style="top: <?= $pct(schedMinutes($c['start'])) ?>%; height: <?= round($pct(schedMinutes($c['end'])) - $pct(schedMinutes($c['start'])), 3) ?>%;
                                                     left: calc(<?= round($c['lane'] / $laneCount * 100, 3) ?>% + 2px); width: calc(<?= round(100 / $laneCount, 3) ?>% - 4px)"
                                              title="<?= e($c['subject'] . ' · ' . $c['section'] . ' · ' . $c['room'] . ' · ' . schedTimeRange($c['start'], $c['end']) . ($chk['status'] !== 'ok' ? ' · ' . $chk['message'] : '')) ?>">
                                            <strong><?= e($c['subject']) ?></strong><span><?= e(substr($c['section'], strpos($c['section'], '-') + 1)) ?> · <?= e($c['room']) ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                    <div class="sched-legend mt-2">
                        <span><i class="sched-avail-key is-preferred"></i>Preferred</span>
                        <span><i class="sched-avail-key is-available"></i>Available</span>
                        <span><i class="sched-avail-key is-prefer_not"></i>Prefer not</span>
                        <span><i class="sched-avail-key is-unavailable"></i>Not available</span>
                        <span><i class="sched-avail-key is-class-hard"></i>Class with a hard conflict</span>
                    </div>
                    <?php if ($classes): ?>
                        <details class="mt-2 small">
                            <summary class="text-muted">Show as list</summary>
                            <ul class="mb-0 mt-1">
                                <?php foreach ($classes as $c): $chk = schedRowCheck($c['id']); ?>
                                    <li><?= e(schedDaysShort($c['days']) . ' ' . schedTimeRange($c['start'], $c['end'])) ?> · <?= e($c['subject']) ?> · <?= e($c['section']) ?> · <?= e($c['room']) ?><?= $chk['status'] !== 'ok' ? ' · ' . e($chk['message']) : '' ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-3 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-unas-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-unas-h"><?= smsIcon('ti-help-circle', ['aria-hidden' => 'true']) ?> Unassigned</h2></div>
                <?php if (!$unassigned): ?>
                    <p class="small text-muted mb-0">Every row of this department has a teacher.</p>
                <?php else: ?>
                    <ul class="sched-unassigned">
                        <?php foreach (array_slice($unassigned, 0, 4) as $u):
                            $qualified = $teacher && in_array($u['subject'], $teacher['subjects'], true); ?>
                            <li>
                                <span><strong><?= e($u['section']) ?></strong><small class="d-block text-muted"><?= e($u['subject']) ?> · <?= (int) $u['units'] ?> units</small></span>
                                <?php if ($isOfficer): ?>
                                    <button type="button" class="btn btn-link btn-sm p-0 sched-link" <?= $qualified ? '' : 'disabled title="' . e(($teacher['name'] ?? 'This teacher') . ' is not qualified for ' . $u['subject']) . '"' ?>
                                            data-sched-action="Preview only: <?= e($u['section'] . ' ' . $u['subject']) ?> is not assigned to <?= e($teacher['name'] ?? '') ?> yet. Assign picks a free time and room with the live check.">Assign</button>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="small text-muted mb-0"><?= count($unassigned) ?> row<?= count($unassigned) === 1 ? '' : 's' ?> without a teacher</p>
                <?php endif; ?>
            </div>
        </section>
        <section class="card sched-card">
            <div class="card-body d-flex flex-column align-items-start gap-2">
                <?php if ($isOfficer): ?>
                    <button type="button" class="btn btn-light sched-btn-soft" data-sched-action="Preview only: the Auto-Assign job for teachers is not started yet.">
                        <?= smsIcon('ti-wand', ['aria-hidden' => 'true']) ?> Auto-Assign
                    </button>
                    <p class="small text-muted mb-0">Fill teachers for the unassigned rows (teachers only; times and rooms stay).</p>
                <?php endif; ?>
                <?php $cUrl = schedPageUrl('conflict-checker', ['teacher' => $teacherId ?: null]);
                if ($cUrl): ?>
                    <a class="btn btn-light btn-sm" href="<?= e($cUrl) ?>"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?> View conflicts</a>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
