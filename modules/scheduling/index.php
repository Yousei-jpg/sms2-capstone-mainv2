<?php
/**
 * SMS 2 - Class Schedule - Workspace Overview
 */
$pageTitle    = 'Class Schedule';
$activeModule = 'scheduling';
$activePage   = '';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => null],
];

require_once __DIR__ . '/../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../includes/layout-start.php';
require_once __DIR__ . '/../../includes/nav-icons.php';

renderBreadcrumbs($breadcrumbs);

$visibleModules = function_exists('getVisibleModules') ? getVisibleModules($MODULES) : $MODULES;
$moduleMeta = $visibleModules['scheduling'] ?? $MODULES['scheduling'];
$pagesBySlug = [];
foreach ($moduleMeta['pages'] as $page) {
    $pagesBySlug[$page['slug']] = $page['title'];
}

$groupDescriptions = [
    'Schedule Setup' => 'Build sections, assign faculty, and prepare academic schedules.',
    'Conflict & Rooms' => 'Check availability and keep schedules free from collisions.',
    'Tools & Integration' => 'Clone schedules, create time blocks, and sync calendars.',
];
$groupIcons = [
    'Schedule Setup' => 'ti-calendar-plus',
    'Conflict & Rooms' => 'ti-shield-check',
    'Tools & Integration' => 'ti-tool',
];
?>

<section class="scheduling-dashboard">
    <div class="scheduling-dashboard-hero">
        <div>
            <span class="scheduling-dashboard-kicker">CLASS SCHEDULING WORKSPACE</span>
            <h1><i class="ti ti-calendar-event"></i> Class Schedule</h1>
            <p>Manage every scheduling process from one organized workspace.</p>
        </div>
        <div class="scheduling-dashboard-summary">
            <strong><?= count($moduleMeta['pages']) ?></strong>
            <span>Scheduling<br>subsystems</span>
        </div>
    </div>

    <?php foreach (($moduleMeta['groups'] ?? []) as $groupName => $slugs): ?>
        <section class="scheduling-dashboard-group">
            <div class="scheduling-dashboard-group-heading">
                <span class="scheduling-dashboard-group-icon"><i class="ti <?= htmlspecialchars($groupIcons[$groupName] ?? 'ti-layout-grid') ?>"></i></span>
                <div>
                    <h2><?= htmlspecialchars($groupName) ?></h2>
                    <p><?= htmlspecialchars($groupDescriptions[$groupName] ?? '') ?></p>
                </div>
            </div>
            <div class="row g-3">
                <?php foreach ($slugs as $slug): ?>
                    <?php if (!isset($pagesBySlug[$slug])) continue; ?>
                    <div class="col-md-6 col-xl-4">
                        <a class="scheduling-dashboard-card" href="<?= BASE_URL ?>/modules/scheduling/pages/<?= htmlspecialchars($slug) ?>.php">
                            <span class="scheduling-dashboard-card-icon"><?= smsIcon(smsNavPageIcon($slug), ['aria-hidden' => 'true']) ?></span>
                            <span class="scheduling-dashboard-card-copy">
                                <strong><?= htmlspecialchars($pagesBySlug[$slug]) ?></strong>
                                <small>Open subsystem</small>
                            </span>
                            <i class="ti ti-arrow-right scheduling-dashboard-card-arrow"></i>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</section>

<?php require_once __DIR__ . '/../../includes/layout-end.php'; ?>