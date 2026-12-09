<?php
/**
 * SMS 2 - Class Schedule - Conflict Checker (P15, mockups p33–p34 + the two new mockups of 10 Dec 2026)
 *
 * List: four cards (teacher, room, section, capacity), Run Full Check, the open conflicts
 * with a sentence each (Findings), filters Type / Severity / Program.
 * One conflict (?conflict=ID): the clashing classes, the suggested fixes as a table, Apply fix
 * (hard) or Accept with a reason (soft).
 *   Academic Officer (full): Run Full Check, Apply fix, Accept warning.
 *   Super Admin, Admin, Staff (view only): the list and each conflict; Staff open their own rows in P11.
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

$selfUrl = BASE_URL . '/modules/scheduling/pages/conflict-checker.php';

// One conflict: it must still be listed (open, or accepted). A fixed conflict is gone: back to the list.
$conflict = null;
if (isset($_GET['conflict']) && schedAccess('conflict-checker') !== null && schedCurrentTerm() !== null) {
    foreach (schedConflicts() as $c) {
        if ($c['id'] === (int) $_GET['conflict'] && in_array($c['status'], ['open', 'accepted'], true) && $c['row']) {
            $conflict = $c;
        }
    }
    if ($conflict === null) {
        if (empty($_SESSION['sched_flash'])) {
            schedFlash('info', 'That conflict is no longer open: it was fixed, or the last check cleared it.');
        }
        schedRedirect($selfUrl);
    }
    $breadcrumbs = [
        ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
        ['label' => 'Conflict Checker', 'url' => $selfUrl],
        ['label' => 'Conflict #' . $conflict['id'], 'url' => null],
    ];
}

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('conflict-checker');

$isOfficer = schedCanEdit('conflict-checker');
$isStaff = schedRole() === 'staff';
$me = schedCurrentStaffName();
$types = schedConflictTypes();
$teachers = schedTeachers();
$term = schedCurrentTerm();

$when = static fn(array $r): string => schedDaysShort($r['days']) . ' ' . schedTimeRange($r['start'], $r['end']);
$cls = static fn(?array $r): string => $r ? '<b>' . e($r['section']) . '</b> (' . e($r['subject']) . ')' : '';
$teacherOf = static fn(array $c): string => $teachers[$c['teacher_id'] ?? $c['row']['teacher_id']]['name'] ?? $c['row']['teacher'];

/** The Findings sentence of one conflict (HTML: escaped values, <b> only). */
$finding = static function (array $c) use ($when, $cls, $teacherOf): string {
    $r = $c['row'];
    $o = $c['other'];
    $at = e($when($r));
    return match ($c['type']) {
        'teacher_overlap' => '<b>' . e($teacherOf($c)) . '</b> is assigned to ' . $cls($r) . ' and ' . $cls($o) . ' on ' . $at . '.',
        'room_overlap' => '<b>' . e((string) $c['room']) . '</b> is booked for ' . $cls($r) . ' and ' . $cls($o) . ' on ' . $at . '.',
        'section_overlap' => '<b>' . e($r['section']) . '</b> has ' . e($r['subject']) . ' and ' . e($o['subject'] ?? '') . ' at the same time on ' . $at . '.',
        'room_unavailable' => $cls($r) . ' uses <b>' . e((string) $c['room']) . '</b> on ' . $at . ': ' . e(lcfirst(str_replace((string) $c['room'] . ' is', 'it is', $c['detail']))) . '.',
        'load_limit' => '<b>' . e($teacherOf($c)) . '</b> is over the unit limit (' . e(preg_replace('/^.* has /', '', $c['detail'])) . ') after ' . $cls($r) . ' was added.',
        'outside_preferred_hours' => '<b>' . e($teacherOf($c)) . '</b> teaches ' . $cls($r) . ' on ' . $at . ', a time marked “prefer not”.',
        'long_section_gap' => '<b>' . e($r['section']) . '</b> has ' . e($c['detail']) . '.',
        default => $cls($r) . ' on ' . $at . ': ' . e($c['detail']) . '.',
    };
};

