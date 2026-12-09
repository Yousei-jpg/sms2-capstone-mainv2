<?php
/**
 * SMS 2 - Class Schedule - Section Assignment Tool (P11, mockups p22–p25, p29–p30)
 *
 * Section + subject + teacher + room + time block, saved as drafts.
 *   Staff (draft only): own sections; edits Draft and Returned sections, submits for review.
 *   Academic Officer (full): every section; edits, locks, returns or approves; Auto-Assign.
 *   Super Admin, Admin (view only): the officer view without actions.
 * ?section=CODE opens a section.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Section Assignment Tool';
$activeModule = 'scheduling';
$activePage   = 'section-assignment-tool';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Section Assignment Tool', 'url' => null],
];
$access = schedAccess('section-assignment-tool');
$isStaff = $access === 'draft';
$isOfficer = $access === 'full';
$pageBannerIcon = 'ti-calendar-plus';
$pageBannerDescription = $isStaff
    ? 'Bind a subject, teacher, room and time block to each section, with a live conflict check.'
    : 'Monitor, correct, lock and approve the section assignments encoded by Staff.';

schedPreflight('section-assignment-tool');
schedHandlePost('section-assignment-tool', [
    'save_row' => ['schedActSaveRow', ['full', 'draft']],
    'submit_section' => ['schedActSubmitSection', ['draft']],
    'toggle_lock' => 'schedActToggleLock',
    'return_section' => 'schedActReturnSection',
    'approve_section' => 'schedActApproveSection',
    'start_auto_assign' => 'schedActStartAutoAssign',
    'accept_proposal' => 'schedActAcceptProposal',
]);
$saves = schedUsesDatabase();
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('section-assignment-tool');

$term = schedCurrentTerm();
$selfUrl = BASE_URL . '/modules/scheduling/pages/section-assignment-tool.php';
$wanted = isset($_GET['section']) ? (string) $_GET['section'] : '';

// ---- which sections this user sees, and which one is open
$all = schedSections();
if ($isStaff) {
    $me = schedCurrentStaffName();
    $list = array_values(array_filter($all, static fn(array $s): bool => $s['assigned_to'] === $me));
} else {
    $list = $all;
}
$codes = array_column($list, 'code');
$section = null;
if ($wanted !== '' && in_array($wanted, $codes, true)) {
    $section = schedSection($wanted);
}
if ($section === null && $list) {
    if ($isStaff) {
        // First section the Staff member can work on that already has rows.
        foreach ($list as $s) {
            if (in_array($s['status'], ['draft', 'returned'], true) && $s['stats']['filled'] > 0) { $section = $s; break; }
        }
    } else {
        // The section submitted most recently.
        $submitted = array_filter($list, static fn(array $s): bool => $s['status'] === 'submitted');
        usort($submitted, static fn(array $a, array $b): int => strcmp((string) $b['submitted_at'], (string) $a['submitted_at']));
        $section = $submitted[0] ?? null;
    }
    $section ??= $list[0];
}
$notFound = $wanted !== '' && ($section === null || $section['code'] !== $wanted);

if ($section === null) {
    echo '<div class="sched-page"><div class="alert alert-secondary sched-alert" role="status">No sections are assigned to you yet.</div></div>';
    require_once __DIR__ . '/../../../includes/layout-end.php';
    return;
}

$code = $section['code'];
$status = $section['status'];
$statusLabel = schedSectionStatusLabel($status);
// Who can change the open section's rows on this page.
$canEditRows = ($isStaff && in_array($status, ['not_started', 'draft', 'returned'], true))
    || ($isOfficer && $status !== 'approved');
$rowLabel = static fn(?array $row): string => $row ? schedDaysShort($row['days']) . ' ' . schedTimeRange($row['start'], $row['end']) : '';

// Data for the edit form and live check (section-assignment.js).
$sectionData = ['code' => $code, 'max' => $section['max_students'], 'status' => $status, 'canEdit' => $canEditRows, 'subjects' => []];
foreach ($section['subjects'] as $sub) {
    $r = $sub['row'];
    $sectionData['subjects'][] = [
        'code' => $sub['code'], 'name' => $sub['name'], 'units' => $sub['units'], 'hours' => $sub['hours'],
        'kind' => $sub['kind'], 'roomType' => $sub['room_type'],
        'row' => $r ? ['id' => $r['id'], 'teacher_id' => $r['teacher_id'], 'room' => $r['room'], 'block' => $r['block'],
                       'locked' => $r['is_locked'], 'check' => $sub['check']] : null,
    ];
}
schedJsonData('schedSectionData', $sectionData);
schedJsonData('schedLiveData', schedLiveCheckData());
schedPageScript('section-assignment');
?>

<div class="sched-page" data-sched-mode="<?= $isStaff ? 'staff' : 'officer' ?>">
<?php schedViewOnlyNotice('section-assignment-tool'); ?>
<?php if ($notFound): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span>Section <strong><?= e($wanted) ?></strong> is not in your list. Showing <?= e($code) ?>.</span></div>
<?php endif; ?>

<?php if ($isStaff): /* ================================================= STAFF VIEW */ ?>

    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 sched-switcher">
        <label class="small text-muted" for="schedSectionSwitch">Section</label>
        <select class="form-select form-select-sm w-auto" id="schedSectionSwitch" data-sched-nav="<?= e($selfUrl) ?>?section=">
            <?php foreach ($list as $s): ?>
                <option value="<?= e($s['code']) ?>" <?= $s['code'] === $code ? 'selected' : '' ?>><?= e($s['code']) ?> · <?= e(schedSectionStatusLabel($s['status'])) ?></option>
            <?php endforeach; ?>
        </select>
        <?= schedStatusBadge($statusLabel) ?>
    </div>

    <?php if ($status === 'returned'): ?>
        <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?>
            <span><strong>Returned by <?= e((string) $section['reviewed_by']) ?></strong> (<?= e(schedWhen($section['reviewed_at'])) ?>):
                “<?= e((string) $section['review_comment']) ?>” Fix the rows, then submit again.</span>
        </div>
    <?php elseif (in_array($status, ['submitted', 'approved'], true)): ?>
        <div class="alert alert-info sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?>
            <span><?= $status === 'submitted'
                ? 'Submitted ' . e(schedWhen($section['submitted_at'])) . '. The section is <strong>read-only for you</strong> until the Academic Officer approves it or returns it with a comment.'
                : 'Approved by ' . e((string) $section['reviewed_by']) . ' (' . e(schedWhen($section['reviewed_at'])) . '). The section can no longer be changed here.' ?></span>
        </div>
    <?php endif; ?>

    <section class="card sched-card" aria-labelledby="sched-sec-h">
        <div class="card-body">
            <h2 id="sched-sec-h" class="visually-hidden">Section details</h2>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="sProgram">Program/Course</label>
                    <input class="form-control sched-readonly" id="sProgram" value="<?= e($section['program_name']) ?> (<?= e($section['program']) ?>)" readonly>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="sYear">Year Level</label>
                    <input class="form-control sched-readonly" id="sYear" value="<?= e(schedYearLabel((int) $section['year_level'])) ?>" readonly>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="sCode">Section Code</label>
                    <input class="form-control sched-readonly" id="sCode" value="<?= e($code) ?>" readonly>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="sAy">Academic Year</label>
                    <select class="form-select" id="sAy" disabled><option><?= e((string) $term['academic_year']) ?></option></select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="sMax">Maximum Students</label>
                    <input class="form-control sched-readonly" id="sMax" value="<?= (int) $section['max_students'] ?>" readonly>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="sSem">Semester</label>
                    <select class="form-select" id="sSem" disabled><option><?= e(schedSemesterLabel((string) $term['semester'])) ?></option></select>
                </div>
            </div>
            <p class="small text-muted mt-2 mb-0">Program, year level and headcount come from the Registrar and Curriculum modules. Only the open term can be edited.</p>
        </div>
    </section>

    <section class="card sched-card" aria-labelledby="sched-subj-h">
        <div class="card-body">
            <div class="sched-card-head"><h2 id="sched-subj-h"><?= smsIcon('ti-book', ['aria-hidden' => 'true']) ?> Assign Subjects to Section</h2></div>
            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedSubjects">
                    <thead><tr><th scope="col">#</th><th scope="col">Subject Code</th><th scope="col">Subject Name</th><th scope="col" class="text-center">Units</th><th scope="col" class="text-center">Type</th><th scope="col" class="text-center">Select</th></tr></thead>
                    <tbody>
                        <?php foreach ($section['subjects'] as $i => $sub): $hasTeacher = $sub['row'] !== null; ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td class="sched-code"><?= e($sub['code']) ?></td>
                                <td><?= e($sub['name']) ?></td>
                                <td class="text-center"><?= (int) $sub['units'] ?></td>
                                <td class="text-center"><?= e($sub['kind']) ?></td>
                                <td class="text-center">
                                    <input class="form-check-input" type="checkbox" checked data-subject-tick="<?= e($sub['code']) ?>" data-units="<?= (int) $sub['units'] ?>"
                                           aria-label="Schedule <?= e($sub['code']) ?>"
                                           <?= !$canEditRows || $hasTeacher || $saves ? 'disabled' : '' ?>
                                           <?= $saves && $canEditRows ? 'title="The subjects come from the Curriculum module"' : ($hasTeacher && $canEditRows ? 'title="Has a teacher: remove the assignment first"' : '') ?>>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot justify-content-end gap-4">
                <span>Total Subjects: <strong data-total-subjects><?= count($section['subjects']) ?></strong></span>
                <span>Total Units: <strong data-total-units><?= (int) $section['stats']['units'] ?></strong></span>
            </div>
        </div>
    </section>

