<?php
/**
 * SMS 2 - Class Schedule - Teacher Schedule Mapping (P12)
 *
 * Layout of 10 Dec 2026 (the user's mockups). No ?teacher: the faculty list (load against
 * the unit limit, classes, status) and a second tab with the subjects that have no teacher
 * yet and a suggested teacher for each. ?teacher=ID: one teacher, with Table View /
 * Calendar View of their classes (over their submitted availability) and the subjects
 * without a teacher that they could still take.
 *   Academic Officer (full): Assign, Auto-Assign (teachers only).
 *   Super Admin, Admin (view only).
 * GET: teacher (id), view (unassigned on the list; calendar on a teacher), dept (preselects
 * the Department filter).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Teacher Schedule Mapping';
$activeModule = 'scheduling';
$activePage   = 'teacher-schedule-mapping';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Teacher Schedule Mapping', 'url' => null],
];
$pageBannerIcon = 'ti-user-cog';
$pageBannerDescription = 'Balance teaching loads and match classes to teacher availability.';

schedPreflight('teacher-schedule-mapping');
schedHandlePost('teacher-schedule-mapping', [
    'assign_teacher' => 'schedActAssignTeacher',
    'auto_assign_teachers' => 'schedActAutoAssignTeachers',
]);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('teacher-schedule-mapping');

$isOfficer = schedCanEdit('teacher-schedule-mapping');
$term = schedCurrentTerm();
$teachers = schedTeachers();
$selfUrl = BASE_URL . '/modules/scheduling/pages/teacher-schedule-mapping.php';

// Each teacher's classes in the draft schedule.
$classesOf = [];
foreach (schedScheduleRows() as $r) {
    if ($r['teacher_id'] !== null) {
        $classesOf[$r['teacher_id']][] = $r;
    }
}
$suggest = schedUnassignedSuggestions();
$wanted = (int) ($_GET['teacher'] ?? 0);
$teacher = $wanted > 0 ? ($teachers[$wanted] ?? null) : null;
$notFound = isset($_GET['teacher']) && $teacher === null;

// Departments as filter keys (the names hold spaces; the list filter splits on them).
$departments = array_values(array_unique(array_column($teachers, 'department')));
sort($departments);
$deptKey = static fn(string $d): string => 'd' . (int) array_search($d, $departments, true);
$wantDept = (string) ($_GET['dept'] ?? '');
$overLimit = array_filter($teachers, static fn(array $t): bool => $t['load_units'] > $t['max_units']);
$p11 = static fn(string $section): ?string => schedPageUrl('section-assignment-tool', ['section' => $section]);

/** Initials avatar + name (+ a second line). */
$person = static fn(string $name, string $sub = ''): string =>
    '<span class="sched-person"><span class="sched-avatar" aria-hidden="true">' . e(schedInitials($name)) . '</span><span>'
    . '<span class="fw-semibold">' . e($name) . '</span>' . ($sub !== '' ? '<small class="d-block text-muted">' . e($sub) . '</small>' : '') . '</span></span>';

/** The load bar of a teacher: tone by status. */
$loadBar = static function (array $t): string {
    $tone = ['over' => 'over', 'full' => 'full', 'limited' => 'limited'][schedTeacherLoadStatus($t)[0]] ?? 'ok';
    $pct = min(100, round($t['load_units'] / max(1, $t['max_units']) * 100));
    return '<span class="sched-load-bar is-' . $tone . '" role="img" aria-label="' . (int) $t['load_units'] . ' of ' . (int) $t['max_units'] . ' units">'
        . '<span style="width: ' . $pct . '%"></span></span>';
};

/**
 * The Assign form of one subject without a teacher (Academic Officer): the teacher select
 * lists the active qualified teachers with their units now; $fixed = only this teacher.
 */
