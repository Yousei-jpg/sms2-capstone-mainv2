<?php
/**
 * SMS 2 - Class Schedule - Time Block Customizer (P08, mockup p18)
 *
 * The class periods allowed this term. Section rows can only use these blocks.
 * Super Admin and Admin: add, edit, deactivate. Academic Officer: view only.
 * A block that is in use can only be deactivated; delete only if never used.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Time Block Customizer';
$activeModule = 'scheduling';
$activePage   = 'time-block-customizer';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Time Block Customizer', 'url' => null],
];
$pageBannerIcon = 'ti-clock';
$pageBannerDescription = 'The class periods allowed this term. Section rows can only use these blocks.';

schedPreflight('time-block-customizer');
schedHandlePost('time-block-customizer', [
    'save_block' => 'schedActSaveBlock',
    'deactivate_block' => 'schedActDeactivateBlock',
    'reactivate_block' => 'schedActReactivateBlock',
    'delete_block' => 'schedActDeleteBlock',
]);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('time-block-customizer');

$canEdit = schedCanEdit('time-block-customizer');
$term = schedCurrentTerm();
$blocks = schedTimeBlocks();

$patterns = ['mwf' => 'Mon/Wed/Fri', 'tth' => 'Tue/Thu', 'sat' => 'Sat', 'other' => 'Other'];
$patternCounts = array_fill_keys(array_keys($patterns), 0);
foreach ($blocks as $b) { $patternCounts[schedDayPattern($b['days'])]++; }

// Times offered in the Start / End lists: 6:00 AM to 9:00 PM, every 30 minutes.
$timeOptions = [];
for ($m = 6 * 60; $m <= 21 * 60; $m += 30) {
    $timeOptions[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}
$blocksJson = json_encode(array_map(static fn(array $b): array => [
    'label' => $b['label'], 'days' => $b['days'], 'start' => $b['start_time'],
    'end' => $b['end_time'], 'active' => (int) $b['is_active'] === 1,
], $blocks), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>

<div class="sched-page">
<?php schedViewOnlyNotice('time-block-customizer'); ?>

<div class="row g-3">
    <?php if ($canEdit): ?>
    <div class="col-12 col-xl-4">
        <section class="card sched-card" aria-labelledby="sched-addblock-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-addblock-h"><?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> <span data-block-title>Add Time Block</span></h2>
                </div>
                <form method="post" action="" novalidate data-sched-block-form data-blocks="<?= e((string) $blocksJson) ?>"
                      <?= schedFormMode('Preview only: the time block is not saved yet.') ?>>
                    <?= csrfField() ?>
                    <?= schedActionField('save_block') ?>
                    <input type="hidden" name="block_id" value="">
                    <div class="mb-3">
                        <label class="form-label" for="bCode">Block code <span class="text-danger">*</span></label>
                        <input class="form-control" id="bCode" name="label" maxlength="20" required placeholder="e.g. SAT-L3" autocomplete="off">
                    </div>
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 mb-2">Days <span class="text-danger">*</span></legend>
                        <div class="sched-days">
                            <?php foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'] as $num => $day): ?>
                                <input type="checkbox" id="bDay<?= $num ?>" name="days[]" value="<?= $num ?>">
                                <label for="bDay<?= $num ?>"><?= $day ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="bStart">Start <span class="text-danger">*</span></label>
                            <select class="form-select" id="bStart" name="start_time" required>
                                <option value="">Choose…</option>
                                <?php foreach ($timeOptions as $t): ?><option value="<?= $t ?>"><?= e(schedTime($t)) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="bEnd">End <span class="text-danger">*</span></label>
                            <select class="form-select" id="bEnd" name="end_time" required>
                                <option value="">Choose…</option>
                                <?php foreach ($timeOptions as $t): ?><option value="<?= $t ?>"><?= e(schedTime($t)) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="bUse">Use</label>
                        <select class="form-select" id="bUse" name="block_type">
                            <?php foreach (SCHED_BLOCK_TYPES as $value => $label): ?>
                                <option value="<?= e($value) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div data-sched-overlap role="status" aria-live="polite"></div>
                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <button type="reset" class="btn btn-light" data-block-clear>Clear</button>
                        <button type="submit" class="btn btn-primary"><?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> <span data-block-submit>Add Time Block</span></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $canEdit ? 'col-xl-8' : '' ?>">
        <section class="card sched-card h-100" aria-labelledby="sched-blocks-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-blocks-h"><?= smsIcon('ti-clock', ['aria-hidden' => 'true']) ?> Time blocks<?= $term ? ' · ' . e(schedTermLabel($term)) : '' ?></h2>
                </div>
                <div class="sched-chips mb-3" data-sched-filter="#schedBlocks" role="group" aria-label="Filter by day pattern">
                    <button type="button" class="sched-chip" data-filter="all" aria-pressed="true">All<span class="sched-chip-count"><?= count($blocks) ?></span></button>
                    <?php foreach ($patterns as $key => $label): ?>
                        <button type="button" class="sched-chip" data-filter="<?= $key ?>" aria-pressed="false"><?= e($label) ?><span class="sched-chip-count"><?= $patternCounts[$key] ?></span></button>
                    <?php endforeach; ?>
                </div>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table" id="schedBlocks">
                        <thead>
                            <tr>
                                <th scope="col">Code</th><th scope="col">Days</th><th scope="col">Time</th>
                                <th scope="col">Length</th><th scope="col">Use</th><th scope="col">Status</th>
                                <?php if ($canEdit): ?><th scope="col"><span class="visually-hidden">Actions</span></th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($blocks as $b):
                                $active = (int) $b['is_active'] === 1;
                                $editData = json_encode(['id' => $b['id'], 'label' => $b['label'], 'days' => $b['days'], 'start' => $b['start_time'], 'end' => $b['end_time'], 'type' => $b['block_type']]);
                                ?>
                                <tr data-group="<?= schedDayPattern($b['days']) ?>"<?= $active ? '' : ' class="sched-row-off"' ?>>
                                    <td class="sched-code"><?= e($b['label']) ?></td>
                                    <td><?= e(schedDays($b['days'])) ?></td>
                                    <td class="text-nowrap"><?= e(schedTimeRange($b['start_time'], $b['end_time'])) ?></td>
                                    <td><?= e(schedHours($b['start_time'], $b['end_time'])) ?></td>
                                    <td><?= e(SCHED_BLOCK_TYPES[$b['block_type']] ?? $b['block_type']) ?></td>
                                    <td><?= schedStatusBadge($active ? 'Active' : 'Inactive') ?></td>
                                    <?php if ($canEdit): ?>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="sched-icon-btn" data-block-edit="<?= e((string) $editData) ?>" title="Edit <?= e($b['label']) ?>" aria-label="Edit <?= e($b['label']) ?>"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?></button>
                                            <?php if ($active): ?>
                                                <?= schedActionButton('deactivate_block', ['block_id' => $b['id']], 'Preview only: ' . $b['label'] . ' is not deactivated yet.',
                                                        'sched-icon-btn sched-danger', 'Deactivate ' . $b['label'], smsIcon('ti-ban', ['aria-hidden' => 'true']),
                                                        'Deactivate ' . $b['label'] . '? It is hidden from new assignments; classes already in it keep it.') ?>
                                            <?php else: ?>
                                                <?= schedActionButton('reactivate_block', ['block_id' => $b['id']], 'Preview only: ' . $b['label'] . ' is not reactivated yet.',
                                                        'sched-icon-btn', 'Reactivate ' . $b['label'], smsIcon('ti-rotate', ['aria-hidden' => 'true'])) ?>
                                            <?php endif; ?>
                                            <?php if (!$b['in_use']): ?>
                                                <?= schedActionButton('delete_block', ['block_id' => $b['id']], 'Preview only: ' . $b['label'] . ' is not deleted yet.',
                                                        'sched-icon-btn sched-danger', 'Delete ' . $b['label'] . ' (never used)', smsIcon('ti-trash', ['aria-hidden' => 'true']),
                                                        'Delete ' . $b['label'] . '? This cannot be undone.') ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="sched-empty" hidden><td colspan="<?= $canEdit ? 7 : 6 ?>" class="text-center text-muted py-3">No time blocks with this day pattern.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="sched-table-foot">
                    <span><?= $canEdit ? 'Pen = edit · ban = deactivate (delete only if never used). Editing a block in use flags the affected drafts.' : 'Staff pick from these blocks in the Section Assignment Tool.' ?></span>
                    <span data-sched-count="#schedBlocks" data-total="<?= count($blocks) ?>">Showing <?= count($blocks) ?> of <?= count($blocks) ?></span>
                </div>
            </div>
        </section>
    </div>
</div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
