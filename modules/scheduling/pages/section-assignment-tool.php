<?php
/**
 * SMS 2 - Class Schedule - Section Assignment Tool (P11, mockups p22–p25, p29–p30; layout of 10 Dec 2026)
 *
 * Section + subject + teacher + room + time block, saved as drafts.
 *   Without ?section: the list of sections (search, filters, Last Updated); the eye opens a
 *   section, the pen opens it with the first row that needs work (&edit=1).
 *   ?section=CODE: the section header and two tabs, View Assign Table (rows, live check,
 *   submit or review) and View Students (?tab=students: the class list from Enrollment,
 *   each student's week checked for clashes).
 *   Staff (draft only): own sections; edits Draft and Returned sections, submits for review.
 *   Academic Officer (full): every section; edits, locks, returns or approves; Auto-Assign.
 *   Super Admin, Admin (view only): the officer view without actions.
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
$tab = ($_GET['tab'] ?? '') === 'students' ? 'students' : 'assign';

// ---- which sections this user sees, and which one is open
$all = schedSections();
if ($isStaff) {
    $me = schedCurrentStaffName();
    $list = array_values(array_filter($all, static fn(array $s): bool => $s['assigned_to'] === $me));
} else {
    $list = $all;
}
$section = null;
if ($wanted !== '' && in_array($wanted, array_column($list, 'code'), true)) {
    $section = schedSection($wanted);
}
$notFound = $wanted !== '' && $section === null;
// Who can change a section's rows on this page.
$canEdit = static fn(array $s): bool => ($isStaff && in_array($s['status'], ['not_started', 'draft', 'returned'], true))
    || ($isOfficer && $s['status'] !== 'approved');
$canEditRows = $section !== null && $canEdit($section);
$roster = null;
$job = null;
?>

<div class="sched-page" data-sched-mode="<?= $isStaff ? 'staff' : 'officer' ?>">
<?php schedViewOnlyNotice('section-assignment-tool'); ?>
<?php if ($notFound): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span>Section <strong><?= e($wanted) ?></strong> is not in your list.</span></div>
<?php endif; ?>

<?php if ($section === null): /* ================================================= THE LIST */ ?>
    <?php
    // Most recently changed first; sections without rows last, in their own order.
    $sorted = $list;
    usort($sorted, static fn(array $a, array $b): int => [$b['updated_at'] === null ? 0 : 1, (string) $b['updated_at']]
        <=> [$a['updated_at'] === null ? 0 : 1, (string) $a['updated_at']]);
    $programs = array_values(array_unique(array_column($list, 'program')));
    $years = array_values(array_unique(array_map(static fn(array $s): int => (int) $s['year_level'], $list)));
    sort($years);
    $encoders = array_values(array_unique(array_filter(array_column($list, 'assigned_to'))));
    sort($encoders);
    $job = $isOfficer ? schedAutoAssignProposal() : null;
    schedPageScript('section-assignment');
    ?>
    <?php if (!$isStaff): $counts = schedSectionCounts(); ?>
        <div class="sched-counters">
            <?php foreach ([['total', 'Sections', 'primary'], ['approved', 'Approved', 'success'], ['submitted', 'Submitted', 'info'],
                            ['draft', 'Draft', 'muted'], ['returned', 'Returned', 'warning'], ['not_started', 'Not started', 'muted']] as [$k, $label, $tone]): ?>
                <div class="sched-counter is-<?= $tone ?>"><strong><?= (int) $counts[$k] ?></strong><span><?= e($label) ?></span></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($job !== null): ?>
        <div class="alert alert-success sched-alert d-flex align-items-center gap-2 py-2" role="status">
            <?= smsIcon('ti-bell-ringing', ['aria-hidden' => 'true']) ?>
            <span>Auto-Assign job #<?= (int) $job['job_id'] ?> finished at <?= e(date('g:i A', strtotime($job['finished_at']))) ?> (<?= count($job['sections']) ?> sections).</span>
            <button type="button" class="btn btn-link btn-sm p-0 ms-1 sched-link" data-bs-toggle="modal" data-bs-target="#schedProposalModal">View proposal</button>
        </div>
    <?php endif; ?>

    <section class="card sched-card" aria-labelledby="sched-list-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-list-h"><?= smsIcon('ti-history', ['aria-hidden' => 'true']) ?> Recently Created / Uploaded Sections
                    <span class="sched-sub fw-normal"><?= e(schedTermLabel($term, true)) ?></span></h2>
                <?php if ($isOfficer): ?>
                    <span class="d-flex align-items-center gap-2">
                        <span class="small text-muted" data-selected-count>0 selected</span>
                        <button type="button" class="btn btn-light btn-sm sched-btn-soft" data-auto-assign disabled>
                            <?= smsIcon('ti-wand', ['aria-hidden' => 'true']) ?> Auto-Assign (Hybrid)
                        </button>
                    </span>
                    <?php if ($saves): ?>
                        <form method="post" id="schedAutoAssignForm" hidden data-sched-post
                              data-sched-confirm="Start Auto-Assign for the ticked sections? Locked and approved rows are kept, and nothing is saved until you accept the proposal.">
                            <?= csrfField() ?><?= schedActionField('start_auto_assign') ?>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="sched-list-tools" data-sched-list-filters="#schedSectionList">
                <div class="sched-search mb-2">
                    <?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?>
                    <input type="search" class="form-control" data-filter-search aria-label="Search sections"
                           placeholder="Search by section code or program<?= $isStaff ? '' : ', or the encoder' ?>">
                </div>
                <div class="row g-2">
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fProgram">Program</label>
                        <select class="form-select form-select-sm" id="fProgram" data-filter-key="program">
                            <option value="">All Programs</option>
                            <?php foreach ($programs as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fYear">Year Level</label>
                        <select class="form-select form-select-sm" id="fYear" data-filter-key="year">
                            <option value="">All Years</option>
                            <?php foreach ($years as $y): ?><option value="<?= $y ?>"><?= e(schedYearLabel($y)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fSem">Semester</label>
                        <select class="form-select form-select-sm" id="fSem" data-filter-key="semester">
                            <option value="">All Semesters</option>
                            <option value="<?= e((string) $term['semester']) ?>"><?= e(schedSemesterLabel((string) $term['semester'])) ?></option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fAy">Academic Year</label>
                        <select class="form-select form-select-sm" id="fAy" data-filter-key="ay">
                            <option value="">All A.Y.</option>
                            <option value="<?= e((string) $term['academic_year']) ?>"><?= e((string) $term['academic_year']) ?></option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fStatus">Status</label>
                        <select class="form-select form-select-sm" id="fStatus" data-filter-key="status">
                            <option value="">All Statuses</option>
                            <?php foreach (['draft', 'submitted', 'returned', 'approved', 'not_started'] as $st): ?><option value="<?= $st ?>"><?= e(schedSectionStatusLabel($st)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (!$isStaff): ?>
                        <div class="col-6 col-md-4 col-xl">
                            <label class="form-label small mb-1" for="fEncoder">Encoder</label>
                            <select class="form-select form-select-sm" id="fEncoder" data-filter-key="encoder">
                                <option value="">All Encoders</option>
                                <?php foreach ($encoders as $en): ?><option value="<?= e($en) ?>"><?= e($en) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table sched-table submodule-table sched-table-click" id="schedSectionList">
                    <thead><tr>
                        <?php if ($isOfficer): ?><th scope="col"><span class="visually-hidden">Select</span></th><?php endif; ?>
                        <th scope="col">Section Code</th><th scope="col">Program</th><th scope="col">Year Level</th><th scope="col">Semester</th>
                        <th scope="col">Students</th>
                        <?php if (!$isStaff): ?><th scope="col">Encoder</th><?php endif; ?>
                        <th scope="col">Status</th><th scope="col">Last Updated</th><th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($sorted as $s):
                            $url = $selfUrl . '?section=' . rawurlencode($s['code']);
                            $enrolled = schedSectionEnrolled($s['code']);
                            $search = strtolower($s['code'] . ' ' . $s['program'] . ' ' . (schedPrograms()[$s['program']] ?? '') . ($isStaff ? '' : ' ' . (string) $s['assigned_to'])); ?>
                            <tr data-row-filter data-search="<?= e($search) ?>" data-program="<?= e($s['program']) ?>" data-year="<?= (int) $s['year_level'] ?>"
                                data-semester="<?= e((string) $term['semester']) ?>" data-ay="<?= e((string) $term['academic_year']) ?>"
                                data-status="<?= e($s['status']) ?>" data-encoder="<?= e((string) $s['assigned_to']) ?>">
                                <?php if ($isOfficer): ?>
                                    <td><input class="form-check-input" type="checkbox" data-select-section="<?= e($s['code']) ?>" aria-label="Select <?= e($s['code']) ?> for Auto-Assign"
                                        <?= $s['status'] === 'approved' ? 'disabled title="Approved sections are not changed by Auto-Assign"' : '' ?>></td>
                                <?php endif; ?>
                                <td class="sched-code"><a href="<?= e($url) ?>" data-row-link><?= e($s['code']) ?></a>
                                    <small class="d-block text-muted fw-normal"><?= (int) $s['stats']['filled'] ?> of <?= (int) $s['stats']['total'] ?> subjects assigned</small></td>
                                <td><?= e($s['program']) ?></td>
                                <td class="text-nowrap"><?= e(schedYearLabel((int) $s['year_level'])) ?></td>
                                <td class="text-nowrap"><?= e(schedSemesterLabel((string) $term['semester'])) ?></td>
                                <td class="text-nowrap"><?= $enrolled === null
                                    ? '<span title="Enrollment has not sent the class list yet">—</span> / ' . (int) $s['max_students']
                                    : $enrolled . ' / ' . (int) $s['max_students'] ?></td>
                                <?php if (!$isStaff): ?><td><?= $s['assigned_to'] === null ? '<span class="text-muted">—</span>' : e($s['assigned_to']) ?></td><?php endif; ?>
                                <td><?= schedStatusBadge(schedSectionStatusLabel($s['status'])) ?>
                                    <?php if ($s['stats']['hard'] > 0): ?><span class="sched-count-pill is-hard d-inline-block mt-1"><?= (int) $s['stats']['hard'] ?> critical</span><?php endif; ?></td>
                                <td class="text-nowrap"><?= $s['updated_at'] === null ? '<span class="text-muted">—</span>' : e(schedWhen($s['updated_at'])) ?></td>
                                <td class="text-end">
                                    <span class="d-inline-flex gap-1">
                                        <a class="sched-icon-btn" href="<?= e($url) ?>" title="View <?= e($s['code']) ?>" aria-label="View <?= e($s['code']) ?>"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?></a>
                                        <?php if ($canEdit($s)): ?>
                                            <a class="sched-icon-btn" href="<?= e($url . '&edit=1') ?>" title="Edit <?= e($s['code']) ?>" aria-label="Edit <?= e($s['code']) ?>"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?></a>
                                        <?php endif; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="sched-empty"<?= $list ? ' hidden' : '' ?>><td colspan="<?= 8 + ($isOfficer ? 1 : 0) + ($isStaff ? 0 : 1) ?>" class="text-center text-muted py-3">
                            <?= $list ? 'No section matches the search or filters.' : 'No sections are assigned to you yet.' ?></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot">
                <span><?= $isStaff ? 'Sections come from the Registrar. Open one to assign its subjects.' : 'Open a section to review it.' ?></span>
                <span data-sched-count="#schedSectionList" data-total="<?= count($list) ?>">Showing <?= count($list) ?> of <?= count($list) ?></span>
            </div>
        </div>
    </section>

<?php else: /* ================================================= ONE SECTION */
    $code = $section['code'];
    $status = $section['status'];
    $statusLabel = schedSectionStatusLabel($status);
    $roster = schedSectionRoster($code);
    $enrolled = $roster['counts']['enrolled'] ?? null;
    // Counts of this page: soft = every soft row (with or without a reason).
    $sum = ['ok' => 0, 'soft' => 0, 'hard' => 0, 'filled' => 0];
    foreach ($section['subjects'] as $sub) {
        if ($sub['row'] !== null) {
            $sum['filled']++;
            $st = $sub['check']['status'] ?? 'ok';
            $sum[in_array($st, ['soft', 'hard'], true) ? $st : 'ok']++;
        }
    }

    // Data for the edit form, the live check and the students (section-assignment.js).
    $sectionData = ['code' => $code, 'max' => $section['max_students'], 'status' => $status, 'canEdit' => $canEditRows,
                    'edit' => $canEditRows && isset($_GET['edit']), 'subjects' => []];
    foreach ($section['subjects'] as $sub) {
        $r = $sub['row'];
        $sectionData['subjects'][] = [
            'code' => $sub['code'], 'name' => $sub['name'], 'units' => $sub['units'], 'hours' => $sub['hours'],
            'kind' => $sub['kind'], 'roomType' => $sub['room_type'], 'editable' => $canEditRows && !($r !== null && $r['is_locked']),
            'row' => $r ? ['id' => $r['id'], 'teacher_id' => $r['teacher_id'], 'room' => $r['room'], 'block' => $r['block'],
                           'locked' => $r['is_locked'], 'check' => $sub['check']] : null,
        ];
    }
    schedJsonData('schedSectionData', $sectionData);
    schedJsonData('schedLiveData', schedLiveCheckData());
    if ($roster !== null) {
        // Each class once; the students point at them by key.
        $classes = [];
        $students = [];
        foreach ($roster['students'] as $st) {
            $keys = [];
            foreach ($st['classes'] as $c) {
                $k = $c['section'] . '|' . $c['subject'];
                $classes[$k] ??= [$c['section'], $c['subject'], $c['subject_name'], $c['days'], $c['start'], $c['end'], $c['room'], $c['teacher']];
                $keys[] = $k;
            }
            $students[] = [$st['student_no'], $st['name'], $st['type'], $keys, $st['clashes']];
        }
        schedJsonData('schedRosterData', ['code' => $code, 'classes' => $classes, 'students' => $students]);
    }
    schedPageScript('section-assignment');
    ?>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="sched-link small fw-semibold" href="<?= e($selfUrl) ?>"><?= smsIcon('ti-arrow-left', ['aria-hidden' => 'true']) ?> All sections</a>
    </div>

    <?php if ($isStaff && $status === 'returned'): ?>
        <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?>
            <span><strong>Returned by <?= e((string) $section['reviewed_by']) ?></strong> (<?= e(schedWhen($section['reviewed_at'])) ?>):
                “<?= e((string) $section['review_comment']) ?>” Fix the rows, then submit again.</span>
        </div>
    <?php elseif ($isStaff && in_array($status, ['submitted', 'approved'], true)): ?>
        <div class="alert alert-info sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?>
            <span><?= $status === 'submitted'
                ? 'Submitted ' . e(schedWhen($section['submitted_at'])) . '. The section is <strong>read-only for you</strong> until the Academic Officer approves it or returns it with a comment.'
                : 'Approved by ' . e((string) $section['reviewed_by']) . ' (' . e(schedWhen($section['reviewed_at'])) . '). The section can no longer be changed here.' ?></span>
        </div>
    <?php endif; ?>

    <section class="card sched-card" aria-label="Section <?= e($code) ?>">
        <div class="card-body">
            <dl class="sched-sec-head mb-0">
                <div><dt>Section</dt><dd class="sched-code"><?= e($code) ?></dd></div>
                <div class="is-wide"><dt>Program</dt><dd><?= e($section['program_name']) ?></dd></div>
                <div><dt><?= smsIcon('ti-stack-2', ['aria-hidden' => 'true']) ?> Year Level</dt><dd><?= e(schedYearLabel((int) $section['year_level'])) ?></dd></div>
                <div><dt><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Students</dt>
                    <dd><?= $enrolled === null ? (int) $section['max_students'] . ' expected' : $enrolled . ' of ' . (int) $section['max_students'] ?></dd></div>
                <div><dt><?= smsIcon('ti-book', ['aria-hidden' => 'true']) ?> Subjects Assigned</dt>
                    <dd><span data-sum="filled"><?= $sum['filled'] ?></span> / <?= (int) $section['stats']['total'] ?></dd></div>
                <div class="is-wrap"><dt>Term</dt><dd><?= e(schedSemesterLabel((string) $term['semester'])) ?> <span class="text-nowrap"><?= e($term['academic_year']) ?></span></dd></div>
                <?php if (!$isStaff): ?>
                    <div class="is-wrap"><dt>Encoder</dt><dd><?= $section['assigned_to'] === null ? '—' : e($section['assigned_to']) ?></dd></div>
                <?php endif; ?>
                <div class="is-wrap"><dt>Status</dt><dd><?= schedStatusBadge($statusLabel) ?>
                    <?php if (!$isStaff && $section['submitted_at'] && $status !== 'draft'): ?><small class="d-block text-muted mt-1">submitted <?= e(schedWhen($section['submitted_at'])) ?></small><?php endif; ?></dd></div>
            </dl>
        </div>
    </section>

    <div class="sched-seg" role="tablist" aria-label="Section views">
        <button type="button" class="sched-seg-btn<?= $tab === 'assign' ? ' active' : '' ?>" id="schedTabAssign" role="tab" data-bs-toggle="tab" data-bs-target="#schedPaneAssign"
                aria-controls="schedPaneAssign" aria-selected="<?= $tab === 'assign' ? 'true' : 'false' ?>" data-tab="assign"><?= smsIcon('ti-table', ['aria-hidden' => 'true']) ?> View Assign Table</button>
        <button type="button" class="sched-seg-btn<?= $tab === 'students' ? ' active' : '' ?>" id="schedTabStudents" role="tab" data-bs-toggle="tab" data-bs-target="#schedPaneStudents"
                aria-controls="schedPaneStudents" aria-selected="<?= $tab === 'students' ? 'true' : 'false' ?>" data-tab="students"><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> View Students</button>
    </div>

    <div class="tab-content">
    <div class="tab-pane fade<?= $tab === 'assign' ? ' show active' : '' ?>" id="schedPaneAssign" role="tabpanel" aria-labelledby="schedTabAssign" tabindex="0">

    <section class="card sched-card" aria-labelledby="sched-rows-h" data-sched-rows-card>
        <div class="card-body">
            <h2 id="sched-rows-h" class="visually-hidden">Assign table of <?= e($code) ?></h2>
            <div class="table-responsive">
                <table class="table sched-table submodule-table sched-assign-table" id="schedRows">
                    <thead><tr>
                        <?php if (!$isStaff): ?><th scope="col"><span class="visually-hidden">Locked</span></th><?php endif; ?>
                        <th scope="col">Subject</th><th scope="col">Teacher</th><th scope="col">Room</th><th scope="col">Day</th><th scope="col">Time</th>
                        <th scope="col">Type</th><th scope="col">Result</th><th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($section['subjects'] as $sub):
                            $r = $sub['row'];
                            $check = $sub['check'];
                            $locked = $r && $r['is_locked'];
                            $rowClass = $check ? ($check['status'] === 'hard' ? 'sched-row-hard' : ($check['status'] === 'soft' && $check['reason'] === null ? 'sched-row-soft' : '')) : '';
                            $editable = $canEditRows && !$locked;
                            $dash = '<span class="text-muted">—</span>';
                            ?>
                            <tr data-subject-row="<?= e($sub['code']) ?>" class="<?= $rowClass ?>">
                                <?php if (!$isStaff): ?>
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
                                <?php endif; ?>
                                <td><span class="d-block fw-semibold"><?= e($sub['name']) ?></span><small class="sched-code text-muted"><?= e($sub['code']) ?></small></td>
                                <td data-cell="teacher"><?= $r ? '<span class="sched-person"><span class="sched-avatar" aria-hidden="true">' . e(schedInitials($r['teacher'])) . '</span>' . e($r['teacher']) . '</span>' : $dash ?></td>
                                <td data-cell="room" class="text-nowrap"><?= $r ? e($r['room']) : $dash ?></td>
                                <td data-cell="days" class="text-nowrap"><?= $r ? e(schedDaysShort($r['days'])) : $dash ?></td>
                                <td data-cell="time" class="text-nowrap"><?= $r ? e(schedTimeRange($r['start'], $r['end'])) : $dash ?></td>
                                <td><span class="sched-type"><?= e(schedClassType($sub)) ?></span></td>
                                <td data-cell="check"><?= schedResultBadge($check) ?></td>
                                <td class="text-end">
                                    <?php if ($editable): ?>
                                        <button type="button" class="sched-icon-btn" data-edit-subject="<?= e($sub['code']) ?>" aria-label="<?= $r ? 'Edit' : 'Assign' ?> <?= e($sub['code']) ?>" title="<?= $r ? 'Edit assignment' : 'Assign teacher, room and time' ?>">
                                            <?= smsIcon($r ? 'ti-pencil' : 'ti-plus', ['aria-hidden' => 'true']) ?>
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
                <p class="small text-muted mb-0"><?= $status === 'approved'
                    ? 'Approved sections are final. Changes go through the Approval Queue.'
                    : 'Use the pen to edit a row (same form and live check as Staff). ' . smsIcon('ti-lock', ['aria-hidden' => 'true']) . ' = locked: Staff and Auto-Assign can\'t change it.' ?></p>
            <?php endif; ?>
        </div>
    </section>

    <div class="row g-3" aria-live="polite">
        <div class="col-12 col-md-4"><div class="sched-sum-card is-ok">
            <span class="sched-sum-icon"><?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?></span>
            <strong data-sum="ok"><?= $sum['ok'] ?></strong><span>No Conflict</span></div></div>
        <div class="col-12 col-md-4"><div class="sched-sum-card is-hard">
            <span class="sched-sum-icon"><?= smsIcon('ti-x', ['aria-hidden' => 'true']) ?></span>
            <strong data-sum="hard"><?= $sum['hard'] ?></strong><span>Critical</span></div></div>
        <div class="col-12 col-md-4"><div class="sched-sum-card is-soft">
            <span class="sched-sum-icon"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?></span>
            <strong data-sum="soft"><?= $sum['soft'] ?></strong><span>Warning</span></div></div>
    </div>

    <?php if ($isStaff && $canEditRows): ?>
        <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted d-flex align-items-center gap-2"><?= smsIcon('ti-cloud-check', ['aria-hidden' => 'true', 'class' => 'text-success']) ?>
                <?= $saves ? 'Each row is saved when you click Save Now. The section stays a Draft until you submit it.'
                           : 'The section stays a Draft while you work. (Preview: changes are not saved yet.)' ?></span>
            <span class="ms-auto d-flex gap-2">
                <?php if (!$saves): ?>
                    <button type="button" class="btn btn-outline-primary" data-sched-action="Preview only: the draft is not saved yet."><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> Save Draft</button>
                <?php endif; ?>
                <button type="button" class="btn btn-primary" data-submit-review disabled><?= smsIcon('ti-send', ['aria-hidden' => 'true']) ?> Submit for Review</button>
            </span>
        </div>
        <p class="small text-muted text-end mt-1 mb-0">Submit unlocks when every subject has a teacher, room and time and there is no critical conflict.</p>
        </div>
    <?php elseif (!$isStaff): ?>
        <div class="d-flex flex-wrap gap-2">
            <?= schedPageUrl('conflict-checker') ? '<a class="btn btn-light btn-sm border" href="' . e((string) schedPageUrl('conflict-checker', ['section' => $code])) . '">' . smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) . ' View conflicts</a>' : '' ?>
            <?php if ($isOfficer):
                $approvable = $status === 'submitted' && $section['stats']['hard'] === 0 && $section['stats']['filled'] === $section['stats']['total']; ?>
                <button type="button" class="btn btn-light btn-sm border" data-bs-toggle="modal" data-bs-target="#schedReturnModal" <?= $status === 'submitted' ? '' : 'disabled' ?>>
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
                            title="<?= $approvable ? 'Approve this section' : 'Only a submitted section with every subject filled and no critical conflict can be approved' ?>">
                        <?= smsIcon('ti-check', ['aria-hidden' => 'true']) ?> Approve Section
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    </div><?php /* View Assign Table */ ?>

    <div class="tab-pane fade<?= $tab === 'students' ? ' show active' : '' ?>" id="schedPaneStudents" role="tabpanel" aria-labelledby="schedTabStudents" tabindex="0">
    <?php if ($roster === null): ?>
        <div class="alert alert-secondary sched-alert d-flex gap-2" role="status">
            <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
            <span>The class list of <?= e($code) ?> comes from the <strong>Enrollment</strong> module. It shows here once Enrollment sends
                the students of each section (integration phase). Expected students: <?= (int) $section['max_students'] ?>.</span>
        </div>
    <?php else: $c = $roster['counts']; ?>
        <div class="row g-3">
            <?php foreach ([
                ['ti-users', 'is-info', (string) $c['enrolled'], 'Students', null],
                ['ti-box', 'is-soft', $roster['room_capacity'] === null ? '—' : (string) $roster['room_capacity'], 'Room Capacity', 'smallest room used'],
                ['ti-user-check', 'is-ok', (string) $c['regular'], 'Regular', null],
                ['ti-user-x', 'is-primary', (string) $c['irregular'], 'Irregular', null],
                ['ti-circle-check', 'is-ok', $c['enrolled'] . '/' . (int) $section['max_students'], 'Capacity Used', null],
            ] as [$icon, $tone, $value, $label, $hint]): ?>
                <div class="col-6 col-md-4 col-xl"><div class="sched-mini-stat <?= $tone ?>">
                    <?= smsIcon($icon, ['aria-hidden' => 'true']) ?><strong><?= e($value) ?></strong>
                    <span><?= e($label) ?><?= $hint !== null ? '<small class="d-block">' . e($hint) . '</small>' : '' ?></span></div></div>
            <?php endforeach; ?>
        </div>

        <?php if ($c['conflict'] > 0): ?>
            <div class="alert alert-danger sched-alert d-flex flex-wrap align-items-center gap-2 py-2 mb-0" role="status">
                <?= smsIcon('ti-circle-x', ['aria-hidden' => 'true']) ?>
                <span><strong><?= (int) $c['conflict'] ?> student<?= $c['conflict'] === 1 ? ' has' : 's have' ?> a schedule conflict</strong>: two of their classes meet at the same time.</span>
                <button type="button" class="btn btn-link btn-sm p-0 sched-link" data-roster-show="conflict">Show <?= $c['conflict'] === 1 ? 'the student' : 'them' ?></button>
            </div>
        <?php endif; ?>
        <section class="card sched-card" aria-labelledby="sched-roster-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-roster-h"><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Section Roster · <?= e($code) ?>
                        <span class="sched-sub fw-normal"><?= e(schedTermLabel($term, true)) ?></span></h2>
                    <button type="button" class="btn btn-light btn-sm" data-export-csv="#schedRoster" data-filename="roster-<?= e($code) ?>.csv"
                            data-columns="Student No.|Student|Type|Subjects|In other sections|Schedule check">
                        <?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export
                    </button>
                </div>
                <div class="row g-2 mb-2" data-sched-list-filters="#schedRoster">
                    <div class="col-12 col-md-6">
                        <label class="form-label small mb-1" for="rSearch">Search</label>
                        <div class="sched-search">
                            <?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?>
                            <input type="search" class="form-control form-control-sm" id="rSearch" data-filter-search placeholder="Name or student number">
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="rType">Type</label>
                        <select class="form-select form-select-sm" id="rType" data-filter-key="type">
                            <option value="">All</option><option value="regular">Regular</option><option value="irregular">Irregular</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="rCheck">Check</label>
                        <select class="form-select form-select-sm" id="rCheck" data-filter-key="check">
                            <option value="">All</option><option value="ok">No conflict</option><option value="conflict">Conflict</option><option value="pending">Not scheduled yet</option>
                        </select>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table" id="schedRoster">
                        <thead><tr><th scope="col">Student No.</th><th scope="col">Student</th><th scope="col">Type</th><th scope="col">Load</th>
                            <th scope="col">Schedule Check</th><th scope="col" class="text-end">Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($roster['students'] as $i => $st):
                                $others = $st['other_sections'];
                                $elsewhere = count(array_filter($st['classes'], static fn(array $x): bool => $x['section'] !== $code));
                                $checkText = match ($st['check']) {
                                    'conflict' => count($st['clashes']) . ' conflict' . (count($st['clashes']) === 1 ? '' : 's'),
                                    'pending' => $st['unscheduled'] . ' not scheduled yet',
                                    default => 'No conflict',
                                }; ?>
                                <tr data-row-filter data-search="<?= e(strtolower($st['student_no'] . ' ' . $st['name'])) ?>" data-type="<?= e($st['type']) ?>" data-check="<?= e($st['check']) ?>"
                                    data-csv="<?= e((string) json_encode([$st['student_no'], $st['name'], ucfirst($st['type']), $st['subjects'], implode(', ', $others), $checkText], JSON_UNESCAPED_UNICODE)) ?>">
                                    <td class="sched-code"><?= e($st['student_no']) ?></td>
                                    <td><?= e($st['name']) ?></td>
                                    <td><span class="sched-type-badge is-<?= e($st['type']) ?>"><?= e(ucfirst($st['type'])) ?></span></td>
                                    <td class="text-nowrap"><?= (int) $st['subjects'] ?> subjects
                                        <?php if ($others): ?><small class="d-block text-muted"><?= $elsewhere ?> in <?= e(implode(', ', $others)) ?></small><?php endif; ?></td>
                                    <td><span class="sched-check-badge <?= ['conflict' => 'is-hard', 'pending' => 'is-none'][$st['check']] ?? 'is-ok' ?>"><?= e($checkText) ?></span></td>
                                    <td class="text-end">
                                        <span class="d-inline-flex gap-1">
                                            <button type="button" class="sched-icon-btn" data-student="<?= $i ?>" data-student-view="list" aria-label="Classes of <?= e($st['name']) ?>" title="Classes"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?></button>
                                            <button type="button" class="sched-icon-btn" data-student="<?= $i ?>" data-student-view="week" aria-label="Week schedule of <?= e($st['name']) ?>" title="Week schedule"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?></button>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="sched-empty"<?= $roster['students'] ? ' hidden' : '' ?>><td colspan="6" class="text-center text-muted py-3"><?= $roster['students'] ? 'No student matches the search or filters.' : 'No students are enrolled in this section yet.' ?></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="sched-table-foot">
                    <span>From the Enrollment module. A conflict means two of the student's classes meet at the same time.</span>
                    <span data-sched-count="#schedRoster" data-total="<?= count($roster['students']) ?>">Showing <?= count($roster['students']) ?> of <?= count($roster['students']) ?></span>
                </div>
            </div>
        </section>
    <?php endif; ?>
    </div><?php /* View Students */ ?>
    </div><?php /* tab-content */ ?>
<?php endif; ?>
</div>

<?php /* ================================================= MODALS */ ?>
<?php if ($canEditRows): ?>
<div class="modal fade" id="schedEditModal" tabindex="-1" aria-labelledby="schedEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" novalidate data-no-loader data-edit-form<?= $saves ? ' data-sched-post' : '' ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedEditTitle"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true', 'class' => 'text-primary']) ?> <span data-edit-title>Edit Assignment</span> · <?= e($code) ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('save_row') ?>
                <input type="hidden" name="section" value="<?= e($code) ?>"><input type="hidden" name="subject" value="" data-edit-subject-code>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eSubject">Subject</label>
                        <select class="form-select" id="eSubject" data-edit-subject-select></select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eTeacher">Teacher <span class="text-danger">*</span></label>
                        <select class="form-select" id="eTeacher" name="teacher_id" required></select>
                        <div class="form-text" data-teacher-note></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eRoom">Room <span class="text-danger">*</span></label>
                        <select class="form-select" id="eRoom" name="room" required></select>
                        <div class="form-text"><span data-room-note></span> <a href="#" class="sched-link" data-free-room-link target="_blank" rel="noopener">Find a free room <?= smsIcon('arrow-right', ['aria-hidden' => 'true']) ?></a></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="eBlock">Time Block <span class="text-danger">*</span></label>
                        <select class="form-select" id="eBlock" name="block" required></select>
                        <div class="form-text" data-block-note></div>
                    </div>
                </div>
                <div class="sched-livecheck mt-3" aria-live="polite">
                    <div class="sched-livecheck-head">Live Check</div>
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
                <button type="submit" class="btn btn-primary" data-edit-save><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> Save Now</button>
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
                    <div class="col-4"><div class="sched-mini-stat is-hard"><?= smsIcon('ti-circle-x', ['aria-hidden' => 'true']) ?><strong data-submit-hard>0</strong><span>Hard conflicts</span></div></div>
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

<?php if ($roster !== null): ?>
<div class="modal fade" id="schedStudentModal" tabindex="-1" aria-labelledby="schedStudentTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title h5 mb-0" id="schedStudentTitle" data-student-title>Student</h2>
                    <div class="small text-muted" data-student-sub></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="sched-seg sched-seg-sm mb-3" role="group" aria-label="Show">
                    <button type="button" class="sched-seg-btn" data-student-switch="list" aria-pressed="true"><?= smsIcon('ti-list', ['aria-hidden' => 'true']) ?> Classes</button>
                    <button type="button" class="sched-seg-btn" data-student-switch="week" aria-pressed="false"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> Week</button>
                </div>
                <div data-student-alerts></div>
                <div data-student-pane="list"></div>
                <div data-student-pane="week" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($section !== null && $isOfficer): ?>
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
<?php endif; ?>

<?php if ($job !== null): $teachers = schedTeachers(); ?>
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

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
