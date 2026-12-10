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
require_once __DIR__ . '/charts.php';
require_once __DIR__ . '/actions.php';

/**
 * Page slug => role => access. A role not listed has no access.
 *   full  = every action on the page
 *   draft = Staff: own sections only, and only while Draft or Returned
 *   view  = read only
 */
const SCHED_PAGE_ACCESS = [
    'overview' => [
        'superadmin' => 'view', 'sms_admin' => 'full', 'staff' => 'full',
        'academic_officer' => 'full', 'registrar' => 'view',
    ],
    'academic-term-setup' => ['superadmin' => 'full', 'sms_admin' => 'view'],
    'time-block-customizer' => ['superadmin' => 'full', 'sms_admin' => 'full', 'academic_officer' => 'view'],
    'room-management' => ['superadmin' => 'full', 'sms_admin' => 'full', 'academic_officer' => 'view'],
    'section-assignment-tool' => ['superadmin' => 'view', 'sms_admin' => 'view', 'staff' => 'draft', 'academic_officer' => 'full'],
    'teacher-schedule-mapping' => ['superadmin' => 'view', 'sms_admin' => 'view', 'academic_officer' => 'full'],
    'conflict-checker' => ['superadmin' => 'view', 'sms_admin' => 'view', 'staff' => 'view', 'academic_officer' => 'full'],
    'room-availability-checker' => [
        'superadmin' => 'full', 'sms_admin' => 'full', 'staff' => 'view',
        'academic_officer' => 'full', 'faculty' => 'view',
    ],
    'submitted-drafts' => ['staff' => 'full'],
    'approval-queue' => ['superadmin' => 'view', 'academic_officer' => 'full'],
    'publish-schedule' => ['superadmin' => 'view', 'academic_officer' => 'full'],
    'faculty-home' => ['faculty' => 'full'],
    'my-teaching-schedule' => ['faculty' => 'full'],
    'availability-preferences' => ['faculty' => 'full'],
    'my-absences-coverage' => ['faculty' => 'full'],
    'calendar-integration' => ['faculty' => 'full'],
    'admin-dashboard' => ['superadmin' => 'full'],
    'ai-model-training' => ['superadmin' => 'full', 'academic_officer' => 'view'],
    'schedule-cloning-tool' => ['superadmin' => 'full', 'sms_admin' => 'full', 'academic_officer' => 'view'],
    'special-class-scheduling' => ['superadmin' => 'view', 'sms_admin' => 'view', 'staff' => 'draft', 'academic_officer' => 'full'],
    'exam-timetable-generator' => ['superadmin' => 'view', 'academic_officer' => 'full'],
    'substitute-assignment-tracker' => ['superadmin' => 'view', 'academic_officer' => 'full'],
];

/** Pages that exist so far; links to any other page are shown as plain text. */
const SCHED_BUILT_PAGES = [
    'academic-term-setup', 'time-block-customizer', 'room-management',
    'section-assignment-tool', 'teacher-schedule-mapping', 'conflict-checker', 'room-availability-checker',
    'submitted-drafts', 'approval-queue', 'publish-schedule',
    'faculty-home', 'my-teaching-schedule', 'availability-preferences', 'my-absences-coverage',
    'special-class-scheduling', 'substitute-assignment-tracker', 'schedule-cloning-tool', 'exam-timetable-generator', 'calendar-integration',
    'admin-dashboard', 'ai-model-training',
];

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
 * Pages that work without an open term (setup, rooms, dashboards). Every other
 * page shows the "No open term" card when scheduling_academic_terms has no active
 * term (only possible when the pages read the database).
 */
const SCHED_TERM_FREE_PAGES = ['overview', 'academic-term-setup', 'room-management', 'admin-dashboard', 'ai-model-training'];

/**
 * Stops the page with an Access Denied card when the role has no access, or with
 * a "No open term" card when the page needs a term and none is open.
 * Call it right after layout-start.php.
 */
