<?php
/**
 * SMS 2 - Class Schedule - Conflict Checker (P15, mockups p33–p34)
 *
 * Every hard conflict and soft warning in the draft schedule of the term.
 *   Academic Officer (full): Run Check Now, Resolve (hard), Accept (soft, reason required).
 *   Super Admin, Admin, Staff (view only): the list; Staff can open their own rows.
 * Optional filters from other pages: ?section=CODE, ?teacher=ID, ?type=CODE, ?room=CODE.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Conflict Checker';
$activeModule = 'scheduling';
$activePage   = 'conflict-checker';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Conflict Checker', 'url' => null],
];
$pageBannerIcon = 'ti-alert-triangle';
$pageBannerDescription = 'All hard conflicts and soft warnings in the draft schedule of the term.';

schedPreflight('conflict-checker');
schedHandlePost('conflict-checker', [
    'run_check' => 'schedActRunCheck',
    'apply_fix' => 'schedActApplyFix',
    'accept_warning' => 'schedActAcceptWarning',
]);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('conflict-checker');

$isOfficer = schedCanEdit('conflict-checker');
$isStaff = schedRole() === 'staff';
$me = schedCurrentStaffName();
$selfUrl = BASE_URL . '/modules/scheduling/pages/conflict-checker.php';
$counts = schedConflictCounts();
$types = schedConflictTypes();
$teachers = schedTeachers();

// Open conflicts: hard first, then newest first.
$open = array_values(array_filter(schedConflicts(), static fn(array $c): bool => $c['status'] === 'open'));
usort($open, static fn(array $a, array $b): int =>
    [$a['severity'] === 'hard' ? 0 : 1, $b['detected_at']] <=> [$b['severity'] === 'hard' ? 0 : 1, $a['detected_at']]);

// Fixed filters passed in the address (shown as removable chips).
$fixed = [];
$q = ['section' => (string) ($_GET['section'] ?? ''), 'teacher' => (string) ($_GET['teacher'] ?? ''),
      'type' => (string) ($_GET['type'] ?? ''), 'room' => (string) ($_GET['room'] ?? '')];
if ($q['section'] !== '') { $fixed['section'] = ['Section', $q['section']]; }
if ($q['teacher'] !== '' && isset($teachers[(int) $q['teacher']])) { $fixed['teacher'] = ['Teacher', $teachers[(int) $q['teacher']]['name']]; }
if ($q['room'] !== '') { $fixed['room'] = ['Room', $q['room']]; }

/** Text and data for one conflict row. */
$describe = static function (array $c) use ($teachers): array {
    $r = $c['row'];
    $o = $c['other'];
    $rowText = static fn(?array $x): string => $x ? $x['section'] . ' ' . $x['subject'] : '';
    $who = match ($c['type']) {
        'room_overlap', 'room_unavailable', 'room_capacity', 'room_nearly_full' =>
            $c['room'] . ($c['type'] === 'room_unavailable' ? ' (maintenance)' : ''),
        'long_section_gap' => $r['section'],
        default => $teachers[$c['teacher_id'] ?? $r['teacher_id']]['name'] ?? '',
    };
    $rows = match ($c['type']) {
        'teacher_overlap', 'room_overlap', 'section_overlap' => $rowText($r) . ' ↔ ' . $rowText($o),
        'long_section_gap' => $c['detail'],
        'load_limit' => $c['detail'] . ' · last added ' . $rowText($r),
        default => $rowText($r),
    };
    $when = match ($c['type']) {
        'load_limit' => '—',
        'long_section_gap' => schedDaysShort($r['days']),
        default => schedDaysShort($r['days']) . ' ' . schedTimeRange($r['start'], $r['end']),
    };
    $sections = array_values(array_unique(array_filter([$r['section'] ?? null, $o['section'] ?? null])));
    $teacherIds = array_values(array_unique(array_filter([$c['teacher_id'], $r['teacher_id'] ?? null, $o['teacher_id'] ?? null])));
    $rooms = array_values(array_unique(array_filter([$c['room'], $r['room'] ?? null, $o['room'] ?? null])));
    return compact('who', 'rows', 'when', 'sections', 'teacherIds', 'rooms');
};

