# Class Schedule module (rebuild, December 2026)

Order of work: **front end → back end → API connections**.
The front end is built in groups of pages. Each page reads its data from
`includes/page-data.php`, which returns sample values for now.

## Files

| File | What it does |
|---|---|
| `index.php` | P07 Class Schedule Overview. One view per role. |
| `pages/academic-term-setup.php` | P03 Academic Term Setup |
| `pages/time-block-customizer.php` | P08 Time Block Customizer |
| `pages/room-management.php` | P09 Room Management |
| `includes/scheduling.php` | Who can open each page (full / view), links, badges, date and time formats |
| `includes/page-data.php` | **The only place with sample data.** One function per data set |
| `includes/partials/term-deadlines.php` | Read-only "Term deadlines" card (Overview) |
| `assets/css/scheduling.css`, `assets/js/scheduling.js` | Styles; filters, search, overlap check, room drawer, "not saved yet" message |

The sidebar menu per role is `$MODULES['scheduling']['role_groups']` in `config/config.php`
(read by `getVisibleModules()` in `includes/authentication.php`).

## Who can open what (Group 1)

| Page | Super Admin | Admin | Staff | Academic Officer | Faculty | Registrar |
|---|---|---|---|---|---|---|
| P07 Overview | view (Admin view) | full (Admin view) | full (Staff view) | full (Officer view) | notice only | view (Officer view) |
| P03 Academic Term Setup | full | view | – | – | – | – |
| P08 Time Block Customizer | full | full | – | view | – | – |
| P09 Room Management | full | full | – | view | – | – |

A role with no access gets HTTP 403 and an "Access denied" card.

## Front-end rules

* Forms carry `csrfField()` and `data-sched-preview`. Submitting shows "Preview only: … not saved yet".
  In the back-end phase, remove `data-sched-preview` and handle the POST.
* Links to pages that are not built yet are plain grey text (`schedPageLink()`); they turn into
  links when the slug is added to `SCHED_BUILT_PAGES` in `includes/scheduling.php`.
* "Today" is `schedToday()` (20 Jul 2026, the mockups' date). The back end returns `date('Y-m-d')`.

## Back-end phase: replace each function in `page-data.php`

Keep the same keys. Tables are in `database/2026-12-03-scheduling-schema.sql`.

| Function | Source |
|---|---|
| `schedCurrentTerm()`, `schedTerms()` | `scheduling_academic_terms` |
| `schedTermDeadlines()` | `scheduling_term_deadlines` (+ phase label, owner, status worked out from the date) |
| `schedTimeBlocks()` | `scheduling_time_blocks` + `scheduling_time_block_days`; `in_use` = used by any schedule row |
| `schedRooms()`, `schedRoomTypes()`, `schedBuildings()` | `scheduling_rooms`, `scheduling_room_types`, `scheduling_buildings`; `draft_rows` = draft sections using the room |
| `schedSectionCounts()`, `schedProgramProgress()`, `schedMySections()` | sections and their schedule status |
| `schedReturnedToMe()` | review actions with status "returned" |
| `schedConflictCounts()`, `schedPublishReadiness()`, `schedSetupFlags()` | conflict and publish checks |
| `schedSpecialClassesWaiting()`, `schedOpenAbsenceRequests()` | special class and absence tables |

### Database changes the mockups need (new migration in the back-end phase)

Do **not** edit `2026-12-03-scheduling-schema.sql` (it is already applied); add a new dated file.

1. `scheduling_term_deadlines.deadline_type`: add `'setup_data'` (Admin's setup deadline).
2. `scheduling_academic_terms`: add `campus VARCHAR(100)`.
3. `scheduling_time_blocks.block_type`: add `'pe_nstp'` (PE / NSTP blocks).
4. `scheduling_rooms`: add `note VARCHAR(255) NULL` (e.g. "Aircon repair").