/** What to do about each type (the grey line under the finding). */
$hints = [
    'teacher_overlap' => 'Reassign one class to a different teacher or move it to another time block.',
    'room_overlap' => 'Move one class to a free room or to another time block.',
    'section_overlap' => 'Move one of the two classes to another time block.',
    'room_capacity' => 'Move the class to a bigger room.',
    'room_type_mismatch' => 'Move the class to a room of the type the subject needs.',
    'room_unavailable' => 'Move the class to a free room of the same type.',
    'faculty_unavailable' => 'Move the class to a time the teacher is available, or change the teacher.',
    'load_limit' => 'Give one of the teacher’s classes to a qualified teacher with units left.',
    'missing_qualification' => 'Assign a teacher qualified for the subject.',
    'missing_meetings' => 'Add the missing meetings in the Section Assignment Tool.',
    'outside_preferred_hours' => 'Move the class to a time the teacher prefers, or accept the warning with a reason.',
    'long_section_gap' => 'Move a class closer to the others, or accept the warning with a reason.',
    'room_nearly_full' => 'Use a bigger room, or accept the warning with a reason.',
];
$sevLabel = static fn(string $s): string => $s === 'hard' ? 'High' : 'Medium';
$catPill = static fn(string $type): string => '<span class="sched-cat is-' . e(schedConflictCategory($type)) . '">'
    . e(SCHED_CONFLICT_CATEGORIES[schedConflictCategory($type)][0]) . '</span>';
$p11 = static function (array $c, ?array $r) use ($isStaff, $me): ?string {
    if ($r === null || ($isStaff && !in_array($me, $c['encoders'], true))) {
        return null;
    }
    return schedPageUrl('section-assignment-tool', ['section' => $r['section']]);
};
?>

<div class="sched-page">
<?php schedViewOnlyNotice('conflict-checker'); ?>

