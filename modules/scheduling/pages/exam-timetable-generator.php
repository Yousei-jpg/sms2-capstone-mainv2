<?php
/**
 * SMS 2 - Class Schedule - Exam Timetable Generator (P14, mockup p32)
 *
 * A clash-free exam timetable built from the class schedule: every section sits
 * each written subject once, all sections of a subject at the same time; no
 * section, room or proctor is used twice in a slot. The exam solver runs as a
 * background job; the officer is notified when it finishes. Before the class
 * schedule is published, the job may run as a trial on the draft
 * (SCHED_EXAMS_TRIAL_ON_DRAFT) and Publish Exams stays locked.
 *
 * Layout of 10 Dec 2026 (the user's 3 mockups): Configure Exam Schedule across the
 * page (exam, program, year levels, daily time window and exam length, exam days,
 * rooms, rules; the slots of a day are made from the window), the "Optimization
 * Engine Running" window while a job is queued or running, then the result: filters
 * (term, program, proctor, year level, section, search), Table View (one row per
 * section sitting with its Status) / Calendar View, Run Validation, Proceed to Publish.
 *   Academic Officer (full): settings, Generate, Edit Slot, Publish Exams.
 *   Super Admin (view only): the result.
 * GET: view (calendar), validate (1 = Run Validation).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Exam Timetable Generator';
$activeModule = 'scheduling';
$activePage   = 'exam-timetable-generator';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Exam Timetable Generator', 'url' => null],
];
$pageBannerIcon = 'ti-file-certificate';
$pageBannerDescription = 'A clash-free exam timetable built from the class schedule by a constraint solver.';

schedPreflight('exam-timetable-generator');
schedHandlePost('exam-timetable-generator', ['generate_exams' => 'schedActGenerateExams', 'publish_exams' => 'schedActPublishExams']);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('exam-timetable-generator');

$isOfficer = schedCanEdit('exam-timetable-generator');
$term = schedCurrentTerm();
$published = schedIsPublished();
$canRun = $published || SCHED_EXAMS_TRIAL_ON_DRAFT;
$job = schedExamJob();
$pending = $canRun ? schedExamJobPending() : null;
$periods = schedExamPeriods();
// The form shows the settings of the job still running, else of the last finished one.
$settings = $pending['settings'] ?? $job['settings'] ?? schedExamSettings((string) array_key_first($periods), ['max_per_day' => 2]);
$tt = $job && $canRun ? schedExamTimetable($job['settings']) : null;
$jobSettings = $job['settings'] ?? $settings;   // the timetable shown below
$issues = $tt ? schedExamIssues($tt, (int) $jobSettings['max_per_day']) : [];
$period = $periods[$settings['period']] ?? null;
$examsPublished = $job && $job['published_at'] !== null;
$publishDue = schedDeadline('publishing');
$rooms = schedRooms();
$roomCount = static fn(string $set): int => count(array_filter($rooms, static fn(array $r): bool => in_array($r['room_type'], SCHED_EXAM_ROOM_SETS[$set][1], true) && $r['status'] !== 'inactive'));
$rangeText = static fn(array $p): string => date('D j M', strtotime($p['from'])) . ' – ' . date('D j M Y', strtotime($p['to']));
$teachers = schedTeachers();
$sections = schedSectionRows();
$programs = schedPrograms();
$view = ($_GET['view'] ?? '') === 'calendar' ? 'calendar' : 'table';
$validate = ($_GET['validate'] ?? '') === '1' && $tt !== null;
$selfUrl = schedPageUrl('exam-timetable-generator');

/** Initials avatar + name (+ a second line). */
$person = static fn(string $name, string $sub = ''): string =>
    '<span class="sched-person"><span class="sched-avatar" aria-hidden="true">' . e(schedInitials($name)) . '</span><span>'
    . '<span class="fw-semibold">' . e($name) . '</span>' . ($sub !== '' ? '<small class="d-block text-muted">' . e($sub) . '</small>' : '') . '</span></span>';

// Form values: the last job's settings (a job with no time window used SCHED_EXAM_SLOTS).
$win = $settings['window'] ?? [
    'start' => SCHED_EXAM_SLOTS[0][0], 'end' => SCHED_EXAM_SLOTS[count(SCHED_EXAM_SLOTS) - 1][1],
    'length' => schedMinutes(SCHED_EXAM_SLOTS[0][1]) - schedMinutes(SCHED_EXAM_SLOTS[0][0]),
];
$timeOptions = [];
for ($m = 6 * 60; $m <= 21 * 60; $m += 30) {
    $timeOptions[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}
$levels = schedExamYearLevels();
$pickedYears = $settings['year_levels'] ?: $levels;
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];