$assignForm = static function (array $g, ?int $fixed = null) use ($teachers): string {
    $what = $g['section'] . ' ' . $g['subject'];
    $html = '<form method="post" class="d-inline-flex align-items-center gap-1 sched-assign-form" ' . schedFormMode('Preview only: ' . $what
            . ' is not assigned yet. Assign keeps the time and room if the row has them, else picks free ones with the live check.') . '>'
        . csrfField() . schedActionField('assign_teacher')
        . '<input type="hidden" name="section" value="' . e($g['section']) . '"><input type="hidden" name="subject" value="' . e($g['subject']) . '">';
    if ($fixed !== null) {
        $t = $teachers[$fixed];
        $fits = $t['status'] === 'active' && $t['load_units'] + $g['units'] <= $t['max_units'];
        $why = $t['status'] !== 'active' ? $t['name'] . ' is not active' : $t['name'] . ' would have ' . ($t['load_units'] + $g['units']) . ' of ' . $t['max_units'] . ' units';
        return $html . '<input type="hidden" name="teacher_id" value="' . $fixed . '">'
            . '<button type="submit" class="btn btn-sm btn-outline-primary"' . ($fits ? '' : ' disabled title="' . e($why) . '"') . '>'
            . smsIcon('ti-user-plus', ['aria-hidden' => 'true']) . ' Assign</button></form>';
    }
    $opts = '';
    foreach ($g['qualified'] as $tid) {
        $t = $teachers[$tid];
        $left = $t['max_units'] - $t['load_units'];
        $opts .= '<option value="' . $tid . '"' . ($tid === $g['teacher_id'] ? ' selected' : '') . ($left < $g['units'] ? ' disabled' : '') . '>'
            . e(schedPlainName($t['name']) . ' · ' . $t['load_units'] . '/' . $t['max_units']) . '</option>';
    }
    $can = array_filter($g['qualified'], static fn(int $tid): bool => $teachers[$tid]['max_units'] - $teachers[$tid]['load_units'] >= $g['units']);
    if (!$can) {
        return '<span class="small text-muted">No teacher with units left</span>';
    }
    return $html . '<label class="visually-hidden" for="as-' . e($g['section'] . '-' . $g['subject']) . '">Teacher for ' . e($what) . '</label>'
        . '<select class="form-select form-select-sm" name="teacher_id" id="as-' . e($g['section'] . '-' . $g['subject']) . '">' . $opts . '</select>'
        . '<button type="submit" class="btn btn-sm btn-outline-primary">Assign</button></form>';
};
?>

<div class="sched-page">
<?php schedViewOnlyNotice('teacher-schedule-mapping'); ?>
<?php if ($notFound): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span>That teacher is not in the faculty list.</span></div>
<?php endif; ?>
<?php if ($overLimit && ($teacher === null || isset($overLimit[$teacher['id']]))): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
        <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span><?= count($overLimit) ?> teacher<?= count($overLimit) === 1 ? ' is' : 's are' ?> over the unit limit
            (<?= e(implode(', ', array_map(static fn(array $t): string => $t['name'] . ' ' . $t['load_units'] . '/' . $t['max_units'], $overLimit))) ?>).
            This blocks the publish check until it is fixed.</span>
    </div>
<?php endif; ?>

