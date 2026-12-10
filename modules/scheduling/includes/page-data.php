<?php
/**
 * SMS 2 - Class Schedule - page data.
 *
 * FRONT-END PHASE: every function here returns sample values that follow the
 * high-fidelity mockups (AY 2026-2027, 1st Semester, shown on Mon, 20 Jul 2026).
 * The sample is one small, consistent slice of the term: every schedule row
 * uses a real time block, room and teacher, and every conflict listed in
 * schedConflicts() is a real clash between those rows (tools/check-sample-data.php
 * proves it). Term-wide totals (140 sections, progress by program) are separate
 * numbers, as the back end will count them with SQL.
 *
 * BACK-END PHASE: replace the body of each "source" function with a database
 * query (database/2026-12-03-scheduling-schema.sql) that returns the SAME array
 * shape. The "derived" helpers further down work on those arrays and can stay.
 * modules/scheduling/README.md lists the table behind each function.
 *
 * STEP 2 (started 8 Dec 2026): a source function that has a database version
 * starts with `if (schedUsesDatabase()) { return schedDbX(); }`. The queries are
 * in db-source.php; the switch (SCHED_DATA_SOURCE, default 'sample') is
 * explained there. tools/check-db-source.php checks both give the same arrays.
 */
declare(strict_types=1);

require_once __DIR__ . '/db-source.php';

/**
 * The date the pages treat as today: the sample's Mon 20 Jul 2026, or the real
 * date when the pages read the database (define SCHED_TODAY to pin a date).
 */
function schedToday(): string
{
    if (defined('SCHED_TODAY')) {
        return (string) SCHED_TODAY;
    }
    return schedUsesDatabase() ? date('Y-m-d') : '2026-07-20';
}

/** The signed-in Staff member's name, used to find "my sections" (database: the signed-in user's full name). */
function schedCurrentStaffName(): string
{
    if (schedUsesDatabase()) {
        return (string) ($_SESSION['user_name'] ?? '');
    }
    return 'Ana Cruz';
}

/** Day numbers used everywhere: 1 = Monday … 7 = Sunday. */
const SCHED_DAY_NAMES = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
const SCHED_DAY_SHORT = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

/** Campus hours: a room is "free" at most from opening to closing. */
const SCHED_CAMPUS_OPEN = '07:00';
const SCHED_CAMPUS_CLOSE = '21:00';

/** A section waits too long when two classes on a day are this many hours apart or more. */
const SCHED_LONG_GAP_HOURS = 5.0;

// ================================================================ SOURCE: terms

/** The open term (scheduling_academic_terms.status = 'active'), or null. */
function schedCurrentTerm(): ?array
{
    if (schedUsesDatabase()) {
        return schedDbCurrentTerm();
    }
    return [
        'id' => 4,
        'academic_year' => '2026-2027',
        'semester' => '1st',
        'campus' => 'Main (Novaliches)',
        'classes_start' => '2026-08-17',
        'classes_end' => '2026-12-12',
        'max_units_full_time' => 24.0,
        'max_units_part_time' => 12.0,
        'status' => 'active',
    ];
}

/** Every term, newest first. */
function schedTerms(): array
{
    if (schedUsesDatabase()) {
        return schedDbTerms();
    }
    return [
        ['id' => 4, 'academic_year' => '2026-2027', 'semester' => '1st', 'status' => 'active'],
        ['id' => 3, 'academic_year' => '2025-2026', 'semester' => 'Summer', 'status' => 'closed'],
        ['id' => 2, 'academic_year' => '2025-2026', 'semester' => '2nd', 'status' => 'closed'],
        ['id' => 1, 'academic_year' => '2025-2026', 'semester' => '1st', 'status' => 'closed'],
    ];
}

function schedSemesterLabel(string $semester): string
{
    return ['1st' => '1st Semester', '2nd' => '2nd Semester', 'Summer' => 'Summer'][$semester] ?? $semester;
}

/** 'AY 2026-2027 · 1st Semester' (Summer terms: 'Summer 2026'). */
function schedTermLabel(array $term, bool $short = false): string
{
    if ($term['semester'] === 'Summer') {
        return 'Summer ' . substr((string) $term['academic_year'], 5, 4);
    }
    $sem = $short ? str_replace(' Semester', ' Sem', schedSemesterLabel($term['semester'])) : schedSemesterLabel($term['semester']);
    return 'AY ' . $term['academic_year'] . ' · ' . $sem;
}

/** Deadline types in workflow order: type => [phase, owner]. */
const SCHED_DEADLINE_STEPS = [
    'setup_data' => ['Setup data', 'Admin'],
    'faculty_availability' => ['Faculty availability', 'Faculty'],
    'staff_drafts' => ['Section drafts submitted', 'Staff'],
    'officer_review' => ['Review & approval', 'Academic Officer'],
    'publishing' => ['Publish schedule', 'Academic Officer'],
];

/**
 * Status of a deadline, worked out from its date: Done once the date has
 * passed; Publish schedule stays Pending until then (it opens after the
 * review); the other steps are Open; no date yet = Pending.
 */
function schedDeadlineStatus(string $type, string $dueDate): string
{
    if ($dueDate === '') {
        return 'Pending';
    }
    if ($dueDate < schedToday()) {
        return 'Done';
    }
    return $type === 'publishing' ? 'Pending' : 'Open';
}

/**
 * Deadlines of the open term, in workflow order (scheduling_term_deadlines;
 * phase, owner and status come from SCHED_DEADLINE_STEPS and schedDeadlineStatus()).
 */
function schedTermDeadlines(): array
{
    if (schedUsesDatabase()) {
        return schedDbTermDeadlines();
    }
    return [
        ['deadline_type' => 'setup_data', 'phase' => 'Setup data', 'owner' => 'Admin', 'due_date' => '2026-07-08', 'status' => 'Done'],
        ['deadline_type' => 'faculty_availability', 'phase' => 'Faculty availability', 'owner' => 'Faculty', 'due_date' => '2026-07-22', 'status' => 'Open'],
        ['deadline_type' => 'staff_drafts', 'phase' => 'Section drafts submitted', 'owner' => 'Staff', 'due_date' => '2026-07-29', 'status' => 'Open'],
        ['deadline_type' => 'officer_review', 'phase' => 'Review & approval', 'owner' => 'Academic Officer', 'due_date' => '2026-08-05', 'status' => 'Open'],
        ['deadline_type' => 'publishing', 'phase' => 'Publish schedule', 'owner' => 'Academic Officer', 'due_date' => '2026-08-07', 'status' => 'Pending'],
    ];
}

/** One deadline of the open term, or null when it has no date yet. */
function schedDeadline(string $type): ?array
{
    foreach (schedTermDeadlines() as $d) {
        if ($d['deadline_type'] === $type && $d['due_date'] !== '') {
            return $d;
        }
    }
    return null;
}

// ================================================================ SOURCE: time blocks

/** Block uses (scheduling_time_blocks.block_type; 'pe_nstp' added on 8 Dec 2026). */
const SCHED_BLOCK_TYPES = ['lecture' => 'Lecture', 'laboratory' => 'Laboratory', 'pe_nstp' => 'PE / NSTP'];

/** Time blocks of the open term (scheduling_time_blocks + scheduling_time_block_days). */
function schedTimeBlockRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbTimeBlockRows();
    }
    return [
        ['id' => 1, 'label' => 'TTh-A', 'days' => [2, 4], 'start_time' => '07:30', 'end_time' => '09:00', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 2, 'label' => 'TTh-B', 'days' => [2, 4], 'start_time' => '09:00', 'end_time' => '10:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 3, 'label' => 'TTh-C', 'days' => [2, 4], 'start_time' => '10:30', 'end_time' => '12:00', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 4, 'label' => 'TTh-E', 'days' => [2, 4], 'start_time' => '13:00', 'end_time' => '14:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 5, 'label' => 'TTh-F', 'days' => [2, 4], 'start_time' => '14:30', 'end_time' => '16:00', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 6, 'label' => 'TTh-G', 'days' => [2, 4], 'start_time' => '16:00', 'end_time' => '17:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 7, 'label' => 'MWF-A', 'days' => [1, 3, 5], 'start_time' => '07:30', 'end_time' => '08:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 8, 'label' => 'MWF-B', 'days' => [1, 3, 5], 'start_time' => '08:30', 'end_time' => '09:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 9, 'label' => 'MWF-C', 'days' => [1, 3, 5], 'start_time' => '09:30', 'end_time' => '10:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 10, 'label' => 'MWF-D', 'days' => [1, 3, 5], 'start_time' => '10:30', 'end_time' => '11:30', 'block_type' => 'lecture', 'is_active' => 1],
        ['id' => 11, 'label' => 'SAT-L1', 'days' => [6], 'start_time' => '08:00', 'end_time' => '11:00', 'block_type' => 'laboratory', 'is_active' => 1],
        ['id' => 12, 'label' => 'SAT-PE', 'days' => [6], 'start_time' => '11:00', 'end_time' => '13:00', 'block_type' => 'pe_nstp', 'is_active' => 1],
        ['id' => 13, 'label' => 'SAT-L2', 'days' => [6], 'start_time' => '13:00', 'end_time' => '16:00', 'block_type' => 'laboratory', 'is_active' => 1],
        ['id' => 14, 'label' => 'WED-PE', 'days' => [3], 'start_time' => '13:00', 'end_time' => '15:00', 'block_type' => 'pe_nstp', 'is_active' => 1],
        ['id' => 15, 'label' => 'FRI-PE', 'days' => [5], 'start_time' => '13:00', 'end_time' => '15:00', 'block_type' => 'pe_nstp', 'is_active' => 1],
        ['id' => 16, 'label' => 'FRI-PE2', 'days' => [5], 'start_time' => '15:00', 'end_time' => '17:00', 'block_type' => 'pe_nstp', 'is_active' => 1],
        ['id' => 17, 'label' => 'TTh-N', 'days' => [2, 4], 'start_time' => '18:00', 'end_time' => '19:30', 'block_type' => 'lecture', 'is_active' => 0],
    ];
}

// ================================================================ SOURCE: rooms

const SCHED_ROOM_STATUSES = ['available' => 'Available', 'under_repair' => 'Maintenance', 'inactive' => 'Inactive'];

function schedRoomTypes(): array
{
    if (schedUsesDatabase()) {
        return schedDbRoomTypes();
    }
    return [
        ['id' => 1, 'code' => 'lecture', 'name' => 'Lecture'],
        ['id' => 2, 'code' => 'computer_lab', 'name' => 'Computer lab'],
        ['id' => 3, 'code' => 'science_lab', 'name' => 'Science lab'],
        ['id' => 4, 'code' => 'avr', 'name' => 'Audio-visual'],
        ['id' => 5, 'code' => 'gym', 'name' => 'PE / Gym'],
    ];
}

function schedBuildings(): array
{
    if (schedUsesDatabase()) {
        return schedDbBuildings();
    }
    return [
        ['id' => 1, 'code' => 'MAIN', 'name' => 'Main Bldg'],
        ['id' => 2, 'code' => 'ANNEX', 'name' => 'Annex'],
        ['id' => 3, 'code' => 'GYM', 'name' => 'Gymnasium'],
    ];
}

/** Rooms (scheduling_rooms; 'note' added on 8 Dec 2026). */
function schedRoomRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbRoomRows();
    }
    return [
        ['id' => 1, 'code' => 'MB-301', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 3, 'room_type_id' => 1, 'room_type' => 'Lecture', 'capacity' => 50, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 2, 'code' => 'MB-302', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 3, 'room_type_id' => 1, 'room_type' => 'Lecture', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 3, 'code' => 'MB-305', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 3, 'room_type_id' => 1, 'room_type' => 'Lecture', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 4, 'code' => 'MB-210', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 2, 'room_type_id' => 1, 'room_type' => 'Lecture', 'capacity' => 40, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 5, 'code' => 'CL-201', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 6, 'code' => 'CL-202', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 7, 'code' => 'CL-203', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 8, 'code' => 'CL-204', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 40, 'status' => 'under_repair', 'unavailable_until' => '2026-07-31', 'note' => 'Aircon repair'],
        ['id' => 9, 'code' => 'GYM-1', 'building_id' => 3, 'building' => 'Gymnasium', 'floor' => 1, 'room_type_id' => 5, 'room_type' => 'PE / Gym', 'capacity' => 120, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 10, 'code' => 'COURT', 'building_id' => 3, 'building' => 'Gymnasium', 'floor' => 1, 'room_type_id' => 5, 'room_type' => 'PE / Gym', 'capacity' => 100, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
        ['id' => 11, 'code' => 'AVR', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 1, 'room_type_id' => 4, 'room_type' => 'Audio-visual', 'capacity' => 150, 'status' => 'available', 'unavailable_until' => null, 'note' => ''],
    ];
}

// ================================================================ SOURCE: programs, subjects, curriculum

/** Programs offered (scheduling_programs, active only): code => name. */
function schedPrograms(): array
{
    if (schedUsesDatabase()) {
        return schedDbPrograms();
    }
    return [
        'BSIT' => 'Bachelor of Science in Information Technology',
        'BSCS' => 'Bachelor of Science in Computer Science',
        'BSBA' => 'Bachelor of Science in Business Administration',
        'BSHM' => 'Bachelor of Science in Hospitality Management',
        'BSCrim' => 'Bachelor of Science in Criminology',
        'BSEd' => 'Bachelor of Secondary Education',
    ];
}

/**
 * Subjects (scheduling_subjects). units = lecture + lab units; hours = meeting
 * hours a week (1 per lecture unit, 3 per lab unit); kind = GE / Major / PE / NSTP;
 * room_type = the room type the subject needs ('' = not set yet).
 */
function schedSubjects(): array
{
    if (schedUsesDatabase()) {
        return schedDbSubjects();
    }
    $s = static fn(string $name, int $units, string $kind, string $roomType): array =>
        ['name' => $name, 'units' => $units, 'hours' => (float) $units, 'kind' => $kind, 'room_type' => $roomType];
    return [
        'GE301' => $s('Purposive Communication', 3, 'GE', 'Lecture'),
        'GE302' => $s('Life and Works of Rizal', 3, 'GE', 'Lecture'),
        'GE303' => $s('Mathematics in the Modern World', 3, 'GE', 'Lecture'),
        'GE305' => $s('Ethics', 3, 'GE', 'Lecture'),
        'IT301' => $s('Database Systems', 3, 'Major', 'Computer lab'),
        'IT302' => $s('Web Development', 3, 'Major', 'Computer lab'),
        'IT303' => $s('Networking', 3, 'Major', 'Computer lab'),
        'IT215' => $s('Discrete Structures', 3, 'Major', 'Computer lab'),
        'IT221' => $s('Data Structures and Algorithms', 3, 'Major', 'Computer lab'),
        'IT222' => $s('Object-Oriented Programming', 3, 'Major', 'Computer lab'),
        'IT231' => $s('Information Management', 3, 'Major', 'Computer lab'),
        'IT305' => $s('Systems Analysis and Design', 3, 'Major', 'Lecture'),
        'IT311' => $s('Platform Technologies (lab)', 3, 'Major', 'Computer lab'),
        'CS101' => $s('Introduction to Computing', 3, 'Major', 'Computer lab'),
        'CS102' => $s('Computer Programming 1', 3, 'Major', 'Computer lab'),
        'CS201' => $s('Data Structures', 3, 'Major', 'Computer lab'),
        'BA101' => $s('Principles of Management', 3, 'Major', 'Lecture'),
        'BA102' => $s('Business Mathematics', 3, 'Major', 'Lecture'),
        'BA103' => $s('Basic Accounting', 3, 'Major', 'Lecture'),
        'BA104' => $s('Microeconomics', 3, 'Major', 'Lecture'),
        'HM101' => $s('Fundamentals of Hospitality', 3, 'Major', 'Lecture'),
        'CR201' => $s('Criminal Law 1', 3, 'Major', 'Lecture'),
        'PE301' => $s('Physical Education', 2, 'PE', 'PE / Gym'),
        'PE302' => $s('Physical Education 2', 2, 'PE', 'PE / Gym'),
        // Taken only through special classes in this sample (not in schedCurriculum()).
        'HM205' => $s('Kitchen Essentials (lab)', 3, 'Major', 'Lecture'),
        'CJ311' => $s('Criminal Investigation', 3, 'Major', 'Lecture'),
        'NSTP2' => $s('National Service Training Program 2', 3, 'NSTP', 'PE / Gym'),
    ];
}

/**
 * Subjects each program takes per year level this semester (Curriculum module).
 * Database: the subjects given to the term's sections (scheduling_section_subjects).
 */
function schedCurriculum(): array
{
    if (schedUsesDatabase()) {
        return schedDbCurriculum();
    }
    return [
        'BSIT' => [1 => ['GE301', 'GE302', 'IT301', 'IT302', 'IT303', 'PE301'],
                   2 => ['GE305', 'IT221', 'IT222', 'IT231', 'IT305', 'IT311', 'PE302']],
        'BSCS' => [1 => ['GE301', 'GE302', 'GE303', 'CS101', 'CS102', 'PE301'],
                   2 => ['GE305', 'IT215', 'CS201', 'IT231', 'PE302']],
        'BSBA' => [1 => ['GE301', 'GE302', 'GE303', 'BA101', 'BA102', 'BA103', 'BA104', 'PE301']],
        'BSHM' => [1 => ['GE301', 'GE302', 'GE303', 'HM101', 'PE301']],
        'BSCrim' => [2 => ['GE305', 'CR201', 'PE302']],
    ];
}

// ================================================================ SOURCE: sections

/**
 * Sections of the open term with their review state
 * (scheduling_sections + scheduling_section_submissions).
 * status: not_started, draft, submitted, returned, approved.
 * return_reason: the Academic Officer's reason category when returning (SCHED_RETURN_REASONS), null otherwise.
 * assigned_to = name of the Staff member who encodes it (scheduling_sections.assigned_staff_id).
 * updated_at = last change: the latest of its rows' updated_at, submitted_at and reviewed_at;
 * null while the section has no rows (P11 "Last Updated").
 * Database: no submission row = not_started; in_progress = draft.
 */
function schedSectionRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbSectionRows();
    }
    $sec = static fn(string $program, int $year, int $max, string $status, ?string $assigned, array $extra = []): array =>
        array_replace(['program' => $program, 'year_level' => $year, 'max_students' => $max, 'status' => $status, 'assigned_to' => $assigned,
            'submitted_at' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'review_comment' => null, 'return_reason' => null, 'updated_at' => null], $extra);
    $ana = 'Ana Cruz';
    return [
        'BSIT-41001' => $sec('BSIT', 1, 45, 'approved', $ana, ['submitted_at' => '2026-07-14 15:20', 'reviewed_by' => 'Dr. Elena Ramos', 'reviewed_at' => '2026-07-16 10:05', 'updated_at' => '2026-07-16 10:05']),
        'BSIT-41002' => $sec('BSIT', 1, 45, 'submitted', $ana, ['submitted_at' => '2026-07-18 16:10', 'updated_at' => '2026-07-18 16:10']),
        'BSIT-41003' => $sec('BSIT', 1, 45, 'submitted', $ana, ['submitted_at' => '2026-07-20 08:24', 'updated_at' => '2026-07-20 08:24']),
        'BSIT-41004' => $sec('BSIT', 1, 45, 'draft', $ana),
        'BSIT-41005' => $sec('BSIT', 1, 45, 'draft', $ana, ['updated_at' => '2026-07-20 08:52']),
        'BSIT-41006' => $sec('BSIT', 1, 45, 'draft', $ana),
        'BSIT-41007' => $sec('BSIT', 1, 45, 'draft', $ana, ['updated_at' => '2026-07-17 13:40']),
        'BSIT-41008' => $sec('BSIT', 1, 45, 'not_started', null),
        'BSIT-42001' => $sec('BSIT', 2, 40, 'draft', $ana, ['updated_at' => '2026-07-16 15:05']),
        'BSIT-42002' => $sec('BSIT', 2, 40, 'draft', $ana, ['updated_at' => '2026-07-15 10:20']),
        'BSIT-42003' => $sec('BSIT', 2, 40, 'returned', $ana, ['submitted_at' => '2026-07-15 11:40', 'reviewed_by' => 'Dr. Elena Ramos', 'reviewed_at' => '2026-07-17 14:30',
            'review_comment' => 'IT311 lab needs a 3-hour Saturday block, not two 1.5-hour blocks.', 'return_reason' => 'lab_split', 'updated_at' => '2026-07-17 14:30']),
        'BSIT-42004' => $sec('BSIT', 2, 40, 'draft', $ana, ['updated_at' => '2026-07-19 16:30']),
        'BSIT-42005' => $sec('BSIT', 2, 40, 'not_started', $ana),
        'BSIT-42006' => $sec('BSIT', 2, 40, 'draft', 'Paolo Lim', ['updated_at' => '2026-07-18 11:15']),
        'BSCS-41002' => $sec('BSCS', 1, 40, 'draft', 'Liza Navarro', ['updated_at' => '2026-07-19 09:30']),
        'BSCS-42002' => $sec('BSCS', 2, 40, 'draft', 'Liza Navarro', ['updated_at' => '2026-07-17 10:50']),
        'BSBA-41005' => $sec('BSBA', 1, 42, 'submitted', 'Joel Reyes', ['submitted_at' => '2026-07-19 10:05', 'updated_at' => '2026-07-19 10:05']),
        'BSHM-41003' => $sec('BSHM', 1, 35, 'draft', 'Nina Torres', ['updated_at' => '2026-07-16 14:20']),
        'BSCrim-42001' => $sec('BSCrim', 2, 40, 'draft', 'Carlo Santos', ['updated_at' => '2026-07-18 15:40']),
    ];
}

// ================================================================ SOURCE: students (Enrollment)

/**
 * The students of each section of the open term, from the Enrollment module (P11 "View Students").
 * Section code => list of students: student_no, name, type, takes.
 *   type   regular: every subject of the section, in the section;
 *          irregular: one or more subjects taken in another section (a back subject,
 *          or another section's class that fits the student's week better).
 *   takes  [[section, subject], …] = the classes the student is enrolled in.
 * The sample makes the regular students from two name lists (no name is used twice and none
 * is a teacher's or a Staff member's); the irregular students are written out.
 * Database: null. Enrollment does not send its class lists yet (integration phase); the
 * tab then says so.
 */
function schedSectionStudentRows(): ?array
{
    if (schedUsesDatabase()) {
        return null;
    }
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    // Students enrolled in each section (regular + irregular), at most its maximum.
    $enrolled = [
        'BSIT-41001' => 44, 'BSIT-41002' => 44, 'BSIT-41003' => 42, 'BSIT-41004' => 45, 'BSIT-41005' => 43,
        'BSIT-41006' => 41, 'BSIT-41007' => 45, 'BSIT-41008' => 38, 'BSIT-42001' => 40, 'BSIT-42002' => 38,
        'BSIT-42003' => 39, 'BSIT-42004' => 36, 'BSIT-42005' => 33, 'BSIT-42006' => 40, 'BSCS-41002' => 40,
        'BSCS-42002' => 37, 'BSBA-41005' => 42, 'BSHM-41003' => 34, 'BSCrim-42001' => 40,
    ];
    // Irregular students: [student no, name, subjects taken in the own section, [[other section, subject], …]].
    $irregular = [
        'BSIT-41005' => [
            ['260109011', 'Jessa Mae Dimaculangan', ['GE301', 'GE302', 'IT301', 'IT302', 'IT303'], [['BSIT-41002', 'PE301']]],
            ['260109012', 'Jhon Rey Macaraeg', ['GE302', 'IT301', 'IT303', 'PE301'], [['BSIT-41001', 'GE301'], ['BSIT-41002', 'IT302']]],
        ],
        'BSIT-41003' => [
            ['260109013', 'Mikee Sarmiento', ['GE301', 'GE302', 'IT301', 'IT302', 'IT303'], [['BSIT-41005', 'PE301']]],
        ],
        'BSIT-42003' => [
            ['240104417', 'Kenneth Alcaraz', ['GE305', 'IT221', 'IT222', 'IT231', 'IT305', 'IT311', 'PE302'], [['BSIT-41001', 'IT303']]],
            ['250109021', 'Rowena Bagtas', ['GE305', 'IT221', 'IT231', 'IT305', 'PE302'], [['BSIT-42001', 'IT222']]],
        ],
        'BSCS-42002' => [
            ['250109022', 'Lorenzo Cabigting', ['GE305', 'IT215', 'CS201', 'PE302'], [['BSIT-42006', 'IT231']]],
        ],
        'BSBA-41005' => [
            ['260109014', 'Shaira Lumabas', ['GE301', 'GE302', 'BA101', 'BA102', 'BA103', 'BA104', 'PE301'], [['BSCS-41002', 'GE303']]],
        ],
    ];
    $first = ['Juan', 'Maria', 'Lance', 'Angelica', 'John Paul', 'Rhea', 'Jerico', 'Jasmine', 'Miguel', 'Patricia',
              'Joshua', 'Nicole', 'Christian', 'Andrea', 'Nathan', 'Camille', 'Rafael', 'Bea', 'Kevin', 'Erika',
              'Jerome', 'Danica', 'Marvin', 'Hazel', 'Adrian', 'Shiela', 'Renz', 'Trisha', 'Bryan', 'Joanna',
              'Gabriel', 'Kimberly', 'Vincent', 'Lovely', 'Aldrin', 'Princess', 'Ramil', 'Clarisse', 'Mikaela', 'Aira'];
    $last = ['Santos', 'Mendoza', 'Ocampo', 'Bautista', 'Tomas', 'Garcia', 'Andrada', 'Castillo', 'Villareal', 'Castro',
             'Salazar', 'Mercado', 'Domingo', 'Gonzales', 'Lopez', 'Aguilar', 'Valdez', 'Pascual', 'Soriano', 'Panganiban',
             'Gutierrez', 'Fernandez', 'Del Rosario', 'De Leon', 'Sison', 'Javier', 'Morales', 'Robles', 'Medina', 'Velasco',
             'Cabrera', 'Padilla', 'Galang', 'Esguerra', 'Quiambao', 'Lacson', 'Mallari', 'Tolentino', 'Manuel', 'Yap',
             'Ilagan', 'Samonte', 'Dela Paz', 'Evangelista', 'Buenaventura'];
    $curriculum = schedCurriculum();
    $sections = schedSectionRows();
    $made = 0;
    $seq = [];
    $out = [];
    foreach ($enrolled as $code => $count) {
        $s = $sections[$code];
        $own = $curriculum[$s['program']][$s['year_level']] ?? [];
        $entry = 27 - (int) $s['year_level'];   // 1st year: 26 (entered 2026)
        $list = [];
        $regular = $count - count($irregular[$code] ?? []);
        for ($i = 0; $i < $regular; $i++) {
            $k = ($made++ * 37) % (count($first) * count($last));   // 37 shares no factor with 40 × 45: every name once
            $seq[$entry] = ($seq[$entry] ?? 0) + 1;
            $list[] = ['student_no' => sprintf('%02d01%05d', $entry, $seq[$entry]),
                       'name' => $first[$k % count($first)] . ' ' . $last[intdiv($k, count($first))], 'type' => 'regular',
                       'takes' => array_map(static fn(string $sub): array => [$code, $sub], $own)];
        }
        foreach ($irregular[$code] ?? [] as [$no, $name, $here, $elsewhere]) {
            $list[] = ['student_no' => $no, 'name' => $name, 'type' => 'irregular',
                       'takes' => array_merge(array_map(static fn(string $sub): array => [$code, $sub], $here), $elsewhere)];
        }
        $out[$code] = $list;
    }
    return $out;
}
// ================================================================ SOURCE: faculty