/** One-line summary for the Resolve / Accept modals. */
$summary = static function (array $c) use ($teachers): string {
    $r = $c['row'];
    $when = schedDaysShort($r['days']) . ' ' . schedTimeRange($r['start'], $r['end']);
    return match ($c['type']) {
        'teacher_overlap' => '<b>' . e($teachers[$c['teacher_id']]['name']) . '</b> is booked twice on <b>' . e($when) . '</b>.',
        'room_overlap' => '<b>' . e((string) $c['room']) . '</b> is booked twice on <b>' . e($when) . '</b>.',
        'room_unavailable' => '<b>' . e($r['section'] . ' ' . $r['subject']) . '</b> uses <b>' . e((string) $c['room']) . '</b>, which is under maintenance.',
        'load_limit' => '<b>' . e($teachers[$c['teacher_id']]['name']) . '</b> is over the unit limit (' . e($c['detail']) . ').',
        'long_section_gap' => '<b>' . e($r['section']) . '</b> waits a long time between classes: ' . e($c['detail']) . '.',
        default => '<b>' . e($r['section'] . ' ' . $r['subject']) . '</b>: ' . e($c['detail']) . '.',
    };
};

// Suggested fixes: listed with the sample; worked out by the conflict check with the database.
$fixData = $isOfficer && schedUsesDatabase() ? schedCheckData() : null;
$modalData = [];
foreach ($open as $c) {
    $fixes = $c['fixes'];
    if ($fixData !== null && $c['severity'] === 'hard') {
        $fixes = schedConflictFixes($fixData, $c);
    }
    $card = static fn(?array $x): ?array => $x ? [
        'section' => $x['section'], 'status' => schedSectionStatusLabel($x['section_status']),
        'subject' => $x['subject'] . ' ' . $x['subject_name'],
        'when' => schedDaysShort($x['days']) . ' ' . schedTimeRange($x['start'], $x['end']) . ' · ' . $x['room'],
        'teacher' => $x['teacher'],
    ] : null;
    $modalData[$c['id']] = [
        'title' => $c['type_name'], 'severity' => $c['severity'], 'summary' => $summary($c),
        'cards' => array_values(array_filter([$card($c['row']), $card($c['other'])])),
        'fixes' => array_map(static fn(array $f): array => ['label' => strip_tags($f['label'], '<b>'), 'result' => $f['result'],
                                                             'key' => $f['key'] ?? $f['entry_id'] . '|' . $f['change'] . '|' . $f['to']], $fixes),
        'staffReason' => $c['staff_reason'],
        'openUrl' => schedPageUrl('section-assignment-tool', ['section' => $c['row']['section']]),
        'teacherUrl' => schedPageUrl('teacher-schedule-mapping', ['teacher' => $c['teacher_id'] ?? $c['row']['teacher_id']]),
        'encoders' => $c['encoders'],
    ];
}
if ($isOfficer) {
    schedJsonData('schedConflictData', $modalData);
}
$programs = array_values(array_unique(array_column($open, 'program')));
sort($programs);
$typesPresent = array_values(array_unique(array_column($open, 'type')));
$lastCheck = schedLastConflictCheck();
$last = $lastCheck === '' ? false : strtotime($lastCheck);
$lastValue = $last === false ? '—' : date('g:i A', $last);
$lastNote = match (true) {
    $last === false => 'not run yet · also runs on every save',
    date('Y-m-d', $last) === schedToday() => 'today · also runs on every save',
    default => date('D, j M', $last) . ' · also runs on every save',
};
?>

<div class="sched-page">
<?php schedViewOnlyNotice('conflict-checker'); ?>

