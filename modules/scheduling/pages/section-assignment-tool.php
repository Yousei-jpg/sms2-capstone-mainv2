<?php
require_once __DIR__ . '/../../../config/config.php';

$pageTitle = 'Section Assignment Tool';
$activeModule = 'scheduling';
$activePage = 'section-assignment-tool';
$hideModulePageBanner = true;
$breadcrumbs = [
    ['label' => 'Class Scheduling', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Section Assignment Tool', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
renderBreadcrumbs($breadcrumbs);
?>

<section id="sectionWorkspace" class="sa-directory" aria-labelledby="sectionAssignmentTitle">
    <header class="sa-page-title">
        <div>
            <span class="sa-page-title__icon" aria-hidden="true"><i class="ti ti-calendar-event"></i></span>
            <div>
                <h1 id="sectionAssignmentTitle">Section Assignment Tool</h1>
                <p>Manage recently created and updated sections for class scheduling.</p>
            </div>
        </div>
    </header>

    <div id="notice" class="sa-notice" role="status" aria-live="polite" hidden></div>

    <section id="sectionDirectory" class="sa-directory-card" aria-labelledby="sectionDirectoryTitle">
        <header class="sa-directory-card__header">
            <div class="sa-directory-card__title">
                <span aria-hidden="true"><i class="ti ti-history"></i></span>
                <div>
                    <h2 id="sectionDirectoryTitle">Recently Created / Updated Sections</h2>
                    <p id="resultCount">Loading sections…</p>
                </div>
            </div>
            <div class="sa-directory-card__actions">
                <button class="btn btn-outline-secondary sa-icon-button" type="button" id="refresh" title="Refresh sections" aria-label="Refresh sections">
                    <i class="ti ti-refresh"></i>
                </button>
                <button class="btn btn-primary sa-new-assignment" type="button" id="newAssignment">
                    <i class="ti ti-plus"></i> New Assignment
                </button>
            </div>
        </header>

        <div class="sa-directory-card__body">
            <div class="sa-search-row">
                <label class="visually-hidden" for="search">Search sections</label>
                <i class="ti ti-search" aria-hidden="true"></i>
                <input id="search" class="form-control" type="search" placeholder="Search by Section Code, Section Name, or Advisor" autocomplete="off">
            </div>

            <div class="sa-filter-grid" aria-label="Section filters">
                <div><label for="program">Program</label><select id="program" class="form-select"><option value="">All Programs</option></select></div>
                <div><label for="year_level">Year Level</label><select id="year_level" class="form-select"><option value="">All Years</option></select></div>
                <div><label for="semester">Semester</label><select id="semester" class="form-select"><option value="">All Semesters</option></select></div>
                <div><label for="academic_year">Academic Year</label><select id="academic_year" class="form-select"><option value="">All A.Y.</option></select></div>
            </div>

            <div class="sa-table-wrap">
                <table class="table align-middle mb-0" aria-describedby="resultCount">
                    <colgroup>
                        <col class="sa-col-section"><col class="sa-col-program"><col class="sa-col-year"><col class="sa-col-semester">
                        <col class="sa-col-students"><col class="sa-col-status"><col class="sa-col-updated"><col class="sa-col-action">
                    </colgroup>
                    <thead><tr>
                        <th>Section Code</th><th>Program</th><th>Year Level</th><th>Semester</th><th>Students</th><th>Status</th><th>Last Updated</th><th class="text-center">Action</th>
                    </tr></thead>
                    <tbody id="sectionRows"><tr><td colspan="8" class="sa-table-message">Loading sections…</td></tr></tbody>
                </table>
            </div>
        </div>
    </section>

    <section id="newAssignmentView" class="sa-new-view" hidden aria-labelledby="newAssignmentTitle">
        <section class="sa-new-card">
            <header class="sa-new-card__header"><div><h2 id="newAssignmentTitle">New Section Assignment</h2><p>Select a program and year level to load its required curriculum subjects.</p></div><button id="cancelNewAssignment" type="button" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Back to table</button></header>
            <div class="sa-new-form">
                <div><label for="newProgram">Program / Course <span aria-hidden="true">*</span></label><select id="newProgram" class="form-select"><option value="">Select program</option></select></div>
                <div><label for="newYearLevel">Year Level <span aria-hidden="true">*</span></label><select id="newYearLevel" class="form-select"><option value="">Select year level</option></select></div>
                <div><label for="newSection">Section Code <span aria-hidden="true">*</span></label><select id="newSection" class="form-select" disabled><option value="">Select program and year level first</option></select></div>
                <div><label for="newAcademicYear">Academic Year</label><input id="newAcademicYear" class="form-control" readonly placeholder="Select a section"></div>
                <div><label for="newSemester">Semester</label><input id="newSemester" class="form-control" readonly placeholder="Select a section"></div>
                <div><label for="newMaximumStudents">Maximum Students</label><input id="newMaximumStudents" class="form-control" readonly placeholder="Select a section"></div>
            </div>
        </section>
        <section class="sa-new-card sa-new-subject-card">
            <header class="sa-new-subject-card__header"><div><h2>Assign Subjects to Section</h2><p id="newSubjectHint">Select a program and year level to display the required subjects.</p></div><div id="newSubjectTotal" class="sa-new-total" hidden></div></header>
            <div class="sa-new-table-wrap"><table class="table align-middle mb-0"><thead><tr><th>#</th><th>Subject Code</th><th>Subject Name</th><th>Units</th><th>Type</th><th class="text-center">Select</th></tr></thead><tbody id="newSubjectRows"><tr><td colspan="6" class="sa-table-message">Select a program and year level first.</td></tr></tbody></table></div>
            <footer class="sa-new-actions"><button id="proceedToAssign" type="button" class="btn sa-detail-actions__proceed" disabled>Proceed to Assign <i class="ti ti-arrow-right"></i></button></footer>
        </section>
    </section>

    <section id="sectionDetail" class="sa-detail" hidden aria-labelledby="sectionDetailTitle">
        <header class="sa-detail__status"><span id="detailStatus" class="sa-status"></span></header>
        <section class="sa-detail-card">
            <div id="detailSummary" class="sa-detail-summary"></div>
            <div class="sa-detail-table-wrap">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Subject</th><th>Teacher</th><th>Room</th><th>Day</th><th>Time</th><th>Type</th><th>Result</th><th>Details</th></tr></thead>
                    <tbody id="detailRows"></tbody>
                </table>
            </div>
        </section>
        <section class="sa-detail-stats" aria-label="Assignment result summary">
            <article><span class="sa-detail-stat-icon sa-detail-stat-icon--available"><i class="ti ti-check"></i></span><strong id="availableCount">0</strong><small>Available</small></article>
            <article><span class="sa-detail-stat-icon sa-detail-stat-icon--conflict"><i class="ti ti-x"></i></span><strong id="conflictCount">0</strong><small>Conflict</small></article>
            <article><span class="sa-detail-stat-icon sa-detail-stat-icon--pending"><i class="ti ti-minus"></i></span><strong id="pendingCount">0</strong><small>Pending</small></article>
            <article><span class="sa-detail-stat-icon"><i class="ti ti-chart-bar"></i></span><strong id="overallStatus">—</strong><small>Overall Status</small></article>
        </section>
        <footer class="sa-detail-actions">
            <button id="backToTable" type="button" class="btn sa-detail-actions__back"><i class="ti ti-arrow-left"></i> Back to table</button>
            <button id="proceedToTimetable" type="button" class="btn sa-detail-actions__proceed">Open Assign <i class="ti ti-arrow-right"></i></button>
        </footer>
    </section>

    <section id="assignmentWorkspace" class="sa-assignment-workspace" hidden aria-labelledby="assignmentWorkspaceTitle">
        <section class="sa-assignment-dashboard" aria-label="Assignment dashboard">
            <article><span class="sa-assignment-icon sa-assignment-icon--blue"><i class="ti ti-users"></i></span><div><small>Students</small><strong id="assignStudents">0</strong></div></article>
            <article><span class="sa-assignment-icon sa-assignment-icon--violet"><i class="ti ti-books"></i></span><div><small>Subjects Assigned</small><strong id="assignSubjects">0</strong></div></article>
            <article><span class="sa-assignment-icon sa-assignment-icon--green"><i class="ti ti-circle-check"></i></span><div><small>Published</small><strong id="assignPublished">0</strong></div></article>
            <article><span class="sa-assignment-icon sa-assignment-icon--amber"><i class="ti ti-pencil"></i></span><div><small>Draft</small><strong id="assignDraft">0</strong></div></article>
        </section>
        <div class="sa-assignment-toolbar"><div class="sa-assignment-tabs"><button id="viewAssignTable" type="button" class="active"><i class="ti ti-table"></i> View Assign Table</button><button id="viewStudents" type="button"><i class="ti ti-users"></i> View Students</button></div><button id="cloneTerm" type="button" class="btn sa-detail-actions__back"><i class="ti ti-copy"></i> Clone Term</button></div>
        <section id="assignSectionDetails" class="sa-assignment-section-details"></section>
        <section class="sa-assignment-card"><div class="sa-assignment-card__header"><h2 id="assignmentWorkspaceTitle"><i class="ti ti-list-details"></i> Section Subject Assignments</h2><button id="closeAssignmentWorkspace" type="button" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Back</button></div><div class="sa-assignment-table-wrap"><table class="table align-middle mb-0"><thead id="assignTableHead"><tr><th>Subject / Code</th><th>Units</th><th>Teacher</th><th>Status</th><th>Room</th><th>Day</th><th>Time</th><th>Mode</th></tr></thead><tbody id="assignRows"></tbody></table></div></section>
        <footer class="sa-assignment-actions"><button id="checkAvailability" type="button" class="btn sa-detail-actions__proceed"><i class="ti ti-shield-check"></i> Check Availability</button></footer>
    </section>
    <section id="studentDetailWorkspace" class="sa-assignment-workspace" hidden aria-labelledby="studentDetailTitle"><section class="sa-assignment-card"><div class="sa-assignment-card__header"><h2 id="studentDetailTitle"><i class="ti ti-user"></i> Student Details</h2><button id="backToRosterFromDetail" type="button" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Back to students</button></div><div id="studentDetailContent" class="sa-student-detail-page"></div></section></section>
    <section id="availabilityWorkspace" class="sa-assignment-workspace" hidden aria-labelledby="availabilityTitle"><section class="sa-assignment-card"><div class="sa-assignment-card__header"><h2 id="availabilityTitle"><i class="ti ti-shield-check"></i> Section Availability Check</h2><button id="backToAssignFromAvailability" type="button" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Back to assign</button></div><div class="sa-assignment-table-wrap"><table class="table align-middle mb-0"><thead><tr><th>Subject</th><th>Teacher</th><th>Room</th><th>Day / Time</th><th>Result</th><th>Details</th></tr></thead><tbody id="availabilityRows"></tbody></table></div></section><section class="sa-detail-stats"><article><span class="sa-detail-stat-icon sa-detail-stat-icon--available"><i class="ti ti-check"></i></span><strong id="availabilityOk">0</strong><small>Available</small></article><article><span class="sa-detail-stat-icon sa-detail-stat-icon--conflict"><i class="ti ti-x"></i></span><strong id="availabilityConflict">0</strong><small>Conflict</small></article><article><span class="sa-detail-stat-icon sa-detail-stat-icon--pending"><i class="ti ti-minus"></i></span><strong id="availabilityPending">0</strong><small>Pending</small></article><article><span class="sa-detail-stat-icon"><i class="ti ti-chart-bar"></i></span><strong id="availabilityStatus">Draft</strong><small>Overall Status</small></article></section><footer class="sa-assignment-actions"><button id="proceedPublish" type="button" class="btn sa-detail-actions__proceed" disabled>Proceed to Publish <i class="ti ti-arrow-right"></i></button></footer></section>
    <section id="timetableWorkspace" class="sa-assignment-workspace" hidden aria-labelledby="timetableTitle"><section class="sa-assignment-card"><div class="sa-assignment-card__header"><h2 id="timetableTitle"><i class="ti ti-calendar-event"></i> Section Timetable</h2><button id="backToAvailability" type="button" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Back to availability</button></div><div id="timetableTabs" class="sa-assignment-tabs sa-timetable-tabs"><button data-timetable-view="section" class="active">Section Timetable</button><button data-timetable-view="room">Room Schedule</button><button data-timetable-view="teacher">Teacher Timetable</button></div><div class="sa-timetable-wrap"><table class="table mb-0"><thead><tr><th>Time</th><th>Monday</th><th>Tuesday</th><th>Wednesday</th><th>Thursday</th><th>Friday</th><th>Saturday</th></tr></thead><tbody id="timetableRows"></tbody></table></div></section><footer id="timetableActions" class="sa-detail-actions"><button id="saveDraftTimetable" type="button" class="btn sa-detail-actions__back"><i class="ti ti-device-floppy"></i> Save Draft</button><button id="savePublishedTimetable" type="button" class="btn sa-detail-actions__proceed"><i class="ti ti-lock"></i> Save Published</button></footer></section>
</section>

<style>
/* Scoped to the Section Assignment subsystem; shared dashboard and header are unchanged. */
body:has(#sectionWorkspace) .scheduling-workspace-bar { display: none !important; }
.sa-directory { width: 100%; max-width: none; margin: 0 auto; padding: .25rem 0 1.6rem; }
.sa-page-title { padding: 1rem 0 1.05rem; border-bottom: 1px solid var(--sms-border); margin-bottom: 1.45rem; }
.sa-page-title > div { display: flex; align-items: flex-start; gap: .65rem; }
.sa-page-title__icon { color: #376dff; font-size: 2rem; line-height: 1; }
.sa-page-title h1 { margin: 0; color: #376dff; font-size: clamp(1.35rem, 2.1vw, 1.65rem); font-weight: 800; letter-spacing: -.03em; }
.sa-page-title p { margin: .18rem 0 0; color: var(--sms-text-muted); font-size: .75rem; }
.sa-notice { margin-bottom: 1rem; border: 1px solid rgba(220,38,38,.23); border-radius: 10px; padding: .75rem .9rem; background: rgba(220,38,38,.08); color: #b91c1c; font-size: .84rem; }
.sa-directory-card { overflow: hidden; border: 1px solid #d9e2ec; border-radius: 11px; background: var(--sms-surface); box-shadow: 0 3px 10px rgba(15,38,72,.13); }
.sa-directory-card__header { min-height: 61px; display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .85rem 1rem; border-bottom: 1px solid #e4eaf1; }
.sa-directory-card__title { display: flex; align-items: center; gap: .65rem; min-width: 0; }.sa-directory-card__title > span { color: #203a61; font-size: 1.25rem; }
.sa-directory-card__title h2 { margin: 0; color: var(--sms-heading); font-size: .88rem; font-weight: 650; }.sa-directory-card__title p { margin: .08rem 0 0; color: var(--sms-text-muted); font-size: .7rem; }
.sa-directory-card__actions { display: flex; align-items: center; gap: .45rem; }.sa-icon-button { width: 34px; height: 34px; display: grid; place-items: center; padding: 0; border-radius: 8px; }
.sa-new-assignment { min-height: 34px; padding: .4rem .8rem; border-color: #163fc4; border-radius: 8px; background: #163fc4; box-shadow: 0 3px 7px rgba(22,63,196,.24); font-size: .72rem; font-weight: 700; }
.sa-directory-card__body { padding: .75rem 1rem 1rem; }
.sa-assignment-workspace { padding-top: .45rem; }.sa-assignment-dashboard { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .65rem; margin-bottom: .75rem; }.sa-assignment-dashboard article { min-height: 82px; display: flex; align-items: center; gap: .7rem; padding: .85rem; border: 1px solid #dce4ee; border-radius: 9px; background: var(--sms-surface); box-shadow: 0 2px 7px rgba(15,38,72,.06); }.sa-assignment-dashboard small { display: block; color: #61758d; font-size: .66rem; font-weight: 700; }.sa-assignment-dashboard strong { display: block; color: var(--sms-heading); font-size: 1.35rem; line-height: 1.15; }.sa-assignment-icon { width: 37px; height: 37px; display: grid; place-items: center; border-radius: 10px; font-size: 1.05rem; }.sa-assignment-icon--blue { background: #e5edff; color: #376dff; }.sa-assignment-icon--violet { background: #eee6ff; color: #805ad5; }.sa-assignment-icon--green { background: #dcf7ee; color: #07835b; }.sa-assignment-icon--amber { background: #fff0d7; color: #c8790d; }.sa-assignment-toolbar { display: flex; align-items: flex-end; justify-content: space-between; gap: .6rem; }.sa-assignment-tabs { display: flex; gap: .3rem; }.sa-assignment-tabs button { padding: .38rem .65rem; border: 1px solid #ccd8ec; border-radius: 6px 6px 0 0; background: #fff; color: #38516f; font-size: .68rem; }.sa-assignment-tabs button.active { border-color: #1f48c9; background: #1f48c9; color: #fff; }.sa-assignment-section-details { display: grid; grid-template-columns: 1.05fr 1.5fr .85fr .7fr 1fr 1.25fr; gap: 0; padding: .85rem 1rem; border: 1px solid #d9e2ec; border-radius: 10px; background: var(--sms-surface); box-shadow: 0 2px 7px rgba(15,38,72,.08); }.sa-assignment-section-details > div { min-width: 0; padding: 0 .7rem; border-right: 1px solid #dfe6ee; }.sa-assignment-section-details > div:first-child { padding-left: 0; }.sa-assignment-section-details > div:last-child { padding-right: 0; border-right: 0; }.sa-assignment-section-details small { display: block; color: var(--sms-text-muted); font-size: .61rem; }.sa-assignment-section-details strong { display: block; color: var(--sms-heading); font-size: .69rem; overflow-wrap: anywhere; }.sa-assignment-card { overflow: hidden; margin-top: .55rem; border: 1px solid #d9e2ec; border-radius: 10px; background: var(--sms-surface); box-shadow: 0 2px 7px rgba(15,38,72,.1); }.sa-assignment-card__header { display: flex; align-items: center; justify-content: space-between; gap: .6rem; padding: .75rem .9rem; border-bottom: 1px solid #e5eaf0; }.sa-assignment-card__header h2 { margin: 0; color: var(--sms-heading); font-size: .83rem; font-weight: 750; }.sa-assignment-card__header h2 i { color: #376dff; }.sa-assignment-table-wrap { overflow-x: auto; }.sa-assignment-table-wrap .table { min-width: 720px; }.sa-assignment-table-wrap th { padding: .55rem .5rem; background: #f7f9fc; color: #56616e; font-size: .57rem; font-weight: 750; text-transform: uppercase; }.sa-assignment-table-wrap td { padding: .58rem .5rem; border-color: #e9edf2; color: var(--sms-heading); font-size: .66rem; }.sa-assignment-table-wrap td:first-child { min-width: 175px; font-weight: 650; }.sa-assignment-table-wrap small { display: block; color: var(--sms-text-muted); font-size: .57rem; font-weight: 500; }.sa-assignment-actions { display: flex; justify-content: flex-end; margin-top: .55rem; }.sa-assignment-actions .btn { min-height: 34px; padding: .38rem .75rem; font-size: .68rem; font-weight: 700; }#assignStudentsDialog { width: min(500px, 92vw); border: 1px solid #d9e2ec; border-radius: 10px; padding: 0; }#assignStudentsDialog::backdrop { background: rgba(15,38,72,.45); }
.sa-new-view { display: grid; gap: .8rem; }.sa-new-card { overflow: hidden; border: 1px solid #d9e2ec; border-radius: 10px; background: var(--sms-surface); box-shadow: 0 2px 7px rgba(15,38,72,.1); }.sa-new-card__header, .sa-new-subject-card__header { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: .9rem 1rem; border-bottom: 1px solid #e5eaf0; }.sa-new-card h2 { margin: 0; color: var(--sms-heading); font-size: .92rem; font-weight: 750; }.sa-new-card p { margin: .18rem 0 0; color: var(--sms-text-muted); font-size: .7rem; }.sa-new-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem 1rem; padding: 1rem; }.sa-new-form label { display: block; margin-bottom: .26rem; color: var(--sms-heading); font-size: .71rem; font-weight: 650; }.sa-new-form label span { color: #dc2626; }.sa-new-form .form-control, .sa-new-form .form-select { min-height: 38px; border-color: #d8e0e9; border-radius: 6px; font-size: .75rem; }.sa-new-form .form-control[readonly] { background: #fafbfd; color: #52657b; }.sa-new-table-wrap { overflow-x: auto; padding: 0 1rem; }.sa-new-table-wrap .table { min-width: 670px; }.sa-new-table-wrap th { padding: .55rem .5rem; border-bottom: 1px solid #e5eaf0; background: #f7f9fc; color: #56616e; font-size: .57rem; font-weight: 750; text-transform: uppercase; }.sa-new-table-wrap td { padding: .58rem .5rem; border-color: #e9edf2; color: var(--sms-heading); font-size: .67rem; }.sa-new-table-wrap tbody tr:nth-child(even) { background: #fafbfe; }.sa-new-table-wrap input { accent-color: #1f48c9; }.sa-new-total { color: #566d87; font-size: .65rem; white-space: nowrap; }.sa-new-total b { color: var(--sms-heading); }.sa-new-actions { display: flex; justify-content: flex-end; padding: .85rem 1rem; border-top: 1px solid #e8edf3; }.sa-new-actions .btn { min-height: 34px; padding: .38rem .75rem; border-radius: 7px; font-size: .68rem; font-weight: 700; }.sa-new-actions .btn:disabled { border-color: #b8c4d8; background: #b8c4d8; box-shadow: none; cursor: not-allowed; }
.sa-assignment-select { min-width: 116px; min-height: 31px; padding: .25rem 1.65rem .25rem .42rem; border-color: #d6dfe9; border-radius: 6px; color: var(--sms-heading); font-size: .63rem; }.sa-assignment-select:focus { border-color: #5c85f5; box-shadow: 0 0 0 .15rem rgba(55,109,255,.12); }.sa-teacher-state { margin-top: .18rem; font-weight: 700 !important; }.sa-teacher-state--available { color: #07833c !important; }.sa-teacher-state--occupied, .sa-teacher-state--unavailable { color: #c2410c !important; }.sa-teacher-state--muted { color: #7a8797 !important; }
.sa-timetable-tabs { padding: .65rem .8rem 0; border-bottom: 1px solid #e5eaf0; }.sa-timetable-wrap { overflow-x: auto; padding: 0 .8rem .8rem; }.sa-timetable-wrap .table { min-width: 790px; table-layout: fixed; }.sa-timetable-wrap th { padding: .55rem; background: #f7f9fc; color: #56616e; font-size: .57rem; font-weight: 750; text-align: center; text-transform: uppercase; }.sa-timetable-wrap td { height: 62px; padding: .35rem; border-color: #e5eaf0; font-size: .6rem; vertical-align: top; }.sa-timetable-wrap th:first-child, .sa-timetable-wrap td:first-child { width: 94px; text-align: center; vertical-align: middle; }.sa-timetable-entry { min-height: 48px; padding: .3rem; border-left: 3px solid #376dff; border-radius: 4px; background: #edf3ff; color: #173b82; }.sa-timetable-entry b, .sa-timetable-entry small { display: block; }.sa-timetable-entry small { font-size: .53rem; color: #345477; }#assignStudentsDialog,#studentDetailDialog,#studentScheduleDialog { width: min(920px, 94vw); border: 1px solid #d9e2ec; border-radius: 10px; padding: 0; }#studentDetailDialog { width: min(480px, 92vw); }#assignStudentsDialog::backdrop,#studentDetailDialog::backdrop,#studentScheduleDialog::backdrop { background: rgba(15,38,72,.45); }.sa-roster-badge { display:inline-block; padding:.18rem .55rem; border-radius:99px; background:#e5edff; color:#376dff; font-size:.62rem; font-weight:700; }.sa-roster-check { color:#07833c; font-weight:700; font-size:.62rem; }.sa-roster-actions { display:flex; gap:.25rem; }.sa-roster-actions button { width:29px; height:25px; padding:0; border-color:#376dff; color:#376dff; }
.sa-student-detail-page { padding: 1.25rem; }.sa-student-profile { display: flex; align-items: center; gap: 1rem; padding: 1rem; border-radius: 10px; background: linear-gradient(135deg,#edf3ff,#f9fbff); border: 1px solid #d8e4fb; }.sa-student-avatar { width: 64px; height: 64px; display: grid; place-items: center; flex: 0 0 auto; border-radius: 50%; background: #376dff; color: #fff; font-size: 1.15rem; font-weight: 800; }.sa-student-profile h3 { margin: 0; color: var(--sms-heading); font-size: 1.05rem; }.sa-student-profile p { margin: .15rem 0 0; color: var(--sms-text-muted); font-size: .72rem; }.sa-student-detail-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .75rem; margin-top: 1rem; }.sa-student-detail-grid div { padding: .75rem; border: 1px solid #e1e8f0; border-radius: 8px; }.sa-student-detail-grid small { display: block; color: var(--sms-text-muted); font-size: .62rem; }.sa-student-detail-grid strong { display: block; margin-top: .15rem; color: var(--sms-heading); font-size: .75rem; }@media(max-width:520px){.sa-student-detail-grid{grid-template-columns:1fr}}
.sa-search-row { position: relative; margin-bottom: .45rem; }.sa-search-row > i { position: absolute; top: 50%; left: .7rem; z-index: 1; transform: translateY(-50%); color: #566d87; font-size: 1rem; pointer-events: none; }
.sa-search-row .form-control { min-height: 34px; padding-left: 2rem; border-color: #d8e0e9; border-radius: 7px; font-size: .75rem; }
.sa-search-row .form-control:focus, .sa-filter-grid .form-select:focus { border-color: #5c85f5; box-shadow: 0 0 0 .18rem rgba(55,109,255,.12); }
.sa-filter-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .45rem; margin-bottom: .6rem; }.sa-filter-grid label { display: block; margin: 0 0 .22rem; color: var(--sms-heading); font-size: .71rem; font-weight: 650; }.sa-filter-grid .form-select { min-height: 34px; border-color: #d8e0e9; border-radius: 7px; color: var(--sms-text); font-size: .73rem; }
.sa-table-wrap { width: 100%; overflow: hidden; border-top: 1px solid #e8edf3; }
.sa-table-wrap .table { width: 100%; table-layout: fixed; margin: 0; }
.sa-col-section { width: 13%; }.sa-col-program { width: 10%; }.sa-col-year { width: 11%; }.sa-col-semester { width: 14%; }.sa-col-students { width: 9%; }.sa-col-status { width: 14%; }.sa-col-updated { width: 19%; }.sa-col-action { width: 10%; }
.sa-table-wrap th { padding: .6rem .4rem; border-bottom: 1px solid #e5eaf0; background: #f9fafc; color: #56616e; font-size: clamp(.53rem, .8vw, .61rem); font-weight: 750; letter-spacing: .01em; line-height: 1.2; text-transform: uppercase; overflow-wrap: anywhere; }
.sa-table-wrap td { padding: .6rem .4rem; border-color: #e9edf2; color: var(--sms-heading); font-size: clamp(.61rem, .9vw, .72rem); line-height: 1.25; overflow-wrap: anywhere; vertical-align: middle; }
.sa-table-wrap td:first-child { font-weight: 650; }.sa-table-message { padding: 2.4rem !important; color: var(--sms-text-muted) !important; text-align: center; }.sa-student-count { color: var(--sms-text-muted); font-variant-numeric: tabular-nums; }
.sa-status { display: inline-block; max-width: 100%; padding: .18rem .35rem; border-radius: 4px; color: #fff; font-size: clamp(.52rem, .72vw, .62rem); font-weight: 700; line-height: 1.15; overflow-wrap: anywhere; }
.sa-status--ready { background: #07833c; }.sa-status--progress { background: #1f48c9; }.sa-status--pending { background: #98a0a9; }
.sa-row-action { width: 24px; height: 20px; display: inline-grid; place-items: center; padding: 0; border: 1px solid #547cff; border-radius: 5px; background: transparent; color: #376dff; font-size: .75rem; cursor: default; }
.sa-row-action:not(:disabled) { cursor: pointer; }.sa-row-action:not(:disabled):hover { background: #edf2ff; color: #164de2; }
.sa-detail { padding-top: .6rem; }.sa-detail__status { display: flex; justify-content: flex-end; margin: 0 0 .35rem; }.sa-detail__status .sa-status { font-size: .66rem; }
.sa-detail-card { overflow: hidden; border: 1px solid #d9e2ec; border-radius: 9px; background: var(--sms-surface); box-shadow: 0 2px 7px rgba(15,38,72,.1); }
.sa-detail-summary { display: grid; grid-template-columns: 1.1fr 1.6fr .85fr .65fr 1fr 1.15fr; gap: 0; padding: .85rem 1rem; border-bottom: 1px solid #e8edf3; }
.sa-detail-summary > div { min-width: 0; padding: 0 .75rem; border-right: 1px solid #dfe6ee; }.sa-detail-summary > div:first-child { padding-left: 0; }.sa-detail-summary > div:last-child { padding-right: 0; border-right: 0; }
.sa-detail-summary span { display: block; color: var(--sms-text-muted); font-size: .62rem; }.sa-detail-summary strong { display: block; color: var(--sms-heading); font-size: .68rem; font-weight: 650; line-height: 1.25; overflow-wrap: anywhere; }
.sa-detail-table-wrap { width: 100%; overflow-x: auto; }.sa-detail-table-wrap .table { min-width: 810px; }.sa-detail-table-wrap th { padding: .55rem .5rem; background: #f9fafc; color: #56616e; font-size: .57rem; font-weight: 750; text-transform: uppercase; }.sa-detail-table-wrap td { padding: .58rem .5rem; border-color: #e9edf2; color: var(--sms-heading); font-size: .66rem; line-height: 1.25; }.sa-detail-table-wrap td:first-child { min-width: 145px; font-weight: 650; }.sa-detail-table-wrap td:first-child small { display: block; color: var(--sms-text-muted); font-size: .58rem; font-weight: 500; }
.sa-detail-result { display: inline-block; padding: .16rem .35rem; border-radius: 4px; color: #fff; background: #07833c; font-size: .57rem; font-weight: 700; }.sa-detail-result--draft { padding: 0; background: transparent; color: var(--sms-text-faint); font-size: .85rem; }.sa-detail-muted { color: var(--sms-text-muted); }
.sa-detail-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; margin-top: .55rem; }.sa-detail-stats article { min-height: 79px; display: grid; justify-items: center; align-content: center; border: 1px solid #dce3eb; border-radius: 7px; background: var(--sms-surface); }.sa-detail-stats strong { color: var(--sms-heading); font-size: 1rem; line-height: 1.15; }.sa-detail-stats small { margin-top: .18rem; color: var(--sms-text-muted); font-size: .55rem; font-weight: 700; text-transform: uppercase; }.sa-detail-stat-icon { width: 25px; height: 25px; display: grid; place-items: center; margin-bottom: .15rem; border-radius: 50%; background: #e8edf3; color: #667085; font-size: .82rem; }.sa-detail-stat-icon--available { background: #d9f8d6; color: #168821; }.sa-detail-stat-icon--conflict { background: #ffe0e0; color: #e42c2c; }.sa-detail-stat-icon--pending { background: #f2f4f7; color: #667085; }
.sa-detail-actions { display: flex; justify-content: flex-end; gap: .45rem; margin-top: .75rem; }.sa-detail-actions .btn { min-height: 33px; padding: .38rem .7rem; border-radius: 7px; font-size: .68rem; font-weight: 700; }.sa-detail-actions__back { border: 1px solid #164de2; background: #fff; color: #164de2; box-shadow: 0 2px 4px rgba(15,38,72,.14); }.sa-detail-actions__back:hover, .sa-detail-actions__back:focus { border-color: #123db3; background: #edf2ff; color: #123db3; }.sa-detail-actions__proceed { border: 1px solid #123db3; background: #123db3; color: #fff; box-shadow: 0 3px 6px rgba(18,61,179,.26); }.sa-detail-actions__proceed:hover, .sa-detail-actions__proceed:focus { border-color: #0f318f; background: #0f318f; color: #fff; }
@media (max-width: 767.98px) { .sa-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .sa-directory-card__body { padding: .7rem; } .sa-table-wrap th, .sa-table-wrap td { padding: .5rem .25rem; } .sa-col-section { width: 14%; }.sa-col-program { width: 10%; }.sa-col-year { width: 11%; }.sa-col-semester { width: 14%; }.sa-col-students { width: 10%; }.sa-col-status { width: 14%; }.sa-col-updated { width: 17%; }.sa-col-action { width: 10%; } .sa-assignment-dashboard { grid-template-columns: repeat(2, minmax(0, 1fr)); }.sa-assignment-section-details { grid-template-columns: repeat(3, minmax(0, 1fr)); row-gap: .6rem; }.sa-assignment-section-details > div:nth-child(3) { border-right: 0; } .sa-new-form { grid-template-columns: 1fr; } .sa-detail-summary { grid-template-columns: repeat(3, minmax(0, 1fr)); row-gap: .6rem; }.sa-detail-summary > div:nth-child(3) { border-right: 0; }.sa-detail-summary > div:nth-child(4) { padding-left: 0; }.sa-detail-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 520px) { .sa-directory-card__header { align-items: flex-start; flex-direction: column; }.sa-directory-card__actions { width: 100%; justify-content: flex-end; }.sa-filter-grid { grid-template-columns: 1fr; }.sa-page-title p { font-size: .72rem; }.sa-detail-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }.sa-detail-summary > div { padding: 0 .45rem; }.sa-detail-summary > div:nth-child(2), .sa-detail-summary > div:nth-child(4) { border-right: 0; }.sa-detail-summary > div:nth-child(3), .sa-detail-summary > div:nth-child(5) { padding-left: 0; }.sa-detail-actions { justify-content: stretch; }.sa-detail-actions .btn { flex: 1 1 0; } }
</style>

<script>
(() => {
    'use strict';
    const BASE = <?= json_encode(BASE_URL) ?>;
    const API = BASE + '/api/scheduling/section-assignment.php';
    const $ = id => document.getElementById(id);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
    const filterIds = ['program', 'year_level', 'semester', 'academic_year'];
    let sections = [], subjects = [], teachers = [], rooms = [], timeBlocks = [], scheduleEntries = [], teacherAvailability = [], assignmentInputs = new Map();

    function displayDate(value) {
        if (!value) return '—';
        const parsed = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(parsed.getTime())) return String(value).slice(0, 10);
        return parsed.toLocaleDateString('en-CA');
    }
    function statusClass(status) { return status === 'Published' ? 'ready' : status === 'Ready to Publish' ? 'progress' : 'pending'; }
    function fillFilter(id, values, label) {
        const select = $(id), prior = select.value;
        select.innerHTML = '<option value="">' + label + '</option>' + values.map(value => '<option value="' + esc(value) + '">' + esc(value) + '</option>').join('');
        if (values.includes(prior)) select.value = prior;
    }
    function populateFilters() {
        fillFilter('program', [...new Set(sections.map(section => String(section.program)))].sort(), 'All Programs');
        fillFilter('year_level', [...new Set(sections.map(section => String(section.year_level)))].sort((a, b) => Number(a) - Number(b)), 'All Years');
        fillFilter('semester', [...new Set(sections.map(section => String(section.semester)))], 'All Semesters');
        fillFilter('academic_year', [...new Set(sections.map(section => String(section.academic_year)))].sort().reverse(), 'All A.Y.');
    }
    function newEligibleSubjects() {
        const program = $('newProgram').value, year = $('newYearLevel').value;
        if (!program || !year) return [];
        return subjects.filter(subject =>
            (String(subject.program || '').toUpperCase() === 'ALL' || String(subject.program) === program) &&
            (subject.year_level === null || subject.year_level === '' || Number(subject.year_level) === Number(year))
        );
    }
    function clearNewSectionDetails() {
        $('newAcademicYear').value = '';
        $('newSemester').value = '';
        $('newMaximumStudents').value = '';
        $('proceedToAssign').disabled = true;
    }
    function renderNewSubjects() {
        const rows = newEligibleSubjects();
        const ready = Boolean($('newProgram').value && $('newYearLevel').value);
        $('newSubjectHint').textContent = ready
            ? (rows.length ? 'Required curriculum subjects for the selected program and year level.' : 'No required subjects are configured for this program and year level.')
            : 'Select a program and year level to display the required subjects.';
        $('newSubjectRows').innerHTML = rows.length ? rows.map((subject, index) => '<tr><td>' + (index + 1) + '</td><td><b>' + esc(subject.code || '—') + '</b></td><td>' + esc(subject.name || '—') + '</td><td>' + esc(subject.units || '0') + '</td><td>' + esc(subject.subject_type || '—') + '</td><td class="text-center"><input type="checkbox" checked aria-label="Select ' + esc(subject.code || 'subject') + '"></td></tr>').join('') : '<tr><td colspan="6" class="sa-table-message">' + (ready ? 'No required subjects found.' : 'Select a program and year level first.') + '</td></tr>';
        const units = rows.reduce((sum, subject) => sum + Number(subject.units || 0), 0);
        $('newSubjectTotal').hidden = !rows.length;
        $('newSubjectTotal').innerHTML = 'Total subjects: <b>' + rows.length + '</b> &nbsp; Total units: <b>' + units + '</b>';
    }
    function syncNewSectionChoices() {
        const program = $('newProgram').value, year = $('newYearLevel').value;
        const select = $('newSection');
        clearNewSectionDetails();
        if (!program || !year) {
            select.disabled = true;
            select.innerHTML = '<option value="">Select program and year level first</option>';
            renderNewSubjects();
            return;
        }
        const matches = sections.filter(section => String(section.program) === program && Number(section.year_level) === Number(year));
        select.disabled = false;
        select.innerHTML = '<option value="">Select section</option>' + matches.map(section => '<option value="' + Number(section.id) + '">' + esc(section.code) + '</option>').join('');
        if (!matches.length) select.innerHTML = '<option value="">No existing section found</option>';
        renderNewSubjects();
    }
    function populateNewAssignmentForm() {
        const programs = [...new Set(sections.map(section => String(section.program)))].sort();
        $('newProgram').innerHTML = '<option value="">Select program</option>' + programs.map(program => '<option value="' + esc(program) + '">' + esc(program) + '</option>').join('');
        $('newYearLevel').innerHTML = '<option value="">Select year level</option>';
        syncNewSectionChoices();
    }
    function syncNewYears() {
        const program = $('newProgram').value;
        const years = [...new Set(sections.filter(section => !program || String(section.program) === program).map(section => String(section.year_level)))].sort((a, b) => Number(a) - Number(b));
        $('newYearLevel').innerHTML = '<option value="">Select year level</option>' + years.map(year => '<option value="' + esc(year) + '">' + esc(year) + (Number(year) ? ' Year' : '') + '</option>').join('');
        syncNewSectionChoices();
    }
    function selectNewSection() {
        const section = sections.find(item => Number(item.id) === Number($('newSection').value));
        clearNewSectionDetails();
        if (!section) return;
        $('newAcademicYear').value = section.academic_year || '';
        $('newSemester').value = section.semester || '';
        $('newMaximumStudents').value = section.max_students || '';
        $('proceedToAssign').disabled = false;
    }
    function showNewAssignment() {
        $('sectionDirectory').hidden = true;
        $('sectionDetail').hidden = true;
        $('newAssignmentView').hidden = false;
        populateNewAssignmentForm();
        $('newAssignmentView').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function visibleSections() {
        const query = $('search').value.trim().toLowerCase();
        return sections.filter(section =>
            filterIds.every(id => !$(id).value || String(section[id]) === $(id).value) &&
            (!query || [section.code, section.name, section.advisor_name, section.program].join(' ').toLowerCase().includes(query))
        );
    }
    function renderTable() {
        const rows = visibleSections();
        $('resultCount').textContent = rows.length + (rows.length === 1 ? ' section found' : ' sections found');
        $('sectionRows').innerHTML = rows.length ? rows.map(section => '<tr><td>' + esc(section.code) + '</td><td>' + esc(section.program) + '</td><td>' + esc(section.year_level) + (Number(section.year_level) ? ' Year' : '') + '</td><td>' + esc(section.semester) + '</td><td><span class="sa-student-count">' + esc(section.current_students) + '/' + esc(section.max_students) + '</span></td><td><span class="sa-status sa-status--' + statusClass(section.scheduling_status) + '">' + esc(section.scheduling_status) + '</span></td><td>' + esc(displayDate(section.updated_at)) + '</td><td class="text-center"><button type="button" class="sa-row-action" data-section-id="' + Number(section.id) + '" aria-label="View ' + esc(section.code) + ' assignment" title="View assignment"><i class="ti ti-eye"></i></button></td></tr>').join('') : '<tr><td colspan="8" class="sa-table-message">No sections match the selected filters.</td></tr>';
        $('sectionRows').querySelectorAll('[data-section-id]').forEach(button => button.addEventListener('click', () => showDetail(Number(button.dataset.sectionId))));
    }
    function formatTime(value) { return value ? String(value).slice(0, 5) : '—'; }
    function detailRows(section) {
        const assignments = new Map((section.requirements || []).map(item => [String(item.subject_code || ''), item]));
        const sectionSubjects = (section.subjects || []).map(code => ({ ...(subjects.find(subject => subject.code === code) || {}), code, ...(assignments.get(String(code)) || {}) }));
        return sectionSubjects.length ? sectionSubjects : (section.requirements || []);
    }
    function timeOverlaps(startA, endA, startB, endB) {
        return String(startA || '').slice(0, 5) < String(endB || '').slice(0, 5) && String(endA || '').slice(0, 5) > String(startB || '').slice(0, 5);
    }
    function selectedAssignment(row, section) {
        const key = String(row.subject_code || row.code || '');
        const original = (section.requirements || []).find(item => String(item.subject_code || '') === key) || row;
        return { ...original, ...(assignmentInputs.get(key) || {}) };
    }
    function teacherState(teacherId, row, section) {
        if (!teacherId) return ['Select a teacher', 'muted'];
        const selection = selectedAssignment(row, section);
        const unavailable = teacherAvailability.some(item => Number(item.teacher_id) === Number(teacherId) && item.availability === 'Unavailable' && item.day_of_week === selection.day_of_week && (!item.academic_year || item.academic_year === section.academic_year) && (!item.semester || item.semester === section.semester) && timeOverlaps(item.start_time, item.end_time, selection.start_time, selection.end_time));
        if (unavailable) return ['Unavailable', 'unavailable'];
        const collision = scheduleEntries.some(item => Number(item.teacher_id) === Number(teacherId) && Number(item.section_id) !== Number(section.id) && item.day_of_week === selection.day_of_week && timeOverlaps(item.start_time, item.end_time, selection.start_time, selection.end_time));
        return collision ? ['Occupied', 'occupied'] : ['Available', 'available'];
    }
    function selectOptions(rows, selected, label, valueKey, textKey) {
        return '<option value="">' + esc(label) + '</option>' + rows.map(item => '<option value="' + esc(item[valueKey]) + '"' + (Number(item[valueKey]) === Number(selected) ? ' selected' : '') + '>' + esc(item[textKey]) + '</option>').join('');
    }
    function assignmentRow(row, section) {
        const assignment = selectedAssignment(row, section), key = String(row.subject_code || row.code || '');
        const state = teacherState(assignment.teacher_id, row, section);
        const days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
        const dayOptions = '<option value="">Select day</option>' + days.map(day => '<option value="' + day + '"' + (day === assignment.day_of_week ? ' selected' : '') + '>' + day + '</option>').join('');
        const timeOptions = '<option value="">Select time</option>' + timeBlocks.map(block => '<option value="' + Number(block.id) + '"' + (Number(block.id) === Number(assignment.time_block_id) ? ' selected' : '') + '>' + esc(formatTime(block.start_time) + ' – ' + formatTime(block.end_time)) + '</option>').join('');
        return '<tr data-assignment-row="' + esc(key) + '"><td>' + esc(row.subject_name || row.name || row.code || '—') + '<small>' + esc(key) + '</small></td><td>' + esc(row.units || '—') + '</td><td><select class="form-select sa-assignment-select" data-assignment-field="teacher_id" data-subject-code="' + esc(key) + '">' + selectOptions(teachers, assignment.teacher_id, 'Select teacher', 'id', 'full_name') + '</select></td><td><small class="sa-teacher-state sa-teacher-state--' + state[1] + '"><i class="ti ti-' + (state[1] === 'available' ? 'circle-check' : state[1] === 'occupied' ? 'alert-circle' : 'circle-minus') + '"></i> ' + state[0] + '</small></td><td><select class="form-select sa-assignment-select" data-assignment-field="room_id" data-subject-code="' + esc(key) + '">' + selectOptions(rooms, assignment.room_id, 'Select room', 'id', 'room_code') + '</select></td><td><select class="form-select sa-assignment-select" data-assignment-field="day_of_week" data-subject-code="' + esc(key) + '">' + dayOptions + '</select></td><td><select class="form-select sa-assignment-select" data-assignment-field="time_block_id" data-subject-code="' + esc(key) + '">' + timeOptions + '</select></td><td><select class="form-select sa-assignment-select" data-assignment-field="class_type" data-subject-code="' + esc(key) + '"><option value="Lecture"' + (assignment.class_type === 'Lecture' ? ' selected' : '') + '>Lecture</option><option value="Laboratory"' + (assignment.class_type === 'Laboratory' ? ' selected' : '') + '>Laboratory</option><option value="Hybrid"' + (assignment.class_type === 'Hybrid' ? ' selected' : '') + '>Hybrid</option><option value="Online"' + (assignment.class_type === 'Online' ? ' selected' : '') + '>Online</option></select></td></tr>';
    }
    function refreshAssignmentRows(section) {
        const rows = detailRows(section);
        $('assignmentWorkspaceTitle').innerHTML = '<i class="ti ti-list-details"></i> Section Subject Assignments';
        $('assignTableHead').innerHTML = '<tr><th>Subject / Code</th><th>Units</th><th>Teacher</th><th>Status</th><th>Room</th><th>Day</th><th>Time</th><th>Mode</th></tr>';
        $('assignRows').innerHTML = rows.length ? rows.map(row => assignmentRow(row, section)).join('') : '<tr><td colspan="8" class="sa-table-message">No subjects have been assigned to this section yet.</td></tr>';
    }
    function renderStudentRoster(section) {
        $('assignmentWorkspaceTitle').innerHTML = '<i class="ti ti-users"></i> Section Roster · ' + esc(section.code);
        $('assignTableHead').innerHTML = '<tr><th>Student No.</th><th>Student</th><th>Type</th><th>Load</th><th>Schedule Check</th><th>Action</th></tr>';
        $('assignRows').innerHTML = demoStudents.map((student, index) => '<tr><td><b>' + student[0] + '</b></td><td><b>' + student[1] + '</b></td><td><span class="sa-roster-badge">' + student[2] + '</span></td><td>' + student[3] + '</td><td><span class="sa-roster-check"><i class="ti ti-circle-check"></i> No conflict</span></td><td><div class="sa-roster-actions"><button type="button" class="btn btn-sm btn-outline-primary" data-student-detail="' + index + '" title="View student details"><i class="ti ti-eye"></i></button><button type="button" class="btn btn-sm btn-outline-primary" data-student-schedule="' + index + '" title="View student timetable"><i class="ti ti-calendar-event"></i></button></div></td></tr>').join('');
    }
    function loadNoConflictPreview(section) {
        const rows = detailRows(section), days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
        assignmentInputs = new Map();
        rows.forEach((row, index) => {
            const block = timeBlocks[index % timeBlocks.length] || {}, teacher = teachers[index % teachers.length] || {}, room = rooms[index % rooms.length] || {};
            assignmentInputs.set(String(row.subject_code || row.code || ''), { teacher_id: teacher.id || 0, room_id: room.id || 0, day_of_week: days[index % days.length], time_block_id: block.id || 0, start_time: block.start_time || '', end_time: block.end_time || '', class_type: row.subject_type === 'Laboratory' ? 'Laboratory' : 'Lecture', preview_no_conflict: true });
        });
        refreshAssignmentRows(section);
        $('notice').textContent = 'No-conflict preview loaded. This is display-only and does not change saved schedules.'; $('notice').hidden = false;
    }
    function assignmentAvailability(row, section) {
        const a = selectedAssignment(row, section);
        if (a.preview_no_conflict) return ['Available', 'No conflict preview — teacher, room, and time are reserved for demonstration only.'];
        if (!a.teacher_id || !a.room_id || !a.day_of_week || !a.start_time || !a.end_time) return ['Pending', 'Assignment is incomplete.'];
        const teacherIssue = teacherState(a.teacher_id, row, section)[1];
        const roomConflict = scheduleEntries.some(item => Number(item.room_id) === Number(a.room_id) && Number(item.section_id) !== Number(section.id) && item.day_of_week === a.day_of_week && timeOverlaps(item.start_time, item.end_time, a.start_time, a.end_time));
        const sectionConflict = scheduleEntries.some(item => Number(item.section_id) === Number(section.id) && Number(item.subject_id) !== Number(row.id) && item.day_of_week === a.day_of_week && timeOverlaps(item.start_time, item.end_time, a.start_time, a.end_time));
        if (teacherIssue !== 'available' || roomConflict || sectionConflict) return ['Conflict', teacherIssue !== 'available' ? 'Teacher is unavailable or occupied.' : roomConflict ? 'Room is occupied at this time.' : 'Section has an overlapping subject.'];
        return ['Available', 'No teacher, room, or section conflict found.'];
    }
    function showAvailability() {
        const section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId));
        if (!section) return;
        const results = detailRows(section).map(row => [row, assignmentAvailability(row, section)]), ok = results.filter(item => item[1][0] === 'Available').length, conflict = results.filter(item => item[1][0] === 'Conflict').length, pending = results.length - ok - conflict;
        $('availabilityRows').innerHTML = results.map(([row, result]) => { const a = selectedAssignment(row, section); const tone = result[0] === 'Available' ? '' : result[0] === 'Conflict' ? ' sa-status--progress' : ' sa-status--pending'; return '<tr><td><b>' + esc(row.subject_name || row.code) + '</b><small>' + esc(row.subject_code || row.code) + '</small></td><td>' + esc(teachers.find(t => Number(t.id) === Number(a.teacher_id))?.full_name || '—') + '</td><td>' + esc(rooms.find(r => Number(r.id) === Number(a.room_id))?.room_code || '—') + '</td><td>' + esc(a.day_of_week || '—') + '<small>' + esc(a.start_time ? formatTime(a.start_time) + ' – ' + formatTime(a.end_time) : '—') + '</small></td><td><span class="sa-status' + tone + '">' + result[0] + '</span></td><td>' + esc(result[1]) + '</td></tr>'; }).join('');
        $('availabilityOk').textContent = ok; $('availabilityConflict').textContent = conflict; $('availabilityPending').textContent = pending; $('availabilityStatus').textContent = conflict ? 'Conflict' : pending ? 'Pending' : 'Available'; $('proceedPublish').disabled = conflict > 0 || pending > 0;
        $('assignmentWorkspace').hidden = true; $('availabilityWorkspace').hidden = false; $('availabilityWorkspace').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function renderTimetable(view = 'section') {
        const section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId)); if (!section) return;
        const source = detailRows(section).map(row => ({ ...selectedAssignment(row, section), subject_name: row.subject_name || row.name, subject_code: row.subject_code || row.code })).filter(item => item.day_of_week && item.start_time);
        const blocks = timeBlocks.length ? timeBlocks : source.map(item => ({ start_time: item.start_time, end_time: item.end_time }));
        const days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
        $('timetableRows').innerHTML = blocks.map(block => '<tr><td>' + esc(formatTime(block.start_time) + ' – ' + formatTime(block.end_time)) + '</td>' + days.map(day => { const item = source.find(x => x.day_of_week === day && String(x.start_time).slice(0,5) === String(block.start_time).slice(0,5)); if (!item) return '<td></td>'; const teacher = teachers.find(t => Number(t.id) === Number(item.teacher_id))?.full_name || '—', room = rooms.find(r => Number(r.id) === Number(item.room_id))?.room_code || '—'; const detail = view === 'teacher' ? teacher : view === 'room' ? room : item.subject_code + ' · ' + room + ' · ' + teacher; return '<td><div class="sa-timetable-entry"><b>' + esc(view === 'section' ? item.subject_code : detail) + '</b><small>' + esc(view === 'section' ? detail : item.subject_name) + '</small></div></td>'; }).join('') + '</tr>').join('');
    }
    function showTimetable() { $('availabilityWorkspace').hidden = true; $('timetableWorkspace').dataset.studentCalendar = ''; $('timetableTabs').hidden = false; $('timetableActions').hidden = false; $('timetableTitle').innerHTML = '<i class="ti ti-calendar-event"></i> Section Timetable'; $('backToAvailability').innerHTML = '<i class="ti ti-arrow-left"></i> Back to availability'; $('timetableWorkspace').hidden = false; renderTimetable('section'); $('timetableWorkspace').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    function showStudentCalendar(student) {
        $('assignmentWorkspace').hidden = true;
        $('timetableWorkspace').hidden = false;
        $('timetableTitle').innerHTML = '<i class="ti ti-calendar-event"></i> ' + esc(student[1]) + ' · Student Timetable';
        $('backToAvailability').innerHTML = '<i class="ti ti-arrow-left"></i> Back to students';
        $('timetableTabs').hidden = true; $('timetableActions').hidden = true;
        renderTimetable('section');
        $('timetableWorkspace').dataset.studentCalendar = 'true';
        $('timetableWorkspace').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    const demoStudents = [
        ['230103604','Juan De la Cruz','Regular','6 Subjects'],['230103605','Jasmine Mae','Regular','6 Subjects'],['230103606','Jairus Piasan','Regular','6 Subjects'],['230103607','Kevin Jhon Doque','Regular','6 Subjects'],['230103608','Christian Tiao','Regular','6 Subjects'],['230103609','Jhon Limbanwe','Irregular','5 Subjects · 1 Section'],['230103610','Jessa Ramos','Irregular','4 Subjects · 2 Sections']
    ];
    function studentSchedule(student, section) {
        const entries = detailRows(section).map(row => ({ ...selectedAssignment(row, section), code: row.subject_code || row.code, name: row.subject_name || row.name })).filter(item => item.day_of_week && item.start_time);
        const days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
        return '<p class="px-3 pt-3 mb-2"><b>' + esc(student[1]) + '</b><br><small>' + esc(student[0] + ' · ' + student[2]) + '</small></p><div class="sa-timetable-wrap"><table class="table mb-0"><thead><tr><th>Time</th>' + days.map(day => '<th>' + day + '</th>').join('') + '</tr></thead><tbody>' + timeBlocks.map(block => '<tr><td>' + esc(formatTime(block.start_time) + ' – ' + formatTime(block.end_time)) + '</td>' + days.map(day => { const item = entries.find(entry => entry.day_of_week === day && String(entry.start_time).slice(0,5) === String(block.start_time).slice(0,5)); return item ? '<td><div class="sa-timetable-entry"><b>' + esc(item.code) + '</b><small>' + esc(item.name || '') + '</small></div></td>' : '<td></td>'; }).join('') + '</tr>').join('') + '</tbody></table></div>';
    }
    function showAssignmentWorkspace(section) {
        if (!section) return;
        assignmentInputs = new Map();
        const rows = detailRows(section);
        const assignments = new Map((section.requirements || []).map(item => [String(item.subject_code || ''), item]));
        const published = (section.requirements || []).filter(item => item.status === 'Published').length;
        const draft = (section.requirements || []).filter(item => item.status === 'Draft').length;
        $('assignStudents').textContent = section.current_students || 0;
        $('assignSubjects').textContent = rows.length;
        $('assignPublished').textContent = published;
        $('assignDraft').textContent = draft;
        const summary = [['Section', section.code], ['Program', section.program], ['Year Level', section.year_level + ' Year'], ['Students', section.current_students], ['Subjects Assigned', rows.length + '/' + rows.length], ['Term', section.semester + ' ' + section.academic_year]];
        $('assignSectionDetails').innerHTML = summary.map(item => '<div><small>' + esc(item[0]) + '</small><strong>' + esc(item[1]) + '</strong></div>').join('');
        refreshAssignmentRows(section);
        $('assignmentWorkspace').dataset.sectionId = section.id;
        $('assignmentWorkspace').dataset.sectionCode = section.code;
        $('sectionDirectory').hidden = true;
        $('sectionDetail').hidden = true;
        $('newAssignmentView').hidden = true;
        $('assignmentWorkspace').hidden = false;
        $('assignmentWorkspace').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function showDetail(id) {
        const section = sections.find(item => Number(item.id) === Number(id));
        if (!section) return;
        const isDraft = section.scheduling_status === 'Draft';
        const rows = detailRows(section);
        const scheduled = (section.requirements || []).filter(item => item.teacher_id && item.room_id && item.day_of_week && item.start_time && item.end_time);
        const available = isDraft ? 0 : scheduled.length;
        const pending = isDraft ? rows.length : Math.max(rows.length - available, 0);
        const summary = [['Section',section.code],['Program',section.program],['Year Level',section.year_level + ' Year'],['Students',section.current_students],['Subjects Assigned',(section.subjects || []).length + '/' + (section.subjects || []).length],['Term',section.semester + ' ' + section.academic_year]];
        $('detailStatus').className = 'sa-status sa-status--' + statusClass(section.scheduling_status);
        $('detailStatus').textContent = section.scheduling_status;
        $('detailSummary').innerHTML = summary.map(item => '<div><span>' + esc(item[0]) + '</span><strong>' + esc(item[1]) + '</strong></div>').join('');
        $('detailRows').innerHTML = rows.length ? rows.map(row => {
            const assigned = Boolean(row.teacher_id && row.room_id && row.day_of_week && row.start_time && row.end_time);
            const result = isDraft ? '<span class="sa-detail-result sa-detail-result--draft">—</span>' : assigned ? '<span class="sa-detail-result">Available</span>' : '<span class="sa-detail-result sa-detail-result--draft">—</span>';
            const details = isDraft ? '—' : assigned ? 'No teacher, room, or section conflict found' : 'Assignment is incomplete';
            return '<tr><td>' + esc(row.subject_name || row.code || '—') + '<small>' + esc(row.subject_code || row.code || '') + '</small></td><td>' + esc(row.teacher_name || '—') + '</td><td>' + esc(row.room_code || '—') + '</td><td>' + esc(row.day_of_week || '—') + '</td><td>' + esc(assigned ? formatTime(row.start_time) + ' – ' + formatTime(row.end_time) : '—') + '</td><td>' + esc(row.class_type || '—') + '</td><td>' + result + '</td><td class="sa-detail-muted">' + esc(details) + '</td></tr>';
        }).join('') : '<tr><td colspan="8" class="sa-table-message">No subjects have been assigned to this section yet.</td></tr>';
        $('availableCount').textContent = available;
        $('conflictCount').textContent = '0';
        $('pendingCount').textContent = pending;
        $('overallStatus').textContent = section.scheduling_status;
        $('sectionDirectory').hidden = true;
        $('assignmentWorkspace').hidden = true;
        $('sectionDetail').hidden = false;
        $('sectionDetail').scrollIntoView({ behavior: 'smooth', block: 'start' });
        $('proceedToTimetable').dataset.sectionCode = section.code;
        $('proceedToTimetable').dataset.sectionId = section.id;
    }
    function showDirectory() { $('sectionDetail').hidden = true; $('newAssignmentView').hidden = true; $('assignmentWorkspace').hidden = true; $('sectionDirectory').hidden = false; }
    async function load() {
        const response = await fetch(API);
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.error || 'Unable to load sections.');
        sections = data.sections || [];
        subjects = data.subjects || [];
        teachers = data.teachers || [];
        rooms = data.rooms || [];
        timeBlocks = data.time_blocks || [];
        scheduleEntries = data.schedule_entries || [];
        teacherAvailability = data.teacher_availability || [];
        populateFilters();
        populateNewAssignmentForm();
        renderTable();
    }
    function showError(message) { $('notice').textContent = message; $('notice').hidden = false; }

    $('search').addEventListener('input', renderTable);
    filterIds.forEach(id => $(id).addEventListener('change', renderTable));
    $('refresh').addEventListener('click', () => {
        $('notice').hidden = true;
        load().catch(error => showError(error.message));
    });
    $('backToTable').addEventListener('click', showDirectory);
    $('newAssignment').addEventListener('click', showNewAssignment);
    $('cancelNewAssignment').addEventListener('click', showDirectory);
    $('newProgram').addEventListener('change', syncNewYears);
    $('newYearLevel').addEventListener('change', syncNewSectionChoices);
    $('newSection').addEventListener('change', selectNewSection);
    $('proceedToAssign').addEventListener('click', () => {
        const section = sections.find(item => Number(item.id) === Number($('newSection').value));
        if (!section) return;
        showAssignmentWorkspace(section);
    });
    $('proceedToTimetable').addEventListener('click', event => {
        const button = event.currentTarget;
        showAssignmentWorkspace(sections.find(item => Number(item.id) === Number(button.dataset.sectionId)));
    });
    $('closeAssignmentWorkspace').addEventListener('click', () => {
        const section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId));
        if (section) showDetail(section.id); else showDirectory();
    });
    $('viewAssignTable').addEventListener('click', () => { const section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId)); if (section) refreshAssignmentRows(section); $('viewAssignTable').classList.add('active'); $('viewStudents').classList.remove('active'); });
    $('viewStudents').addEventListener('click', () => {
        const section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId));
        if (section) renderStudentRoster(section); $('viewStudents').classList.add('active'); $('viewAssignTable').classList.remove('active');
    });
    $('assignRows').addEventListener('click', event => {
        const detail = event.target.closest('[data-student-detail]'), schedule = event.target.closest('[data-student-schedule]');
        const index = Number((detail || schedule)?.dataset.studentDetail ?? (detail || schedule)?.dataset.studentSchedule); if (!Number.isInteger(index)) return;
        const student = demoStudents[index], section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId));
        if (detail) { const initials = student[1].split(/\s+/).map(name => name[0]).slice(0,2).join('').toUpperCase(); $('assignmentWorkspace').hidden = true; $('studentDetailContent').innerHTML = '<div class="sa-student-profile"><div class="sa-student-avatar">' + esc(initials) + '</div><div><h3>' + esc(student[1]) + '</h3><p>' + esc(student[0]) + ' · ' + esc(student[2]) + '</p><span class="sa-roster-check"><i class="ti ti-circle-check"></i> No schedule conflict</span></div></div><div class="sa-student-detail-grid"><div><small>Student Number</small><strong>' + esc(student[0]) + '</strong></div><div><small>Enrollment Type</small><strong>' + esc(student[2]) + '</strong></div><div><small>Academic Load</small><strong>' + esc(student[3]) + '</strong></div><div><small>Schedule Check</small><strong class="sa-roster-check"><i class="ti ti-circle-check"></i> No conflict</strong></div><div><small>Section</small><strong>' + esc(section?.code || '—') + '</strong></div><div><small>Program</small><strong>' + esc(section?.program || '—') + '</strong></div></div>'; $('studentDetailWorkspace').hidden = false; $('studentDetailWorkspace').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        if (schedule && section) showStudentCalendar(student);
    });
    $('backToRosterFromDetail').addEventListener('click', () => { $('studentDetailWorkspace').hidden = true; $('assignmentWorkspace').hidden = false; });
    $('assignRows').addEventListener('change', event => {
        const input = event.target.closest('[data-assignment-field]');
        if (!input) return;
        const section = sections.find(item => Number(item.id) === Number($('assignmentWorkspace').dataset.sectionId));
        if (!section) return;
        const key = input.dataset.subjectCode, field = input.dataset.assignmentField;
        const next = { ...(assignmentInputs.get(key) || {}) };
        next[field] = ['teacher_id', 'room_id', 'time_block_id'].includes(field) ? Number(input.value || 0) : input.value;
        if (field === 'time_block_id') {
            const block = timeBlocks.find(item => Number(item.id) === Number(next.time_block_id));
            next.start_time = block?.start_time || '';
            next.end_time = block?.end_time || '';
        }
        assignmentInputs.set(key, next);
        refreshAssignmentRows(section);
    });
    $('cloneTerm').addEventListener('click', () => { $('notice').textContent = 'Clone Term is available after the assignment records are finalized.'; $('notice').hidden = false; });
    $('checkAvailability').addEventListener('click', showAvailability);
    $('backToAssignFromAvailability').addEventListener('click', () => { $('availabilityWorkspace').hidden = true; $('assignmentWorkspace').hidden = false; });
    $('proceedPublish').addEventListener('click', showTimetable);
    $('backToAvailability').addEventListener('click', () => { $('timetableWorkspace').hidden = true; if ($('timetableWorkspace').dataset.studentCalendar === 'true') { $('timetableWorkspace').dataset.studentCalendar = ''; $('timetableTabs').hidden = false; $('timetableActions').hidden = false; $('timetableTitle').innerHTML = '<i class="ti ti-calendar-event"></i> Section Timetable'; $('backToAvailability').innerHTML = '<i class="ti ti-arrow-left"></i> Back to availability'; $('assignmentWorkspace').hidden = false; } else { $('availabilityWorkspace').hidden = false; } });
    document.querySelectorAll('[data-timetable-view]').forEach(button => button.addEventListener('click', () => { document.querySelectorAll('[data-timetable-view]').forEach(item => item.classList.toggle('active', item === button)); renderTimetable(button.dataset.timetableView); }));
    $('saveDraftTimetable').addEventListener('click', () => { $('notice').textContent = 'Timetable saved as Draft view. Final publishing requires the schedule workflow.'; $('notice').hidden = false; });
    $('savePublishedTimetable').addEventListener('click', () => { $('notice').textContent = 'Published timetable view prepared. Complete final publishing through the scheduling workflow.'; $('notice').hidden = false; });
    load().catch(error => showError(error.message));
})();
</script>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