/**
 * Teachers (scheduling_faculty + qualifications + availability).
 * employee_no = the school's employee number; status = active, on_leave or
 * inactive (only active teachers can be given new classes).
 * load_units = units across the whole term (scheduling_v_faculty_load);
 * the sample rows below hold only part of most teachers' classes.
 * availability = submitted slots [days, start, end, kind]; kind is
 * preferred, available, prefer_not or unavailable. Times outside every slot
 * count as not available. An empty list means the teacher has not submitted
 * availability yet. The short note ("prefers MWF mornings") is worked out from
 * the slots by schedAvailabilitySummary().
 */
function schedTeacherRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbTeacherRows();
    }
    $no = [1 => 'EMP-0412', 2 => 'EMP-0438', 3 => 'EMP-0451', 4 => 'EMP-0387', 5 => 'EMP-0403', 6 => 'EMP-0356', 7 => 'EMP-0429',
           8 => 'EMP-0465', 9 => 'EMP-0472', 10 => 'EMP-0331', 11 => 'EMP-0394', 12 => 'EMP-0481', 13 => 'EMP-0417'];
    $n = 0;
    $t = static function (string $name, string $dept, int $load, array $subjects, array $availability) use ($no, &$n): array {
        return ['name' => $name, 'employee_no' => $no[++$n], 'department' => $dept, 'employment_type' => 'full_time', 'status' => 'active',
                'load_units' => $load, 'subjects' => $subjects, 'availability' => $availability];
    };
    $ccs = 'College of Computer Studies';
    return [
        1 => $t('Prof. Mark Villanueva', $ccs, 18, ['IT301', 'IT305', 'IT231'], [
                [[1, 2, 3, 4, 5], '07:00', '12:00', 'preferred'], [[1, 5], '12:00', '17:00', 'available'],
                [[2, 4], '12:00', '17:00', 'prefer_not'], [[3], '12:00', '17:00', 'unavailable'], [[6], '08:00', '17:00', 'available']]),
        2 => $t('Ms. Joy Aquino', $ccs, 21, ['IT302', 'IT221', 'IT222'], [
                [[1, 3, 5], '07:00', '12:00', 'preferred'], [[2, 4], '07:00', '12:00', 'available'], [[2, 4], '12:00', '17:00', 'prefer_not']]),
        3 => $t('Engr. Ramon Dela Cruz', $ccs, 12, ['IT302', 'IT303', 'IT311'], [
                [[1, 3, 5], '07:00', '12:00', 'available'], [[6], '08:00', '17:00', 'available']]),
        4 => $t('Ms. Kristine Bautista', $ccs, 24, ['GE301', 'GE302', 'GE303', 'GE305'], [
                [[1, 3, 5], '07:00', '12:00', 'preferred'], [[2, 4], '07:00', '12:00', 'available']]),
        5 => $t('Mr. Paolo Garcia', $ccs, 18, ['GE301', 'GE302', 'GE305'], [
                [[2, 4], '07:00', '17:00', 'preferred'], [[1, 3, 5], '07:00', '12:00', 'available']]),
        6 => $t('Engr. Leo Ramirez', $ccs, 27, ['IT301', 'IT302', 'IT215', 'IT221', 'IT231'], [
                [[1, 3, 5], '07:00', '17:00', 'preferred'], [[2, 4], '07:00', '09:00', 'prefer_not'], [[2, 4], '09:00', '12:00', 'available']]),
        7 => $t('Ms. Rina Flores', $ccs, 26, ['IT302', 'IT222', 'IT305', 'IT311', 'CS101', 'CS102'], [
                [[1, 3, 5], '07:00', '12:00', 'available'], [[2, 4], '07:00', '16:00', 'available'],
                [[2, 4], '16:00', '18:00', 'prefer_not'], [[6], '08:00', '17:00', 'available']]),
        8 => $t('Mr. Carlo Ramos', 'General Education', 20, ['PE301', 'PE302'], [
                [[1, 3, 5], '07:00', '12:00', 'available'], [[3], '13:00', '17:00', 'available'],
                [[5], '13:00', '17:00', 'preferred'], [[6], '08:00', '17:00', 'available']]),
        9 => $t('Ms. Ana Dizon', 'General Education', 16, ['PE301', 'PE302', 'NSTP2'], []),
        10 => $t('Dr. Liza Manalo', 'College of Business Administration', 21, ['BA101', 'BA103', 'GE303'], []),
        11 => $t('Mr. Jose Rivera', 'College of Business Administration', 18, ['BA102', 'BA104'], []),
        12 => $t('Ms. Grace Tan', 'College of Hospitality Management', 15, ['HM101', 'HM205'], []),
        13 => $t('Mr. Allan Bernardo', 'College of Criminology', 18, ['CR201', 'CJ311'], []),
    ];
}

// ================================================================ SOURCE: schedule rows

/**
 * Draft schedule rows of the term (scheduling_schedule_entries + meetings).
 * One row = section + subject + teacher + room + time block.
 * A subject of a section with no row yet is "not scheduled".
 * Database: the latest schedule version of the open term; teacher_id is null and
 * room / block are '' while the row has none yet.
 */
function schedScheduleRowsSource(): array
{
    if (schedUsesDatabase()) {
        return schedDbScheduleRowsSource();
    }
    // [id, section, subject, teacher id, room, block, locked]
    $rows = [
        [101, 'BSIT-41005', 'GE301', 4, 'MB-301', 'MWF-A', 0],
        [102, 'BSIT-41005', 'GE302', 5, 'MB-301', 'TTh-B', 0],
        [103, 'BSIT-41005', 'IT301', 1, 'CL-202', 'TTh-E', 0],
        [104, 'BSIT-41005', 'IT302', 2, 'CL-201', 'MWF-C', 0],
        [105, 'BSIT-41005', 'IT303', 3, 'CL-203', 'SAT-L1', 0],
        [106, 'BSIT-41005', 'PE301', 8, 'GYM-1', 'FRI-PE', 0],

        [111, 'BSIT-41003', 'GE301', 4, 'MB-302', 'MWF-B', 1],
        [112, 'BSIT-41003', 'GE302', 5, 'MB-302', 'TTh-C', 1],
        [113, 'BSIT-41003', 'IT301', 1, 'CL-202', 'TTh-F', 0],
        [114, 'BSIT-41003', 'IT302', 2, 'CL-203', 'MWF-C', 0],
        [115, 'BSIT-41003', 'IT303', 3, 'CL-203', 'SAT-L2', 0],
        [116, 'BSIT-41003', 'PE301', 8, 'GYM-1', 'FRI-PE2', 0],

        [121, 'BSIT-41001', 'GE301', 5, 'MB-305', 'MWF-C', 1],
        [122, 'BSIT-41001', 'GE302', 4, 'MB-302', 'TTh-A', 1],
        [123, 'BSIT-41001', 'IT301', 1, 'CL-201', 'MWF-B', 1],
        [124, 'BSIT-41001', 'IT302', 6, 'CL-202', 'MWF-A', 1],
        [125, 'BSIT-41001', 'IT303', 3, 'CL-203', 'MWF-D', 1],
        [126, 'BSIT-41001', 'PE301', 9, 'COURT', 'FRI-PE', 1],

        [131, 'BSIT-41002', 'GE301', 4, 'MB-301', 'MWF-D', 0],
        [132, 'BSIT-41002', 'GE302', 5, 'MB-302', 'TTh-E', 0],
        [133, 'BSIT-41002', 'IT301', 6, 'CL-202', 'MWF-C', 0],
        [134, 'BSIT-41002', 'IT302', 7, 'CL-201', 'TTh-B', 0],
        [135, 'BSIT-41002', 'IT303', 3, 'CL-203', 'MWF-A', 0],
        [136, 'BSIT-41002', 'PE301', 8, 'GYM-1', 'WED-PE', 0],

        [141, 'BSIT-41007', 'IT301', 1, 'CL-202', 'SAT-L2', 0],
        [151, 'BSIT-42001', 'IT221', 2, 'CL-203', 'TTh-B', 1],
        [152, 'BSIT-42001', 'IT222', 2, 'CL-201', 'MWF-A', 1],
        [161, 'BSIT-42002', 'IT305', 1, 'MB-305', 'MWF-D', 0],

        [171, 'BSIT-42003', 'GE305', 5, 'MB-302', 'TTh-F', 0],
        [172, 'BSIT-42003', 'IT221', 6, 'CL-202', 'MWF-B', 0],
        [173, 'BSIT-42003', 'IT222', 7, 'CL-202', 'MWF-D', 0],
        [174, 'BSIT-42003', 'IT231', 6, 'CL-202', 'TTh-B', 0],
        [175, 'BSIT-42003', 'IT305', 7, 'MB-305', 'TTh-C', 0],
        [176, 'BSIT-42003', 'IT311', 7, 'CL-204', 'SAT-L1', 0],
        [177, 'BSIT-42003', 'PE302', 8, 'GYM-1', 'SAT-PE', 0],

        [181, 'BSIT-42004', 'IT305', 1, 'MB-305', 'SAT-L1', 0],
        [182, 'BSIT-42004', 'IT222', 7, 'CL-201', 'TTh-G', 0],
        [191, 'BSIT-42006', 'IT231', 6, 'CL-201', 'TTh-C', 0],

        [201, 'BSCS-41002', 'CS102', 7, 'CL-204', 'TTh-E', 0],
        [211, 'BSCS-42002', 'IT215', 6, 'CL-201', 'TTh-A', 0],

        [221, 'BSBA-41005', 'GE301', 4, 'MB-301', 'MWF-C', 0],
        [222, 'BSBA-41005', 'GE302', 5, 'MB-301', 'TTh-A', 0],
        [223, 'BSBA-41005', 'GE303', 10, 'MB-302', 'MWF-D', 0],
        [224, 'BSBA-41005', 'BA101', 10, 'MB-305', 'TTh-B', 0],
        [225, 'BSBA-41005', 'BA102', 11, 'MB-305', 'MWF-A', 0],
        [226, 'BSBA-41005', 'BA103', 10, 'MB-305', 'TTh-G', 0],
        [227, 'BSBA-41005', 'BA104', 11, 'MB-305', 'MWF-B', 0],
        [228, 'BSBA-41005', 'PE301', 9, 'COURT', 'FRI-PE2', 0],

        [231, 'BSHM-41003', 'HM101', 12, 'MB-210', 'TTh-E', 0],
        [241, 'BSCrim-42001', 'CR201', 13, 'MB-210', 'TTh-E', 0],
    ];
    return array_map(static fn(array $r): array => [
        'id' => $r[0], 'section' => $r[1], 'subject' => $r[2], 'teacher_id' => $r[3],
        'room' => $r[4], 'block' => $r[5], 'is_locked' => (bool) $r[6],
    ], $rows);
}

// ================================================================ SOURCE: conflicts

/**
 * Conflicts found by the last full check (scheduling_conflicts).
 * entry_id = the row that caused it (it carries the badge);
 * other_entry_id = the row it clashes with. status: open or accepted.
 * staff_reason = reason Staff gave for a soft warning when submitting.
 * fixes = suggested fixes that pass the live check (Resolve Conflict modal).
 * Database: open and accepted conflicts of the latest schedule version;
 * teacher_id / room come from the row for teacher / room rules. Fixes are not
 * stored: the server's conflict check works them out (step 3), so they are [] for now.
 */
function schedConflictRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbConflictRows();
    }
    return [
        ['id' => 1, 'type' => 'teacher_overlap', 'entry_id' => 104, 'other_entry_id' => 114, 'teacher_id' => 2, 'room' => null, 'status' => 'open',
         'detail' => 'Teacher already teaches BSIT-41003 at this time', 'detected_at' => '2026-07-20 08:24',
         'fixes' => [
             ['entry_id' => 104, 'change' => 'teacher', 'to' => 3, 'label' => 'teacher <b>Engr. Ramon Dela Cruz</b> (free, 12 → 15 units)', 'result' => 'ok'],
             ['entry_id' => 104, 'change' => 'block', 'to' => 'MWF-D', 'label' => 'time <b>MWF 10:30 – 11:30</b> (CL-201 free)', 'result' => 'ok'],
             ['entry_id' => 114, 'change' => 'teacher', 'to' => 6, 'label' => 'teacher <b>Engr. Leo Ramirez</b> (free, but 27 units — over limit)', 'result' => 'warn'],
         ]],
        ['id' => 2, 'type' => 'room_unavailable', 'entry_id' => 176, 'other_entry_id' => null, 'teacher_id' => null, 'room' => 'CL-204', 'status' => 'open',
         'detail' => 'CL-204 is under maintenance until 31 Jul', 'detected_at' => '2026-07-07 09:12',
         'fixes' => [
             ['entry_id' => 176, 'change' => 'room', 'to' => 'CL-202', 'label' => 'room <b>CL-202</b> (free Sat 8:00 – 11:00, 45 seats)', 'result' => 'ok'],
         ]],
        ['id' => 3, 'type' => 'room_unavailable', 'entry_id' => 201, 'other_entry_id' => null, 'teacher_id' => null, 'room' => 'CL-204', 'status' => 'open',
         'detail' => 'CL-204 is under maintenance until 31 Jul', 'detected_at' => '2026-07-07 09:12',
         'fixes' => [
             ['entry_id' => 201, 'change' => 'room', 'to' => 'CL-201', 'label' => 'room <b>CL-201</b> (free TTh 1:00 – 2:30, 45 seats)', 'result' => 'ok'],
             ['entry_id' => 201, 'change' => 'room', 'to' => 'CL-203', 'label' => 'room <b>CL-203</b> (free TTh 1:00 – 2:30, 45 seats)', 'result' => 'ok'],
         ]],
        ['id' => 4, 'type' => 'room_overlap', 'entry_id' => 241, 'other_entry_id' => 231, 'teacher_id' => null, 'room' => 'MB-210', 'status' => 'open',
         'detail' => 'Room already used by BSHM-41003 at this time', 'detected_at' => '2026-07-19 15:02',
         'fixes' => [
             ['entry_id' => 241, 'change' => 'room', 'to' => 'MB-301', 'label' => 'room <b>MB-301</b> (free TTh 1:00 – 2:30, 50 seats)', 'result' => 'ok'],
         ]],
        ['id' => 5, 'type' => 'load_limit', 'entry_id' => 211, 'other_entry_id' => null, 'teacher_id' => 6, 'room' => null, 'status' => 'open',
         'detail' => 'Engr. Leo Ramirez has 27 of 24 units', 'detected_at' => '2026-07-18 10:41', 'fixes' => []],
        ['id' => 6, 'type' => 'load_limit', 'entry_id' => 182, 'other_entry_id' => null, 'teacher_id' => 7, 'room' => null, 'status' => 'open',
         'detail' => 'Ms. Rina Flores has 26 of 24 units', 'detected_at' => '2026-07-19 13:55', 'fixes' => []],

        ['id' => 7, 'type' => 'outside_preferred_hours', 'entry_id' => 103, 'other_entry_id' => null, 'teacher_id' => 1, 'room' => null, 'status' => 'open',
         'detail' => "Teacher marked TTh afternoon as 'prefer not'", 'detected_at' => '2026-07-17 11:03'],
        ['id' => 8, 'type' => 'outside_preferred_hours', 'entry_id' => 113, 'other_entry_id' => null, 'teacher_id' => 1, 'room' => null, 'status' => 'open',
         'detail' => "Teacher marked TTh afternoon as 'prefer not'", 'detected_at' => '2026-07-16 09:30',
         'staff_reason' => 'CL-202 is the only lab with the DB server and it is free only on TTh afternoons.'],
        ['id' => 9, 'type' => 'outside_preferred_hours', 'entry_id' => 182, 'other_entry_id' => null, 'teacher_id' => 7, 'room' => null, 'status' => 'open',
         'detail' => "Teacher marked TTh 4:00 – 6:00 PM as 'prefer not'", 'detected_at' => '2026-07-19 13:55'],
        ['id' => 10, 'type' => 'long_section_gap', 'entry_id' => 226, 'other_entry_id' => null, 'teacher_id' => null, 'room' => null, 'status' => 'open',
         'detail' => '5.5 h between classes on Tue and Thu', 'detected_at' => '2026-07-19 10:05',
         'staff_reason' => 'BA103 shares MB-305 with other sections; the morning slots are full.'],
        ['id' => 11, 'type' => 'outside_preferred_hours', 'entry_id' => 211, 'other_entry_id' => null, 'teacher_id' => 6, 'room' => null, 'status' => 'accepted',
         'detail' => "Teacher marked TTh 7:00 – 9:00 AM as 'prefer not'", 'detected_at' => '2026-07-10 08:15',
         'resolution_note' => 'Only free lab slot for BSCS 2nd year; the teacher agreed.'],
    ];
}

/** Conflict types (scheduling_conflict_types): code => [name, severity]. */
function schedConflictTypes(): array
{
    if (schedUsesDatabase()) {
        return schedDbConflictTypes();
    }
    return [
        'teacher_overlap' => ['Teacher overlap', 'hard'],
        'room_overlap' => ['Room double-booked', 'hard'],
        'section_overlap' => ['Section overlap', 'hard'],
        'room_capacity' => ['Over capacity', 'hard'],
        'room_type_mismatch' => ['Room type mismatch', 'hard'],
        'room_unavailable' => ['Unavailable room', 'hard'],
        'faculty_unavailable' => ['Teacher not available', 'hard'],
        'load_limit' => ['Load limit exceeded', 'hard'],
        'missing_qualification' => ['Missing qualification', 'hard'],
        'missing_meetings' => ['Missing meetings', 'hard'],
        'outside_preferred_hours' => ['Outside preferred hours', 'soft'],
        'long_section_gap' => ['Long gap for section', 'soft'],
        'room_nearly_full' => ['Room nearly full', 'soft'],
    ];
}

/** When the last full conflict check ran ('Y-m-d H:i'; '' = not run yet). */
function schedLastConflictCheck(): string
{
    if (schedUsesDatabase()) {
        return schedDbLastConflictCheck();
    }
    return '2026-07-20 08:29';
}

// ================================================================ SOURCE: Auto-Assign

/**
 * The latest finished Auto-Assign job of the working version and its proposal
 * (scheduling_solver_jobs). null = no job has finished yet. unplaced = the rows the solver
 * could not place, each [section, subject, reason] (none in the sample).
 */
function schedAutoAssignProposal(): ?array
{
    if (schedUsesDatabase()) {
        return schedDbAutoAssignProposal();
    }
    return [
        'job_id' => 57, 'finished_at' => '2026-07-20 07:40', 'seconds' => 41,
        'sections' => ['BSIT-41006', 'BSIT-41008', 'BSIT-42001', 'BSIT-42005'],
        'rows_total' => 26, 'proposed' => 24, 'locked_kept' => 2, 'hard' => 0, 'soft' => 3,
        // Sample of the proposal: [section, subject, teacher id, room, block, result]
        'rows' => [
            ['BSIT-41006', 'GE301', 4, 'MB-302', 'TTh-B', 'proposed'],
            ['BSIT-41006', 'IT301', 1, 'CL-203', 'TTh-A', 'proposed'],
            ['BSIT-41008', 'IT302', 2, 'CL-201', 'TTh-E', 'soft'],
            ['BSIT-42001', 'IT221', 2, 'CL-203', 'TTh-B', 'locked'],
            ['BSIT-42005', 'IT231', 1, 'CL-202', 'TTh-C', 'proposed'],
            ['BSIT-42005', 'GE305', 5, 'MB-302', 'MWF-A', 'proposed'],
        ],
        'unplaced' => [],
    ];
}

// ================================================================ SOURCE: special classes

/**
 * Special class requests (scheduling_special_classes + _meetings): make-up,
 * extra lab or petition classes outside the regular rows. Every request uses a
 * time block; with a date it meets once on that date, without one every week. status: draft,
 * submitted (DB 'pending'), returned, approved.
 * students = how many attend (a section's size, or the students named in a petition).
 * Database: requests of the open term (rejected and cancelled ones are history); title =
 * subject code + kind; submitted_at = requested_at once sent; attachment = the file's name.
 */
function schedSpecialClassRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbSpecialClassRows();
    }
    $sc = static fn(array $r): array => $r + ['date' => null, 'attachment' => null, 'submitted_at' => null,
        'reviewed_by' => null, 'reviewed_at' => null, 'review_comment' => null, 'return_reason' => null];
    return [
        301 => $sc(['title' => 'HM205 lab', 'kind' => 'laboratory', 'group' => 'BSHM-42001', 'students' => 30, 'subject' => 'HM205',
            'subject_name' => 'Kitchen Essentials (lab)', 'teacher_id' => 12, 'room' => 'MB-210',
            'block' => 'SAT-L1', 'date' => '2026-08-22',
            'encoder' => 'Nina Torres', 'submitted_at' => '2026-07-20 07:25', 'status' => 'submitted',
            'reason' => 'A second lab meeting is needed before the practical exam.']),
        302 => $sc(['title' => 'NSTP2 make-up', 'kind' => 'makeup', 'group' => 'BSIT-42003', 'students' => 40, 'subject' => 'NSTP2',
            'subject_name' => 'National Service Training Program 2', 'teacher_id' => 9, 'room' => 'COURT',
            'block' => 'WED-PE', 'date' => '2026-08-26',
            'encoder' => 'Ana Cruz', 'submitted_at' => '2026-07-15 09:40', 'status' => 'submitted',
            'reason' => 'Replaces the Saturday meeting lost to the campus event on 22 Aug.']),
        303 => $sc(['title' => 'CJ311 petition', 'kind' => 'petition', 'group' => '12 students', 'students' => 12, 'subject' => 'CJ311',
            'subject_name' => 'Criminal Investigation', 'teacher_id' => 13, 'room' => 'MB-210', 'block' => 'SAT-L2',
            'encoder' => 'Carlo Santos', 'submitted_at' => '2026-07-19 14:10', 'status' => 'submitted', 'attachment' => 'petition_CJ311.pdf',
            'reason' => '12 irregular students need CJ311 to graduate this term (petition signed by the students and the Dean).']),
        // Ana's draft (mockup p26): the teacher already teaches at that time, so it can't be submitted yet.
        304 => $sc(['title' => 'IT311 petition', 'kind' => 'petition', 'group' => '9 students', 'students' => 9, 'subject' => 'IT311',
            'subject_name' => 'Platform Technologies (lab)', 'teacher_id' => 3, 'room' => 'CL-201', 'block' => 'SAT-L2',
            'encoder' => 'Ana Cruz', 'status' => 'draft', 'attachment' => 'petition_IT311.pdf',
            'reason' => 'Subject not offered to these students this term; 9 graduating students need it (petition signed by the students and the Dean, attached).']),
    ];
}

/** Kinds of special class (scheduling_special_classes.class_type). */
const SCHED_SPECIAL_KINDS = [
    'petition' => 'Petition class',
    'makeup' => 'Make-up class',
    'laboratory' => 'Laboratory class',
    'irregular' => 'Irregular class',
];

/**
 * Published versions of the schedule (scheduling_schedules, status published/archived), newest first.
 * Database: every version with a publish date (a draft that was replaced unpublished has none).
 */
function schedPublishedVersions(): array
{
    if (schedUsesDatabase()) {
        return schedDbPublishedVersions();
    }
    return [
        ['term' => 'AY 2025-2026 · 2nd Sem', 'term_id' => 2, 'version' => 3, 'published_at' => '2026-01-12 16:20', 'published_by' => 'Dr. Elena Ramos'],
        ['term' => 'AY 2025-2026 · 2nd Sem', 'term_id' => 2, 'version' => 2, 'published_at' => '2025-12-18 10:05', 'published_by' => 'Dr. Elena Ramos'],
        ['term' => 'AY 2025-2026 · 1st Sem', 'term_id' => 1, 'version' => 1, 'published_at' => '2025-08-08 09:30', 'published_by' => 'Dr. Elena Ramos'],
    ];
}

/**
 * The open term's working version (scheduling_schedules, the newest version_no): its number and
 * status (draft | published | archived; none = the term has no version yet).
 */
function schedWorkingVersion(): array
{
    if (schedUsesDatabase()) {
        return schedDbWorkingVersion();
    }
    return ['version' => 1, 'status' => 'draft'];
}

/** People notified when the schedule is published (counts for the Confirm Publish modal). */
function schedPublishAudience(): array
{
    $encoders = array_unique(array_filter(array_column(schedSectionRows(), 'assigned_to')));
    return ['faculty' => count(schedTeacherRows()), 'staff' => count($encoders)];
}

// ================================================================ SOURCE: faculty self-service

/** Teacher record of the signed-in Faculty member (database: scheduling_faculty.user_id = current user; 0 = none). */
function schedCurrentTeacherId(): int
{
    if (schedUsesDatabase()) {
        return schedDbCurrentTeacherId();
    }
    return 1;
}

/**
 * Before the term is published, Faculty see their classes from the draft
 * marked "Tentative". Set to false to show nothing until publication.
 */
const SCHED_FACULTY_SEES_TENTATIVE = true;

/** Load preferences a teacher can choose (scheduling_availability_submissions.load_preference). */
const SCHED_LOAD_PREFERENCES = [
    'full' => 'Full load (21 – 24 units)',
    'regular' => 'Regular load (15 – 20 units)',
    'light' => 'Light load (9 – 14 units)',
];

/** What a cell of the P23 availability grid can mean (scheduling_availability_slots.kind). */
const SCHED_AVAIL_KINDS = [
    'preferred' => 'Preferred', 'available' => 'Available', 'prefer_not' => 'Prefer not', 'unavailable' => 'Not available',
];

/** The smallest P23 grid: Mon–Sat, from 7:00 AM to 5:00 PM (minutes), in 30-minute cells. */
const SCHED_AVAIL_GRID = [7 * 60, 17 * 60, 30];

/**
 * DERIVED. The P23 grid [from, to, step] in minutes: SCHED_AVAIL_GRID widened to cover every
 * time block of the term (evening blocks too, so a teacher can mark them) and the teacher's
 * own hours. The page draws it and the save checks the posted cells against it.
 */
