# Class Schedule module (rebuild, December 2026)

Order of work: **front end → back end → API connections**.
The front end is built in groups of pages. Each page reads its data from
`includes/page-data.php`, which returns sample values for now.

| Group | Pages | State |
|---|---|---|
| 1 | P07 Overview, P03 Academic Term Setup, P08 Time Block Customizer, P09 Room Management | built |
| 2 | P11 Section Assignment Tool, P12 Teacher Schedule Mapping, P15 Conflict Checker, P16 Room Availability Checker | built |
| 3 | P20 Submitted Drafts, P18 Approval Queue, P19 Publish Schedule | built |
| 4 | P21 Faculty Home, P22 My Schedule, P23 Availability & Preferences, P24 My Absences & Coverage | built |
| 5 | P13 Special Class Scheduling, P17 Substitute Assignment Tracker, P10 Schedule Cloning Tool, P14 Exam Timetable Generator, P25 Calendar Integration | built |
| 6 | Dashboards and AI (`SMS2_Class_Scheduling_Dashboards_AI.pdf`): P01 v2, P26 AI Model Training, P07 Admin / Staff / Academic Officer dashboards (+ AI insights tab), P21 Faculty dashboard | built |

P02 User & Role Management, P04 Audit Logs and P05 Security Settings are the existing **User Management**
module (User Accounts, Activity Logs, Module Security); the Admin Dashboard links there.
Next: the back end (below), then the API connections.

## Files

