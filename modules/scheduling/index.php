<?php
/**
 * SMS 2 - Class Schedule - Home
 *
 * The module is being rebuilt (December 2026). Pages are added to
 * $MODULES['scheduling'] in config/config.php as each one is finished.
 * The previous version is on the archive/scheduling-v1 branch.
 */
$pageTitle    = 'Class Schedule';
$activeModule = 'scheduling';
$activePage   = '';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => null],
];

require_once __DIR__ . '/../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../includes/layout-start.php';

renderBreadcrumbs($breadcrumbs);
?>

<section class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <h1 class="h4 mb-2"><i class="ti ti-calendar-event" aria-hidden="true"></i> Class Schedule</h1>
        <p class="mb-0">This module is being rebuilt. New pages appear here as each one is finished.</p>
    </div>
</section>

<?php require_once __DIR__ . '/../../includes/layout-end.php'; ?>