function schedAvailGrid(array $blocks, array $availability): array
{
    [$from, $to, $step] = SCHED_AVAIL_GRID;
    $spans = array_merge(array_map(static fn(array $b): array => [$b['start_time'], $b['end_time']], $blocks),
                         array_map(static fn(array $a): array => [$a[1], $a[2]], $availability));
    foreach ($spans as [$start, $end]) {
        $from = min($from, intdiv(schedMinutes($start), $step) * $step);
        $to = max($to, (int) ceil(schedMinutes($end) / $step) * $step);
    }
    return [$from, $to, $step];
}

/**
 * Availability submissions (scheduling_availability_submissions): when the
 * teacher submitted, load preference, note and ranked preferred subjects.
 * The hours themselves are in schedTeacherRows()['availability'].
 * Database: submitted (or locked) forms of the open term, for the teachers in schedTeacherRows().
 */
function schedAvailabilitySubmissionRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbAvailabilitySubmissionRows();
    }
    return [
        1 => ['submitted_at' => '2026-07-17 16:20', 'load_preference' => 'full',
              'note' => 'Wednesday afternoons: MIT classes at TUP.', 'preferred_subjects' => ['IT301', 'IT305', 'IT231']],
        2 => ['submitted_at' => '2026-07-14 10:12', 'load_preference' => 'full', 'note' => '', 'preferred_subjects' => ['IT302', 'IT222']],
        3 => ['submitted_at' => '2026-07-15 08:47', 'load_preference' => 'regular', 'note' => 'Tue/Thu: industry training.', 'preferred_subjects' => ['IT303', 'IT311']],
        4 => ['submitted_at' => '2026-07-13 14:30', 'load_preference' => 'full', 'note' => '', 'preferred_subjects' => ['GE301', 'GE303']],
        5 => ['submitted_at' => '2026-07-16 09:05', 'load_preference' => 'regular', 'note' => '', 'preferred_subjects' => ['GE302', 'GE305']],
        6 => ['submitted_at' => '2026-07-10 17:40', 'load_preference' => 'full', 'note' => '', 'preferred_subjects' => ['IT221', 'IT231']],
        7 => ['submitted_at' => '2026-07-18 11:25', 'load_preference' => 'full', 'note' => '', 'preferred_subjects' => ['IT222', 'IT311']],
        8 => ['submitted_at' => '2026-07-12 13:00', 'load_preference' => 'regular', 'note' => '', 'preferred_subjects' => ['PE301', 'PE302']],
    ];
}

/**
 * Non-teaching duties from Faculty Management (Schedule Assignment). They are
 * locked on the availability grid and no class may be placed on them.
 * teacher id => [[days, start, end, label]]
 * Database: the open term's duties that duty.updated keeps (scheduling_faculty_duties).
 */
function schedFacultyDutyRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbFacultyDutyRows();
    }
    return [
        1 => [[[5], '15:00', '17:00', 'Consultation']],
    ];
}

/**
 * Absences received from other modules (scheduling_absence_requests): approved
 * leave (leave.approved from Faculty Management) and missed classes
 * (attendance.no_show). date = first day, date_to = last day (same day for one day).
 * entry_id = the one class a no-show is about (null for leave: every class on those days).
 * substitutes = 'Y-m-d:row id' => substitute teacher id (one class on one date).
 * The status (pending until every class is covered) is worked out in schedAbsences().
 * Database: absences that touch the open term's class dates (cancelled ones left out).
 */
function schedAbsenceRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbAbsenceRows();
    }
    return [
        401 => ['teacher_id' => 1, 'date' => '2026-08-26', 'date_to' => '2026-08-26', 'half_day' => null, 'source' => 'leave', 'entry_id' => null,
                'category' => 'Official business', 'received_at' => '2026-07-20 09:02', 'approved_at' => '2026-07-20 09:02', 'substitutes' => []],
        402 => ['teacher_id' => 7, 'date' => '2026-08-27', 'date_to' => '2026-08-28', 'half_day' => null, 'source' => 'leave', 'entry_id' => null,
                'category' => 'Personal leave', 'received_at' => '2026-07-18 15:40', 'approved_at' => '2026-07-18 15:40',
                'substitutes' => ['2026-08-28:173' => 2]],
        403 => ['teacher_id' => 8, 'date' => '2026-08-29', 'date_to' => '2026-08-29', 'half_day' => null, 'source' => 'leave', 'entry_id' => null,
                'category' => 'Official business', 'received_at' => '2026-07-14 11:20', 'approved_at' => '2026-07-14 11:20',
                'substitutes' => ['2026-08-29:177' => 9]],
    ];
}

/** Leave categories (scheduling_absence_requests.reason) as people read them. */
const SCHED_LEAVE_CATEGORIES = ['sick' => 'Sick leave', 'official' => 'Official business', 'personal' => 'Personal leave', 'other' => 'Other leave'];

/** Icon of each notice category (scheduling_notifications.category). */
const SCHED_NOTICE_ICONS = [
    'deadline' => 'ti-calendar-event', 'submission' => 'ti-circle-check', 'return' => 'ti-arrow-back-up',
    'approval' => 'ti-circle-check', 'publish' => 'ti-speakerphone', 'substitution' => 'ti-plane-departure',
    'exam' => 'ti-calendar-event', 'system' => 'ti-bell',
];

/**
 * Notices sent to each teacher (notifications), newest first.
 * Database: the 20 latest of each teacher's login; text = the notice title, icon from its category.
 */
function schedTeacherNoticeRows(): array
{
    if (schedUsesDatabase()) {
        return schedDbTeacherNoticeRows();
    }
    return [
        1 => [
            ['icon' => 'ti-plane-departure', 'text' => 'Leave for Wed, 26 Aug approved in Faculty Management · 2 classes sent for cover', 'at' => '2026-07-20 09:02'],
            ['icon' => 'ti-circle-check', 'text' => 'Availability received', 'at' => '2026-07-17 16:20'],
            ['icon' => 'ti-calendar-event', 'text' => 'Submit your availability for AY 2026-2027 · 1st Semester by Wed, 22 Jul', 'at' => '2026-07-03 10:00'],
        ],
    ];
}

/**
 * Admin setup checklist items. Database: time blocks and rooms are done when the open term
 * has an active block and the campus a room that can be booked; the clone when the open
 * term's working version was copied from a closed term.
 */
function schedSetupChecklist(): array
{
    if (schedUsesDatabase()) {
        return schedDbSetupChecklist();
    }
    return [
        ['task' => 'Time blocks', 'done' => true, 'page' => 'time-block-customizer', 'page_label' => 'Time Block Customizer', 'detail' => null],
        ['task' => 'Rooms', 'done' => true, 'page' => 'room-management', 'page_label' => 'Room Management', 'detail' => null],
        ['task' => 'Clone last term', 'done' => true, 'page' => 'schedule-cloning-tool', 'page_label' => 'Schedule Cloning Tool', 'detail' => 'AY 2025-2026 1st Sem cloned as drafts · 7 Jul'],
    ];
}

/**
 * Rows that used a room when it was closed, per room that is closed now: [room => total].
 * Used for "1 of 3 fixed". Database: room_unavailable conflicts of the working version by
 * the room they are about (scheduling_conflicts.room_id), whatever their status.
 */
function schedRoomClosureHistory(): array
{
    if (schedUsesDatabase()) {
        return schedDbRoomClosureHistory();
    }
    return ['CL-204' => 3];
}

// ================================================================ SOURCE: schedule cloning

/**
 * What cloning a closed term would copy, by program (counts of the source
 * term's sections and rows), its weekly special classes, and the rows that need review because their
 * teacher, room or time block no longer exists. Back end: COUNT(*) over the
 * source term's scheduling_schedule_entries joined to faculty, rooms and blocks.
 * Database: closed terms only; the source is the term's latest published version (else its latest);
 * a row needs review when its teacher is inactive, its block's label has no active block in the
 * open term, or its room is inactive (first match).
 */
function schedCloneSource(int $termId): ?array
{
    if (schedUsesDatabase()) {
        return schedDbCloneSource($termId);
    }
    $sources = [
        1 => [
            'programs' => ['BSIT' => [12, 70], 'BSCS' => [2, 11], 'BSBA' => [1, 8], 'BSHM' => [1, 5], 'BSCrim' => [1, 3], 'BSEd' => [0, 0]],
            'special' => 1,
            'review' => [
                ['program' => 'BSIT', 'section' => 'BSIT-41004', 'subject' => 'IT303', 'reason' => 'Teacher Mr. Dan Uy is inactive'],
                ['program' => 'BSIT', 'section' => 'BSIT-42004', 'subject' => 'IT222', 'reason' => 'Time block TTh-D (12:00 – 1:30 PM) no longer exists'],
                ['program' => 'BSBA', 'section' => 'BSBA-41005', 'subject' => 'BA103', 'reason' => 'Room MB-108 is inactive'],
            ],
        ],
        2 => [
            'programs' => ['BSIT' => [11, 64], 'BSCS' => [2, 10], 'BSBA' => [1, 8], 'BSHM' => [1, 5], 'BSCrim' => [1, 3], 'BSEd' => [0, 0]],
            'special' => 2,
            'review' => [
                ['program' => 'BSIT', 'section' => 'BSIT-42002', 'subject' => 'IT305', 'reason' => 'Teacher Mr. Dan Uy is inactive'],
            ],
        ],
        3 => [
            'programs' => ['BSIT' => [2, 4], 'BSCS' => [0, 0], 'BSBA' => [1, 2], 'BSHM' => [0, 0], 'BSCrim' => [0, 0], 'BSEd' => [0, 0]],
            'special' => 0,
            'review' => [],
        ],
    ];
    return $sources[$termId] ?? null;
}

/**
 * The last clone into the open term, or null when it was never cloned. Database: the open term's
 * latest version with cloned_from_schedule_id; new_sections = its sections the source term did not have.
 */
function schedLastClone(): ?array
{
    if (schedUsesDatabase()) {
        return schedDbLastClone();
    }
    return ['from_term_id' => 1, 'at' => '2026-07-07 14:10', 'by' => 'Admin', 'new_sections' => ['BSIT-41008', 'BSIT-42005']];
}

// ================================================================ SOURCE: exams

/** Names of the exam periods (scheduling_exam_periods.period). */
const SCHED_EXAM_PERIOD_NAMES = ['prelim' => 'Prelim', 'midterm' => 'Midterm', 'prefinal' => 'Pre-final', 'final' => 'Final'];

/** Exam periods of the open term (scheduling_exam_periods). */
function schedExamPeriods(): array
{
    if (schedUsesDatabase()) {
        return schedDbExamPeriods();
    }
    return [
        'prelim' => ['name' => 'Prelim', 'from' => '2026-09-21', 'to' => '2026-09-26'],
        'midterm' => ['name' => 'Midterm', 'from' => '2026-10-19', 'to' => '2026-10-24'],
        'final' => ['name' => 'Final', 'from' => '2026-12-07', 'to' => '2026-12-12'],
    ];
}

/** Exam slots of a day, in order; "slots per day" uses the first N (a job with no time window). */
const SCHED_EXAM_SLOTS = [['07:30', '09:00'], ['09:30', '11:00'], ['13:00', '14:30'], ['15:00', '16:30'], ['17:00', '18:30']];

/** Days the exams may fall on (1 = Monday … 6 = Saturday; never Sunday). */
const SCHED_EXAM_DAYS = [1, 2, 3, 4, 5, 6];

/** Minutes between two exam slots made from a time window. */
const SCHED_EXAM_GAP = 30;

/** Rooms the exam solver may use. */
const SCHED_EXAM_ROOM_SETS = [
    'lecture_lab' => ['Lecture rooms + labs', ['Lecture', 'Computer lab', 'Science lab']],
    'lecture' => ['Lecture rooms only', ['Lecture']],
    'all' => ['All rooms except PE / Gym', ['Lecture', 'Computer lab', 'Science lab', 'Audio-visual']],
];

/**
 * Before the class schedule is published the generator may run as a trial on
 * the draft, so the officer can see the exam load early. Publish Exams stays
 * locked until the class schedule is published. Set to false to lock the page.
 */
const SCHED_EXAMS_TRIAL_ON_DRAFT = true;

/**
 * The latest exam solver job (scheduling_solver_jobs, kind 'exam') with the
 * settings it ran with, or null. on = 'draft' (trial) or 'published'.
 * Database: the latest finished exam_timetable job of the open term; settings from settings_json;
 * on = 'published' when the term had a published version when the job was queued;
 * published_at = when the job's exam period was published.
 */
function schedExamJob(): ?array
{
    if (schedUsesDatabase()) {
        return schedDbExamJob();
    }
    return [
        'job_id' => 58, 'finished_at' => '2026-07-20 08:12', 'seconds' => 6, 'on' => 'draft', 'published_at' => null,
        'settings' => schedExamSettings('prelim', ['slots_per_day' => 5, 'rooms' => 'lecture_lab', 'own_teacher_proctors' => true, 'max_per_day' => 2,
                                                   'window' => ['start' => '07:30', 'end' => '18:30', 'length' => 90]]),
    ];
}

/**
 * An exam job still waiting for the worker or running (P14 "Optimization engine running"), or null:
 * job_id, status (queued / running), period, created_at, started_at, settings (schedExamSettings()).
 * Database: the newest queued or running exam_timetable job of the open term.
 */
function schedExamJobPending(): ?array
{
    if (schedUsesDatabase()) {
        return schedDbExamJobPending();
    }
    return null;
}

// ================================================================ SOURCE: calendar

/**
 * The teacher's private calendar feed (scheduling_calendar_tokens), or null when none was made yet.
 * Only a SHA-256 hash of the token is stored (decided 8 Dec 2026), so the full link can be shown
 * once, right after Make link / Reset link. token_hint = the token's last 4 characters (change 10),
 * shown so the teacher can recognise the link in their calendar app.
 * Database: the teacher's latest link that is not revoked; the feed always carries the classes.
 */
function schedCalendarFeed(int $teacherId): ?array
{
    if (schedUsesDatabase()) {
        return schedDbCalendarFeed($teacherId);
    }
    return [
        1 => ['token_hint' => '9ab4', 'created_at' => '2026-07-06 10:15', 'last_used_at' => null,
              'include' => ['classes' => true, 'substitute' => true, 'proctor' => true, 'room_section' => true]],
    ][$teacherId] ?? null;
}

/**
 * The teacher's proctor duties of published exams (scheduling_exam_rooms of a published
 * scheduling_exam_periods row), by date and time: date, start, end, exam, subject, subject_name,
 * section, room. Empty with the sample: its exam timetable is a trial on the draft, not published.
 */
function schedProctorDuties(int $teacherId): array
{
    if (schedUsesDatabase()) {
        return schedDbProctorDuties($teacherId);
    }
    return [];
}

// ================================================================ SOURCE: Super Admin dashboard

/** The time the pages treat as now. Back end: date('Y-m-d H:i'). */
function schedNow(): string
{
    return schedUsesDatabase() && !defined('SCHED_TODAY') ? date('Y-m-d H:i') : schedToday() . ' 09:10';
}

/**
 * Active accounts per role of the module (users with status active), every role listed.
 * Staff and Faculty follow the sample's encoders and teachers so every page agrees.
 */
function schedAccountCounts(): array
{
    if (schedUsesDatabase()) {
        return schedDbAccountCounts();
    }
    return [
        'superadmin' => 1,
        'sms_admin' => 2,
        'academic_officer' => 1,
        'staff' => count(array_unique(array_filter(array_column(schedSectionRows(), 'assigned_to')))),
        'faculty' => count(schedTeacherRows()),
    ];
}

/**
 * Failed sign-ins of the last 7 days, newest first: [at, account, attempts, locked].
 * locked = the account was locked after these attempts (5 in a row).
 * Database: the activity log's login_failed and lockout entries, one line per account and day.
 */
function schedFailedSignIns(): array
{
    if (schedUsesDatabase()) {
        return schedDbFailedSignIns();
    }
    return [
        ['at' => '2026-07-20 07:58', 'account' => 'm.villanueva@bcp.edu.ph', 'attempts' => 2, 'locked' => false],
        ['at' => '2026-07-19 21:14', 'account' => 'j.reyes@bcp.edu.ph', 'attempts' => 5, 'locked' => true],
        ['at' => '2026-07-17 18:30', 'account' => 'r.flores@bcp.edu.ph', 'attempts' => 1, 'locked' => false],
    ];
}

/**
 * Successful sign-ins per day for the last 14 days, oldest first ('Y-m-d' => count).
 * The last day is today so far. Database: the activity log's login entries per day.
 */
function schedSignInsPerDay(): array
{
    if (schedUsesDatabase()) {
        return schedDbSignInsPerDay();
    }
    $counts = [16, 18, 15, 17, 9, 2, 19, 18, 17, 21, 19, 10, 3, 10];
    $out = [];
    foreach ($counts as $i => $n) {
        $out[date('Y-m-d', strtotime(schedToday() . ' -' . (13 - $i) . ' days'))] = $n;
    }
    return $out;
}

/**
 * Audit-log entries per role over the last 7 days (today included), role => count, most first.
 * Database: the activity log of the module's roles, sign-ins and sign-outs left out.
 */
function schedAuditCountsByRole(): array
{
    if (schedUsesDatabase()) {
        return schedDbAuditCountsByRole();
    }
    return ['staff' => 436, 'academic_officer' => 118, 'sms_admin' => 41, 'faculty' => 27, 'superadmin' => 9];
}

/**
 * The four prediction models, active version of each (scheduling_ai_models, new table:
 * see the Dashboards and AI design). metric: off_by (lower is better), top3 (% of cases
 * where the right person is in the first three suggestions) or auc (0.5 = guessing).
 * score / rule_score = the model and its simple rule on the held-out term.
 * rows = training rows; rows_recommended = below this the model shows a low-data label.
 * status: active, off (switched off by the Super Admin) or none (never trained).
 */
function schedAiModels(): array
{
    if (schedUsesDatabase()) {
        return schedDbAiModels();
    }
    return [
        'demand' => ['name' => 'Section demand forecast', 'short' => 'Demand', 'version' => 3, 'status' => 'active',
            'metric' => 'off_by', 'score' => 0.5, 'rule_score' => 1.2, 'rule' => 'Same term last year',
            'method' => 'Gradient boosting regressor', 'rows' => 144, 'rows_recommended' => 100,
            'predicts' => 'How many sections each program needs next term, with a likely range'],
        'teacher_match' => ['name' => 'Teacher match recommender', 'short' => 'Teacher match', 'version' => 2, 'status' => 'active',
            'metric' => 'top3', 'score' => 81, 'rule_score' => 58, 'rule' => 'Qualified + lowest load',
            'method' => 'Gradient boosting classifier', 'rows' => 14736, 'rows_recommended' => 1000,
            'predicts' => 'The best 3 teachers for a subject row, with a match %'],
        'return_risk' => ['name' => 'Return-risk prediction', 'short' => 'Return risk', 'version' => 1, 'status' => 'active',
            'metric' => 'auc', 'score' => 0.74, 'rule_score' => 0.50, 'rule' => 'Chance level',
            'method' => 'Logistic regression', 'rows' => 312, 'rows_recommended' => 1000,
            'predicts' => 'Chance the Academic Officer returns a submitted section, with the main reason'],
        'substitute' => ['name' => 'Substitute recommender', 'short' => 'Substitute', 'version' => 1, 'status' => 'active',
            'metric' => 'top3', 'score' => 76, 'rule_score' => 49, 'rule' => 'Free + qualified + lowest load',
            'method' => 'Gradient boosting classifier', 'rows' => 268, 'rows_recommended' => 100,
            'predicts' => 'The best 3 substitutes for each class of an absent teacher'],
    ];
}

/** Training is blocked below this many rows (Dashboards and AI: safety rules). */
const SCHED_AI_MIN_ROWS = 100;

/** Fairness check: no teacher may get more than this % of all suggestions or substitute duties. */
const SCHED_AI_FAIR_SHARE_MAX = 10;

/**
 * Detail of each model for P26 AI Model Training (scheduling_ai_models: one row per version;
 * test results and drivers come from the training job that made the version).
 *   data / test_term   what the active version learned from and the term held out for the test
 *                      (the newest past term; it is left out of training)
 *   test               demand: per program [program, predicted, rule, actual];
 *                      others: measures [label, rule, model, unit, lower_better]
 *                      (the first measure is the headline score of schedAiModels())
 *   drivers            share of the model's decisions per input, %, adding to 100
 *   versions           newest first; status active, candidate (trained, waiting for the
 *                      Super Admin), previous (roll back possible) or retired
 *   train              choices of the Train form: data => rows, methods (first = recommended)
 */
function schedAiModelDetails(): array
{
    if (schedUsesDatabase()) {
        return schedDbAiModelDetails();
    }
    $sa = 'Roberto Lim';
    $testTerm = 'AY 2025-2026 · 2nd Semester';
    return [
        'demand' => [
            'library' => 'scikit-learn',
            'data' => '6 terms (AY 2023-2024 to AY 2025-2026, 1st and 2nd Semesters) of enrolment per program and year level',
            'source' => 'Registrar enrolment counts (CSV import), then each closed term',
            'test_term' => $testTerm,
            'test' => [
                ['program' => 'BSIT', 'predicted' => 12, 'rule' => 10, 'actual' => 13],
                ['program' => 'BSCS', 'predicted' => 2, 'rule' => 3, 'actual' => 2],
                ['program' => 'BSBA', 'predicted' => 2, 'rule' => 1, 'actual' => 1],
                ['program' => 'BSHM', 'predicted' => 1, 'rule' => 2, 'actual' => 1],
                ['program' => 'BSCrim', 'predicted' => 1, 'rule' => 1, 'actual' => 2],
                ['program' => 'BSEd', 'predicted' => 0, 'rule' => 1, 'actual' => 0],
            ],
            'drivers' => ['Same term last year' => 41, 'Sections this term' => 24, '1st-year applicants' => 17,
                          'Students who stay' => 11, 'Program trend' => 7],
            'versions' => [
                ['version' => 3, 'trained_at' => '2026-07-03', 'by' => $sa, 'terms' => 6, 'score' => 0.5, 'status' => 'active'],
                ['version' => 2, 'trained_at' => '2026-01-12', 'by' => $sa, 'terms' => 5, 'score' => 0.7, 'status' => 'previous'],
                ['version' => 1, 'trained_at' => '2025-07-10', 'by' => $sa, 'terms' => 4, 'score' => 0.9, 'status' => 'retired'],
            ],
            'train' => [
                'data' => ['6 terms · AY 2023-2024 to 2025-2026' => 144, '5 terms · AY 2023-2024 2nd Sem to 2025-2026' => 120],
                'methods' => ['Gradient boosting', 'Random forest', 'Linear regression'],
            ],
        ],
        'teacher_match' => [
            'library' => 'scikit-learn',
            'data' => '5 terms (AY 2023-2024 2nd Semester to AY 2025-2026 2nd Semester) of who taught what, as subject row and qualified teacher pairs',
            'source' => 'Faculty Management Teaching History, then each closed term',
            'test_term' => $testTerm,
            'test' => [
                ['label' => 'Correct teacher in top 3', 'rule' => 58, 'model' => 81, 'unit' => '%', 'lower_better' => false],
                ['label' => 'Correct teacher ranked first', 'rule' => 31, 'model' => 52, 'unit' => '%', 'lower_better' => false],
                ['label' => 'Largest share of suggestions for one teacher', 'rule' => null, 'model' => 7, 'unit' => '%', 'lower_better' => true],
            ],
            'drivers' => ['Taught this subject before' => 34, 'Qualification match' => 27, 'Availability fit' => 18,
                          'Load this term' => 13, 'Preference (prefer / prefer not)' => 8],
            'versions' => [
                ['version' => 3, 'trained_at' => '2026-07-20', 'by' => $sa, 'terms' => 5, 'score' => 83, 'status' => 'candidate'],
                ['version' => 2, 'trained_at' => '2026-01-14', 'by' => $sa, 'terms' => 5, 'score' => 81, 'status' => 'active'],
                ['version' => 1, 'trained_at' => '2025-07-12', 'by' => $sa, 'terms' => 3, 'score' => 74, 'status' => 'retired'],
            ],
            'train' => [
                'data' => ['5 terms · AY 2023-2024 2nd Sem to 2025-2026' => 14736, '3 terms · AY 2025-2026' => 8902],
                'methods' => ['Gradient boosting', 'Random forest', 'Logistic regression'],
            ],
        ],
        'return_risk' => [
            'library' => 'scikit-learn',
            'data' => '3 terms (AY 2025-2026) of reviewed sections: 312 submitted sections and whether each was returned',
            'source' => 'Every review in SMS 2 (added automatically)',
            'test_term' => $testTerm,
            'test' => [
                ['label' => 'AUC (0.50 = guessing)', 'rule' => 0.50, 'model' => 0.74, 'unit' => '', 'lower_better' => false],
                ['label' => 'Returned sections caught in the riskiest fifth', 'rule' => 20, 'model' => 46, 'unit' => '%', 'lower_better' => false],
            ],
            'drivers' => ['Open conflicts on the section' => 38, 'Rows without a teacher' => 22, 'Long gaps between classes' => 17,
                          'Room type mismatch' => 14, 'Days left before the deadline' => 9],
            'versions' => [
                ['version' => 1, 'trained_at' => '2026-06-15', 'by' => $sa, 'terms' => 3, 'score' => 0.74, 'status' => 'active'],
            ],
            'train' => [
                'data' => ['3 terms · AY 2025-2026' => 312],
                'methods' => ['Logistic regression', 'Gradient boosting'],
            ],
        ],
        'substitute' => [
            'library' => 'scikit-learn',
            'data' => '3 terms (AY 2025-2026) of substitute assignments: 268 covered classes',
            'source' => 'Academic Affairs substitute log, then every coverage in SMS 2',
            'test_term' => $testTerm,
            'test' => [
                ['label' => 'Substitute who took the class in top 3', 'rule' => 49, 'model' => 76, 'unit' => '%', 'lower_better' => false],
                ['label' => 'Substitute who took the class ranked first', 'rule' => 27, 'model' => 45, 'unit' => '%', 'lower_better' => false],
                ['label' => 'Largest share of substitute duties for one teacher', 'rule' => null, 'model' => 8, 'unit' => '%', 'lower_better' => true],
            ],
            'drivers' => ['Free at the class time' => 36, 'Taught the subject' => 28, 'Duties already this term' => 16,
                          'Classes in the same building' => 12, 'Load this term' => 8],
            'versions' => [
                ['version' => 1, 'trained_at' => '2026-06-15', 'by' => $sa, 'terms' => 3, 'score' => 76, 'status' => 'active'],
            ],
            'train' => [
                'data' => ['3 terms · AY 2025-2026' => 268],
                'methods' => ['Gradient boosting', 'Random forest', 'Logistic regression'],
            ],
        ],
    ];
}

/**
 * Training jobs (scheduling_solver_jobs, job type ai_training), newest first. A finished job
 * waits for the Super Admin: decision null = not yet activated or kept.
 * measures: [label, rule, active, new, unit] on the held-out term; fair_share = the largest
 * share of suggestions one teacher gets from the new version (%).
 */