// One result row per section sitting.
$sittings = [];
if ($tt) {
    foreach ($tt['exams'] as $x) {
        foreach ($x['sittings'] as $st) {
            $sittings[] = [$x, $st];
        }
    }
}
$issueCount = count($issues);
$canPublish = $published && !$examsPublished && $tt && !$issues && !$tt['unplaced'];
$statusCell = static function (array $x, array $st) use ($issues, $examsPublished, $published): string {
    $list = $issues[$x['id'] . '|' . $st['section']] ?? [];
    if ($list) {
        $names = array_values(array_unique(array_map(static fn(array $i): string => SCHED_EXAM_ISSUE_NAMES[$i[0]], $list)));
        return '<span class="badge-sms ' . (in_array($list[0][0], ['section', 'room', 'proctor'], true) ? 'badge-sms--danger' : 'badge-sms--warning') . '">' . e($names[0]) . '</span>'
            . (count($names) > 1 ? ' <small class="text-muted">+' . (count($names) - 1) . '</small>' : '')
            . '<small class="d-block text-muted mt-1">' . e($list[0][1]) . '</small>';
    }
    if ($examsPublished) {
        return '<span class="badge-sms badge-sms--success">Published</span>';
    }
    return '<span class="badge-sms badge-sms--success">' . ($published ? 'Ready to publish' : 'No conflict') . '</span>';
};
?>

<div class="sched-page">
<?php schedViewOnlyNotice('exam-timetable-generator'); ?>

<?php if (!$published): ?>
    <div class="alert <?= $canRun ? 'alert-info' : 'alert-secondary' ?> sched-alert d-flex gap-2" role="status">
        <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
        <span><?php if ($canRun): ?>
            <strong>Trial on the draft.</strong> The class schedule is not published yet<?= $publishDue ? ' (due ' . e(schedShortDate($publishDue['due_date'])) . ')' : '' ?>,
            so this timetable comes from the draft rows and can't be published. Generate it again after the schedule is published.
        <?php else: ?>
            Exams are built from the published class schedule. This page opens when the Academic Officer publishes it<?= $publishDue ? ' (due ' . e(schedShortDate($publishDue['due_date'])) . ')' : '' ?>.
        <?php endif; ?></span>
    </div>
<?php endif; ?>

