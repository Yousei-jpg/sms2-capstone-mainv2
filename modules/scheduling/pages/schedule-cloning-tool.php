<?php
/**
 * SMS 2 - Class Schedule - Schedule Cloning Tool (P10, mockup p20)
 *
 * Copies a closed term's schedule into the open term as Draft rows, so Staff
 * start from last year's sections instead of an empty term. Rows whose
 * teacher, room or time block no longer exists arrive with that field empty
 * and a flag for Staff. Nothing is published.
 *   Super Admin, Admin (full): clone settings, preview, Clone as Draft.
 *   Academic Officer (view only): the preview.
 * ?from=TERM_ID picks the source term; ?program, ?teachers, ?rooms, ?blocks,
 * ?special and ?sections (1/0) are the settings.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Schedule Cloning Tool';
$activeModule = 'scheduling';
$activePage   = 'schedule-cloning-tool';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Schedule Cloning Tool', 'url' => null],
];
$pageBannerIcon = 'ti-copy';
$pageBannerDescription = 'Copy a previous term\'s schedule into the new term as a draft.';

schedPreflight('schedule-cloning-tool');
schedHandlePost('schedule-cloning-tool', ['clone' => 'schedActClone']);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('schedule-cloning-tool');

$canEdit = schedCanEdit('schedule-cloning-tool');
$term = schedCurrentTerm();
$terms = array_values(array_filter(schedTerms(), static fn(array $t): bool => $t['status'] === 'closed' && schedClonePreview($t['id']) !== null));
$termIds = array_column($terms, 'id');
$last = schedLastClone();

// Default source: the same semester one year back (else the newest closed term).
$default = $termIds[0] ?? 0;
if ($term) {
    foreach ($terms as $t) {
        if ($t['semester'] === $term['semester']) { $default = $t['id']; break; }
    }
}
$from = (int) ($_GET['from'] ?? $default);
if (!in_array($from, $termIds, true)) {
    $from = $default;
}
$opt = static fn(string $k, bool $def): bool => isset($_GET['from']) ? ($_GET[$k] ?? '0') === '1' : $def;
$settings = [
    'sections' => $opt('sections', true), 'teachers' => $opt('teachers', true), 'rooms' => $opt('rooms', true),
    'blocks' => $opt('blocks', true), 'special' => $opt('special', false),
];
$programs = schedPrograms();
$program = (string) ($_GET['program'] ?? '');
if (!isset($programs[$program])) {
    $program = '';
}

$preview = $from ? schedClonePreview($from) : null;
$fromTerm = null;
foreach ($terms as $t) {
    if ($t['id'] === $from) { $fromTerm = $t; }
}
// With a field left out, every copied row arrives with that field empty, so every row needs Staff.
$keepAll = $settings['teachers'] && $settings['rooms'] && $settings['blocks'];
$rows = [];
$tot = ['sections' => 0, 'rows' => 0, 'as_is' => 0, 'review' => 0];
if ($preview && $settings['sections']) {
    foreach ($preview['programs'] as $p) {
        if ($program !== '' && $p['program'] !== $program) { continue; }
        $p['as_is'] = $keepAll ? $p['as_is'] : 0;
        $p['review'] = $keepAll ? $p['review'] : $p['rows'];
        $rows[] = $p;
        foreach (['sections', 'rows', 'as_is', 'review'] as $k) { $tot[$k] += $p[$k]; }
    }
}
$reviewRows = $preview && $keepAll
    ? array_values(array_filter($preview['review'], static fn(array $r): bool => $program === '' || $r['program'] === $program)) : [];
$left = array_filter(['teachers' => 'teachers', 'rooms' => 'rooms', 'blocks' => 'time blocks'], static fn(string $k): bool => !$settings[$k], ARRAY_FILTER_USE_KEY);
$newSections = $last ? count($last['new_sections']) : 0;
$selfUrl = (string) schedPageUrl('schedule-cloning-tool');
?>

<div class="sched-page">
<?php schedViewOnlyNotice('schedule-cloning-tool'); ?>
<?php if (!$term): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span>No term is open. The Super Admin opens a term in <?= schedPageLink('academic-term-setup', 'Academic Term Setup') ?> first.</span></div>
<?php else: ?>
<?php if ($last):
    $lastFrom = null;
    foreach (schedTerms() as $t) { if ($t['id'] === $last['from_term_id']) { $lastFrom = $t; } } ?>
    <div class="alert alert-info sched-alert d-flex gap-2" role="status">
        <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
        <div><strong>Already cloned.</strong> <?= e($lastFrom ? schedTermLabel($lastFrom) : 'A previous term') ?> was copied into this term
            on <?= e(schedShortDate(substr($last['at'], 0, 10))) ?> by <?= e($last['by']) ?>. Cloning again adds rows only to sections that have none yet; existing drafts are not changed.
            <span class="d-block mt-1"><?= schedPageLink('section-assignment-tool', 'View cloned drafts') ?></span></div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <?php if ($canEdit): ?>
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-clone-set-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-clone-set-h"><?= smsIcon('ti-adjustments', ['aria-hidden' => 'true']) ?> Clone settings</h2></div>
                <form method="get" action="<?= e($selfUrl) ?>" data-no-loader>
                    <div class="mb-3">
                        <label class="form-label" for="cFrom">Copy from <span class="text-danger">*</span></label>
                        <select class="form-select" id="cFrom" name="from" required>
                            <?php foreach ($terms as $t): ?>
                                <option value="<?= (int) $t['id'] ?>" <?= $t['id'] === $from ? 'selected' : '' ?>><?= e(schedTermLabel($t)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="cInto">Copy into</label>
                        <input class="form-control" id="cInto" value="<?= e(schedTermLabel($term) . ' (open)') ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="cProgram">Programs</label>
                        <select class="form-select" id="cProgram" name="program">
                            <option value="">All programs (<?= count($programs) ?>)</option>
                            <?php foreach ($programs as $code => $name): ?>
                                <option value="<?= e($code) ?>" <?= $program === $code ? 'selected' : '' ?>><?= e($code . ' · ' . $name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php foreach (['sections' => 'Copy sections and subjects', 'teachers' => 'Keep teachers', 'rooms' => 'Keep rooms',
                                    'blocks' => 'Keep time blocks', 'special' => 'Copy special classes'] as $k => $label): ?>
                        <div class="form-check mb-2">
                            <input type="hidden" name="<?= e($k) ?>" value="0">
                            <input class="form-check-input" type="checkbox" id="c_<?= e($k) ?>" name="<?= e($k) ?>" value="1" <?= $settings[$k] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="c_<?= e($k) ?>"><?= e($label) ?></label>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-light mt-2"><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Update preview</button>
                </form>
            </div>
        </section>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $canEdit ? 'col-xl-7' : '' ?>">
        <section class="card sched-card h-100" aria-labelledby="sched-clone-prev-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-clone-prev-h"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?> Preview by program</h2>
                    <span class="sched-sub"><?= e($fromTerm ? schedTermLabel($fromTerm, true) : '') ?> → <?= e(schedTermLabel($term, true)) ?></span>
                </div>
                <?php if (!$preview): ?>
                    <p class="text-muted mb-0">There is no closed term to copy from.</p>
                <?php elseif (!$settings['sections']): ?>
                    <p class="text-muted mb-0">Tick <strong>Copy sections and subjects</strong> to copy rows. Without it nothing is copied.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table sched-table submodule-table" id="schedClonePreview">
                            <thead><tr><th scope="col">Program</th><th scope="col" class="text-end">Sections</th><th scope="col" class="text-end">Rows</th>
                                <th scope="col" class="text-end">Copied as is</th><th scope="col" class="text-end">Need review</th></tr></thead>
                            <tbody>
                                <?php foreach ($rows as $p): ?>
                                    <tr>
                                        <td class="sched-code"><?= e($p['program']) ?></td>
                                        <td class="text-end"><?= (int) $p['sections'] ?></td>
                                        <td class="text-end"><?= (int) $p['rows'] ?></td>
                                        <td class="text-end"><?= (int) $p['as_is'] ?></td>
                                        <td class="text-end"><span class="sched-count-pill <?= $p['review'] > 0 ? 'is-soft' : 'is-ok' ?>"><?= (int) $p['review'] ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end"><?= (int) $tot['sections'] ?></td><td class="text-end"><?= (int) $tot['rows'] ?></td>
                                <td class="text-end"><?= (int) $tot['as_is'] ?></td><td class="text-end"><?= (int) $tot['review'] ?></td></tr></tfoot>
                        </table>
                    </div>

                    <?php if (!$keepAll): ?>
                        <div class="alert alert-warning sched-alert d-flex gap-2">
                            <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                            <span><strong>All <?= (int) $tot['rows'] ?> rows need review:</strong> they are copied without <?= e(implode(' and ', $left)) ?>, so Staff fill those in for every row.</span>
                        </div>
                    <?php elseif ($tot['review'] > 0): ?>
                        <div class="alert alert-warning sched-alert d-flex gap-2">
                            <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                            <span><strong><?= (int) $tot['review'] ?> row<?= $tot['review'] === 1 ? '' : 's' ?> need review:</strong> inactive teachers or rooms, or time blocks that no longer exist.
                                They are copied with an empty field and a flag for Staff.<?= $program === '' && $newSections ? ' The ' . $newSections . ' new section' . ($newSections === 1 ? '' : 's') . ' of this term start empty.' : '' ?></span>
                        </div>
                        <details class="small mb-3">
                            <summary class="text-muted">Show the rows that need review</summary>
                            <ul class="sched-reasons mt-2 mb-0">
                                <?php foreach ($reviewRows as $r): ?>
                                    <li><strong><?= e($r['section'] . ' · ' . $r['subject']) ?></strong> — <?= e($r['reason']) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php else: ?>
                        <div class="alert alert-success sched-alert d-flex gap-2"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?>
                            <span>Every row can be copied as it is.</span></div>
                    <?php endif; ?>
                    <?php if ($settings['special']): ?>
                        <p class="small mb-2"><?= smsIcon('ti-star', ['aria-hidden' => 'true']) ?> <?= $preview['special'] === 1 ? '1 weekly special class is copied as a Draft request' : (int) $preview['special'] . ' weekly special classes are copied as Draft requests' ?> (Staff submit <?= $preview['special'] === 1 ? 'it' : 'them' ?> for approval again).</p>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <span class="small text-muted">Nothing is published. All rows arrive as <strong>Draft</strong>.</span>
                        <?php if ($canEdit): ?>
                            <button type="button" class="btn btn-primary ms-auto" data-bs-toggle="modal" data-bs-target="#schedCloneModal" <?= $tot['rows'] === 0 ? 'disabled' : '' ?>>
                                <?= smsIcon('ti-copy', ['aria-hidden' => 'true']) ?> Clone as Draft</button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?php if ($canEdit && $preview && $settings['sections'] && $tot['rows'] > 0): ?>
<div class="modal fade" id="schedCloneModal" tabindex="-1" aria-labelledby="schedCloneTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader data-sched-close
              <?= schedFormMode("Preview only: nothing was copied yet. After cloning, 'View cloned drafts' opens the Section Assignment Tool and Staff are notified.") ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedCloneTitle"><?= smsIcon('ti-copy', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> Clone as Draft</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?>
                <?= schedActionField('clone') ?>
                <input type="hidden" name="from" value="<?= (int) $from ?>">
                <input type="hidden" name="program" value="<?= e($program) ?>">
                <?php foreach ($settings as $k => $on): ?><input type="hidden" name="<?= e($k) ?>" value="<?= $on ? '1' : '0' ?>"><?php endforeach; ?>
                <p>Copy <strong><?= (int) $tot['rows'] ?> rows</strong> of <?= (int) $tot['sections'] ?> sections from <strong><?= e($fromTerm ? schedTermLabel($fromTerm) : '') ?></strong>
                    into <strong><?= e(schedTermLabel($term)) ?></strong>?</p>
                <ul class="sched-effects">
                    <li><?= smsIcon('ti-file-pencil', ['aria-hidden' => 'true']) ?><span>Every row arrives as <strong>Draft</strong>; nothing is published.</span></li>
                    <li><?= smsIcon('ti-flag', ['aria-hidden' => 'true']) ?><span><?= (int) $tot['review'] ?> row<?= $tot['review'] === 1 ? '' : 's' ?> arrive with an empty field and a flag for Staff.</span></li>
                    <?php if ($last): ?><li><?= smsIcon('ti-shield-check', ['aria-hidden' => 'true']) ?><span>Sections that already have rows are skipped.</span></li><?php endif; ?>
                    <li><?= smsIcon('ti-bell', ['aria-hidden' => 'true']) ?><span>Staff are notified that the cloned drafts are ready.</span></li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-copy', ['aria-hidden' => 'true']) ?> Clone as Draft</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