function schedAiTrainingJobs(): array
{
    if (schedUsesDatabase()) {
        return schedDbAiTrainingJobs();
    }
    return [
        ['job_id' => 59, 'model' => 'teacher_match', 'version' => 3, 'status' => 'finished',
         'started_at' => '2026-07-20 08:40', 'finished_at' => '2026-07-20 08:41', 'by' => 'Roberto Lim',
         'method' => 'Gradient boosting', 'test_term' => 'AY 2025-2026 · 2nd Semester', 'decision' => null,
         'measures' => [
             ['label' => 'Correct teacher in top 3', 'rule' => 58, 'active' => 81, 'new' => 83, 'unit' => '%'],
             ['label' => 'Correct teacher ranked first', 'rule' => 31, 'active' => 52, 'new' => 55, 'unit' => '%'],
             ['label' => 'Largest share of suggestions for one teacher', 'rule' => null, 'active' => 7, 'new' => 6, 'unit' => '%'],
         ],
         'fair_share' => 6],
    ];
}

/**
 * Room use of closed terms (from their schedule rows): sections, and per room group the booked
 * hours and open hours a week, Mon-Sat. Database: scheduling_term_room_use, saved by Close Term;
 * sections = the term's sections (programs no longer offered included).
 */
function schedRoomUseHistory(): array
{
    if (schedUsesDatabase()) {
        return schedDbRoomUseHistory();
    }
    return [
        1 => ['sections' => 17, 'groups' => ['Computer labs' => [150, 336], 'Lecture rooms' => [140, 420], 'Other rooms' => [24, 252]]],
        2 => ['sections' => 19, 'groups' => ['Computer labs' => [160, 336], 'Lecture rooms' => [150, 420], 'Other rooms' => [28, 252]]],
        3 => ['sections' => 4, 'groups' => ['Computer labs' => [30, 336], 'Lecture rooms' => [20, 336], 'Other rooms' => [0, 252]]],
    ];
}

/**
 * Next term's section forecast from the demand model (scheduling_ai_predictions, target type
 * program): program => [predicted, low, high]. Same-term-last-year is term 2.
 */
function schedSectionForecast(): array
{
    if (schedUsesDatabase()) {
        return schedDbSectionForecast();
    }
    return [
        'term' => ['academic_year' => '2026-2027', 'semester' => '2nd'],
        'same_term_last_year' => 2,
        'model' => 'demand',
        'programs' => [
            'BSIT' => [14, 13, 15], 'BSCS' => [2, 2, 3], 'BSBA' => [1, 1, 2],
            'BSHM' => [1, 1, 2], 'BSCrim' => [2, 1, 2], 'BSEd' => [0, 0, 1],
        ],
    ];
}

/** Reason categories the Academic Officer picks when returning a section. */
const SCHED_RETURN_REASONS = [
    'lab_split' => 'Lab subject split into short blocks',
    'hard_conflict' => 'Open hard conflict',
    'teacher_load' => 'Teacher over the unit limit',
    'room' => 'Wrong room type or size',
    'gap' => 'Long gap between classes',
    'other' => 'Other',
];

/** Return-risk levels: at or above this % = High / Medium; below Medium = Low. */
const SCHED_RISK_HIGH = 50;
const SCHED_RISK_MEDIUM = 30;

/**
 * Return-risk scores of the open term's sections (scheduling_ai_predictions of the return-risk
 * model, target type section): code => % chance the Academic Officer returns it if submitted
 * as it is now. Every draft, returned and submitted section has one. The reasons shown beside
 * a score are built from the section's own rows and conflicts (schedSectionRiskReasons()).
 */
function schedReturnRiskScores(): array
{
    if (schedUsesDatabase()) {
        return schedDbReturnRiskScores();
    }
    return [
        'BSIT-41005' => 61, 'BSIT-42004' => 52, 'BSIT-42003' => 47, 'BSCS-41002' => 44, 'BSCS-42002' => 41,
        'BSCrim-42001' => 38, 'BSIT-42001' => 34, 'BSIT-42002' => 31, 'BSIT-42006' => 29, 'BSBA-41005' => 27,
        'BSIT-41007' => 24, 'BSHM-41003' => 22, 'BSIT-41003' => 21, 'BSIT-41004' => 18, 'BSIT-41006' => 18,
        'BSIT-41002' => 12,
    ];
}

/**
 * Reviews of the last full academic year (the one before the open term's; the return-risk
 * model's training data): reviews made, returns among them, the returns per reason category
 * (most first), and the average days from sent to decided (null when there was no review).
 * Database: scheduling_section_reviews.
 */
function schedReturnStats(): array
{
    if (schedUsesDatabase()) {
        return schedDbReturnStats();
    }
    return ['label' => 'AY 2025-2026', 'reviewed' => 312, 'returned' => 58, 'avg_review_days' => 2.4,
            'reasons' => ['lab_split' => 21, 'hard_conflict' => 14, 'teacher_load' => 9, 'room' => 8, 'gap' => 4, 'other' => 2]];
}

/**
 * Teacher-match suggestions for empty rows (scheduling_ai_predictions of the teacher-match
 * model): one entry per empty row shown, candidates best first [teacher id, match %, terms
 * taught]. terms taught comes from Faculty Management's Teaching History. Only qualified
 * teachers who stay within their unit limit are suggested (hard rules first).
 */
function schedTeacherSuggestions(): array
{
    if (schedUsesDatabase()) {
        return schedDbTeacherSuggestions();
    }
    return [
        ['section' => 'BSIT-41006', 'subject' => 'IT302', 'candidates' => [[3, 88, 4], [2, 74, 6]]],
    ];
}

/** Teacher-match strength of an empty row's best teacher: at or above = Strong / Fair; below Fair = Weak. */
const SCHED_MATCH_STRONG = 80;
const SCHED_MATCH_FAIR = 60;

/**
 * Best teacher-match % of each empty row (scheduling_ai_predictions of the teacher-match model,
 * target type row: the top candidate's score). In the sample every empty row of a subject has the
 * same best teacher, so the scores are given per subject. null = no candidate: no qualified
 * teacher stays within the unit limit, so the model has nobody to rank (hard rules first).
 */
function schedTeacherMatchBest(): array
{
    if (schedUsesDatabase()) {
        return schedDbTeacherMatchBest();
    }
    return [
        'GE301' => 82, 'GE302' => 82, 'GE303' => 77, 'GE305' => 80, 'PE301' => 91, 'PE302' => 90,
        'IT221' => 72, 'IT222' => 64, 'IT231' => 83, 'IT301' => 84, 'IT302' => 88, 'IT303' => 86,
        'IT305' => 81, 'IT311' => 85, 'CS101' => null, 'CS201' => null,
    ];
}

/**
 * Open account requests (new account, password reset, role change). forwarded = sent on by the Admin.
 * Database: the system keeps only password-reset requests (password_reset_requests, pending),
 * which the module's Admin decides, so none is forwarded.
 */
function schedAccountRequests(): array
{
    if (schedUsesDatabase()) {
        return schedDbAccountRequests();
    }
    return [
        ['type' => 'New account', 'for' => 'Ms. Lea Santos (Staff)', 'at' => '2026-07-18 10:20', 'forwarded' => true],
        ['type' => 'Role change', 'for' => 'Ms. Rina Flores → Academic Officer', 'at' => '2026-07-19 09:15', 'forwarded' => true],
        ['type' => 'Password reset', 'for' => 'j.reyes@bcp.edu.ph', 'at' => '2026-07-20 07:05', 'forwarded' => false],
    ];
}

// ================================================================ DERIVED (keep in the back-end phase)

/** Time blocks by label, with in_use = used by any schedule row. */
function schedTimeBlocks(): array
{
    $used = array_flip(array_column(schedScheduleRowsSource(), 'block'));
    return array_map(static fn(array $b): array => $b + ['in_use' => isset($used[$b['label']])], schedTimeBlockRows());
}

/** Day pattern used by the list filter: 'mwf', 'tth', 'sat' or 'other'. */
function schedDayPattern(array $days): string
{
    sort($days);
    return match ($days) {
        [1, 3, 5] => 'mwf',
        [2, 4] => 'tth',
        [6] => 'sat',
        default => 'other',
    };
}

/** '3F' style floor label. */
function schedFloor(int $floor): string
{
    return $floor . 'F';
}

function schedTimeBlockByLabel(string $label): ?array
{
    static $map = null;
    $map ??= array_column(schedTimeBlocks(), null, 'label');
    return $map[$label] ?? null;
}

/** Rooms with draft_rows = sections of draft or returned rows that use the room. */
function schedRooms(): array
{
    $sections = schedSectionRows();
    $byRoom = [];
    foreach (schedScheduleRowsSource() as $r) {
        $st = $sections[$r['section']]['status'] ?? '';
        if (in_array($st, ['draft', 'returned', 'submitted'], true)) {
            $byRoom[$r['room']][$r['section']] = true;
        }
    }
    return array_map(static fn(array $room): array => $room + ['draft_rows' => array_keys($byRoom[$room['code']] ?? [])], schedRoomRows());
}

function schedRoomByCode(string $code): ?array
{
    static $map = null;
    $map ??= array_column(schedRooms(), null, 'code');
    return $map[$code] ?? null;
}

/** Teachers by id, with id and max_units (term limit for the employment type). */
function schedTeachers(): array
{
    $term = schedCurrentTerm();
    $out = [];
    foreach (schedTeacherRows() as $id => $t) {
        $max = $t['employment_type'] === 'part_time' ? ($term['max_units_part_time'] ?? 12) : ($term['max_units_full_time'] ?? 24);
        $out[$id] = ['id' => $id, 'max_units' => (int) $max] + $t + ['availability_note' => schedAvailabilitySummary($t['availability'])];
    }
    return $out;
}

/**
 * Short note on a teacher's hours, e.g. "prefers MWF mornings": the preferred
 * slots, else the available ones ("available most days" from 5 days on).
 */
function schedAvailabilitySummary(array $availability): string
{
    if (!$availability) {
        return 'availability not submitted';
    }
    $phrase = static function (array $slot): string {
        [$days, $start, $end] = $slot;
        sort($days);
        $period = $end <= '12:00' ? 'mornings' : ($start >= '12:00' ? 'afternoons' : '');
        $word = match (true) {
            $days === [1, 2, 3, 4, 5] => 'weekday',
            count($days) === 1 => SCHED_DAY_NAMES[$days[0]] ?? '?',
            default => schedDaysShort($days),
        };
        if ($period !== '') {
            return $word . ' ' . $period;
        }
        return count($days) === 1 || $word === 'weekday' ? $word . 's' : $word;
    };
    $of = static fn(string $kind): array => array_values(array_filter($availability, static fn(array $s): bool => $s[3] === $kind));
    if ($preferred = $of('preferred')) {
        return 'prefers ' . implode(' and ', array_map($phrase, $preferred));
    }
    $available = $of('available');
    if (!$available) {
        return 'no available hours';
    }
    if (count(array_unique(array_merge(...array_column($available, 0)))) >= 5) {
        return 'available most days';
    }
    return 'available ' . implode(' and ', array_map($phrase, $available));
}

function schedTeacher(?int $id): ?array
{
    return $id === null ? null : (schedTeachers()[$id] ?? null);
}

/** Units left at or below this (but above 0) = "Limited" on P12: room for one more class at most. */
const SCHED_LOAD_LIMITED_LEFT = 5;

/**
 * Load status of a teacher (P12): unavailable (on leave or inactive: no new classes), over (above
 * the unit limit: blocks publishing), full (at the limit), limited (1 to SCHED_LOAD_LIMITED_LEFT
 * units left) or available. Returns [key, label, tone for schedStatusBadge-like pills].
 */
function schedTeacherLoadStatus(array $t): array
{
    $left = $t['max_units'] - $t['load_units'];
    return match (true) {
        ($t['status'] ?? 'active') !== 'active' => ['unavailable', 'Unavailable'],
        $left < 0 => ['over', 'Over the limit'],
        $left === 0 => ['full', 'Full'],
        $left <= SCHED_LOAD_LIMITED_LEFT => ['limited', 'Limited'],
        default => ['available', 'Available'],
    };
}

/**
 * A suggested teacher for each subject without a teacher (P12, Subjects Without a Teacher),
 * in the order of schedUnassignedRows(), keyed "section|subject". Only active, qualified
 * teachers who stay within their unit limit are suggested; the suggestions count against
 * each other (a teacher with 6 units left is suggested for two 3-unit subjects, not ten).
 * The subjects the teacher-match model ranked come first (so its pick is the one shown on every
 * page), then those with the fewest qualified teachers. Each subject takes the
 * teacher-match model's candidates in their order where the model ranked it
 * (schedTeacherSuggestions(), basis 'ai' with the match % and terms taught), else the qualified
 * teacher with the most units left (basis 'rule', the lightest load, as Auto-Assign prefers).
 * The time and room are picked when the subject is assigned (live check), not here.
 * Each entry: the unassigned row + teacher_id (null = nobody), basis, score, terms,
 * load_after (the teacher's units with this and the earlier suggestions), qualified (ids of
 * active qualified teachers) and reason (why nobody, or '').
 */
function schedUnassignedSuggestions(?array $rows = null): array
{
    $teachers = schedTeachers();
    $rows ??= schedUnassignedRows();
    $left = [];
    foreach ($teachers as $id => $t) {
        $left[$id] = $t['max_units'] - $t['load_units'];
    }
    $ai = [];
    foreach (schedTeacherSuggestions() as $g) {
        $ai[$g['section'] . '|' . $g['subject']] = $g['candidates'];
    }
    $qualified = [];
    foreach ($rows as $i => $r) {
        $qualified[$i] = array_values(array_map(static fn(array $t): int => $t['id'], array_filter($teachers,
            static fn(array $t): bool => ($t['status'] ?? 'active') === 'active' && in_array($r['subject'], $t['subjects'], true))));
    }
    $order = array_keys($rows);
    $rank = static fn(int $i): array => [isset($ai[$rows[$i]['section'] . '|' . $rows[$i]['subject']]) ? 0 : 1, count($qualified[$i]), $i];
    usort($order, static fn(int $a, int $b): int => $rank($a) <=> $rank($b));
    $out = [];
    foreach ($order as $i) {
        $r = $rows[$i];
        $key = $r['section'] . '|' . $r['subject'];
        $pick = null;
        $basis = null;
        $score = null;
        $terms = null;
        foreach ($ai[$key] ?? [] as [$tid, $pct, $taught]) {
            if (in_array($tid, $qualified[$i], true) && $left[$tid] >= $r['units']) {
                [$pick, $basis, $score, $terms] = [$tid, 'ai', $pct, $taught];
                break;
            }
        }
        if ($pick === null) {
            foreach ($qualified[$i] as $tid) {
                if ($left[$tid] >= $r['units'] && ($pick === null || $left[$tid] > $left[$pick])) {
                    $pick = $tid;
                }
            }
            $basis = $pick === null ? null : 'rule';
        }
        $reason = '';
        if ($pick !== null) {
            $left[$pick] -= $r['units'];
        } elseif (!$qualified[$i]) {
            $reason = 'No active teacher is qualified for ' . $r['subject'] . '.';
        } else {
            $reason = 'Every qualified teacher is full once the other suggestions are counted: ' . implode(', ', array_map(static fn(int $tid): string =>
                $teachers[$tid]['name'] . ' (' . ($teachers[$tid]['max_units'] - $left[$tid]) . '/' . $teachers[$tid]['max_units'] . ')', $qualified[$i])) . '.';
        }
        $out[$i] = [$key, $r + ['teacher_id' => $pick, 'basis' => $basis, 'score' => $score, 'terms' => $terms,
            'load_after' => $pick === null ? null : $teachers[$pick]['max_units'] - $left[$pick], 'qualified' => $qualified[$i], 'reason' => $reason]];
    }
    ksort($out);
    return array_column($out, 1, 0);
}

/** Programs whose sections have a subject the teacher can teach (P12 Program filter). */
function schedTeacherPrograms(): array
{
    $bySubject = [];
    foreach (schedSections() as $s) {
        foreach ($s['subjects'] as $sub) {
            $bySubject[$sub['code']][$s['program']] = true;
        }
    }
    $out = [];
    foreach (schedTeachers() as $id => $t) {
        $p = [];
        foreach ($t['subjects'] as $code) {
            $p += $bySubject[$code] ?? [];
        }
        $out[$id] = array_keys($p);
        sort($out[$id]);
    }
    return $out;
}

/** Schedule rows with block times, subject and teacher names filled in. */
function schedScheduleRows(): array
{
    static $rows = null;
    if ($rows !== null) {
        return $rows;
    }
    $subjects = schedSubjects();
    $teachers = schedTeachers();
    $sections = schedSectionRows();
    $rows = [];
    foreach (schedScheduleRowsSource() as $r) {
        $b = schedTimeBlockByLabel($r['block']);
        $rows[$r['id']] = $r + [
            'days' => $b['days'] ?? [], 'start' => $b['start_time'] ?? '', 'end' => $b['end_time'] ?? '',
            'subject_name' => $subjects[$r['subject']]['name'] ?? $r['subject'],
            'units' => $subjects[$r['subject']]['units'] ?? 0,
            'teacher' => $teachers[$r['teacher_id']]['name'] ?? '',
            'section_status' => $sections[$r['section']]['status'] ?? 'draft',
            'encoder' => $sections[$r['section']]['assigned_to'] ?? null,
        ];
    }
    return $rows;
}

/** Conflicts with type name, severity and the rows filled in. */
function schedConflicts(): array
{
    $types = schedConflictTypes();
    $rows = schedScheduleRows();
    $out = [];
    foreach (schedConflictRows() as $c) {
        $row = $rows[$c['entry_id']] ?? null;
        $other = $c['other_entry_id'] ? ($rows[$c['other_entry_id']] ?? null) : null;
        $encoders = array_values(array_unique(array_filter([$row['encoder'] ?? null, $other['encoder'] ?? null])));
        $out[] = $c + [
            'type_name' => $types[$c['type']][0] ?? $c['type'],
            'severity' => $types[$c['type']][1] ?? 'hard',
            'row' => $row, 'other' => $other,
            'program' => $row ? explode('-', $row['section'])[0] : '',
            'encoders' => $encoders,
            'staff_reason' => $c['staff_reason'] ?? null,
            'resolution_note' => $c['resolution_note'] ?? null,
            'fixes' => $c['fixes'] ?? [],
        ];
    }
    return $out;
}

/** Open hard / open soft / accepted counts. */
function schedConflictCounts(): array
{
    $n = ['hard' => 0, 'soft' => 0, 'accepted' => 0];
    foreach (schedConflicts() as $c) {
        if ($c['status'] === 'accepted') {
            $n['accepted']++;
        } elseif ($c['status'] === 'open') {
            $n[$c['severity']]++;
        }
    }
    return $n;
}

/**
 * The group a conflict type belongs to on P15 (its four cards and Type filter):
 * teacher, room, section or capacity.
 */
const SCHED_CONFLICT_CATEGORIES = [
    'teacher' => ['Teacher', 'Teacher clashes'],
    'room' => ['Room', 'Room clashes'],
    'section' => ['Section', 'Section clashes'],
    'capacity' => ['Capacity', 'Over capacity'],
];

function schedConflictCategory(string $type): string
{
    return match ($type) {
        'room_overlap', 'room_unavailable', 'room_type_mismatch' => 'room',
        'section_overlap', 'long_section_gap', 'missing_meetings' => 'section',
        'room_capacity', 'room_nearly_full' => 'capacity',
        default => 'teacher',   // teacher_overlap, faculty_unavailable, load_limit, missing_qualification, outside_preferred_hours
    };
}

/**
 * Live-check result of one row, from the open conflicts it caused:
 * ['status' => ok|soft|hard, 'message' => …, 'reason' => staff reason or null].
 */
function schedRowCheck(int $rowId): array
{
    $worst = ['status' => 'ok', 'message' => 'No conflict', 'reason' => null];
    foreach (schedConflicts() as $c) {
        if ($c['entry_id'] !== $rowId || $c['status'] !== 'open') {
            continue;
        }
        if ($c['severity'] === 'hard' && $worst['status'] !== 'hard') {
            $worst = ['status' => 'hard', 'message' => $c['detail'], 'reason' => null];
        } elseif ($c['severity'] === 'soft' && $worst['status'] === 'ok') {
            $worst = ['status' => 'soft', 'message' => $c['detail'], 'reason' => $c['staff_reason']];
        }
    }
    return $worst;
}

/** One section with its subjects (curriculum) and the row of each subject (or null). */
function schedSection(string $code): ?array
{
    $sections = schedSectionRows();
    if (!isset($sections[$code])) {
        return null;
    }
    $s = $sections[$code];
    $subjects = schedSubjects();
    $codes = schedCurriculum()[$s['program']][$s['year_level']] ?? [];
    $rowsBySubject = [];
    foreach (schedScheduleRows() as $r) {
        if ($r['section'] === $code) {
            $rowsBySubject[$r['subject']] = $r;
        }
    }
    $items = [];
    foreach ($codes as $sc) {
        $row = $rowsBySubject[$sc] ?? null;
        $items[] = ['code' => $sc] + $subjects[$sc] + ['row' => $row, 'check' => $row ? schedRowCheck($row['id']) : null];
    }
    $stats = ['total' => count($items), 'filled' => 0, 'clean' => 0, 'soft' => 0, 'hard' => 0, 'units' => 0];
    foreach ($items as $it) {
        $stats['units'] += $it['units'];
        if (!$it['row']) {
            continue;
        }
        $stats['filled']++;
        $st = $it['check']['status'];
        if ($st === 'hard') {
            $stats['hard']++;
        } elseif ($st === 'soft' && $it['check']['reason'] === null) {
            $stats['soft']++;
        } else {
            $stats['clean']++;
        }
    }
    return ['code' => $code] + $s + ['program_name' => schedPrograms()[$s['program']] ?? $s['program'],
        'subjects' => $items, 'stats' => $stats];
}

/** All sample sections (for the officer list), in code order within program. */
function schedSections(): array
{
    $out = [];
    foreach (array_keys(schedSectionRows()) as $code) {
        $out[] = schedSection($code);
    }
    return $out;
}

/**
 * Students enrolled in a section (P11 list and header), or null when Enrollment has not sent
 * its class lists (database mode).
 */
function schedSectionEnrolled(string $code): ?int
{
    $rows = schedSectionStudentRows();
    return $rows === null ? null : count($rows[$code] ?? []);
}

/**
 * P11 "View Students": the class list of a section with each student's week checked.
 *   students   student_no, name, type, subjects (count), other_sections (codes), classes, clashes,
 *              unscheduled (count), check: conflict (two of the student's classes overlap),
 *              pending (a class has no time yet) or ok. Sorted by student number.
 *   classes    section, subject, subject_name, units, days, start, end, room, teacher
 *              (days [] and times '' while the class has no row yet).
 *   clashes    [[i, j], …] = positions in classes of each overlapping pair.
 *   counts     enrolled, regular, irregular, conflict, pending.
 *   room_capacity  seats of the smallest room the section's classes use (null without rows).
 * Null when Enrollment has not sent the class lists (database mode).
 */
function schedSectionRoster(string $code): ?array
{
    $all = schedSectionStudentRows();
    $section = schedSectionRows()[$code] ?? null;
    if ($all === null || $section === null) {
        return null;
    }
    $rowOf = [];
    foreach (schedScheduleRows() as $r) {
        $rowOf[$r['section'] . '|' . $r['subject']] = $r;
    }
    $subjects = schedSubjects();
    $overlap = static fn(array $a, array $b): bool => array_intersect($a['days'], $b['days']) !== []
        && schedMinutes($a['start']) < schedMinutes($b['end']) && schedMinutes($b['start']) < schedMinutes($a['end']);
    $students = [];
    $counts = ['enrolled' => 0, 'regular' => 0, 'irregular' => 0, 'conflict' => 0, 'pending' => 0];
    foreach ($all[$code] ?? [] as $st) {
        $classes = [];
        foreach ($st['takes'] as [$sec, $sub]) {
            $r = $rowOf[$sec . '|' . $sub] ?? null;
            $classes[] = ['section' => $sec, 'subject' => $sub, 'subject_name' => $subjects[$sub]['name'] ?? $sub,
                          'units' => $subjects[$sub]['units'] ?? 0,
                          'days' => $r['days'] ?? [], 'start' => $r['start'] ?? '', 'end' => $r['end'] ?? '',
                          'room' => $r['room'] ?? null, 'teacher' => $r['teacher'] ?? null];
        }
        $clashes = [];
        foreach ($classes as $i => $a) {
            foreach ($classes as $j => $b) {
                if ($j > $i && $a['days'] !== [] && $b['days'] !== [] && $overlap($a, $b)) {
                    $clashes[] = [$i, $j];
                }
            }
        }
        $unscheduled = count(array_filter($classes, static fn(array $c): bool => $c['days'] === []));
        $check = $clashes ? 'conflict' : ($unscheduled ? 'pending' : 'ok');
        $others = array_values(array_unique(array_filter(array_column($classes, 'section'), static fn(string $s): bool => $s !== $code)));
        $students[] = ['student_no' => $st['student_no'], 'name' => $st['name'], 'type' => $st['type'],
                       'subjects' => count($classes), 'other_sections' => $others, 'classes' => $classes,
                       'clashes' => $clashes, 'unscheduled' => $unscheduled, 'check' => $check];
        $counts['enrolled']++;
        $counts[$st['type']]++;
        if ($check !== 'ok') {
            $counts[$check]++;
        }
    }
    usort($students, static fn(array $a, array $b): int => strcmp($a['student_no'], $b['student_no']));
    $seats = [];
    $rooms = array_column(schedRoomRows(), 'capacity', 'code');
    foreach (schedScheduleRows() as $r) {
        if ($r['section'] === $code && isset($rooms[$r['room']])) {
            $seats[] = (int) $rooms[$r['room']];
        }
    }
    return ['students' => $students, 'counts' => $counts, 'room_capacity' => $seats ? min($seats) : null];
}

/** Status label shown to people. */
function schedSectionStatusLabel(string $status): string
{
    return ['not_started' => 'Not started', 'draft' => 'Draft', 'submitted' => 'Submitted',
            'returned' => 'Returned', 'approved' => 'Approved'][$status] ?? ucfirst($status);
}

/** The signed-in Staff member's sections (shape used by the Overview). */
function schedMySections(): array
{
    $me = schedCurrentStaffName();
    $out = [];
    foreach (schedSections() as $s) {
        if ($s['assigned_to'] !== $me) {
            continue;
        }
        $out[] = ['code' => $s['code'], 'year_level' => schedYearLabel($s['year_level']),
                  'rows_done' => $s['stats']['clean'], 'rows_total' => $s['stats']['total'],
                  'status' => schedSectionStatusLabel($s['status'])];
    }
    return $out;
}

