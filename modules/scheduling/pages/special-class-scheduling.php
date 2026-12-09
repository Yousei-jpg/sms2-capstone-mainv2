<?php
/**
 * SMS 2 - Class Schedule - Special Class Scheduling (P13, mockup p26)
 *
 * Petition, make-up, laboratory and irregular classes outside the regular
 * section rows. Every request uses a time block; it meets once on a date or
 * every week of the term.
 *   Staff (draft only): new request form with the live check, own requests;
 *     edits only while Draft or Returned, then Submit for Approval.
 *   Academic Officer (full): every request; can add one (e.g. a make-up class
 *     from the Substitute Tracker); decides submitted ones in the Approval Queue.
 *   Super Admin, Admin (view only): requests list and request detail.
 * ?request=ID opens a request. ?kind, ?subject, ?group, ?teacher prefill a new one.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Special Class Scheduling';
$activeModule = 'scheduling';
$activePage   = 'special-class-scheduling';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Special Class Scheduling', 'url' => null],
];
$pageBannerIcon = 'ti-star';
$pageBannerDescription = 'Petition, make-up, laboratory and irregular classes outside the regular section schedule.';

schedPreflight('special-class-scheduling');
schedHandlePost('special-class-scheduling', [
    'special_draft' => ['schedActSpecialDraft', ['full', 'draft']],
    'special_submit' => ['schedActSpecialSubmit', ['full', 'draft']],
]);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('special-class-scheduling');

$access = schedAccess('special-class-scheduling');
$isStaff = $access === 'draft';
$isOfficer = $access === 'full';
$me = schedCurrentStaffName();
$all = schedSpecialClasses();
$term = schedCurrentTerm();
$subjects = schedSubjects();
$teachers = schedTeachers();
$sections = schedSectionRows();

// Staff see their own requests (drafts included); everyone else sees requests that left Staff.
$list = array_values(array_filter($all, static fn(array $r): bool => $isStaff ? $r['encoder'] === $me : $r['status'] !== 'draft'));
usort($list, static fn(array $a, array $b): int => [$a['status'] === 'draft' ? 0 : 1, -strtotime((string) ($a['submitted_at'] ?? '2000-01-01'))]
    <=> [$b['status'] === 'draft' ? 0 : 1, -strtotime((string) ($b['submitted_at'] ?? '2000-01-01'))]);
$listIds = array_column($list, 'id');

$reqId = (int) ($_GET['request'] ?? 0);
$req = in_array($reqId, $listIds, true) ? $all[$reqId] : null;
$notFound = $reqId > 0 && $req === null;
if ($req === null && $access === 'view' && $list) {
    $req = $list[0];   // view-only roles always see a request's detail
}

// Which card the left column shows.
$editing = null;   // request being edited (Staff, Draft or Returned)
$showForm = false;
if ($isStaff) {
    if ($req && in_array($req['status'], ['draft', 'returned'], true)) {
        $editing = $req;
        $showForm = true;
    } elseif ($req === null) {
        $showForm = true;
    }
} elseif ($isOfficer && $req === null) {
    $showForm = true;
}

// Values of the form: the request being edited, or a new one (prefilled from the query).
$form = $editing ?? ['id' => null, 'kind' => 'petition', 'subject' => '', 'group' => '', 'students' => '', 'teacher_id' => 0,
                     'room' => '', 'block' => '', 'date' => null, 'reason' => '', 'attachment' => null, 'title' => ''];
if ($editing === null && $showForm) {
    $q = static fn(string $k): string => trim((string) ($_GET[$k] ?? ''));
    if (isset(SCHED_SPECIAL_KINDS[$q('kind')])) { $form['kind'] = $q('kind'); }
    if (isset($subjects[$q('subject')])) { $form['subject'] = $q('subject'); }
    if (isset($sections[$q('group')])) { $form['group'] = $q('group'); $form['students'] = (int) $sections[$q('group')]['max_students']; }
    if (isset($teachers[(int) $q('teacher')])) { $form['teacher_id'] = (int) $q('teacher'); }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q('missed'))) {
        $form['reason'] = 'Make-up for ' . ($form['subject'] ?: 'the class') . ($form['group'] ? ' · ' . $form['group'] : '')
            . ' missed on ' . date('D j M', strtotime($q('missed'))) . ' (teacher on leave, no substitute).';
    }
}
$formCheck = $showForm && $form['teacher_id'] && $form['block'] && $form['room'] && $form['subject']
    ? schedSpecialClassCheck($form, $form['id']) : null;

/** 'Sat 1:00 – 4:00 PM every week' / 'Sat 22 Aug 8:00 – 11:00 AM'. */
$meets = static fn(array $r): string => $r['date'] !== null
    ? 'Once · ' . date('D j M', strtotime($r['date'])) . ' · ' . schedTimeRange($r['start'], $r['end'])
    : 'Every ' . schedDaysShort($r['days']) . ' · ' . schedTimeRange($r['start'], $r['end']) . ' · until ' . date('j M', strtotime($term['classes_end'] ?? schedToday()));

