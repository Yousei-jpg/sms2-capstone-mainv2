<?php
/**
 * SMS 2 - Class Schedule - Approval Queue (P18, mockups p37–p38)
 *
 * Section drafts and special class requests waiting for a decision.
 *   Academic Officer (full): Approve, Approve selected, Return to Staff (main reason and comment
 *   required). With the database they post (includes/actions-review.php).
 *   Super Admin (view only): tabs and item details.
 * ?item=sec-CODE or ?item=sc-ID opens an item.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Approval Queue';
$activeModule = 'scheduling';
$activePage   = 'approval-queue';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Approval Queue', 'url' => null],
];
$pageBannerIcon = 'ti-circle-check';
$pageBannerDescription = 'Section drafts and special class requests waiting for your decision.';

schedPreflight('approval-queue');
schedHandlePost('approval-queue', [
    'approve_item' => 'schedActQueueApprove',
    'approve_selected' => 'schedActQueueApproveSelected',
    'return_item' => 'schedActQueueReturn',
]);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('approval-queue');

$isOfficer = schedCanEdit('approval-queue');
$all = array_values(array_filter(schedReviewItems(), static fn(array $i): bool => in_array($i['status'], ['submitted', 'returned'], true)));
// Oldest first (the default sort).
usort($all, static fn(array $a, array $b): int => strcmp((string) $a['submitted_at'], (string) $b['submitted_at']));
$waiting = array_values(array_filter($all, static fn(array $i): bool => $i['status'] === 'submitted'));
$count = [
    'all' => count($waiting),
    'section' => count(array_filter($waiting, static fn(array $i): bool => $i['kind'] === 'section')),
    'special' => count(array_filter($waiting, static fn(array $i): bool => $i['kind'] === 'special')),
    'returned' => count($all) - count($waiting),
];

// Item opened first: the one asked for, else the newest waiting item.
$keys = array_column($all, 'key');
$open = (string) ($_GET['item'] ?? '');
if (!in_array($open, $keys, true)) {
    $newest = $waiting;
    usort($newest, static fn(array $a, array $b): int => strcmp((string) $b['submitted_at'], (string) $a['submitted_at']));
    $open = $newest[0]['key'] ?? ($keys[0] ?? '');
}
$teachers = schedTeachers();

/** '20 Jul 8:24' today, otherwise '18 Jul'. */
$short = static function (?string $dt): string {
    if (!$dt) { return '—'; }
    $ts = strtotime($dt);
    return date('Y-m-d', $ts) === schedToday() ? date('j M G:i', $ts) : date('j M', $ts);
};
$checkPill = static function (array $i): string {
    if ($i['status'] === 'returned') {
        return '<span class="sched-count-pill">Returned</span>';
    }
    if ($i['hard'] > 0) {
        return '<span class="sched-count-pill is-hard">' . $i['hard'] . ' hard</span>';
    }
    if ($i['soft'] > 0) {
        return '<span class="sched-count-pill is-soft">0 hard · ' . $i['soft'] . ' soft</span>';
    }
    return '<span class="sched-count-pill is-ok">Clean</span>';
};
$returnData = [];
?>

<div class="sched-page">
<?php schedViewOnlyNotice('approval-queue'); ?>