<?php if ($teacher === null): /* ================================================= THE LIST */
    $view = ($_GET['view'] ?? '') === 'unassigned' ? 'unassigned' : 'faculty';
    $statusCount = array_count_values(array_map(static fn(array $t): string => schedTeacherLoadStatus($t)[0], $teachers));
    $programsOf = schedTeacherPrograms();
    $programs = array_values(array_unique(array_merge(...array_values($programsOf ?: [[]]))));
    sort($programs);
    $suggested = count(array_filter($suggest, static fn(array $g): bool => $g['teacher_id'] !== null));
    $sectionProgram = array_column(schedSections(), 'program', 'code');
    // Subjects with a suggested teacher first, each group in section order.
    $suggestShown = array_merge(array_filter($suggest, static fn(array $g): bool => $g['teacher_id'] !== null),
                                array_filter($suggest, static fn(array $g): bool => $g['teacher_id'] === null));
    schedPageScript('teacher-mapping');
    ?>
    <div class="row g-3">
        <?php foreach ([
            ['ti-users', count($teachers), 'Faculty', 'is-info'],
            ['ti-circle-check', $statusCount['available'] ?? 0, 'Available', 'is-ok'],
            ['ti-gauge', ($statusCount['limited'] ?? 0) + ($statusCount['full'] ?? 0), 'Limited or full', 'is-soft'],
            ['ti-help-circle', count($suggest), 'Subjects without a teacher', 'is-primary'],
        ] as [$icon, $n, $label, $tone]): ?>
            <div class="col-6 col-lg-3"><div class="sched-mini-stat <?= $tone ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?><strong><?= (int) $n ?></strong><span><?= e($label) ?></span></div></div>
        <?php endforeach; ?>
    </div>

    <div class="sched-seg" role="tablist" aria-label="Teacher Schedule Mapping views" data-tab-param="view">
        <button type="button" class="sched-seg-btn<?= $view === 'faculty' ? ' active' : '' ?>" id="schedTabFaculty" role="tab" data-bs-toggle="tab" data-bs-target="#schedPaneFaculty"
                aria-controls="schedPaneFaculty" aria-selected="<?= $view === 'faculty' ? 'true' : 'false' ?>" data-tab-value=""><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Faculty Load</button>
        <button type="button" class="sched-seg-btn<?= $view === 'unassigned' ? ' active' : '' ?>" id="schedTabUnassigned" role="tab" data-bs-toggle="tab" data-bs-target="#schedPaneUnassigned"
                aria-controls="schedPaneUnassigned" aria-selected="<?= $view === 'unassigned' ? 'true' : 'false' ?>" data-tab-value="unassigned"><?= smsIcon('ti-user-question', ['aria-hidden' => 'true']) ?> Subjects Without a Teacher
            <span class="sched-count-pill"><?= count($suggest) ?></span></button>
    </div>

    <div class="tab-content">
    <div class="tab-pane fade<?= $view === 'faculty' ? ' show active' : '' ?>" id="schedPaneFaculty" role="tabpanel" aria-labelledby="schedTabFaculty" tabindex="0">
    <section class="card sched-card" aria-labelledby="sched-fac-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-fac-h"><?= smsIcon('ti-users', ['aria-hidden' => 'true']) ?> Faculty Load
                    <span class="sched-sub fw-normal"><?= e(schedTermLabel($term, true)) ?></span></h2>
            </div>
            <div class="sched-list-tools" data-sched-list-filters="#schedFacultyList">
                <div class="row g-2 mb-2">
                    <div class="col-6 col-md-4 col-xl-auto">
                        <label class="form-label small mb-1" for="fAy">Academic Year</label>
                        <select class="form-select form-select-sm" id="fAy" data-filter-key="ay">
                            <option value="<?= e((string) $term['academic_year']) ?>"><?= e(schedTermLabel($term, true)) ?></option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fDept">Department</label>
                        <select class="form-select form-select-sm" id="fDept" data-filter-key="dept">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $d): ?><option value="<?= $deptKey($d) ?>"<?= $d === $wantDept ? ' selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fType">Faculty</label>
                        <select class="form-select form-select-sm" id="fType" data-filter-key="type">
                            <option value="">All Faculty</option><option value="full_time">Full-time</option><option value="part_time">Part-time</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fProgram">Program</label>
                        <select class="form-select form-select-sm" id="fProgram" data-filter-key="program">
                            <option value="">All Programs</option>
                            <?php foreach ($programs as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl">
                        <label class="form-label small mb-1" for="fStatus">Status</label>
                        <select class="form-select form-select-sm" id="fStatus" data-filter-key="status">
                            <option value="">All Statuses</option>
                            <?php foreach (['available' => 'Available', 'limited' => 'Limited', 'full' => 'Full', 'over' => 'Over the limit', 'unavailable' => 'Unavailable'] as $k => $label): ?>
                                <option value="<?= $k ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-xl-auto">
                        <label class="form-label small mb-1" for="fMax">Max load</label>
                        <input type="text" class="form-control form-control-sm sched-max-load" id="fMax" readonly aria-describedby="fMaxHelp"
                               value="<?= (int) ($term['max_units_full_time'] ?? 24) ?> units">
                        <small class="text-muted d-block" id="fMaxHelp">part-time <?= (int) ($term['max_units_part_time'] ?? 12) ?> · set in Term Setup</small>
                    </div>
                </div>
                <div class="sched-search">
                    <?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?>
                    <input type="search" class="form-control" data-filter-search aria-label="Search faculty" placeholder="Search by name, employee number or department">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedFacultyList">
                    <thead><tr>
                        <th scope="col">Faculty Name</th><th scope="col">Department</th><th scope="col">Current Load</th><th scope="col">Maximum Load</th>
                        <th scope="col">Assigned Classes</th><th scope="col">Status</th><th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($teachers as $t):
                            $st = schedTeacherLoadStatus($t);
                            $mine = $classesOf[$t['id']] ?? [];
                            $url = $selfUrl . '?teacher=' . (int) $t['id'];
                            $search = strtolower($t['name'] . ' ' . $t['employee_no'] . ' ' . $t['department']); ?>
                            <tr data-row-filter data-search="<?= e($search) ?>" data-ay="<?= e((string) $term['academic_year']) ?>" data-dept="<?= $deptKey($t['department']) ?>"
                                data-type="<?= e($t['employment_type']) ?>" data-program="<?= e(implode(' ', $programsOf[$t['id']] ?? [])) ?>" data-status="<?= e($st[0]) ?>">
                                <td><a class="sched-person-link" href="<?= e($url) ?>"><?= $person($t['name'], $t['employee_no']) ?></a></td>
                                <td><?= e($t['department']) ?></td>
                                <td class="sched-load-cell"><?= $loadBar($t) ?><small class="d-block text-muted mt-1"><?= (int) $t['load_units'] ?> of <?= (int) $t['max_units'] ?> units</small></td>
                                <td class="text-nowrap"><?= (int) $t['max_units'] ?> units</td>
                                <td class="text-nowrap"><?= count($mine) ?> class<?= count($mine) === 1 ? '' : 'es' ?>
                                    <small class="d-block text-muted"><?= e(schedNum(schedContactHours($mine))) ?> h a week</small></td>
                                <td><?= schedStatusBadge($st[1]) ?></td>
                                <td class="text-end"><a class="sched-icon-btn" href="<?= e($url) ?>" title="View <?= e($t['name']) ?>" aria-label="View <?= e($t['name']) ?>"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="sched-empty"<?= $teachers ? ' hidden' : '' ?>><td colspan="7" class="text-center text-muted py-3">
                            <?= $teachers ? 'No teacher matches the search or filters.' : 'No teachers yet: they come from Faculty Management.' ?></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot">
                <span>Load = units of the term against the limit; classes and hours = the draft schedule. Open a teacher to see their week.</span>
                <span data-sched-count="#schedFacultyList" data-total="<?= count($teachers) ?>">Showing <?= count($teachers) ?> of <?= count($teachers) ?></span>
            </div>
        </div>
    </section>
    </div>

    <div class="tab-pane fade<?= $view === 'unassigned' ? ' show active' : '' ?>" id="schedPaneUnassigned" role="tabpanel" aria-labelledby="schedTabUnassigned" tabindex="0">
    <section class="card sched-card" aria-labelledby="sched-unas-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-unas-h"><?= smsIcon('ti-user-question', ['aria-hidden' => 'true']) ?> Subjects Without a Teacher
                    <span class="sched-sub fw-normal"><?= e(schedTermLabel($term, true)) ?></span></h2>
                <?php if ($isOfficer && $suggest): ?>
                    <form method="post" class="d-flex align-items-center gap-2" <?= schedFormMode('Preview only: the Auto-Assign job for teachers is not started yet.') ?>
                          data-sched-confirm="Start Auto-Assign (teachers only) for the subjects without a teacher in the chosen department? Nothing is saved until you accept the proposal.">
                        <?= csrfField() ?><?= schedActionField('auto_assign_teachers') ?>
                        <label class="visually-hidden" for="aaDept">Department for Auto-Assign</label>
                        <select class="form-select form-select-sm" name="dept" id="aaDept">
                            <?php foreach ($departments as $d): ?><option<?= $d === ($wantDept ?: 'College of Computer Studies') ? ' selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-light btn-sm sched-btn-soft text-nowrap"><?= smsIcon('ti-wand', ['aria-hidden' => 'true']) ?> Auto-Assign teachers</button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($suggest): ?>
                <p class="small text-muted mb-2"><?= $suggested ?> of <?= count($suggest) ?> subject<?= count($suggest) === 1 ? '' : 's' ?> can get a suggested teacher.
                    <?php if ($suggested < count($suggest)): ?>For the other <?= count($suggest) - $suggested ?>, every qualified teacher is full (or nobody is qualified): add a teacher or a qualification in Faculty Management.<?php endif; ?>
                    Suggestions count against each other, so nobody goes over the unit limit; the time and room are picked when you assign.</p>
            <?php endif; ?>
            <div class="sched-list-tools" data-sched-list-filters="#schedUnassignedList">
                <div class="row g-2 mb-2">
                    <div class="col-12 col-md">
                        <div class="sched-search">
                            <?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?>
                            <input type="search" class="form-control" data-filter-search aria-label="Search subjects without a teacher" placeholder="Search by section, subject or teacher">
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="visually-hidden" for="uProgram">Program</label>
                        <select class="form-select" id="uProgram" data-filter-key="program">
                            <option value="">All Programs</option>
                            <?php foreach (array_values(array_unique(array_map(static fn(array $g): string => $sectionProgram[$g['section']] ?? '', $suggest))) as $p): ?>
                                <option value="<?= e($p) ?>"><?= e($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="visually-hidden" for="uSuggest">Suggestion</label>
                        <select class="form-select" id="uSuggest" data-filter-key="suggest">
                            <option value="">All subjects</option><option value="yes">With a suggestion</option><option value="no">Nobody can take it</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedUnassignedList">
                    <thead><tr>
                        <th scope="col">Section</th><th scope="col">Subject</th><th scope="col">Suggested Teacher</th><th scope="col">Why</th>
                        <th scope="col">Load After</th><th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($suggestShown as $g):
                            $t = $g['teacher_id'] !== null ? $teachers[$g['teacher_id']] : null;
                            $search = strtolower($g['section'] . ' ' . $g['subject'] . ' ' . $g['name'] . ' ' . ($t['name'] ?? '')); ?>
                            <tr data-row-filter data-search="<?= e($search) ?>" data-program="<?= e($sectionProgram[$g['section']] ?? '') ?>" data-suggest="<?= $t ? 'yes' : 'no' ?>"
                                data-csv="<?= e(json_encode([$g['section'], $g['subject'] . ' ' . $g['name'], $t['name'] ?? '', $t ? ($g['basis'] === 'ai' ? 'Teacher match ' . $g['score'] . '%' : 'Lightest load') : $g['reason'], $t ? $g['load_after'] . '/' . $t['max_units'] : ''])) ?>">
                                <td class="sched-code"><?= e($g['section']) ?></td>
                                <td><span class="fw-semibold"><?= e($g['name']) ?></span><small class="d-block text-muted"><?= e($g['subject']) ?> · <?= (int) $g['units'] ?> units</small></td>
                                <td><?= $t ? '<a class="sched-person-link" href="' . e($selfUrl . '?teacher=' . (int) $t['id']) . '">' . $person($t['name']) . '</a>' : '<span class="text-muted">—</span>' ?></td>
                                <td class="sched-why"><?php if ($t && $g['basis'] === 'ai'): ?>
                                        <span class="sched-type-badge is-irregular">AI</span> Teacher match <?= (int) $g['score'] ?>%<small class="d-block text-muted">taught it <?= (int) $g['terms'] ?> term<?= (int) $g['terms'] === 1 ? '' : 's' ?> before</small>
                                    <?php elseif ($t): ?>
                                        Lightest load<small class="d-block text-muted"><?= (int) ($t['max_units'] - $t['load_units']) ?> units left now · qualified</small>
                                    <?php else: ?>
                                        <?php if (!$g['qualified']): ?>
                                            <span class="text-danger fw-semibold">Nobody is qualified</span><small class="d-block text-muted">add a qualification in Faculty Management</small>
                                        <?php else: ?>
                                            <span class="text-danger fw-semibold" title="<?= e($g['reason']) ?>">All <?= count($g['qualified']) ?> qualified teacher<?= count($g['qualified']) === 1 ? ' is' : 's are' ?> full</span>
                                            <small class="d-block text-muted" title="<?= e($g['reason']) ?>">counting the suggestions above</small>
                                        <?php endif; ?>
                                    <?php endif; ?></td>
                                <td class="text-nowrap"><?= $t ? (int) $g['load_after'] . ' / ' . (int) $t['max_units'] : '<span class="text-muted">—</span>' ?></td>
                                <td class="text-end">
                                    <span class="d-inline-flex align-items-center gap-1">
                                        <?php if ($isOfficer): ?><?= $assignForm($g) ?><?php endif; ?>
                                        <?php if ($u = $p11($g['section'])): ?>
                                            <a class="sched-icon-btn" href="<?= e($u) ?>" title="Open <?= e($g['section']) ?> in the Section Assignment Tool" aria-label="Open <?= e($g['section']) ?>"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?></a>
                                        <?php endif; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="sched-empty"<?= $suggest ? ' hidden' : '' ?>><td colspan="6" class="text-center text-muted py-3">
                            <?= $suggest ? 'No subject matches the search or filters.' : 'Every subject of the open term has a teacher.' ?></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot">
                <span><button type="button" class="btn btn-link btn-sm p-0 sched-link" data-export-csv="#schedUnassignedList" data-filename="subjects-without-a-teacher.csv"
                        data-columns="Section|Subject|Suggested teacher|Why|Load after"><?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export CSV</button></span>
                <span data-sched-count="#schedUnassignedList" data-total="<?= count($suggest) ?>">Showing <?= count($suggest) ?> of <?= count($suggest) ?></span>
            </div>
        </div>
    </section>
    </div>
    </div>

<?php else: /* ================================================= ONE TEACHER */
    $view = ($_GET['view'] ?? '') === 'calendar' ? 'calendar' : 'table';
    $tid = (int) $teacher['id'];
    $st = schedTeacherLoadStatus($teacher);
    $classes = $classesOf[$tid] ?? [];
    usort($classes, static fn(array $a, array $b): int => [min($a['days'] ?: [9]), $a['start'], $a['section']] <=> [min($b['days'] ?: [9]), $b['start'], $b['section']]);
    $listedUnits = array_sum(array_column($classes, 'units'));
    $canTake = array_filter($suggest, static fn(array $g): bool => in_array($g['subject'], $teacher['subjects'], true));
    $notOk = array_filter($classes, static fn(array $c): bool => schedRowCheck($c['id'])['status'] !== 'ok');
    $first = explode(' ', schedPlainName($teacher['name']))[0];
    schedPageScript('teacher-mapping');
    ?>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="sched-link small fw-semibold" href="<?= e($selfUrl) ?>"><?= smsIcon('ti-arrow-left', ['aria-hidden' => 'true']) ?> All faculty</a>
    </div>

    <section class="card sched-card" aria-label="<?= e($teacher['name']) ?>">
        <div class="card-body">
            <dl class="sched-sec-head mb-0">
                <div class="is-wide"><dt>Faculty</dt><dd><?= $person($teacher['name'], $teacher['employee_no']) ?></dd></div>
                <div class="is-wrap"><dt>Department</dt><dd><?= e($teacher['department']) ?></dd></div>
                <div><dt><?= smsIcon('ti-books', ['aria-hidden' => 'true']) ?> Assigned Classes</dt><dd><?= count($classes) ?> class<?= count($classes) === 1 ? '' : 'es' ?></dd></div>
                <div><dt>Max Load</dt><dd><?= (int) $teacher['max_units'] ?> units</dd></div>
                <div><dt><?= smsIcon('ti-gauge', ['aria-hidden' => 'true']) ?> Current Load</dt><dd><?= (int) $teacher['load_units'] ?> units<?= $loadBar($teacher) ?></dd></div>
                <div><dt><?= smsIcon('ti-clock', ['aria-hidden' => 'true']) ?> Weekly Hours</dt><dd><?= e(schedNum(schedContactHours($classes))) ?> hours</dd></div>
                <div><dt>Status</dt><dd><?= schedStatusBadge($st[1]) ?></dd></div>
            </dl>
        </div>
    </section>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="sched-seg" role="tablist" aria-label="Views of <?= e($teacher['name']) ?>'s classes" data-tab-param="view">
            <button type="button" class="sched-seg-btn<?= $view === 'table' ? ' active' : '' ?>" id="schedTabTable" role="tab" data-bs-toggle="tab" data-bs-target="#schedPaneTable"
                    aria-controls="schedPaneTable" aria-selected="<?= $view === 'table' ? 'true' : 'false' ?>" data-tab-value=""><?= smsIcon('ti-table', ['aria-hidden' => 'true']) ?> Table View</button>
            <button type="button" class="sched-seg-btn<?= $view === 'calendar' ? ' active' : '' ?>" id="schedTabCalendar" role="tab" data-bs-toggle="tab" data-bs-target="#schedPaneCalendar"
                    aria-controls="schedPaneCalendar" aria-selected="<?= $view === 'calendar' ? 'true' : 'false' ?>" data-tab-value="calendar"><?= smsIcon('ti-calendar-week', ['aria-hidden' => 'true']) ?> Calendar View</button>
        </div>
        <button type="button" class="btn btn-light border" data-export-csv="#schedClassList" data-filename="classes-<?= e(strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $teacher['name']))) ?>.csv"
                data-columns="Subject|Section|Day and time|Room|Units|Result"<?= $classes ? '' : ' disabled' ?>><?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export</button>
        <?php if ($notOk && ($cUrl = schedPageUrl('conflict-checker', ['teacher' => $tid]))): ?>
            <a class="btn btn-light border ms-auto" href="<?= e($cUrl) ?>"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?> View conflicts (<?= count($notOk) ?>)</a>
        <?php endif; ?>
    </div>

    <div class="tab-content">
    <div class="tab-pane fade<?= $view === 'table' ? ' show active' : '' ?>" id="schedPaneTable" role="tabpanel" aria-labelledby="schedTabTable" tabindex="0">
    <section class="card sched-card" aria-labelledby="sched-classes-h">
        <div class="card-body">
            <div class="sched-card-head"><h2 id="sched-classes-h"><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> Assigned Classes
                <span class="sched-sub fw-normal"><?= e(schedTermLabel($term, true)) ?> · draft</span></h2></div>
            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedClassList">
                    <thead><tr>
                        <th scope="col">Subject</th><th scope="col">Section</th><th scope="col">Day and Time</th><th scope="col">Room</th>
                        <th scope="col">Units</th><th scope="col">Result</th><th scope="col" class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($classes as $c):
                            $chk = schedRowCheck($c['id']);
                            $when = schedDaysShort($c['days']) . ' ' . schedTimeRange($c['start'], $c['end']); ?>
                            <tr data-csv="<?= e(json_encode([$c['subject'] . ' ' . $c['subject_name'], $c['section'], $when, $c['room'], (string) $c['units'],
                                    $chk['status'] === 'ok' ? 'No conflict' : ($chk['status'] === 'hard' ? 'Critical' : 'Warning') . ': ' . $chk['message']])) ?>">
                                <td><span class="fw-semibold"><?= e($c['subject_name']) ?></span><small class="d-block text-muted"><?= e($c['subject']) ?></small></td>
                                <td class="sched-code"><?= e($c['section']) ?></td>
                                <td class="text-nowrap"><?= e($when) ?></td>
                                <td><?= e($c['room']) ?></td>
                                <td><?= (int) $c['units'] ?></td>
                                <td><?= schedResultBadge($chk) ?></td>
                                <td class="text-end">
                                    <span class="d-inline-flex gap-1">
                                        <?php if ($u = $p11($c['section'])): ?>
                                            <a class="sched-icon-btn" href="<?= e($u) ?>" title="Open <?= e($c['section']) ?> in the Section Assignment Tool" aria-label="Open <?= e($c['section']) ?>"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?></a>
                                        <?php endif; ?>
                                        <button type="button" class="sched-icon-btn" data-show-class="<?= (int) $c['id'] ?>" title="Show in the calendar" aria-label="Show <?= e($c['subject'] . ' ' . $c['section']) ?> in the calendar"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?></button>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$classes): ?>
                            <tr class="sched-empty"><td colspan="7" class="text-center text-muted py-3"><?= e($teacher['name']) ?> has no class in the draft yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($classes && $listedUnits !== (int) $teacher['load_units']): ?>
                <p class="small text-muted mb-0 mt-2">The load counts all <?= (int) $teacher['load_units'] ?> units of the term; the classes listed are the <?= (int) $listedUnits ?> units in the sections of this draft.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="card sched-card" aria-labelledby="sched-take-h">
        <div class="card-body">
            <div class="sched-card-head"><h2 id="sched-take-h"><?= smsIcon('ti-user-plus', ['aria-hidden' => 'true']) ?> Subjects <?= e($first) ?> Can Take
                <span class="sched-sub fw-normal">no teacher yet · qualified</span></h2></div>
            <?php if (!$canTake): ?>
                <p class="small text-muted mb-0">No subject of <?= e($teacher['name']) ?>'s qualifications is waiting for a teacher.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table" id="schedCanTake">
                        <thead><tr><th scope="col">Section</th><th scope="col">Subject</th><th scope="col">Units</th><th scope="col">Suggested Teacher</th>
                            <?php if ($isOfficer): ?><th scope="col" class="text-end">Action</th><?php endif; ?></tr></thead>
                        <tbody>
                            <?php foreach ($canTake as $g): ?>
                                <tr>
                                    <td class="sched-code"><?= e($g['section']) ?></td>
                                    <td><span class="fw-semibold"><?= e($g['name']) ?></span><small class="d-block text-muted"><?= e($g['subject']) ?></small></td>
                                    <td><?= (int) $g['units'] ?></td>
                                    <td><?php if ($g['teacher_id'] === $tid): ?><span class="sched-check-badge is-ok"><?= smsIcon('ti-star', ['aria-hidden' => 'true']) ?> <?= e($first) ?></span>
                                        <?php elseif ($g['teacher_id'] !== null): ?><?= e($teachers[$g['teacher_id']]['name']) ?>
                                        <?php else: ?><span class="text-muted small">none: the qualified teachers' units go to other suggestions</span><?php endif; ?></td>
                                    <?php if ($isOfficer): ?><td class="text-end"><?= $assignForm($g, $tid) ?></td><?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php $leftNow = (int) ($teacher['max_units'] - $teacher['load_units']); ?>
                <p class="small text-muted mb-0"><?php if ($teacher['status'] !== 'active'): ?><?= e($teacher['name']) ?> is not active, so no class can be added.
                    <?php elseif ($leftNow < 0): ?><?= e($teacher['name']) ?> is <?= -$leftNow ?> unit<?= $leftNow === -1 ? '' : 's' ?> over the limit: no class can be added until the load goes down.
                    <?php elseif ($leftNow === 0): ?><?= e($teacher['name']) ?> is at the limit: no class can be added.
                    <?php else: ?>Assign keeps the row's time and room if it has them, else picks free ones with the live check (<?= $leftNow ?> unit<?= $leftNow === 1 ? '' : 's' ?> left now).<?php endif; ?></p>
            <?php endif; ?>
        </div>
    </section>
    </div>

    <div class="tab-pane fade<?= $view === 'calendar' ? ' show active' : '' ?>" id="schedPaneCalendar" role="tabpanel" aria-labelledby="schedTabCalendar" tabindex="0">
    <section class="card sched-card" aria-labelledby="sched-cal-h">
        <div class="card-body">
            <div class="sched-card-head"><h2 id="sched-cal-h"><?= smsIcon('ti-calendar-week', ['aria-hidden' => 'true']) ?> Weekly Classes
                <span class="sched-sub fw-normal"><?= e($teacher['availability_note']) ?></span></h2></div>
            <?php if (!$teacher['availability']): ?>
                <p class="small text-muted">Availability not submitted yet: no shading.</p>
            <?php endif; ?>
            <?php
            // Faculty Management duties are drawn on top of the teacher's own hours.
            $duties = array_map(static fn(array $d): array => [$d[0], $d[1], $d[2], 'duty'], schedFacultyDutyRows()[$tid] ?? []);
            schedRenderWeekGrid($classes, array_merge($teacher['availability'], $duties), 'Weekly classes of ' . $teacher['name'],
                static fn(array $c): string => $c['section'] . ' · ' . $c['room'],
                static fn(array $c): string => schedRowCheck($c['id'])['status']); ?>
            <div class="sched-legend mt-2">
                <span><i class="sched-avail-key is-preferred"></i>Preferred</span>
                <span><i class="sched-avail-key is-available"></i>Available</span>
                <span><i class="sched-avail-key is-prefer_not"></i>Prefer not</span>
                <span><i class="sched-avail-key is-unavailable"></i>Not available</span>
                <?php if ($duties): ?><span><i class="sched-avail-key is-duty"></i>Duty (Faculty Management)</span><?php endif; ?>
                <span><i class="sched-avail-key is-class-hard"></i>Class with a hard conflict</span>
            </div>
            <p class="small text-muted mb-0 mt-1">The Table View lists the same classes.</p>
        </div>
    </section>
    </div>
    </div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
