<?php
/**
 * SMS 2 - Class Schedule - Availability & Preferences (P23, mockup p43)
 *
 * The hours a teacher can teach and the subjects they prefer for the coming
 * term. Editable until the faculty availability deadline, read-only after.
 * Locked hours are non-teaching duties from Faculty Management. Own data only.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Availability & Preferences';
$activeModule = 'scheduling';
$activePage   = 'availability-preferences';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Availability & Preferences', 'url' => null],
];
$pageBannerIcon = 'ti-hand-stop';
$pageBannerDescription = 'The hours you can teach and the subjects you prefer for the coming term.';

schedPreflight('availability-preferences');
schedHandlePost('availability-preferences', ['save_availability' => 'schedActSaveAvailability']);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('availability-preferences');

$teacherId = schedCurrentTeacherId();
$teacher = schedTeacher($teacherId);
$term = schedCurrentTerm();
$today = schedToday();
$deadline = schedDeadline('faculty_availability');
$open = $deadline !== null && $today <= $deadline['due_date'];
$submission = schedAvailabilitySubmissionRows()[$teacherId] ?? null;
$duties = schedFacultyDutyRows()[$teacherId] ?? [];
$subjects = schedSubjects();

// Grid: Mon–Sat in 30-minute cells, 7:00 AM – 5:00 PM widened to every time block (evening blocks too).
[$gridFrom, $gridTo, $gridStep] = schedAvailGrid(schedTimeBlocks(), $teacher['availability'] ?? []);
$kindAt = static function (int $day, int $m) use ($teacher): string {
    $k = '';
    foreach ($teacher['availability'] ?? [] as [$days, $s, $e, $kind]) {
        if (in_array($day, $days, true) && schedMinutes($s) <= $m && $m < schedMinutes($e)) { $k = $kind; }
    }
    return $k;
};
$dutyAt = static function (int $day, int $m) use ($duties): ?array {
    foreach ($duties as $d) {
        if (in_array($day, $d[0], true) && schedMinutes($d[1]) <= $m && $m < schedMinutes($d[2])) { return $d; }
    }
    return null;
};
$preferred = $submission['preferred_subjects'] ?? [];
?>

<div class="sched-page">
<?php if (!$teacher): ?>
    <div class="alert alert-warning sched-alert" role="status">Your account is not linked to a faculty record yet. Ask the Admin to link it.</div>
<?php else: ?>

<?php if ($deadline): ?>
    <div class="alert <?= $open ? 'alert-warning' : 'alert-secondary' ?> sched-alert d-flex gap-2" role="status">
        <?= smsIcon($open ? 'ti-calendar-event' : 'ti-lock', ['aria-hidden' => 'true']) ?>
        <span>Availability for <strong><?= e(schedTermLabel($term)) ?></strong> <?= $open ? 'is due' : 'was due' ?> <strong><?= e(schedShortDate($deadline['due_date'])) ?></strong>.
            <?php if ($submission): ?>You submitted on <?= e(date('j M, g:i A', strtotime($submission['submitted_at']))) ?><?= $open ? ' — you can still change it until the deadline.' : '. It is now read-only.' ?>
            <?php else: ?><?= $open ? 'You have not submitted it yet.' : 'You did not submit it; the Academic Officer schedules you without preferences.' ?><?php endif; ?></span>
    </div>
<?php endif; ?>

<form method="post" action="" novalidate <?= schedFormMode('Preview only: your availability is not saved yet.') ?> data-avail-form>
    <?= csrfField() ?><?= schedActionField('save_availability') ?>
    <input type="hidden" name="availability" value="" data-avail-json>
    <input type="hidden" name="preferred_subjects" value="" data-pref-json>
    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <section class="card sched-card h-100" aria-labelledby="sched-avail-h">
                <div class="card-body">
                    <div class="sched-card-head"><h2 id="sched-avail-h"><?= smsIcon('ti-hand-stop', ['aria-hidden' => 'true']) ?> Weekly availability</h2></div>
                    <?php if ($open): ?>
                        <div class="sched-chips mb-1" role="radiogroup" aria-label="Paint with">
                            <?php foreach (SCHED_AVAIL_KINDS + ['' => 'Clear'] as $k => $label): ?>
                                <button type="button" class="sched-chip sched-paint" role="radio" data-paint="<?= e($k) ?>" aria-checked="<?= $k === 'preferred' ? 'true' : 'false' ?>">
                                    <i class="sched-avail-key is-<?= e($k ?: 'none') ?>"></i><?= e($label) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <p class="small text-muted mb-2">Pick a colour, then click or drag over the hours. <?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?> = duty from Faculty Management (can't be painted).
                            'Prefer not' gives soft warnings; 'Not available' blocks classes.</p>
                    <?php endif; ?>
                    <div class="table-responsive">
                        <table class="sched-paint-grid" data-paint-grid <?= $open ? '' : 'data-readonly' ?>>
                            <thead><tr><th scope="col"><span class="visually-hidden">Time</span></th>
                                <?php for ($d = 1; $d <= 6; $d++): ?><th scope="col"><?= SCHED_DAY_SHORT[$d] ?></th><?php endfor; ?></tr></thead>
                            <tbody>
                                <?php for ($m = $gridFrom; $m < $gridTo; $m += $gridStep): ?>
                                    <tr>
                                        <th scope="row"><?= $m % 60 === 0 ? e(schedTime(schedHm($m))) : '' ?></th>
                                        <?php for ($d = 1; $d <= 6; $d++):
                                            $duty = $dutyAt($d, $m);
                                            $label = SCHED_DAY_NAMES[$d] . ' ' . schedTimeRange(schedHm($m), schedHm($m + $gridStep));
                                            if ($duty):
                                                $first = $m === max($gridFrom, schedMinutes($duty[1])); ?>
                                                <td class="is-duty"><span class="sched-paint-cell" title="<?= e($duty[3]) ?> · Faculty Management" aria-label="<?= e($label . ': ' . $duty[3] . ' duty, locked') ?>">
                                                    <?php if ($first): ?><span class="sched-duty-label"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?> <?= e($duty[3]) ?></span><?php endif; ?></span></td>
                                            <?php else: $k = $kindAt($d, $m); ?>
                                                <td><button type="button" class="sched-paint-cell is-<?= e($k ?: 'none') ?>" data-day="<?= $d ?>" data-t="<?= schedHm($m) ?>" data-kind="<?= e($k) ?>"
                                                            aria-label="<?= e($label . ': ' . (SCHED_AVAIL_KINDS[$k] ?? 'not set')) ?>" <?= $open ? '' : 'disabled' ?>></button></td>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="sched-legend mt-2">
                        <?php foreach (SCHED_AVAIL_KINDS as $k => $label): ?><span><i class="sched-avail-key is-<?= e($k) ?>"></i><?= e($label) ?></span><?php endforeach; ?>
                        <span><i class="sched-avail-key is-none"></i>Not set (counts as not available)</span>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-5 d-flex flex-column gap-3">
            <section class="card sched-card" aria-labelledby="sched-pref-h">
                <div class="card-body">
                    <div class="sched-card-head"><h2 id="sched-pref-h"><?= smsIcon('ti-star', ['aria-hidden' => 'true']) ?> Preferred subjects</h2></div>
                    <ol class="sched-rank" data-rank-list>
                        <?php foreach ($preferred as $code): ?>
                            <li data-code="<?= e($code) ?>" <?= $open ? 'draggable="true"' : '' ?>>
                                <?= smsIcon('ti-grip-vertical', ['aria-hidden' => 'true', 'class' => 'sched-rank-grip']) ?>
                                <span class="sched-rank-no"></span>
                                <span class="flex-grow-1"><?= e($code) ?> <?= e($subjects[$code]['name'] ?? '') ?></span>
                                <?php if ($open): ?>
                                    <button type="button" class="sched-icon-btn" data-rank-up aria-label="Move <?= e($code) ?> up"><?= smsIcon('ti-arrow-up', ['aria-hidden' => 'true']) ?></button>
                                    <button type="button" class="sched-icon-btn" data-rank-down aria-label="Move <?= e($code) ?> down"><?= smsIcon('ti-arrow-down', ['aria-hidden' => 'true']) ?></button>
                                    <button type="button" class="sched-icon-btn sched-danger" data-rank-remove aria-label="Remove <?= e($code) ?>"><?= smsIcon('ti-x', ['aria-hidden' => 'true']) ?></button>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php if ($open): ?>
                        <div class="d-flex gap-2 mt-2">
                            <label class="visually-hidden" for="aAddSubject">Add subject</label>
                            <select class="form-select form-select-sm" id="aAddSubject" data-rank-add-select>
                                <option value="">Add a subject…</option>
                                <?php foreach ($subjects as $code => $s): ?>
                                    <option value="<?= e($code) ?>" data-name="<?= e($s['name']) ?>" <?= in_array($code, $preferred, true) ? 'hidden disabled' : '' ?>><?= e($code . ' ' . $s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-light btn-sm text-nowrap" data-rank-add><?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> Add subject</button>
                        </div>
                    <?php endif; ?>
                    <p class="small text-muted mt-2 mb-0">Drag or use the arrows to rank. Used by Teacher Schedule Mapping and Auto-Assign.</p>
                </div>
            </section>
            <section class="card sched-card" aria-labelledby="sched-note-h">
                <div class="card-body">
                    <div class="sched-card-head"><h2 id="sched-note-h"><?= smsIcon('ti-note', ['aria-hidden' => 'true']) ?> Load &amp; note</h2></div>
                    <label class="form-label" for="aLoad">Load preference</label>
                    <select class="form-select mb-3" id="aLoad" name="load_preference" <?= $open ? '' : 'disabled' ?>>
                        <?php foreach (SCHED_LOAD_PREFERENCES as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= ($submission['load_preference'] ?? 'full') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="form-label" for="aNote">Note to the Academic Officer</label>
                    <textarea class="form-control" id="aNote" name="note" rows="3" maxlength="255" <?= $open ? '' : 'readonly' ?>><?= e($submission['note'] ?? '') ?></textarea>
                </div>
            </section>
            <?php if ($open): ?>
                <div class="text-end">
                    <button type="submit" class="btn btn-primary"><?= smsIcon('ti-send', ['aria-hidden' => 'true']) ?> Submit Availability</button>
                    <p class="small text-muted mt-2 mb-0">Saving updates the shading on your grid in Teacher Schedule Mapping and is recorded in the audit log.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>
<?php endif; ?>
</div>
<?php schedPageScript('availability'); ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
