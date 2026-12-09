<?php
/**
 * SMS 2 - Class Schedule - Publish Schedule (P19, mockups p39–p40)
 *
 * Readiness check, timetable preview and publishing of the term schedule.
 *   Academic Officer (full): Publish (only when all checks pass; typed confirmation). With the
 *   database it posts (schedActPublish() in includes/actions-review.php checks everything again).
 *   Super Admin (view only).
 * GET: by = section | teacher | room, id = what to preview.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Publish Schedule';
$activeModule = 'scheduling';
$activePage   = 'publish-schedule';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Publish Schedule', 'url' => null],
];
$pageBannerIcon = 'ti-speakerphone';
$pageBannerDescription = 'Check readiness, preview and publish the term schedule.';

schedPreflight('publish-schedule');
schedHandlePost('publish-schedule', ['publish' => 'schedActPublish']);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('publish-schedule');

$isOfficer = schedCanEdit('publish-schedule');
$term = schedCurrentTerm();
$checks = schedPublishChecks();
$passing = count(array_filter(array_column($checks, 'pass')));
$ready = $passing === count($checks);
$selfUrl = BASE_URL . '/modules/scheduling/pages/publish-schedule.php';

// Preview: only approved rows are published.
$sections = schedSectionRows();
$approvedRows = array_values(array_filter(schedScheduleRows(), static fn(array $r): bool => ($sections[$r['section']]['status'] ?? '') === 'approved'));
$teachers = schedTeachers();
$options = ['section' => [], 'teacher' => [], 'room' => []];
foreach ($approvedRows as $r) {
    $options['section'][$r['section']] = $r['section'];
    $options['teacher'][(string) $r['teacher_id']] = $teachers[$r['teacher_id']]['name'] ?? '';
    $options['room'][$r['room']] = $r['room'];
}
foreach ($options as &$o) { asort($o); }
unset($o);
$by = (string) ($_GET['by'] ?? 'section');
if (!isset($options[$by])) { $by = 'section'; }
$id = (string) ($_GET['id'] ?? '');
if (!isset($options[$by][$id])) { $id = (string) (array_key_first($options[$by]) ?? ''); }
$preview = array_values(array_filter($approvedRows, static fn(array $r): bool => match ($by) {
    'teacher' => (string) $r['teacher_id'] === $id,
    'room' => $r['room'] === $id,
    default => $r['section'] === $id,
}));
$caption = match ($by) {
    'teacher' => static fn(array $r): string => substr($r['section'], strpos($r['section'], '-') + 1) . ' · ' . $r['room'],
    'room' => static fn(array $r): string => $r['section'],
    default => static fn(array $r): string => $r['room'],
};

// Versions: this term's and earlier terms'.
$versions = schedPublishedVersions();
$thisTerm = array_values(array_filter($versions, static fn(array $v): bool => $v['term_id'] === ($term['id'] ?? 0)));
$working = schedWorkingVersion();
$isPublished = $working['status'] === 'published';
$nextVersion = $working['status'] === 'draft' ? $working['version'] : ($thisTerm ? max(array_column($thisTerm, 'version')) + 1 : 1);
$counts = schedSectionCounts();
$conf = schedConflictCounts();
$audience = schedPublishAudience();
$maxUnits = $teachers ? max(array_column($teachers, 'max_units')) : 24;
?>

<div class="sched-page">
<?php schedViewOnlyNotice('publish-schedule'); ?>

<div class="row g-3">
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-ready-h">
            <div class="card-body d-flex flex-column">
                <div class="sched-card-head"><h2 id="sched-ready-h"><?= smsIcon('ti-list-check', ['aria-hidden' => 'true']) ?> Readiness checklist · <?= $passing ?> of <?= count($checks) ?></h2></div>
                <ul class="sched-ready-list">
                    <?php foreach ($checks as $c): ?>
                        <li class="<?= $c['pass'] ? 'is-pass' : 'is-fail' ?>">
                            <?= smsIcon($c['pass'] ? 'ti-circle-check-filled' : 'ti-circle-x-filled', ['aria-hidden' => 'true', 'class' => 'sched-ready-icon']) ?>
                            <span class="flex-grow-1"><strong><?= e($c['label']) ?></strong>
                                <span class="visually-hidden"><?= $c['pass'] ? '(passes)' : '(fails)' ?></span>
                                <small class="d-block text-muted"><?= e($c['detail']) ?></small></span>
                            <?php if (!$c['pass']): ?><?= schedPageLink($c['fix'], 'Fix in ' . $c['fix_label']) ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($isOfficer && $isPublished): ?>
                    <div class="alert alert-success sched-alert d-flex gap-2 mt-auto mb-0">
                        <?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?>
                        <span>Version <?= (int) $working['version'] ?> of this term is published. Its rows are read-only.</span>
                    </div>
                <?php elseif ($isOfficer): ?>
                    <div class="mt-auto pt-3 text-end">
                        <button type="button" class="btn btn-primary" <?= $ready ? 'data-bs-toggle="modal" data-bs-target="#schedPublishModal"' : 'disabled' ?>
                                title="<?= $ready ? 'Publish the term schedule' : 'Every check must pass first' ?>">
                            <?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Publish schedule
                        </button>
                        <?php if (!$ready): ?><p class="small text-muted mt-2 mb-0">Publishing unlocks when all <?= count($checks) ?> checks pass<?php
                            $due = schedDeadline('publishing'); echo $due ? ' · due ' . e(schedShortDate($due['due_date'])) : ''; ?>.</p><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-7 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-prev-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-prev-h"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?> Preview timetables</h2>
                    <span class="sched-sub">Approved rows only, exactly as they will be published</span></div>
                <?php if (!$approvedRows): ?>
                    <p class="text-muted mb-0">No section is approved yet, so there is nothing to preview.</p>
                <?php else: ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <div class="sched-chips" role="group" aria-label="Preview by">
                            <?php foreach (['section' => 'By section', 'teacher' => 'By teacher', 'room' => 'By room'] as $k => $label): ?>
                                <a class="sched-chip<?= $k === $by ? ' is-on' : '' ?>" href="<?= e($selfUrl . '?by=' . $k) ?>" <?= $k === $by ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
                            <?php endforeach; ?>
                        </div>
                        <label class="visually-hidden" for="pId">Show</label>
                        <select class="form-select form-select-sm w-auto ms-auto" id="pId" data-sched-nav="<?= e($selfUrl . '?by=' . $by . '&id=') ?>">
                            <?php foreach ($options[$by] as $k => $label): ?><option value="<?= e((string) $k) ?>" <?= (string) $k === $id ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php schedRenderWeekGrid($preview, [], 'Published timetable preview of ' . ($options[$by][$id] ?? ''), $caption,
                        static fn(array $r): string => 'published'); ?>
                    <p class="small text-muted mt-2 mb-0"><?= count($options['section']) ?> approved section<?= count($options['section']) === 1 ? '' : 's' ?> so far; drafts are not published.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="card sched-card" aria-labelledby="sched-ver-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-ver-h"><?= smsIcon('ti-history', ['aria-hidden' => 'true']) ?> Version history</h2></div>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table">
                        <thead><tr><th scope="col">Version</th><th scope="col">Published</th><th scope="col">By</th><th scope="col"><span class="visually-hidden">Open</span></th></tr></thead>
                        <tbody>
                            <?php if (!$thisTerm): ?>
                                <tr><td>—</td><td colspan="3" class="text-muted">Not yet published this term</td></tr>
                            <?php endif; ?>
                            <?php foreach ($versions as $v): ?>
                                <tr>
                                    <td class="sched-code">v<?= (int) $v['version'] ?> · <?= e($v['term']) ?></td>
                                    <td><?= e(date('j M Y', strtotime($v['published_at']))) ?></td>
                                    <td><?= e($v['published_by']) ?></td>
                                    <td class="text-end"><button type="button" class="btn btn-link btn-sm p-0 sched-link" data-sched-action="Preview only: published versions open read-only once the back end is connected.">View</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mb-0">Every publish saves a new version; earlier versions and terms are kept.</p>
            </div>
        </section>
    </div>
</div>
</div>

<?php if ($isOfficer && $ready && !$isPublished): ?>
<div class="modal fade" id="schedPublishModal" tabindex="-1" aria-labelledby="schedPublishTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader data-publish-form<?= schedUsesDatabase() ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedPublishTitle"><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> Confirm Publish</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('publish') ?>
                <p class="small">
                    <span class="badge-sms badge-sms--success"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?> <?= count($checks) ?> of <?= count($checks) ?> checks pass</span>
                    <span class="text-muted ms-1"><?= (int) $counts['total'] ?> sections · <?= (int) $conf['hard'] ?> hard conflicts · all teachers ≤ <?= (int) $maxUnits ?> units</span>
                </p>
                <p>Publishing <strong><?= e(schedTermLabel($term)) ?></strong> as <strong>version <?= (int) $nextVersion ?></strong> will:</p>
                <ul class="sched-effects">
                    <li><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?> <span>Make all rows read-only (later changes create version <?= (int) $nextVersion + 1 ?> with a change log)</span></li>
                    <li><?= smsIcon('ti-bell', ['aria-hidden' => 'true']) ?> <span>Notify <?= (int) $audience['faculty'] ?> faculty, <?= (int) $audience['staff'] ?> staff and the Super Admin (in-app + email)</span></li>
                    <li><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> <span>Fill My Schedule for every teacher and update their calendar (.ics) feeds</span></li>
                    <li><?= smsIcon('ti-share', ['aria-hidden' => 'true']) ?> <span>Send <code>schedule.published</code> to other SMS 2 modules (e.g. Registrar enrolment, student portal)</span></li>
                </ul>
                <label class="form-label" for="pConfirm">Type PUBLISH to confirm</label>
                <input class="form-control" id="pConfirm" name="confirm" autocomplete="off" required pattern="PUBLISH" data-publish-confirm>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-publish-go disabled><?= smsIcon('ti-speakerphone', ['aria-hidden' => 'true']) ?> Publish schedule</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