function schedYearLabel(int $y): string
{
    return [1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year'][$y] ?? $y . 'th Year';
}

/** Sections returned to the signed-in Staff member, with the officer's comment. */
function schedReturnedToMe(): array
{
    $out = [];
    foreach (schedSectionRows() as $code => $s) {
        if ($s['status'] === 'returned' && $s['assigned_to'] === schedCurrentStaffName()) {
            $out[] = ['code' => $code, 'reviewer' => $s['reviewed_by'], 'returned_on' => substr((string) $s['reviewed_at'], 0, 10),
                      'comment' => $s['review_comment']];
        }
    }
    return $out;
}

/** Draft rows flagged because a room was closed (open room_unavailable conflicts). */
function schedSetupFlags(): array
{
    $flagged = 0;
    $rooms = [];
    foreach (schedConflicts() as $c) {
        if ($c['type'] === 'room_unavailable' && $c['status'] === 'open') {
            $flagged++;
            $rooms[$c['room']] = ($rooms[$c['room']] ?? 0) + 1;
        }
    }
    $parts = [];
    foreach (schedRoomClosureHistory() as $room => $total) {
        $parts[] = $room . ' closed · ' . ($total - ($rooms[$room] ?? 0)) . ' of ' . $total . ' fixed';
    }
    return ['flagged' => $flagged, 'detail' => $parts ? implode(' · ', $parts) : 'No closed rooms'];
}

/** Rows that still need a teacher: subjects of started sections with no row. */
function schedUnassignedRows(?string $department = null): array
{
    $teachers = schedTeachers();
    $out = [];
    foreach (schedSections() as $s) {
        foreach ($s['subjects'] as $sub) {
            if ($sub['row'] !== null) {
                continue;
            }
            if ($department !== null) {
                $taught = false;
                foreach ($teachers as $t) {
                    if ($t['department'] === $department && in_array($sub['code'], $t['subjects'], true)) {
                        $taught = true;
                        break;
                    }
                }
                if (!$taught) {
                    continue;
                }
            }
            $out[] = ['section' => $s['code'], 'subject' => $sub['code'], 'units' => $sub['units'], 'name' => $sub['name']];
        }
    }
    return $out;
}

// ---------------------------------------------------------------- time helpers

/** '7:30 AM' from 'H:i'. */
function schedTime(string $hm): string
{
    $ts = strtotime('2000-01-01 ' . $hm);
    return $ts === false ? $hm : date('g:i A', $ts);
}

/** '7:30 – 9:00 AM' or '11:00 AM – 1:00 PM'. */
function schedTimeRange(string $start, string $end): string
{
    $a = schedTime($start);
    $b = schedTime($end);
    if (substr($a, -2) === substr($b, -2)) {
        $a = substr($a, 0, -3);
    }
    return $a . ' – ' . $b;
}


function schedMinutes(string $hm): int
{
    [$h, $m] = array_map('intval', explode(':', $hm));
    return $h * 60 + $m;
}

function schedHm(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/** Rows of one teacher, room or section that meet on $day. */
function schedRowsOn(int $day, ?int $teacherId = null, ?string $room = null, ?string $section = null): array
{
    $out = [];
    foreach (schedScheduleRows() as $r) {
        if (!in_array($day, $r['days'], true)) {
            continue;
        }
        if (($teacherId !== null && $r['teacher_id'] !== $teacherId) || ($room !== null && $r['room'] !== $room)
            || ($section !== null && $r['section'] !== $section)) {
            continue;
        }
        $out[] = $r;
    }
    usort($out, static fn(array $a, array $b): int => strcmp($a['start'], $b['start']));
    return $out;
}

/**
 * The state of every room in a period of one weekday (P16 Room Availability Checker):
 * $day 1–6, $from–$to (HH:MM, $to later than $from). Rooms in schedRooms() order, each with:
 *   state      free | occupied | reserved | closed (maintenance or inactive)
 *   rows       its schedule rows overlapping the period (draft, submitted, approved and published
 *              rows alike, so a room shown free is free everywhere in the term)
 *   reserved   weekly special classes (submitted or approved) of the room overlapping the period
 *   dated      one-date special classes (submitted or approved, today or later) on this weekday
 *              that overlap the period: the room is free on the other weeks, so they are a note
 *   free_from, free_to  the free window around the period (free rooms)
 */
function schedRoomStatuses(int $day, string $from, string $to): array
{
    $a = schedMinutes($from);
    $b = schedMinutes($to);
    $overlaps = static fn(string $s, string $e): bool => schedMinutes($s) < $b && $a < schedMinutes($e);
    $specials = array_filter(schedSpecialClasses(), static fn(array $c): bool =>
        in_array($c['status'], ['submitted', 'approved'], true) && $c['room'] !== null && $c['start'] !== ''
        && in_array($day, $c['days'], true) && ($c['date'] === null || $c['date'] >= schedToday()));
    $out = [];
    foreach (schedRooms() as $room) {
        $winStart = schedMinutes(SCHED_CAMPUS_OPEN);
        $winEnd = schedMinutes(SCHED_CAMPUS_CLOSE);
        $rows = [];
        foreach (schedRowsOn($day, null, $room['code']) as $r) {
            if ($overlaps($r['start'], $r['end'])) {
                $rows[] = $r;
            } elseif (schedMinutes($r['end']) <= $a) {
                $winStart = max($winStart, schedMinutes($r['end']));
            } else {
                $winEnd = min($winEnd, schedMinutes($r['start']));
            }
        }
        $reserved = [];
        $dated = [];
        foreach ($specials as $c) {
            if ($c['room'] === $room['code'] && $overlaps($c['start'], $c['end'])) {
                if ($c['date'] === null) {
                    $reserved[] = $c;
                } else {
                    $dated[] = $c;
                }
            }
        }
        $state = match (true) {
            $room['status'] !== 'available' => 'closed',
            $rows !== [] => 'occupied',
            $reserved !== [] => 'reserved',
            default => 'free',
        };
        $out[] = $room + ['state' => $state, 'rows' => $rows, 'reserved' => $reserved, 'dated' => $dated,
                          'free_from' => schedHm($winStart), 'free_to' => schedHm($winEnd)];
    }
    return $out;
}

// ---------------------------------------------------------------- special classes, approval, publish

/** Special class requests with days and times filled in (from the date or the block). */
function schedSpecialClasses(): array
{
    $teachers = schedTeacherRows();
    $out = [];
    foreach (schedSpecialClassRows() as $id => $r) {
        $b = schedTimeBlockByLabel($r['block']);
        $r['start'] = $b['start_time'] ?? '';
        $r['end'] = $b['end_time'] ?? '';
        $r['days'] = $r['date'] !== null ? [(int) date('N', strtotime($r['date']))] : ($b['days'] ?? []);
        $r['id'] = $id;
        $r['kind_label'] = SCHED_SPECIAL_KINDS[$r['kind']] ?? $r['kind'];
        $r['teacher'] = $teachers[$r['teacher_id']]['name'] ?? '';
        $r['when'] = $r['date'] !== null
            ? date('D, j M', strtotime($r['date'])) . ' ' . schedTimeRange($r['start'], $r['end'])
            : schedDaysShort($r['days']) . ' ' . schedTimeRange($r['start'], $r['end']) . ' (weekly)';
        $out[$id] = $r;
    }
    return $out;
}

/** 'MWF', 'TTh', 'Sat' … short day pattern. */
function schedDaysShort(array $days): string
{
    sort($days);
    return match ($days) {
        [1, 3, 5] => 'MWF',
        [2, 4] => 'TTh',
        default => implode('/', array_map(static fn(int $d): string => SCHED_DAY_SHORT[$d] ?? '?', $days)),
    };
}

/** Section counts for the term, from the sections. */
function schedSectionCounts(): array
{
    $n = ['total' => 0, 'approved' => 0, 'submitted' => 0, 'returned' => 0, 'draft' => 0, 'not_started' => 0];
    foreach (schedSectionRows() as $s) {
        $n['total']++;
        $n[$s['status']]++;
    }
    return $n;
}

/** Per program: total, approved, submitted, draft_or_returned, not_started. */
function schedProgramProgress(): array
{
    $by = [];
    foreach (schedSectionRows() as $s) {
        $p = $s['program'];
        $by[$p] ??= ['program' => $p, 'total' => 0, 'approved' => 0, 'submitted' => 0, 'draft_or_returned' => 0, 'not_started' => 0];
        $by[$p]['total']++;
        $key = in_array($s['status'], ['draft', 'returned'], true) ? 'draft_or_returned' : $s['status'];
        $by[$p][$key]++;
    }
    return array_values($by);
}

/** Special class requests waiting for the Academic Officer. */
function schedSpecialClassesWaiting(): int
{
    return count(array_filter(schedSpecialClassRows(), static fn(array $r): bool => $r['status'] === 'submitted'));
}

/**
 * Items for the Approval Queue and Submitted Drafts: sections that left Draft
 * and special class requests. kind = section | special.
 */
function schedReviewItems(): array
{
    $items = [];
    foreach (schedSections() as $s) {
        if (!in_array($s['status'], ['submitted', 'returned', 'approved'], true)) {
            continue;
        }
        $hard = $s['stats']['hard'];
        $soft = 0;
        foreach ($s['subjects'] as $sub) {
            if ($sub['check'] && $sub['check']['status'] === 'soft') { $soft++; }
        }
        $items[] = ['key' => 'sec-' . $s['code'], 'kind' => 'section', 'code' => $s['code'], 'title' => $s['code'],
            'type' => 'Section · ' . $s['stats']['total'] . ' subjects', 'encoder' => $s['assigned_to'],
            'submitted_at' => $s['submitted_at'], 'status' => $s['status'], 'hard' => $hard, 'soft' => $soft,
            'reviewed_by' => $s['reviewed_by'], 'reviewed_at' => $s['reviewed_at'], 'review_comment' => $s['review_comment'],
            'section' => $s];
    }
    foreach (schedSpecialClasses() as $r) {
        if ($r['status'] === 'draft') {
            continue;   // a draft has not left Staff yet
        }
        $check = schedSpecialClassCheck($r, $r['id']);
        $items[] = ['key' => 'sc-' . $r['id'], 'kind' => 'special', 'code' => $r['group'], 'title' => $r['title'] . ' · ' . $r['group'],
            'type' => 'Special class', 'encoder' => $r['encoder'], 'submitted_at' => $r['submitted_at'], 'status' => $r['status'],
            'hard' => $check['hard'], 'soft' => $check['soft'], 'reviewed_by' => $r['reviewed_by'], 'reviewed_at' => $r['reviewed_at'],
            'review_comment' => $r['review_comment'], 'special' => $r, 'check' => $check];
    }
    return $items;
}

/**
 * What the publish checks read: the pages' data (sample or database by mode). Publishing reads
 * the same parts fresh from the database instead (schedPublishInputsDb()).
 */
function schedPublishInputs(): array
{
    return ['counts' => schedSectionCounts(), 'hard' => schedConflictCounts()['hard'], 'teachers' => schedTeachers(),
            'blocks' => schedTimeBlocks(), 'rooms' => schedRooms(), 'term' => schedCurrentTerm(), 'deadlines' => schedTermDeadlines()];
}

/**
 * The five publish checks. Each: label, detail, pass, fix (page slug) and fix label.
 * $in = what they read (schedPublishInputs() when not given).
 */
function schedPublishChecks(?array $in = null): array
{
    $in ??= schedPublishInputs();
    $counts = $in['counts'];
    $conf = ['hard' => $in['hard']];
    $teachers = $in['teachers'];
    $over = array_filter($teachers, static fn(array $t): bool => $t['load_units'] > $t['max_units']);
    $max = $teachers ? max(array_column($teachers, 'max_units')) : 24;
    $blocks = array_filter($in['blocks'], static fn(array $b): bool => (int) $b['is_active'] === 1);
    $rooms = array_filter($in['rooms'], static fn(array $r): bool => $r['status'] === 'available');
    $term = $in['term'];
    $deadlinesSet = $term && !in_array('', array_column($in['deadlines'], 'due_date'), true);
    return [
        ['label' => 'All sections approved', 'detail' => $counts['approved'] . ' of ' . $counts['total'] . ' approved',
         'pass' => $counts['total'] > 0 && $counts['approved'] === $counts['total'], 'fix' => 'approval-queue', 'fix_label' => 'Approval Queue'],
        ['label' => 'No hard conflicts', 'detail' => $conf['hard'] === 0 ? 'None open' : $conf['hard'] . ' open',
         'pass' => $conf['hard'] === 0, 'fix' => 'conflict-checker', 'fix_label' => 'Conflict Checker'],
        ['label' => 'Teachers within unit limit', 'detail' => $over ? count($over) . ' teacher' . (count($over) === 1 ? '' : 's') . ' over ' . $max . ' units' : 'All within ' . $max . ' units',
         'pass' => !$over, 'fix' => 'teacher-schedule-mapping', 'fix_label' => 'Teacher Schedule Mapping'],
        ['label' => 'Time blocks and rooms set up', 'detail' => count($blocks) . ' blocks · ' . count($rooms) . ' rooms',
         'pass' => $blocks && $rooms, 'fix' => 'time-block-customizer', 'fix_label' => 'Time Block Customizer'],
        ['label' => 'Term dates and deadlines set', 'detail' => $term ? 'Classes start ' . date('D, j M', strtotime($term['classes_start'])) : 'No open term',
         'pass' => $deadlinesSet, 'fix' => 'academic-term-setup', 'fix_label' => 'Academic Term Setup'],
    ];
}

/** Publish checks passing out of the total. */
function schedPublishReadiness(): array
{
    $checks = schedPublishChecks();
    return ['passing' => count(array_filter(array_column($checks, 'pass'))), 'total' => count($checks)];
}

// ---------------------------------------------------------------- faculty pages

/** True when the open term has a published version. */
function schedIsPublished(): bool
{
    $term = schedCurrentTerm();
    foreach (schedPublishedVersions() as $v) {
        if ($term && $v['term_id'] === $term['id']) {
            return true;
        }
    }
    return false;
}

/** Mondays of every teaching week of the open term ('Y-m-d'). */
function schedTermWeeks(): array
{
    $term = schedCurrentTerm();
    if (!$term) {
        return [];
    }
    $start = strtotime($term['classes_start']);
    $monday = strtotime('-' . ((int) date('N', $start) - 1) . ' days', $start);
    $end = strtotime($term['classes_end']);
    $weeks = [];
    for ($t = $monday; $t <= $end; $t = strtotime('+7 days', $t)) {
        $weeks[] = date('Y-m-d', $t);
    }
    return $weeks;
}

/**
 * Rows the teacher sees as their schedule: published rows after publication;
 * before it, the draft rows (tentative) when SCHED_FACULTY_SEES_TENTATIVE.
 */
function schedTeacherScheduleRows(int $teacherId): array
{
    $published = schedIsPublished();
    if (!$published && !SCHED_FACULTY_SEES_TENTATIVE) {
        return [];
    }
    return array_values(array_filter(schedScheduleRows(), static fn(array $r): bool => $r['teacher_id'] === $teacherId));
}

/** Every date from $from to $to ('Y-m-d'), both included. */
function schedDateRange(string $from, string $to): array
{
    $out = [];
    for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+1 day', $t)) {
        $out[] = date('Y-m-d', $t);
    }
    return $out;
}

/** 'Wed 26 Aug' or 'Thu 27 – Fri 28 Aug' (month shown once when it is the same). */
function schedDateSpan(string $from, string $to): string
{
    if ($from === $to) {
        return date('D j M', strtotime($from));
    }
    $sameMonth = substr($from, 0, 7) === substr($to, 0, 7);
    return date($sameMonth ? 'D j' : 'D j M', strtotime($from)) . ' – ' . date('D j M', strtotime($to));
}

/**
 * Absences of one teacher (or all) with the classes they affect on each date
 * and who covers each. status: pending until every class is covered.
 */
function schedAbsences(?int $teacherId = null): array
{
    return schedAbsencesFrom(schedAbsenceRows(), schedScheduleRows(), schedTeacherRows(), $teacherId);
}

/** schedAbsences() from given absence rows, schedule rows and teachers (a save passes the database's). */
function schedAbsencesFrom(array $absenceRows, array $scheduleRows, array $teachers, ?int $teacherId = null): array
{
    $examDays = schedExamBreakDates();
    $out = [];
    foreach ($absenceRows as $id => $a) {
        if ($teacherId !== null && $a['teacher_id'] !== $teacherId) {
            continue;
        }
        $classes = [];
        foreach (schedDateRange($a['date'], $a['date_to']) as $date) {
            if (isset($examDays[$date])) {
                continue;   // no regular classes on exam days
            }
            $day = (int) date('N', strtotime($date));
            foreach ($scheduleRows as $r) {
                if ($r['teacher_id'] !== $a['teacher_id'] || !in_array($day, $r['days'], true)
                    || (($a['entry_id'] ?? null) !== null && $r['id'] !== $a['entry_id'])) {
                    continue;
                }
                $key = $date . ':' . $r['id'];
                $sub = $a['substitutes'][$key] ?? null;
                $classes[] = $r + ['date' => $date, 'key' => $key, 'substitute_id' => $sub,
                                   'substitute' => $sub ? ($teachers[$sub]['name'] ?? '') : null];
            }
        }
        usort($classes, static fn(array $x, array $y): int => [$x['date'], $x['start']] <=> [$y['date'], $y['start']]);
        $coveredCount = count(array_filter($classes, static fn(array $c): bool => $c['substitute_id'] !== null));
        $out[$id] = $a + ['id' => $id, 'teacher' => $teachers[$a['teacher_id']]['name'] ?? '', 'classes' => $classes,
                          'covered_count' => $coveredCount, 'dates_label' => schedDateSpan($a['date'], $a['date_to']),
                          // Nothing to cover (only exam days or days without classes) counts as covered.
                          'status' => $coveredCount === count($classes) ? 'covered' : 'pending'];
    }
    return $out;
}

/**
 * Days with no regular classes: every day (Mon–Sat) of the term's exam periods, set in
 * Academic Term Setup (decided 10 Dec 2026: no classes on exam days). date => 'Prelim exams'.
 * My Schedule and Faculty Home show the classes of those days as "No class", the calendar
 * feed skips them, and a leave on those days needs no substitute.
 */
function schedExamBreakDates(): array
{
    $out = [];
    foreach (schedExamPeriods() as $p) {
        foreach (schedDateRange($p['from'], $p['to']) as $date) {
            if (date('N', strtotime($date)) !== '7') {
                $out[$date] = $p['name'] . ' exams';
            }
        }
    }
    return $out;
}

/** Absence requests still needing a substitute. */
function schedOpenAbsenceRequests(): int
{
    return count(array_filter(schedAbsences(), static fn(array $a): bool => $a['status'] === 'pending'));
}

/**
 * The teacher's meetings in the week starting $monday: one item per class per
 * day, with the date. kind = class | leave (an absence on that date) | no_class
 * (an exam day, schedExamBreakDates(): 'reason' = 'Prelim exams').
 */
function schedTeacherWeek(int $teacherId, string $monday): array
{
    $term = schedCurrentTerm();
    $examDays = schedExamBreakDates();
    $absenceByDate = [];
    foreach (schedAbsences($teacherId) as $a) {
        foreach (schedDateRange($a['date'], $a['date_to']) as $date) {
            $absenceByDate[$date] = $a;
        }
    }
    $items = [];
    foreach (schedTeacherScheduleRows($teacherId) as $r) {
        foreach ($r['days'] as $d) {
            $date = date('Y-m-d', strtotime($monday . ' +' . ($d - 1) . ' days'));
            if ($term && ($date < $term['classes_start'] || $date > $term['classes_end'])) {
                continue;
            }
            $item = $r + ['date' => $date, 'day' => $d, 'kind' => 'class', 'absence' => null, 'substitute' => null];
            $item['days'] = [$d];
            if (isset($examDays[$date])) {
                $item['kind'] = 'no_class';
                $item['reason'] = $examDays[$date];
            } elseif (isset($absenceByDate[$date]) && (($absenceByDate[$date]['entry_id'] ?? null) === null || $absenceByDate[$date]['entry_id'] === $r['id'])) {
                $a = $absenceByDate[$date];
                $item['kind'] = 'leave';
                $item['absence'] = $a;
                foreach ($a['classes'] as $c) {
                    if ($c['id'] === $r['id'] && $c['date'] === $date) {
                        $item['substitute'] = $c['substitute'];
                    }
                }
            }
            $items[] = $item;
        }
    }
    usort($items, static fn(array $x, array $y): int => [$x['date'], $x['start']] <=> [$y['date'], $y['start']]);
    return $items;
}

/**
 * P22 / P21: the teacher's proctor duties in the week of $monday (Mon–Sat), as week items
 * (kind 'proctor'; subject, subject_name, section, room, start, end, exam). Only exams the
 * Academic Officer published (P14 Publish Exams) are duties; a trial timetable is not.
 */
function schedProctorWeek(int $teacherId, string $monday): array
{
    $saturday = date('Y-m-d', strtotime($monday . ' +5 days'));
    $out = [];
    foreach (schedProctorDuties($teacherId) as $x) {
        if ($x['date'] < $monday || $x['date'] > $saturday) {
            continue;
        }
        $day = (int) date('N', strtotime($x['date']));
        $out[] = $x + ['day' => $day, 'days' => [$day], 'kind' => 'proctor', 'absence' => null, 'substitute' => null];
    }
    return $out;
}

// ---------------------------------------------------------------- special class check (P13)

/** Kinds of availability met by every 15 minutes of a meeting on $day ('none' = outside every submitted slot). */
function schedAvailabilityKinds(array $teacher, int $day, string $start, string $end): array
{
    $kinds = [];
    for ($m = schedMinutes($start); $m < schedMinutes($end); $m += 15) {
        $k = 'none';
        foreach ($teacher['availability'] as [$days, $from, $to, $kind]) {
            if (in_array($day, $days, true) && schedMinutes($from) <= $m && $m < schedMinutes($to)) {
                $k = $kind;
            }
        }
        $kinds[$k] = true;
    }
    return array_keys($kinds);
}

/**
 * What the special class check reads: the pages' data (sample or database by mode).
 * A save reads the same parts fresh from the database instead (schedSpecialCheckContextDb()).
 * leave = teacher id => [[first day, last day], …].
 */
function schedSpecialCheckContext(): array
{
    $leave = [];
    foreach (schedAbsenceRows() as $a) {
        $leave[$a['teacher_id']][] = [$a['date'], $a['date_to']];
    }
    return [
        'teachers' => schedTeachers(),
        'blocks' => array_column(schedTimeBlocks(), null, 'label'),
        'rooms' => array_column(schedRooms(), null, 'code'),
        'subjects' => schedSubjects(),
        'term' => schedCurrentTerm(),
        'rows' => schedScheduleRows(),
        'specials' => schedSpecialClasses(),
        'sections' => schedSectionRows(),
        'leave' => $leave,
        'duties' => schedFacultyDutyRows(),
    ];
}

/**
 * The live check of a special class request, the same rules as the form's
 * check in special-class.js. $req needs teacher_id, room, block, date (or
 * null = weekly), subject, students and group. Returns lines
 * [label, status ok|soft|hard|info, text] plus hard / soft counts.
 * $ctx = what it reads (schedSpecialCheckContext() when not given).
 */
function schedSpecialClassCheck(array $req, ?int $ownId = null, ?array $ctx = null): array
{
    $ctx ??= schedSpecialCheckContext();
    $lines = [];
    $teacher = $ctx['teachers'][$req['teacher_id']] ?? null;
    $block = $ctx['blocks'][(string) $req['block']] ?? null;
    $room = $ctx['rooms'][(string) $req['room']] ?? null;
    $subject = $ctx['subjects'][$req['subject']] ?? null;
    $term = $ctx['term'];
    if (!$teacher || !$block || !$room || !$subject) {
        return ['lines' => [['label' => 'Check', 'status' => 'info', 'text' => 'Choose a subject, teacher, time block and room to run the check.']],
                'hard' => 0, 'soft' => 0];
    }
    $date = $req['date'] ?? null;
    $days = $date !== null ? [(int) date('N', strtotime($date))] : $block['days'];
    $start = $block['start_time'];
    $end = $block['end_time'];
    $when = $date !== null
        ? date('D j M', strtotime($date)) . ' ' . schedTimeRange($start, $end)
        : schedDaysShort($days) . ' ' . schedTimeRange($start, $end) . ' every week';
    $hits = static fn(array $x): bool => (bool) array_intersect($x['days'], $days)
        && schedMinutes($x['start']) < schedMinutes($end) && schedMinutes($start) < schedMinutes($x['end']);

    // Other bookings at that time: weekly rows, then other special classes that are not drafts.
    $others = array_values(array_filter($ctx['rows'], $hits));
    foreach ($ctx['specials'] as $o) {
        if ($o['id'] === $ownId || $o['status'] === 'draft' || !$hits($o)) {
            continue;
        }
        if ($date !== null && $o['date'] !== null && $o['date'] !== $date) {
            continue;
        }
        $others[] = ['section' => $o['group'], 'subject' => $o['subject'], 'teacher_id' => $o['teacher_id'], 'room' => $o['room'],
                     'days' => $o['days'], 'start' => $o['start'], 'end' => $o['end'], 'special' => true];
    }

    if ($date !== null && !in_array((int) date('N', strtotime($date)), $block['days'], true)) {
        $lines[] = ['label' => 'Date', 'status' => 'hard', 'text' => date('D j M', strtotime($date)) . ' is not a day of block ' . $block['label'] . ' (' . schedDaysShort($block['days']) . ')'];
    } elseif ($date !== null && $term && ($date < $term['classes_start'] || $date > $term['classes_end'])) {
        $lines[] = ['label' => 'Date', 'status' => 'hard', 'text' => 'Outside the term\'s classes (' . date('j M', strtotime($term['classes_start'])) . ' – ' . date('j M', strtotime($term['classes_end'])) . ')'];
    }

    $tClash = null;
    foreach ($others as $o) { if ($o['teacher_id'] === $teacher['id']) { $tClash = $o; break; } }
    $lines[] = $tClash
        ? ['label' => 'Teacher', 'status' => 'hard', 'text' => $teacher['name'] . ' already teaches ' . $tClash['subject'] . ' · ' . $tClash['section']
            . ' on ' . schedDaysShort(array_values(array_intersect($tClash['days'], $days))) . ' ' . schedTimeRange($tClash['start'], $tClash['end']) . ' in ' . $tClash['room']]
        : ['label' => 'Teacher', 'status' => 'ok', 'text' => $teacher['name'] . ' is free ' . $when];

    if (!in_array($req['subject'], $teacher['subjects'], true)) {
        $lines[] = ['label' => 'Qualification', 'status' => 'hard', 'text' => $teacher['name'] . ' is not qualified for ' . $req['subject']];
    }

    $roomOpen = $room['status'] === 'available'
        || ($room['status'] === 'under_repair' && $date !== null && $room['unavailable_until'] !== null && $date > $room['unavailable_until']);
    $rClash = null;
    foreach ($others as $o) { if ($o['room'] === $room['code']) { $rClash = $o; break; } }
    if (!$roomOpen) {
        $lines[] = ['label' => 'Room', 'status' => 'hard', 'text' => $room['code'] . ' is ' . ($room['status'] === 'inactive' ? 'inactive' : 'under maintenance'
            . ($room['unavailable_until'] ? ' until ' . date('j M', strtotime($room['unavailable_until'])) : ''))];
    } elseif ($room['room_type'] !== $subject['room_type']) {
        $lines[] = ['label' => 'Room', 'status' => 'hard', 'text' => $req['subject'] . ' needs a ' . strtolower($subject['room_type']) . ' room; ' . $room['code'] . ' is ' . strtolower($room['room_type'])];
    } elseif ($room['capacity'] < (int) $req['students']) {
        $lines[] = ['label' => 'Room', 'status' => 'hard', 'text' => $room['code'] . ' has ' . $room['capacity'] . ' seats for ' . (int) $req['students'] . ' students'];
    } elseif ($rClash) {
        $lines[] = ['label' => 'Room', 'status' => 'hard', 'text' => $room['code'] . ' is used by ' . $rClash['section'] . ' (' . $rClash['subject'] . ') at that time'];
    } else {
        $lines[] = ['label' => 'Room', 'status' => 'ok', 'text' => $room['code'] . ' is free · ' . $room['capacity'] . ' seats'];
    }

    if (isset($ctx['sections'][$req['group']])) {
        $sClash = null;
        foreach ($others as $o) { if ($o['section'] === $req['group']) { $sClash = $o; break; } }
        $lines[] = $sClash
            ? ['label' => 'Section', 'status' => 'hard', 'text' => $req['group'] . ' already has ' . $sClash['subject'] . ' at that time']
            : ['label' => 'Section', 'status' => 'ok', 'text' => $req['group'] . ' has no other class at that time'];
    }

    if ($date === null) {
        $load = $teacher['load_units'] + $subject['units'];
        $lines[] = $load > $teacher['max_units']
            ? ['label' => 'Teacher load', 'status' => 'hard', 'text' => $teacher['load_units'] . ' → ' . $load . ' of ' . $teacher['max_units'] . ' units — over the limit']
            : ['label' => 'Teacher load', 'status' => 'ok', 'text' => $teacher['load_units'] . ' → ' . $load . ' of ' . $teacher['max_units'] . ' units'];
    } else {
        $lines[] = ['label' => 'Teacher load', 'status' => 'info', 'text' => 'One meeting · no change to the ' . $teacher['load_units'] . ' units'];
    }

    if ($date !== null) {
        foreach ($ctx['leave'][$teacher['id']] ?? [] as [$from, $to]) {
            if ($date >= $from && $date <= $to) {
                $lines[] = ['label' => 'Availability', 'status' => 'hard', 'text' => $teacher['name'] . ' is on leave that day'];
                break;
            }
        }
    }
    $duty = null;
    foreach ($ctx['duties'][$teacher['id']] ?? [] as [$dDays, $dFrom, $dTo, $dLabel]) {
        if (array_intersect($dDays, $days) && schedMinutes($dFrom) < schedMinutes($end) && schedMinutes($start) < schedMinutes($dTo)) {
            $duty = $dLabel;
        }
    }
    if ($duty !== null) {
        $lines[] = ['label' => 'Availability', 'status' => 'hard', 'text' => 'On the teacher\'s ' . $duty . ' duty (Faculty Management)'];
    } elseif (!$teacher['availability']) {
        $lines[] = ['label' => 'Availability', 'status' => 'info', 'text' => $teacher['name'] . ' has not submitted availability yet'];
    } else {
        $kinds = [];
        foreach ($days as $d) {
            $kinds = array_merge($kinds, schedAvailabilityKinds($teacher, $d, $start, $end));
        }
        if (in_array('none', $kinds, true) || in_array('unavailable', $kinds, true)) {
            $lines[] = ['label' => 'Availability', 'status' => 'hard', 'text' => 'Outside the teacher\'s submitted availability'];
        } elseif (in_array('prefer_not', $kinds, true)) {
            $lines[] = ['label' => 'Availability', 'status' => 'soft', 'text' => 'Teacher marked this time as \'prefer not\''];
        } else {
            $lines[] = ['label' => 'Availability', 'status' => 'ok', 'text' => 'Inside the teacher\'s submitted availability'];
        }
    }
    $hard = count(array_filter($lines, static fn(array $l): bool => $l['status'] === 'hard'));
    $soft = count(array_filter($lines, static fn(array $l): bool => $l['status'] === 'soft'));
    return ['lines' => $lines, 'hard' => $hard, 'soft' => $soft];
}

// ---------------------------------------------------------------- substitutes (P17)

/**
 * What the substitute rules read: teachers, weekly rows, Faculty Management duties,
 * absences (with the classes they affect) and special classes. A save passes the
 * database's (schedSubstituteContextDb() in conflict-check.php).
 */
function schedSubstituteContext(): array
{
    return ['teachers' => schedTeachers(), 'rows' => schedScheduleRows(), 'duties' => schedFacultyDutyRows(),
            'absences' => schedAbsences(), 'specials' => schedSpecialClasses()];
}

/**
 * Is the teacher free on $date from $start to $end? Looks at weekly rows,
 * Faculty Management duties, leave, other substitute duties and special
 * classes, then the submitted availability. $skipKey = a substitute duty to
 * ignore (the class being covered). Returns [free, why-not or '', prefer_not].
 * $ctx = what it reads (schedSubstituteContext() when not given).
 */
function schedTeacherFreeOn(int $teacherId, string $date, string $start, string $end, string $skipKey = '', ?array $ctx = null): array
{
    $ctx ??= schedSubstituteContext();
    $teacher = $ctx['teachers'][$teacherId] ?? null;
    if (!$teacher) {
        return [false, 'unknown teacher', false];
    }
    $day = (int) date('N', strtotime($date));
    $a = schedMinutes($start);
    $b = schedMinutes($end);
    $over = static fn(string $s, string $e): bool => schedMinutes($s) < $b && $a < schedMinutes($e);
    foreach ($ctx['rows'] as $r) {
        if ($r['teacher_id'] === $teacherId && in_array($day, $r['days'], true) && $over($r['start'], $r['end'])) {
            return [false, 'teaches ' . $r['subject'] . ' · ' . $r['section'] . ' then', false];
        }
    }
    foreach ($ctx['duties'][$teacherId] ?? [] as [$dDays, $dFrom, $dTo, $dLabel]) {
        if (in_array($day, $dDays, true) && $over($dFrom, $dTo)) {
            return [false, $dLabel . ' duty then', false];
        }
    }
    foreach ($ctx['absences'] as $abs) {
        if ($abs['teacher_id'] === $teacherId && $date >= $abs['date'] && $date <= $abs['date_to']) {
            return [false, 'on leave that day', false];
        }
        foreach ($abs['classes'] as $c) {
            if ($c['substitute_id'] === $teacherId && $c['key'] !== $skipKey && $c['date'] === $date && $over($c['start'], $c['end'])) {
                return [false, 'already covering ' . $c['subject'] . ' then', false];
            }
        }
    }
    foreach ($ctx['specials'] as $sc) {
        if ($sc['teacher_id'] === $teacherId && $sc['status'] !== 'draft' && in_array($day, $sc['days'], true)
            && ($sc['date'] === null || $sc['date'] === $date) && $over($sc['start'], $sc['end'])) {
            return [false, 'has the special class ' . $sc['title'] . ' then', false];
        }
    }
    if ($teacher['availability']) {
        $kinds = schedAvailabilityKinds($teacher, $day, $start, $end);
        if (in_array('none', $kinds, true) || in_array('unavailable', $kinds, true)) {
            return [false, 'not available then', false];
        }
        return [true, '', in_array('prefer_not', $kinds, true)];
    }
    return [true, '', false];
}

/**
 * Every active teacher who could cover one affected class (P17 Assign Substitute),
 * free at that time or not (why = the reason from schedTeacherFreeOn()), with the
 * load. Order: free first, then qualified for the subject, then under the unit
 * limit, then not marked 'prefer not', then the lightest load.
 */
function schedSubstituteCandidates(array $absence, array $class, ?array $ctx = null): array
{
    $ctx ??= schedSubstituteContext();
    $out = [];
    foreach ($ctx['teachers'] as $t) {
        if ($t['id'] === $absence['teacher_id'] || !($t['active'] ?? true)) {
            continue;
        }
        [$free, $why, $preferNot] = schedTeacherFreeOn($t['id'], $class['date'], $class['start'], $class['end'], $class['key'], $ctx);
        $qualified = in_array($class['subject'], $t['subjects'], true);
        $under = $t['load_units'] < $t['max_units'];
        $out[] = ['teacher_id' => $t['id'], 'name' => $t['name'], 'free' => $free, 'why' => $why, 'qualified' => $qualified, 'under_limit' => $under,
                  'prefer_not' => $preferNot, 'load' => $t['load_units'], 'max' => $t['max_units'], 'no_availability' => !$t['availability'],
                  'rank' => [$free ? 0 : 1, $qualified ? 0 : 1, $under ? 0 : 1, $preferNot ? 1 : 0, $t['load_units'], $t['id']]];
    }
    usort($out, static fn(array $x, array $y): int => $x['rank'] <=> $y['rank']);
    return $out;
}

/**
 * Ranked substitutes for one affected class: the free candidates
 * (schedSubstituteCandidates()), best first.
 */
function schedSubstituteSuggestions(array $absence, array $class, int $limit = 3, ?array $ctx = null): array
{
    $free = array_filter(schedSubstituteCandidates($absence, $class, $ctx), static fn(array $c): bool => $c['free']);
    return array_slice(array_values($free), 0, $limit);
}

/**
 * The classes to cover, one row per affected class (P17 Substitutes table), by date
 * and time: the class with its absence (absence_id, teacher_id, teacher, source,
 * category) and hours (length of the class).
 */
function schedSubstituteClassRows(?array $absences = null): array
{
    $out = [];
    foreach ($absences ?? schedAbsences() as $a) {
        foreach ($a['classes'] as $c) {
            $out[] = $c + ['absence_id' => $a['id'], 'absent_teacher_id' => $a['teacher_id'], 'absent_teacher' => $a['teacher'],
                           'source' => $a['source'], 'category' => $a['category'],
                           'hours' => (schedMinutes($c['end']) - schedMinutes($c['start'])) / 60];
        }
    }
    usort($out, static fn(array $x, array $y): int => [$x['date'], $x['start'], $x['absence_id']] <=> [$y['date'], $y['start'], $y['absence_id']]);
    return $out;
}

// ---------------------------------------------------------------- exam timetable (P14)

/** Rooms open on $date (under repair until an earlier date counts as open). */
function schedRoomOpenOn(array $room, string $date): bool
{
    return $room['status'] === 'available'
        || ($room['status'] === 'under_repair' && $room['unavailable_until'] !== null && $date > $room['unavailable_until']);
}

/**
 * The exam timetable for one period. In the back end this is the exam solver's
 * result (scheduling_exam_slots); here a first-fit placement stands in for it,
 * built from the schedule rows, so it always fits the sample.
 * Every section takes the exam of each written subject it has a row for; all
 * sections of a subject sit it at the same time. Result: exams (one per
 * subject) with one sitting per section [section, room, proctor], plus the
 * subjects that could not be placed.
 */
/**
 * The settings of an exam job, complete: a job's settings_json (or a form's) with the default of
 * each key it lacks. slots_per_day = the first N of SCHED_EXAM_SLOTS when there is no window;
 * max_per_day defaults to $maxPerDay (the period's limit), else no limit; program '' = every
 * program; year_levels [] = every year; days = the weekdays allowed (SCHED_EXAM_DAYS);
 * window = null, or the Daily Time Window: ['start' => 'HH:MM', 'end' => 'HH:MM', 'length' =>
 * minutes]: slots of that length, SCHED_EXAM_GAP minutes apart, from the start to the last end.
 */
function schedExamSettings(string $period, array $s, ?int $maxPerDay = null): array
{
    $hm = static fn($v): bool => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1;
    $w = $s['window'] ?? null;
    $window = is_array($w) && $hm($w['start'] ?? null) && $hm($w['end'] ?? null) && (int) ($w['length'] ?? 0) > 0
        ? ['start' => (string) $w['start'], 'end' => (string) $w['end'], 'length' => (int) $w['length']] : null;
    $ints = static function ($v, array $allowed): array {
        $out = array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : []), static fn(int $n): bool => in_array($n, $allowed, true))));
        sort($out);
        return $out;
    };
    $days = $ints($s['days'] ?? null, SCHED_EXAM_DAYS);
    return [
        'period' => $period,
        'slots_per_day' => (int) ($s['slots_per_day'] ?? count(SCHED_EXAM_SLOTS)),
        'rooms' => (string) ($s['rooms'] ?? 'lecture_lab'),
        'own_teacher_proctors' => (bool) ($s['own_teacher_proctors'] ?? true),
        'max_per_day' => (int) ($s['max_per_day'] ?? $maxPerDay ?? count(SCHED_EXAM_SLOTS)),
        'program' => (string) ($s['program'] ?? ''),
        'year_levels' => $ints($s['year_levels'] ?? null, range(1, 6)),
        'days' => $days ?: SCHED_EXAM_DAYS,
        'window' => $window,
    ];
}

