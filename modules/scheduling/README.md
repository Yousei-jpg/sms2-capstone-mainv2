# Class Schedule module (rebuild, December 2026)

Order of work: **front end → back end → API connections**.
The front end is built in groups of pages. Each page reads its data from
`includes/page-data.php`, which returns sample values for now.

| Group | Pages | State |
|---|---|---|
| 1 | P07 Overview, P03 Academic Term Setup, P08 Time Block Customizer, P09 Room Management | built |
| 2 | P11 Section Assignment Tool, P12 Teacher Schedule Mapping, P15 Conflict Checker, P16 Room Availability Checker | built |
| 3 | P20 Submitted Drafts, P18 Approval Queue, P19 Publish Schedule | built |
| 4 | P21–P24 faculty pages | next |
| 5 | P13, P17, P10, P14, P25 | |
| 6 | dashboards | |

## Files

| File | What it does |
|---|---|
| `index.php` | P07 Class Schedule Overview. One view per role. |
| `pages/academic-term-setup.php` | P03 Academic Term Setup |
| `pages/time-block-customizer.php` | P08 Time Block Customizer |
| `pages/room-management.php` | P09 Room Management |
| `pages/section-assignment-tool.php` | P11 Section Assignment Tool (Staff view, officer view, edit / submit / return / Auto-Assign proposal modals) |
| `pages/teacher-schedule-mapping.php` | P12 Teacher Schedule Mapping (load bars, weekly grid over availability, unassigned rows) |
| `pages/conflict-checker.php` | P15 Conflict Checker (counters, filters, Resolve and Accept modals, Export CSV) |
| `pages/room-availability-checker.php` | P16 Room Availability Checker (search, free rooms, room day view) |
| `pages/submitted-drafts.php` | P20 Submitted Drafts (Staff: status tabs, officer comments, Returned to me) |
| `pages/approval-queue.php` | P18 Approval Queue (tabs, waiting list, item details, Approve / Approve selected, Return to Staff modal) |
| `pages/publish-schedule.php` | P19 Publish Schedule (5 readiness checks, timetable preview, version history, Confirm Publish modal) |
| `includes/scheduling.php` | Who can open each page (full / draft / view), links, badges, dates, live-check data, the week grid (`schedRenderWeekGrid()`) |
| `includes/page-data.php` | **The only place with sample data.** "Source" functions + "derived" helpers |
| `includes/partials/term-deadlines.php` | Read-only "Term deadlines" card (Overview) |
| `assets/css/scheduling.css` | Styles for every scheduling page |
| `assets/js/scheduling.js` | Shared: preview forms, filters, search, CSV export, time-block overlap check, room drawer |
| `assets/js/section-assignment.js` | P11: live conflict check, edit row, subject ticks, submit for review, lock, Auto-Assign selection |
| `assets/js/conflict-checker.js` | P15: Resolve and Accept modals |
| `assets/js/approval-queue.js` | P18: item details, sort, Approve selected, Return to Staff |
| `tools/check-sample-data.php` | Proves the sample data is consistent (run by CI; not used by any page) |

The sidebar menu per role is `$MODULES['scheduling']['role_groups']` in `config/config.php`
(read by `getVisibleModules()` in `includes/authentication.php`).

## Who can open what

`full` = every action · `draft` = Staff: own sections, only while Draft or Returned · `view` = read only · – = no access (HTTP 403 and an "Access denied" card).

| Page | Super Admin | Admin | Staff | Academic Officer | Faculty | Registrar |
|---|---|---|---|---|---|---|
| P07 Overview | view (Admin view) | full (Admin view) | full (Staff view) | full (Officer view) | notice only | view (Officer view) |
| P03 Academic Term Setup | full | view | – | – | – | – |
| P08 Time Block Customizer | full | full | – | view | – | – |
| P09 Room Management | full | full | – | view | – | – |
| P11 Section Assignment Tool | view | view | draft | full | – | – |
| P12 Teacher Schedule Mapping | view | view | – | full | – | – |
| P15 Conflict Checker | view | view | view (Open own rows) | full | – | – |
| P16 Room Availability Checker | full (Edit room) | full (Edit room) | view | full | view | – |
| P20 Submitted Drafts | – | – | full (own work) | – | – | – |
| P18 Approval Queue | view | – | – | full | – | – |
| P19 Publish Schedule | view | – | – | full | – | – |