<div class="sched-tabs" data-sched-list-filters="#schedQueue" role="group" aria-label="Show">
    <?php foreach (['all' => 'All', 'section' => 'Section drafts', 'special' => 'Special classes', 'returned' => 'Returned'] as $key => $label): ?>
        <button type="button" class="sched-tab" data-filter-chip="tab" data-value="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>">
            <?= e($label) ?> <span class="sched-tab-count is-<?= $key === 'returned' ? 'returned' : 'submitted' ?>"><?= (int) $count[$key] ?></span>
        </button>
    <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap align-items-center gap-2">
    <?php if ($isOfficer): ?>
        <span class="small text-muted" data-selected-count>0 selected</span>
        <button type="button" class="btn btn-success btn-sm" data-approve-selected disabled><?= smsIcon('ti-checks', ['aria-hidden' => 'true']) ?> Approve selected</button>
        <?php if (schedUsesDatabase()): ?>
            <form method="post" id="schedApproveSelForm" hidden data-sched-post data-sched-confirm="Approve the ticked items? Each encoder is notified.">
                <?= csrfField() ?><?= schedActionField('approve_selected') ?>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <label class="visually-hidden" for="qSort">Sort</label>
    <select class="form-select form-select-sm w-auto ms-auto" id="qSort" data-queue-sort>
        <option value="asc">Oldest first</option>
        <option value="desc">Newest first</option>
    </select>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-q-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-q-h"><?= smsIcon('ti-inbox', ['aria-hidden' => 'true']) ?> Waiting for decision</h2></div>
                <?php if (!$all): ?>
                    <p class="text-muted mb-0">The queue is empty. Submitted sections and special class requests appear here.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm sched-table submodule-table sched-table-click" id="schedQueue">
                        <thead><tr>
                            <?php if ($isOfficer): ?><th scope="col"><span class="visually-hidden">Select</span></th><?php endif; ?>
                            <th scope="col">Item</th><th scope="col">Type</th><th scope="col">From</th><th scope="col">Submitted</th><th scope="col">Check</th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($all as $i):
                                $tab = $i['status'] === 'returned' ? 'returned' : 'all ' . $i['kind'];
                                $canPick = $isOfficer && $i['status'] === 'submitted' && $i['hard'] === 0; ?>
                                <tr data-row-filter data-tab="<?= e($tab) ?>" data-item="<?= e($i['key']) ?>" data-sort="<?= e((string) $i['submitted_at']) ?>"
                                    class="<?= $i['key'] === $open ? 'is-selected' : '' ?>" tabindex="0" aria-label="Show details of <?= e($i['title']) ?>">
                                    <?php if ($isOfficer): ?>
                                        <td><input class="form-check-input" type="checkbox" data-pick="<?= e($i['key']) ?>" aria-label="Select <?= e($i['title']) ?>"
                                            <?= $canPick ? '' : 'disabled title="' . ($i['hard'] > 0 ? 'Items with a hard conflict can\'t be approved' : 'Not waiting') . '"' ?>></td>
                                    <?php endif; ?>
                                    <td class="fw-semibold" data-item-title><?= e($i['title']) ?></td>
                                    <td class="text-nowrap"><?= e($i['type']) ?></td>
                                    <td class="text-nowrap"><?= e((string) $i['encoder']) ?></td>
                                    <td class="text-nowrap"><?= e($short($i['submitted_at'])) ?></td>
                                    <td><?= $checkPill($i) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="sched-empty" hidden><td colspan="<?= $isOfficer ? 6 : 5 ?>" class="text-center text-muted py-4">Nothing in this tab.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="sched-table-foot justify-content-end">
                    <span data-sched-count="#schedQueue" data-total="<?= count($all) ?>">Showing <?= count($all) ?> of <?= count($all) ?></span>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-label="Item details">
            <div class="card-body">
                <?php foreach ($all as $i):
                    $isSection = $i['kind'] === 'section'; ?>
                    <div data-item-panel="<?= e($i['key']) ?>" <?= $i['key'] === $open ? '' : 'hidden' ?>>
                        <div class="sched-card-head">
                            <h2><?= smsIcon('ti-file-description', ['aria-hidden' => 'true']) ?> Item details</h2>
                            <?= schedStatusBadge(schedSectionStatusLabel($i['status'])) ?>
                        </div>
                        <dl class="sched-dl">
                            <?php if ($isSection): $s = $i['section']; ?>
                                <dt>Section</dt><dd><strong><?= e($s['code']) ?></strong> · <?= e(schedYearLabel((int) $s['year_level'])) ?> · <?= (int) $s['max_students'] ?> students</dd>
                                <dt>Rows</dt><dd><?= (int) $s['stats']['filled'] ?> of <?= (int) $s['stats']['total'] ?> subjects · <?= (int) $s['stats']['units'] ?> units</dd>
                                <?php foreach ($s['subjects'] as $sub):
                                    if (!$sub['check'] || $sub['check']['status'] === 'ok') { continue; }
                                    $r = $sub['row']; ?>
                                    <dt class="<?= $sub['check']['status'] === 'hard' ? 'sched-dt-hard' : 'sched-dt-soft' ?>"><?= $sub['check']['status'] === 'hard' ? 'Hard conflict' : 'Soft warning' ?></dt>
                                    <dd><?= e($sub['code'] . ' ' . schedDaysShort($r['days']) . ' ' . schedTime($r['start'])) ?> — <?= e($sub['check']['message']) ?>
                                        <?php if ($sub['check']['reason']): ?><span class="d-block text-muted">Staff reason: “<?= e($sub['check']['reason']) ?>”</span><?php endif; ?></dd>
                                <?php endforeach; ?>
                            <?php else: $sc = $i['special']; ?>
                                <dt>Request</dt><dd><strong><?= e($sc['title']) ?></strong> · <?= e($sc['kind_label']) ?></dd>
                                <dt>For</dt><dd><?= e($sc['group']) ?><?= str_ends_with($sc['group'], 'students') ? '' : ' · ' . (int) $sc['students'] . ' students' ?></dd>
                                <dt>Subject</dt><dd><?= e($sc['subject'] . ' ' . $sc['subject_name']) ?></dd>
                                <dt>Teacher</dt><dd><?= e($sc['teacher']) ?></dd>
                                <dt>Room · time</dt><dd><?= e($sc['room']) ?> · <?= e($sc['when']) ?></dd>
                                <dt>Reason</dt><dd>“<?= e($sc['reason']) ?>”</dd>
                                <?php if ($sc['attachment']): ?><dt>Attached</dt><dd><?= smsIcon('ti-paperclip', ['aria-hidden' => 'true']) ?> <?= e($sc['attachment']) ?></dd><?php endif; ?>
                                <?php $issues = array_filter($i['check']['lines'], static fn(array $l): bool => in_array($l['status'], ['hard', 'soft'], true)); ?>
                                <dt>Check</dt><dd><?= $issues ? e(implode(' · ', array_column($issues, 'text'))) : 'No conflict with the term\'s rows' ?></dd>
                            <?php endif; ?>
                            <dt>From</dt><dd><?= e((string) $i['encoder']) ?> · submitted <?= e(schedWhen($i['submitted_at'])) ?></dd>
                            <?php if ($i['status'] === 'returned'): ?>
                                <dt>Returned</dt><dd><?= e(schedWhen($i['reviewed_at'])) ?> by <?= e((string) $i['reviewed_by']) ?>
                                    <span class="d-block">“<?= e((string) $i['review_comment']) ?>”</span></dd>
                            <?php endif; ?>
                        </dl>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <?php if ($isSection): ?>
                                <?php $u = schedPageUrl('section-assignment-tool', ['section' => $i['code']]); if ($u): ?>
                                    <a class="btn btn-light btn-sm" href="<?= e($u) ?>"><?= smsIcon('ti-external-link', ['aria-hidden' => 'true']) ?> Open in Section Assignment Tool</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <?= schedPageLink('special-class-scheduling', 'Open request', 'btn btn-light btn-sm', ['request' => $i['special']['id']]) ?>
                            <?php endif; ?>
                        </div>
                        <?php if ($isOfficer && $i['status'] === 'submitted'):
                            $returnData[$i['key']] = ['title' => $i['title'], 'encoder' => (string) $i['encoder'],
                                'what' => $isSection ? 'section' : 'request',
                                'first' => explode(' ', (string) $i['encoder'])[0]]; ?>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-light" data-return="<?= e($i['key']) ?>"><?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Return to Staff</button>
                                <?php if ($i['hard'] > 0): ?>
                                    <?= schedPageLink('conflict-checker', 'Fix conflicts', 'btn btn-danger', ['section' => $i['code']]) ?>
                                <?php elseif (schedUsesDatabase()): ?>
                                    <form method="post" class="d-inline" data-sched-post>
                                        <?= csrfField() ?><?= schedActionField('approve_item') ?><input type="hidden" name="item" value="<?= e($i['key']) ?>">
                                        <button type="submit" class="btn btn-success"><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Approve</button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-success" data-sched-action="Preview only: <?= e($i['title']) ?> is not approved yet. <?= e((string) $i['encoder']) ?> will be notified when it is."><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Approve</button>
                                <?php endif; ?>
                            </div>
                            <p class="small text-muted mt-2 mb-0">Items with a hard conflict show <strong>Fix conflicts</strong> instead of Approve.</p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$all): ?><p class="text-muted mb-0">Pick an item to see its details.</p><?php endif; ?>
            </div>
        </section>
    </div>