/** The year levels P14 can scope to: 1st to 4th Year, and any higher level a section has. */
function schedExamYearLevels(): array
{
    $top = max([4, ...array_map(static fn(array $s): int => (int) $s['year_level'], schedSectionRows())]);
    return range(1, $top);
}

/** '2 h 30 min', '1 h', '45 min'. */
function schedExamLengthText(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return trim(($h ? $h . ' h ' : '') . ($m ? $m . ' min' : ''));
}

/** The exam slots of a day for these settings: from the time window, else the first N of SCHED_EXAM_SLOTS. */
function schedExamSlots(array $settings): array
{
    $w = $settings['window'] ?? null;
    if (!$w) {
        return array_slice(SCHED_EXAM_SLOTS, 0, max(1, min(count(SCHED_EXAM_SLOTS), (int) ($settings['slots_per_day'] ?? count(SCHED_EXAM_SLOTS)))));
    }
    $hm = static fn(int $m): string => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    $len = max(30, (int) $w['length']);
    $out = [];
    for ($m = schedMinutes($w['start']); $m + $len <= schedMinutes($w['end']); $m += $len + SCHED_EXAM_GAP) {
        $out[] = [$hm($m), $hm($m + $len)];
    }
    return $out;
}

function schedExamTimetable(array $settings): array
{
    static $cache = [];
    $cacheKey = json_encode($settings);
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }
    $period = schedExamPeriods()[$settings['period']] ?? null;
    if ($period === null) {
        return $cache[$cacheKey] = ['exams' => [], 'unplaced' => [], 'sittings' => 0, 'period' => null];
    }
    $subjects = schedSubjects();
    $sections = schedSectionRows();
    $teachers = schedTeachers();
    $slots = schedExamSlots($settings);
    $roomTypes = SCHED_EXAM_ROOM_SETS[$settings['rooms']][1] ?? SCHED_EXAM_ROOM_SETS['lecture_lab'][1];
    $rooms = array_values(array_filter(schedRooms(), static fn(array $r): bool => in_array($r['room_type'], $roomTypes, true)));
    usort($rooms, static fn(array $x, array $y): int => [$x['capacity'], $x['code']] <=> [$y['capacity'], $y['code']]);
    $allowedDays = ($settings['days'] ?? []) ?: SCHED_EXAM_DAYS;
    $dates = array_values(array_filter(schedDateRange($period['from'], $period['to']),
        static fn(string $d): bool => in_array((int) date('N', strtotime($d)), $allowedDays, true)));
    // Sections in scope: the program and the year levels chosen ('' / [] = all).
    $program = (string) ($settings['program'] ?? '');
    $years = $settings['year_levels'] ?? [];
    $inScope = static fn(string $sec): bool => isset($sections[$sec]) && ($program === '' || $sections[$sec]['program'] === $program)
        && (!$years || in_array((int) $sections[$sec]['year_level'], $years, true));

    // Subject => [section => row] for written subjects (no PE / NSTP).
    $bySubject = [];
    foreach (schedScheduleRows() as $r) {
        if (in_array($subjects[$r['subject']]['kind'] ?? '', ['PE', 'NSTP'], true) || !$inScope($r['section'])) {
            continue;
        }
        $bySubject[$r['subject']][$r['section']] = $r;
    }
    foreach ($bySubject as &$list) {
        ksort($list);
    }
    unset($list);
    uksort($bySubject, static fn(string $x, string $y): int => [-count($bySubject[$x]), $x] <=> [-count($bySubject[$y]), $y]);

    $absentOn = static function (int $tid, string $date): bool {
        foreach (schedAbsences($tid) as $a) {
            if ($date >= $a['date'] && $date <= $a['date_to']) { return true; }
        }
        return false;
    };
    $sectionBusy = [];   // section|date|slot
    $perDay = [];        // section|date => count
    $roomBusy = [];      // room|date|slot
    $proctorBusy = [];   // teacher|date|slot
    $duties = array_fill_keys(array_keys($teachers), 0);
    $exams = [];
    $unplaced = [];
    $sittingCount = 0;
    foreach ($bySubject as $code => $secRows) {
        $placed = false;
        foreach ($dates as $date) {
            foreach ($slots as $si => [$from, $to]) {
                $ok = true;
                foreach (array_keys($secRows) as $sec) {
                    if (isset($sectionBusy["$sec|$date|$si"]) || ($perDay["$sec|$date"] ?? 0) >= (int) $settings['max_per_day']) { $ok = false; break; }
                }
                if (!$ok) { continue; }
                $sittings = [];
                $usedRooms = [];
                $usedProctors = [];
                foreach ($secRows as $sec => $row) {
                    $size = (int) ($sections[$sec]['max_students'] ?? 0);
                    $free = static fn(array $room): bool => schedRoomOpenOn($room, $date) && $room['capacity'] >= $size
                        && !isset($roomBusy[$room['code'] . "|$date|$si"]) && !isset($usedRooms[$room['code']]);
                    $pick = null;
                    foreach ($rooms as $room) { if ($room['code'] === $row['room'] && $free($room)) { $pick = $room['code']; } }
                    if ($pick === null) {
                        foreach ($rooms as $room) { if ($free($room)) { $pick = $room['code']; break; } }
                    }
                    if ($pick === null) { $ok = false; break; }
                    $usedRooms[$pick] = true;
                    $canProctor = static fn(int $tid): bool => !isset($proctorBusy["$tid|$date|$si"]) && !isset($usedProctors[$tid]) && !$absentOn($tid, $date);
                    $proctor = null;
                    if (!empty($settings['own_teacher_proctors']) && $row['teacher_id'] !== null && $canProctor($row['teacher_id'])) {
                        $proctor = $row['teacher_id'];
                    } else {
                        $pool = array_keys($teachers);
                        usort($pool, static fn(int $x, int $y): int => [$duties[$x], $x] <=> [$duties[$y], $y]);
                        foreach ($pool as $tid) { if ($canProctor($tid)) { $proctor = $tid; break; } }
                    }
                    if ($proctor === null) { $ok = false; break; }
                    $usedProctors[$proctor] = true;
                    $sittings[] = ['section' => $sec, 'room' => $pick, 'proctor_id' => $proctor, 'proctor' => $teachers[$proctor]['name'],
                                   'teacher_id' => $row['teacher_id'], 'students' => $size];
                }
                if (!$ok) { continue; }
                foreach ($sittings as $st) {
                    $sectionBusy[$st['section'] . "|$date|$si"] = true;
                    $perDay[$st['section'] . "|$date"] = ($perDay[$st['section'] . "|$date"] ?? 0) + 1;
                    $roomBusy[$st['room'] . "|$date|$si"] = true;
                    $proctorBusy[$st['proctor_id'] . "|$date|$si"] = true;
                    $duties[$st['proctor_id']]++;
                }
                $sittingCount += count($sittings);
                $exams[] = ['id' => count($exams) + 1, 'date' => $date, 'slot' => $si, 'start' => $from, 'end' => $to,
                            'subject' => $code, 'subject_name' => $subjects[$code]['name'] ?? $code, 'sittings' => $sittings];
                $placed = true;
                break 2;
            }
        }
        if (!$placed) {
            $unplaced[] = $code;
        }
    }
    usort($exams, static fn(array $x, array $y): int => [$x['date'], $x['slot'], $x['subject']] <=> [$y['date'], $y['slot'], $y['subject']]);
    return $cache[$cacheKey] = ['exams' => $exams, 'unplaced' => $unplaced, 'sittings' => $sittingCount, 'period' => $period, 'dates' => $dates, 'slots' => $slots];
}

/** What each kind of exam issue is called on P14 (Severity column, Run Validation). */
const SCHED_EXAM_ISSUE_NAMES = [
    'section' => 'Section conflict', 'room' => 'Room conflict', 'proctor' => 'Teacher conflict',
    'per_day' => 'Too many exams a day', 'capacity' => 'Room too small', 'closed' => 'Room closed', 'absent' => 'Proctor on leave',
];

/**
 * P14 validation of a timetable: every sitting checked again against the others and the
 * current data. Returns "examId|section" => [[kind, text], …] for the sittings with an
 * issue (kinds: SCHED_EXAM_ISSUE_NAMES). A timetable from schedExamTimetable() has none;
 * a slot moved by hand (Edit Slot) or a room / leave changed later can make one.
 */
function schedExamIssues(array $tt, int $maxPerDay): array
{
    $teachers = schedTeachers();
    $use = ['section' => [], 'room' => [], 'proctor' => []];
    $perDay = [];
    foreach ($tt['exams'] as $x) {
        foreach ($x['sittings'] as $st) {
            $use['section'][$st['section'] . '|' . $x['date'] . '|' . $x['start']][] = $x['subject'];
            $use['room'][$st['room'] . '|' . $x['date'] . '|' . $x['start']][] = $x['subject'] . ' ' . $st['section'];
            $use['proctor'][$st['proctor_id'] . '|' . $x['date'] . '|' . $x['start']][] = $x['subject'] . ' ' . $st['section'];
            $perDay[$st['section'] . '|' . $x['date']] = ($perDay[$st['section'] . '|' . $x['date']] ?? 0) + 1;
        }
    }
    $onLeave = static function (int $tid, string $date): bool {
        foreach (schedAbsences($tid) as $a) {
            if ($date >= $a['date'] && $date <= $a['date_to']) { return true; }
        }
        return false;
    };
    $out = [];
    foreach ($tt['exams'] as $x) {
        $when = date('D j M', strtotime($x['date'])) . ' ' . schedTime($x['start']);
        foreach ($x['sittings'] as $st) {
            $issues = [];
            if (count($use['section'][$st['section'] . '|' . $x['date'] . '|' . $x['start']]) > 1) {
                $issues[] = ['section', $st['section'] . ' has ' . implode(' and ', $use['section'][$st['section'] . '|' . $x['date'] . '|' . $x['start']]) . ' at ' . $when . '.'];
            }
            if (count($use['room'][$st['room'] . '|' . $x['date'] . '|' . $x['start']]) > 1) {
                $issues[] = ['room', $st['room'] . ' is used twice at ' . $when . ': ' . implode(', ', $use['room'][$st['room'] . '|' . $x['date'] . '|' . $x['start']]) . '.'];
            }
            if (count($use['proctor'][$st['proctor_id'] . '|' . $x['date'] . '|' . $x['start']]) > 1) {
                $issues[] = ['proctor', $st['proctor'] . ' proctors two sittings at ' . $when . ': ' . implode(', ', $use['proctor'][$st['proctor_id'] . '|' . $x['date'] . '|' . $x['start']]) . '.'];
            }
            if ($perDay[$st['section'] . '|' . $x['date']] > $maxPerDay) {
                $issues[] = ['per_day', $st['section'] . ' has ' . $perDay[$st['section'] . '|' . $x['date']] . ' exams on ' . date('D j M', strtotime($x['date'])) . ' (max ' . $maxPerDay . ').'];
            }
            $room = schedRoomByCode($st['room']);
            if ($room !== null && (int) $room['capacity'] < (int) $st['students']) {
                $issues[] = ['capacity', $st['room'] . ' has ' . $room['capacity'] . ' seats for ' . $st['students'] . ' students.'];
            }
            if ($room === null || !schedRoomOpenOn($room, $x['date'])) {
                $issues[] = ['closed', $st['room'] . ' is closed on ' . date('D j M', strtotime($x['date'])) . '.'];
            }
            if (isset($teachers[$st['proctor_id']]) && $onLeave((int) $st['proctor_id'], $x['date'])) {
                $issues[] = ['absent', $st['proctor'] . ' is on leave on ' . date('D j M', strtotime($x['date'])) . '.'];
            }
            if ($issues) {
                $out[$x['id'] . '|' . $st['section']] = $issues;
            }
        }
    }
    return $out;
}

/** 'BSIT-41001, 41003, 41005' — the program prefix is written once per program. */
function schedCompactSections(array $codes): string
{
    $out = [];
    $last = '';
    foreach ($codes as $c) {
        [$prog, $num] = array_pad(explode('-', $c, 2), 2, '');
        $out[] = $prog === $last ? $num : $c;
        $last = $prog;
    }
    return implode(', ', $out);
}

// ---------------------------------------------------------------- schedule cloning (P10)

/** Preview of cloning a term: per program sections, rows, copied as is and rows needing review. */
function schedClonePreview(int $termId): ?array
{
    $src = schedCloneSource($termId);
    if ($src === null) {
        return null;
    }
    $programs = [];
    $tot = ['sections' => 0, 'rows' => 0, 'as_is' => 0, 'review' => 0];
    foreach ($src['programs'] as $p => [$sections, $rows]) {
        $review = count(array_filter($src['review'], static fn(array $r): bool => $r['program'] === $p));
        $programs[] = ['program' => $p, 'sections' => $sections, 'rows' => $rows, 'as_is' => $rows - $review, 'review' => $review];
        $tot['sections'] += $sections;
        $tot['rows'] += $rows;
        $tot['as_is'] += $rows - $review;
        $tot['review'] += $review;
    }
    return ['programs' => $programs, 'review' => $src['review'], 'totals' => $tot, 'special' => $src['special']];
}

// ---------------------------------------------------------------- Super Admin dashboard (P01)