<div class="row g-3">
    <?php foreach ([
        ['danger', 'ti-circle-x', (string) $counts['hard'], 'Hard conflicts', 'must be fixed before publish'],
        ['warning', 'ti-alert-triangle', (string) $counts['soft'], 'Soft warnings', 'accept with a reason'],
        ['success', 'ti-circle-check', (string) $counts['accepted'], 'Accepted warnings', 'reason on file'],
        ['info', 'ti-refresh', $lastValue, 'Last check', $lastNote],
    ] as [$tone, $icon, $value, $label, $note]): ?>
        <div class="col-12 col-sm-6 col-xl-3">
            <section class="card stat-card sched-kpi <?= $tone ?> h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></div>
                    <div>
                        <h4 class="mb-0 fw-bold"><?= e($value) ?></h4>
                        <h6 class="text-muted mb-0 small"><?= e($label) ?></h6>
                        <p class="sched-kpi-note"><?= e($note) ?></p>
                    </div>
                </div>
            </section>
        </div>
    <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap align-items-center gap-2" data-sched-list-filters="#schedConflicts">
    <div class="sched-chips" role="group" aria-label="Severity">
        <button type="button" class="sched-chip" data-filter-chip="severity" data-value="" aria-pressed="true">All<span class="sched-chip-count"><?= count($open) ?></span></button>
        <button type="button" class="sched-chip" data-filter-chip="severity" data-value="hard" aria-pressed="false">Hard<span class="sched-chip-count"><?= (int) $counts['hard'] ?></span></button>
        <button type="button" class="sched-chip" data-filter-chip="severity" data-value="soft" aria-pressed="false">Soft<span class="sched-chip-count"><?= (int) $counts['soft'] ?></span></button>
    </div>
    <select class="form-select form-select-sm w-auto" data-filter-key="program" aria-label="Program">
        <option value="">All programs</option>
        <?php foreach ($programs as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
    </select>
    <select class="form-select form-select-sm w-auto" data-filter-key="type" aria-label="Conflict type">
        <option value="">All types</option>
        <?php foreach ($typesPresent as $t): ?><option value="<?= e($t) ?>" <?= $q['type'] === $t ? 'selected' : '' ?>><?= e($types[$t][0]) ?></option><?php endforeach; ?>
    </select>
    <?php foreach ($fixed as $key => [$label, $value]):
        $rest = $q; unset($rest[$key]); $rest = array_filter($rest, static fn($v): bool => $v !== '');
        $filterValue = $key === 'teacher' ? (string) (int) $q['teacher'] : $value; ?>
        <span class="sched-chip is-on" data-filter-fixed="<?= e($key) ?>" data-value="<?= e($filterValue) ?>" data-for="#schedConflicts">
            <?= e($label) ?>: <?= e($value) ?>
            <a href="<?= e($selfUrl . ($rest ? '?' . http_build_query($rest) : '')) ?>" class="ms-1 text-reset" aria-label="Remove the <?= e(strtolower($label)) ?> filter"><?= smsIcon('ti-x', ['aria-hidden' => 'true']) ?></a>
        </span>
    <?php endforeach; ?>
    <?php if ($isOfficer): ?>
        <?php if (schedUsesDatabase()): ?>
            <form method="post" class="ms-auto" data-sched-post>
                <?= csrfField() ?><?= schedActionField('run_check') ?>
                <button type="submit" class="btn btn-primary btn-sm"><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Run Check Now</button>
            </form>
        <?php else: ?>
        <button type="button" class="btn btn-primary btn-sm ms-auto" data-sched-action="Preview only: the full check is not run yet. It re-checks every draft row of the term.">
            <?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Run Check Now
        </button>
        <?php endif; ?>
    <?php endif; ?>
</div>

<section class="card sched-card" aria-labelledby="sched-conf-h">
    <div class="card-body">
        <h2 id="sched-conf-h" class="visually-hidden">Conflict list</h2>
        <div class="table-responsive">
            <table class="table sched-table submodule-table" id="schedConflicts">
                <thead><tr>
                    <th scope="col"><span class="visually-hidden">Severity</span></th><th scope="col">Type</th><th scope="col">Teacher / room</th>
                    <th scope="col">Rows</th><th scope="col">When</th><th scope="col">Encoder</th><th scope="col"><span class="visually-hidden">Action</span></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($open as $c): $d = $describe($c); ?>
                        <tr data-row-filter data-severity="<?= e($c['severity']) ?>" data-program="<?= e($c['program']) ?>" data-type="<?= e($c['type']) ?>"
                            data-section="<?= e(implode(' ', $d['sections'])) ?>" data-teacher="<?= e(implode(' ', $d['teacherIds'])) ?>" data-room="<?= e(implode(' ', $d['rooms'])) ?>"
                            data-csv="<?= e((string) json_encode([ucfirst($c['severity']), $c['type_name'], $d['who'], $d['rows'], $d['when'], implode(' / ', $c['encoders'])])) ?>"
                            class="<?= $c['severity'] === 'hard' ? 'sched-row-hard-soft' : '' ?>">
                            <td><span class="sched-sev is-<?= e($c['severity']) ?>"><?= $c['severity'] === 'hard' ? 'Hard' : 'Soft' ?></span></td>
                            <td class="sched-code"><?= e($c['type_name']) ?></td>
                            <td><?= e($d['who']) ?></td>
                            <td><?= e($d['rows']) ?>
                                <?php if ($c['staff_reason']): ?><small class="d-block text-muted">Staff reason: “<?= e($c['staff_reason']) ?>”</small><?php endif; ?></td>
                            <td class="text-nowrap"><?= e($d['when']) ?></td>
                            <td><?= e(implode(' / ', $c['encoders']) ?: '—') ?></td>
                            <td class="text-end">
                                <?php if ($isOfficer): ?>
                                    <button type="button" class="btn btn-light btn-sm" data-conflict-open="<?= (int) $c['id'] ?>">
                                        <?= $c['severity'] === 'hard' ? 'Resolve' : 'Accept' ?>
                                    </button>
                                <?php elseif (!$isStaff || in_array($me, $c['encoders'], true)):
                                    $openUrl = schedPageUrl('section-assignment-tool', ['section' => $c['row']['section']]); ?>
                                    <?php if ($openUrl): ?><a class="btn btn-light btn-sm" href="<?= e($openUrl) ?>">Open</a><?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="sched-empty" hidden><td colspan="7" class="text-center text-muted py-4">
                        <?= smsIcon('ti-circle-check', ['aria-hidden' => 'true', 'class' => 'text-success']) ?> No conflicts match the filters.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="sched-table-foot">
            <span><span data-sched-count="#schedConflicts" data-total="<?= count($open) ?>">Showing <?= count($open) ?> of <?= count($open) ?></span> · hard first, newest first</span>
            <button type="button" class="btn btn-link btn-sm p-0 sched-link" data-export-csv="#schedConflicts" data-filename="conflicts-<?= e(schedToday()) ?>.csv" data-columns="Severity|Type|Teacher / room|Rows|When|Encoder">
                <?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export CSV
            </button>
        </div>
    </div>
</section>
</div>

<?php if ($isOfficer): ?>
<div class="modal fade" id="schedResolveModal" tabindex="-1" aria-labelledby="schedResolveTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" novalidate data-no-loader data-resolve-form<?= schedUsesDatabase() ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedResolveTitle"><?= smsIcon('ti-tools', ['aria-hidden' => 'true', 'class' => 'text-danger']) ?> Resolve Conflict · <span data-m-title></span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('apply_fix') ?><input type="hidden" name="conflict_id" value="">
                <p data-m-summary></p>
                <div class="sched-pair mb-3" data-m-cards></div>
                <h3 class="h6">Suggested fixes (live-checked)</h3>
                <div class="d-flex flex-column gap-2 mb-3" data-m-fixes></div>
                <div class="d-flex flex-wrap gap-2" data-m-links></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-m-apply disabled><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Apply fix</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="schedAcceptModal" tabindex="-1" aria-labelledby="schedAcceptTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader data-accept-form<?= schedUsesDatabase() ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedAcceptTitle"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true', 'class' => 'text-warning']) ?> Accept soft warning · <span data-a-title></span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('accept_warning') ?><input type="hidden" name="conflict_id" value="">
                <p data-a-summary></p>
                <p class="small text-muted" data-a-staff hidden></p>
                <label class="form-label" for="aReason">Why is it acceptable? <span class="text-danger">*</span></label>
                <textarea class="form-control" id="aReason" name="reason" rows="3" maxlength="500" required></textarea>
                <div class="form-text">Saved with the warning; it stays visible in the audit log.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning"><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Accept warning</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php schedPageScript('conflict-checker'); ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
