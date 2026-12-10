# CLAUDE.md — SMS 2 (Bestlink College of the Philippines) capstone

Claude Code reads this file automatically. It is a **summary** of the earlier claude.ai chat where the
Class Schedule module was designed and rebuilt (not a word-for-word copy). Read it fully before changing
code, then read `modules/scheduling/README.md` (the module's own guide) and the design documents below.

## About the user and how to work with them

- Capstone student (BCP, SMS 2). Works on **Windows + XAMPP** (Apache + MariaDB), edits in VS Code.
  New to git: give **exact, numbered commands**, one per line, and say what each does.
- Says "make no mistake": check your work (lint, run the checker, open the page) before saying it is done.
- Wants direct answers in plain English, no long theory.
- The pages follow the **hi-fi mockups** (one screen per page ID, P01–P25, G01–G06) and the sitemap
  (role sidebars, access levels). When a mockup and the data disagree, keep the data consistent and
  say what you changed.

## Hard rules

- **Secrets:** passwords and keys stay in `config/local.php` and `storage/keys/` (git ignores both).
  Never commit them, never print them. `main`'s old history had plaintext passwords, so the user was
  told to change the live passwords. Never repeat any password you see.
- **Never edit an applied migration** (`database/2026-12-03-*.sql`). Add a new dated file.
- **Order of work:** front end (done) → back end → API connections. No sample/demo rows in the
  database; sample data lives only in PHP (`modules/scheduling/includes/page-data.php`).
- Commit or push only when the user asks. Work on `rebuild/scheduling`; `main` is untouched.

## Git layout

- `main` — original code, untouched.
- `rebuild/scheduling` — the rebuilt Class Schedule module (all work happens here).
- `archive/scheduling-v1` + tag `scheduling-v1-archive` — the old module, kept for reference.
- Updates were delivered as a git bundle; the user fetches with:
  `git checkout main` → `git fetch "<path>\sms2-scheduling-rebuild.bundle" rebuild/scheduling:rebuild/scheduling` → `git checkout rebuild/scheduling`.

## Stack and conventions

- PHP 8.2+ (CI runs 8.2 and 8.5), MariaDB, Bootstrap 5, Tabler icons via `smsIcon('ti-…')`.
  CI: `.github/workflows/ci.yml` (lint + "Class Schedule sample data is consistent").
- Theme CSS variables: `--sms-primary`, `--sms-border`, `--sms-surface-solid`, `--sms-surface-muted`,
  `--sms-text-muted`, `--sms-primary-xlight`, `--sms-success/warning/danger/info`, `--sms-border-soft`.
- Page skeleton (every page in `modules/scheduling/pages/`): require `config/config.php` and
  `../includes/scheduling.php`; set `$pageTitle`, `$activeModule='scheduling'`, `$activePage=<slug>`,
  `$breadcrumbs`, `$pageBannerIcon`, `$pageBannerDescription`; `schedPreflight(slug)` (403 before output);
  `breadcrumbs.php`, `layout-start.php`; `schedAssets()`, `renderBreadcrumbs()`, `schedRequirePage(slug)`;
  content inside `<div class="sched-page">`; `layout-end.php`.
- Access: `SCHED_PAGE_ACCESS` in `includes/scheduling.php` (full / draft / view / none per role);
  built pages listed in `SCHED_BUILT_PAGES`; links via `schedPageLink()` / `schedPageUrl()`
  (`'overview'` = `index.php`). Sidebar per role: `$MODULES['scheduling']['role_groups']` in
  `config/config.php`; icons in `includes/nav-icons.php`.
- Roles: `superadmin`, `sms_admin` (Admin), `academic_officer`, `staff`, `faculty`, `registrar` (overview only).
- Forms are **previews** with the sample data: include `csrfField()`; `data-sched-preview="…"` shows a
  "Preview only …" toast; modal forms need `method="post" data-no-loader` (else the site loader shows);
  `data-sched-close` also closes the modal. Pages that save (step 3) print `schedFormMode('Preview only: …')`
  + `schedActionField('<action>')` and call `schedHandlePost(slug, [action => handler])` right after
  `schedPreflight()`; handlers live in `includes/actions-*.php` and throw `SchedInputError` to refuse
  (see the README's step 3 section). Action buttons: `schedActionButton()`.
- `components.css` caps `.modal-dialog` at 480px: widen specific modals by id in `scheduling.css`.
- Bootstrap `.d-flex` beats `hidden`; `scheduling.css` forces `.sched-page [hidden]{display:none!important}`.
- Bump asset versions in `schedAssets()` / `schedPageScript()` when CSS/JS changes
  (now `scheduling.css?v=29`, `scheduling.js?v=14`, page scripts `?v=14`).
- Charts: `includes/charts.php` (`schedLineChart()`, `schedSparkline()`, `schedBarList()`, `schedHeatmap()`, `schedRangePlot()`, `schedColumnChart()`, `schedChartToggle()`; the line graph takes a dashed second line, e.g. the pace needed); dashboard tiles via `schedDashTile()` in `includes/scheduling.php`;
  every chart has a table view; hover / arrow keys in `scheduling.js`; colours are theme variables (dark mode).

## Design documents (the source of truth for the pages)

Made in the earlier chat and sent to the user as PDFs. Keep them in `docs/design/` (not committed:
large files). If they are missing, ask the user for them.

| File | What it holds |
|---|---|
| `SMS2_Class_Scheduling_HiFi_Mockups.pdf` | Hi-fi mockup of every page, P01–P25 and G01–G06, with role variants and button states |
| `SMS2_Class_Scheduling_Dashboards_AI.pdf` | **Group 6**: 8 dashboard screens + the 4 AI models (P01 v2, P26 ×2, P07 Admin / Staff / AO Overview + AO AI insights tab, P21 Faculty) |
| `SMS2_Class_Scheduling_Sitemap.pdf` | Every page, what is inside, who can open it (full / draft / view), role sidebars |
| `SMS2_Class_Scheduling_Database_Design.pdf` | ERD, 3NF, data dictionary for the 37 tables (= `database/2026-12-03-scheduling-schema.sql`) |
| `SMS2_Class_Scheduling_Complete_Process.pdf` | Roles, use case, to-be process, integrations, step-by-step UI walkthrough per role |
| `SMS2_Class_Scheduling_Process_Models.pdf` | Context diagram, DFD 0/1, use case, activity and sequence diagrams |
| `SMS2_FacultyMgmt_ClassScheduling_Integration.pdf` | What flows between Faculty Management and Class Scheduling (leave, duties, teaching history) |

## Status (as of 8 Dec 2026)

Groups 1–6 are built and tested for all six roles.

| Group | Pages |
|---|---|
| 1 | P07 Overview, P03 Academic Term Setup, P08 Time Block Customizer, P09 Room Management |
| 2 | P11 Section Assignment Tool, P12 Teacher Schedule Mapping, P15 Conflict Checker, P16 Room Availability Checker |
| 3 | P20 Submitted Drafts, P18 Approval Queue, P19 Publish Schedule |
| 4 | P21 Faculty Home, P22 My Schedule, P23 Availability & Preferences, P24 My Absences & Coverage |
| 5 | P13 Special Class Scheduling, P17 Substitute Assignment Tracker, P10 Schedule Cloning Tool, P14 Exam Timetable Generator, P25 Calendar Integration |
| 6 | Built (8 Dec 2026): P01 Admin Dashboard v2, P26 AI Model Training (both screens), P07 Admin, Staff and Academic Officer dashboards (AO with the AI insights tab, `?tab=ai`), P21 Faculty dashboard |

**Group 6 = the 8 screens of `SMS2_Class_Scheduling_Dashboards_AI.pdf`** (this was missed at first):
1. P01 Admin Dashboard v2 (Super Admin): scorecards incl. sign-ins last 7 days and AI models active,
   scheduling progress, sign-ins per day line graph (14 days, hover + table view), actions by role,
   AI model health (model vs the simple rule it must beat), rule-based insights, term filter, Export CSV.
2. P26 AI Model Training (new page; Super Admin full, Academic Officer view): model detail + train,
   and the training result. Needs a new slug, access row, sidebar entry and icon.
3. P07 Overview as dashboards: Admin, Staff, Academic Officer (Overview tab + **AI insights** tab).
4. P21 Faculty Home dashboard (its scenario date is Mon 24 Aug 2026, after classes start). Built with the
   module's "today" (20 Jul): before classes start it shows the first week and the first day of classes.
The 4 AI models (sample scores in the PDF): section demand forecast, teacher match recommender,
return-risk prediction, substitute recommender. Each must beat a simple rule before the Super Admin
switches it on. Auto-Assign and the exam generator are OR-Tools solvers, not trained models.
Follow the conventions above; charts need a table view and must work in dark mode.

P02 Users & Roles, P04 Audit Logs, P05 Security = the existing **User Management** module (P01 links there).
P06 Account Requests has no page (P01 lists requests and links to User Accounts).

## Sample data (front-end phase)

- All data comes from `modules/scheduling/includes/page-data.php`. **SOURCE** functions get replaced by
  DB queries in the back end (same array keys); **DERIVED** helpers stay.
- "Today" = 2026-07-20, now = 09:10 (`schedToday()`, `schedNow()`); Staff = Ana Cruz;
  Faculty = teacher id 1, Prof. Mark Villanueva; term AY 2026-2027 1st Sem, not yet published.
- One consistent slice: 19 sections (761 students, `schedSectionStudentRows()`: 7 irregular, 2 with a
  schedule conflict), 50 rows, 4 special classes (3 submitted + Ana's IT311 draft),
  13 teachers, 11 rooms, 17 blocks, 3 leaves (401 Villanueva Wed 26 Aug; 402 Flores Thu 27–Fri 28 Aug,
  1 class covered; 403 Ramos Sat 29 Aug, covered), 6 hard + 4 soft open conflicts, 1 accepted.
  Every count on every page is computed from this, so pages always agree.
- **Always run** `php modules/scheduling/tools/check-sample-data.php` after changing sample data
  (CLI only; 26 checks incl. no clashes, substitutes free, exam timetable clash-free, AI scores backed by their tests,
  the section students, the P12 suggested teachers, the P16 room states, the P17 substitute lists, the P14 settings and validation, no classes on exam days).
- Live checks exist twice and must stay identical: P11 (`section-assignment.js` `check()` =
  `schedCheckCandidate()` in `includes/conflict-check.php`, same lines word for word; a one-off parity
  run compared 9,568 candidates), P13 (`schedSpecialClassCheck()` in PHP = `special-class.js`),
  P14 Edit Slot (`exam-timetable.js`). The full conflict check (`schedFindConflicts()`) follows the rules of
  `check-sample-data.php`, which checks that it finds exactly the sample's conflicts.

## Decisions already made (switchable)

- `SCHED_FACULTY_SEES_TENTATIVE = true`: before publication faculty see their draft marked "Tentative".
- `SCHED_EXAMS_TRIAL_ON_DRAFT = true`: P14 runs as a trial on the draft before publication; Publish Exams locked.
- P25 `.ics` download is real (`schedTeacherIcs()`, RFC 5545) but only after publication; the
  subscription feed endpoint `modules/scheduling/ics.php?t=…` is built (API phase slice 1).
- "File leave in Faculty Management" (P24) is disabled until the Faculty role can open that module.
- Leave categories follow the schema enum: sick / official / personal / other.
- P11 layout (decided 10 Dec 2026, from the user's 5 new mockups): section list first, then one section
  with the tabs View Assign Table / View Students, for **all roles** (Academic Officer keeps lock, approve,
  return, Auto-Assign; Admin / Super Admin view only). **No "+ New Assignment"** (the user said leave it out).
  Students are **sample only** until the Enrollment integration (database mode: `schedSectionStudentRows()`
  returns null and the tab says so). See the README section "P11 layout".
- P12 layout (decided 10 Dec 2026, from the user's 3 mockups): faculty list first (tabs Faculty Load /
  Subjects Without a Teacher), then one teacher (`?teacher=ID`) with Table View / Calendar View. The user
  left the place of the suggestions to Claude but wanted a **table**: the "Subjects Without a Teacher" tab
  (`schedUnassignedSuggestions()`: the model's pick first, else the lightest load; suggestions count against
  each other so nobody passes the unit limit) + "Subjects <name> Can Take" on a teacher. Load stays in
  **units** (the mockup said hrs); hours a week are shown beside it. See the README section "P12 layout".
- P15 layout (decided 10 Dec 2026, from the user's 2 mockups): four cards by group (Teacher / Room / Section /
  Capacity, `schedConflictCategory()`), Run Full Check, filters Type / Severity / Program, a Findings table
  (one sentence + what to do); severity shown as **High** (hard) / **Medium** (soft). Resolve opens a page,
  `?conflict=ID` (no modal): clashing classes + a Suggested Fixes table + Apply fix, or Accept with a reason for
  a soft warning; a conflict no longer open goes back to the list. See the README section "P15 layout".
- P16 layout (decided 10 Dec 2026, from the user's 2 mockups): cards Rooms / Free / Occupied / Reserved, filters
  Day / Time Block (Now, Whole day, the block times) / Room Type / Building / Min Seats, every room with its
  status (`schedRoomStatuses()`: occupied by a row, reserved by a weekly special class, maintenance, available)
  and details; `?room=CODE` = Weekly Use grid. "Reserved CRAD" has no data source yet. Registrar access unchanged.
- P17 layout (decided 10 Dec 2026, from the user's 2 mockups): cards Substitutions in the month / Needed / Assigned /
  Hours covered (`?month=`), one row per class to cover with its **Reason** (leave category or missed class), eye =
  `?absence=ID` with the reason as a **table** (the user asked for tables and to drop a Process card), Assign Substitute
  modal (qualified teachers free or Unavailable + why, load, Pick; other free teachers; Assign and Notify).
- P08 layout (decided 10 Dec 2026, from the user's mockup): Add Time Block on top across the page (code, start, end, use;
  days + buttons below), then the day-pattern chips, then the full-width table. Start / End stay time lists.
- P13 layout (decided 10 Dec 2026, from the user's mockup): form across the page on top (3 columns), requests table below;
  For, Meets and the live conflict check kept (process); Staff button "Submit for Review"; detail as a table.
- P14 layout (decided 10 Dec 2026, from the user's 3 mockups): Configure Exam Schedule on top (program, year levels,
  daily time window + exam length = the slots, exam days, rooms, rules), "Optimization Engine Running" while a job is queued
  or running (`schedExamJobPending()`, real state, page re-checks every 5 s), filters + Table View (one row per sitting,
  Status from `schedExamIssues()`) / Calendar View, Run Validation, Proceed to Publish. Settings via `schedExamSettings()`.
- P14 data per role (decided 10 Dec 2026): after Publish Exams, Faculty see their proctor duties in P22 My Schedule (card, grid,
  list) and the P21 "Today" list (`schedProctorWeek()`), plus the notice and feed; Registrar stays without P14 (Sitemap).
  **No regular classes on exam days**: every Mon–Sat of an exam period (`schedExamBreakDates()`) shows classes as
  "No class" (P22, P21), the feed skips them, a leave there needs no substitute. See the README section of the same name.
- Notices between roles (decided 10 Dec 2026, the user wants every submit / change to reach the role that acts next):
  new notices for P23 availability → Academic Officer, P09 room closed / reopened → officer + Staff of flagged sections,
  P03 deadline or class dates changed → the roles concerned, P03 close term → all, P15 accept warning → the encoder,
  P19 publish → also Admin and Registrar, P14 publish exams → also Super Admin. `schedNotifyRoles(..., $notMe)` leaves out
  the actor. Full table: README "Notices between roles".
- Demo database (decided 10 Dec 2026, for showing the data passing to the panel): `tools/demo.php reset|on|off|leave|worker|events|status`
  builds `sms2_demo` (copy of sms2_db for the accounts + a small term made with the handlers: 3 BSIT sections, 4 teachers,
  5 rooms, 4 subjects); `on` writes `config/demo.php` (gitignored, loaded by `config/config.php`; a value already in the
  environment wins, so the checkers keep their own database). The real sms2_db stays free of demo rows; the PHP sample
  stays for the checkers. Demo script: README "Demo database".
- UI style (decided 10 Dec 2026, from the user's two reference dashboards): page content only (sidebar and header kept):
  cards, KPI tiles (label + icon box, number, footer link), light table heads, dot pills, tidy buttons / inputs / calendars.
  The "UI refresh" section at the end of scheduling.css, scoped to `.sms-main`. See the README section "UI style".
- Calendar tokens are **hash only** (decided 8 Dec 2026): P25 shows the full link once, right after
  Make link / Reset link, then masked (last 4 characters, `token_hint`); a lost link is reset.

## Next

0. Group 6 is done: the front end is complete. Next is the back-end phase below.
   Step 1 done (8 Dec 2026): `database/2026-12-08-scheduling-mockup-ai-changes.sql` (+ the Registrar
   access migration), applied to the local `sms2_db` (backup in `storage/backups/`).
   Step 2 started (8 Dec 2026): `includes/db-source.php` holds the queries; done so far: terms,
   deadlines, time blocks, room types, buildings, rooms, then (second slice) programs, subjects,
   curriculum, sections, teachers, availability forms, schedule rows, conflicts, published versions,
   Staff name. The second slice needed 5 more columns: `database/2026-12-08-scheduling-db-source-columns.sql`
   (README changes 15–19), applied to the local `sms2_db` on 8 Dec 2026 (backup in `storage/backups/`).
   Third slice: special classes, absences and substitutions, current teacher,
   notices (Faculty Management duties arrive with `duty.updated` since API slice 2). Fourth slice:
   cloning, exams (the exam timetable stays derived), calendar link. Fifth slice: setup checklist,
   Auto-Assign proposal, the Super Admin dashboard's sign-in / audit / account sources. Sixth slice:
   room closure history, room use of closed terms, return stats; they need
   `database/2026-12-08-scheduling-history-tables.sql` (README changes 20–22), applied to the local
   `sms2_db` on 8 Dec 2026 (backup in `storage/backups/`). Seventh slice: the AI sources; they need
   `database/2026-12-08-scheduling-ai-prediction-target.sql` (README change 23). **Step 2 is complete:**
   every source has a database version.
   Step 3 started (8 Dec 2026): `includes/actions.php` (`schedHandlePost()`: CSRF, role, one transaction,
   `logActivity()`, flash, redirect) + slice 1 in `includes/actions-setup.php`: P03 open / save / close term
   (Close term is a new button), P08 blocks, P09 rooms (closing a room flags its draft rows). The checker
   runs every handler in a rolled-back transaction. Slice 2 (8 Dec 2026): the server-side conflict check
   (`includes/conflict-check.php`; every row save locks the version, refuses a hard conflict, then re-runs
   the full check and syncs `scheduling_conflicts`) + `includes/actions-assign.php`: P11 save row / lock /
   submit / return (new Main reason select) / approve / Auto-Assign (queues a solver job) / accept proposal,
   P12 assign / Auto-Assign teachers, P15 Run Check Now / apply fix / accept warning. Slice 3 (9 Dec 2026):
   `includes/actions-review.php`: P18 approve / approve selected / return (sections via the P11 handlers,
   special class requests with the P13 check read fresh: `schedSpecialCheckContextDb()`; new Main reason
   select), P19 publish (full check + the five readiness checks again, archives the old version, notices,
   `schedule.published` event). P20 has no form. Not built yet: changes after publishing (new draft
   version) and viewing an old version. Slice 4 (9 Dec 2026): `includes/actions-faculty.php`: P23 submit
   availability (own data; the grid now widens to every time block, `schedAvailGrid()`), P25 make / reset
   link (hash + hint stored, full link shown once from the session) and feed settings. P21, P22, P24 have
   no form. Slice 5 (9 Dec 2026): `includes/actions-special.php`: P13 save draft / submit / approve and add
   (same check as the page, attachment stored under `storage/uploads/special-classes/`), P17 assign a
   substitute (`schedTeacherFreeOn()` now takes a context: `schedSubstituteContextDb()`);
   `includes/actions-clone-exams.php`: P10 clone as draft, P14 generate (queues an exam job) and publish
   exams (stores `scheduling_exams` / `scheduling_exam_rooms`). P14 Edit Slot stays a preview (the
   timetable is derived until the solver stores it). Slice 6 (9 Dec 2026): `includes/actions-ai.php`: P26
   activate / keep a new version (must beat its rule and pass the fairness check), roll back, start
   training (queues an `ai_training` job; no training data in database mode until the API phase).
   **Step 3 is complete.** Still previews on purpose: P14 Edit Slot, P19 View old version, P03 open a closed
   term read-only, changes after publishing. Step 4, the API phase, started (9 Dec 2026), planned slices:
   (1) calendar feed, (2) Faculty Management events in, (3) live checks as server calls, (4) job worker,
   (5) e-mail notices. Slice 1 done: `ics.php` + `includes/feed.php` (token hash lookup, 404 for any bad
   link, last used), proctor duties in the feed (`schedProctorDuties()`), P25 Add to Google Calendar real.
   Slice 2 done (9 Dec 2026): `includes/fm-events.php` + `tools/fm-events.php` (CLI, run on a schedule) apply
   leave.approved / leave.cancelled / attendance.no_show / faculty.updated / duty.updated from
   `sys_integration_events` (one delivery row each, failed with `last_error` or retried up to 5 times);
   needs `database/2026-12-09-scheduling-faculty-events.sql` (README changes 24–26: duties table, no-show
   meeting, last_error), applied to the local `sms2_db` on 9 Dec 2026 (backup in `storage/backups/`).
   Faculty Management itself does not send these events yet (its module is front end only).
   Slice 3 done (9 Dec 2026): `live-check.php` (POST, JSON, read only, no locks): the P11 Edit Assignment and
   P13 checks answer at once in the browser, then in database mode ask the server (`schedLiveRowCheck()`,
   `schedLiveSpecialCheck()`) and show its lines, so a class saved by another user after the page opened is
   seen; a refused choice shows Save's message as one hard line; if the server cannot answer, the page's lines
   stay with a note. Shared JS: `schedServerCheck()` / `schedCheckNote()` in `scheduling.js`.
   Slice 4 done (9 Dec 2026): the job worker, `includes/worker.php` + `tools/worker.php` (CLI; one pass, or
   `--every=60`; the Dockerfile starts it before Apache, `SMS2_SCHED_WORKER=0` turns it off). A pass applies
   the Faculty Management events, fails jobs running over 15 minutes, and runs the queued jobs: Auto-Assign
   (a built-in search until the OR-Tools service is connected: same `result_payload`, plus `unplaced` with
   reasons, listed in the P11 proposal), the exam timetable, AI training (fails: no Python service yet).
   One worker at a time (`GET_LOCK` per database); notices + audit log. `tools/cli-base.php` gives CLI runs
   the site address for notice links (fixes slice 2's tool too).
   Slice 5 done (9 Dec 2026): e-mail of the notices, `includes/notices.php`, run by the worker at the end of
   each pass. Pending notices go out with the site mailer `smsSendMail()` (SMTP of User Management → System
   Settings → Notifications / Email; while no host is set they wait). Retried up to 3 times; a server that
   cannot be reached stops the pass without counting; no valid address, an inactive account or 7 days old =
   failed. Links use `SMS2_APP_URL` (env) / `SMS2_LOCAL_APP_URL` (scheme + host; must be set on the live
   site). New deadline reminders (3 or 2 days before + the last day, only to whoever still has work left,
   never twice per date). P14 proctor notices now e-mail too. Needs
   `database/2026-12-09-scheduling-email-delivery.sql` (README changes 27–28), applied to the local `sms2_db`
   on 9 Dec 2026 (backup in `storage/backups/`). Tests never send real e-mail: the checker blanks the SMTP host
   and passes its own sender. **The five planned API slices are done.** Still to decide with the user:
   Enrollment and Curriculum events, the OR-Tools and Python (AI training) services, and the remaining
   previews (P14 Edit Slot, P19 old versions, P03 closed term, changes after publishing).
   Bell (10 Dec 2026): the notices also show in the header bell for every role (`includes/bell.php`, hooked into
   `includes/notifications.php`; click = read). Before, only e-mail and the Faculty pages showed them.
   Note: the committed dump `database/sms2_db.sql` holds SMTP settings (host, user, encrypted password);
   the user was told on 9 Dec 2026 to blank them there or change the mail password.

## Then: back-end phase

1. One new migration (dated file in `database/`) with the **14 DB changes** listed at the end of
   `modules/scheduling/README.md` (setup_data deadline, campus, pe_nstp blocks, room note, prefer_not,
   conflicts.staff_reason, special-class returned + review_comment, load_preference,
   special-class attachment + student_count, calendar-token include flags + token_hint (token is
   **hash only**, decided), solver_jobs.settings_json, the AI tables scheduling_ai_models +
   scheduling_ai_predictions, solver job type ai_training, section_submissions.return_reason).
2. Replace each SOURCE function with queries (mapping table in the README "Back-end phase" section).
   Keep the derived helpers; keep pages unchanged. **How (decided 8 Dec 2026):** the sample stays; each
   source starts with `if (schedUsesDatabase()) { return schedDbX(); }` and `schedDbX()` lives in
   `includes/db-source.php` (memoised per request). Switch: `SCHED_DATA_SOURCE` in `config/local.php`
   or env `SMS2_SCHED_DATA` = `sample` (default) | `database`; in database mode "today" is the real date
   (`SCHED_TODAY` pins one). Add every new pair to `$pairs` and the loader in
   `tools/check-db-source.php`. Pages that need a term show "No open term yet" (`SCHED_TERM_FREE_PAGES`).
3. Turn preview forms into real POST handlers (CSRF, `logActivity()`, role checks via `schedCanEdit()`).
4. Then the API phase: live checks as server calls inside a transaction (`SELECT … FOR UPDATE`),
   the calendar feed endpoint, integration events (`sys_integration_events`) with Faculty Management,
   Enrollment and Curriculum.

Still open with the user: the defence date (never answered).

## What happened in the earlier chat (short history)

1. Explained the 5 roles and separation of duties (Staff encode, Academic Officer approves and
   publishes, Admin keeps setup data, Super Admin controls access, Faculty see own data only);
   made the UML use case diagram (Admin does **not** publish — only the Academic Officer).
2. Made the design set listed above (process docs, process models, database design + schema,
   sitemap, hi-fi mockups, dashboards and AI, Faculty Management integration) and a "What to Do Next"
   doc (now outdated; this file replaces it).
3. Explained git (main vs branches, bundles); the user chose to **reset and rebuild** the scheduling
   module: old code archived (`archive/scheduling-v1`), new work on `rebuild/scheduling`.
4. Applied the new schema (`database/2026-12-03-*.sql`: drop v1, roles, 37-table schema).
5. Built the front end in groups 1–5 (+ a first P01), each tested, committed, bundled, sent with a preview image.
6. Gave the user `sms2-scheduling.zip` + `setup-sms2-scheduling.bat` (extracts into
   `C:\xampp\htdocs\sms2-scheduling`, copies `config\local.php` and `storage\keys`, sets the address).

## Checking your work

- `php -l` every changed PHP file; `node --check` every changed JS file.
- Run the sample-data checker (above).
- With MariaDB running: `php modules/scheduling/tools/check-db-source.php` (builds a scratch `*_test`
  database from the migrations, loads the sample, checks every `schedDbX()` equals the sample and runs
  the step 3 handlers in rolled-back transactions; CI runs it on MariaDB 10.4). `--keep` leaves the database to open the pages with
  `SMS2_DB_NAME=sms2_sched_test SMS2_SCHED_DATA=database`.
- Open each changed page in the browser for each role that can see it (XAMPP:
  `http://localhost/<folder>/modules/scheduling/…`) and check there are no PHP warnings, the layout
  matches the mockup, and buttons work.