/** One row per phase of the open term: phase, owner, percent, note, page (and query) it opens. */
function schedSchedulingProgress(): array
{
    $counts = schedSectionCounts();
    $total = max(1, $counts['total']);
    $teachers = count(schedTeacherRows());
    $submittedAvail = count(schedAvailabilitySubmissionRows());
    $left = $counts['submitted'] + $counts['returned'] + $counts['approved'];
    $waiting = count(array_filter(schedReviewItems(), static fn(array $i): bool => $i['status'] === 'submitted'));
    $due = static function (string $type): string {
        $d = schedDeadline($type);
        return $d ? date('j M', strtotime($d['due_date'])) : '';
    };
    $dueNote = static fn(string $type): string => $due($type) === '' ? ' · no due date' : ' · due ' . $due($type);
    $publishDue = schedDeadline('publishing');
    $setup = schedDeadline('setup_data');
    $checklist = schedSetupChecklist();
    $setupDone = count(array_filter(array_column($checklist, 'done')));
    $published = schedIsPublished();
    return [
        ['phase' => 'Setup data', 'owner' => 'Admin', 'pct' => (int) round($setupDone / max(1, count($checklist)) * 100),
         'note' => $setup && $setup['status'] === 'Done' ? 'Done · ' . $due('setup_data') : $setupDone . ' of ' . count($checklist) . ' tasks' . $dueNote('setup_data'),
         'page' => 'overview', 'query' => []],
        ['phase' => 'Faculty availability', 'owner' => 'Faculty', 'pct' => (int) round($submittedAvail / max(1, $teachers) * 100),
         'note' => $submittedAvail . ' of ' . $teachers . $dueNote('faculty_availability'), 'page' => 'overview', 'query' => []],
        ['phase' => 'Section drafts', 'owner' => 'Staff', 'pct' => (int) round($left / $total * 100),
         'note' => $left . ' of ' . $counts['total'] . ' submitted' . $dueNote('staff_drafts'), 'page' => 'approval-queue', 'query' => []],
        ['phase' => 'Review & approval', 'owner' => 'Academic Officer', 'pct' => (int) round($counts['approved'] / $total * 100),
         'note' => $counts['approved'] . ' of ' . $counts['total'] . ' approved · ' . $waiting . ' waiting', 'page' => 'overview', 'query' => []],
        ['phase' => 'Publish', 'owner' => 'Academic Officer', 'pct' => $published ? 100 : 0,
         'note' => $published ? 'Published' : ($publishDue ? 'Due ' . date('D, j M', strtotime($publishDue['due_date'])) : 'No due date'),
         'page' => 'publish-schedule', 'query' => []],
    ];
}

/** Sign-ins of the last 7 days (today so far included) against the 7 days before. */
function schedSignInSummary(): array
{
    $days = array_values(schedSignInsPerDay());
    $last = array_sum(array_slice($days, -7));
    $prior = array_sum(array_slice($days, -14, 7));
    return ['last7' => $last, 'prior7' => $prior, 'change_pct' => $prior > 0 ? (int) round(($last - $prior) / $prior * 100) : null];
}

/** Failed sign-ins in the 24 hours before now: total, accounts, and the account with the most. */
function schedFailedSignInSummary(): array
{
    $from = date('Y-m-d H:i', strtotime(schedNow()) - 86400);
    $rows = array_filter(schedFailedSignIns(), static fn(array $f): bool => $f['at'] >= $from);
    $by = [];
    foreach ($rows as $f) {
        $by[$f['account']] ??= ['attempts' => 0, 'locked' => false];
        $by[$f['account']]['attempts'] += $f['attempts'];
        $by[$f['account']]['locked'] = $by[$f['account']]['locked'] || $f['locked'];
    }
    uasort($by, static fn(array $a, array $b): int => $b['attempts'] <=> $a['attempts']);
    $top = $by ? reset($by) : null;
    return ['total' => array_sum(array_column($by, 'attempts')), 'accounts' => count($by),
            'top_attempts' => $top['attempts'] ?? 0, 'top_locked' => $top['locked'] ?? false];
}

/** True when a model scores better than its simple rule on the held-out term. */
function schedAiModelBeatsRule(array $m): bool
{
    return $m['metric'] === 'off_by' ? $m['score'] < $m['rule_score'] : $m['score'] > $m['rule_score'];
}

/** True when a model was trained on fewer rows than recommended (shown as "Low data"). */
function schedAiModelLowData(array $m): bool
{
    return $m['status'] !== 'none' && $m['rows'] < $m['rows_recommended'];
}

/** A model's short name and version, e.g. 'Demand v3'; just the name when it has no version yet. */
function schedAiModelLabel(array $m): string
{
    return $m['short'] . ($m['version'] > 0 ? ' v' . $m['version'] : '');
}

/** A model's score next to its rule, e.g. "0.5 vs 1.2 off", "81% vs 58%", "0.74 vs 0.50". */
function schedAiScoreText(array $m): string
{
    if ($m['status'] === 'none') {
        return '—';
    }
    return match ($m['metric']) {
        'off_by' => number_format($m['score'], 1) . ' vs ' . number_format($m['rule_score'], 1) . ' off',
        'top3' => $m['score'] . '% vs ' . $m['rule_score'] . '%',
        default => number_format($m['score'], 2) . ' vs ' . number_format($m['rule_score'], 2),
    };
}

/** What the score means, for screen readers and the CSV. */
function schedAiMetricLabel(string $metric): string
{
    return match ($metric) {
        'off_by' => 'sections off per program (lower is better)',
        'top3' => 'right person in the top 3',
        default => 'AUC (0.50 = guessing)',
    };
}

/** A score in a model's metric: 0.5 (sections off), 81% (top 3) or 0.74 (AUC). */
function schedAiValueText(string $metric, float|int|null $v): string
{
    if ($v === null) {
        return '—';
    }
    return match ($metric) {
        'off_by' => number_format((float) $v, 1),
        'top3' => (int) $v . '%',
        default => number_format((float) $v, 2),
    };
}

/** Column heading for a version's score. */
function schedAiScoreHeading(string $metric): string
{
    return match ($metric) {
        'off_by' => 'Off by',
        'top3' => 'Top-3 hits',
        default => 'AUC',
    };
}

/** Demand forecast test: average sections off per program for the model and the rule (1 decimal). */
function schedAiDemandTestSummary(array $test): array
{
    $n = max(1, count($test));
    $model = array_sum(array_map(static fn(array $r): int => abs($r['predicted'] - $r['actual']), $test)) / $n;
    $rule = array_sum(array_map(static fn(array $r): int => abs($r['rule'] - $r['actual']), $test)) / $n;
    return ['model' => round($model, 1), 'rule' => round($rule, 1)];
}

/** The finished training job of a model that still waits for Activate or Keep, or null. */
function schedAiPendingJob(string $model): ?array
{
    foreach (schedAiTrainingJobs() as $job) {
        if ($job['model'] === $model && $job['status'] === 'finished' && $job['decision'] === null) {
            return $job;
        }
    }
    return null;
}

/** The active version row of a model's details, or null. */
function schedAiActiveVersion(array $details): ?array
{
    foreach ($details['versions'] as $v) {
        if ($v['status'] === 'active') {
            return $v;
        }
    }
    return null;
}

/** Room group used on the dashboards: Computer labs, Lecture rooms or Other rooms. */
function schedRoomGroup(string $roomType): string
{
    return match ($roomType) {
        'Computer lab' => 'Computer labs',
        'Lecture' => 'Lecture rooms',
        default => 'Other rooms',
    };
}

/** Open hours of one room in a week: campus hours, Monday to Saturday. */
function schedRoomWeekHours(): float
{
    return (schedMinutes(SCHED_CAMPUS_CLOSE) - schedMinutes(SCHED_CAMPUS_OPEN)) / 60 * 6;
}

/** % of a [booked, open] pair, whole number. */
function schedUsePct(float $booked, float $open): int
{
    return $open > 0 ? (int) round($booked / $open * 100) : 0;
}

/**
 * Room use of the open term: rows (drafts to approved) in rooms open today, booked hours over
 * open hours. Rows in a closed room are left out (they are flagged and need another room).
 * Returns groups => [name => [rooms, booked, open, pct]] and all => [rooms, booked, open, pct].
 */
function schedRoomUseNow(): array
{
    $open = array_filter(schedRooms(), static fn(array $r): bool => $r['status'] === 'available');
    $groups = ['Computer labs' => [0, 0.0], 'Lecture rooms' => [0, 0.0], 'Other rooms' => [0, 0.0]];
    $groupOf = [];
    foreach ($open as $r) {
        $g = schedRoomGroup($r['room_type']);
        $groups[$g][0]++;
        $groupOf[$r['code']] = $g;
    }
    foreach (schedScheduleRows() as $row) {
        if (!isset($groupOf[$row['room']]) || $row['start'] === '') {
            continue;
        }
        $groups[$groupOf[$row['room']]][1] += (schedMinutes($row['end']) - schedMinutes($row['start'])) / 60 * count($row['days']);
    }
    $out = [];
    $all = [0, 0.0, 0.0];
    foreach ($groups as $g => [$rooms, $booked]) {
        $hours = $rooms * schedRoomWeekHours();
        $out[$g] = ['rooms' => $rooms, 'booked' => $booked, 'open' => $hours, 'pct' => schedUsePct($booked, $hours)];
        $all = [$all[0] + $rooms, $all[1] + $booked, $all[2] + $hours];
    }
    return ['groups' => $out, 'all' => ['rooms' => $all[0], 'booked' => $all[1], 'open' => $all[2], 'pct' => schedUsePct($all[1], $all[2])]];
}

/** Use of a closed term: groups => [name => pct], all => pct. */
function schedRoomUseOfTerm(int $termId): ?array
{
    $h = schedRoomUseHistory()[$termId] ?? null;
    if ($h === null) {
        return null;
    }
    $booked = array_sum(array_column($h['groups'], 0));
    $open = array_sum(array_column($h['groups'], 1));
    return ['groups' => array_map(static fn(array $p): int => schedUsePct($p[0], $p[1]), $h['groups']), 'all' => schedUsePct($booked, $open)];
}

/** The closed term with the same semester one academic year earlier, or null. */
function schedSameTermLastYear(array $term): ?array
{
    $year = (int) substr((string) $term['academic_year'], 0, 4) - 1;
    $want = $year . '-' . ($year + 1);
    foreach (schedTerms() as $t) {
        if ($t['academic_year'] === $want && $t['semester'] === $term['semester']) {
            return $t;
        }
    }
    return null;
}

/**
 * Rooms booked per day (1-6) and hour (campus hours): [day][hour] => room codes.
 * Rows in closed rooms are left out, as in schedRoomUseNow().
 */
function schedRoomHeatmap(): array
{
    $open = [];
    foreach (schedRooms() as $r) {
        if ($r['status'] === 'available') {
            $open[$r['code']] = true;
        }
    }
    $first = intdiv(schedMinutes(SCHED_CAMPUS_OPEN), 60);
    $last = intdiv(schedMinutes(SCHED_CAMPUS_CLOSE), 60) - 1;
    $cells = [];
    for ($d = 1; $d <= 6; $d++) {
        for ($h = $first; $h <= $last; $h++) {
            $cells[$d][$h] = [];
        }
    }
    foreach (schedScheduleRows() as $row) {
        if (!isset($open[$row['room']]) || $row['start'] === '') {
            continue;
        }
        $a = schedMinutes($row['start']);
        $b = schedMinutes($row['end']);
        foreach ($row['days'] as $d) {
            for ($h = $first; $h <= $last; $h++) {
                if ($a < ($h + 1) * 60 && $h * 60 < $b && isset($cells[$d][$h])) {
                    $cells[$d][$h][$row['room']] = true;
                }
            }
        }
    }
    foreach ($cells as $d => $hours) {
        foreach ($hours as $h => $rooms) {
            $codes = array_keys($rooms);
            sort($codes);
            $cells[$d][$h] = $codes;
        }
    }
    return ['open_rooms' => count($open), 'cells' => $cells];
}

/**
 * Next term's room needs: the forecast's sections against the same term last year,
 * applied to that term's booked hours, over the rooms open by the end of this term.
 * Returns total, low, high, last_year (sections), groups => [name => [rooms, pct]], all => pct.
 */
function schedRoomForecast(): ?array
{
    $f = schedSectionForecast();
    $last = schedRoomUseHistory()[$f['same_term_last_year']] ?? null;
    $term = schedCurrentTerm();
    if ($last === null || $term === null || $last['sections'] === 0 || !$f['programs']) {
        return null;
    }
    $total = array_sum(array_column($f['programs'], 0));
    $factor = $total / $last['sections'];
    $rooms = ['Computer labs' => 0, 'Lecture rooms' => 0, 'Other rooms' => 0];
    foreach (schedRooms() as $r) {
        if ($r['status'] !== 'inactive' && schedRoomOpenOn($r, $term['classes_end'])) {
            $rooms[schedRoomGroup($r['room_type'])]++;
        }
    }
    $groups = [];
    $b = 0.0;
    $o = 0.0;
    foreach ($rooms as $g => $n) {
        $booked = ($last['groups'][$g][0] ?? 0) * $factor;
        $open = $n * schedRoomWeekHours();
        $groups[$g] = ['rooms' => $n, 'pct' => schedUsePct($booked, $open)];
        $b += $booked;
        $o += $open;
    }
    return ['total' => $total, 'low' => array_sum(array_column($f['programs'], 1)), 'high' => array_sum(array_column($f['programs'], 2)),
            'last_year' => $last['sections'], 'groups' => $groups, 'all' => schedUsePct($b, $o)];
}

/**
 * Rule-based insights for the Admin overview: [key, icon, tone, text].
 * peak = busiest hour against Saturday afternoon; closed = rooms under repair and the rows
 * that still need another room; evening = no class late while the campus is open;
 * blocks = active time blocks with no class.
 */
function schedAdminOverviewInsights(): array
{
    $out = [];
    $map = schedRoomHeatmap();
    $openRooms = max(1, $map['open_rooms']);
    $max = 0;
    foreach ($map['cells'] as $hours) {
        foreach ($hours as $codes) {
            $max = max($max, count($codes));
        }
    }
    if ($max > 0) {
        $byHour = [];
        foreach ($map['cells'] as $d => $hours) {
            foreach ($hours as $h => $codes) {
                if (count($codes) === $max) {
                    $byHour[$h][] = $d;
                }
            }
        }
        uasort($byHour, static fn(array $a, array $b): int => count($b) <=> count($a));
        $h = array_key_first($byHour);
        $days = $byHour[$h];
        $dayText = count($days) >= 5 && $days === range($days[0], $days[0] + count($days) - 1)
            ? SCHED_DAY_SHORT[$days[0]] . ' to ' . SCHED_DAY_SHORT[end($days)]
            : implode(', ', array_map(static fn(int $d): string => SCHED_DAY_SHORT[$d], $days));
        $sat = array_filter($map['cells'][6] ?? [], static fn(int $hr): bool => $hr >= 13 && $hr < 17, ARRAY_FILTER_USE_KEY);
        $satPct = $sat ? (int) round(array_sum(array_map('count', $sat)) / count($sat) / $openRooms * 100) : 0;
        $out[] = ['key' => 'peak', 'icon' => 'ti-flame', 'tone' => 'warning',
            'text' => 'Busiest hour: ' . schedTimeRange(sprintf('%02d:00', $h), sprintf('%02d:00', $h + 1)) . ', ' . $dayText . ': '
                . $max . ' of ' . $openRooms . ' open rooms (' . (int) round($max / $openRooms * 100) . '%) are booked, while Saturday ' . schedTimeRange('13:00', '17:00') . ' averages ' . $satPct . '%.'];
    }
    $needRoom = [];
    foreach (schedConflicts() as $c) {
        if ($c['type'] === 'room_unavailable' && $c['status'] === 'open') {
            $needRoom[$c['room']] = ($needRoom[$c['room']] ?? 0) + 1;
        }
    }
    foreach (schedRooms() as $r) {
        if ($r['status'] === 'under_repair') {
            $n = $needRoom[$r['code']] ?? 0;
            $out[] = ['key' => 'closed', 'icon' => 'ti-tool', 'tone' => $n ? 'danger' : 'info',
                'text' => $r['code'] . ' is closed' . ($r['unavailable_until'] ? ' until ' . date('j M', strtotime($r['unavailable_until'])) : '')
                    . ($r['note'] !== '' ? ' (' . $r['note'] . ')' : '') . '; '
                    . ($n ? $n . ' row' . ($n === 1 ? '' : 's') . ' still need' . ($n === 1 ? 's' : '') . ' another room.' : 'no row uses it.')];
        }
    }
    $latest = 0;
    $used = [];
    foreach (schedScheduleRows() as $row) {
        if ($row['end'] !== '') {
            $latest = max($latest, schedMinutes($row['end']));
        }
        $used[$row['block']] = true;
    }
    $close = schedMinutes(SCHED_CAMPUS_CLOSE);
    if ($latest > 0 && $close - $latest >= 120) {
        $offEvening = array_filter(schedTimeBlocks(), static fn(array $b): bool => (int) $b['is_active'] === 0 && schedMinutes($b['start_time']) >= 17 * 60);
        $out[] = ['key' => 'evening', 'icon' => 'ti-moon', 'tone' => 'info',
            'text' => 'No class ends after ' . schedTime(schedHm($latest)) . ', though the campus is open until ' . schedTime(SCHED_CAMPUS_CLOSE) . '.'
                . ($offEvening ? ' ' . count($offEvening) . ' evening block' . (count($offEvening) === 1 ? ' is' : 's are') . ' switched off ('
                    . implode(', ', array_column($offEvening, 'label')) . ').' : '')];
    }
    $active = array_filter(schedTimeBlocks(), static fn(array $b): bool => (int) $b['is_active'] === 1);
    $unused = array_filter($active, static fn(array $b): bool => !isset($used[$b['label']]));
    if ($unused) {
        $out[] = ['key' => 'blocks', 'icon' => 'ti-clock-off', 'tone' => 'info',
            'text' => count($unused) . ' of ' . count($active) . ' time blocks have no class this term, e.g. ' . reset($unused)['label'] . '.'];
    }
    return $out;
}

/** High, Medium or Low for a return-risk %. */
function schedRiskLevel(int $pct): string
{
    return $pct >= SCHED_RISK_HIGH ? 'High' : ($pct >= SCHED_RISK_MEDIUM ? 'Medium' : 'Low');
}

/**
 * Why a section may be returned, from its own rows and conflicts (never who encoded it), in
 * the order of the model's drivers: open hard conflicts, soft warnings without a reason, rows
 * without a teacher, lab subjects in blocks shorter than their hours. Plain sentences.
 */
function schedSectionRiskReasons(string $code): array
{
    $out = [];
    $hard = [];
    $soft = [];
    foreach (schedConflicts() as $c) {
        if ($c['status'] !== 'open' || ($c['row']['section'] ?? '') !== $code) {
            continue;
        }
        if ($c['severity'] === 'hard') {
            $hard[] = $c['type_name'] . ' on ' . $c['row']['subject'];
        } elseif ($c['staff_reason'] === null || $c['staff_reason'] === '') {
            $soft[] = $c['row']['subject'] . ': ' . strtolower($c['type_name']);
        }
    }
    if ($hard) {
        $out[] = 'Open hard conflict' . (count($hard) > 1 ? 's' : '') . ': ' . implode('; ', $hard);
    }
    if ($soft) {
        $out[] = 'Soft warning without a reason (' . implode('; ', $soft) . ')';
    }
    $sec = null;
    foreach (schedSections() as $x) {
        if ($x['code'] === $code) {
            $sec = $x;
        }
    }
    if ($sec !== null && $sec['stats']['filled'] < $sec['stats']['total']) {
        $empty = $sec['stats']['total'] - $sec['stats']['filled'];
        $out[] = $empty . ' of ' . $sec['stats']['total'] . ' rows without a teacher';
    }
    $subjects = schedSubjects();
    foreach (schedScheduleRows() as $r) {
        if ($r['section'] !== $code || $r['start'] === '' || !str_contains($subjects[$r['subject']]['name'] ?? '', '(lab)')) {
            continue;
        }
        $len = (schedMinutes($r['end']) - schedMinutes($r['start'])) / 60;
        if ($len < ($subjects[$r['subject']]['hours'] ?? 0)) {
            $out[] = $r['subject'] . ' lab in ' . rtrim(rtrim(number_format($len, 1), '0'), '.') . '-hour blocks, the most common return reason';
        }
    }
    return $out;
}

/**
 * Pace of the signed-in Staff member: from the setup-data deadline (drafting starts) to the
 * Staff deadline. days = [Y-m-d => ['done' => sections submitted or approved that day (null
 * after today), 'needed' => straight pace to all sections by the deadline]].
 */
function schedMyPace(): ?array
{
    $start = schedDeadline('setup_data')['due_date'] ?? null;
    $end = schedDeadline('staff_drafts')['due_date'] ?? null;
    if ($start === null || $end === null || $end <= $start) {
        return null;
    }
    $mine = array_filter(schedSectionRows(), static fn(array $s): bool => $s['assigned_to'] === schedCurrentStaffName());
    $total = count($mine);
    $span = (strtotime($end) - strtotime($start)) / 86400;
    $days = [];
    for ($d = $start; $d <= $end; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $done = null;
        if ($d <= schedToday()) {
            $done = 0;
            foreach ($mine as $s) {
                $in = $s['submitted_at'] !== null && substr($s['submitted_at'], 0, 10) <= $d;
                $out = $s['status'] === 'returned' && $s['reviewed_at'] !== null && substr($s['reviewed_at'], 0, 10) <= $d;
                if ($in && !$out) {
                    $done++;
                }
            }
        }
        $days[$d] = ['done' => $done, 'needed' => round($total * ((strtotime($d) - strtotime($start)) / 86400) / $span, 1)];
    }
    $today = $days[schedToday()] ?? null;
    return ['start' => $start, 'end' => $end, 'total' => $total, 'days' => $days,
            'done' => $today['done'] ?? 0, 'needed_today' => $today['needed'] ?? 0.0,
            'days_left' => (int) round((strtotime($end) - strtotime(schedToday())) / 86400)];
}

/**
 * Rule-based insights for the Staff overview: [key, icon, tone, text].
 * todo = what still needs work; pace = done against the pace needed; returns = own return rate
 * against all Staff and last year; reason = the most common return reason.
 */
function schedStaffInsights(): array
{
    $me = schedCurrentStaffName();
    $rows = schedSectionRows();
    $mine = array_filter($rows, static fn(array $s): bool => $s['assigned_to'] === $me);
    $out = [];

    $working = array_keys(array_filter($mine, static fn(array $s): bool => in_array($s['status'], ['draft', 'returned'], true)));
    $empty = 0;
    $emptySections = [];
    foreach (schedSections() as $x) {
        if (in_array($x['code'], $working, true) && $x['stats']['filled'] < $x['stats']['total']) {
            $empty += $x['stats']['total'] - $x['stats']['filled'];
            $emptySections[] = $x['code'];
        }
    }
    $notStarted = array_keys(array_filter($mine, static fn(array $s): bool => $s['status'] === 'not_started'));
    $hard = 0;
    $softNoReason = 0;
    foreach (schedConflicts() as $c) {
        if ($c['status'] !== 'open' || !isset($mine[$c['row']['section'] ?? ''])) {
            continue;
        }
        if ($c['severity'] === 'hard') {
            $hard++;
        } elseif ($c['staff_reason'] === null || $c['staff_reason'] === '') {
            $softNoReason++;
        }
    }
    $parts = [];
    if ($empty) { $parts[] = $empty . ' empty row' . ($empty === 1 ? '' : 's') . ' in ' . count($emptySections) . ' section' . (count($emptySections) === 1 ? '' : 's'); }
    if ($notStarted) { $parts[] = count($notStarted) . ' section' . (count($notStarted) === 1 ? '' : 's') . ' not started (' . implode(', ', $notStarted) . ')'; }
    if ($hard) { $parts[] = $hard . ' open hard conflict' . ($hard === 1 ? '' : 's'); }
    if ($softNoReason) { $parts[] = $softNoReason . ' soft warning' . ($softNoReason === 1 ? '' : 's') . ' without a reason'; }
    if ($parts) {
        $last = array_pop($parts);
        $out[] = ['key' => 'todo', 'icon' => 'ti-list-check', 'tone' => 'warning',
                  'text' => 'Still to do: ' . ($parts ? implode(', ', $parts) . ' and ' : '') . $last . '.'];
    }

    $pace = schedMyPace();
    if ($pace !== null && $pace['days_left'] >= 0) {
        $left = $pace['total'] - $pace['done'];
        $needed = (int) round($pace['needed_today']);
        $on = $pace['done'] >= $needed;
        $perDay = $pace['days_left'] > 0 ? $left / $pace['days_left'] : (float) $left;
        $out[] = ['key' => 'pace', 'icon' => $on ? 'ti-trending-up' : 'ti-trending-down', 'tone' => $on ? 'success' : 'danger',
                  'text' => ($on ? 'On pace: ' : 'Behind pace: ') . $pace['done'] . ' done, about ' . $needed . ' needed by today; '
                      . $left . ' left in ' . $pace['days_left'] . ' day' . ($pace['days_left'] === 1 ? '' : 's')
                      . ($left > 0 ? ' (about ' . rtrim(rtrim(number_format($perDay, 1), '0'), '.') . ' a day)' : '') . '.'];
    }

    $reviewed = static fn(array $list): array => array_filter($list, static fn(array $s): bool => $s['reviewed_at'] !== null);
    $returned = static fn(array $list): array => array_filter($list, static fn(array $s): bool => $s['status'] === 'returned');
    $myRev = $reviewed($mine);
    $allRev = $reviewed($rows);
    $stats = schedReturnStats();
    if ($myRev) {
        $pct = static fn(int $a, int $b): string => $b ? (int) round($a / $b * 100) . '%' : '0%';
        $mineN = count($returned($myRev));
        $allN = count($returned($allRev));
        $out[] = ['key' => 'returns', 'icon' => 'ti-arrow-back-up', 'tone' => 'info',
                  'text' => $mineN . ' of your ' . count($myRev) . ' reviewed section' . (count($myRev) === 1 ? '' : 's') . ($mineN === 1 ? ' was' : ' were') . ' returned (' . $pct($mineN, count($myRev)) . ').'
                      . (count($allRev) > count($myRev) ? ' All Staff this term: ' . $allN . ' of ' . count($allRev) . ' (' . $pct($allN, count($allRev)) . ').' : ' No other Staff member has a review yet this term.')
                      . ($stats['reviewed'] ? ' ' . $stats['label'] . ': ' . $stats['returned'] . ' of ' . $stats['reviewed'] . ' (' . $pct($stats['returned'], $stats['reviewed']) . ').' : '')];
    }

    arsort($stats['reasons']);
    $top = array_key_first($stats['reasons']);
    if ($top !== null) {
        $same = array_keys(array_filter($mine, static fn(array $s): bool => $s['status'] === 'returned' && $s['return_reason'] === $top));
        $out[] = ['key' => 'reason', 'icon' => 'ti-alert-circle', 'tone' => 'info',
                  'text' => 'Most common return reason: ' . strtolower(SCHED_RETURN_REASONS[$top]) . ' (' . $stats['reasons'][$top] . ' of ' . $stats['returned'] . ' returns in ' . $stats['label'] . ').'
                      . ($same ? ' ' . implode(', ', $same) . (count($same) === 1 ? ' was' : ' were') . ' returned for the same reason.' : '')];
    }
    return $out;
}

/**
 * Pace of section drafts: sections sent for review in the last 7 days, how many are
 * left, and the day the last one arrives at that pace (null when the pace is zero).
 */