<?php if ($conflict === null):
    // ---------------------------------------------------------------- the list
    $counts = schedConflictCounts();
    $open = array_values(array_filter(schedConflicts(), static fn(array $c): bool => $c['status'] === 'open'));
    usort($open, static fn(array $a, array $b): int =>
        [$a['severity'] === 'hard' ? 0 : 1, $b['detected_at']] <=> [$b['severity'] === 'hard' ? 0 : 1, $a['detected_at']]);
    $byCat = array_fill_keys(array_keys(SCHED_CONFLICT_CATEGORIES), 0);
    foreach ($open as $c) { $byCat[schedConflictCategory($c['type'])]++; }

    // Fixed filters passed in the address (shown as removable chips).
    $fixed = [];
    $q = ['section' => (string) ($_GET['section'] ?? ''), 'teacher' => (string) ($_GET['teacher'] ?? ''),
          'type' => (string) ($_GET['type'] ?? ''), 'room' => (string) ($_GET['room'] ?? '')];
    if ($q['section'] !== '') { $fixed['section'] = ['Section', $q['section'], $q['section']]; }
    if ($q['teacher'] !== '' && isset($teachers[(int) $q['teacher']])) { $fixed['teacher'] = ['Teacher', $teachers[(int) $q['teacher']]['name'], (string) (int) $q['teacher']]; }
    if ($q['type'] !== '' && isset($types[$q['type']])) { $fixed['type'] = ['Conflict', $types[$q['type']][0], $q['type']]; }
    if ($q['room'] !== '') { $fixed['room'] = ['Room', $q['room'], $q['room']]; }

    $programs = array_values(array_unique(array_column($open, 'program')));
    sort($programs);
    $lastCheck = schedLastConflictCheck();
    $last = $lastCheck === '' ? false : strtotime($lastCheck);
    $lastText = match (true) {
        $last === false => 'Not run yet',
        date('Y-m-d', $last) === schedToday() => 'Last check ' . date('g:i A', $last) . ' today',
        default => 'Last check ' . date('D, j M · g:i A', $last),
    };
    ?>
    <div class="row g-3">
        <?php foreach ([
            ['teacher', 'ti-user-exclamation'], ['room', 'ti-door'], ['section', 'ti-users-group'], ['capacity', 'ti-armchair'],
        ] as [$cat, $icon]): ?>
            <div class="col-6 col-lg-3"><div class="sched-mini-stat is-cat-<?= $cat ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?>
                <strong><?= (int) $byCat[$cat] ?></strong><span><?= e(SCHED_CONFLICT_CATEGORIES[$cat][1]) ?></span></div></div>
        <?php endforeach; ?>
    </div>

    <section class="card sched-card" aria-labelledby="sched-conf-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-conf-h"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?> Conflicts in the Draft
                    <span class="sched-sub fw-normal"><?= $term ? e(schedTermLabel($term, true)) : '' ?></span></h2>
                <?php if ($isOfficer): ?>
                    <?php if (schedUsesDatabase()): ?>
                        <form method="post" data-sched-post>
                            <?= csrfField() ?><?= schedActionField('run_check') ?>
                            <button type="submit" class="btn btn-primary btn-sm"><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Run Full Check</button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary btn-sm" data-sched-action="Preview only: the full check is not run yet. It re-checks every draft row of the term.">
                            <?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Run Full Check
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <p class="sched-conf-summary">
                <span><b class="text-danger"><?= (int) $counts['hard'] ?></b> high: must be fixed before publishing</span>
                <span><b class="text-warning"><?= (int) $counts['soft'] ?></b> medium: fix or accept with a reason</span>
                <span><b class="text-success"><?= (int) $counts['accepted'] ?></b> accepted with a reason</span>
                <span><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> <?= e($lastText) ?> · the check also runs on every save</span>
            </p>

            <div class="sched-list-tools" data-sched-list-filters="#schedConflicts">
                <div class="row g-2 mb-2 align-items-end">
                    <div class="col-6 col-md-4 col-xl-3">
                        <label class="form-label small mb-1" for="fCat">Type</label>
                        <select class="form-select form-select-sm" id="fCat" data-filter-key="category">
                            <option value="">All Types</option>
                            <?php foreach (SCHED_CONFLICT_CATEGORIES as $k => [$label]): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl-3">
                        <label class="form-label small mb-1" for="fSev">Severity</label>
                        <select class="form-select form-select-sm" id="fSev" data-filter-key="severity">
                            <option value="">All Severities</option><option value="hard">High (hard conflict)</option><option value="soft">Medium (soft warning)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-xl-3">
                        <label class="form-label small mb-1" for="fProg">Program</label>
                        <select class="form-select form-select-sm" id="fProg" data-filter-key="program">
                            <option value="">All Programs</option>
                            <?php foreach ($programs as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if ($fixed): ?>
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <?php foreach ($fixed as $key => [$label, $value, $filterValue]):
                            $rest = $q; unset($rest[$key]); $rest = array_filter($rest, static fn($v): bool => $v !== ''); ?>
                            <span class="sched-chip is-on" data-filter-fixed="<?= e($key) ?>" data-value="<?= e($filterValue) ?>" data-for="#schedConflicts">
                                <?= e($label) ?>: <?= e($value) ?>
                                <a href="<?= e($selfUrl . ($rest ? '?' . http_build_query($rest) : '')) ?>" class="ms-1 text-reset" aria-label="Remove the <?= e(strtolower($label)) ?> filter"><?= smsIcon('ti-x', ['aria-hidden' => 'true']) ?></a>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedConflicts">
                    <thead><tr>
                        <th scope="col">Type</th><th scope="col">Findings</th><th scope="col">Date &amp; Time</th><th scope="col">Affected</th>
                        <th scope="col">Encoder</th><th scope="col">Severity</th><th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($open as $c):
                            $r = $c['row']; $o = $c['other'];
                            if ($r === null) { continue; }
                            $sections = array_values(array_unique(array_filter([$r['section'], $o['section'] ?? null])));
                            $teacherIds = array_values(array_unique(array_filter([$c['teacher_id'], $r['teacher_id'], $o['teacher_id'] ?? null])));
                            $rooms = array_values(array_unique(array_filter([$c['room'], $r['room'], $o['room'] ?? null])));
                            $found = $finding($c);
                            $hint = $hints[$c['type']] ?? '';
                            $ts = strtotime($c['detected_at']);
                            $cat = schedConflictCategory($c['type']); ?>
                            <tr data-row-filter data-severity="<?= e($c['severity']) ?>" data-program="<?= e($c['program']) ?>" data-type="<?= e($c['type']) ?>" data-category="<?= $cat ?>"
                                data-section="<?= e(implode(' ', $sections)) ?>" data-teacher="<?= e(implode(' ', $teacherIds)) ?>" data-room="<?= e(implode(' ', $rooms)) ?>"
                                data-csv="<?= e((string) json_encode([SCHED_CONFLICT_CATEGORIES[$cat][0], $c['type_name'], html_entity_decode(strip_tags($found), ENT_QUOTES), $hint,
                                    date('Y-m-d H:i', $ts), implode(' / ', $sections), implode(' / ', $c['encoders']), $sevLabel($c['severity'])])) ?>">
                                <td><?= $catPill($c['type']) ?><small class="d-block text-muted mt-1"><?= e($c['type_name']) ?></small></td>
                                <td class="sched-finding"><span><?= $found ?></span>
                                    <?php if ($hint !== ''): ?><small class="d-block text-muted"><?= e($hint) ?></small><?php endif; ?>
                                    <?php if ($c['staff_reason']): ?><small class="d-block text-muted fst-italic">Staff reason: “<?= e($c['staff_reason']) ?>”</small><?php endif; ?></td>
                                <td class="text-nowrap"><?= e(date('j M Y', $ts)) ?><small class="d-block text-muted"><?= e(date('g:i A', $ts)) ?></small></td>
                                <td><?php foreach ($sections as $s): ?><span class="sched-code d-block"><?= e($s) ?></span><?php endforeach; ?></td>
                                <td><?= e(implode(' / ', $c['encoders']) ?: '—') ?></td>
                                <td><span class="sched-sev is-<?= e($c['severity']) ?>"><?= $sevLabel($c['severity']) ?></span></td>
                                <td class="text-end"><a class="btn btn-sm <?= $isOfficer ? 'btn-primary' : 'btn-light border' ?>" href="<?= e($selfUrl . '?conflict=' . (int) $c['id']) ?>"
                                    aria-label="<?= $isOfficer ? 'Resolve' : 'View' ?> conflict #<?= (int) $c['id'] ?>"><?= $isOfficer ? 'Resolve' : 'View' ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($open): ?>
                            <tr class="sched-empty" hidden><td colspan="7" class="text-center text-muted py-4">
                                <?= smsIcon('ti-circle-check', ['aria-hidden' => 'true', 'class' => 'text-success']) ?> No conflicts match the filters.</td></tr>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">
                                <?= smsIcon('ti-circle-check', ['aria-hidden' => 'true', 'class' => 'text-success']) ?> No open conflicts: the draft passes the check.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot">
                <span><span data-sched-count="#schedConflicts" data-total="<?= count($open) ?>">Showing <?= count($open) ?> of <?= count($open) ?></span> · high first, newest first</span>
                <button type="button" class="btn btn-link btn-sm p-0 sched-link" data-export-csv="#schedConflicts" data-filename="conflicts-<?= e(schedToday()) ?>.csv"
                        data-columns="Type|Conflict|Findings|What to do|Date and time|Affected|Encoder|Severity">
                    <?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export CSV
                </button>
            </div>
        </div>
    </section>

