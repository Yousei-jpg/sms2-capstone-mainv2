<?php
/**
 * SMS 2 - Class Schedule - Academic Term Setup (P03, mockup p13)
 *
 * Super Admin: opens a term and sets the deadline of each phase.
 * Admin: view only.
 * Only one term can be open. ?new=1 shows an empty form for the next term.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Academic Term Setup';
$activeModule = 'scheduling';
$activePage   = 'academic-term-setup';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Academic Term Setup', 'url' => null],
];
$pageBannerIcon = 'ti-calendar-cog';
$pageBannerDescription = 'Open a term and set the scheduling deadlines for each role.';

schedPreflight('academic-term-setup');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('academic-term-setup');

$canEdit = schedCanEdit('academic-term-setup');
$isNew = $canEdit && isset($_GET['new']);
$term = $isNew ? null : schedCurrentTerm();
$terms = schedTerms();
$deadlines = $isNew ? array_map(static fn(array $d): array => ['due_date' => '', 'status' => 'Pending'] + $d, schedTermDeadlines()) : schedTermDeadlines();

$years = [];
$startYear = (int) date('Y', strtotime(schedToday())) - 1;
for ($y = $startYear; $y <= $startYear + 2; $y++) {
    $years[] = $y . '-' . ($y + 1);
}
$campuses = ['Main (Novaliches)'];
$selfUrl = BASE_URL . '/modules/scheduling/pages/academic-term-setup.php';
?>

<div class="sched-page">
<?php schedViewOnlyNotice('academic-term-setup'); ?>

<form method="post" action="<?= e($selfUrl) ?>" novalidate
      data-sched-preview="<?= $isNew ? 'Preview only: the term is not opened yet.' : 'Preview only: term changes are not saved yet.' ?>"
      <?= $isNew ? 'data-sched-confirm="Open this term? Every role is notified of its tasks and deadlines."' : '' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="term_id" value="<?= $term ? (int) $term['id'] : '' ?>">
    <div class="row g-3">
        <div class="col-12 col-xl-8">
        <fieldset class="d-flex flex-column gap-3" <?= $canEdit ? '' : 'disabled' ?>>
            <legend class="visually-hidden">Term details and deadlines</legend>
            <section class="card sched-card" aria-labelledby="sched-term-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-term-h"><?= smsIcon('ti-calendar-plus', ['aria-hidden' => 'true']) ?> <?= $isNew ? 'New term' : 'Term details' ?></h2>
                        <?php if ($term): ?><span class="sched-sub"><?= e(schedTermLabel($term)) ?></span><?php endif; ?>
                    </div>
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="tAy">Academic year <span class="text-danger">*</span></label>
                            <select class="form-select" id="tAy" name="academic_year" required>
                                <?php if ($isNew): ?><option value="">Choose…</option><?php endif; ?>
                                <?php foreach ($years as $y): ?>
                                    <option value="<?= e($y) ?>" <?= $term && $term['academic_year'] === $y ? 'selected' : '' ?>><?= e($y) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="tSem">Semester <span class="text-danger">*</span></label>
                            <select class="form-select" id="tSem" name="semester" required>
                                <?php if ($isNew): ?><option value="">Choose…</option><?php endif; ?>
                                <?php foreach (['1st', '2nd', 'Summer'] as $s): ?>
                                    <option value="<?= e($s) ?>" <?= $term && $term['semester'] === $s ? 'selected' : '' ?>><?= e(schedSemesterLabel($s)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="tCampus">Campus</label>
                            <select class="form-select" id="tCampus" name="campus">
                                <?php foreach ($campuses as $c): ?>
                                    <option <?= $term && $term['campus'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl-3">
                            <label class="form-label" for="tStart">Classes start <span class="text-danger">*</span></label>
                            <input class="form-control" type="date" id="tStart" name="classes_start" required value="<?= e($term['classes_start'] ?? '') ?>">
                        </div>
                        <div class="col-12 col-md-6 col-xl-3">
                            <label class="form-label" for="tEnd">Classes end <span class="text-danger">*</span></label>
                            <input class="form-control" type="date" id="tEnd" name="classes_end" required value="<?= e($term['classes_end'] ?? '') ?>">
                        </div>
                        <div class="col-12 col-md-6 col-xl-3">
                            <label class="form-label" for="tMaxFt">Full-time max <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input class="form-control" type="number" id="tMaxFt" name="max_units_full_time" min="1" max="40" step="0.5" required value="<?= e(isset($term['max_units_full_time']) ? rtrim(rtrim((string) $term['max_units_full_time'], '0'), '.') : '') ?>">
                                <span class="input-group-text">units</span>
                            </div>
                        </div>
                        <div class="col-12 col-md-6 col-xl-3">
                            <label class="form-label" for="tMaxPt">Part-time max <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input class="form-control" type="number" id="tMaxPt" name="max_units_part_time" min="1" max="40" step="0.5" required value="<?= e(isset($term['max_units_part_time']) ? rtrim(rtrim((string) $term['max_units_part_time'], '0'), '.') : '') ?>">
                                <span class="input-group-text">units</span>
                            </div>
                        </div>
                    </div>
                    <p class="small text-muted mt-2 mb-0">Maximum teaching load per faculty member (full-time and part-time), used by the load checks.</p>
                </div>
            </section>

            <section class="card sched-card" aria-labelledby="sched-cal-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-cal-h"><?= smsIcon('ti-calendar-time', ['aria-hidden' => 'true']) ?> Scheduling calendar</h2>
                        <span class="sched-sub">These dates feed the Overview, deadline banners and reminders.</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table sched-table submodule-table">
                            <thead><tr><th scope="col">Phase</th><th scope="col">Owner</th><th scope="col">Deadline</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($deadlines as $d): $id = 'dl-' . $d['deadline_type']; ?>
                                    <tr>
                                        <th scope="row" class="sched-code"><label for="<?= e($id) ?>" class="mb-0"><?= e($d['phase']) ?></label></th>
                                        <td><?= e($d['owner']) ?></td>
                                        <td style="min-width: 11rem">
                                            <input class="form-control form-control-sm" type="date" id="<?= e($id) ?>" name="deadlines[<?= e($d['deadline_type']) ?>]" required value="<?= e($d['due_date']) ?>">
                                        </td>
                                        <td><?= schedStatusBadge($d['status']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </fieldset>
        </div>

        <div class="col-12 col-xl-4 d-flex flex-column gap-3">
            <section class="card sched-card" aria-labelledby="sched-terms-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-terms-h"><?= smsIcon('ti-list', ['aria-hidden' => 'true']) ?> Terms</h2>
                    </div>
                    <ul class="sched-term-list">
                        <?php foreach ($terms as $t):
                            $current = $term && (int) $t['id'] === (int) $term['id']; ?>
                            <li class="<?= $current ? 'is-current' : '' ?>">
                                <span class="<?= $t['status'] === 'active' ? 'fw-semibold' : '' ?>"><?= e(schedTermLabel($t, true)) ?></span>
                                <span class="d-flex align-items-center gap-2">
                                    <?= schedStatusBadge($t['status'] === 'active' ? 'Open' : ($t['status'] === 'planning' ? 'Planning' : 'Closed')) ?>
                                    <?php if ($t['status'] === 'active'): ?>
                                        <a class="sched-link" href="<?= e($selfUrl) ?>"><?= $canEdit ? 'Edit' : 'View' ?></a>
                                    <?php else: ?>
                                        <button type="button" class="sched-link border-0 bg-transparent p-0" data-sched-action="Preview only: closed terms open read-only once the back end is connected.">View</button>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($canEdit && !$isNew): ?>
                        <a class="btn btn-outline-primary btn-sm mt-3" href="<?= e($selfUrl) ?>?new=1"><?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> New term</a>
                    <?php endif; ?>
                </div>
            </section>

            <section class="card sched-card">
                <div class="card-body">
                    <p class="small mb-3">
                        Only <strong>one term</strong> can be open. Opening a term unlocks the scheduling pages for that term.
                        Closing a term makes its schedule read-only.
                    </p>
                    <?php if ($canEdit): ?>
                        <div class="d-flex gap-2 flex-wrap">
                            <?php if ($isNew): ?>
                                <a class="btn btn-light" href="<?= e($selfUrl) ?>">Cancel</a>
                                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-lock-open', ['aria-hidden' => 'true']) ?> Open Term</button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> Save changes</button>
                            <?php endif; ?>
                        </div>
                        <?php if ($isNew): ?>
                            <p class="small text-muted mt-2 mb-0">Close the current term first: only one term can be open at a time.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</form>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
