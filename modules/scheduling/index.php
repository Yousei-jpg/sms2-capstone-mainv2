<?php
/**
 * SMS 2 - Class Schedule - Overview (P07)
 *
 * The home page of the module. Each role sees its own view:
 *   Admin            - dashboard: room use, heatmap, use by room type, next-term
 *                      forecast (AI), insights, setup checklist, deadlines (Dashboards and AI 04)
 *   Super Admin      - the Admin view, read only
 *   Staff            - dashboard: my progress, pace graph, insights, return risk
 *                      and teacher suggestions (AI), my sections (Dashboards and AI 05)
 *   Academic Officer - dashboard in two tabs (?tab=ai): Overview (waiting, conflicts, review
 *                      flow, faculty load, insights) and AI insights (check these first, sections
 *                      needed next term, teacher match coverage) (Dashboards and AI 06, 07)
 *   Registrar        - the Academic Officer Overview tab, read only
 * Faculty members are sent to Faculty Home (P21).
 * ?export=csv downloads the Admin dashboard (Admin and Super Admin).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/includes/scheduling.php';

$pageTitle    = 'Class Schedule Overview';
$activeModule = 'scheduling';
$activePage   = '';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Overview', 'url' => null],
];

$role = schedRole();
$view = match ($role) {
    'staff' => 'staff',
    'academic_officer', 'registrar' => 'officer',
    'sms_admin', 'superadmin' => 'admin',
    'faculty' => 'faculty',
    default => 'none',
};

// A Faculty member's home in this module is Faculty Home.
if ($view === 'faculty') {
    header('Location: ' . BASE_URL . '/modules/scheduling/pages/faculty-home.php', true, 302);
    exit;
}

$pageBannerIcon = 'ti-chart-pie';
$pageBannerDescription = match ($view) {
    'staff' => 'My sections: progress, what needs work, AI checks and insights.',
    'officer' => 'Everything waiting for your decision, in numbers and graphs.',
    'admin' => 'Rooms, time blocks and setup: scorecards, graphs, forecast and insights.',
    default => 'Home page of the scheduling module.',
};

schedPreflight('overview');

// ------------------------------------------------------------------ Admin dashboard data (page and CSV)
$adm = null;
$term = schedCurrentTerm();
if ($view === 'admin' && $term !== null) {
    $adm = ['use' => schedRoomUseNow(), 'map' => schedRoomHeatmap(), 'forecast' => schedRoomForecast(),
            'insights' => schedAdminOverviewInsights(), 'last_year_term' => schedSameTermLastYear($term),
            'sections_now' => schedSectionCounts()['total'], 'demand_version' => schedAiModels()['demand']['version'] ?? 0];
    $counts = schedSectionCounts();
    $stillComing = $counts['approved'] < $counts['total'] ? 'drafts still coming in' : 'all sections approved';
    $ly = $adm['last_year_term'] ? schedRoomUseOfTerm($adm['last_year_term']['id']) : null;
    $lyLabel = $adm['last_year_term'] ? schedTermLabel($adm['last_year_term'], true) : '';
    $adm['note_all'] = ($ly ? $ly['all'] . '% in ' . $lyLabel . ' · ' : '') . $stillComing;
    $adm['note_labs'] = $ly ? ($ly['groups']['Computer labs'] ?? 0) . '% in ' . $lyLabel : $stillComing;
    // Trend: closed 1st and 2nd Semesters (oldest first), then this term so far.
    $trendAll = [];
    $trendLabs = [];
    foreach (array_reverse(schedTerms()) as $t) {
        $u = $t['status'] === 'closed' && $t['semester'] !== 'Summer' ? schedRoomUseOfTerm($t['id']) : null;
        if ($u) {
            $trendAll[] = $u['all'];
            $trendLabs[] = $u['groups']['Computer labs'] ?? 0;
        }
    }
    $trendAll[] = $adm['use']['all']['pct'];
    $trendLabs[] = $adm['use']['groups']['Computer labs']['pct'];
    $adm['spark_all'] = count($trendAll) > 1 ? schedSparkline($trendAll) : null;
    $adm['spark_labs'] = count($trendLabs) > 1 ? schedSparkline($trendLabs) : null;
    $f = schedSectionForecast();
    $adm['forecast_term'] = schedTermLabel($f['term']);
    $lastT = null;
    foreach (schedTerms() as $t) {
        if ($t['id'] === $f['same_term_last_year']) { $lastT = $t; }
    }
    $adm['forecast_last_year_label'] = $lastT ? schedTermLabel($lastT, true) : 'the same term last year';
}

// ------------------------------------------------------------------ Export CSV (Admin dashboard)
// Runs before layout-start.php, which checks sign-in, and schedPreflight() only sets the 403
// code, so sign-in and access are checked here.
if (($_GET['export'] ?? '') === 'csv') {
    requireAuth();
}
if (($_GET['export'] ?? '') === 'csv' && $adm !== null && schedAccess('overview') !== null) {
    $termLabel = schedTermLabel($term);
    $flags = schedSetupFlags();
    $repair = array_filter(schedRooms(), static fn(array $r): bool => $r['status'] === 'under_repair');
    $out = [['Section', 'Item', 'Value', 'Detail']];
    $out[] = ['Scorecards · ' . $termLabel, 'Room use', $adm['use']['all']['pct'] . '%', $adm['note_all']];
    $out[] = ['Scorecards · ' . $termLabel, 'Computer lab use', $adm['use']['groups']['Computer labs']['pct'] . '%', $adm['note_labs']];
    $out[] = ['Scorecards · ' . $termLabel, 'Rooms under maintenance', count($repair), implode(', ', array_column($repair, 'code'))];
    $out[] = ['Scorecards · ' . $termLabel, 'Rows flagged by setup changes', $flags['flagged'], $flags['detail']];
    foreach ($adm['map']['cells'] as $d => $byHour) {
        foreach ($byHour as $h => $codes) {
            $out[] = ['Rooms in use by day and hour', SCHED_DAY_SHORT[$d] . ' ' . schedTimeRange(sprintf('%02d:00', $h), sprintf('%02d:00', $h + 1)),
                (int) round(count($codes) / max(1, $adm['map']['open_rooms']) * 100) . '%', count($codes) . ' of ' . $adm['map']['open_rooms'] . ' rooms' . ($codes ? ': ' . implode(' ', $codes) : '')];
        }
    }
    foreach ($adm['use']['groups'] as $g => $x) {
        $out[] = ['Use by room type', $g . ' (' . $x['rooms'] . ')', $x['pct'] . '%', round($x['booked'], 1) . ' of ' . round($x['open']) . ' hours a week'];
    }
    $out[] = ['Use by room type', 'All rooms together', $adm['use']['all']['pct'] . '%', round($adm['use']['all']['booked'], 1) . ' of ' . round($adm['use']['all']['open']) . ' hours a week'];
    if ($adm['forecast']) {
        $fc = $adm['forecast'];
        $out[] = ['Next term forecast (AI · Demand v' . $adm['demand_version'] . ') · ' . $adm['forecast_term'], 'Sections', $fc['total'], 'range ' . $fc['low'] . '–' . $fc['high'] . ' · ' . $fc['last_year'] . ' in ' . $adm['forecast_last_year_label']];
        foreach (schedSectionForecast()['programs'] as $prog => [$p, $lo, $hi]) {
            $out[] = ['Next term forecast · sections per program', $prog, $p, 'range ' . $lo . '–' . $hi];
        }
        foreach ($fc['groups'] as $g => $x) {
            $out[] = ['Next term forecast · rooms needed', $g . ' (' . $x['rooms'] . ')', $x['pct'] . '%', 'of open hours'];
        }
        $out[] = ['Next term forecast · rooms needed', 'All rooms together', $fc['all'] . '%', 'of open hours'];
    }
    foreach ($adm['insights'] as $i) {
        $out[] = ['Insights (rule-based)', '', '', $i['text']];
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="overview-admin-' . schedToday() . '.csv"');
    header('Cache-Control: no-store');
    $fh = fopen('php://output', 'wb');
    fwrite($fh, "\xEF\xBB\xBF");
    foreach ($out as $r) {
        fputcsv($fh, $r, ',', '"', '');
    }
    fclose($fh);
    exit;
}

require_once __DIR__ . '/../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);

schedRequirePage('overview');

$term = schedCurrentTerm();
if ($term === null) {
    ?>
    <div class="sched-page">
        <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
            <span>No term is open. The Super Admin opens a term in <?= schedPageLink('academic-term-setup', 'Academic Term Setup') ?>.</span>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/layout-end.php';
    return;
}

$termLabel = schedTermLabel($term);
$deadlines = schedTermDeadlines();
$today = schedToday();

/** Days from $today until $ymd (negative when past). */
$daysLeft = static fn(string $ymd): int => (int) floor((strtotime($ymd) - strtotime($today)) / 86400);
?>

<div class="sched-page">
<?php schedViewOnlyNotice('overview'); ?>

<?php if ($view === 'admin'): ?>
    <?php require __DIR__ . '/includes/partials/overview-admin.php'; ?>

<?php elseif ($view === 'staff'): ?>
    <?php require __DIR__ . '/includes/partials/overview-staff.php'; ?>

<?php elseif ($view === 'officer'): ?>
    <?php require __DIR__ . '/includes/partials/overview-officer.php'; ?>

<?php else: ?>
    <div class="alert alert-secondary sched-alert" role="status">There is nothing on this page for your role.</div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/layout-end.php'; ?>