// Data for the form's live check (special-class.js runs the same rules as schedSpecialClassCheck();
// with the database it also asks the server: checkUrl, live-check.php).
$liveData = null;
if ($showForm) {
    $absences = [];
    foreach (schedAbsences() as $a) { $absences[$a['teacher_id']][] = [$a['date'], $a['date_to']]; }
    $liveData = [
        'ownId' => $form['id'],
        'checkUrl' => schedUsesDatabase() ? schedModuleUrl('live-check.php') : null,
        'term' => ['start' => $term['classes_start'] ?? '', 'end' => $term['classes_end'] ?? ''],
        'bookings' => array_values(array_map(static fn(array $r): array => ['section' => $r['section'], 'subject' => $r['subject'], 'teacher_id' => $r['teacher_id'],
            'room' => $r['room'], 'days' => $r['days'], 'start' => $r['start'], 'end' => $r['end'], 'date' => null], schedScheduleRows())),
        'specials' => array_values(array_map(static fn(array $r): array => ['id' => $r['id'], 'section' => $r['group'], 'subject' => $r['subject'],
            'teacher_id' => $r['teacher_id'], 'room' => $r['room'], 'days' => $r['days'], 'start' => $r['start'], 'end' => $r['end'], 'date' => $r['date']],
            array_filter($all, static fn(array $r): bool => $r['status'] !== 'draft'))),
        'teachers' => array_values(array_map(static fn(array $t): array => ['id' => $t['id'], 'name' => $t['name'], 'subjects' => $t['subjects'],
            'load' => $t['load_units'], 'max' => $t['max_units'], 'availability' => $t['availability'],
            'duties' => schedFacultyDutyRows()[$t['id']] ?? [], 'leave' => $absences[$t['id']] ?? []], $teachers)),
        'rooms' => array_values(array_map(static fn(array $r): array => ['code' => $r['code'], 'type' => $r['room_type'], 'capacity' => $r['capacity'],
            'status' => $r['status'], 'until' => $r['unavailable_until']], schedRooms())),
        'blocks' => array_values(array_map(static fn(array $b): array => ['label' => $b['label'], 'days' => $b['days'], 'start' => $b['start_time'], 'end' => $b['end_time']],
            array_filter(schedTimeBlocks(), static fn(array $b): bool => (int) $b['is_active'] === 1))),
        'subjects' => array_map(static fn(array $s): array => ['name' => $s['name'], 'units' => $s['units'], 'roomType' => $s['room_type']], $subjects),
        'sections' => array_map(static fn(array $s): int => (int) $s['max_students'], $sections),
    ];
}
?>