| File | What it does |
|---|---|
| `index.php` | P07 Class Schedule Overview. One view per role. |
| `ics.php` | The private calendar feed (`?t=<token>`, no sign-in; `includes/feed.php`) |
| `live-check.php` | The live checks of P11 (Edit Assignment) and P13 asked of the server (POST, JSON; database mode) |
| `pages/academic-term-setup.php` | P03 Academic Term Setup |
| `pages/time-block-customizer.php` | P08 Time Block Customizer |
| `pages/room-management.php` | P09 Room Management |
| `pages/section-assignment-tool.php` | P11 Section Assignment Tool: the section list, then one section with the tabs View Assign Table / View Students (edit / submit / return / student / Auto-Assign proposal modals) |
| `pages/teacher-schedule-mapping.php` | P12 Teacher Schedule Mapping: the faculty list (tabs Faculty Load / Subjects Without a Teacher, with a suggested teacher each), then one teacher with Table View / Calendar View |
| `pages/conflict-checker.php` | P15 Conflict Checker (list: four category cards, Run Full Check, filters, Findings table, Export CSV; `?conflict=ID`: clashing classes, Suggested Fixes table, Apply fix / Accept warning) |
| `pages/room-availability-checker.php` | P16 Room Availability Checker (cards, Day / Time Block / Room Type / Building / Min Seats, every room with its status and details, Export CSV; `?room=CODE`: Weekly Use) |
| `pages/submitted-drafts.php` | P20 Submitted Drafts (Staff: status tabs, officer comments, Returned to me) |
| `pages/approval-queue.php` | P18 Approval Queue (tabs, waiting list, item details, Approve / Approve selected, Return to Staff modal) |
| `pages/publish-schedule.php` | P19 Publish Schedule (5 readiness checks, timetable preview, version history, Confirm Publish modal) |
| `pages/faculty-home.php` | P21 Faculty Home dashboard (deadline banner; teaching load, class meetings, contact hours, substitute duties; teaching hours per day; today's classes, or the first day of classes before they start; load by subject; insights; data and AI notice; quick links, notices) |
| `pages/my-teaching-schedule.php` | P22 My Schedule (week by week or list, dated leave changes, load, print) |
| `pages/availability-preferences.php` | P23 Availability & Preferences (paint the week, ranked subjects, load and note) |
| `pages/my-absences-coverage.php` | P24 My Absences & Coverage (absences from FM and Attendance, affected classes, substitutes) |
| `pages/special-class-scheduling.php` | P13 Special Class Scheduling (request form with live check, requests list, request detail) |
| `pages/substitute-assignment-tracker.php` | P17 Substitute Assignment Tracker (one row per class to cover with its reason, the absence's reason as a table, Assign Substitute modal, make-up link) |
| `pages/schedule-cloning-tool.php` | P10 Schedule Cloning Tool (clone settings, preview by program, rows needing review, Clone as Draft) |
| `pages/exam-timetable-generator.php` | P14 Exam Timetable Generator (settings, solver job, result table, Edit Slot, Publish Exams) |
| `pages/calendar-integration.php` | P25 Calendar Integration (.ics download, Google Calendar, private link, feed contents) |
| `pages/admin-dashboard.php` | P01 Admin Dashboard v2 (scorecards, scheduling progress, sign-ins per day graph + table view, actions by role, AI model health, rule-based insights, term filter, Export CSV, account requests) |
| `includes/scheduling.php` | Who can open each page (full / draft / view), links, badges, dates, live-check data, the week grid (`schedRenderWeekGrid()`) |
| `includes/page-data.php` | **The only place with sample data.** "Source" functions + "derived" helpers |
| `includes/db-source.php` | The database version of every source function (`schedDbX()`, switch `SCHED_DATA_SOURCE`) |
| `includes/actions.php` | Saving forms (step 3): `schedHandlePost()` (sign-in, CSRF, role, one transaction, audit log, flash message, redirect), `schedFormMode()`, `schedActionButton()`, input and notice helpers |
| `includes/actions-setup.php` | Step 3 handlers of P03 (open / save / close term), P08 (add / edit / deactivate / reactivate / delete block) and P09 (add / edit room) |
| `includes/conflict-check.php` | The server's conflict check: the full check of every row (`schedFindConflicts()`), the live check of one row (`schedCheckCandidate()`, same lines as the Edit modal), suggested fixes (`schedConflictFixes()`) |
| `includes/actions-faculty.php` | Step 3 handlers of P23 (submit availability) and P25 (make link, reset link, feed settings): own data only |
| `includes/actions-special.php` | Step 3 handlers of P13 (save draft, submit, approve and add; the attachment) and P17 (assign a substitute) |
| `includes/actions-ai.php` | Step 3 handlers of P26 (activate or keep a new version, roll back, start training) |
| `includes/actions-clone-exams.php` | Step 3 handlers of P10 (clone as draft) and P14 (generate: queues an exam job; publish exams) |
| `includes/actions-review.php` | Step 3 handlers of P18 (approve, approve selected, return: sections with the P11 handlers, special class requests with the P13 check) and P19 (publish) |
| `includes/actions-assign.php` | Step 3 handlers of P11 (save row, lock, submit, return, approve, Auto-Assign, accept proposal), P12 (assign, Auto-Assign teachers) and P15 (Run Check Now, apply fix, accept warning); `schedSyncConflicts()` |
| `pages/ai-model-training.php` | P26 AI Model Training (model list, held-out test against the simple rule, what drives the model, versions + roll back, Train a new version, training result with Activate / Keep and the fairness check; `?model=`) |
| `includes/charts.php` | Dashboard charts in plain SVG/HTML: line graph (hover, arrow keys, optional dashed second line), sparkline, bar list (optional grey / red bars), range plot (dot, range, compare ring), columns, heatmap (a real table; hover, arrow keys), Table view switch |
| `includes/partials/overview-admin.php` | P07 Overview, Admin dashboard (room use, computer lab use, maintenance, flagged rows, rooms-in-use heatmap, use by room type, next-term rooms forecast from the demand model, insights, setup checklist, deadlines; Export CSV is in `index.php`) |
| `includes/partials/overview-staff.php` | P07 Overview, Staff dashboard (my sections, submitted or approved, returned to me, days to deadline, pace graph against the pace needed + table view, insights, return risk of my drafts from the return-risk model, teacher suggestions for an empty row from the teacher-match model, my sections table, returned to me, quick links) |
| `includes/partials/overview-officer.php` | P07 Overview, Academic Officer dashboard in two tabs (`?tab=ai`). Overview: waiting, hard conflicts, approved, average review time, publish readiness, sent vs reviewed graph + table view, faculty teaching load, open conflicts by type, insights, progress by program, deadlines. AI insights: check these first (return risk), sections needed next term (demand, range plot + table view), teacher match for empty rows, how AI is used. The Registrar sees the Overview tab only |
| `includes/partials/term-deadlines.php` | Read-only "Term deadlines" card (Overview) |
| `assets/css/scheduling.css` | Styles for every scheduling page |
| `assets/js/scheduling.js` | Shared: preview forms, saving forms (check, confirm, post once), filters, search, CSV export, time-block overlap check, room drawer |
| `assets/js/teacher-mapping.js` | P12: keeps the open tab in the address (`?view=`), points at a class in the Calendar View |
| `assets/js/section-assignment.js` | P11: live conflict check (same rules as `schedCheckCandidate()`), edit row, subject ticks, submit for review, lock, Auto-Assign selection; posts with the database |
| `assets/js/conflict-checker.js` | P15 one conflict: Apply fix turns on once a fix is chosen (a click on the row chooses it) |
| `assets/js/approval-queue.js` | P18: item details, sort, Approve selected, Return to Staff (with the database they post) |
| `assets/js/availability.js` | P23: paint availability (click, drag, keyboard), rank subjects |
| `assets/js/special-class.js` | P13: live check of a special class (same rules as `schedSpecialClassCheck()`) |
| `assets/js/exam-timetable.js` | P14: Edit Slot live check (section, room, proctor, seats, exams per day) |
| `tools/check-sample-data.php` | Proves the sample data is consistent (run by CI; not used by any page) |
| `tools/check-db-source.php` | Builds a scratch database, loads the sample, checks every `schedDbX()` against it and runs the step 3 handlers in rolled-back transactions (run by CI) |
| `tools/fm-events.php` | Applies the waiting events from Faculty Management (`includes/fm-events.php`): leave, no-shows, faculty records, duties. CLI only, database mode; safe to run every minute (the worker runs it too) |
| `includes/worker.php` | The job worker (API phase slices 4 and 5): one pass = Faculty Management events, jobs that stopped, queued jobs (Auto-Assign search, exam timetable, AI training), deadline reminders, e-mails of the notices |
| `includes/bell.php` | The notices in the site's bell (header): `schedBellItems()` lists the signed-in user's `scheduling_notifications` (newest 20, batch key `schedule:<id>`), `schedBellMarkRead()` marks one read (only the recipient); called from `includes/notifications.php` |
| `includes/notices.php` | E-mail of the notices (API phase slice 5): the waiting e-mails sent with the system mailer (retries, refusals, 7-day limit), the e-mail text and full links, the deadline reminders and who gets them |
| `tools/worker.php` | Runs the worker: one pass, or `--every=60` until stopped. CLI only, database mode; one worker at a time |
| `tools/cli-base.php` | Start of the CLI tools: 404 on the web, the site address for the links in notices, `config/config.php` |

The sidebar menu per role is `$MODULES['scheduling']['role_groups']` in `config/config.php`
(read by `getVisibleModules()` in `includes/authentication.php`).

## Who can open what

`full` = every action · `draft` = Staff: own sections, only while Draft or Returned · `view` = read only · – = no access (HTTP 403 and an "Access denied" card).

| Page | Super Admin | Admin | Staff | Academic Officer | Faculty | Registrar |
|---|---|---|---|---|---|---|
| P07 Overview | view (Admin view) | full (Admin view) | full (Staff view) | full (Officer view) | goes to Faculty Home | view (Officer view) |
| P03 Academic Term Setup | full | view | – | – | – | – |
| P08 Time Block Customizer | full | full | – | view | – | – |
| P09 Room Management | full | full | – | view | – | – |
| P11 Section Assignment Tool | view | view | draft | full | – | – |
| P12 Teacher Schedule Mapping | view | view | – | full | – | – |
| P15 Conflict Checker | view | view | view (own rows open in P11) | full | – | – |
| P16 Room Availability Checker | full (Edit room) | full (Edit room) | view | full | view | – |
| P20 Submitted Drafts | – | – | full (own work) | – | – | – |
| P18 Approval Queue | view | – | – | full | – | – |
| P19 Publish Schedule | view | – | – | full | – | – |
| P21 Faculty Home, P22 My Schedule, P23 Availability & Preferences, P24 My Absences & Coverage, P25 Calendar Integration | – | – | – | – | full (own data) | – |
| P13 Special Class Scheduling | view | view | draft (own requests) | full | – | – |
| P17 Substitute Assignment Tracker | view | – | – | full | – | – |
| P10 Schedule Cloning Tool | full | full | – | view (preview) | – | – |
| P14 Exam Timetable Generator | view (result) | – | – | full | – | – |
| P01 Admin Dashboard | full | – | – | – | – | – |
| P26 AI Model Training | full | – | – | view | – | – |

## Front-end rules

* Forms carry `csrfField()`. With the sample data, submitting shows "Preview only: … not saved yet".
  Pages that save already (step 3, see the last section) print `schedFormMode('Preview only: …')`, which
  is the preview attribute with the sample and `data-sched-post` with the database.
* Modal forms that never leave the page carry `data-no-loader` so the site loader does not appear.
* On P11 a saved row changes **on the page only** (table, summary cards, Submit button) so the whole flow
  can be tried; nothing is stored. Save Draft exists only with the sample: with the database every
  "Save Now" in Edit Assignment is already stored, so the section is always a saved draft.
* Links to pages that are not built yet are plain grey text (`schedPageLink()`); they become links when
  the slug is added to `SCHED_BUILT_PAGES` in `includes/scheduling.php`.
* "Today" is `schedToday()` (20 Jul 2026, the mockups' date); the signed-in Staff member is
  `schedCurrentStaffName()` (Ana Cruz) and the signed-in Faculty member is `schedCurrentTeacherId()`
  (Prof. Mark Villanueva). The back end returns the real date and user (`scheduling_faculty.user_id`).
* Faculty pages show **published** classes. Before publication they show the draft marked **Tentative**
  (dashed boxes and a banner) so teachers can see their load early. To hide everything until
  publication, set `SCHED_FACULTY_SEES_TENTATIVE` to `false` in `includes/page-data.php`.
* Before publication the Exam Timetable Generator runs as a **trial on the draft** so the officer can see
  the exam load early; Publish Exams stays locked. To lock the whole page until publication, set
  `SCHED_EXAMS_TRIAL_ON_DRAFT` to `false`.
* The `.ics` download (P25) is real: `schedTeacherIcs()` builds an RFC 5545 file of the published classes
  (leave dates removed, substitute and proctor duties added). It is offered only after publication. The
  subscription link is served by `ics.php?t=…` (API phase, slice 1); the feed is empty until publication.
* Faculty file leave in Faculty Management, not here. The "File leave" button links to its Leave
  Application page only when the account can open that module (the Faculty role can't yet).

## The sample data

One small, consistent slice of the term: 19 sections, 50 schedule rows, 4 special class requests
(3 submitted, 1 draft), 13 teachers, 11 rooms, 17 time blocks, 3 approved leaves (2 pending cover, 1 covered). Every row uses a real block, room and qualified teacher. The 6 hard
conflicts and 4 soft warnings in `schedConflictRows()` are real clashes between those rows, every
"suggested fix", Auto-Assign proposal row and submitted special class passes the same rules, and no clash is
missing. Every substitute is free at that time, and the exam timetable has no section, room or proctor
clash. `php modules/scheduling/tools/check-sample-data.php` checks all of that; CI runs it on every push.

The sections also have their students (`schedSectionStudentRows()`, 761 in all, P11 View Students):
regular students take every subject of their section there; 7 irregular students take one or two
classes in another section, and 2 of them have a schedule conflict (two classes at the same time). The
checker proves each class has room for its students and recomputes every student's schedule check.

Every count on every page is worked out from that sample (section totals, progress by program, the
Approval Queue tabs, the 5 publish checks), so the Overview, the queue and the publish checklist always
agree. The mockups' larger numbers (140 sections …) were illustrations.

## Back-end phase: replace each "source" function in `page-data.php`

Keep the same keys. Tables are in `database/2026-12-03-scheduling-schema.sql`.

**How it is done (step 2, started 8 Dec 2026).** The sample stays, so the pages keep working until the
forms save real data. A source that has a database version starts with
`if (schedUsesDatabase()) { return schedDbX(); }`; the queries are in `includes/db-source.php` and keep
each result for the rest of the request. The switch:

- `SCHED_DATA_SOURCE` in `config/local.php`, or the environment variable `SMS2_SCHED_DATA`:
  `sample` (default) or `database`.
- In database mode "today" is the real date (`define('SCHED_TODAY', 'YYYY-MM-DD')` pins one).
- Pages that need an open term show "No open term yet" when there is none (`SCHED_TERM_FREE_PAGES` in
  `includes/scheduling.php` lists the pages that work without one).
- `php modules/scheduling/tools/check-db-source.php` builds a scratch `*_test` database from the
  migrations, checks every `schedDbX()` on empty tables, loads the sample, and checks each one returns
  exactly what the sample returns. CI runs it on MariaDB 10.4.

Done: `schedCurrentTerm()`, `schedTerms()`, `schedTermDeadlines()` (status from `schedDeadlineStatus()`),
`schedTimeBlockRows()`, `schedRoomTypes()`, `schedBuildings()`, `schedRoomRows()`, `schedPrograms()`,
`schedSubjects()`, `schedCurriculum()`, `schedSectionRows()`, `schedTeacherRows()`,
`schedScheduleRowsSource()`, `schedConflictRows()`, `schedConflictTypes()`, `schedLastConflictCheck()`,
`schedAvailabilitySubmissionRows()`, `schedPublishedVersions()`, and `schedCurrentStaffName()` (the
signed-in user's full name); third slice: `schedSpecialClassRows()`, `schedAbsenceRows()`,
`schedCurrentTeacherId()`, `schedTeacherNoticeRows()`, and `schedFacultyDutyRows()` (in database mode
the duties that Faculty Management sends with `duty.updated`, API phase slice 2); fourth slice: `schedCloneSource()`,
`schedLastClone()`, `schedExamPeriods()`, `schedExamJob()` and `schedCalendarFeed()`.
`schedExamTimetable()` stays derived (worked out from the rows) until the exam solver saves its result.
Fifth slice: `schedSetupChecklist()`, `schedAutoAssignProposal()`, and the Super Admin dashboard's
`schedAccountCounts()`, `schedSignInsPerDay()`, `schedAuditCountsByRole()`, `schedFailedSignIns()` and
`schedAccountRequests()`. Sixth slice (needs changes 20–22 below): `schedRoomClosureHistory()`,
`schedRoomUseHistory()` and `schedReturnStats()`. Seventh slice (needs change 23): the AI sources
`schedAiModels()`, `schedAiModelDetails()`, `schedAiTrainingJobs()`, `schedSectionForecast()`,
`schedReturnRiskScores()`, `schedTeacherSuggestions()` and `schedTeacherMatchBest()`. **Every source now
has a database version** (step 2 is complete). What stays empty in database mode until the API phase:
suggested conflict fixes and the Train form's data choices (Faculty Management duties arrive since
slice 2).

Notes on the second slice:

- "The working version" is the open term's schedule with the highest `version_no`; sections, rows,
  conflicts and teacher loads are read from it. A section with no submission row is *not started*;
  `in_progress` shows as *draft*.
- A subject's hours are worked out from its units (1 per lecture unit, 3 per lab unit).
- The teacher's short availability note ("prefers MWF mornings") is no longer typed in the sample: both
  modes work it out from the slots with `schedAvailabilitySummary()` (same text as before for all 13).
- Suggested conflict fixes are not stored: the server's conflict check works them out (step 3), so they
  are empty in database mode for now. Resolved conflicts are history and are not listed.
- A deadline with no date counts as not set (`schedDeadline()` returns null; the deadlines table shows
  "Not set"), and the Conflict Checker shows "not run yet" before the first full check.
- `check-db-source.php` compares three values after a stated adjustment: the sample's teacher loads
  are term-wide totals (the database counts its rows), qualified subjects have no order in the
  database, and conflict types are compared by key.
- Until every source is switched, database mode mixes real tables with the sample for the rest (for
  example the setup checklist and the dashboards).

Notes on the third slice:

- Special classes: only draft, pending (shown as submitted), returned and approved requests of the open
  term are listed (rejected and cancelled are history). The title is the subject code and the kind
  ("CJ311 petition"); students = the section's size, else the students listed, else `student_count`.
  `requested_at` is the time it was sent (null while a draft); the attachment shows its file name.
- Absences: those whose days touch the open term's class dates, cancelled ones left out. The leave
  category label comes from `SCHED_LEAVE_CATEGORIES`; a leave arrives when it is approved, so its
  approved time is the time it was received. Substitutes are keyed `class date:row id` as in the sample.
- The signed-in teacher is `scheduling_faculty.user_id`; a Faculty login with no teacher record sees
  "Your account is not linked to a faculty record yet" (0).
- Teacher notices: the 20 latest of the teacher's login; text = the notice title, icon from its category
  (`SCHED_NOTICE_ICONS`).
- `check-db-source.php` leaves out a section that only a special class names (BSHM-42001 is outside the
  sample's slice of sections) and compares special-class keys sorted (the sample lists them in different
  orders).

Notes on the fourth slice:

- Cloning reads only closed terms. The source version is the term's newest published version, else its
  latest. Per active program: the term's sections and the version's rows; the weekly approved special
  classes are counted (one-time ones are not copied). A row needs review when its teacher is inactive,
  its time block's label has no active block in the open term ("Time block … no longer exists"), or its
  room is inactive (first match wins). The sample's reason text was shortened to match:
  "Teacher Mr. Dan Uy is inactive" (no "(resigned)": the database does not store why).
- Last clone: the open term's newest version with `cloned_from_schedule_id`; its new sections are the
  open term's section codes the source term did not have.
- Exam periods: the open term's `scheduling_exam_periods` (names from `SCHED_EXAM_PERIOD_NAMES`). The
  exam job is the newest finished (`done`) `exam_timetable` job of the term; it ran "on the published
  schedule" when the term had a published version when the job was made. Its settings come from
  `settings_json`, with the defaults the page uses when a setting is missing.
- Calendar link: the teacher login's newest link that is not revoked (a reset revokes the old one);
  classes are always in the feed.
- `check-db-source.php` also checks `schedCloneSource()` for every term and `schedCalendarFeed()` for
  every teacher, and leaves out of the room list an inactive room that only an old term's row uses.

Notes on the fifth slice:

- Setup checklist: time blocks are done when the open term has an active block, rooms when a room can
  be booked (`available`), the clone when the working version was copied from a closed term.
- Auto-Assign: the newest finished (`done`) job of the working version. P11 shows no job alert or
  proposal when there is none (`schedAutoAssignProposal()` returns null). The solver writes its result
  into `result_payload` as JSON: `rows_total`, `proposed`, `locked_kept`, `hard`, `soft`, and `rows`
  (each `section_subject_id`, `faculty_id`, `room_id`, `time_block_id`, `result` = proposed / soft /
  locked); a row whose section subject, room or block is gone is left out. Since API slice 4 also
  `unplaced` (each `section`, `subject`, `reason`: the rows it could not place, listed in the P11 proposal;
  none in the sample) and, for information, `solver`, `scope`, `kept` and `left_out`.
- Super Admin dashboard (system tables): active accounts = `users` with status `active` for the five
  roles; sign-ins = the activity log's `login` entries per day (14 days); actions by role = the activity
  log of the last 7 days without sign-in entries (`login`, `logout`, `login_failed`, `lockout`); failed
  sign-ins = `login_failed` entries per account and day (locked = a `lockout` that day; a login with no
  account shows as "Unknown account"); account requests = pending `password_reset_requests`. The system
  has no new-account or role-change requests and no forwarding, so none shows as forwarded.
- The unused `schedRecentActivity()` was removed.
- `check-db-source.php` compares only the sample's password-reset requests, and checks three cases the
  sample cannot show inside a rolled-back transaction (no active block, no bookable room, the same
  account failing on two days).

Notes on the sixth slice:

- Closed rooms: per room that is not `available` now, the `room_unavailable` conflicts of the working
  version about it (`scheduling_conflicts.room_id`, change 20), open or not; "fixed" = the ones no longer
  open. The conflict check (step 3) must fill `room_id` on room conflicts.
- Room use of closed terms: `scheduling_term_room_use` (change 21), which Close Term (step 3) fills;
  sections = all the term's sections, programs no longer offered included (cloning leaves those out,
  so the two counts can differ, as in the sample: 19 against 16).
- Return statistics: `scheduling_section_reviews` (change 22) of the academic year before the open
  term's. Each review is one row (a section returned and sent again has two), so "reviewed" counts
  reviews; the average is from sent to decided, in days (one decimal). Approve and Return (step 3) must
  add the row. With no review that year the dashboards leave last year's numbers out
  (`avg_review_days` is null).
- The test loader adds sections of the old program to the closed terms to match the sample's section
  counts, and spreads the sample's 312 reviews over the closed terms' sections.

Notes on the seventh slice:

- What each model is (name, simple rule, what it predicts, data source, Train-form methods, rows
  recommended) is `SCHED_AI_MODEL_INFO` in `db-source.php`; the checker compares it with the sample.
- A model shows its active version. With none active it shows Off with the newest version that was in use
  (a roll back makes an older version active again); with no version at all its status is `none`: the
  pages say "Not trained" / "no version yet" instead of "v0", and it never shows Low data.
- Training jobs: `settings_json` holds the method; `result_payload` holds `measures` and `fair_share`. The
  decision is null while the version the job made (`scheduling_ai_models.training_job_id`) is a
  candidate, then `activated` or `kept`.
- Predictions are read only from the model's active version: demand per program (the forecast is for
  the regular term after the open one), return risk per submission of the working version, teacher match
  per empty row (target type `section_subject`, change 23; `reasons_json.terms_taught` from Teaching
  History). The best match of a subject is the highest top candidate among its empty rows.
- The Train form's data choices come from the training data the Python service holds (API phase): in
  database mode the list is empty, the form says so and Start training is disabled.
- The pages also say "No forecast yet" when the demand model has no prediction for next term.
- `check-db-source.php` compares the teacher-match subjects sorted (pages look them up), only the
  sample's suggestion rows, and the details without the Train-form data; four rolled-back cases check
  a roll back, a model switched off, and an activated or kept training job.

| Function | Source |
|---|---|
| `schedCurrentTerm()`, `schedTerms()` | `scheduling_academic_terms` |
| `schedTermDeadlines()` | `scheduling_term_deadlines` (+ phase label, owner, status worked out from the date) |
| `schedTimeBlockRows()` | `scheduling_time_blocks` + `scheduling_time_block_days` |
| `schedRoomRows()`, `schedRoomTypes()`, `schedBuildings()` | `scheduling_rooms`, `scheduling_room_types`, `scheduling_buildings` |
| `schedPrograms()`, `schedSubjects()`, `schedCurriculum()` | `scheduling_programs`, `scheduling_subjects` (+ `kind`, `room_type_id`, change 15–16), the subjects of the term's sections (`scheduling_section_subjects`; later the Curriculum module) |
| `schedSectionRows()` | `scheduling_sections` (+ `assigned_staff_id`, change 18) + `scheduling_section_submissions` of the working version; `updated_at` = the latest of the rows' `updated_at`, the submission and the review (null while the section has no row) |
| `schedSectionStudentRows()` | **No database version yet**: the roster belongs to the Enrollment module (integration phase). In database mode it returns null and P11 View Students says the list comes from Enrollment once connected; the Students column shows "— / max" |
| `schedTeacherRows()` | `scheduling_faculty` (+ `title`, change 17; `employee_no` and `status` since 10 Dec 2026), `scheduling_faculty_qualifications`, `scheduling_availability_slots`, `scheduling_v_faculty_load` |
| `schedScheduleRowsSource()` | `scheduling_schedule_entries` + `scheduling_schedule_entry_meetings` |
| `schedConflictRows()`, `schedConflictTypes()`, `schedLastConflictCheck()` | `scheduling_conflicts`, `scheduling_conflict_types`, `scheduling_schedules.last_conflict_check_at` (change 19) |
| `schedAutoAssignProposal()` | `scheduling_solver_jobs` (job_type `auto_assign`, `result_payload`) + `scheduling_solver_job_sections` |
| `schedSpecialClassRows()` | `scheduling_special_classes` + `scheduling_special_class_meetings` (status `pending` = submitted; `title` = subject code + kind) |
| `schedPublishedVersions()` | `scheduling_schedules` where `status` is published or archived |
| `schedCurrentTeacherId()` | `scheduling_faculty` where `user_id` = the signed-in user |
| `schedAvailabilitySubmissionRows()` | `scheduling_availability_submissions` + `scheduling_subject_preferences` (rank order) |
| `schedFacultyDutyRows()` | `scheduling_faculty_duties` of the open term: the copy of Faculty Management's non-teaching duties that `duty.updated` keeps (change 24) |
| `schedAbsenceRows()` | `scheduling_absence_requests` (`date_from` … `date_to`) + `scheduling_substitutions` (key = class date + meeting) |
| `schedCloneSource()`, `schedLastClone()` | COUNT(*) over the source term's `scheduling_schedule_entries`; `scheduling_schedules.cloned_from_schedule_id` |
| `schedExamPeriods()`, `schedExamJob()`, `schedExamJobPending()` | `scheduling_exam_periods`, `scheduling_solver_jobs` (job_type `exam_timetable`; pending = queued or running) |
| `schedExamTimetable()` | `scheduling_exams` + `scheduling_exam_rooms` (the solver's result). The sample places exams first-fit from the rows |
| `schedCalendarFeed()` | `scheduling_calendar_tokens` (see change 10) |
| `schedAccountCounts()`, `schedFailedSignIns()`, `schedAccountRequests()` | `users`, `activity_logs` (`login_failed`, `lockout`), `password_reset_requests` of the system (User Management) |
| `schedSignInsPerDay()`, `schedAuditCountsByRole()` | `activity_logs`: `login` entries per day (14 days); entries per role without sign-ins (7 days) |
| `schedSetupChecklist()` | active time blocks of the open term, bookable rooms, `scheduling_schedules.cloned_from_schedule_id` |
| `schedAiModels()` | `scheduling_ai_models` (one row per version: the active one per model, else the newest used; status `none` when never trained) + `SCHED_AI_MODEL_INFO` |
| `schedAiModelDetails()` | `scheduling_ai_models` (every version of a model; `test_results_json`, `drivers_json` of the shown one) |
| `schedAiTrainingJobs()` | `scheduling_solver_jobs` (job_type `ai_training`, see change 13; `settings_json`, `result_payload`) + the version it made |
| `schedRoomUseHistory()` | `scheduling_term_room_use` (change 21: booked and open hours per room group, saved when the term closes) + the term's sections |
| `schedRoomClosureHistory()` | `scheduling_conflicts` of type `room_unavailable` by `room_id` (change 20), rooms closed now |
| `schedSectionForecast()` | `scheduling_ai_predictions` of the demand model (sections per program next term, with a range) |
| `schedReturnRiskScores()` | `scheduling_ai_predictions` of the return-risk model (target type `section_submission`: % chance of being returned) |
| `schedReturnStats()` | `scheduling_section_reviews` (change 22) of the last full academic year: reviews, returns, returns per reason, average review days |
| `schedTeacherSuggestions()` | `scheduling_ai_predictions` of the teacher-match model (empty row → best teachers with match %); terms taught from Faculty Management's Teaching History |
| `schedTeacherMatchBest()` | `scheduling_ai_predictions` of the teacher-match model (target type `section_subject`, change 23: the best teacher's match % per empty row; null = no qualified teacher within the limit) |
| `schedTeacherNoticeRows()` | `scheduling_notifications` for the teacher |
| `schedToday()`, `schedNow()`, `schedCurrentStaffName()` | `date('Y-m-d')`, `date('Y-m-d H:i')`, the signed-in user |

The "derived" helpers below them (`schedSection()`, `schedRowCheck()`, `schedRoomStatuses()`,
`schedUnassignedRows()`, `schedConflictCounts()`, `schedSectionCounts()`, `schedReviewItems()`,
`schedPublishChecks()` …) only work on those arrays and can stay, or be
replaced by SQL where that is faster.

The P11 live check (`section-assignment.js`, function `check`) also runs on the server when a row is
saved (`schedCheckCandidate()` in `includes/conflict-check.php`, step 3), with the working version locked
(`SELECT … FOR UPDATE`) so two people cannot book one slot. Keep the two the same. With the database the
modal also asks the server while the user chooses (`live-check.php`, API phase slice 3).

### Database changes the mockups need (migration `database/2026-12-08-scheduling-mockup-ai-changes.sql`)

Do **not** edit `2026-12-03-scheduling-schema.sql` (it is already applied). The 14 changes below are in
`database/2026-12-08-scheduling-mockup-ai-changes.sql` (written 8 Dec 2026, run by `database/migrate.php`
after the 2026-12-03 files; safe to run again). It also adds checks: a returned section or special class
needs its `return_reason` (and a special class its `review_comment`), `token_hint` must be 4 characters,
at most one active version per AI model, and `settings_json` / the AI JSON columns must be valid JSON.
`exam_minutes` now defaults to 90.

1. `scheduling_term_deadlines.deadline_type`: add `'setup_data'` (Admin's setup deadline).
2. `scheduling_academic_terms`: add `campus VARCHAR(100)`.
3. `scheduling_time_blocks.block_type`: add `'pe_nstp'` (PE / NSTP blocks).
4. `scheduling_rooms`: add `note VARCHAR(255) NULL` (e.g. "Aircon repair").
5. `scheduling_availability_slots.kind`: add `'prefer_not'`. The "Outside preferred hours" soft warning
   is raised for meetings in a teacher's *prefer not* hours; times outside every slot count as not available.
6. `scheduling_conflicts`: add `staff_reason VARCHAR(500) NULL` (the reason Staff give for a soft warning
   when they submit; `resolution_note` stays the officer's reason when accepting).
7. `scheduling_special_classes`: add `'returned'` to `status` and `review_comment VARCHAR(500) NULL`, so a
   request can be returned to Staff with a comment like a section (Approval Queue, Submitted Drafts).
8. `scheduling_availability_submissions`: add `load_preference ENUM('full','regular','light') NOT NULL DEFAULT 'full'`
   (Availability & Preferences → Load preference); `willing_overload` can stay.
9. `scheduling_special_classes`: add `attachment_path VARCHAR(255) NULL` (the petition or memo) and
   `student_count SMALLINT UNSIGNED NULL` (students of a petition before their names are listed in
   `scheduling_special_class_students`).
10. `scheduling_calendar_tokens`: add `include_substitute`, `include_proctor`, `include_room_section`
    (`TINYINT(1) NOT NULL DEFAULT 1`) for "What the feed includes", and `token_hint CHAR(4) NOT NULL`
    (the token's last 4 characters, to show the link masked). **Decided (8 Dec 2026): hash only.** The
    table keeps only the SHA-256 hash of the token, so P25 shows the full link once, right after
    Make link / Reset link, and masked afterwards; a lost link is reset. No encrypted copy is stored.
11. `scheduling_solver_jobs`: add `settings_json JSON NULL` (exam settings: slots per day, room set,
    class teacher proctors, max exams per day). Exam slots are 1.5 h, so set `exam_minutes` to 90.
12. New tables `scheduling_ai_models` (one row per version: model, version, method, data range, rows,
    test term, score, rule score, status active / candidate / previous / retired, trained by and when,
    activated by and when, file path, test results and drivers as JSON) and `scheduling_ai_predictions`
    (model version, target type and id, score, reasons, created).
13. `scheduling_solver_jobs.job_type`: add `'ai_training'` and a `model_key` column, and widen the
    `ck_job_target` check so an `ai_training` job needs neither a schedule nor an exam period.
14. `scheduling_section_submissions`: add `return_reason ENUM('lab_split','hard_conflict','teacher_load','room','gap','other') NULL`
    (the Academic Officer picks a category when returning, next to `review_comment`; the Staff dashboard
    and the return-risk model use it). Add the same column to `scheduling_special_classes` (change 7).

### Columns found in step 2 (migration `database/2026-12-08-scheduling-db-source-columns.sql`)

Replacing the sample with queries showed five values the pages use with no column yet. They are in
`database/2026-12-08-scheduling-db-source-columns.sql` (run after the Registrar access file; safe to run
again; no rows).

15. `scheduling_subjects.kind ENUM('GE','Major','PE','NSTP') NOT NULL DEFAULT 'Major'` (PE and NSTP get no
    written exam).
16. `scheduling_subjects.room_type_id` (FK `scheduling_room_types`, NULL = not set yet): the room type the
    subject normally needs; copied to `scheduling_section_subjects.required_room_type_id` and used by the
    special-class check.
17. `scheduling_faculty.title VARCHAR(20) NULL` (Prof., Dr., Engr., Ms., Mr.), shown before the name.
18. `scheduling_sections.assigned_staff_id` (FK `users`, ON DELETE SET NULL): the Staff member who encodes
    the section ("my sections").
19. `scheduling_schedules.last_conflict_check_at DATETIME NULL`: when the full conflict check last ran (a
    check that finds nothing new adds no conflict row).

### History the dashboards read (migration `database/2026-12-08-scheduling-history-tables.sql`)

Three dashboard values need history the tables did not keep. Safe to run again; no rows.

20. `scheduling_conflicts.room_id` (FK `scheduling_rooms`, ON DELETE SET NULL): the room a room conflict is
    about. It stays when the row moves to another room, so "CL-204 closed · 1 of 3 fixed" still counts it.
21. New table `scheduling_term_room_use` (term, room group `computer_lab` / `lecture` / `other`, booked and
    open hours a week, saved at): room use of a closed term, written by Close Term.
22. New table `scheduling_section_reviews` (submission, decision approved / returned, return reason and
    comment, sent at, reviewed by and at): one row per review, so the return statistics and the
    return-risk model see every return, also of sections approved later.

### Teacher match for empty rows (migration `database/2026-12-08-scheduling-ai-prediction-target.sql`)

23. `scheduling_ai_predictions.target_type`: add `'section_subject'`. The teacher-match model ranks
    teachers for an empty row, a section's subject with no schedule entry yet, so the prediction points at
    `scheduling_section_subjects`.

### Events from Faculty Management (migration `database/2026-12-09-scheduling-faculty-events.sql`)

24. New table `scheduling_faculty_duties` (teacher, term, day, start, end, duty type, Faculty Management's
    duty id, received at): the non-teaching duties `duty.updated` sends, one row per day. Faculty
    Management owns them; each event replaces the teacher's duties for that term.
25. `scheduling_absence_requests.meeting_id` (FK `scheduling_schedule_entry_meetings`; required for
    `no_show`, empty for leave): a no-show is one missed class, not the whole day.
26. `sys_integration_event_deliveries.last_error`: why the last try of an event failed, so the sender can
    fix it.

### E-mail of the notices (migration `database/2026-12-09-scheduling-email-delivery.sql`)

27. `scheduling_notifications.email_attempts` (sends that failed; the worker stops at 3),
    `email_error` (why the last send failed, NULL once sent) and `emailed_at` (when it was sent).
28. Index `ix_notif_email` (`email_status`, `id`): the worker reads the waiting e-mails oldest first.

## Back-end phase, step 3: saving forms

With `SCHED_DATA_SOURCE = 'database'` the forms post and save; with the sample they stay previews.

How a page saves (`includes/actions.php`):

1. Right after `schedPreflight()`, before any output, the page calls
   `schedHandlePost('<slug>', ['<action>' => '<handler>', …])`. Each form names its action in a hidden
   `sched_action` field (`schedActionField()`; not `action`, which would hide `form.action` in scripts).
2. On a POST, `schedHandlePost()` checks the sign-in, the CSRF token and the role
   (`SCHED_PAGE_ACCESS`; `full` by default, an action can allow `draft` too), then runs the handler in
   **one transaction**. A handler throws `SchedInputError` with a message for the user: everything is
   rolled back, so a refused save never leaves half a change. Any other error is logged
   (`error_log`) and the user sees "Could not save … Nothing was changed".
3. After the commit it writes the audit log (`logActivity()`, module `scheduling`, action create /
   update / delete, detail "Class Schedule: <message>"), keeps a flash message and redirects back
   (post/redirect/get, 303). `schedRequirePage()` prints the message at the top of the page.
4. With the sample data nothing is saved: the forms keep their preview toast, and a POST that gets
   through anyway only leaves a "Preview only" note.
5. Buttons such as Deactivate are `schedActionButton()`: the preview button with the sample, a small
   form that posts with the database (`data-sched-confirm` asks first).
6. `scheduling.js` checks the fields of a `data-sched-post` form (`checkValidity()`), asks its
   `data-sched-confirm`, and posts it once (a second click does nothing).

Slice 1 (Group 1 setup pages, `includes/actions-setup.php`):

- **P03 Academic Term Setup** (Super Admin). *Save changes* updates the open term and upserts its five
  deadlines; *Open Term* is refused while a term is open, refuses a year and semester that a term
  already has (a planned one is opened instead), saves the deadlines, creates schedule version 1
  (draft) and sends each Admin, Faculty, Staff and Academic Officer account a notice
  (`scheduling_notifications`, category deadline) with its own deadline. *Close term* (new button, with
  a confirm) saves the term's room use per room group (`scheduling_term_room_use`, from
  `schedRoomUseNow()`) and closes it. Deadlines must follow the workflow order. When no term is open the
  page shows the Open Term form; with the database, *View* on a closed term opens it read-only
  (`?term=<id>`).
- **P08 Time Block Customizer** (Super Admin, Admin). Add / edit (the code cannot change; the code is
  unique per term, any case), deactivate, reactivate, delete. Refused: an overlap with an active block
  on a shared day (the page's live check, also on reactivate), removing a day that classes or special
  classes meet on, deleting a block they use. Moving a used block adds 1 to the working version's
  `data_revision` and tells the user to run the Conflict Checker (the server-side conflict check comes
  with the Group 2 slice).
- **P09 Room Management** (Super Admin, Admin). Add / edit (unique code, any case; an empty floor is the
  1st floor). Closing a room (Maintenance or Inactive) flags every row of the working version in that
  room whose section is not approved yet: an open `room_unavailable` conflict with `room_id` and the
  detail "CL-204 is under maintenance until 31 Jul"; saving it closed again updates that detail;
  opening the room again resolves its open flags ("The room is available again."). A change of the
  room's open/closed state adds 1 to `data_revision`.

`tools/check-db-source.php` runs every handler above against the scratch database in a transaction
that is rolled back (19 checks: saved values, refusals, flags, notices, revision).

Slice 2 (Group 2, `includes/actions-assign.php` and the conflict check `includes/conflict-check.php`):

- **The conflict check.** One set of rules, the rules of `tools/check-sample-data.php` (which now also
  checks that `schedFindConflicts()` finds exactly the sample's listed conflicts): teacher, room and
  section overlaps; closed room, too small, wrong room type; teacher not qualified, inactive, outside the
  submitted availability (hard) or in 'prefer not' hours (soft); over the unit limit (one conflict per
  teacher, on the teacher's newest row); a section waiting `SCHED_LONG_GAP_HOURS` or more between two
  classes (soft, on the later class); a row with a teacher or room but no time block. A pair conflict
  goes on the row of the less advanced section (the newer row when both are alike). Not checked: special
  classes (P13 has its own check) and "Room nearly full" (no rule for how full that is).
- **Every save of a row** locks the working version (`SELECT … FOR UPDATE` on `scheduling_schedules`;
  every slice 2 handler takes this lock first, then the section's, so two saves cannot deadlock),
  runs `schedCheckCandidate()` (the Edit modal's lines, word for word) and refuses a hard conflict; then
  writes the row (one meeting per day of the block; the section's first row starts its draft), adds 1
  to `data_revision`, resolves the conflicts the changed row carried ("The row was changed.") and runs
  the full check (`schedSyncConflicts()`): a conflict still found stays (an accepted warning stays
  accepted), one no longer found is resolved ("No longer found by the conflict check."), a new one is
  added. Saving needs a draft version: a published version is refused.
- **P11 Section Assignment Tool.** *Save row*: Staff on their own section while Not started, Draft or
  Returned; the Academic Officer on any section not approved; a locked row is refused until it is
  unlocked; a soft warning needs Staff's reason (kept as the warning's `staff_reason`). When the Academic
  Officer changes a Staff member's row, that Staff member gets a notice. *Lock / unlock* (Academic Officer).
  *Submit for Review* (Staff): every subject needs a full row, no hard conflict, and a reason for every
  soft warning without one; the Academic Officers get a notice. *Return to Staff*: a main reason (new
  select, `SCHED_RETURN_REASONS`; `scheduling_section_reviews` needs it) and a comment of 10 to 500
  characters. *Approve Section*: submitted, every subject filled, no hard conflict. Return and Approve add
  a `scheduling_section_reviews` row and notify the Staff member. *Auto-Assign (Hybrid)* queues a solver job
  (`scheduling_solver_jobs`, `settings_json` `{"scope":"sections"}`, the ticked sections in
  `scheduling_solver_job_sections`); one job at a time per version; the job worker runs it (API phase
  slice 4). *Accept selected rows* checks each proposal row again: rows that pass are written
  (`source` auto_assign), the others are skipped and named. With the database the subject ticks are
  locked (the subjects come from the Curriculum module) and *Save Draft* is gone (each row is saved).
- **P12 Teacher Schedule Mapping.** *Assign* gives an unassigned subject to the selected teacher: a row
  that has a room and time keeps them, otherwise the first time block and room that pass the live check
  are picked (one without a warning if there is one). A teacher with no units to spare is refused with
  the load (no time can change that). *Auto-Assign* queues a teachers-only job
  (`{"scope":"teachers","department":…}`).
- **P15 Conflict Checker.** *Run Full Check* (was *Run Check Now*) runs the full check and sets `last_conflict_check_at`.
  *Resolve*: the suggested fixes are worked out by `schedConflictFixes()` (another teacher, time block
  or room for a row that is not locked or approved; each passes the live check; a free teacher who would
  go over the unit limit is offered last as a warning, as the mockup shows). *Apply fix* checks that the
  chosen fix is still offered, saves it and notifies the encoder. *Accept warning* needs a reason.

`tools/check-db-source.php` adds 22 checks for slice 2: `schedCheckDataDb()` reads the same data as the
sample, Run Check Now keeps the sample's conflicts (ids kept) and clears the loads the database does not
reach, each refusal above, the review rows and notices, the queued jobs, the proposal re-check (also a
proposal row whose time and room were taken after the solver ran), every suggested fix passing the live
check, and a published version refused. `tools/check-sample-data.php` also tests the edges of two rules:
a gap of exactly `SCHED_LONG_GAP_HOURS` counts (one minute less does not), and the live check adds the
new row's units to the teacher's load. Each of 21 deliberate one-line bugs in the handlers and the
check (a mutation test, run once) makes one of the checkers fail.

Slice 3 (Group 3, `includes/actions-review.php`):

- **P20 Submitted Drafts** has no form (the mockup only lists Staff's items and opens P11 or P13).
- **P18 Approval Queue.** *Approve* and *Return to Staff* decide a section with the P11 handlers, and a
  special class request here: it must still be waiting (`pending`), Approve runs the P13 check
  (`schedSpecialClassCheck()`) on data read fresh from the database and refuses a hard line, Return
  needs the main reason (new select, as on P11: `scheduling_special_classes.return_reason` must be set)
  and a comment of 10 to 500 characters. The encoder gets a notice; *Also send by email* marks it
  `email_status = pending` (the job worker sends the e-mail, API phase slice 5). *Approve selected* approves each ticked
  item on its own (a savepoint each): items that no longer pass are skipped and named.
- **P19 Publish.** Typed PUBLISH; every handler of the schedule locks the working version first
  (`schedLockVersion()`). Publishing runs the full conflict check again and the five readiness checks
  on fresh data (`schedPublishChecks(schedPublishInputsDb())`, the same rules as the page), then
  publishes the working version (the term's earlier published version is archived), stops its
  unfinished Auto-Assign jobs, notifies faculty, Staff and the Super Admin (in-app + email) and writes
  the `schedule.published` event to `sys_integration_events` (the mockup's "writes the integration
  event"; the other modules read it in the API phase). After that the rows are read-only: every save
  is refused, and P19 shows "Version N of this term is published". The page reads the version's number
  and status from the new source `schedWorkingVersion()`.
- The special class check and the publish checks now take what they read as a parameter
  (`schedSpecialCheckContext()` / `schedPublishInputs()` for the pages, the `…Db()` versions in
  `includes/conflict-check.php` for a save); a run over 58,349 candidates gave the same result as before.

`tools/check-db-source.php` adds 12 checks for slice 3: the special class check reads the same data from
the database as from the sample (24,314 candidates), each P18 decision and refusal, Approve selected
with skipped items, the publish refusals, and a full publish (version, jobs, notices, event, then saves
refused). A mutation test of 13 deliberate one-line bugs in the handlers was started: 6 were confirmed to
make the checker fail; the other runs were cut short when the local MariaDB crashed (9 Dec 2026), and
they were not repeated (many back-to-back rebuilds of the scratch database caused that crash).

Not built yet: changes after publishing (a new draft version with a change log, as the Confirm
Publish modal says) and opening an older published version read-only (P19 *View*).

Slice 4 (Group 4, `includes/actions-faculty.php`). A teacher changes only their own data: the teacher is
always the signed-in user's faculty record (`schedNeedOwnTeacher()`), never a posted id.

- **P21 Faculty Home, P22 My Schedule, P24 My Absences** have no form (leave is filed in Faculty Management).
- **P23 Submit Availability.** Until the faculty availability deadline (then read-only). The page posts
  the painted cells as JSON; the server checks each cell is on the grid (Mon–Sat, 30 minutes) and not on
  a Faculty Management duty, joins cells that follow each other into `scheduling_availability_slots`,
  replaces the ranked `scheduling_subject_preferences` (active subjects, 20 at most), and saves the load
  preference and the note (255 characters, the column's size: the page allowed 500 before). The form
  becomes `submitted` (a draft form too). The conflict check reads availability, so the working version
  is locked first and the conflicts are synced; the message says how many assigned classes now clash.
  **Changed on the page:** the grid ran from 7:00 AM to 5:00 PM, but the term has an evening block
  (TTh-N, 6:00–7:30 PM) and teacher 7 marked 4:00–6:00 PM, so no teacher could mark the evening block and
  saving would have dropped hours. The grid now widens to cover every time block and the teacher's own
  hours (`schedAvailGrid()`; 7:00 AM – 7:30 PM with the sample).
- **P25 Calendar link.** *Make my link* and *Reset link* store only the SHA-256 hash and the last 4
  characters (`token_hint`) of a new random token (48 hex characters); the token itself stays in the
  session for one page view, where P25 shows the full link once with a Copy button, then masked again.
  Reset revokes the old link at once and keeps its feed settings. *Save* (what the feed includes)
  needs a link; published classes are always in the feed (the box is now disabled). *Add to Google
  Calendar* stays a preview until the feed endpoint (`ics.php`) is built in the API phase.

`tools/check-db-source.php` adds 26 checks for slice 4: the grid covers every block, each teacher's own
hours saved again come back the same (teachers 1 and 7), an evening block, a draft form, the new
conflicts and the message, 12 refusals (off the grid, Sunday, unknown kind or subject, no teaching hours,
load, note length, deadline, no faculty record, a duty cell, …), the slot joining, and every P25 action
and refusal (the hash and hint of the token, the old link revoked, the settings kept).

Slice 5 (Group 5, `includes/actions-special.php` and `includes/actions-clone-exams.php`).

- **P13 Special Class Scheduling.** *Save Draft* needs only the class type and subject (a petition may
  leave the students not counted yet). *Submit for Approval* (Staff) and *Approve and add* (Academic
  Officer) need every field and run the same special class check as the page (`schedSpecialClassCheck()`
  with `schedSpecialCheckContextDb()`): a hard line refuses the save. Staff change only their own
  requests, and only while Draft or Returned; the officer decides submitted ones in the Approval Queue.
  The meetings are stored per day of the block (or the one date). The petition or memo (PDF, JPG or
  PNG, 5 MB at most, checked by its content, not only its name) is stored under
  `storage/uploads/special-classes/` (not served by the web server). Submit tells the Academic Officer;
  Approve tells the teacher and Staff. The sample's IT311 draft (304) still has its hard conflict, so it
  cannot be submitted until Ana moves it, as the page shows.
- **P17 Substitute Assignment Tracker.** *Assign* covers one class of an absence with a teacher who is
  free then: the same free check as the suggestions (`schedTeacherFreeOn()`, now given its data as a
  context: `schedSubstituteContext()` / `schedSubstituteContextDb()`). Choosing another substitute
  replaces the first (both are told). The absence becomes partly covered or covered; the absent teacher
  is told when every class is covered; Faculty Management gets `substitution.assigned`.
- **P10 Clone as Draft.** Copies the sections, subjects and rows of a closed term into the open term's
  draft version, by section code (a missing section is created). Sections that already have rows are
  skipped, so cloning again never changes a draft. A teacher, room or time block that is not kept, or no
  longer exists (inactive teacher or room, block label not in the open term), arrives empty: the row
  needs review. *Copy special classes* adds the closed term's weekly approved ones as draft requests
  (not twice). The conflicts are synced and Staff are told.
- **P14 Generate** queues an exam solver job with the settings (a trial on the draft before publishing;
  one job per exam at a time); the table keeps showing the last finished job until the job worker (API
  phase slice 4) finishes it, as for Auto-Assign. **Publish Exams** needs the published class schedule and a
  job made after publishing: it stores the timetable in `scheduling_exams` and `scheduling_exam_rooms`
  (refused while a subject has no slot), publishes the exam period, tells each proctor and raises
  `exams.published`. **Edit Slot stays a preview**: the timetable is worked out from the job's settings
  (`schedExamTimetable()`) until the solver stores its own result.
- Fixed on the way: the exam timetable stopped with an error when a row had no teacher yet (a cloned row
  needing review, or any row Staff have not finished); such a row now gets a proctor from the pool.

`tools/check-db-source.php` adds 38 checks for slice 5: every P13 save (draft without a count, submit,
approve) and 9 refusals (the sample draft's own hard conflict, a teacher clash, make-up without a
section, a date off the block, a short reason, an unknown teacher, another Staff's request, a submitted
request, the officer editing), the attachment check; the substitute check reads the same from the
database as from the sample (112 cases), Assign until covered and 5 refusals; Clone (count worked out
from the tables, skipped sections, no teachers kept, special classes, 4 refusals); Generate, Publish
Exams (stored exams and sittings, event) and their refusals.

Slice 6 (Group 6, `includes/actions-ai.php`). Only the Super Admin changes a model (P26 full; the
Academic Officer views). P01 Admin Dashboard, the P07 dashboards and P21 Faculty Home have no saving
form (the term filter and Export CSV are GET).

- **Activate v… / Keep v…** decide a finished training job whose version is still a candidate. Activate
  is refused when the version does not beat its simple rule on the held-out term, or when the fairness
  check failed (one teacher over `SCHED_AI_FAIR_SHARE_MAX` % of the suggestions). The active version
  becomes *previous* (roll back possible); one active version per model is kept by the database
  (`uq_ai_model_active`). Keep retires the new version. The Academic Officer is told.
- **Roll back to v…** switches the version used before the active one on again (only a *previous*
  version; a retired one is not). The predictions of a version are made by the prediction service, so
  after a switch they are remade there (API phase).
- **Start training** queues an `ai_training` job with the data, held-out term and method; refused while a
  new version waits for a decision or another training of the model runs. In database mode there is no
  training data until the API phase loads it, so the button stays disabled and the server refuses too.
- **Changed on the page:** a version with no stored test results or inputs (possible for an older or
  imported version) now says so, instead of an empty table with "off by 0.0".

`tools/check-db-source.php` adds 14 checks for slice 6: Activate (statuses, decision, notice), Keep, Roll
back, Start training (with the sample's training data: the job and its settings, then a second job
refused) and 10 refusals (a second decision, the fairness check, a version that does not beat its rule,
an unknown job or decision, a retired or unknown version to roll back to, training while a version waits,
too little data, an unknown method).

**Step 3 is complete:** every page form that saves now saves. Still previews on purpose: P14 *Edit Slot*
(the timetable is derived until the solver stores it), P19 *View* of an older version, P03 opening a
closed term read-only, changes after publishing (a new draft version), and P25 *Add to Google Calendar*
(needs the feed endpoint). Next: the API phase (step 4).

## API phase (step 4)

Planned in slices: (1) the calendar feed, (2) events from Faculty Management (leave, duties, faculty
changes, no-shows) read from `sys_integration_events`, (3) the live checks of P11 and P13 asked of the
server, (4) a worker that finishes queued jobs, (5) sending the e-mail notices.

Slice 1 (9 Dec 2026): **the calendar feed.** `ics.php?t=<token>` answers calendar apps without a
sign-in: the token (48 hex characters) is looked up by its SHA-256 hash (`includes/feed.php`,
`schedFeedLookup()`); a wrong, reset or revoked link, an inactive account or the sample data all get the
same 404. It serves `schedTeacherIcs()` with the owner's P25 settings (`text/calendar`, cached 15
minutes, `noindex`), answers HEAD, refuses other methods (405), and records "last used" at most once
every 10 minutes. The feed now also carries the **proctor duties of published exams** (new source
`schedProctorDuties()` / `schedDbProctorDuties()`, read from `scheduling_exam_rooms`; empty in the
sample, whose exams are a trial). P25 *Add to Google Calendar* is real in database mode: right after
Make link / Reset link it opens Google Calendar with the `webcal://` link; otherwise it is disabled
(the full link is needed and only shown then). Google Calendar can read only a public `https` address,
so it works on the live site, not on `localhost`. `tools/check-db-source.php` adds 5 checks (the source
pair, the lookup with good and bad tokens, reset / revoked / inactive, "last used", proctor duties after
Publish Exams).

Slice 2 (9 Dec 2026): **events from Faculty Management.** `includes/fm-events.php` reads the five events
of the integration design from `sys_integration_events` and keeps one row per event in
`sys_integration_event_deliveries` (consumer `scheduling`). Run it with
`php modules/scheduling/tools/fm-events.php` (database mode; for example every minute from Windows Task
Scheduler or cron; the job worker of slice 4 runs it too). Payloads (`faculty_id` = the id of
`scheduling_faculty`, the one faculty record):

| Event | Payload | What Class Scheduling does |
|---|---|---|
| `leave.approved` | `leave_id`, `faculty_id`, `date_from`, `date_to`, `half_day` (none / am / pm, one day only), `category` (sick / official / personal / other) | An absence to cover in P17 (source leave); the Academic Officer is told when it touches the open term |
| `leave.cancelled` | `leave_id` | The absence is cancelled; substitutes of classes still to come are taken off and told, the Academic Officer too (past ones stay) |
| `attendance.no_show` | `faculty_id`, `meeting_id`, `class_date`, `attendance_id` (optional) | One missed class of the published schedule to cover in P17 (only that class, not the whole day; nothing when the teacher was on approved leave) |
| `faculty.updated` | `faculty_id` and any of `status` (active / on_leave / inactive), `unit_limit` (null = the term limit), `department` (code or name), `qualified_subjects` (codes) | The teacher's record is updated and the draft is checked again; an inactive or on-leave teacher's classes are flagged in P15 ("… is on leave") |
| `duty.updated` | `faculty_id`, `term_id`, `duties`: [{`day` 1–7, `start`, `end`, `type`, `duty_id`}] | Replaces the teacher's duties for that term (an empty list removes them): locked hours in P23, "Teacher not available" in P11 and P15, and the P13 and P17 checks |

Each event runs in its own transaction and is applied once (the same event, or the same leave again,
changes nothing). An event that cannot be used (unknown teacher, bad dates, unknown subject, …) is marked
`failed` with the reason in `last_error` and is not tried again; any other error is tried again, at most
5 times. Each applied or failed event is written to the audit log (user "Faculty Management"). A teacher
with duties but no submitted hours counts as available except on the duties
(`schedCheckAvailability()`), so the duties alone never make every class "outside the hours". The P13
and P17 server checks now read the duties too. `tools/check-db-source.php` loads the sample duties
(source pair `schedFacultyDutyRows()`; the "no duties" adjustments are gone) and adds 12 checks: each
event, the repeats, the refusals with their reasons, the retries, and the no-show of one class.
Not done here: a leave covering the whole term does not set the teacher to on leave by itself (Faculty
Management sends `faculty.updated` for that).

Slice 3 (9 Dec 2026): **the live checks asked of the server.** The P11 Edit Assignment check and the P13
form check still answer at once in the browser, from the data printed with the page (and they are the
only check with the sample data). In database mode they then post the same choice to `live-check.php`,
which runs the same rules on the schedule **as saved now** (`schedLiveRowCheck()` in
`includes/actions-assign.php`, `schedLiveSpecialCheck()` in `includes/actions-special.php`), and its lines
replace the page's own, so a class another user saved after the page opened is seen before Save. A note
under the lines says where they come from ("Checked against the schedule as saved at 4:14 PM."). The Save
and Submit buttons follow the lines shown.

| Check | Posted fields | Same rules as |
|---|---|---|
| `check=row` | `section`, `subject`, `teacher_id`, `block`, `room` | `schedCheckCandidate()` = `section-assignment.js` `check()` |
| `check=special` | `subject`, `group`, `students`, `teacher`, `room`, `block`, `meets`, `date`, `request` | `schedSpecialClassCheck()` = `special-class.js` `check()` |

The answer is `{"ok": true, "lines": [{label, status, text}]}`. A choice that Save would refuse (another
Staff member's section, a locked row, a published schedule, a teacher on leave, …) gives
`{"ok": false, "refused": true, "error"}` with Save's own message, shown as one hard line. Errors: 405 (not
POST), 401 (signed out), 403 (expired page, or a role without full / draft access to the page), 400
(unknown check), 404 (sample data), 500. When the server cannot answer, the page keeps its own lines and
the note says so; Save checks again either way. The check is read only: it runs in one transaction
that is rolled back and takes **no locks** (only Save locks), so users choosing at the same time never
wait for each other. The browser waits 150 ms (P11) / 200 ms (P13) after a change and ignores an answer
for a choice that has changed since. The special check's database context now keeps each teacher's own
submitted hours (the duties are read on their own, as on the page). `tools/check-db-source.php` adds 10
checks: the server's lines equal the page's for every subject of every section the Academic Officer can
change, with each teacher, block and room in turn (1,514 cases), and for every special class request
(158 cases); a class saved by another user is seen and the check writes nothing; the refusals.

Slice 4 (9 Dec 2026): **the job worker.** `includes/worker.php` finishes the jobs the pages queue. One
pass (`schedWorkerPass()`) does three things: (1) applies the waiting Faculty Management events
(`schedFmConsume()` of slice 2, so `tools/fm-events.php` needs no schedule of its own); (2) marks a job
still running after 15 minutes as failed ("The job stopped before it finished …") and tells whoever
started it; (3) runs the queued jobs, oldest first (at most 20 a pass). Run it from the project folder:

| Command | What it does |
|---|---|
| `php modules/scheduling/tools/worker.php` | One pass, then stops (prints what it did) |
| `php modules/scheduling/tools/worker.php --every=60` | A pass every 60 seconds (at least 10) until Ctrl+C; each pass is a new PHP process |
| `--limit=N`, `--quiet` | Jobs per pass (default 20); print only what happened |

Exit codes: 0 = nothing failed, 1 = an event or a job failed, 2 = not in database mode (the loop stops),
3 = another worker is running. On Windows (XAMPP) keep a Command Prompt open in the project folder with
`C:\xampp\php\php.exe modules\scheduling\tools\worker.php --every=60`, or let Task Scheduler run one pass
every minute:
`schtasks /Create /SC MINUTE /MO 1 /TN "SMS2 Class Schedule worker" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\<folder>\modules\scheduling\tools\worker.php --quiet"`.
The container starts `--every=60` in the background before Apache (the `Dockerfile`; HostForge has no
cron); `SMS2_SCHED_WORKER=0` turns it off. The worker needs the database mode (`SCHED_DATA_SOURCE` in
`config/local.php` or `SMS2_SCHED_DATA=database`).

Only one worker runs at a time (a MariaDB lock per database, `GET_LOCK`), and a job is taken with one
`UPDATE … SET status = 'running' WHERE status = 'queued'`, so a job never runs twice. The result is stored
only while the job is still running: a job that publishing failed meanwhile keeps that status. Each
finished or failed job sends a notice to whoever started it (link to P11, P14 or P26) and writes an audit
log line (user "Class Schedule worker").

| Job | What the worker does |
|---|---|
| `auto_assign` (P11, P12) | The **built-in search** below; the result is the proposal P11 shows. `infeasible` when a row could not be placed |
| `exam_timetable` (P14) | `schedExamTimetable()` with the job's settings: `feasible`, or `infeasible` when a subject has no slot (they are named); the notice gives the exams and sittings. P14 *Edit Slot* stays a preview |
| `ai_training` (P26) | Fails with "Training needs the Python training service, which is not connected yet. No new version was made." |

**Auto-Assign search.** The design gives Auto-Assign (and the exam timetable) to an OR-Tools CP-SAT
service. Until one is connected, a built-in search does the work and writes the same `result_payload`, so
the pages stay the same when the service takes over. Hybrid, as on the page: locked rows are kept and
listed; rows that pass the check stay as they are; empty rows, half-filled rows, rows with a hard
conflict, and rows whose teacher is no longer active or qualified are placed again; sections approved
meanwhile are left out. The teachers-only job of P12 fills only subjects with no teacher, with a teacher
of the department, and keeps a row's room and time. Each row is put in its best free place: no "prefer
not" warning if possible, inside the teacher's preferred hours, the lightest load, the smallest room
that fits, and what the row has now kept where it can. It tries the most constrained order first, then 30
other orders from a fixed seed (the same data gives the same proposal), and keeps the run that places
the most rows, then the one with the fewest soft warnings. Every proposed row is checked last with
`schedCheckCandidate()` against all the others, so a proposal never holds a hard conflict, and *Accept
selected rows* checks each row again. A row that cannot be placed is listed with its reason: the rule
that closed the last places, in this order: the section's free times, the teachers' units, their
available hours, their other classes, the rooms (for example "Ms. Kristine Bautista already teaches at
every time that is free for BSIT-41006 and inside the available hours, and Mr. Paolo Garcia has no
units to spare"). **Changed on the page:** the P11 proposal modal lists these rows under "Could not be
placed" (none in the sample, so the sample page is unchanged).

**Fixed on the way:** the CLI tools now start with `tools/cli-base.php`, which gives `config/config.php`
the site's web address (a copy under XAMPP's `htdocs` is served at `/<folder>`, any other at the web
root; `SMS2_BASE_URL` still wins). Before, a notice sent from the command line (also by
`tools/fm-events.php` of slice 2) stored a link like `modules/scheduling/tools/modules/scheduling/…`.

`tools/check-db-source.php` adds 7 checks: an Auto-Assign job of P11 (the proposal is accepted row by
row, the sections have no hard conflict left, no other row moves, the rows not placed are exactly the
subjects still empty, and the proposal lists them), a teachers-only job of P12, an infeasible job with its
reason, an exam job (its payload equals `schedExamTimetable()`), a training job (failed, with a notice),
the 15-minute timeout, and one whole pass (an event and a job).

Slice 5 (9 Dec 2026): **e-mail of the notices.** The design sends e-mail for deadlines, returns and
publishing (Sitemap, "Notification"). A notice saved with `email_status = 'pending'` (the last argument of
`schedNotifyUsers()` / `schedNotifyRoles()`) is now sent by the job worker, at the end of each pass
(`schedMailPending()` in `includes/notices.php`), with the site's own mailer (`smsSendMail()` in
`includes/mail.php`): the SMTP server set in **User Management → System Settings → Notifications /
Email** (host, port, encryption, user name, password, sender). Needs migration
`database/2026-12-09-scheduling-email-delivery.sql` (changes 27–28 above).

| Notice | E-mail |
|---|---|
| P03 Open Term: "<term> is open" with each role's deadline | Always |
| Deadline reminders (new, made by the worker, below) | Always |
| P18 Return to Staff (a section or a special class request) | When *Also send by email* is ticked (it is by default) |
| P19 Publish: faculty, Staff, Super Admin | Always |
| P14 Publish Exams: "Your Prelim proctor duties" to each proctor | Always (new) |
| Every other notice (submissions, approvals, substitutes, job results, Faculty Management events, AI) | In SMS 2 only (`not_required`) |

What happens to a waiting e-mail (`email_status`):

| Case | Result |
|---|---|
| The mail server takes it | `sent`, `emailed_at` set |
| The server refuses this e-mail (for example a bad mailbox) | Tried again next pass (`email_attempts`, `email_error`); `failed` after the 3rd refusal |
| The server cannot be reached or refuses the sign-in | The pass stops (the other e-mails wait); nothing counts against the e-mail; tried again next pass |
| The account is not active, or has no valid e-mail address | `failed` with the reason, not sent |
| Still waiting after 7 days (too late to help) | `failed` ("Not sent within 7 days.") |
| SMTP not set up (no host) | Nothing is tried; the e-mails wait (the worker says so) |

At most 30 e-mails a pass, oldest first. Each e-mail has the subject "Class Schedule: <title>", says
"Hi <name>", gives the notice and an **Open in SMS 2** button, as HTML and plain text. Its link must be a
full address: the site address is `SMS2_APP_URL` in the environment or `SMS2_LOCAL_APP_URL` in
`config/local.php` (scheme and host only, for example `https://sms2.example.edu.ph`; the folder comes from
the notice's own link), else `http://localhost`. **Set it on the live site** (HostForge: an environment
variable), or the buttons point at `localhost`. The pass writes one audit line ("e-mails of the notices:
3 sent, 0 failed").

**Deadline reminders** (`schedDeadlineReminders()`, each pass, the open term only): for each deadline of
P03, a notice with e-mail 3 or 2 days before (title "Deadline reminder: Faculty availability", message
"Faculty availability closes Fri, 24 Jul (in 3 days). Your availability and preferences are not submitted
yet.") and on the last day: the day before ("Deadline tomorrow: …"), or on the day itself if
the worker did not run the day before ("Deadline today: …"). So each person gets at most two reminders for
a deadline, and only while they still have work left:

| Deadline | Who is reminded | Until |
|---|---|---|
| Setup data | Admins (`sms_admin`) | Time blocks and rooms are set up (the Overview setup checklist) |
| Faculty availability | Each active teacher with an account | They submit (a draft does not count) |
| Section drafts submitted | Each Staff member, with their sections not submitted (5 named, "and N more") | Every section of theirs is submitted (a returned one counts again) |
| Review & approval | Academic Officers | No section and no special class request waits for review |
| Publish schedule | Academic Officers | The schedule is published |

A reminder is not sent twice for the same deadline date; when the date is moved in P03 the new date gets
its own reminders. The reminder opens the page of that step (Overview, P23, P11, P18, P19).

`tools/worker.php` prints one line per reminder and per e-mail (`sent`, `retry`, `failed`); exit code 1
also covers a failed e-mail or reminder. `--every` says once at the start when e-mail is not set up. In
the tests e-mail is never sent for real: `tools/check-db-source.php` blanks the SMTP host of the scratch
database and passes its own sender, and adds 8 checks (the full links; sent; refused 3 times; server
unreachable; bad address, inactive account, older than 7 days; not set up; the reminders with several
dates, no repeat, a moved date and a published schedule; one worker pass that sends the reminders it
makes) and extends 2 (P03 Open Term and P14 Publish Exams wait for e-mail). To see an e-mail on your own
computer, point System Settings at a local SMTP catcher (for example smtp4dev or Mailpit on
`localhost:25`, encryption none) instead of a real mail server.

## P11 layout (10 Dec 2026)

P11 was redone after the user's new mockups (5 screens), for **every role** (decided 10 Dec 2026):

- **No `?section`: the section list** "Recently Created / Uploaded Sections": search, filters Program /
  Year Level / Semester / Academic Year / Status (+ Encoder for everyone but Staff), and per section the
  code, program, year, semester, students (enrolled / max), encoder, status (+ "N critical"), last
  updated (`updated_at`, newest first) and the actions view (eye) and edit (pen, only if the user may
  change it). The Academic Officer keeps the counters, the selection and Auto-Assign with its proposal.
  There is no "+ New Assignment" button (the user chose to leave it out: sections come from the Registrar).
- **`?section=CODE`: one section.** A header strip (Section, Program, Year Level, Students, Subjects
  Assigned, Term, + Encoder and Status), then two tabs (`?tab=students` opens the second):
  - *View Assign Table*: Subject, Teacher (initials avatar), Room, Day, Time, Type (Lecture / Lab / PE),
    Result (No Conflict / Warning / Critical with the reason: `schedResultBadge()`), pen; under it the
    No Conflict / Critical / Warning cards, then Save Draft (sample only) and Submit for Review for Staff,
    or View conflicts / Return to Staff / Approve Section for the Academic Officer. Admin and Super Admin
    view only.
  - *View Students*: Students, Room Capacity (the smallest room the section uses), Regular, Irregular,
    Capacity Used; the roster (search, Type, Schedule Check, Export CSV) from `schedSectionRoster()`; the
    eye opens the student's classes, the calendar their week (a red border = two classes at the same time).
- **Edit Assignment** now has a Subject select (switch subject without closing), shows "Old → New"
  teacher with load and availability, and the same 5 live-check lines as before (the check itself did not
  change; it is still word for word `schedCheckCandidate()`). `&edit=1` opens the first row that needs work.
- **Submit for Review** lists clean rows, soft warnings and hard conflicts and asks a reason only for a
  soft warning that has none yet.

`tools/check-sample-data.php` check 21 covers the students: `updated_at` set exactly when the section has
rows and not before its submission or review; enrolled ≤ max; unique 9-digit student numbers and names;
each class taken is in that section's curriculum; regular students take the whole curriculum at home,
irregular ones at least one class elsewhere; every schedule check recomputed; no class over its room's
capacity; at least one clash shown.

## P12 layout (10 Dec 2026)

P12 was redone after the user's 3 mockups. Who can open it did not change (Academic Officer full; Admin and
Super Admin view only).

- **No `?teacher`: the faculty list.** Cards: faculty, available, limited or full, subjects without a
  teacher. Tab *Faculty Load* (`?view=` empty): filters Academic Year, Department (`?dept=` preselects
  it), Faculty (full-time / part-time), Program (programs whose sections have a subject the teacher can
  teach: `schedTeacherPrograms()`), Status, the max load of the term (read only, set in Term Setup) and a
  search (name, employee number, department); per teacher the avatar, name and employee number,
  department, load bar (units of the term against the limit), maximum load, classes and hours a week in
  the draft, status and the eye. Status (`schedTeacherLoadStatus()`): Unavailable (on leave or inactive),
  Over the limit, Full, Limited (1 to `SCHED_LOAD_LIMITED_LEFT` = 5 units left), Available. The mockup
  counted hours; the limit is in units (schema, P03), so the load stays in units and the hours are shown
  beside it.
- Tab *Subjects Without a Teacher* (`?view=unassigned`): one row per subject of a started section with no
  teacher, the ones with a suggestion first. **Suggested teacher** (`schedUnassignedSuggestions()`): the
  teacher-match model's candidate where it ranked the subject (marked AI, with the match % and terms taught),
  else the active qualified teacher with the most units left (the lightest load, as Auto-Assign prefers).
  The suggestions count against each other, so no teacher goes over the limit; the subjects the model
  ranked go first, then those with the fewest qualified teachers. When nobody is left the row says why
  (nobody qualified, or every qualified teacher full; the full list is the tooltip and the CSV). Academic
  Officer: a teacher select (the suggestion picked; teachers with too few units left are greyed) and
  Assign (`assign_teacher`, the step 3 handler: the time and room come from the live check), and
  Auto-Assign teachers for a department. Export CSV.
- **`?teacher=ID`: one teacher.** Header (name and employee number, department, classes, max load,
  current load, weekly hours, status), tabs *Table View* (Assigned Classes: subject, section, day and time,
  room, units, result, eye = the section in P11, calendar = show it in the Calendar View) and *Calendar View*
  (`?view=calendar`: the week over the submitted availability and Faculty Management duties), Export (CSV
  of the classes) and View conflicts. Under the table: the subjects without a teacher that this teacher is
  qualified for, with Assign for the Academic Officer (off when the teacher is not active or has too few
  units left). With the sample, a teacher's load counts classes outside the 19 sample sections, so a line
  says when the listed units are fewer than the load (in database mode they are the same).
- The teacher source now has `employee_no` and `status` (columns of `scheduling_faculty` since the first
  schema; no migration needed).

`tools/check-sample-data.php` check 22: employee numbers unique (EMP-0000), status valid; one suggestion per
subject without a teacher, in the same order; only active qualified teachers; the model's pick used where it
ranked the subject; nobody over the limit with every suggestion counted; "nobody" only when no qualified
teacher has units left; the sample shows a model pick, a rule pick and a subject nobody can take.

## P15 layout (10 Dec 2026)

P15 was redone after the user's 2 mockups. Who can open it did not change (Academic Officer full; Super
Admin, Admin and Staff view only); the handlers did not change (`run_check`, `apply_fix`, `accept_warning`).

- **The list.** Four cards, one per group of conflict types (`schedConflictCategory()`,
  `SCHED_CONFLICT_CATEGORIES` in `page-data.php`): *Teacher* (teacher overlap, teacher not available, load
  limit, missing qualification, outside preferred hours), *Room* (room double-booked, unavailable room, room
  type mismatch), *Section* (section overlap, long gap, missing meetings), *Capacity* (over capacity, room
  nearly full). Each counts the open conflicts. The card holding the table has *Run Full Check* (Academic
  Officer) and a line with the open high / medium counts, the accepted warnings and the last check.
  Filters Type (the four groups), Severity, Program; the address filters `?section`, `?teacher`, `?type`
  (one conflict type, from the Academic Officer dashboard) and `?room` still show as removable chips.
  Columns: Type (group pill + the conflict type), Findings (one sentence, e.g. "Ms. Joy Aquino is assigned to
  BSIT-41005 (IT302) and BSIT-41003 (IT302) on MWF 9:30 – 10:30 AM", a grey line saying what to do, and the
  Staff reason when there is one), Date & Time (when the check found it), Affected (sections), Encoder,
  Severity (**High** = hard conflict, **Medium** = soft warning), Action (*Resolve* for the Academic Officer,
  *View* for the others). Export CSV.
- **`?conflict=ID`: one conflict** (a page, not a modal any more). *Back to Checker*; the card *Clashing
  Classes* (for an overlap; otherwise the conflict type) with a one-line summary and a card per class
  (section and status, subject, days and time, room, teacher, encoder; the clashing room or teacher in red),
  with the swap icon between two classes. Hard conflict: *Suggested Fixes* as a table (Option = the row it
  changes → the change; Status = *No new conflict* or *Over unit limit*), *Open in Section Assignment Tool*,
  *Change Teacher* (teacher conflicts: P12 on that teacher) or *Find a Free Room* (room conflicts: P16 with
  the day, time, room type and seats), Cancel and *Apply fix*. Soft warning: the reason box and *Accept
  warning*; an accepted warning shows its reason. View roles see the same without the radios and forms;
  Staff get *Open in Section Assignment Tool* only for rows they encoded.
- A conflict that is no longer open (fixed, or cleared by the last check) sends the address back to the list
  with a message, so *Apply fix* lands on the list with "Fix applied …".
- With the database the fixes are worked out for the one conflict shown (`schedConflictFixes()`), not for
  every row of the list.

## Notices in the bell (10 Dec 2026)

Before this, the notices the handlers write (`schedNotifyUsers()`, `schedNotifyRoles()`, the worker, the
deadline reminders) were only e-mailed and listed on the Faculty pages (P21, P22): the bell in the header
read only the CRAD research notices, so Staff, the Academic Officer and the Admins saw nothing in the system.

Now `includes/notifications.php` (the bell: `api/notifications.php`, polled every 15 s) adds
`schedBellItems()` of `includes/bell.php`: the user's 20 newest `scheduling_notifications`, first in the
list, with an icon per category, the title, the message (left out when it only repeats the title), the time
and the link (`link_url`, else the Class Schedule overview). A click marks it read through the bell's own
POST (`batch_key` = `schedule:<id>`): `is_read = 1`, `read_at = NOW()`, only for the recipient's own row.
No migration: `is_read` and `read_at` are in the first schema. The file loads only `db()`, not the module,
and a missing table or database leaves the rest of the bell working. With the sample data nothing is
saved, so the bell has no Class Schedule notices.

## P16 layout (10 Dec 2026)

P16 was redone after the user's 2 mockups. Who can open it did not change (Super Admin, Admin, Academic
Officer full; Staff and Faculty view; the Registrar still cannot open it, although the mockup was drawn with
the Registrar's sidebar).

- **The table.** Cards: Rooms (that match the filters), Free, Occupied, Reserved ("… now" when the period is
  now). Filters Day (Monday to Saturday, today marked), Time Block (*Now* = the current time, *Whole day*,
  then each time range of the term's blocks with the days that use it), Room Type, Building, Min Seats, and
  *Check Availability* (GET). Links from other pages that pass `from` / `to` still work (a range that is not
  a block shows as "(asked)"); `type=any` = all types. One row per room: No, Room, Type, Capacity, Building
  (name and floor), Status, Details, and the calendar button (Weekly Use). Export CSV.
- **Status** (`schedRoomStatuses()`, a derived helper that replaced `schedFreeRooms()`): *Occupied* = a
  schedule row of the room overlaps the period (draft, submitted, approved or published, so a room shown free
  is free everywhere; details: time in red, section, subject, teacher, section status; up to 3, then "+N
  more"); *Reserved* = a weekly special class (submitted or approved) holds it (details: time, subject,
  kind, group, approved or waiting); *Maintenance* / *Inactive* = the room cannot be booked (until when, and
  the note); else *Available* with the free window around the period. A one-date special class (today or
  later) on that weekday is a note on the row ("Reserved on Sat, 22 Aug only"): the room is free the other
  weeks. The mockup's "Reserved CRAD" (research defences) has no data source in this system yet.
- **`?room=CODE`: Weekly Use.** *Back to Table* (keeps the filters), *Edit room* for the Admin roles, the room
  facts and a Monday–Saturday grid (`schedRenderWeekGrid()`): blue = draft / submitted, green = approved,
  amber dashed = weekly special class; the chosen day is highlighted. Below: one-date reservations and
  *Show as a table*. A room under maintenance says its classes must move.

`tools/check-sample-data.php` check 23: for every day and every block time (and the whole day) each room's
state matches a plain search of the rows and special classes, the rows listed are all of them, and a free
room's window holds no class and ends where a class starts or ends (or at campus hours); the sample shows a
free, an occupied, a reserved and a closed room.

## P17 layout (10 Dec 2026)

P17 was redone after the user's 2 mockups (the table and the Assign Substitute modal). Who can open it did not
change (Academic Officer full, Super Admin view). It still follows the process: absences arrive on their own
(approved leave from Faculty Management, `leave.approved`; missed classes from Attendance,
`attendance.no_show`), only the leave category reaches Class Scheduling (documents stay in Faculty
Management), and each class gets a substitute or a make-up class (P13).

- **The table.** Cards: Substitutions in the month (the classes to cover), Needed, Assigned, Hours covered
  (length of the covered classes). The mockup said "this month"; the sample's absences are in August while
  "today" is 20 July, so the page shows a month: `?month=YYYY-MM`, by default this month if it has absences,
  else the next month that has, else the last. Filters Status and Reason. One row per class
  (`schedSubstituteClassRows()`): Date (and time), Absent Teacher (avatar, name, EMP no.), Subject / Section
  (and room), Substitute (or —), Reason (the leave category, or *Missed class*; below it *Approved leave* or
  *Recorded by Attendance*, and AM / PM for a half day), Status (*Pending* / *Assigned*), Action: the eye
  (details) and, for the Academic Officer, *Assign* on a pending class.
- **The eye: `?absence=ID`** (`&class=DATE:ROW` marks the class). *Back to Substitutes* (to the absence's
  month), *Reason for the absence* as a table (absent teacher, reason, type, dates, from, approved /
  recorded, received here, classes affected) with the note that documents stay in Faculty Management, then
  *Classes to cover* (Assign / Change, Make-up class). An absence no longer listed (Faculty Management
  cancelled the leave) goes back to the list with a message. A "Process" card was tried and removed at the
  user's request.
- **Assign Substitute modal** (one per Assign / Change button): date and time, room, absent teacher and reason
  (and who covers it now); *Available teachers (qualified for the subject)*: every qualified teacher, free or
  *Unavailable* with the reason (teaches another class then, duty, on leave, already covering, special class,
  not available in the availability form), the load in units and *Pick*; then up to 5 *Other free teachers
  (not qualified)*. The best free teacher is picked already and marked *Suggested*. *Assign and Notify* posts
  `assign_substitute` (the step 3 handler, unchanged); links: *Schedule a make-up class instead*, *Check room
  availability*. When nobody is free the button is off and the page says to schedule a make-up class.
- `schedSubstituteCandidates()` (derived) lists every other active teacher for one class, free first, then
  qualified, under the unit limit, not "prefer not", lightest load; `schedSubstituteSuggestions()` is now its
  first free teachers (same result as before).

`tools/check-sample-data.php` check 24: the table lists every class of every absence once, by date and time,
with the right hours; each modal list holds every other active teacher once, free or not exactly as
`schedTeacherFreeOn()` says, free ones first, with the right "qualified"; the suggestions are its first free
teachers and a covering substitute is free.

## P08 layout (10 Dec 2026)

P08 was rearranged after the user's mockup; the data, the checks and the handlers did not change, and who can
open it did not change (Super Admin and Admin full, Academic Officer view).

- **Add Time Block** is on top, across the page (Super Admin, Admin): Block Code, Start, End and Use on one
  line, then Days (in a box) with *Clear* and *Add Time Block* on the right; the live overlap check shows
  below. Use is now marked required (it always has a value). Start and End stay lists of times (every 30
  minutes) instead of the mockup's text boxes, so a time cannot be typed wrong.
- The day-pattern chips (All, Mon/Wed/Fri, Tue/Thu, Sat, Other, counts in green) sit between the form and the
  table; the table (Code, Days, Time, Length, Use, Status, edit / deactivate, reactivate / delete) takes
  the full width. The mockup's "Owner" column heading is read as Days; its counts (All 38 …) were
  examples: the page counts the term's blocks.
- The overlap message names the days ("No overlap with other Tue/Thu blocks") instead of "the chosen days".

## P13 layout (10 Dec 2026)

P13 was rearranged after the user's mockup (the Staff view); the data, the live check and the handlers did not
change, and who can open it did not change (Academic Officer full, Staff draft, Super Admin and Admin view).

- One column: the **New Special Class** form (or, when a request is open and cannot be edited, its detail)
  across the page on top, then **My Requests** (Staff) / **Requests** (others) as a full-width table
  (Request, Type, Status).
- The form has three columns on wide screens: Class type, Subject, For (a section, or irregular students);
  Students, Teacher (its load note), Room (*Find a free room*); Meets, Time block, Date or the term's dates;
  then Reason. The mockup has no *For* and no *Meets*; both stay, since a class for a section takes the
  section's size and a make-up meets once. The mockup's *Edit list* under Students has no data source
  (students are not stored per request until the Enrollment integration): the names go in the attached file.
- The **live conflict check** stays under Reason (the mockup leaves it out): it is the process step that keeps
  a hard conflict from being submitted.
- Staff's button reads **Submit for Review** (the mockup's words; it was "Submit for Approval"); the
  Academic Officer's still reads *Approve and add*.
- The request detail is a label / value table (like P17). Staff no longer see "Open in the Approval Queue"
  as plain text (they cannot open that page); they keep *View in Submitted Drafts*.

## P14 layout (10 Dec 2026)

P14 was rebuilt after the user's 3 mockups (Configure Exam Schedule, the "Optimization Engine Running" window,
the result table). Who can open it did not change (Academic Officer full, Super Admin view); the mockups show
the Registrar's sidebar, as on P16.

- **Configure Exam Schedule** (officer) across the page: Exam Type, Academic Year and Semester (the open
  term, read only), Program (`''` = all), Dates (from the exam period, read only), Rules; on the right Year
  Level Scope (1st to 4th Year switches + Select All, `schedExamYearLevels()`), Daily Time Window (Early
  start, Last end, exam length in hrs + mins), Allow Exam Days (Mon to Sat) and Rooms, then **Generate
  Timetable**. The three rules of the mockup are always on (shown checked, not editable); the two old
  options stay (at most 2 exams per section a day, the class teacher proctors their own section).
- **Slots come from the time window** (`schedExamSlots()`): exams of the chosen length, 30 minutes apart
  (`SCHED_EXAM_GAP`), from the early start until the last end. The form shows the slots as you type (same rule
  in `exam-timetable.js`). "Slots per day" is gone from the form; a job with no window (made before this
  change) still uses the first N of `SCHED_EXAM_SLOTS`. The sample job now has a window (7:30 AM to 6:30 PM,
  1 h 30 min exams), so its afternoon slots moved to 1:30 / 3:30.
- **Settings** (`schedExamSettings()`, used by the page, `schedDbExamJob()`, the worker and Publish Exams):
  period, slots_per_day, rooms, own_teacher_proctors, max_per_day, program, year_levels (`[]` = all),
  days (1 = Monday … 6 = Saturday), window (`{start, end, length}` or null). They are stored in
  `scheduling_solver_jobs.settings_json`; no new column. `schedExamTimetable()` places only the sections of the
  program and year levels, only on the allowed days, in the window's slots.
- `schedActGenerateExams()` refuses: an unknown program, no year level, a level outside the list, no section
  in the scope, no day or Sunday, no exam date on the chosen days, a last end before the start, an exam shorter
  than 30 minutes or longer than 4 hours, an exam that does not fit the window.
- **Optimization Engine Running**: with the database it opens while the newest exam job of the term is queued
  or running (new SOURCE `schedExamJobPending()` → `schedDbExamJobPending()`), shows the job's real state
  (queued = waiting for the job worker; running = placing the exams) with a moving bar but no made-up
  percentage, and the page checks again every 5 seconds until the job is done (*Hide and keep working* stops
  that; the officer still gets the notice). The form then shows the running job's settings. Super Admin sees
  a one-line note instead. With the sample data, Generate plays the four steps (marked *Preview*), then shows
  the preview message.
- **Result**: filters Academic Term (the open term only: exams are made per term), Program (the mockup's
  "Department": sections belong to programs), Faculty (proctors), Year Level, Section, and a search (section,
  subject, room or proctor; the mockup's "section name / advisor" have no data). **Table View** has one row
  per section sitting: Date, Time, Subject, Section, Room, Proctor (avatar, employee number), Status, and the
  Edit Slot pencil (moves the subject for all its sections). **Calendar View** (`?view=calendar`) is a grid of
  exam days × slots, one box per subject, following the same filters.
- **Status** comes from the new derived `schedExamIssues()`: each sitting checked again against the others and
  today's data (section / room / proctor twice at a time, more exams a day than allowed, room too small, room
  closed, proctor on leave; names in `SCHED_EXAM_ISSUE_NAMES`). A solver timetable has none, so every row reads
  *No conflict* (trial on the draft), *Ready to publish* or *Published*; an issue would show once a room closes
  or a leave is approved after the job ran, or once Edit Slot saves (still a preview).
- **Run Validation** (`?validate=1`) runs that check and says what it found. **Proceed to Publish** opens the
  Publish Exams window; it is locked (with the reason) on a trial on the draft, when published already, when
  a subject has no slot or when a sitting has an issue.
- Checker: sample check 25 (settings round trip, a scoped job on Mon / Wed / Fri 7:00 AM to 6:00 PM with
  2 h 30 min exams, validation of a clash made by hand); `check-db-source.php` checks the new refusals, the
  stored settings and the pending job.

## P14 data per role, and no classes on exam days (10 Dec 2026)

Who gets what from the exam timetable (as the Sitemap's hand-offs say):

| Role | What they get |
|---|---|
| Academic Officer | P14 in full; a notice (bell + e-mail) when an exam job finishes |
| Super Admin | P14 view only; a line while a job is queued or running |
| Faculty | After **Publish Exams**: a notice "Your Prelim proctor duties", the duties in **P22 My Schedule** (Proctor duties card, the week grid as striped "Proctor" boxes, the list), in the **P21 Faculty Home** "Today" list, and in the calendar feed (P25). A trial timetable gives no duties. |
| Staff, Admin, Registrar | Nothing (no P14 access, as in the Sitemap; the user kept the Registrar out on 10 Dec 2026). Students see their exams in the SMS 2 student portal (`exams.published` event). |

New: `schedProctorWeek($teacherId, $monday)` (DERIVED, week items of kind `proctor` from `schedProctorDuties()`).

**No regular classes on exam days** (decided by the user on 10 Dec 2026): every Monday to Saturday of the term's
exam periods (`schedExamBreakDates()`, from Academic Term Setup, published exams or not) has no regular class.
`schedTeacherWeek()` marks those meetings `no_class` (with the reason, e.g. "Prelim exams"): P22 shows them as
dashed "No class" boxes with a note on top of the week, P21 does not count them as class meetings ("12 off for
exams"); the calendar feed adds them to the classes' EXDATE; `schedAbsencesFrom()` asks no substitute for those
days (an absence with nothing to cover now counts as covered). The exam solver already treats those days as
exam-only (it checks rooms, sections and proctors against the other exams, not against classes).
Checker: sample check 26; `check-db-source.php` checks that publishing the exams gives every proctor exactly
their sittings.

## Notices between roles (10 Dec 2026)

With the database, every hand-off sends a notice to the bell of the role that must act next (`scheduling_notifications`;
✉ = also by e-mail through the worker). The signed-in user is never told about their own action. Sample mode saves
nothing, so it sends none.

| When | Who is told | Opens |
|---|---|---|
| P03 Open Term (Super Admin) | Admin, Faculty, Staff, Academic Officer: their deadline ✉ | their first page |
| P03 Save changes: a deadline moved **(new)** | only the role whose deadline moved ✉ | their first page |
| P03 Save changes: class dates moved **(new)** | Academic Officer, Staff, Faculty ✉ | Overview |
| P03 Close term **(new)** | every role of the module | Overview |
| Deadline reminders (worker) | whoever still has work left ✉ | their page |
| P09 a room in use is closed **(new)** | Academic Officer; the Staff of each section with a flagged row | Conflict Checker; the section |
| P09 the room is open again **(new)** | Academic Officer | Conflict Checker |
| P10 Clone as Draft (Admin) | Staff | Section Assignment Tool |
| P23 Submit Availability (Faculty) **(new)** | Academic Officer ("submitted" / "updated", hours, subjects, load, new clashes) | the teacher in P12 |
| P11 Submit for Review (Staff) | Academic Officer | Approval Queue |
| P11 / P12 / P15 the officer changes or assigns a Staff row | that Staff member | the section |
| P15 Accept warning **(new)** | the Staff member of the section, with the reason | the section |
| P18 Approve / Return | the Staff member (return with the reason) | Submitted Drafts |
| P13 Submit special class (Staff) | Academic Officer | Approval Queue |
| P13 approved and added | the requester, the teacher, Staff | the class |
| P19 Publish | Faculty ✉, Staff ✉, Super Admin ✉, **Admin ✉ and Registrar ✉ (new)** | My Schedule / Overview / Publish |
| Leave approved / cancelled, missed class (Faculty Management) | Academic Officer; the substitutes of a cancelled leave | Substitute Tracker |
| P17 Assign substitute | the substitute, the one replaced, the absent teacher when all covered | My Schedule |
| P11 Auto-Assign / P14 exam job finished (worker) | whoever started it | the page |
| P14 Publish Exams | each proctor ✉, **Super Admin (new)** | My Schedule; P14 |
| P26 a model version switched on | Academic Officer | AI Model Training |

Tests: `check-db-source.php` "Notices: …" (each new notice reaches every user of the role, and nobody else).

## Demo database: data passing between the roles (10 Dec 2026)

`tools/demo.php` builds **`sms2_demo`**, a small term in which every hand-off really saves and really reaches the
next role's bell, to show the module to the panel. The real `sms2_db` is only read (to copy the accounts); the PHP
sample (`page-data.php`) and every checker stay as they are. The demo never sends e-mail (its SMTP settings are
blank, so e-mails wait in the queue).

| Command (from the project folder) | What it does |
|---|---|
| `php modules/scheduling/tools/demo.php reset` | Builds `sms2_demo` again: a copy of `sms2_db` (all accounts sign in as usual) + the small term below. Dates follow the day it runs: run it before presenting. |
| `php modules/scheduling/tools/demo.php on` | This copy of the site uses `sms2_demo` and saves for real (writes `config/demo.php`, not committed; `config/config.php` loads it). |
| `php modules/scheduling/tools/demo.php off` | Back to `sms2_db`. |
| `php modules/scheduling/tools/demo.php leave` | Faculty Management approves Ms. Rina Flores's sick leave on her next Monday of classes (a `leave.approved` event). |
| `php modules/scheduling/tools/demo.php worker` | One pass of the job worker (runs the exam timetable job). |
| `php modules/scheduling/tools/demo.php events` | The events the module sent to the other departments. |
| `php modules/scheduling/tools/demo.php status` | Sections, conflicts and unread notices per role. |

If `config/local.php` sets `DB_NAME`, `on` refuses: set `DB_NAME` to `sms2_demo` and `SCHED_DATA_SOURCE` to
`database` there instead for the demo.

**The small term** (made with the module's own handlers, so the notices are real): opened by the Super Admin
(deadline notices to Admin, Faculty, Staff, Academic Officer); BSIT only, 4 subjects (IT101, IT102 in the computer
labs; GE101, GE102), 5 rooms (MB-101–103, CL-201–202), 8 time blocks, 4 teachers (the Faculty account is Prof. Mark
Villanueva; Ms. Rina Flores, Mr. Paolo Garcia, Engr. Leo Ramirez have no login), 3 sections encoded by the Staff
account: BSIT-1101 in progress (GE102 left empty), BSIT-1102 submitted, BSIT-1103 approved. Prelim and Midterm dates.
No conflict.

**Demo script** (each step's notice is in the next role's bell):
1. Faculty: Availability & Preferences → Submit → Academic Officer: "Prof. Mark Villanueva submitted their availability" (opens P12).
2. Staff: Section Assignment Tool → BSIT-1101 → GE102: Mr. Paolo Garcia, MB-102, TTh-B → Submit for Review → Academic Officer: "BSIT-1101 submitted for review".
3. Admin: Room Management → MB-102 → Under repair → Academic Officer and Staff: "Room MB-102 is closed"; set it Available again → officer: "is open again".
4. Academic Officer: Approval Queue → approve BSIT-1101 and BSIT-1102 → Staff: "… was approved".
5. Academic Officer: Publish Schedule → Faculty, Staff, Super Admin, Admin, Registrar: "… schedule is published"; `demo.php events` shows `schedule.published` (for the Registrar / Student Portal, Faculty Management, LMS).
6. `demo.php leave` → Academic Officer: "Ms. Rina Flores is on leave …"; Substitute Assignment Tracker → assign Prof. Mark Villanueva to the 9:30 class → Faculty: "You cover …" (also in My Schedule); event `substitution.assigned`.
7. Academic Officer: Exam Timetable Generator → Generate Timetable; `demo.php worker` → officer: "Exam job #1 finished"; Proceed to Publish → Faculty: "Your Prelim proctor duties" (My Schedule, Faculty Home), Super Admin: "The Prelim exams are published"; event `exams.published`.

## UI style (10 Dec 2026)

The page content follows the user's two reference dashboards; the sidebar and header did not change. All of it is
the last section of `assets/css/scheduling.css` ("UI refresh"), scoped to `.sms-main` so it loads only with the
Class Schedule pages:
- Cards: 14px corners, thin border, a faint shadow; each card title has its icon in a small tinted box.
- KPI tiles (`schedDashTile()`): the label with the icon box on the right, the big number, a note, and the link in a
  footer under a line. The small number cards (`sched-mini-stat`, P09 / P15 / P16 / P17) follow the same layout.
- Tables: a light rounded head row in normal case, roomier rows, a soft hover; row buttons in a table are soft
  (tinted), not solid. Status pills (`badge-sms`) are rounded with a dot.
- Buttons: 9px corners, the theme's primary blue (dark mode: #2563eb for contrast), white secondary buttons with a
  border; icon buttons are white squares that tint on hover.
- Inputs and selects: 40px high, 9px corners, a light focus ring; read-only fields are grey.
- Chips are soft when on; segmented views (Table / Calendar …) are a light track with a white thumb.
- Alerts: a light tint with a thin edge. Week calendars: rounded frame, light upper-case day heads, calm class boxes.