<?php if ($isOfficer): ?>
<section class="card sched-card" aria-labelledby="sched-exam-set-h">
    <div class="card-body">
        <div class="mb-3">
            <h2 class="h4 mb-1" id="sched-exam-set-h">Configure Exam Schedule</h2>
            <p class="text-muted mb-0"><span data-exam-period-name><?= e($period['name'] ?? '') ?></span> · <?= e($term ? schedTermLabel($term) : '') ?></p>
        </div>
        <form method="post" novalidate data-no-loader data-exam-form
              <?= schedUsesDatabase() ? 'data-sched-post' : 'data-exam-preview="' . e('Preview only: the exam solver runs as a background job with the database. You get a notice when it finishes; the table shows job #' . (int) ($job['job_id'] ?? 0) . '.') . '"' ?>>
            <?= csrfField() ?>
            <?= schedActionField('generate_exams') ?>
            <fieldset <?= $canRun ? '' : 'disabled' ?>>
            <div class="row g-4">
                <div class="col-12 col-lg-6">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="xPeriod"><?= smsIcon('ti-file-text', ['aria-hidden' => 'true']) ?> Exam Type</label>
                        <select class="form-select" id="xPeriod" name="period" data-exam-period>
                            <?php foreach ($periods as $k => $p): ?>
                                <option value="<?= e($k) ?>" data-dates="<?= e($rangeText($p)) ?>" data-name="<?= e($p['name']) ?>"
                                        data-from="<?= e($p['from']) ?>" data-to="<?= e($p['to']) ?>" <?= $settings['period'] === $k ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="xYear"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> Academic Year</label>
                            <input type="text" class="form-control" id="xYear" readonly value="<?= e('AY ' . ($term['academic_year'] ?? '')) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="xSem"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> Semester</label>
                            <input type="text" class="form-control" id="xSem" readonly value="<?= e($term ? schedSemesterLabel($term['semester']) : '') ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="xProgram">Program</label>
                        <select class="form-select" id="xProgram" name="program">
                            <option value="">All programs</option>
                            <?php foreach ($programs as $code => $name): ?>
                                <option value="<?= e($code) ?>" <?= $settings['program'] === $code ? 'selected' : '' ?>><?= e($code . ' – ' . $name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="xDates">Dates</label>
                        <input type="text" class="form-control" id="xDates" readonly data-exam-dates aria-describedby="xDatesHelp" value="<?= $period ? e($rangeText($period)) : '—' ?>">
                        <span class="form-text d-block" id="xDatesHelp">Set with the term in Academic Term Setup · Sundays are never used</span>
                    </div>
                    <fieldset class="mb-0">
                        <legend class="form-label fw-semibold fs-6 mb-2">Rules</legend>
                        <?php foreach (['No student has 2 exams at the same time', 'Room capacity must fit the section', 'Same subject, same time for all sections'] as $i => $rule): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="xRule<?= $i ?>" checked disabled>
                                <label class="form-check-label" for="xRule<?= $i ?>"><?= e($rule) ?> <span class="text-muted small">(always)</span></label>
                            </div>
                        <?php endforeach; ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="xMax" name="max_two" value="1" <?= (int) $settings['max_per_day'] === 2 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="xMax">At most 2 exams per section a day</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="xOwn" name="own_teacher_proctors" value="1" <?= !empty($settings['own_teacher_proctors']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="xOwn">The class teacher proctors their own section when free</label>
                        </div>
                    </fieldset>
                </div>

                <div class="col-12 col-lg-6 d-flex flex-column">
                    <fieldset class="mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <legend class="form-label fw-semibold fs-6 mb-0 w-auto"><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Year Level Scope</legend>
                            <button type="button" class="btn btn-sm btn-light border" data-exam-all-years>Select All</button>
                        </div>
                        <div class="sched-exam-years">
                            <?php foreach ($levels as $y): ?>
                                <div class="form-check form-switch sched-exam-year">
                                    <input class="form-check-input" type="checkbox" role="switch" id="xYr<?= $y ?>" name="year_levels[]" value="<?= $y ?>" data-exam-year
                                           <?= in_array($y, $pickedYears, true) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="xYr<?= $y ?>"><?= e(schedYearLabel($y)) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <fieldset class="mb-3">
                        <legend class="form-label fw-semibold fs-6 mb-2">Daily Time Window</legend>
                        <div class="row g-2 align-items-end">
                            <div class="col-6 col-sm-3">
                                <label class="form-label small mb-1" for="xStart">Early start</label>
                                <select class="form-select" id="xStart" name="start_time" data-exam-start>
                                    <?php foreach ($timeOptions as $t): ?><option value="<?= $t ?>" <?= $t === $win['start'] ? 'selected' : '' ?>><?= e(schedTime($t)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="form-label small mb-1" for="xEnd">Last end</label>
                                <select class="form-select" id="xEnd" name="end_time" data-exam-end>
                                    <?php foreach ($timeOptions as $t): ?><option value="<?= $t ?>" <?= $t === $win['end'] ? 'selected' : '' ?>><?= e(schedTime($t)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="form-label small mb-1" for="xHours">Exam length: hrs</label>
                                <input type="number" class="form-control" id="xHours" name="length_hours" min="0" max="4" step="1" required data-exam-hours value="<?= intdiv((int) $win['length'], 60) ?>">
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="form-label small mb-1" for="xMins">mins</label>
                                <input type="number" class="form-control" id="xMins" name="length_minutes" min="0" max="59" step="5" required data-exam-mins value="<?= (int) $win['length'] % 60 ?>">
                            </div>
                        </div>
                        <?php if ($job && !$pending && $settings['window'] === null): ?>
                            <p class="form-text mb-1 mt-2">Job #<?= (int) $job['job_id'] ?> used the standard slots: <?= e(implode(' · ', array_map(static fn(array $s): string => schedTimeRange($s[0], $s[1]), schedExamSlots($settings)))) ?>.</p>
                        <?php endif; ?>
                        <p class="form-text mb-0 mt-2" data-exam-slots aria-live="polite">Slots a day: <?= e(implode(' · ', array_map(static fn(array $s): string => schedTimeRange($s[0], $s[1]), schedExamSlots(['window' => $win])))) ?></p>
                    </fieldset>
                    <fieldset class="mb-3">
                        <legend class="form-label fw-semibold fs-6 mb-2">Allow Exam Days</legend>
                        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Exam days">
                            <?php foreach ($dayNames as $n => $label): ?>
                                <input type="checkbox" class="btn-check" id="xDay<?= $n ?>" name="days[]" value="<?= $n ?>" autocomplete="off" data-exam-day <?= in_array($n, $settings['days'], true) ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary sched-exam-day" for="xDay<?= $n ?>"><?= $label ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="xRooms">Rooms</label>
                        <select class="form-select" id="xRooms" name="rooms">
                            <?php foreach (SCHED_EXAM_ROOM_SETS as $k => [$label]): ?>
                                <option value="<?= e($k) ?>" <?= $settings['rooms'] === $k ? 'selected' : '' ?>><?= e($label . ' (' . $roomCount($k) . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="alert alert-danger sched-alert py-2 small" role="alert" data-exam-error hidden></div>
                    <div class="mt-auto d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary btn-lg sched-exam-go"><?= smsIcon('ti-cpu', ['aria-hidden' => 'true']) ?> Generate Timetable</button>
                    </div>
                </div>
            </div>
            </fieldset>
        </form>
    </div>
</section>
<?php endif; ?>

<?php if ($job && $tt):
    $progOpts = []; $proctorOpts = []; $yearOpts = []; $sectionOpts = [];
    foreach ($sittings as [$x, $st]) {
        $sec = $sections[$st['section']] ?? null;
        if ($sec) { $progOpts[$sec['program']] = true; $yearOpts[(int) $sec['year_level']] = true; }
        $proctorOpts[(int) $st['proctor_id']] = $st['proctor'];
        $sectionOpts[$st['section']] = true;
    }
    ksort($progOpts); ksort($yearOpts); ksort($sectionOpts); asort($proctorOpts);
    $byKind = [];
    foreach ($issues as $list) {
        foreach (array_unique(array_column($list, 0)) as $k) { $byKind[$k] = ($byKind[$k] ?? 0) + 1; }
    } ?>
<section class="card sched-card" aria-labelledby="sched-exam-tt-h" id="sched-exam-results">
    <div class="card-body">
        <div class="sched-card-head flex-wrap gap-2">
            <h2 id="sched-exam-tt-h"><?= smsIcon('ti-table', ['aria-hidden' => 'true']) ?> <?= e(($tt['period']['name'] ?? '') . ' timetable') ?></h2>
            <span class="ms-auto badge-sms <?= $examsPublished ? 'badge-sms--success' : 'badge-sms--warning' ?>"><?= $examsPublished ? 'Published' : ($job['on'] === 'draft' ? 'Trial on draft — not published' : 'Draft — not published') ?></span>
        </div>
        <p class="small mb-3 d-flex flex-wrap align-items-center gap-2">
            <span class="sched-check-badge is-ok"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?>Job #<?= (int) $job['job_id'] ?> finished</span>
            <span><?= count($tt['exams']) ?> exams · <?= (int) $tt['sittings'] ?> section sittings · <?= count($tt['unplaced']) ?> not placed · <?= (int) $job['seconds'] ?> s</span>
            <span class="text-muted"><?= e(schedWhen($job['finished_at'])) ?></span>
        </p>

        <?php if ($tt['unplaced']): ?>
            <div class="alert alert-warning sched-alert d-flex gap-2"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                <span>Not placed: <?= e(implode(', ', $tt['unplaced'])) ?>. Widen the time window, allow more days or more rooms, then generate again.</span></div>
        <?php endif; ?>
        <?php if ($validate): ?>
            <div class="alert <?= $issues || $tt['unplaced'] ? 'alert-warning' : 'alert-success' ?> sched-alert d-flex gap-2" role="status" id="schedExamValidation">
                <?= smsIcon($issues || $tt['unplaced'] ? 'ti-alert-triangle' : 'ti-circle-check', ['aria-hidden' => 'true']) ?>
                <span><strong>Validation:</strong> <?= (int) $tt['sittings'] ?> section sittings of <?= count($tt['exams']) ?> exams checked again with today's rooms and leaves.
                <?php if ($issues): ?>
                    <?= $issueCount ?> sitting<?= $issueCount === 1 ? ' has' : 's have' ?> an issue:
                    <?= e(implode(', ', array_map(static fn(string $k, int $n): string => $n . ' × ' . strtolower(SCHED_EXAM_ISSUE_NAMES[$k]), array_keys($byKind), $byKind))) ?>. They are marked in the Status column.
                <?php else: ?>
                    No section, room or proctor is used twice at the same time, every room fits its section and is open,
                    no proctor is on leave, and no section has more than <?= (int) $jobSettings['max_per_day'] ?> exams a day.
                <?php endif; ?>
                <?= $tt['unplaced'] ? ' ' . count($tt['unplaced']) . ' subject' . (count($tt['unplaced']) === 1 ? ' has' : 's have') . ' no slot yet.' : '' ?></span>
            </div>
        <?php endif; ?>

        <div class="sched-list-tools" data-sched-list-filters="#schedExams">
            <div class="row g-2 mb-2 align-items-end">
                <div class="col-12 col-sm-6 col-xl-3">
                    <label class="form-label small mb-1" for="fTerm">Academic Term</label>
                    <select class="form-select form-select-sm" id="fTerm" aria-describedby="fTermHelp">
                        <option><?= e($term ? schedTermLabel($term) : '') ?></option>
                    </select>
                    <span class="visually-hidden" id="fTermHelp">Exams are made for the open term only.</span>
                </div>
                <div class="col-6 col-sm-6 col-xl">
                    <label class="form-label small mb-1" for="fProg">Program</label>
                    <select class="form-select form-select-sm" id="fProg" data-filter-key="program">
                        <option value="">All</option>
                        <?php foreach (array_keys($progOpts) as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-sm-6 col-xl">
                    <label class="form-label small mb-1" for="fProctor">Faculty</label>
                    <select class="form-select form-select-sm" id="fProctor" data-filter-key="proctor">
                        <option value="">All Faculty</option>
                        <?php foreach ($proctorOpts as $id => $name): ?><option value="<?= (int) $id ?>"><?= e($name) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-sm-6 col-xl">
                    <label class="form-label small mb-1" for="fYear">Year Level</label>
                    <select class="form-select form-select-sm" id="fYear" data-filter-key="year">
                        <option value="">All</option>
                        <?php foreach (array_keys($yearOpts) as $y): ?><option value="<?= $y ?>"><?= e(schedYearLabel($y)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-sm-6 col-xl">
                    <label class="form-label small mb-1" for="fSection">Section</label>
                    <select class="form-select form-select-sm" id="fSection" data-filter-key="section">
                        <option value="">All</option>
                        <?php foreach (array_keys($sectionOpts) as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <div class="sched-search flex-grow-1 sched-exam-search">
                    <?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?>
                    <input type="search" class="form-control" data-filter-search aria-label="Search the exams" placeholder="Search by section, subject, room or proctor">
                </div>
                <div class="sched-seg sched-seg-sm" role="tablist" aria-label="Views of the timetable" data-tab-param="view">
                    <button type="button" class="sched-seg-btn<?= $view === 'table' ? ' active' : '' ?>" id="schedExamTabTable" role="tab" data-bs-toggle="tab" data-bs-target="#schedExamPaneTable"
                            aria-controls="schedExamPaneTable" aria-selected="<?= $view === 'table' ? 'true' : 'false' ?>" data-tab-value=""><?= smsIcon('ti-table', ['aria-hidden' => 'true']) ?> Table View</button>
                    <button type="button" class="sched-seg-btn<?= $view === 'calendar' ? ' active' : '' ?>" id="schedExamTabCal" role="tab" data-bs-toggle="tab" data-bs-target="#schedExamPaneCal"
                            aria-controls="schedExamPaneCal" aria-selected="<?= $view === 'calendar' ? 'true' : 'false' ?>" data-tab-value="calendar"><?= smsIcon('ti-calendar-week', ['aria-hidden' => 'true']) ?> Calendar View</button>
                </div>
                <a class="btn btn-sm btn-outline-primary" data-keep-view href="<?= e($selfUrl . '?' . http_build_query(array_filter(['view' => $view === 'calendar' ? 'calendar' : null, 'validate' => 1])) . '#sched-exam-results') ?>">
                    <?= smsIcon('ti-shield-check', ['aria-hidden' => 'true']) ?> Run Validation</a>
                <?php if ($isOfficer): ?>
                    <?php if ($canPublish): ?>
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#schedExamPublishModal"><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Proceed to Publish</button>
                    <?php else:
                        $why = $examsPublished ? 'The exams are published already.' : (!$published ? 'Publish the class schedule first: this timetable is a trial on the draft.'
                            : ($tt['unplaced'] ? 'Some subjects have no exam slot yet.' : 'Fix the sittings marked in the Status column first.')); ?>
                        <span class="d-inline-block" tabindex="0" title="<?= e($why) ?>">
                            <button type="button" class="btn btn-sm btn-success" disabled aria-describedby="schedExamPubWhy"><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Proceed to Publish</button></span>
                        <span class="visually-hidden" id="schedExamPubWhy"><?= e($why) ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="tab-content">
        <div class="tab-pane fade<?= $view === 'table' ? ' show active' : '' ?>" id="schedExamPaneTable" role="tabpanel" aria-labelledby="schedExamTabTable" tabindex="0">
            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedExams">
                    <thead><tr>
                        <th scope="col">Date</th><th scope="col">Time</th><th scope="col">Subject</th><th scope="col">Section</th><th scope="col">Room</th>
                        <th scope="col">Proctor</th><th scope="col">Status</th>
                        <?php if ($isOfficer): ?><th scope="col" class="text-end">Action</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($sittings as [$x, $st]):
                            $sec = $sections[$st['section']] ?? ['program' => '', 'year_level' => 0];
                            $emp = (string) ($teachers[$st['proctor_id']]['employee_no'] ?? ''); ?>
                            <tr data-row-filter data-date="<?= e($x['date']) ?>" data-program="<?= e($sec['program']) ?>" data-year="<?= (int) $sec['year_level'] ?>"
                                data-section="<?= e($st['section']) ?>" data-proctor="<?= (int) $st['proctor_id'] ?>"
                                data-search="<?= e(strtolower(implode(' ', [$st['section'], $x['subject'], $x['subject_name'], $st['room'], $st['proctor'], $emp]))) ?>">
                                <td class="text-nowrap"><?= e(date('D j M Y', strtotime($x['date']))) ?></td>
                                <td class="text-nowrap"><?= e(schedTimeRange($x['start'], $x['end'])) ?></td>
                                <td><strong><?= e($x['subject']) ?></strong><small class="d-block text-muted"><?= e($x['subject_name']) ?></small></td>
                                <td class="text-nowrap"><?= e($st['section']) ?><small class="d-block text-muted"><?= (int) $st['students'] ?> students</small></td>
                                <td class="text-nowrap"><?= e($st['room']) ?></td>
                                <td><?= $person($st['proctor'], $emp) ?></td>
                                <td><?= $statusCell($x, $st) ?></td>
                                <?php if ($isOfficer): ?>
                                    <td class="text-end"><button type="button" class="sched-icon-btn" data-edit-exam="<?= (int) $x['id'] ?>"
                                        aria-label="Edit the slot of <?= e($x['subject']) ?> (all its sections)" title="Edit slot (all sections of <?= e($x['subject']) ?>)"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?></button></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="sched-empty" hidden><td colspan="<?= $isOfficer ? 8 : 7 ?>" class="text-center text-muted py-4">No exam sitting matches the filters.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot">
                <?php if ($isOfficer): ?><span><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?> = Edit Slot: moves the subject's exam for all its sections (re-checked live)</span><?php endif; ?>
                <span class="ms-auto" data-sched-count="#schedExams" data-total="<?= count($sittings) ?>">Showing <?= count($sittings) ?> of <?= count($sittings) ?></span>
            </div>
        </div>
        <div class="tab-pane fade<?= $view === 'calendar' ? ' show active' : '' ?>" id="schedExamPaneCal" role="tabpanel" aria-labelledby="schedExamTabCal" tabindex="0">
            <div class="table-responsive">
                <table class="table sched-table sched-exam-cal mb-0" id="schedExamCal">
                    <caption class="visually-hidden">Exams by day and time; the filters above apply.</caption>
                    <thead><tr><th scope="col">Time</th>
                        <?php foreach ($tt['dates'] as $d): ?><th scope="col" class="text-nowrap"><?= e(date('D j M', strtotime($d))) ?></th><?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($tt['slots'] as $si => [$from, $to]): ?>
                            <tr>
                                <th scope="row" class="text-nowrap small"><?= e(schedTimeRange($from, $to)) ?></th>
                                <?php foreach ($tt['dates'] as $d): ?>
                                    <td>
                                        <?php foreach ($tt['exams'] as $x):
                                            if ($x['date'] !== $d || $x['slot'] !== $si) { continue; }
                                            $secs = array_column($x['sittings'], 'section');
                                            $progs = array_unique(array_map(static fn(string $s): string => (string) ($sections[$s]['program'] ?? ''), $secs));
                                            $yrs = array_unique(array_map(static fn(string $s): int => (int) ($sections[$s]['year_level'] ?? 0), $secs));
                                            $bad = array_filter($secs, static fn(string $s): bool => isset($issues[$x['id'] . '|' . $s])); ?>
                                            <div class="sched-exam-cal-item<?= $bad ? ' is-hard' : '' ?>" data-exam-cal-item data-program="<?= e(implode(' ', $progs)) ?>" data-year="<?= e(implode(' ', $yrs)) ?>"
                                                 data-section="<?= e(implode(' ', $secs)) ?>" data-proctor="<?= e(implode(' ', array_column($x['sittings'], 'proctor_id'))) ?>"
                                                 data-search="<?= e(strtolower(implode(' ', array_merge([$x['subject'], $x['subject_name']], $secs, array_column($x['sittings'], 'room'), array_column($x['sittings'], 'proctor'))))) ?>">
                                                <strong><?= e($x['subject']) ?></strong>
                                                <small class="d-block"><?= count($secs) ?> section<?= count($secs) === 1 ? '' : 's' ?> · <?= e(implode(', ', array_unique(array_column($x['sittings'], 'room')))) ?></small>
                                                <?php if ($bad): ?><small class="d-block fw-semibold">Has an issue</small><?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mt-2 mb-0">Each box is one subject: all its sections sit at that time. The Table View lists every section sitting.</p>
        </div>
        </div>
        <p class="small text-muted mt-3 mb-0">PE and NSTP have no written exam. Each sitting's proctor is the class teacher when free (if that rule is on), otherwise the teacher with the fewest duties.
            <?php if ($isOfficer): ?>Publishing sends proctor duties to faculty and adds the exams to their schedules and calendar feeds.<?php endif; ?></p>
        <?php if ($isOfficer && !$published): ?><p class="small text-muted mb-0">Publishing is locked until the class schedule is published in <?= schedPageLink('publish-schedule', 'Publish Schedule') ?>.</p><?php endif; ?>
    </div>
</section>
<?php elseif ($canRun): ?>
    <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0">No exam timetable yet.<?= $isOfficer ? ' Choose the settings and press <strong>Generate Timetable</strong>; you get a notice when the job finishes.' : '' ?></p></div></section>
<?php else: ?>
    <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0">No exam timetable yet.</p></div></section>
<?php endif; ?>
</div>

<?php
$runSteps = [
    'Read the class rows of the sections in scope',
    'Check the rooms, the exam days and the time window',
    'Place each subject\'s exam: no section, room or proctor twice at a time',
    'Save the timetable and send you a notice',
];
if ($isOfficer && $canRun && ($pending || !schedUsesDatabase())):
    $doneUpTo = $pending ? ($pending['status'] === 'running' ? 2 : 0) : 0; ?>
<div class="modal fade" id="schedExamRunModal" tabindex="-1" aria-labelledby="schedExamRunTitle" aria-hidden="true" data-bs-backdrop="static"
     data-exam-run="<?= $pending ? 'job' : 'preview' ?>">
    <div class="modal-dialog modal-dialog-centered modal-xl sched-run-dialog">
        <div class="modal-content">
            <div class="modal-body p-4">
                <div class="d-flex gap-3 align-items-start mb-4">
                    <span class="sched-run-icon"><?= smsIcon('ti-settings', ['aria-hidden' => 'true']) ?></span>
                    <div>
                        <h2 class="h5 mb-1" id="schedExamRunTitle">Optimization Engine Running</h2>
                        <p class="small text-muted mb-0"><?php if ($pending): ?>Job #<?= (int) $pending['job_id'] ?>, <?= e(SCHED_EXAM_PERIOD_NAMES[$pending['period']] ?? '') ?> exams · queued <?= e(schedWhen($pending['created_at'])) ?>
                            <?php else: ?>Time elapsed: <span data-run-elapsed>0.0 s</span> · Preview: with the database the solver runs as a background job<?php endif; ?></p>
                    </div>
                </div>
                <div class="d-flex justify-content-between gap-2 small fw-semibold mb-1">
                    <span class="text-primary" data-run-label><?= $pending ? ($pending['status'] === 'queued' ? 'Waiting for the job worker' : 'Placing the exams') : e($runSteps[0]) ?></span>
                    <span class="text-primary" data-run-pct><?= $pending ? ($pending['status'] === 'queued' ? 'Queued' : 'Running') : '0% complete' ?></span>
                </div>
                <div class="progress sched-run-bar" role="progressbar" aria-labelledby="schedExamRunTitle" <?= $pending ? '' : 'aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"' ?>>
                    <div class="progress-bar<?= $pending ? ' progress-bar-striped progress-bar-animated' : '' ?>" data-run-bar style="width: <?= $pending ? '100' : '0' ?>%"></div>
                </div>
                <ul class="sched-run-steps mt-4 mb-0" data-run-steps>
                    <?php foreach ($runSteps as $i => $text):
                        $state = $i < $doneUpTo ? 'is-done' : ($i === $doneUpTo ? 'is-active' : ''); ?>
                        <li class="<?= $state ?>" data-run-step="<?= $i ?>"><span class="sched-run-dot" aria-hidden="true"></span><span><?= e($text) ?></span>
                            <span class="visually-hidden" data-run-state><?= $state === 'is-done' ? '(done)' : ($state === 'is-active' ? '(in progress)' : '(to do)') ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($pending): ?>
                    <p class="small text-muted mt-3 mb-0">This page checks again every 5 seconds. You also get a notice when the job finishes, so you can hide this and keep working.</p>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal" data-run-hide><?= $pending ? 'Hide and keep working' : 'Close' ?></button>
            </div>
        </div>
    </div>
</div>
<?php elseif ($pending): ?>
    <div class="sched-page"><div class="alert alert-info sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-settings', ['aria-hidden' => 'true']) ?>
        <span>Exam job #<?= (int) $pending['job_id'] ?> is <?= $pending['status'] === 'queued' ? 'waiting for the job worker' : 'running' ?>; the table shows the last finished job until it is done.</span></div></div>
<?php endif; ?>

<?php if ($isOfficer && $tt):
    $examData = [
        'exams' => array_map(static fn(array $x): array => ['id' => $x['id'], 'date' => $x['date'], 'slot' => $x['slot'], 'subject' => $x['subject'],
            'name' => $x['subject_name'], 'sittings' => array_map(static fn(array $s): array => ['section' => $s['section'], 'room' => $s['room'],
            'proctor' => $s['proctor_id'], 'students' => $s['students']], $x['sittings'])], $tt['exams']),
        'dates' => array_map(static fn(string $d): array => [$d, date('D j M', strtotime($d))], $tt['dates']),
        'slots' => array_map(static fn(array $s): string => schedTimeRange($s[0], $s[1]), $tt['slots']),
        'rooms' => array_values(array_map(static fn(array $r): array => ['code' => $r['code'], 'capacity' => $r['capacity'], 'type' => $r['room_type'],
            'status' => $r['status'], 'until' => $r['unavailable_until']],
            array_filter($rooms, static fn(array $r): bool => in_array($r['room_type'], SCHED_EXAM_ROOM_SETS[$jobSettings['rooms']][1], true)))),
        'teachers' => array_values(array_map(static fn(array $t): array => ['id' => $t['id'], 'name' => $t['name']], $teachers)),
        'maxPerDay' => (int) $jobSettings['max_per_day'],
    ];
    schedJsonData('schedExamData', $examData); ?>
<div class="modal fade" id="schedExamEditModal" tabindex="-1" aria-labelledby="schedExamEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="post" novalidate data-no-loader data-exam-edit-form>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedExamEditTitle"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> Edit Slot · <span data-x-title></span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="xeDate">Date</label>
                        <select class="form-select" id="xeDate" name="date"></select>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="xeSlot">Time</label>
                        <select class="form-select" id="xeSlot" name="slot"></select>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm sched-table mb-0">
                        <thead><tr><th scope="col">Section</th><th scope="col">Room</th><th scope="col">Proctor</th></tr></thead>
                        <tbody data-x-sittings></tbody>
                    </table>
                </div>
                <div class="sched-livecheck mt-3" aria-live="polite">
                    <div class="sched-livecheck-head">Live check</div>
                    <ul data-x-check></ul>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-x-save><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Save slot</button>
            </div>
        </form>
    </div>
</div>
<?php if ($canPublish): ?>
<div class="modal fade" id="schedExamPublishModal" tabindex="-1" aria-labelledby="schedExamPubTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader data-sched-close
              <?= schedFormMode('Preview only: the exams are not published yet. Faculty will get their proctor duties and the exams will appear in their schedules and calendar feeds.') ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedExamPubTitle"><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> Publish Exams</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?>
                <?= schedActionField('publish_exams') ?>
                <p>Publish the <strong><?= e($tt['period']['name'] ?? '') ?></strong> timetable: <?= count($tt['exams']) ?> exams, <?= (int) $tt['sittings'] ?> section sittings?</p>
                <ul class="sched-effects">
                    <li><?= smsIcon('ti-bell', ['aria-hidden' => 'true']) ?><span><?= count(array_unique(array_merge(...array_map(static fn(array $x): array => array_column($x['sittings'], 'proctor_id'), $tt['exams'])))) ?> teachers get their proctor duties.</span></li>
                    <li><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?><span>Exams appear in My Schedule and in calendar feeds.</span></li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Publish Exams</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
<?php schedPageScript('exam-timetable'); ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