## Front-end rules

* Forms carry `csrfField()`. Submitting shows "Preview only: … not saved yet". In the back-end phase,
  remove `data-sched-preview` (or the page script's preventDefault) and handle the POST.
* Modal forms that never leave the page carry `data-no-loader` so the site loader does not appear.
* On P11 a saved row changes **on the page only** (table, chips, Submit button) so the whole flow can be
  tried; nothing is stored.
* Links to pages that are not built yet are plain grey text (`schedPageLink()`); they become links when
  the slug is added to `SCHED_BUILT_PAGES` in `includes/scheduling.php`.
* "Today" is `schedToday()` (20 Jul 2026, the mockups' date); the signed-in Staff member is
  `schedCurrentStaffName()` (Ana Cruz). The back end returns the real date and user.

## The sample data

One small, consistent slice of the term: 19 sections, 50 schedule rows, 3 special class requests,
13 teachers, 11 rooms, 17 time blocks. Every row uses a real block, room and qualified teacher. The 6 hard
conflicts and 4 soft warnings in `schedConflictRows()` are real clashes between those rows, every
"suggested fix", Auto-Assign proposal row and special class passes the same rules, and no clash is
missing. `php modules/scheduling/tools/check-sample-data.php` checks all of that; CI runs it on every push.

Every count on every page is worked out from that sample (section totals, progress by program, the
Approval Queue tabs, the 5 publish checks), so the Overview, the queue and the publish checklist always
agree. The mockups' larger numbers (140 sections …) were illustrations.

## Back-end phase: replace each "source" function in `page-data.php`

Keep the same keys. Tables are in `database/2026-12-03-scheduling-schema.sql`.

| Function | Source |
|---|---|
| `schedCurrentTerm()`, `schedTerms()` | `scheduling_academic_terms` |
| `schedTermDeadlines()` | `scheduling_term_deadlines` (+ phase label, owner, status worked out from the date) |
| `schedTimeBlockRows()` | `scheduling_time_blocks` + `scheduling_time_block_days` |
| `schedRoomRows()`, `schedRoomTypes()`, `schedBuildings()` | `scheduling_rooms`, `scheduling_room_types`, `scheduling_buildings` |
| `schedPrograms()`, `schedSubjects()`, `schedCurriculum()` | `scheduling_programs`, `scheduling_subjects`, Curriculum module |
| `schedSectionRows()` | `scheduling_sections` + `scheduling_section_submissions` (+ assigned Staff) |
| `schedTeacherRows()` | `scheduling_faculty`, `scheduling_faculty_qualifications`, `scheduling_availability_slots`, `scheduling_v_faculty_load` |
| `schedScheduleRowsSource()` | `scheduling_schedule_entries` + `scheduling_schedule_entry_meetings` |
| `schedConflictRows()`, `schedConflictTypes()`, `schedLastConflictCheck()` | `scheduling_conflicts`, `scheduling_conflict_types` |
| `schedAutoAssignProposal()` | `scheduling_solver_jobs` (+ the job's proposal) |
| `schedSpecialClassRows()` | `scheduling_special_classes` + `scheduling_special_class_meetings` (status `pending` = submitted; `title` = subject code + kind) |
| `schedPublishedVersions()` | `scheduling_schedules` where `status` is published or archived |
| `schedOpenAbsenceRequests()` | absence / substitute tables |
| `schedToday()`, `schedCurrentStaffName()` | `date('Y-m-d')`, the signed-in user |

The "derived" helpers below them (`schedSection()`, `schedRowCheck()`, `schedFreeRooms()`,
`schedUnassignedRows()`, `schedConflictCounts()`, `schedSectionCounts()`, `schedReviewItems()`,
`schedPublishChecks()` …) only work on those arrays and can stay, or be
replaced by SQL where that is faster.

In the API phase, the P11 live check (`section-assignment.js`, function `check`) becomes a call to the
server, which runs the same rules inside a transaction (`SELECT … FOR UPDATE`) so two people cannot book
one slot.

### Database changes the mockups need (new migration in the back-end phase)

Do **not** edit `2026-12-03-scheduling-schema.sql` (it is already applied); add a new dated file.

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