<div class="sched-page">
<?php schedViewOnlyNotice('special-class-scheduling'); ?>
<?php if ($notFound): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span>That request was not found<?= $isStaff ? ' among your requests' : '' ?>.</span></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-xl-7">
    <?php if ($showForm): ?>
        <section class="card sched-card" aria-labelledby="sched-sc-form-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-sc-form-h"><?= smsIcon('ti-star', ['aria-hidden' => 'true']) ?>
                        <?= $editing ? 'Edit request · ' . e($editing['title']) : 'New special class' ?></h2>
                    <?php if ($editing): ?><?= schedRequestBadge($editing['status']) ?><?php endif; ?>
                </div>
                <?php if ($editing && $editing['status'] === 'returned'): ?>
                    <div class="sched-comment mb-3"><?= smsIcon('ti-message-circle', ['aria-hidden' => 'true']) ?>
                        <span><strong><?= e((string) $editing['reviewed_by']) ?></strong> returned it <?= e(schedWhen($editing['reviewed_at'])) ?>: “<?= e((string) $editing['review_comment']) ?>”</span></div>
                <?php endif; ?>
                <form method="post" novalidate data-no-loader data-special-form data-mode="<?= $isOfficer ? 'officer' : 'staff' ?>" enctype="multipart/form-data"<?= schedUsesDatabase() ? ' data-saves' : '' ?>>
                    <?= csrfField() ?>
                    <input type="hidden" name="request" value="<?= e((string) ($form['id'] ?? '')) ?>">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="scKind">Class type <span class="text-danger">*</span></label>
                            <select class="form-select" id="scKind" name="kind" required>
                                <?php foreach (SCHED_SPECIAL_KINDS as $k => $label): ?>
                                    <option value="<?= e($k) ?>" <?= $form['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="scSubject">Subject <span class="text-danger">*</span></label>
                            <select class="form-select" id="scSubject" name="subject" required>
                                <option value="">Choose a subject</option>
                                <?php foreach ($subjects as $code => $s): ?>
                                    <option value="<?= e($code) ?>" <?= $form['subject'] === $code ? 'selected' : '' ?>><?= e($code . ' · ' . $s['name'] . ' (' . $s['units'] . ' units)') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="scGroup">For</label>
                            <select class="form-select" id="scGroup" name="group">
                                <option value="" <?= !isset($sections[$form['group']]) ? 'selected' : '' ?>>No section (irregular students)</option>
                                <?php foreach ($sections as $code => $s): ?>
                                    <option value="<?= e($code) ?>" <?= $form['group'] === $code ? 'selected' : '' ?>><?= e($code . ' · ' . $s['max_students'] . ' students') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="scStudents">Students <span class="text-danger">*</span></label>
                            <input class="form-control" type="number" id="scStudents" name="students" min="1" max="200" required
                                   value="<?= (int) $form['students'] > 0 ? (int) $form['students'] : '' ?>" <?= isset($sections[$form['group']]) ? 'readonly' : '' ?>>
                            <div class="form-text" data-students-note><?= isset($sections[$form['group']]) ? 'The section\'s size' : 'Names go in the attached list' ?></div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="scTeacher">Teacher <span class="text-danger">*</span></label>
                            <select class="form-select" id="scTeacher" name="teacher" required>
                                <option value="">Choose a teacher</option>
                                <?php foreach ($teachers as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= (int) $form['teacher_id'] === $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" data-teacher-note></div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="scRoom">Room <span class="text-danger">*</span></label>
                            <select class="form-select" id="scRoom" name="room" required>
                                <option value="">Choose a room</option>
                                <?php foreach (schedRooms() as $r): ?>
                                    <option value="<?= e($r['code']) ?>" <?= $form['room'] === $r['code'] ? 'selected' : '' ?>><?= e($r['code'] . ' · ' . $r['room_type'] . ' · ' . $r['capacity'] . ' seats'
                                        . ($r['status'] === 'under_repair' ? ' · maintenance' . ($r['unavailable_until'] ? ' until ' . date('j M', strtotime($r['unavailable_until'])) : '') : '')
                                        . ($r['status'] === 'inactive' ? ' · inactive' : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text"><?= schedPageLink('room-availability-checker', 'Find a free room') ?></div>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="scMeets">Meets <span class="text-danger">*</span></label>
                            <select class="form-select" id="scMeets" name="meets">
                                <option value="weekly" <?= $form['date'] === null ? 'selected' : '' ?>>Every week</option>
                                <option value="once" <?= $form['date'] !== null ? 'selected' : '' ?>>Once, on a date</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-4" data-date-wrap <?= $form['date'] === null ? 'hidden' : '' ?>>
                            <label class="form-label" for="scDate">Date <span class="text-danger">*</span></label>
                            <input class="form-control" type="date" id="scDate" name="date" value="<?= e((string) $form['date']) ?>"
                                   min="<?= e($term['classes_start'] ?? '') ?>" max="<?= e($term['classes_end'] ?? '') ?>">
                        </div>
                        <div class="col-12 col-md-4" data-weeks-wrap <?= $form['date'] !== null ? 'hidden' : '' ?>>
                            <span class="form-label d-block">Dates</span>
                            <span class="form-control-plaintext"><?= $term ? e(date('j M', strtotime($term['classes_start'])) . ' – ' . date('j M', strtotime($term['classes_end']))) : '—' ?></span>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="scBlock">Time block <span class="text-danger">*</span></label>
                            <select class="form-select" id="scBlock" name="block" required>
                                <option value="">Choose a time</option>
                                <?php foreach (schedTimeBlocks() as $b):
                                    if ((int) $b['is_active'] !== 1) { continue; } ?>
                                    <option value="<?= e($b['label']) ?>" <?= $form['block'] === $b['label'] ? 'selected' : '' ?>><?= e($b['label'] . ' · ' . schedDaysShort($b['days']) . ' ' . schedTimeRange($b['start_time'], $b['end_time'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="scReason">Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="scReason" name="reason" rows="2" minlength="10" maxlength="500" required
                                      placeholder="Why this class is needed (petition, missed meeting, extra lab …)"><?= e((string) $form['reason']) ?></textarea>
                        </div>
                    </div>

                    <div class="sched-livecheck mt-3" aria-live="polite">
                        <div class="sched-livecheck-head">Live conflict check</div>
                        <ul data-live-check><?= $formCheck ? schedLiveCheckItems($formCheck['lines'])
                            : '<li class="is-info">' . smsIcon('ti-info-circle', ['aria-hidden' => 'true']) . '<span class="sched-lc-label">Waiting</span><span>Choose a subject, teacher, time block and room to run the check.</span></li>' ?></ul>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <label class="btn btn-light btn-sm mb-0" for="scFile"><?= smsIcon('ti-paperclip', ['aria-hidden' => 'true']) ?> <span data-file-name><?= e($form['attachment'] ?? 'Attach petition or memo') ?></span></label>
                        <input class="visually-hidden" type="file" id="scFile" name="attachment" accept=".pdf,.jpg,.jpeg,.png">
                        <span class="ms-auto"></span>
                        <button type="submit" class="btn btn-light" name="sched_action" value="special_draft"><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> Save Draft</button>
                        <button type="submit" class="btn btn-primary" name="sched_action" value="special_submit" data-submit-btn <?= $formCheck && $formCheck['hard'] > 0 ? 'disabled' : '' ?>>
                            <?= smsIcon($isOfficer ? 'ti-check' : 'ti-send', ['aria-hidden' => 'true']) ?> <?= $isOfficer ? 'Approve and add' : 'Submit for Approval' ?></button>
                    </div>
                    <p class="small text-muted mt-2 mb-0" data-block-note><?= $isOfficer
                        ? 'As the approver, your request is approved when you add it; the teacher and Staff are notified.'
                        : 'Submitting sends the request to the Approval Queue and notifies the Academic Officer. A hard conflict blocks submitting.' ?></p>
                </form>
            </div>
        </section>
    <?php elseif ($req): $check = schedSpecialClassCheck($req, $req['id']); ?>
        <section class="card sched-card" aria-labelledby="sched-sc-detail-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-sc-detail-h"><?= smsIcon('ti-file-description', ['aria-hidden' => 'true']) ?> Request detail</h2>
                    <?= schedRequestBadge($req['status']) ?>
                </div>
                <dl class="sched-dl">
                    <dt>Request</dt><dd><strong><?= e($req['title']) ?></strong> · <?= e($req['kind_label']) ?></dd>
                    <dt>For</dt><dd><?= e($req['group']) ?><?= str_ends_with($req['group'], 'students') ? '' : ' · ' . (int) $req['students'] . ' students' ?></dd>
                    <dt>Subject</dt><dd><?= e($req['subject'] . ' ' . $req['subject_name']) ?> · <?= (int) ($subjects[$req['subject']]['units'] ?? 0) ?> units</dd>
                    <dt>Teacher</dt><dd><?= e($req['teacher']) ?></dd>
                    <dt>Room</dt><dd><?= e($req['room']) ?></dd>
                    <dt>Meets</dt><dd><?= e($meets($req)) ?> (<?= e($req['block']) ?>)</dd>
                    <dt>Reason</dt><dd>“<?= e($req['reason']) ?>”</dd>
                    <?php if ($req['attachment']): ?><dt>Attached</dt><dd><?= smsIcon('ti-paperclip', ['aria-hidden' => 'true']) ?> <?= e($req['attachment']) ?></dd><?php endif; ?>
                    <dt>From</dt><dd><?= e($req['encoder']) ?><?= $req['submitted_at'] ? ' · submitted ' . e(schedWhen($req['submitted_at'])) : '' ?></dd>
                    <?php if (in_array($req['status'], ['returned', 'approved'], true) && $req['reviewed_by']): ?>
                        <dt><?= $req['status'] === 'returned' ? 'Returned' : 'Approved' ?></dt>
                        <dd><?= e(schedWhen($req['reviewed_at'])) ?> by <?= e((string) $req['reviewed_by']) ?><?php if ($req['review_comment']): ?><span class="d-block">“<?= e((string) $req['review_comment']) ?>”</span><?php endif; ?></dd>
                    <?php endif; ?>
                </dl>
                <div class="sched-livecheck mt-3">
                    <div class="sched-livecheck-head">Conflict check</div>
                    <ul><?= schedLiveCheckItems($check['lines']) ?></ul>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php if ($req['status'] === 'submitted'): ?>
                        <?= schedPageLink('approval-queue', $isOfficer ? 'Decide in the Approval Queue' : 'Open in the Approval Queue', 'btn btn-primary btn-sm', ['item' => 'sc-' . $req['id']]) ?>
                    <?php endif; ?>
                    <?php if ($isStaff && $req['status'] === 'submitted'): ?>
                        <?= schedPageLink('submitted-drafts', 'View in Submitted Drafts', 'btn btn-light btn-sm') ?>
                    <?php endif; ?>
                    <?php if ($isOfficer || $isStaff): ?>
                        <a class="btn btn-light btn-sm" href="<?= e((string) schedPageUrl('special-class-scheduling')) ?>"><?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> New special class</a>
                    <?php endif; ?>
                </div>
                <?php if ($isStaff && $req['status'] === 'submitted'): ?>
                    <p class="small text-muted mt-2 mb-0">Submitted requests can't be changed. If the Academic Officer returns it, you can edit it again.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php else: ?>
        <section class="card sched-card"><div class="card-body"><p class="text-muted mb-0">No special class requests yet.</p></div></section>
    <?php endif; ?>
    </div>

    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-sc-list-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-sc-list-h"><?= smsIcon('ti-list-details', ['aria-hidden' => 'true']) ?> <?= $isStaff ? 'My requests' : 'Requests' ?></h2>
                    <span class="sched-sub"><?= count($list) ?></span>
                </div>
                <?php if (!$list): ?>
                    <p class="text-muted mb-0"><?= $isStaff ? 'You have no special class requests yet.' : 'No requests have been submitted yet.' ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm sched-table submodule-table sched-table-click" id="schedRequests">
                            <thead><tr><th scope="col">Request</th><th scope="col">Type</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($list as $r):
                                    $open = ($editing['id'] ?? ($req['id'] ?? null)) === $r['id'];
                                    $url = (string) schedPageUrl('special-class-scheduling', ['request' => $r['id']]); ?>
                                    <tr class="<?= $open ? 'is-selected' : '' ?>">
                                        <td class="sched-code"><a href="<?= e($url) ?>" <?= $open ? 'aria-current="true"' : '' ?>><?= e($r['title']) ?></a>
                                            <small class="d-block text-muted"><?= e($r['group']) ?><?= $isStaff ? '' : ' · ' . e($r['encoder']) ?></small></td>
                                        <td class="text-nowrap"><?= e(str_replace(' class', '', $r['kind_label'])) ?></td>
                                        <td><?= schedRequestBadge($r['status']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mb-0"><?= $isStaff
                        ? 'Drafts and returned requests can be edited. The Academic Officer approves submitted requests.'
                        : ($isOfficer ? 'Drafts stay with Staff until they submit. Submitted requests are decided in the Approval Queue.' : 'The Academic Officer approves submitted requests.') ?></p>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
</div>

<?php if ($liveData): schedJsonData('schedSpecialData', $liveData); schedPageScript('special-class'); endif; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
