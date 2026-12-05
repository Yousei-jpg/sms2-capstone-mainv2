# CLAUDE.md — SMS 2 (Bestlink College of the Philippines) capstone

Claude Code reads this file automatically. It carries over what was decided in the earlier
claude.ai sessions where the Class Schedule module was rebuilt. Read it fully before changing code,
then read `modules/scheduling/README.md` (the module's own guide).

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
- Forms are **previews** in the front-end phase: include `csrfField()`; `data-sched-preview="…"` shows a
  "Preview only …" toast; modal forms need `method="post" data-no-loader` (else the site loader shows);
  `data-sched-close` also closes the modal. In the back end, remove the preview attribute and handle POST.
- `components.css` caps `.modal-dialog` at 480px: widen specific modals by id in `scheduling.css`.
- Bootstrap `.d-flex` beats `hidden`; `scheduling.css` forces `.sched-page [hidden]{display:none!important}`.
- Bump asset versions in `schedAssets()` / `schedPageScript()` when CSS/JS changes
  (now `scheduling.css?v=9`, `scheduling.js?v=6`, page scripts `?v=6`).

## Status (as of 5 Dec 2026)

Front end **complete**, all pages built and tested for all six roles:

| Group | Pages |
|---|---|
| 1 | P07 Overview, P03 Academic Term Setup, P08 Time Block Customizer, P09 Room Management |
| 2 | P11 Section Assignment Tool, P12 Teacher Schedule Mapping, P15 Conflict Checker, P16 Room Availability Checker |
| 3 | P20 Submitted Drafts, P18 Approval Queue, P19 Publish Schedule |
| 4 | P21 Faculty Home, P22 My Schedule, P23 Availability & Preferences, P24 My Absences & Coverage |
| 5 | P13 Special Class Scheduling, P17 Substitute Assignment Tracker, P10 Schedule Cloning Tool, P14 Exam Timetable Generator, P25 Calendar Integration |
| 6 | P01 Admin Dashboard (Super Admin home) |

P02 Users & Roles, P04 Audit Logs, P05 Security = the existing **User Management** module (P01 links there).
P06 Account Requests has no page (P01 lists requests and links to User Accounts).

## Sample data (front-end phase)

- All data comes from `modules/scheduling/includes/page-data.php`. **SOURCE** functions get replaced by
  DB queries in the back end (same array keys); **DERIVED** helpers stay.
- "Today" = 2026-07-20, now = 09:10 (`schedToday()`, `schedNow()`); Staff = Ana Cruz;
  Faculty = teacher id 1, Prof. Mark Villanueva; term AY 2026-2027 1st Sem, not yet published.
- One consistent slice: 19 sections, 50 rows, 4 special classes (3 submitted + Ana's IT311 draft),
  13 teachers, 11 rooms, 17 blocks, 3 leaves (401 Villanueva Wed 26 Aug; 402 Flores Thu 27–Fri 28 Aug,
  1 class covered; 403 Ramos Sat 29 Aug, covered), 6 hard + 4 soft open conflicts, 1 accepted.
  Every count on every page is computed from this, so pages always agree.
- **Always run** `php modules/scheduling/tools/check-sample-data.php` after changing sample data
  (CLI only; 14 checks incl. no clashes, substitutes free, exam timetable clash-free).
- Live checks exist twice and must stay identical: P11 (`section-assignment.js`), P13
  (`schedSpecialClassCheck()` in PHP = `special-class.js`), P14 Edit Slot (`exam-timetable.js`).

## Decisions already made (switchable)

- `SCHED_FACULTY_SEES_TENTATIVE = true`: before publication faculty see their draft marked "Tentative".
- `SCHED_EXAMS_TRIAL_ON_DRAFT = true`: P14 runs as a trial on the draft before publication; Publish Exams locked.
- P25 `.ics` download is real (`schedTeacherIcs()`, RFC 5545) but only after publication; the
  subscription feed endpoint (`modules/scheduling/ics.php?t=…`) is built in the API phase.
- "File leave in Faculty Management" (P24) is disabled until the Faculty role can open that module.
- Leave categories follow the schema enum: sick / official / personal / other.

## Next: back-end phase

1. One new migration (dated file in `database/`) with the **11 DB changes** listed at the end of
   `modules/scheduling/README.md` (setup_data deadline, campus, pe_nstp blocks, room note, prefer_not,
   conflicts.staff_reason, special-class returned + review_comment, load_preference,
   special-class attachment + student_count, calendar-token include flags (+ decide hash vs encrypted
   token — **ask the user**), solver_jobs.settings_json).
2. Replace each SOURCE function with queries (mapping table in the README "Back-end phase" section).
   Keep the derived helpers; keep pages unchanged.
3. Turn preview forms into real POST handlers (CSRF, `logActivity()`, role checks via `schedCanEdit()`).
4. Then the API phase: live checks as server calls inside a transaction (`SELECT … FOR UPDATE`),
   the calendar feed endpoint, integration events (`sys_integration_events`) with Faculty Management,
   Enrollment and Curriculum.

Still open with the user: the defence date (never answered).

## Checking your work

- `php -l` every changed PHP file; `node --check` every changed JS file.
- Run the sample-data checker (above).
- Open each changed page in the browser for each role that can see it (XAMPP:
  `http://localhost/<folder>/modules/scheduling/…`) and check there are no PHP warnings, the layout
  matches the mockup, and buttons work.