function schedDraftPace(): array
{
    $counts = schedSectionCounts();
    $from = date('Y-m-d', strtotime(schedToday() . ' -6 days'));
    $recent = count(array_filter(schedSectionRows(), static fn(array $s): bool => $s['submitted_at'] !== null && substr($s['submitted_at'], 0, 10) >= $from));
    $left = $counts['total'] - $counts['submitted'] - $counts['returned'] - $counts['approved'];
    $finish = $recent > 0 && $left > 0 ? date('Y-m-d', strtotime(schedToday() . ' +' . (int) ceil($left / ($recent / 7)) . ' days')) : null;
    $due = schedDeadline('staff_drafts')['due_date'] ?? null;
    return ['recent' => $recent, 'left' => $left, 'finish' => $finish, 'due' => $due,
            'days_late' => $finish && $due ? (int) round((strtotime($finish) - strtotime($due)) / 86400) : 0];
}

/**
 * Super Admin insights: short findings computed by fixed rules (not AI), each with
 * its number. key tells the page which page to link.
 */
function schedAdminInsights(): array
{
    $out = [];
    $pace = schedDraftPace();
    if ($pace['left'] === 0) {
        $out[] = ['key' => 'pace', 'icon' => 'ti-circle-check', 'tone' => 'success', 'text' => 'Every section draft has been sent for review.'];
    } elseif ($pace['finish'] === null) {
        $out[] = ['key' => 'pace', 'icon' => 'ti-alert-triangle', 'tone' => 'warning',
            'text' => 'No section was sent for review in the last 7 days; ' . $pace['left'] . ' are still in draft or not started.'];
    } else {
        $late = $pace['days_late'] > 0;
        $out[] = ['key' => 'pace', 'icon' => $late ? 'ti-alert-triangle' : 'ti-trending-up', 'tone' => $late ? 'warning' : 'success',
            'text' => 'At the pace of the last 7 days (' . $pace['recent'] . ' section' . ($pace['recent'] === 1 ? '' : 's') . '), the last '
                . $pace['left'] . ' drafts arrive about ' . date('D, j M', strtotime($pace['finish']))
                . ($late ? ', ' . $pace['days_late'] . ' day' . ($pace['days_late'] === 1 ? '' : 's') . ' after the ' : ', before the ')
                . date('j M', strtotime((string) $pace['due'])) . ' deadline.'];
    }

    $submitted = schedAvailabilitySubmissionRows();
    $owe = array_filter(schedTeacherRows(), static fn(int $id): bool => !isset($submitted[$id]), ARRAY_FILTER_USE_KEY);
    if ($owe) {
        $byDept = array_count_values(array_column($owe, 'department'));
        arsort($byDept);
        $due = schedDeadline('faculty_availability');
        $text = count($owe) . ' faculty still owe availability' . ($due ? ' (due ' . date('j M', strtotime($due['due_date'])) . ')' : '');
        if (count($byDept) > 1 && reset($byDept) > 1) {
            $text .= '; ' . reset($byDept) . ' are in the ' . key($byDept);
        }
        $out[] = ['key' => 'availability', 'icon' => 'ti-calendar-time', 'tone' => 'warning', 'text' => $text . '.'];
    }

    $failed = schedFailedSignInSummary();
    if ($failed['total'] > 0) {
        $text = $failed['accounts'] > 1 && $failed['top_attempts'] * 2 > $failed['total']
            ? $failed['top_attempts'] . ' of ' . $failed['total'] . ' failed sign-ins in the last 24 h came from one account' . ($failed['top_locked'] ? ', now locked.' : '.')
            : $failed['total'] . ' failed sign-in' . ($failed['total'] === 1 ? '' : 's') . ' in the last 24 h, from ' . $failed['accounts'] . ' account' . ($failed['accounts'] === 1 ? '' : 's') . '.';
        $out[] = ['key' => 'security', 'icon' => 'ti-shield-lock', 'tone' => 'danger', 'text' => $text];
    }
    return $out;
}

// ---------------------------------------------------------------- Academic Officer overview (P07)

/** Average days from submitted to approved or returned, over the items reviewed this term (null = none yet). */
function schedAverageReviewDays(): ?array
{
    $days = [];
    foreach (schedReviewItems() as $i) {
        if ($i['reviewed_at'] !== null && $i['submitted_at'] !== null) {
            $days[] = (strtotime($i['reviewed_at']) - strtotime($i['submitted_at'])) / 86400;
        }
    }
    return $days ? ['days' => round(array_sum($days) / count($days), 1), 'reviews' => count($days)] : null;
}

/**
 * Items sent for review (sections and special classes) against items reviewed (approved or
 * returned), running totals for the last 14 days: Y-m-d => [submitted, reviewed]. The gap on
 * the last day is the number waiting for the Academic Officer.
 */
function schedReviewFlow(int $days = 14): array
{
    $items = schedReviewItems();
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime(schedToday() . ' -' . $i . ' days'));
        $sub = 0;
        $rev = 0;
        foreach ($items as $it) {
            if ($it['submitted_at'] !== null && substr($it['submitted_at'], 0, 10) <= $d) { $sub++; }
            if ($it['reviewed_at'] !== null && substr($it['reviewed_at'], 0, 10) <= $d) { $rev++; }
        }
        $out[$d] = ['submitted' => $sub, 'reviewed' => $rev];
    }
    return $out;
}

/**
 * Teachers grouped by term units, against the full-time limit: label => [count, over].
 * The last group is everyone over the limit (it blocks publishing).
 */
function schedFacultyLoadGroups(): array
{
    $teachers = schedTeachers();
    $limit = $teachers ? max(array_column($teachers, 'max_units')) : 24;
    $groups = [
        'Under 12 units' => [0, 11], '12–17 units' => [12, 17], '18–21 units' => [18, 21],
        '22–' . $limit . ' units' => [22, $limit], 'Over ' . $limit . ' (over the limit)' => [$limit + 1, PHP_INT_MAX],
    ];
    $out = [];
    foreach ($groups as $label => [$lo, $hi]) {
        $in = array_filter($teachers, static fn(array $t): bool => $t['load_units'] >= $lo && $t['load_units'] <= $hi);
        $out[$label] = ['count' => count($in), 'over' => $hi > $limit, 'names' => array_column($in, 'name')];
    }
    return $out;
}

/** Open conflicts per type, hard types first, then largest first: type => [name, severity, count]. */
function schedOpenConflictsByType(): array
{
    $out = [];
    foreach (schedConflicts() as $c) {
        if ($c['status'] !== 'open') { continue; }
        $out[$c['type']] ??= ['name' => $c['type_name'], 'severity' => $c['severity'], 'count' => 0];
        $out[$c['type']]['count']++;
    }
    uasort($out, static fn(array $a, array $b): int => [$a['severity'] !== 'hard', -$a['count'], $a['name']] <=> [$b['severity'] !== 'hard', -$b['count'], $b['name']]);
    return $out;
}

/**
 * The main reason a waiting section may be returned, for the Academic Officer: the first of
 * schedSectionRiskReasons(), else a soft warning with the reason Staff gave, else "No warnings".
 */
function schedReviewMainReason(string $code): string
{
    $why = schedSectionRiskReasons($code);
    if ($why) {
        return $why[0];
    }
    foreach (schedConflicts() as $c) {
        if ($c['status'] === 'open' && $c['severity'] === 'soft' && ($c['row']['section'] ?? '') === $code) {
            return $c['row']['subject'] . ': ' . strtolower($c['type_name']) . ' (reason given)';
        }
    }
    return 'No warnings';
}

/**
 * Waiting items in the order to check them: items with a hard conflict first (a rule, not AI),
 * then sections by return risk (highest first), then special classes (not scored) oldest first.
 * Each: the review item + risk (null = not scored), level and main reason.
 */
function schedWaitingRanked(): array
{
    $scores = schedReturnRiskScores();
    $out = [];
    foreach (schedReviewItems() as $i) {
        if ($i['status'] !== 'submitted') { continue; }
        $risk = $i['kind'] === 'section' ? ($scores[$i['code']] ?? null) : null;
        if ($i['kind'] === 'section') {
            $reason = schedReviewMainReason($i['code']);
        } else {
            $reason = $i['hard'] ? $i['hard'] . ' hard conflict' . ($i['hard'] === 1 ? '' : 's')
                : ($i['soft'] ? $i['soft'] . ' soft warning' . ($i['soft'] === 1 ? '' : 's') : 'No warnings');
        }
        $out[] = $i + ['risk' => $risk, 'level' => $i['hard'] ? 'Fix first' : ($risk === null ? 'Not scored' : schedRiskLevel($risk)), 'reason' => $reason];
    }
    usort($out, static fn(array $a, array $b): int =>
        [$b['hard'] > 0, $a['risk'] === null, -($a['risk'] ?? 0), $a['submitted_at']] <=> [$a['hard'] > 0, $b['risk'] === null, -($b['risk'] ?? 0), $b['submitted_at']]);
    return $out;
}

/**
 * Teacher-match coverage of the empty rows: strong / fair / weak counts by the best teacher's
 * match %, and the rows with no candidate at all (subject => sections).
 */
function schedTeacherMatchCoverage(): array
{
    $best = schedTeacherMatchBest();
    $out = ['total' => 0, 'strong' => 0, 'fair' => 0, 'weak' => 0, 'none' => 0, 'none_rows' => []];
    foreach (schedUnassignedRows() as $u) {
        $out['total']++;
        $m = $best[$u['subject']] ?? null;
        if ($m === null) {
            $out['none']++;
            $out['none_rows'][$u['subject']][] = $u['section'];
        } else {
            $out[$m >= SCHED_MATCH_STRONG ? 'strong' : ($m >= SCHED_MATCH_FAIR ? 'fair' : 'weak')]++;
        }
    }
    return $out;
}

/**
 * Rule-based insights for the Academic Officer overview: [key, icon, tone, text].
 * pace = when the last drafts arrive; load = teachers over the limit; review = the oldest
 * waiting item and review speed; absences = absence requests still needing a substitute.
 */
function schedOfficerInsights(): array
{
    $out = [];
    $pace = schedDraftPace();
    $rows = schedSectionRows();
    $toCome = array_count_values(array_column(array_filter($rows, static fn(array $s): bool => in_array($s['status'], ['draft', 'not_started'], true)), 'program'));
    arsort($toCome);
    $most = $toCome ? ' ' . array_key_first($toCome) . ' has the most still to come (' . reset($toCome) . ').' : '';
    if ($pace['left'] === 0) {
        $out[] = ['key' => 'pace', 'icon' => 'ti-circle-check', 'tone' => 'success', 'text' => 'Every section draft has been sent for review.'];
    } elseif ($pace['finish'] === null) {
        $out[] = ['key' => 'pace', 'icon' => 'ti-alert-triangle', 'tone' => 'warning',
            'text' => 'No section was sent for review in the last 7 days; ' . $pace['left'] . ' are still in draft or not started.' . $most];
    } else {
        $late = $pace['days_late'] > 0;
        $out[] = ['key' => 'pace', 'icon' => $late ? 'ti-alert-triangle' : 'ti-trending-up', 'tone' => $late ? 'warning' : 'success',
            'text' => 'At the pace of the last 7 days (' . $pace['recent'] . ' section' . ($pace['recent'] === 1 ? '' : 's') . '), the last '
                . $pace['left'] . ' drafts arrive about ' . date('D, j M', strtotime($pace['finish']))
                . ($late ? ', ' . $pace['days_late'] . ' day' . ($pace['days_late'] === 1 ? '' : 's') . ' after the ' : ', before the ')
                . date('j M', strtotime((string) $pace['due'])) . ' deadline.' . $most];
    }

    $teachers = schedTeachers();
    $over = array_filter($teachers, static fn(array $t): bool => $t['load_units'] > $t['max_units']);
    if ($over) {
        $depts = array_unique(array_column($over, 'department'));
        $free = array_filter($teachers, static fn(array $t): bool => in_array($t['department'], $depts, true) && $t['load_units'] <= $t['max_units']);
        usort($free, static fn(array $a, array $b): int => $a['load_units'] <=> $b['load_units']);
        $lightest = $free[0] ?? null;
        $out[] = ['key' => 'load', 'icon' => 'ti-scale', 'tone' => 'danger',
            'text' => count($over) . ' teacher' . (count($over) === 1 ? ' is' : 's are') . ' over the unit limit ('
                . implode(', ', array_map(static fn(array $t): string => $t['name'] . ' ' . $t['load_units'] . ' of ' . $t['max_units'], $over))
                . '), which blocks publishing.'
                . ($lightest ? ' Lightest load in the same department: ' . $lightest['name'] . ', ' . $lightest['load_units'] . ' units.' : '')];
    }

    $waiting = array_filter(schedReviewItems(), static fn(array $i): bool => $i['status'] === 'submitted' && $i['submitted_at'] !== null);
    usort($waiting, static fn(array $a, array $b): int => strcmp($a['submitted_at'], $b['submitted_at']));
    $avg = schedAverageReviewDays();
    $stats = schedReturnStats();
    if ($waiting) {
        $old = $waiting[0];
        $days = (int) round((strtotime(schedNow()) - strtotime($old['submitted_at'])) / 86400);
        $out[] = ['key' => 'review', 'icon' => 'ti-hourglass', 'tone' => 'info',
            'text' => 'Oldest waiting item: ' . $old['title'] . ($old['kind'] === 'special' ? ' (special class)' : '') . ', '
                . ($days < 1 ? 'sent today' : $days . ' day' . ($days === 1 ? '' : 's') . ' since ' . date('D j M', strtotime($old['submitted_at'])))
                . '.' . ($avg ? ' Reviews this term took ' . $avg['days'] . ' days on average'
                    . ($stats['avg_review_days'] !== null ? ' (' . $stats['label'] . ': ' . $stats['avg_review_days'] . ')' : '') . '.' : '')];
    }

    $absences = schedOpenAbsenceRequests();
    if ($absences) {
        $out[] = ['key' => 'absences', 'icon' => 'ti-user-x', 'tone' => 'warning',
            'text' => $absences . ' absence request' . ($absences === 1 ? ' still has' : 's still have') . ' classes without a substitute.'];
    }
    return $out;
}

// ---------------------------------------------------------------- Faculty Home dashboard (P21)

/**
 * A teacher's weekly teaching time per day (Mon = 1 … Sat = 6) from their rows:
 * day => [hours, first start, last end, classes]. Days without a class have 0 hours.
 */
function schedTeacherDayHours(int $teacherId): array
{
    $out = [];
    for ($d = 1; $d <= 6; $d++) {
        $out[$d] = ['hours' => 0.0, 'first' => null, 'last' => null, 'classes' => 0];
    }
    foreach (schedTeacherScheduleRows($teacherId) as $r) {
        foreach ($r['days'] as $d) {
            if (!isset($out[$d])) { continue; }
            $out[$d]['hours'] += (schedMinutes($r['end']) - schedMinutes($r['start'])) / 60;
            $out[$d]['classes']++;
            $out[$d]['first'] = $out[$d]['first'] === null || $r['start'] < $out[$d]['first'] ? $r['start'] : $out[$d]['first'];
            $out[$d]['last'] = $out[$d]['last'] === null || $r['end'] > $out[$d]['last'] ? $r['end'] : $out[$d]['last'];
        }
    }
    return $out;
}

/** A teacher's units per subject this term, largest first: code => [name, units, sections]. */
function schedTeacherLoadBySubject(int $teacherId): array
{
    $out = [];
    foreach (schedTeacherScheduleRows($teacherId) as $r) {
        $out[$r['subject']] ??= ['name' => $r['subject_name'], 'units' => 0, 'sections' => 0];
        $out[$r['subject']]['units'] += $r['units'];
        $out[$r['subject']]['sections']++;
    }
    uasort($out, static fn(array $a, array $b): int => [$b['units'], $a['name']] <=> [$a['units'], $b['name']]);
    return $out;
}

/** Classes a teacher covers for absent colleagues this term (assigned substitute duties). */
function schedSubstituteDutyCount(int $teacherId): int
{
    $n = 0;
    foreach (schedAbsences() as $a) {
        foreach ($a['classes'] as $c) {
            if ($c['substitute_id'] === $teacherId) { $n++; }
        }
    }
    return $n;
}

/**
 * Rule-based insights about the teacher's own week, load and preferences: [key, icon, tone, text].
 * longest = the longest teaching day; prefer_not = classes in hours marked 'prefer not' and how
 * they stand; room = units left before the limit; leave = coming leave and its cover.
 */
function schedFacultyInsights(int $teacherId): array
{
    $teacher = schedTeacher($teacherId);
    if ($teacher === null) {
        return [];
    }
    $dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];
    $num = static fn(float $h): string => rtrim(rtrim(number_format($h, 1), '0'), '.');
    $out = [];

    $hours = schedTeacherDayHours($teacherId);
    $longest = null;
    foreach ($hours as $d => $h) {
        if ($h['hours'] > 0 && ($longest === null || $h['hours'] > $hours[$longest]['hours'])) { $longest = $d; }
    }
    if ($longest !== null) {
        $h = $hours[$longest];
        $gap = (schedMinutes($h['last']) - schedMinutes($h['first'])) / 60 - $h['hours'];
        $out[] = ['key' => 'longest', 'icon' => 'ti-calendar-stats', 'tone' => 'info',
            'text' => $dayNames[$longest] . ' is your longest day: ' . $num($h['hours']) . ' hour' . ($h['hours'] == 1 ? '' : 's') . ', '
                . schedTimeRange($h['first'], $h['last']) . ($gap > 0 ? ', with a ' . $num($gap) . '-hour break.' : ', with no break.')];
    }

    $classes = [];
    foreach (schedConflicts() as $c) {
        if ($c['type'] === 'outside_preferred_hours' && $c['status'] !== 'resolved' && ($c['row']['teacher_id'] ?? null) === $teacherId) {
            $classes[$c['row']['id']] = $c;
        }
    }
    if ($classes) {
        $meetings = 0;
        $days = [];
        $from = '23:59';
        $to = '00:00';
        $stand = ['accepted' => 0, 'reason' => 0, 'none' => 0];
        foreach ($classes as $c) {
            $meetings += count($c['row']['days']);
            $days = array_merge($days, $c['row']['days']);
            $from = min($from, $c['row']['start']);
            $to = max($to, $c['row']['end']);
            $stand[$c['status'] === 'accepted' ? 'accepted' : (($c['staff_reason'] ?? '') !== '' ? 'reason' : 'none')]++;
        }
        $days = array_values(array_unique($days));
        sort($days);
        $parts = [];
        if ($stand['accepted']) { $parts[] = 'the Academic Officer accepted ' . $stand['accepted'] . ' with a reason'; }
        if ($stand['reason']) { $parts[] = 'Staff gave a reason for ' . $stand['reason'] . ' (still under review)'; }
        if ($stand['none']) { $parts[] = $stand['none'] . ' still ' . ($stand['none'] === 1 ? 'has' : 'have') . ' no reason'; }
        $n = count($classes);
        $out[] = ['key' => 'prefer_not', 'icon' => 'ti-clock-exclamation', 'tone' => 'warning',
            'text' => $n . ' class' . ($n === 1 ? '' : 'es') . ' (' . $meetings . ' meeting' . ($meetings === 1 ? '' : 's') . ' a week) fall'
                . ($n === 1 ? 's' : '') . ' in hours you marked \'prefer not\' (' . implode(' and ', array_map(static fn(int $d): string => SCHED_DAY_SHORT[$d], $days))
                . ', ' . schedTimeRange($from, $to) . '): ' . implode('; ', $parts) . '.'];
    }

    $left = $teacher['max_units'] - $teacher['load_units'];
    $out[] = $left > 0
        ? ['key' => 'room', 'icon' => 'ti-scale', 'tone' => 'success', 'text' => 'You have ' . $left . ' unit' . ($left === 1 ? '' : 's') . ' of room before the ' . $teacher['max_units'] . '-unit limit.']
        : ['key' => 'room', 'icon' => 'ti-scale', 'tone' => $left < 0 ? 'danger' : 'info',
           'text' => $left < 0 ? 'You are ' . -$left . ' units over the ' . $teacher['max_units'] . '-unit limit; the Academic Officer moves a class before publishing.'
                               : 'You are at the ' . $teacher['max_units'] . '-unit limit, so no class can be added.'];

    foreach (schedAbsences($teacherId) as $a) {
        if ($a['date_to'] < schedToday()) { continue; }
        $total = count($a['classes']);
        $covered = (int) $a['covered_count'];
        $out[] = ['key' => 'leave', 'icon' => 'ti-plane-departure', 'tone' => $covered < $total ? 'warning' : 'success',
            'text' => 'Your leave on ' . $a['dates_label'] . ' (' . strtolower($a['category']) . '): ' . $total . ' class' . ($total === 1 ? '' : 'es') . ', '
                . ($covered === 0 ? 'no substitute yet.' : ($covered < $total ? $covered . ' covered so far.' : 'all covered.'))];
    }
    return $out;
}

// ---------------------------------------------------------------- calendar (P25)

/**
 * The teacher's schedule as an iCalendar file (RFC 5545): one weekly event per
 * class for the term (leave dates removed), plus dated substitute duties.
 * Empty when the schedule is not published (feeds carry published classes only).
 */
function schedTeacherIcs(int $teacherId, array $include = ['classes' => true, 'substitute' => true, 'proctor' => true, 'room_section' => true]): string
{
    $term = schedCurrentTerm();
    $esc = static fn(string $s): string => str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\\,', '\\n', '\\n'], $s);
    $fold = static function (string $line): string {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 1 && (ord($line[$cut]) & 0xC0) === 0x80) { $cut--; }   // do not split a UTF-8 character
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line;
    };
    $local = static fn(string $date, string $hm): string => str_replace('-', '', $date) . 'T' . str_replace(':', '', $hm) . '00';
    $stamp = gmdate('Ymd\THis\Z', strtotime(schedNow() . ' +08:00') ?: time());
    $byDay = [1 => 'MO', 2 => 'TU', 3 => 'WE', 4 => 'TH', 5 => 'FR', 6 => 'SA', 7 => 'SU'];
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Bestlink College of the Philippines//SMS 2 Class Schedule//EN',
              'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . $esc('BCP teaching schedule'), 'X-WR-TIMEZONE:Asia/Manila',
              'BEGIN:VTIMEZONE', 'TZID:Asia/Manila', 'BEGIN:STANDARD', 'DTSTART:19700101T000000', 'TZOFFSETFROM:+0800',
              'TZOFFSETTO:+0800', 'TZNAME:PST', 'END:STANDARD', 'END:VTIMEZONE'];
    if ($term && schedIsPublished()) {
        $leaveDates = [];
        foreach (schedAbsences($teacherId) as $a) {
            foreach ($a['classes'] as $c) { $leaveDates[$c['id']][] = $c['date']; }
        }
        if (!empty($include['classes'])) {
            foreach (schedTeacherScheduleRows($teacherId) as $r) {
                $first = null;
                for ($t = strtotime($term['classes_start']); $t <= strtotime($term['classes_end']); $t = strtotime('+1 day', $t)) {
                    if (in_array((int) date('N', $t), $r['days'], true)) { $first = date('Y-m-d', $t); break; }
                }
                if ($first === null) { continue; }
                $where = !empty($include['room_section']) ? $r['room'] : '';
                $lines[] = 'BEGIN:VEVENT';
                $lines[] = 'UID:sched-row-' . $r['id'] . '-term-' . $term['id'] . '@sms2.bcp.edu.ph';
                $lines[] = 'DTSTAMP:' . $stamp;
                $lines[] = 'DTSTART;TZID=Asia/Manila:' . $local($first, $r['start']);
                $lines[] = 'DTEND;TZID=Asia/Manila:' . $local($first, $r['end']);
                $lines[] = 'RRULE:FREQ=WEEKLY;BYDAY=' . implode(',', array_map(static fn(int $d): string => $byDay[$d], $r['days']))
                    . ';UNTIL=' . str_replace('-', '', $term['classes_end']) . 'T155959Z';
                $skip = $leaveDates[$r['id']] ?? [];
                foreach (array_keys(schedExamBreakDates()) as $d) {   // no classes on exam days
                    if ($d >= $term['classes_start'] && $d <= $term['classes_end'] && in_array((int) date('N', strtotime($d)), $r['days'], true)) {
                        $skip[] = $d;
                    }
                }
                $skip = array_values(array_unique($skip));
                sort($skip);
                foreach ($skip as $d) {
                    $lines[] = 'EXDATE;TZID=Asia/Manila:' . $local($d, $r['start']);
                }
                $lines[] = 'SUMMARY:' . $esc($r['subject'] . ' ' . $r['subject_name'] . (!empty($include['room_section']) ? ' · ' . $r['section'] : ''));
                if ($where !== '') { $lines[] = 'LOCATION:' . $esc($where); }
                $lines[] = 'END:VEVENT';
            }
        }
        if (!empty($include['proctor'])) {
            foreach (schedProctorDuties($teacherId) as $x) {
                $lines[] = 'BEGIN:VEVENT';
                $lines[] = 'UID:sched-exam-' . $x['exam_room_id'] . '@sms2.bcp.edu.ph';
                $lines[] = 'DTSTAMP:' . $stamp;
                $lines[] = 'DTSTART;TZID=Asia/Manila:' . $local($x['date'], $x['start']);
                $lines[] = 'DTEND;TZID=Asia/Manila:' . $local($x['date'], $x['end']);
                $lines[] = 'SUMMARY:' . $esc('Proctor: ' . $x['exam'] . ' exam ' . $x['subject'] . (!empty($include['room_section']) ? ' · ' . $x['section'] : ''));
                if (!empty($include['room_section'])) { $lines[] = 'LOCATION:' . $esc($x['room']); }
                $lines[] = 'END:VEVENT';
            }
        }
        if (!empty($include['substitute'])) {
            foreach (schedAbsences() as $a) {
                foreach ($a['classes'] as $c) {
                    if ($c['substitute_id'] !== $teacherId) { continue; }
                    $lines[] = 'BEGIN:VEVENT';
                    $lines[] = 'UID:sched-sub-' . $a['id'] . '-' . str_replace(':', '-', $c['key']) . '@sms2.bcp.edu.ph';
                    $lines[] = 'DTSTAMP:' . $stamp;
                    $lines[] = 'DTSTART;TZID=Asia/Manila:' . $local($c['date'], $c['start']);
                    $lines[] = 'DTEND;TZID=Asia/Manila:' . $local($c['date'], $c['end']);
                    $lines[] = 'SUMMARY:' . $esc('Substitute: ' . $c['subject'] . (!empty($include['room_section']) ? ' · ' . $c['section'] : '') . ' (for ' . $a['teacher'] . ')');
                    if (!empty($include['room_section'])) { $lines[] = 'LOCATION:' . $esc($c['room']); }
                    $lines[] = 'END:VEVENT';
                }
            }
        }
    }
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", array_map($fold, $lines)) . "\r\n";
}
