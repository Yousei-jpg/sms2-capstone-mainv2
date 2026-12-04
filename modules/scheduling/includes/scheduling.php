<?php
/**
 * SMS 2 - Class Schedule - shared helpers for every scheduling page.
 *
 * Page access follows the sitemap's role menu:
 *   full = can use every action on the page, view = read only.
 * Data comes from page-data.php. In the front-end phase it returns sample
 * values; in the back-end phase each function there is replaced by a
 * database query that returns the same array shape.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/authentication.php';
require_once __DIR__ . '/page-data.php';

/** Page slug => role => access ('full' or 'view'). A role not listed has no access. */
const SCHED_PAGE_ACCESS = [
    'overview' => [
        'superadmin' => 'view', 'sms_admin' => 'full', 'staff' => 'full',
        'academic_officer' => 'full', 'registrar' => 'view',
    ],
    'academic-term-setup' => ['superadmin' => 'full', 'sms_admin' => 'view'],
    'time-block-customizer' => ['superadmin' => 'full', 'sms_admin' => 'full', 'academic_officer' => 'view'],
    'room-management' => ['superadmin' => 'full', 'sms_admin' => 'full', 'academic_officer' => 'view'],
];

/** Pages that exist so far; links to any other page are shown as plain text. */
const SCHED_BUILT_PAGES = ['academic-term-setup', 'time-block-customizer', 'room-management'];

function schedRole(): string
{
    return smsNormalizeRoleKey(getCurrentUserRoleKey());
}

function schedRoleLabel(?string $role = null): string
{
    return [
        'superadmin' => 'Super Admin',
        'sms_admin' => 'Admin',
        'staff' => 'Staff',
        'academic_officer' => 'Academic Officer',
        'faculty' => 'Faculty Member',
        'registrar' => 'Registrar',
    ][$role ?? schedRole()] ?? 'User';
}

/** 'full', 'view' or null (no access) for the current user. */
function schedAccess(string $slug): ?string
{
    return SCHED_PAGE_ACCESS[$slug][schedRole()] ?? null;
}

function schedCanEdit(string $slug): bool
{
    return schedAccess($slug) === 'full';
}

/**
 * Sets the 403 status before any output when the role has no access.
 * Call it before layout-start.php; schedRequirePage() then shows the card.
 */
function schedPreflight(string $slug): void
{
    if (schedAccess($slug) === null && !headers_sent()) {
        http_response_code(403);
    }
}

/**
 * Stops the page with an Access Denied card when the role has no access.
 * Call it right after layout-start.php.
 */
function schedRequirePage(string $slug): void
{
    if (schedAccess($slug) !== null) {
        return;
    }
    if (!headers_sent()) {
        http_response_code(403);
    }
    ?>
    <section class="card sms-sec-card sched-denied" role="alert">
        <div class="card-body p-4 text-center">
            <?= smsIcon('lock', ['class' => 'sched-denied__icon', 'aria-hidden' => 'true']) ?>
            <h2 class="h5 mt-3 mb-2">Access denied</h2>
            <p class="text-muted mb-3">Your role (<?= e(schedRoleLabel()) ?>) cannot open this page.</p>
            <a class="btn btn-primary btn-sm" href="<?= e(BASE_URL) ?>/modules/scheduling/index.php">Back to Class Schedule</a>
        </div>
    </section>
    <?php
    require __DIR__ . '/../../../includes/layout-end.php';
    exit;
}

/** URL of a scheduling page, or null when the page is not built yet. */
function schedPageUrl(string $slug): ?string
{
    if (!in_array($slug, SCHED_BUILT_PAGES, true) || schedAccess($slug) === null) {
        return null;
    }
    return BASE_URL . '/modules/scheduling/pages/' . $slug . '.php';
}

/** A link to a scheduling page, or its name as plain text while the page is not built. */
function schedPageLink(string $slug, string $label, string $class = 'sched-link'): string
{
    $url = schedPageUrl($slug);
    if ($url === null) {
        return '<span class="sched-link sched-link--soon" title="This page is not built yet">' . e($label) . '</span>';
    }
    return '<a class="' . e($class) . '" href="' . e($url) . '">' . e($label) . ' ' . smsIcon('arrow-right', ['aria-hidden' => 'true']) . '</a>';
}

/** Status badge. Known statuses get a colour; anything else is grey. */
function schedStatusBadge(string $status): string
{
    $tone = [
        'done' => 'success', 'approved' => 'success', 'available' => 'success', 'active' => 'success',
        'open' => 'info', 'submitted' => 'info',
        'pending' => 'warning', 'returned' => 'warning', 'maintenance' => 'warning', 'under repair' => 'warning',
        'closed' => 'muted', 'draft' => 'muted', 'not started' => 'muted', 'inactive' => 'muted',
        'conflict' => 'danger',
    ][strtolower($status)] ?? 'muted';
    return '<span class="badge-sms badge-sms--' . $tone . '">' . e($status) . '</span>';
}

/** 'Wed, 8 Jul' from 'Y-m-d'. */
function schedShortDate(string $ymd, bool $withYear = false): string
{
    $ts = strtotime($ymd);
    return $ts === false ? $ymd : date($withYear ? 'D, j M Y' : 'D, j M', $ts);
}

/** '7:30 AM' from 'H:i'. */
function schedTime(string $hm): string
{
    $ts = strtotime('2000-01-01 ' . $hm);
    return $ts === false ? $hm : date('g:i A', $ts);
}

/** '7:30 – 9:00 AM' or '11:00 AM – 1:00 PM'. */
function schedTimeRange(string $start, string $end): string
{
    $a = schedTime($start);
    $b = schedTime($end);
    if (substr($a, -2) === substr($b, -2)) {
        $a = substr($a, 0, -3);
    }
    return $a . ' – ' . $b;
}

/** Day numbers (1 = Monday … 7 = Sunday) as 'Mon / Wed / Fri'. */
function schedDays(array $days): string
{
    $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    sort($days);
    return implode(' / ', array_map(static fn(int $d): string => $names[$d] ?? '?', $days));
}

/** Hours between two 'H:i' times, as '1.5 h'. */
function schedHours(string $start, string $end): string
{
    $mins = (strtotime('2000-01-01 ' . $end) - strtotime('2000-01-01 ' . $start)) / 60;
    $h = $mins / 60;
    return rtrim(rtrim(number_format($h, 2), '0'), '.') . ' h';
}

/** The scheduling CSS and JS, printed once per page. */
function schedAssets(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $base = e(BASE_URL) . '/modules/scheduling/assets';
    echo '<link href="' . $base . '/css/scheduling.css?v=1" rel="stylesheet">' . "\n";
    echo '<script src="' . $base . '/js/scheduling.js?v=1" defer></script>' . "\n";
}

/** Read-only notice for 'view' access. */
function schedViewOnlyNotice(string $slug): void
{
    if (schedAccess($slug) !== 'view') {
        return;
    }
    echo '<div class="alert alert-secondary sched-alert d-flex align-items-center gap-2" role="status">'
        . smsIcon('eye', ['aria-hidden' => 'true'])
        . '<span><strong>View only.</strong> Your role can see this page but cannot change it.</span></div>';
}