<?php else:
    // ---------------------------------------------------------------- one conflict
    $c = $conflict;
    $r = $c['row'];
    $o = $c['other'];
    $hard = $c['severity'] === 'hard';
    $overlap = in_array($c['type'], ['teacher_overlap', 'room_overlap', 'section_overlap'], true);
    $summary = match ($c['type']) {
        'teacher_overlap' => '<b>' . e($teacherOf($c)) . '</b> is booked twice on <b>' . e($when($r)) . '</b>.',
        'room_overlap' => '<b>' . e((string) $c['room']) . '</b> is booked twice on <b>' . e($when($r)) . '</b>.',
        'section_overlap' => '<b>' . e($r['section']) . '</b> has two classes on <b>' . e($when($r)) . '</b>.',
        default => $finding($c),
    };
    // Suggested fixes: listed with the sample; worked out by the conflict check with the database.
    $fixes = $c['fixes'];
    if ($hard && $c['status'] === 'open' && schedUsesDatabase()) {
        $fixes = schedConflictFixes(schedCheckData(), $c);
    }
    $byId = [$r['id'] => $r] + ($o ? [$o['id'] => $o] : []);
    $teacherId = $c['teacher_id'] ?? $r['teacher_id'];
    $links = [];
    if ($u = $p11($c, $r)) {
        $links[] = ['ti-external-link', 'Open in Section Assignment Tool', $u];
    }
    if (schedConflictCategory($c['type']) === 'teacher' && ($u = schedPageUrl('teacher-schedule-mapping', ['teacher' => $teacherId]))) {
        $links[] = ['ti-user-cog', 'Change Teacher', $u];
    }
    if (in_array(schedConflictCategory($c['type']), ['room', 'capacity'], true) && ($room = schedRoomByCode($r['room']))
        && ($u = schedPageUrl('room-availability-checker', ['day' => $r['days'][0], 'from' => $r['start'], 'to' => $r['end'],
                                                             'type' => $room['room_type'], 'seats' => $room['capacity']]))) {
        $links[] = ['ti-door', 'Find a Free Room', $u];
    }
    $card = static function (array $x) use ($c): string {
        $tone = ['Draft' => 'muted', 'Submitted' => 'info', 'Returned' => 'warning', 'Approved' => 'success'];
        $st = schedSectionStatusLabel($x['section_status']);
        return '<div class="sched-pair-card"><div class="d-flex align-items-center gap-2 mb-1"><strong class="sched-code">' . e($x['section']) . '</strong>'
            . '<span class="badge-sms badge-sms--' . ($tone[$st] ?? 'muted') . '">' . e($st) . '</span></div>'
            . '<div class="fw-semibold">' . e($x['subject'] . ' · ' . $x['subject_name']) . '</div>'
            . '<ul class="sched-pair-facts">'
            . '<li>' . smsIcon('ti-clock', ['aria-hidden' => 'true']) . ' ' . e(schedDaysShort($x['days']) . ' ' . schedTimeRange($x['start'], $x['end'])) . '</li>'
            . '<li' . ($c['room'] === $x['room'] ? ' class="is-hit"' : '') . '>' . smsIcon('ti-door', ['aria-hidden' => 'true']) . ' ' . e($x['room']) . '</li>'
            . '<li' . ($c['teacher_id'] !== null && $c['teacher_id'] === $x['teacher_id'] ? ' class="is-hit"' : '') . '>' . smsIcon('ti-user', ['aria-hidden' => 'true']) . ' ' . e($x['teacher']) . '</li>'
            . '</ul><small class="text-muted">Encoder: ' . e($x['encoder'] ?? '—') . '</small></div>';
    };
    ?>
    <div>
        <a class="btn btn-light border btn-sm" href="<?= e($selfUrl) ?>"><?= smsIcon('ti-arrow-left', ['aria-hidden' => 'true']) ?> Back to Checker</a>
    </div>

    <section class="card sched-card" aria-labelledby="sched-clash-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-clash-h"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true', 'class' => $hard ? 'text-danger' : 'text-warning']) ?>
                    <?= $overlap ? 'Clashing Classes' : e($c['type_name']) ?>
                    <span class="sched-sub fw-normal">Conflict #<?= (int) $c['id'] ?> · found <?= e(date('j M Y, g:i A', strtotime($c['detected_at']))) ?></span></h2>
                <div class="d-flex align-items-center gap-2"><?= $catPill($c['type']) ?>
                    <?php if ($overlap): ?><span class="small text-muted"><?= e($c['type_name']) ?></span><?php endif; ?>
                    <span class="sched-sev is-<?= e($c['severity']) ?>"><?= $sevLabel($c['severity']) ?></span></div>
            </div>
            <p class="mb-3"><?= $summary ?></p>
            <div class="sched-pair">
                <?= $card($r) ?>
                <?php if ($o): ?>
                    <span class="sched-pair-arrow" role="img" aria-label="clashes with"><?= smsIcon('ti-arrows-exchange', ['aria-hidden' => 'true']) ?></span>
                    <?= $card($o) ?>
                <?php endif; ?>
            </div>
            <?php if (!$overlap): ?><p class="small text-muted mt-3 mb-0"><?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?> <?= e($c['detail']) ?>.</p><?php endif; ?>
            <?php if ($c['staff_reason']): ?>
                <p class="sched-staff-reason mt-3 mb-0"><?= smsIcon('ti-message', ['aria-hidden' => 'true']) ?> Staff reason: “<?= e($c['staff_reason']) ?>”</p>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($hard): ?>
        <?php $canFix = $isOfficer && $c['status'] === 'open';
        $who = implode(' and ', $c['encoders']) ?: 'the encoder'; ?>
        <form class="card sched-card" method="post" novalidate data-no-loader data-fix-form aria-labelledby="sched-fix-h"
              <?= $canFix ? schedFormMode('Preview only: the fix is not applied yet. When it is saved, ' . $who . ' will be notified that the row was changed.') : '' ?>>
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-fix-h"><?= smsIcon('ti-tools', ['aria-hidden' => 'true']) ?> Suggested Fixes
                        <span class="sched-sub fw-normal">each one checked against the whole draft</span></h2>
                </div>
                <?php if ($canFix): ?><?= csrfField() ?><?= schedActionField('apply_fix') ?><input type="hidden" name="conflict_id" value="<?= (int) $c['id'] ?>"><?php endif; ?>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table" id="schedFixes">
                        <thead><tr><th scope="col">Option</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($fixes as $i => $f):
                                $key = $f['key'] ?? $f['entry_id'] . '|' . $f['change'] . '|' . $f['to'];
                                $target = $byId[$f['entry_id']] ?? $r;
                                $label = '<span class="sched-code">' . e($target['section'] . ' ' . $target['subject']) . '</span> → ' . strip_tags($f['label'], '<b>'); ?>
                                <tr>
                                    <td><?php if ($canFix): ?>
                                        <label class="sched-fix-option"><input class="form-check-input" type="radio" name="fix" value="<?= e($key) ?>" required>
                                            <span><?= $label ?></span></label>
                                    <?php else: ?><?= $label ?><?php endif; ?></td>
                                    <td class="text-nowrap"><?= $f['result'] === 'ok'
                                        ? '<span class="badge-sms badge-sms--success">' . smsIcon('ti-circle-check', ['aria-hidden' => 'true']) . ' No new conflict</span>'
                                        : '<span class="badge-sms badge-sms--warning">' . smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) . ' Over unit limit</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$fixes): ?>
                                <tr><td colspan="2" class="text-muted py-3">No automatic fix passes the check. Open the row and change the teacher, time or room by hand.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!$canFix): ?>
                    <p class="small text-muted mb-0"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?> Only the Academic Officer applies fixes.</p>
                <?php endif; ?>
                <div class="sched-fix-actions">
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($links as [$icon, $label, $url]): ?>
                            <a class="btn btn-light border btn-sm" href="<?= e($url) ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($canFix): ?>
                        <div class="d-flex gap-2 ms-auto">
                            <a class="btn btn-light border" href="<?= e($selfUrl) ?>">Cancel</a>
                            <button type="submit" class="btn btn-primary" data-fix-apply<?= $fixes ? ' disabled' : ' disabled title="No fix to apply"' ?>>
                                <?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Apply fix</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </form>

    <?php else: ?>
        <section class="card sched-card" aria-labelledby="sched-accept-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-accept-h"><?= smsIcon('ti-message-check', ['aria-hidden' => 'true']) ?>
                        <?= $c['status'] === 'accepted' ? 'Accepted Warning' : 'Fix or Accept' ?></h2>
                </div>
                <?php if ($c['status'] === 'accepted'): ?>
                    <p class="mb-0"><span class="badge-sms badge-sms--success">Accepted</span> Reason on file: “<?= e((string) $c['resolution_note']) ?>”</p>
                <?php elseif ($isOfficer): ?>
                    <form method="post" novalidate data-no-loader <?= schedFormMode('Preview only: the warning is not accepted yet.') ?>>
                        <?= csrfField() ?><?= schedActionField('accept_warning') ?><input type="hidden" name="conflict_id" value="<?= (int) $c['id'] ?>">
                        <p class="small text-muted">A soft warning does not stop publishing. Move the class to fix it, or keep it and say why.</p>
                        <label class="form-label" for="aReason">Why is it acceptable? <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="aReason" name="reason" rows="3" maxlength="500" required></textarea>
                        <div class="form-text">Saved with the warning; it stays visible in the audit log.</div>
                        <div class="sched-fix-actions">
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($links as [$icon, $label, $url]): ?>
                                    <a class="btn btn-light border btn-sm" href="<?= e($url) ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
                                <?php endforeach; ?>
                            </div>
                            <div class="d-flex gap-2 ms-auto">
                                <a class="btn btn-light border" href="<?= e($selfUrl) ?>">Cancel</a>
                                <button type="submit" class="btn btn-warning"><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Accept warning</button>
                            </div>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="small text-muted"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?> Only the Academic Officer accepts a warning. <?= e($hints[$c['type']] ?? '') ?></p>
                    <?php if ($links): ?><div class="d-flex flex-wrap gap-2">
                        <?php foreach ($links as [$icon, $label, $url]): ?>
                            <a class="btn btn-light border btn-sm" href="<?= e($url) ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
                        <?php endforeach; ?>
                    </div><?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php schedPageScript('conflict-checker'); ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