</div>
</div>

<?php if ($isOfficer): schedJsonData('schedReturnData', $returnData); ?>
<div class="modal fade" id="schedReturnModal" tabindex="-1" aria-labelledby="schedReturnTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader data-return-form<?= schedUsesDatabase() ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedReturnTitle"><?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true', 'class' => 'text-warning']) ?> Return to Staff</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('return_item') ?>
                <input type="hidden" name="item" value="">
                <p>Return <strong data-r-title></strong> (<span data-r-encoder></span>) for changes.</p>
                <label class="form-label" for="qReason">Main reason <span class="text-danger">*</span></label>
                <select class="form-select mb-3" id="qReason" name="return_reason" required>
                    <option value="">Choose…</option>
                    <?php foreach (SCHED_RETURN_REASONS as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <label class="form-label" for="qComment">Comment to Staff <span class="text-danger">*</span></label>
                <textarea class="form-control" id="qComment" name="comment" rows="4" minlength="10" maxlength="500" required
                          placeholder="Tell Staff exactly what to change"></textarea>
                <div class="form-text">Required · at least 10 characters</div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="qEmail" name="email" value="1" checked>
                    <label class="form-check-label" for="qEmail">Also send by email</label>
                </div>
                <div class="alert alert-info sched-alert d-flex gap-2 mt-3 mb-0">
                    <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
                    <span>The <span data-r-what>section</span> goes back to <strong>Returned</strong>; <span data-r-first></span> can edit it again and resubmit. The comment is kept in its history.</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning"><?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Return <span data-r-what>section</span></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php schedPageScript('approval-queue'); ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