<?php else: /* ================================================= OFFICER / VIEW */ ?>

    <?php $counts = schedSectionCounts(); ?>
    <div class="sched-counters">
        <?php foreach ([['total', 'Sections', 'primary'], ['approved', 'Approved', 'success'], ['submitted', 'Submitted', 'info'],
                        ['draft', 'Draft', 'muted'], ['returned', 'Returned', 'warning'], ['not_started', 'Not started', 'muted']] as [$k, $label, $tone]): ?>
            <div class="sched-counter is-<?= $tone ?>"><strong><?= (int) $counts[$k] ?></strong><span><?= e($label) ?></span></div>
        <?php endforeach; ?>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2" data-sched-list-filters="#schedSectionList">
        <?php
        $programs = array_values(array_unique(array_map(static fn(array $s): string => $s['program'], $list)));
        $encoders = array_values(array_unique(array_filter(array_map(static fn(array $s): ?string => $s['assigned_to'], $list))));
        sort($encoders);
        ?>
        <select class="form-select form-select-sm w-auto" data-filter-key="program" aria-label="Program">
            <option value="">All programs</option>
            <?php foreach ($programs as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm w-auto" data-filter-key="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach (['draft', 'submitted', 'returned', 'approved', 'not_started'] as $st): ?><option value="<?= $st ?>"><?= e(schedSectionStatusLabel($st)) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm w-auto" data-filter-key="encoder" aria-label="Encoder">
            <option value="">All encoders</option>
            <?php foreach ($encoders as $en): ?><option value="<?= e($en) ?>"><?= e($en) ?></option><?php endforeach; ?>
        </select>
        <?php if ($isOfficer): ?>
            <span class="ms-auto small text-muted" data-selected-count>0 selected</span>
            <button type="button" class="btn btn-light btn-sm sched-btn-soft" data-auto-assign disabled>
                <?= smsIcon('ti-wand', ['aria-hidden' => 'true']) ?> Auto-Assign (Hybrid)
            </button>
            <?php if ($saves): ?>
                <form method="post" id="schedAutoAssignForm" hidden data-sched-post
                      data-sched-confirm="Start Auto-Assign for the ticked sections? Locked and approved rows are kept, and nothing is saved until you accept the proposal.">
                    <?= csrfField() ?><?= schedActionField('start_auto_assign') ?>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php $job = $isOfficer ? schedAutoAssignProposal() : null; if ($job !== null): ?>
        <div class="alert alert-success sched-alert d-flex align-items-center gap-2 py-2" role="status">
            <?= smsIcon('ti-bell-ringing', ['aria-hidden' => 'true']) ?>
            <span>Auto-Assign job #<?= (int) $job['job_id'] ?> finished at <?= e(date('g:i A', strtotime($job['finished_at']))) ?> (<?= count($job['sections']) ?> sections).</span>
            <button type="button" class="btn btn-link btn-sm p-0 ms-1 sched-link" data-bs-toggle="modal" data-bs-target="#schedProposalModal">View proposal</button>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <section class="card sched-card h-100" aria-labelledby="sched-list-h">
                <div class="card-body">
                    <div class="sched-card-head"><h2 id="sched-list-h"><?= smsIcon('ti-list-details', ['aria-hidden' => 'true']) ?> All sections · <?= e(schedTermLabel($term, true)) ?></h2></div>
                    <div class="table-responsive">
                        <table class="table table-sm sched-table submodule-table sched-table-click" id="schedSectionList">
                            <thead><tr>
                                <?php if ($isOfficer): ?><th scope="col"><span class="visually-hidden">Select</span></th><?php endif; ?>
                                <th scope="col">Section</th><th scope="col">Encoder</th><th scope="col">Rows</th><th scope="col">Hard</th><th scope="col">Status</th>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($list as $s):
                                    $url = $selfUrl . '?section=' . rawurlencode($s['code']); ?>
                                    <tr data-row-filter data-program="<?= e($s['program']) ?>" data-status="<?= e($s['status']) ?>" data-encoder="<?= e((string) $s['assigned_to']) ?>"
                                        class="<?= $s['code'] === $code ? 'is-selected' : '' ?>">
                                        <?php if ($isOfficer): ?>
                                            <td><input class="form-check-input" type="checkbox" data-select-section="<?= e($s['code']) ?>" aria-label="Select <?= e($s['code']) ?> for Auto-Assign"
                                                <?= $s['status'] === 'approved' ? 'disabled title="Approved sections are not changed by Auto-Assign"' : '' ?>></td>
                                        <?php endif; ?>
                                        <td class="sched-code"><a href="<?= e($url) ?>" data-row-link><?= e($s['code']) ?></a></td>
                                        <td><?= $s['status'] === 'not_started' ? '—' : e((string) $s['assigned_to']) ?></td>
                                        <td><?= (int) $s['stats']['filled'] ?> / <?= (int) $s['stats']['total'] ?></td>
                                        <td><?php if ($s['stats']['filled'] === 0): ?><span class="sched-count-pill">—</span>
                                            <?php elseif ($s['stats']['hard'] > 0): ?><span class="sched-count-pill is-hard"><?= (int) $s['stats']['hard'] ?> hard</span>
                                            <?php else: ?><span class="sched-count-pill is-ok">0</span><?php endif; ?></td>
                                        <td><?= schedStatusBadge(schedSectionStatusLabel($s['status'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="sched-empty" hidden><td colspan="<?= $isOfficer ? 6 : 5 ?>" class="text-center text-muted py-3">No section matches the filters.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="sched-table-foot">
                        <span>Open a section to review it.</span>
                        <span data-sched-count="#schedSectionList" data-total="<?= count($list) ?>">Showing <?= count($list) ?> of <?= count($list) ?></span>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-6">
<?php endif; /* both views continue with the rows of the open section */ ?>

    <section class="card sched-card" aria-labelledby="sched-rows-h" data-sched-rows-card>
        <div class="card-body">
            <div class="sched-card-head">
                <?php if ($isStaff): ?>
                    <h2 id="sched-rows-h">Schedule Bindings · <?= e($code) ?> <span class="sched-sub fw-normal">Teacher, room and time block for each subject</span></h2>
                <?php else: ?>
                    <h2 id="sched-rows-h"><?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?> <?= e($code) ?> · review</h2>
                    <?= schedStatusBadge($statusLabel) ?>
                <?php endif; ?>
                <?php if ($isStaff): ?>
                    <span class="d-flex gap-1" data-check-chips aria-live="polite">
                        <span class="sched-count-pill is-ok" data-chip="clean"><?= (int) $section['stats']['clean'] ?> clean</span>
                        <span class="sched-count-pill is-soft" data-chip="soft"><?= (int) $section['stats']['soft'] ?> soft</span>
                        <span class="sched-count-pill is-hard" data-chip="hard"><?= (int) $section['stats']['hard'] ?> hard</span>
                    </span>
                <?php endif; ?>
            </div>
            <?php if (!$isStaff): ?>
                <p class="small text-muted mt-n2 mb-3">
                    <?= (int) $section['max_students'] ?> max students
                    <?= $section['assigned_to'] ? ' · encoded by ' . e($section['assigned_to']) : '' ?>
                    <?= $section['submitted_at'] && $status !== 'draft' ? ' · submitted ' . e(schedWhen($section['submitted_at'])) : '' ?>
                    <?= $status === 'approved' ? ' · approved by ' . e((string) $section['reviewed_by']) : '' ?>
                </p>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table sched-table submodule-table<?= $isStaff ? '' : ' table-sm' ?>" id="schedRows">
                    <thead><tr>
                        <?php if ($isStaff): ?>
                            <th scope="col">#</th><th scope="col">Subject</th><th scope="col">Teacher</th><th scope="col">Room</th><th scope="col">Days</th><th scope="col">Time</th><th scope="col">Live check</th>
                        <?php else: ?>
                            <th scope="col"><span class="visually-hidden">Locked</span></th><th scope="col">Subject</th><th scope="col">Teacher</th><th scope="col">Room · time</th><th scope="col">Check</th>
                        <?php endif; ?>
                        <th scope="col"><span class="visually-hidden">Edit</span></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($section['subjects'] as $i => $sub):
                            $r = $sub['row'];
                            $check = $sub['check'];
                            $locked = $r && $r['is_locked'];
                            $rowClass = $check ? ($check['status'] === 'hard' ? 'sched-row-hard' : ($check['status'] === 'soft' && $check['reason'] === null ? 'sched-row-soft' : '')) : '';
                            $editable = $canEditRows && !($isStaff && $locked) && !($isOfficer && $locked);
                            ?>
                            <tr data-subject-row="<?= e($sub['code']) ?>" class="<?= $rowClass ?>">
                                <?php if ($isStaff): ?>
                                    <td><?= $i + 1 ?></td>
                                    <td><span class="sched-code d-block"><?= e($sub['code']) ?></span><small class="text-muted"><?= e($sub['name']) ?></small></td>
                                    <td data-cell="teacher"><?= $r ? e($r['teacher']) : '<span class="text-muted">—</span>' ?></td>
                                    <td data-cell="room"><?= $r ? e($r['room']) : '<span class="text-muted">—</span>' ?></td>
                                    <td data-cell="days"><?= $r ? e(schedDaysShort($r['days'])) : '<span class="text-muted">—</span>' ?></td>
                                    <td data-cell="time" class="text-nowrap"><?= $r ? e(schedTimeRange($r['start'], $r['end'])) : '<span class="text-muted">—</span>' ?></td>
                                    <td data-cell="check">
                                        <?= schedCheckBadge($check) ?>
                                        <?php if ($check && $check['status'] !== 'ok'): ?><small class="d-block sched-check-msg is-<?= e($check['status']) ?>"><?= e($check['message']) ?></small><?php endif; ?>
                                    </td>
                                <?php else: ?>
                                    <td data-cell="lock">
                                        <?php if ($r && $isOfficer && $status !== 'approved' && $saves): ?>
                                            <form method="post" class="d-inline" data-sched-post>
                                                <?= csrfField() ?><?= schedActionField('toggle_lock') ?>
                                                <input type="hidden" name="entry_id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="lock" value="<?= $locked ? '0' : '1' ?>">
                                                <button type="submit" class="sched-lock-btn<?= $locked ? ' is-locked' : '' ?>" aria-pressed="<?= $locked ? 'true' : 'false' ?>"
                                                        title="<?= $locked ? 'Locked: click to unlock' : 'Unlocked: click to lock' ?>" aria-label="<?= $locked ? 'Unlock' : 'Lock' ?> <?= e($sub['code']) ?>">
                                                    <?= smsIcon($locked ? 'ti-lock' : 'ti-lock-open', ['aria-hidden' => 'true']) ?>
                                                </button>
                                            </form>
                                        <?php elseif ($r && $isOfficer && $status !== 'approved'): ?>
                                            <button type="button" class="sched-lock-btn<?= $locked ? ' is-locked' : '' ?>" data-lock-toggle="<?= (int) $r['id'] ?>" aria-pressed="<?= $locked ? 'true' : 'false' ?>"
                                                    title="<?= $locked ? 'Locked: click to unlock' : 'Unlocked: click to lock' ?>" aria-label="<?= $locked ? 'Unlock' : 'Lock' ?> <?= e($sub['code']) ?>">
                                                <?= smsIcon($locked ? 'ti-lock' : 'ti-lock-open', ['aria-hidden' => 'true']) ?>
                                            </button>
                                        <?php elseif ($r): ?>
                                            <span class="sched-lock-btn<?= $locked ? ' is-locked' : '' ?>" title="<?= $locked ? 'Locked' : 'Not locked' ?>"><?= smsIcon($locked ? 'ti-lock' : 'ti-lock-open', ['aria-hidden' => 'true']) ?><span class="visually-hidden"><?= $locked ? 'Locked' : 'Not locked' ?></span></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="sched-code"><?= e($sub['code']) ?></td>
                                    <td data-cell="teacher"><?= $r ? e($r['teacher']) : '<span class="text-muted">—</span>' ?></td>
                                    <td data-cell="roomtime"><?= $r ? e($r['room']) . '<small class="d-block text-muted text-nowrap">' . e(schedDaysShort($r['days'])) . ' ' . e(schedTimeRange($r['start'], $r['end'])) . '</small>' : '<span class="text-muted">—</span>' ?></td>
                                    <td data-cell="check"><?= schedCheckBadge($check, true) ?></td>
                                <?php endif; ?>
                                <td class="text-end">
                                    <?php if ($editable): ?>
                                        <button type="button" class="sched-icon-btn" data-edit-subject="<?= e($sub['code']) ?>" aria-label="<?= $r ? 'Edit' : 'Assign' ?> <?= e($sub['code']) ?>" title="<?= $r ? 'Edit assignment' : 'Assign teacher, room and time' ?>">
                                            <?= smsIcon($r ? 'ti-edit' : 'ti-plus', ['aria-hidden' => 'true']) ?>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $reasons = array_filter($section['subjects'], static fn(array $s): bool => $s['check'] !== null && $s['check']['reason'] !== null);
            if (!$isStaff && $reasons): ?>
                <ul class="sched-reasons">
                    <?php foreach ($reasons as $s): ?>
                        <li><strong><?= e($s['code']) ?>:</strong> <?= e($s['check']['message']) ?>. Staff reason: “<?= e((string) $s['check']['reason']) ?>”</li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($isOfficer): ?>
                <p class="small text-muted mb-3"><?= $status === 'approved'
                    ? 'Approved sections are final. Changes go through the Approval Queue.'
                    : 'Use the pen to edit a row (same form and live check as Staff). ' . smsIcon('ti-lock', ['aria-hidden' => 'true']) . ' = locked: Staff and Auto-Assign can\'t change it.' ?></p>
            <?php endif; ?>
            <?php if (!$isStaff): ?>
                <div class="d-flex flex-wrap gap-2">
                    <?= schedPageUrl('conflict-checker') ? '<a class="btn btn-light btn-sm" href="' . e((string) schedPageUrl('conflict-checker', ['section' => $code])) . '">' . smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) . ' View conflicts</a>' : '' ?>
                    <?php if ($isOfficer):
                        $approvable = $status === 'submitted' && $section['stats']['hard'] === 0 && $section['stats']['filled'] === $section['stats']['total']; ?>
                        <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#schedReturnModal" <?= $status === 'submitted' ? '' : 'disabled' ?>>
                            <?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Return to Staff
                        </button>
                        <?php if ($approvable && $saves): ?>
                            <form method="post" class="d-inline" data-sched-post data-sched-confirm="Approve <?= e($code) ?>? Approved sections are final.">
                                <?= csrfField() ?><?= schedActionField('approve_section') ?><input type="hidden" name="section" value="<?= e($code) ?>">
                                <button type="submit" class="btn btn-success btn-sm" title="Approve this section"><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Approve Section</button>
                            </form>
                        <?php else: ?>
                        <button type="button" class="btn btn-success btn-sm" <?= $approvable ? '' : 'disabled' ?>
                                data-sched-action="Preview only: <?= e($code) ?> is not approved yet."
                                title="<?= $approvable ? 'Approve this section' : 'Only a submitted section with every subject filled and no hard conflicts can be approved' ?>">
                            <?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Approve Section
                        </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

<?php if ($isStaff): ?>
    <?php if ($canEditRows): ?>
        <section class="card sched-card">
            <div class="card-body d-flex flex-wrap align-items-center gap-2">
                <span class="small text-muted d-flex align-items-center gap-2"><?= smsIcon('ti-cloud-check', ['aria-hidden' => 'true', 'class' => 'text-success']) ?>
                    <?= $saves ? 'Each row is saved when you click Save row. The section stays a Draft until you submit it.'
                               : 'The section stays a Draft while you work. (Preview: changes are not saved yet.)' ?></span>
                <span class="ms-auto d-flex gap-2">
                    <?php if (!$saves): ?>
                    <button type="button" class="btn btn-light" data-sched-action="Preview only: the draft is not saved yet."><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> Save Draft</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary" data-submit-review disabled><?= smsIcon('ti-send', ['aria-hidden' => 'true']) ?> Submit for Review</button>
                </span>
            </div>
        </section>
        <p class="small text-muted text-end mt-n2 mb-0">Submit unlocks when every subject has a teacher, room and time and there are no hard conflicts.</p>
    <?php endif; ?>
<?php else: ?>
        </div>
    </div>
<?php endif; ?>
</div>

<?php /* ================================================= MODALS */ ?>
<?php if ($canEditRows): ?>
<div class="modal fade" id="schedEditModal" tabindex="-1" aria-labelledby="schedEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" novalidate data-no-loader data-edit-form<?= $saves ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedEditTitle"><?= smsIcon('ti-edit', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> <span data-edit-title>Edit Assignment</span> · <?= e($code) ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('save_row') ?>
                <input type="hidden" name="section" value="<?= e($code) ?>"><input type="hidden" name="subject" value="" data-edit-subject-code>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eSubject">Subject</label>
                        <input class="form-control sched-readonly" id="eSubject" readonly data-edit-subject-label>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eTeacher">Teacher <span class="text-danger">*</span></label>
                        <select class="form-select" id="eTeacher" name="teacher_id" required></select>
                        <div class="form-text" data-teacher-note></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eBlock">Time block <span class="text-danger">*</span></label>
                        <select class="form-select" id="eBlock" name="block" required></select>
                        <div class="form-text" data-block-note></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eRoom">Room <span class="text-danger">*</span></label>
                        <select class="form-select" id="eRoom" name="room" required></select>
                        <div class="form-text"><span data-room-note></span> <a href="#" class="sched-link" data-free-room-link target="_blank" rel="noopener">Find a free room <?= smsIcon('arrow-right', ['aria-hidden' => 'true']) ?></a></div>
                    </div>
                </div>
                <div class="sched-livecheck mt-3" aria-live="polite">
                    <div class="sched-livecheck-head">Live conflict check</div>
                    <ul data-live-check></ul>
                </div>
                <div class="mt-3" data-soft-reason-wrap hidden>
                    <label class="form-label" for="eReason">Reason for the soft warning <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="eReason" name="reason" rows="2" maxlength="300" placeholder="Why this time is still the best choice"></textarea>
                </div>
                <p class="small text-muted mt-3 mb-0" data-change-note hidden></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-edit-save><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Save row</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($isStaff && $canEditRows): ?>
<div class="modal fade" id="schedSubmitModal" tabindex="-1" aria-labelledby="schedSubmitTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="post" novalidate data-no-loader data-submit-form<?= $saves ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedSubmitTitle"><?= smsIcon('ti-send', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> Submit for Review</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('submit_section') ?><input type="hidden" name="section" value="<?= e($code) ?>">
                <p>You are submitting <strong><?= e($code) ?></strong> (<span data-submit-summary></span>) to the Academic Officer.</p>
                <div class="row g-2 mb-3">
                    <div class="col-4"><div class="sched-mini-stat is-ok"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?><strong data-submit-clean>0</strong><span>Clean rows</span></div></div>
                    <div class="col-4"><div class="sched-mini-stat is-soft"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?><strong data-submit-soft>0</strong><span>Soft warnings</span></div></div>
                    <div class="col-4"><div class="sched-mini-stat is-muted"><?= smsIcon('ti-circle-x', ['aria-hidden' => 'true']) ?><strong data-submit-hard>0</strong><span>Hard conflicts</span></div></div>
                </div>
                <div data-submit-reasons></div>
                <div class="alert alert-info sched-alert d-flex gap-2 mb-0">
                    <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
                    <span>After submitting, the section is <strong>read-only for you</strong> until the Academic Officer approves it or returns it with a comment.</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-send', ['aria-hidden' => 'true']) ?> Submit for Review</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($isOfficer): ?>
<div class="modal fade" id="schedReturnModal" tabindex="-1" aria-labelledby="schedReturnTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader <?= schedFormMode('Preview only: ' . $code . ' is not returned yet.') ?>>
            <div class="modal-header">
                <h2 class="modal-title h5" id="schedReturnTitle">Return <?= e($code) ?> to Staff</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('return_section') ?><input type="hidden" name="section" value="<?= e($code) ?>">
                <label class="form-label" for="rReason">Main reason <span class="text-danger">*</span></label>
                <select class="form-select mb-3" id="rReason" name="return_reason" required>
                    <option value="">Choose…</option>
                    <?php foreach (SCHED_RETURN_REASONS as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <label class="form-label" for="rComment">Comment for <?= e((string) ($section['assigned_to'] ?? 'Staff')) ?> <span class="text-danger">*</span></label>
                <textarea class="form-control" id="rComment" name="comment" rows="4" minlength="10" maxlength="500" required placeholder="What needs to change before you can approve it"></textarea>
                <div class="form-text">At least 10 characters. Staff see this comment on the Overview and in Submitted Drafts.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning"><?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Return to Staff</button>
            </div>
        </form>
    </div>
</div>

<?php $job = schedAutoAssignProposal(); if ($job !== null): $teachers = schedTeachers(); ?>
<div class="modal fade" id="schedProposalModal" tabindex="-1" aria-labelledby="schedProposalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="post" novalidate data-no-loader <?= schedFormMode('Preview only: the proposal rows are not written yet.') ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedProposalTitle"><?= smsIcon('ti-wand', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> Auto-Assign (Hybrid) · proposal</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('accept_proposal') ?><input type="hidden" name="job_id" value="<?= (int) $job['job_id'] ?>">
                <p class="small mb-3">
                    <span class="badge-sms badge-sms--success"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?> Job #<?= (int) $job['job_id'] ?> finished · <?= e(date('g:i A', strtotime($job['finished_at']))) ?></span>
                    <span class="text-muted ms-2"><?= count($job['sections']) ?> sections (<?= e(implode(', ', $job['sections'])) ?>) · <?= (int) $job['rows_total'] ?> rows · solved in <?= (int) $job['seconds'] ?> s</span>
                </p>
                <div class="row g-2 mb-3">
                    <div class="col-6 col-lg-3"><div class="sched-mini-stat is-primary"><?= smsIcon('ti-wand', ['aria-hidden' => 'true']) ?><strong><?= (int) $job['proposed'] ?></strong><span>Rows proposed</span></div></div>
                    <div class="col-6 col-lg-3"><div class="sched-mini-stat is-info"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?><strong><?= (int) $job['locked_kept'] ?></strong><span>Locked rows kept</span></div></div>
                    <div class="col-6 col-lg-3"><div class="sched-mini-stat is-ok"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?><strong><?= (int) $job['hard'] ?></strong><span>Hard conflicts</span></div></div>
                    <div class="col-6 col-lg-3"><div class="sched-mini-stat is-soft"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?><strong><?= (int) $job['soft'] ?></strong><span>Soft warnings</span></div></div>
                </div>
                <h3 class="h6">Proposal <span class="text-muted fw-normal small">(<?= count($job['rows']) ?> of <?= (int) $job['rows_total'] ?> rows shown)</span></h3>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table">
                        <thead><tr><th scope="col"><span class="visually-hidden">Accept</span></th><th scope="col">Section</th><th scope="col">Subject</th><th scope="col">Teacher</th><th scope="col">Room · time</th><th scope="col">Result</th></tr></thead>
                        <tbody>
                            <?php foreach ($job['rows'] as $n => [$sec, $sub, $tid, $room, $block, $result]):
                                $b = schedTimeBlockByLabel($block); ?>
                                <tr>
                                    <td><input class="form-check-input" type="checkbox" name="accept[]" value="<?= $n ?>" <?= $result === 'locked' ? 'disabled' : 'checked' ?> aria-label="Accept <?= e($sec . ' ' . $sub) ?>"></td>
                                    <td class="sched-code"><?= e($sec) ?></td>
                                    <td><?= e($sub) ?></td>
                                    <td><?= e($teachers[$tid]['name'] ?? '') ?></td>
                                    <td class="text-nowrap"><?= e($room) ?> · <?= e(schedDaysShort($b['days'])) ?> <?= e(schedTime($b['start_time'])) ?></td>
                                    <td><?= match ($result) {
                                        'locked' => '<span class="badge-sms badge-sms--muted">' . smsIcon('ti-lock', ['aria-hidden' => 'true']) . ' Locked · kept</span>',
                                        'soft' => '<span class="badge-sms badge-sms--warning">Proposed · soft</span>',
                                        default => '<span class="badge-sms badge-sms--info">Proposed</span>',
                                    } ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($job['unplaced']): ?>
                    <h3 class="h6 mt-3">Could not be placed <span class="text-muted fw-normal small">(<?= count($job['unplaced']) ?> row<?= count($job['unplaced']) === 1 ? '' : 's' ?>: fill them by hand, or free a teacher, room or time and run Auto-Assign again)</span></h3>
                    <ul class="list-unstyled small mb-3">
                        <?php foreach ($job['unplaced'] as [$sec, $sub, $why]): ?>
                            <li class="mb-1"><?= smsIcon('ti-alert-circle', ['aria-hidden' => 'true', 'class' => 'text-warning']) ?> <span class="sched-code"><?= e($sec) ?></span> <?= e($sub) ?>: <?= e($why) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="small text-muted mb-0">Uses time blocks, rooms and capacity, teacher availability and preferences, unit limits, and every locked or approved row of the term. Hard rules are never broken; soft rules are kept where possible. Nothing is saved until you accept.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Discard</button>
                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Accept selected rows</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