function schedRequirePage(string $slug): void
{
    if (schedAccess($slug) !== null) {
        schedFlashMessages();
        if (!in_array($slug, SCHED_TERM_FREE_PAGES, true) && schedCurrentTerm() === null) {
            schedNoTermCard();
        }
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

/** Card shown instead of a page that needs an open term; ends the page. */
function schedNoTermCard(): never
{
    $setup = schedPageUrl('academic-term-setup');
    ?>
    <section class="card sms-sec-card sched-denied" role="status">
        <div class="card-body p-4 text-center">
            <?= smsIcon('ti-calendar-off', ['class' => 'sched-denied__icon', 'aria-hidden' => 'true']) ?>
            <h2 class="h5 mt-3 mb-2">No open term yet</h2>
            <?php if ($setup !== null && schedAccess('academic-term-setup') === 'full'): ?>
                <p class="text-muted mb-3">Open the next term in Academic Term Setup first. This page works once a term is open.</p>
                <a class="btn btn-primary btn-sm" href="<?= e($setup) ?>">Open Academic Term Setup</a>
            <?php else: ?>
                <p class="text-muted mb-3">This page works once the Super Admin opens the next term.</p>
                <a class="btn btn-primary btn-sm" href="<?= e(BASE_URL) ?>/modules/scheduling/index.php">Back to Class Schedule</a>
            <?php endif; ?>
        </div>
    </section>
    <?php
    require __DIR__ . '/../../../includes/layout-end.php';
    exit;
}

/** URL of a scheduling page (with optional query values), or null when the page is not built or not allowed. */
function schedPageUrl(string $slug, array $query = []): ?string
{
    if ((!in_array($slug, SCHED_BUILT_PAGES, true) && $slug !== 'overview') || schedAccess($slug) === null) {
        return null;
    }
    $query = array_filter($query, static fn($v): bool => $v !== null && $v !== '');
    $path = $slug === 'overview' ? '/modules/scheduling/index.php' : '/modules/scheduling/pages/' . $slug . '.php';
    return BASE_URL . $path . ($query ? '?' . http_build_query($query) : '');
}

/** A link to a scheduling page, or its name as plain text while the page is not built. */
function schedPageLink(string $slug, string $label, string $class = 'sched-link', array $query = []): string
{
    $url = schedPageUrl($slug, $query);
    if ($url === null) {
        return '<span class="sched-link sched-link--soon" title="This page is not built yet">' . e($label) . '</span>';
    }
    return '<a class="' . e($class) . '" href="' . e($url) . '">' . e($label) . ' ' . smsIcon('arrow-right', ['aria-hidden' => 'true']) . '</a>';
}

/** Status badge. Known statuses get a colour; anything else is grey. */
function schedStatusBadge(string $status): string
{
    $tone = [
        'done' => 'success', 'approved' => 'success', 'covered' => 'success', 'available' => 'success', 'active' => 'success',
        'open' => 'info', 'submitted' => 'info',
        'pending' => 'warning', 'returned' => 'warning', 'maintenance' => 'warning', 'under repair' => 'warning',
        'closed' => 'muted', 'draft' => 'muted', 'not started' => 'muted', 'inactive' => 'muted',
        'conflict' => 'danger', 'over the limit' => 'danger', 'limited' => 'warning', 'full' => 'info',
    ][strtolower($status)] ?? 'muted';
    return '<span class="badge-sms badge-sms--' . $tone . '">' . e($status) . '</span>';
}

/** 'Wed, 8 Jul' from 'Y-m-d'. */
function schedShortDate(string $ymd, bool $withYear = false): string
{
    $ts = strtotime($ymd);
    return $ts === false ? $ymd : date($withYear ? 'D, j M Y' : 'D, j M', $ts);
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
    echo '<link href="' . $base . '/css/scheduling.css?v=29" rel="stylesheet">' . "\n";
    echo '<script src="' . $base . '/js/scheduling.js?v=14" defer></script>' . "\n";
}

/** A page's own script (assets/js/<name>.js), loaded after scheduling.js. */
function schedPageScript(string $name): void
{
    echo '<script src="' . e(BASE_URL) . '/modules/scheduling/assets/js/' . e($name) . '.js?v=14" defer></script>' . "\n";
}

/** Data for a page script, printed as a JSON script tag the page script reads by id. */
function schedJsonData(string $id, array $data): void
{
    echo '<script type="application/json" id="' . e($id) . '">'
        . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)
        . '</script>' . "\n";
}

/** Data for the live conflict check: every booked row plus teachers, blocks and rooms. */
function schedLiveCheckData(): array
{
    $bookings = [];
    foreach (schedScheduleRows() as $r) {
        $bookings[] = ['id' => $r['id'], 'section' => $r['section'], 'subject' => $r['subject'], 'teacher_id' => $r['teacher_id'],
                       'room' => $r['room'], 'block' => $r['block'], 'days' => $r['days'], 'start' => $r['start'], 'end' => $r['end']];
    }
    $teachers = [];
    foreach (schedTeachers() as $t) {
        // Faculty Management duties are added last so they win over the teacher's own hours.
        $teachers[] = ['id' => $t['id'], 'name' => $t['name'], 'load' => $t['load_units'], 'max' => $t['max_units'],
                       'subjects' => $t['subjects'], 'availability' => schedCheckAvailability($t['availability'], schedFacultyDutyRows()[$t['id']] ?? []),
                       'note' => $t['availability_note']];
    }
    $blocks = [];
    foreach (schedTimeBlocks() as $b) {
        $blocks[] = ['label' => $b['label'], 'days' => $b['days'], 'start' => $b['start_time'], 'end' => $b['end_time'],
                     'type' => $b['block_type'], 'active' => (int) $b['is_active'] === 1];
    }
    $rooms = [];
    foreach (schedRooms() as $r) {
        $rooms[] = ['code' => $r['code'], 'type' => $r['room_type'], 'capacity' => $r['capacity'], 'status' => $r['status'],
                    'where' => $r['building'] . ' ' . schedFloor((int) $r['floor'])];
    }
    // checkUrl: with the database the Edit Assignment check also asks the server (live-check.php).
    return ['bookings' => $bookings, 'teachers' => $teachers, 'blocks' => $blocks, 'rooms' => $rooms,
            'freeRoomUrl' => schedPageUrl('room-availability-checker'),
            'checkUrl' => schedUsesDatabase() ? schedModuleUrl('live-check.php') : null];
}

/** Badge for a live-check result: ok, soft, hard or empty (not scheduled). */
function schedCheckBadge(?array $check, bool $short = false): string
{
    if ($check === null) {
        return '<span class="badge-sms badge-sms--muted">Not scheduled</span>';
    }
    return match ($check['status']) {
        'hard' => '<span class="sched-check-badge is-hard">' . smsIcon('ti-circle-x', ['aria-hidden' => 'true']) . ($short ? 'Hard' : 'Hard conflict') . '</span>',
        'soft' => '<span class="sched-check-badge is-soft">' . smsIcon('ti-alert-triangle', ['aria-hidden' => 'true'])
            . ($check['reason'] !== null ? ($short ? 'Soft · reason' : 'Soft · reason given') : ($short ? 'Soft' : 'Soft warning')) . '</span>',
        default => '<span class="sched-check-badge is-ok">' . smsIcon('ti-circle-check', ['aria-hidden' => 'true']) . ($short ? 'OK' : 'No conflict') . '</span>',
    };
}

/**
 * P11 Result column: No Conflict / Warning / Critical (soft / hard) with the reason under it,
 * or Not scheduled. section-assignment.js draws the same after a change.
 */
function schedResultBadge(?array $check): string
{
    if ($check === null) {
        return '<span class="sched-check-badge is-none">Not scheduled</span>';
    }
    [$cls, $icon, $label] = match ($check['status']) {
        'hard' => ['is-hard', 'ti-circle-x', 'Critical'],
        'soft' => ['is-soft', 'ti-alert-triangle', 'Warning'],
        default => ['is-ok', 'ti-circle-check', 'No Conflict'],
    };
    $html = '<span class="sched-check-badge ' . $cls . '">' . smsIcon($icon, ['aria-hidden' => 'true']) . $label . '</span>';
    if ($check['status'] === 'hard' || $check['status'] === 'soft') {
        $html .= '<small class="d-block sched-check-msg is-' . $check['status'] . '">' . e((string) $check['message'])
            . ($check['status'] === 'soft' && ($check['reason'] ?? null) !== null ? ' · reason given' : '') . '</small>';
    }
    return $html;
}

/** A name without its title: 'Engr. Ramon Dela Cruz' => 'Ramon Dela Cruz'. */
function schedPlainName(string $name): string
{
    return (string) preg_replace('/^(?:(?:Prof|Dr|Engr|Mr|Mrs|Ms|Atty)\.?\s+)+/i', '', trim($name));
}

/** Initials for a teacher's avatar: 'Engr. Ramon Dela Cruz' => 'RC'. */
function schedInitials(string $name): string
{
    $plain = schedPlainName($name);
    $words = preg_split('/\s+/', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if ($words === []) {
        return '?';
    }
    return mb_strtoupper(mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr((string) end($words), 0, 1) : ''));
}

/** P11 Type column: Lecture, Lab or PE, from the subject's kind and room type. */
function schedClassType(array $subject): string
{
    if (($subject['kind'] ?? '') === 'PE') {
        return 'PE';
    }
    return stripos((string) ($subject['room_type'] ?? ''), 'lab') !== false ? 'Lab' : 'Lecture';
}

/** 'Today 8:24 AM', or 'Sat, 18 Jul 4:10 PM'. */
function schedWhen(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    return (date('Y-m-d', $ts) === schedToday() ? 'today ' : date('D, j M ', $ts)) . date('g:i A', $ts);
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

/**
 * A dashboard scorecard in its grid column (P01 and the P07 dashboards).
 *   $kind   info | primary | success | warning | danger (danger shows a non-zero value in red)
 *   $spark  optional HTML beside the value (a sparkline); $after optional HTML under the note
 *   $go     optional [url, label] link
 */
function schedDashTile(string $icon, string $kind, string $value, string $label, string $note, ?string $spark = null, ?array $go = null, string $after = '', string $col = 'col-12 col-sm-6 col-xl-3'): string
{
    // Layout of 10 Dec 2026 (the user's reference dashboards): label and icon box on top, the number,
    // a note, then the link in a footer under a line.
    return '<div class="' . e($col) . '"><section class="card sched-card sched-kpi ' . e($kind) . ' h-100">'
        . '<div class="card-body sched-kpi-body">'
        . '<div class="sched-kpi-top"><span class="sched-kpi-label">' . e($label) . '</span>'
        . '<span class="stat-icon">' . smsIcon($icon, ['aria-hidden' => 'true']) . '</span></div>'
        . '<div class="sched-kpi-row">'
        . '<div class="sched-dash-value ' . ($kind === 'danger' && $value !== '0' ? 'text-danger' : '') . '">' . e($value) . '</div>' . ($spark ?? '')
        . '</div><div class="sched-kpi-note">' . e($note) . '</div>' . $after
        . '</div>'
        . ($go ? '<div class="sched-kpi-foot"><a href="' . e($go[0]) . '">' . e($go[1]) . ' ' . smsIcon('ti-arrow-right', ['aria-hidden' => 'true']) . '</a></div>' : '')
        . '</section></div>';
}

/**
 * Prints a Mon–Sat week grid (7:00 AM to at least 6:00 PM).
 *   $classes      schedule rows (need days, start, end, subject, section, room)
 *   $availability teacher availability slots to shade, or [] for none
 *   $caption      fn(array $row): string — second line of each class (plain text)
 *   $tone         fn(array $row): string — CSS modifier(s): ok | soft | hard | published | …
 *   $dayHeads     optional column headings by day number (e.g. 1 => 'Mon 24')
 * Overlapping classes are drawn side by side.
 */
function schedRenderWeekGrid(array $classes, array $availability, string $ariaLabel, callable $caption, callable $tone, array $dayHeads = [], ?int $highlightDay = null): void
{
    $gridStart = 7 * 60;
    $gridEnd = 18 * 60;
    foreach ($classes as $r) {
        $gridEnd = max($gridEnd, (int) ceil(schedMinutes($r['end']) / 60) * 60);
    }
    $span = $gridEnd - $gridStart;
    $pct = static fn(int $m): float => round(($m - $gridStart) / $span * 100, 3);
    ?>
    <div class="sched-week" style="--sched-hours: <?= (int) ($span / 60) ?>" role="img" aria-label="<?= e($ariaLabel) ?>">
        <div class="sched-week-times">
            <?php for ($m = $gridStart; $m < $gridEnd; $m += 60): ?>
                <span style="top: <?= $pct($m) ?>%"><?= e(schedTime(schedHm($m))) ?></span>
            <?php endfor; ?>
        </div>
        <?php for ($d = 1; $d <= 6; $d++):
            $dayClasses = array_values(array_filter($classes, static fn(array $c): bool => in_array($d, $c['days'], true)));
            usort($dayClasses, static fn(array $a, array $b): int => strcmp($a['start'], $b['start']));
            $lanes = [];
            foreach ($dayClasses as $i => $c) {
                $lane = 0;
                while (isset($lanes[$lane]) && schedMinutes($lanes[$lane]) > schedMinutes($c['start'])) { $lane++; }
                $lanes[$lane] = $c['end'];
                $dayClasses[$i]['lane'] = $lane;
            }
            $laneCount = max(1, count($lanes)); ?>
            <div class="sched-week-day">
                <div class="sched-week-head<?= $highlightDay === $d ? ' is-today' : '' ?>"><?= e($dayHeads[$d] ?? SCHED_DAY_SHORT[$d]) ?></div>
                <div class="sched-week-body">
                    <?php foreach ($availability as [$days, $s, $eTime, $kind]):
                        if (!in_array($d, $days, true)) { continue; }
                        $a = max($gridStart, schedMinutes($s));
                        $b = min($gridEnd, schedMinutes($eTime));
                        if ($b <= $a) { continue; } ?>
                        <span class="sched-avail is-<?= e($kind) ?>" style="top: <?= $pct($a) ?>%; height: <?= round($pct($b) - $pct($a), 3) ?>%"></span>
                    <?php endforeach; ?>
                    <?php foreach ($dayClasses as $c):
                        $t = $tone($c);
                        $line = $caption($c); ?>
                        <span class="sched-week-class is-<?= e($t) ?><?= $laneCount > 1 ? ' is-narrow' : '' ?>"<?= isset($c['id']) ? ' data-row-id="' . (int) $c['id'] . '"' : '' ?>
                              style="top: <?= $pct(schedMinutes($c['start'])) ?>%; height: <?= round($pct(schedMinutes($c['end'])) - $pct(schedMinutes($c['start'])), 3) ?>%;
                                     left: calc(<?= round($c['lane'] / $laneCount * 100, 3) ?>% + 2px); width: calc(<?= round(100 / $laneCount, 3) ?>% - 4px)"
                              title="<?= e($c['subject'] . ' · ' . $c['section'] . ' · ' . $c['room'] . ' · ' . schedTimeRange($c['start'], $c['end'])) ?>">
                            <strong><?= e($c['subject']) ?></strong><span><?= e($line) ?></span>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endfor; ?>
    </div>
    <?php
}

/** The banner shown on faculty pages while the term is not published yet. */
function schedTentativeNotice(): void
{
    if (schedIsPublished()) {
        return;
    }
    $due = schedDeadline('publishing');
    $when = $due ? ' (due ' . schedShortDate($due['due_date']) . ')' : '';
    if (!SCHED_FACULTY_SEES_TENTATIVE) {
        echo '<div class="alert alert-secondary sched-alert d-flex gap-2" role="status">' . smsIcon('ti-info-circle', ['aria-hidden' => 'true'])
            . '<span>Your schedule appears here when the Academic Officer publishes it' . e($when) . '.</span></div>';
        return;
    }
    echo '<div class="alert alert-info sched-alert d-flex gap-2" role="status">' . smsIcon('ti-hourglass', ['aria-hidden' => 'true'])
        . '<span><strong>Tentative.</strong> The schedule is not published yet' . e($when)
        . '. These classes come from the draft and can still change; you get a notice when it is published.</span></div>';
}

/** Weekly contact hours of schedule rows. */
function schedContactHours(array $rows): float
{
    $h = 0.0;
    foreach ($rows as $r) {
        $h += count($r['days']) * (schedMinutes($r['end']) - schedMinutes($r['start'])) / 60;
    }
    return $h;
}

/** '18' or '17.5' for hours. */
function schedNum(float $n): string
{
    return rtrim(rtrim(number_format($n, 1), '0'), '.');
}

/** Live-check lines as the list items of a .sched-livecheck box (same markup as the page scripts draw). */
function schedLiveCheckItems(array $lines): string
{
    $icon = ['ok' => 'ti-circle-check', 'soft' => 'ti-alert-triangle', 'hard' => 'ti-circle-x', 'info' => 'ti-info-circle'];
    $out = '';
    foreach ($lines as $l) {
        $out .= '<li class="is-' . e($l['status']) . '">' . smsIcon($icon[$l['status']] ?? 'ti-info-circle', ['aria-hidden' => 'true'])
            . '<span class="sched-lc-label">' . e($l['label']) . '</span><span>' . e($l['text']) . '</span></li>';
    }
    return $out;
}

/** Badge for a special class request status. */
function schedRequestBadge(string $status): string
{
    return match ($status) {
        'draft' => '<span class="badge-sms badge-sms--muted">Draft</span>',
        'submitted' => '<span class="badge-sms badge-sms--info">Submitted</span>',
        'returned' => '<span class="badge-sms badge-sms--warning">Returned</span>',
        'approved' => '<span class="badge-sms badge-sms--success">Approved</span>',
        default => '<span class="badge-sms badge-sms--muted">' . e(ucfirst($status)) . '</span>',
    };
}
