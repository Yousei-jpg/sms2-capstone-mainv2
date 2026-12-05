<?php
/**
 * SMS 2 - Class Schedule - Submitted Drafts (P20, mockup p27)
 *
 * Staff's own submitted sections and special class requests, and what the
 * Academic Officer decided. Tabs: Submitted (waiting), Returned, Approved.
 * Returned items open again for editing. Staff only (own data).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Submitted Drafts';
$activeModule = 'scheduling';
$activePage   = 'submitted-drafts';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Submitted Drafts', 'url' => null],
];
$pageBannerIcon = 'ti-send';
$pageBannerDescription = 'Your submitted sections and special class requests and what the Academic Officer decided.';

schedPreflight('submitted-drafts');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('submitted-drafts');

$me = schedCurrentStaffName();
$items = array_values(array_filter(schedReviewItems(), static fn(array $i): bool => $i['encoder'] === $me));
// Newest submission first.
usort($items, static fn(array $a, array $b): int => strcmp((string) $b['submitted_at'], (string) $a['submitted_at']));
$tabs = ['submitted' => 'Submitted', 'returned' => 'Returned', 'approved' => 'Approved'];
$count = array_fill_keys(array_keys($tabs), 0);
foreach ($items as $i) { $count[$i['status']]++; }
$returned = array_values(array_filter($items, static fn(array $i): bool => $i['status'] === 'returned'));

/** '20 Jul 8:24 AM' today, otherwise '18 Jul'. */
$short = static function (?string $dt): string {
    if (!$dt) { return '—'; }
    $ts = strtotime($dt);
    return date('Y-m-d', $ts) === schedToday() ? date('j M g:i A', $ts) : date('j M', $ts);
};
/** Link that opens an item: the section in P11, a request in P13 (not built yet). */
$openLink = static function (array $i, string $label, string $class = 'sched-link'): string {
    return $i['kind'] === 'section'
        ? schedPageLink('section-assignment-tool', $label, $class, ['section' => $i['code']])
        : schedPageLink('special-class-scheduling', $label, $class, ['request' => $i['special']['id']]);
};
?>

<div class="sched-page">

<div class="sched-tabs" data-sched-list-filters="#schedMyWork" role="group" aria-label="Status">
    <?php foreach ($tabs as $key => $label): ?>
        <button type="button" class="sched-tab" data-filter-chip="status" data-value="<?= $key ?>" aria-pressed="<?= $key === 'submitted' ? 'true' : 'false' ?>">
            <?= e($label) ?> <span class="sched-tab-count is-<?= $key ?>"><?= (int) $count[$key] ?></span>
        </button>
    <?php endforeach; ?>
</div>

<section class="card sched-card" aria-label="My submitted work">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table sched-table submodule-table" id="schedMyWork">
                <thead><tr><th scope="col">Item</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Officer comment</th><th scope="col"><span class="visually-hidden">Open</span></th></tr></thead>
                <tbody>
                    <?php foreach ($items as $i): ?>
                        <tr data-row-filter data-status="<?= e($i['status']) ?>">
                            <td><span class="sched-code d-block"><?= e($i['title']) ?></span><small class="text-muted"><?= e($i['type']) ?></small></td>
                            <td class="text-nowrap"><?= e($short($i['submitted_at'])) ?></td>
                            <td><?= schedStatusBadge(schedSectionStatusLabel($i['status'])) ?></td>
                            <td><?= $i['review_comment'] ? '“' . e($i['review_comment']) . '”' : '<span class="text-muted">—</span>' ?></td>
                            <td class="text-end"><?= $openLink($i, $i['status'] === 'returned' ? 'Open section' : 'View') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="sched-empty" hidden><td colspan="5" class="text-center text-muted py-4">Nothing here.</td></tr>
                </tbody>
            </table>
        </div>
        <p class="small text-muted mb-0 mt-2">Waiting items are read-only while the Academic Officer reviews them.</p>
    </div>
</section>

<h2 class="h6 mb-0 mt-2">Returned to me</h2>
<?php if (!$returned): ?>
    <p class="small text-muted mb-0">Nothing returned. When the Academic Officer returns an item, it appears here with the comment.</p>
<?php endif; ?>
<?php foreach ($returned as $i): ?>
    <section class="card sched-card sched-returned-card">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <strong><?= e($i['title']) ?></strong>
                <?= schedStatusBadge('Returned') ?>
                <span class="small text-muted"><?= e($i['kind'] === 'section' ? 'Section' : 'Special class') ?> · returned <?= e(date('j M', strtotime((string) $i['reviewed_at']))) ?> by <?= e((string) $i['reviewed_by']) ?></span>
                <span class="ms-auto"><?= $openLink($i, 'Open ' . ($i['kind'] === 'section' ? 'section' : 'request'), 'btn btn-primary btn-sm') ?></span>
            </div>
            <div class="sched-comment mt-2"><?= smsIcon('ti-message-circle', ['aria-hidden' => 'true']) ?> “<?= e((string) $i['review_comment']) ?>”</div>
        </div>
    </section>
<?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
