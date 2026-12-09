<?php
/**
 * SMS 2 - Class Schedule - Exam Timetable Generator (P14, mockup p32)
 *
 * A clash-free exam timetable built from the published class schedule: every
 * section sits each written subject once, all sections of a subject at the
 * same time; no section, room or proctor is used twice in a slot. The exam
 * solver runs as a background job; the officer is notified when it finishes.
 * Before the class schedule is published, the job may run as a trial on the
 * draft (SCHED_EXAMS_TRIAL_ON_DRAFT) and Publish Exams stays locked.
 *   Academic Officer (full): settings, Generate, Edit Slot, Publish Exams.
 *   Super Admin (view only): the result table.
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
$pageBannerDescription = 'A clash-free exam timetable built from the published class schedule.';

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
$periods = schedExamPeriods();
$settings = $job['settings'] ?? ['period' => array_key_first($periods), 'slots_per_day' => 5, 'rooms' => 'lecture_lab', 'own_teacher_proctors' => true, 'max_per_day' => 2];
$tt = $job && $canRun ? schedExamTimetable($job['settings']) : null;
$period = $periods[$settings['period']] ?? null;
$examsPublished = $job && $job['published_at'] !== null;
$publishDue = schedDeadline('publishing');
$rooms = schedRooms();
$roomCount = static fn(string $set): int => count(array_filter($rooms, static fn(array $r): bool => in_array($r['room_type'], SCHED_EXAM_ROOM_SETS[$set][1], true) && $r['status'] !== 'inactive'));
$dayLabel = static fn(string $d): string => date('D j M', strtotime($d));
$teachers = schedTeachers();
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

<div class="row g-3">
    <?php if ($isOfficer): ?>
    <div class="col-12 col-xl-4">
        <section class="card sched-card" aria-labelledby="sched-exam-set-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-exam-set-h"><?= smsIcon('ti-adjustments', ['aria-hidden' => 'true']) ?> Exam settings</h2></div>
                <form method="post" novalidate data-no-loader <?= schedFormMode('Preview only: the exam solver runs as a background job in the back-end phase. You get a notice when it finishes; the table shows job #' . (int) ($job['job_id'] ?? 0) . '.') ?>>
                    <?= csrfField() ?>
                    <?= schedActionField('generate_exams') ?>
                    <fieldset <?= $canRun ? '' : 'disabled' ?>>
                    <div class="mb-3">
                        <label class="form-label" for="xPeriod">Exam</label>
                        <select class="form-select" id="xPeriod" name="period" data-exam-period>
                            <?php foreach ($periods as $k => $p): ?>
                                <option value="<?= e($k) ?>" data-dates="<?= e($dayLabel($p['from']) . ' – ' . $dayLabel($p['to']) . ' ' . date('Y', strtotime($p['to']))) ?>"
                                    <?= $settings['period'] === $k ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <span class="form-label d-block">Exam dates</span>
                        <span class="form-control-plaintext py-0" data-exam-dates><?= $period ? e($dayLabel($period['from']) . ' – ' . $dayLabel($period['to']) . ' ' . date('Y', strtotime($period['to']))) : '—' ?></span>
                        <span class="form-text d-block">Set with the term in Academic Term Setup · Sundays are skipped</span>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="xLen">Slot length</label>
                            <select class="form-select" id="xLen" name="slot_length" disabled><option>1.5 h</option></select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="xSlots">Slots per day</label>
                            <select class="form-select" id="xSlots" name="slots_per_day">
                                <?php for ($n = 3; $n <= count(SCHED_EXAM_SLOTS); $n++): ?>
                                    <option value="<?= $n ?>" <?= (int) $settings['slots_per_day'] === $n ? 'selected' : '' ?>><?= $n ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="xRooms">Rooms</label>
                        <select class="form-select" id="xRooms" name="rooms">
                            <?php foreach (SCHED_EXAM_ROOM_SETS as $k => [$label]): ?>
                                <option value="<?= e($k) ?>" <?= $settings['rooms'] === $k ? 'selected' : '' ?>><?= e($label . ' (' . $roomCount($k) . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="xOwn" name="own_teacher_proctors" value="1" <?= !empty($settings['own_teacher_proctors']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="xOwn">Class teacher proctors own section when free</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="xMax" name="max_two" value="1" <?= (int) $settings['max_per_day'] === 2 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="xMax">Max 2 exams per section per day</label>
                    </div>
                    <p class="small text-muted"><?= e(implode(' · ', array_map(static fn(array $s): string => schedTimeRange($s[0], $s[1]), SCHED_EXAM_SLOTS))) ?></p>
                    <button type="submit" class="btn btn-primary"><?= smsIcon('ti-settings-automation', ['aria-hidden' => 'true']) ?> Generate</button>
                    </fieldset>
                </form>
            </div>
        </section>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $isOfficer ? 'col-xl-8' : '' ?> d-flex flex-column gap-3">
        <?php if ($job && $tt): ?>
            <section class="card sched-card" aria-label="Solver job">
                <div class="card-body py-3 d-flex flex-wrap align-items-center gap-2">
                    <span class="sched-check-badge is-ok"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?>Job #<?= (int) $job['job_id'] ?> finished</span>
                    <span class="small"><?= count($tt['exams']) ?> exams placed (<?= (int) $tt['sittings'] ?> section sittings) · <?= count($tt['unplaced']) ?> not placed · 0 clashes · <?= (int) $job['seconds'] ?> s</span>
                    <span class="small text-muted"><?= e(schedWhen($job['finished_at'])) ?></span>
                    <span class="ms-auto badge-sms <?= $examsPublished ? 'badge-sms--success' : 'badge-sms--warning' ?>"><?= $examsPublished ? 'Published' : ($job['on'] === 'draft' ? 'Trial on draft — not published' : 'Draft — not published') ?></span>
                </div>
            </section>

            <section class="card sched-card" aria-labelledby="sched-exam-tt-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-exam-tt-h"><?= smsIcon('ti-table', ['aria-hidden' => 'true']) ?> <?= e(($tt['period']['name'] ?? '') . ' timetable · ' . schedTermLabel($term)) ?></h2>
                    </div>
                    <?php if ($tt['unplaced']): ?>
                        <div class="alert alert-warning sched-alert d-flex gap-2"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                            <span>Not placed: <?= e(implode(', ', $tt['unplaced'])) ?>. Add a slot per day or more rooms, then generate again.</span></div>
                    <?php endif; ?>
                    <div class="sched-chips mb-2" data-sched-list-filters="#schedExams" role="group" aria-label="Exam day">
                        <button type="button" class="sched-chip" data-filter-chip="date" data-value="" aria-pressed="true">All days</button>
                        <?php foreach ($tt['dates'] as $d):
                            $n = count(array_filter($tt['exams'], static fn(array $x): bool => $x['date'] === $d)); ?>
                            <button type="button" class="sched-chip" data-filter-chip="date" data-value="<?= e($d) ?>" aria-pressed="false"><?= e(date('D j', strtotime($d))) ?> <span class="sched-chip-count"><?= $n ?></span></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm sched-table submodule-table" id="schedExams">
                            <thead><tr><th scope="col">When</th><th scope="col">Subject</th><th scope="col">Sections</th><th scope="col">Rooms</th><th scope="col">Proctors</th>
                                <?php if ($isOfficer): ?><th scope="col"><span class="visually-hidden">Edit</span></th><?php endif; ?></tr></thead>
                            <tbody>
                                <?php foreach ($tt['exams'] as $x):
                                    $proctors = array_column($x['sittings'], 'proctor');
                                    $roomsUsed = array_values(array_unique(array_column($x['sittings'], 'room'))); ?>
                                    <tr data-row-filter data-date="<?= e($x['date']) ?>">
                                        <td class="text-nowrap"><?= e(date('D j M', strtotime($x['date']))) ?><small class="d-block text-muted"><?= e(schedTimeRange($x['start'], $x['end'])) ?></small></td>
                                        <td><strong><?= e($x['subject']) ?></strong><small class="d-block text-muted"><?= e($x['subject_name']) ?></small></td>
                                        <td><?= e(schedCompactSections(array_column($x['sittings'], 'section'))) ?></td>
                                        <td><?= e(implode(', ', $roomsUsed)) ?></td>
                                        <td class="text-nowrap" title="<?= e(implode(', ', $proctors)) ?>"><?= e($proctors[0] . (count($proctors) > 1 ? ' +' . (count($proctors) - 1) : '')) ?></td>
                                        <?php if ($isOfficer): ?>
                                            <td><button type="button" class="sched-icon-btn" data-edit-exam="<?= (int) $x['id'] ?>" aria-label="Edit slot of <?= e($x['subject']) ?>"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?></button></td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="sched-empty" hidden><td colspan="<?= $isOfficer ? 6 : 5 ?>" class="text-center text-muted py-4">No exams that day.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="sched-table-foot">
                        <?php if ($isOfficer): ?><span><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?> = Edit Slot (re-checked live)</span><?php endif; ?>
                        <span class="ms-auto" data-sched-count="#schedExams" data-total="<?= count($tt['exams']) ?>">Showing <?= count($tt['exams']) ?> of <?= count($tt['exams']) ?></span>
                    </div>
                    <p class="small text-muted mb-0">PE and NSTP have no written exam. Each sitting's proctor is the class teacher when free, otherwise the teacher with the fewest duties.</p>
                </div>
            </section>

            <?php if ($isOfficer): ?>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="small text-muted">Publishing sends proctor duties to faculty and adds exams to their schedules and calendar feeds.</span>
                    <?php if ($published && !$examsPublished): ?>
                        <button type="button" class="btn btn-primary ms-auto" data-bs-toggle="modal" data-bs-target="#schedExamPublishModal"><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Publish Exams</button>
                    <?php else: ?>
                        <span class="d-inline-block ms-auto" tabindex="0" title="<?= $examsPublished ? 'Already published' : 'Publish the class schedule first' ?>">
                            <button type="button" class="btn btn-primary" disabled><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Publish Exams</button></span>
                    <?php endif; ?>
                </div>
                <?php if (!$published): ?><p class="small text-muted mb-0 text-end">Locked until the class schedule is published in <?= schedPageLink('publish-schedule', 'Publish Schedule') ?></p><?php endif; ?>
            <?php endif; ?>
        <?php elseif ($canRun): ?>
            <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0">No exam timetable yet. Choose the settings and press <strong>Generate</strong>; you get a notice when the job finishes.</p></div></section>
        <?php else: ?>
            <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0">No exam timetable yet.</p></div></section>
        <?php endif; ?>
    </div>
</div>
</div>

<?php if ($isOfficer && $tt):
    $examData = [
        'exams' => array_map(static fn(array $x): array => ['id' => $x['id'], 'date' => $x['date'], 'slot' => $x['slot'], 'subject' => $x['subject'],
            'name' => $x['subject_name'], 'sittings' => array_map(static fn(array $s): array => ['section' => $s['section'], 'room' => $s['room'],
            'proctor' => $s['proctor_id'], 'students' => $s['students']], $x['sittings'])], $tt['exams']),
        'dates' => array_map(static fn(string $d): array => [$d, date('D j M', strtotime($d))], $tt['dates']),
        'slots' => array_map(static fn(array $s): string => schedTimeRange($s[0], $s[1]), $tt['slots']),
        'rooms' => array_values(array_map(static fn(array $r): array => ['code' => $r['code'], 'capacity' => $r['capacity'], 'type' => $r['room_type'],
            'status' => $r['status'], 'until' => $r['unavailable_until']],
            array_filter($rooms, static fn(array $r): bool => in_array($r['room_type'], SCHED_EXAM_ROOM_SETS[$settings['rooms']][1], true)))),
        'teachers' => array_values(array_map(static fn(array $t): array => ['id' => $t['id'], 'name' => $t['name']], $teachers)),
        'maxPerDay' => (int) $settings['max_per_day'],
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
<?php if ($published && !$examsPublished): ?>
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
<?php schedPageScript('exam-timetable'); endif; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
