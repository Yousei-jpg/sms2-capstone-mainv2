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
 */
declare(strict_types=1);

/** The date the pages treat as today. Back end: return date('Y-m-d'). */
function schedToday(): string
{
    return '2026-07-20';
}

/** The signed-in Staff member's name, used to find "my sections". Back end: the user's name. */
function schedCurrentStaffName(): string
{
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

/**
 * Deadlines of the open term, in workflow order
 * (scheduling_term_deadlines; 'setup_data' needs a schema change).
 */
function schedTermDeadlines(): array
{
    return [
        ['deadline_type' => 'setup_data', 'phase' => 'Setup data', 'owner' => 'Admin', 'due_date' => '2026-07-08', 'status' => 'Done'],
        ['deadline_type' => 'faculty_availability', 'phase' => 'Faculty availability', 'owner' => 'Faculty', 'due_date' => '2026-07-22', 'status' => 'Open'],
        ['deadline_type' => 'staff_drafts', 'phase' => 'Section drafts submitted', 'owner' => 'Staff', 'due_date' => '2026-07-29', 'status' => 'Open'],
        ['deadline_type' => 'officer_review', 'phase' => 'Review & approval', 'owner' => 'Academic Officer', 'due_date' => '2026-08-05', 'status' => 'Open'],
        ['deadline_type' => 'publishing', 'phase' => 'Publish schedule', 'owner' => 'Academic Officer', 'due_date' => '2026-08-07', 'status' => 'Pending'],
    ];
}

function schedDeadline(string $type): ?array
{
    foreach (schedTermDeadlines() as $d) {
        if ($d['deadline_type'] === $type) {
            return $d;
        }
    }
    return null;
}

// ================================================================ SOURCE: time blocks

/** Block uses. 'pe_nstp' needs a schema change (block_type is lecture/laboratory). */
const SCHED_BLOCK_TYPES = ['lecture' => 'Lecture', 'laboratory' => 'Laboratory', 'pe_nstp' => 'PE / NSTP'];

/** Time blocks of the open term (scheduling_time_blocks + scheduling_time_block_days). */
function schedTimeBlockRows(): array
{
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
    return [
        ['id' => 1, 'code' => 'MAIN', 'name' => 'Main Bldg'],
        ['id' => 2, 'code' => 'ANNEX', 'name' => 'Annex'],
        ['id' => 3, 'code' => 'GYM', 'name' => 'Gymnasium'],
    ];
}

/** Rooms (scheduling_rooms). 'note' needs a schema change. */
function schedRoomRows(): array
{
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

function schedPrograms(): array
{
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
 * Subjects (scheduling_subjects). hours = meeting hours a week;
 * kind = GE / Major / PE; room_type = the room type the subject needs.
 */
function schedSubjects(): array
{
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
    ];
}

/** Subjects each program takes per year level this semester (Curriculum module). */
function schedCurriculum(): array
{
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
 */
function schedSectionRows(): array
{
    $sec = static fn(string $program, int $year, int $max, string $status, ?string $assigned, array $extra = []): array =>
        ['program' => $program, 'year_level' => $year, 'max_students' => $max, 'status' => $status, 'assigned_to' => $assigned] + $extra
        + ['submitted_at' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'review_comment' => null];
    $ana = 'Ana Cruz';
    return [
        'BSIT-41001' => $sec('BSIT', 1, 45, 'approved', $ana, ['submitted_at' => '2026-07-14 15:20', 'reviewed_by' => 'Dr. Elena Ramos', 'reviewed_at' => '2026-07-16 10:05']),
        'BSIT-41002' => $sec('BSIT', 1, 45, 'submitted', $ana, ['submitted_at' => '2026-07-18 16:10']),
        'BSIT-41003' => $sec('BSIT', 1, 45, 'submitted', $ana, ['submitted_at' => '2026-07-20 08:24']),
        'BSIT-41004' => $sec('BSIT', 1, 45, 'draft', $ana),
        'BSIT-41005' => $sec('BSIT', 1, 45, 'draft', $ana),
        'BSIT-41006' => $sec('BSIT', 1, 45, 'draft', $ana),
        'BSIT-41007' => $sec('BSIT', 1, 45, 'draft', $ana),
        'BSIT-41008' => $sec('BSIT', 1, 45, 'not_started', null),
        'BSIT-42001' => $sec('BSIT', 2, 40, 'draft', $ana),
        'BSIT-42002' => $sec('BSIT', 2, 40, 'draft', $ana),
        'BSIT-42003' => $sec('BSIT', 2, 40, 'returned', $ana, ['submitted_at' => '2026-07-15 11:40', 'reviewed_by' => 'Dr. Elena Ramos', 'reviewed_at' => '2026-07-17 14:30',
            'review_comment' => 'IT311 lab needs a 3-hour Saturday block, not two 1.5-hour blocks.']),
        'BSIT-42004' => $sec('BSIT', 2, 40, 'draft', $ana),
        'BSIT-42005' => $sec('BSIT', 2, 40, 'not_started', $ana),
        'BSIT-42006' => $sec('BSIT', 2, 40, 'draft', 'Paolo Lim'),
        'BSCS-41002' => $sec('BSCS', 1, 40, 'draft', 'Liza Navarro'),
        'BSCS-42002' => $sec('BSCS', 2, 40, 'draft', 'Liza Navarro'),
        'BSBA-41005' => $sec('BSBA', 1, 42, 'submitted', 'Joel Reyes', ['submitted_at' => '2026-07-19 10:05']),
        'BSHM-41003' => $sec('BSHM', 1, 35, 'draft', 'Nina Torres'),
        'BSCrim-42001' => $sec('BSCrim', 2, 40, 'draft', 'Carlo Santos'),
    ];
}

// ================================================================ SOURCE: faculty

/**
 * Teachers (scheduling_faculty + qualifications + availability).
 * load_units = units across the whole term (scheduling_v_faculty_load);
 * the sample rows below hold only part of most teachers' classes.
 * availability = submitted slots [days, start, end, kind]; kind is
 * preferred, available, prefer_not or unavailable ('prefer_not' needs a
 * schema change). Times outside every slot count as not available.
 * An empty list means the teacher has not submitted availability yet.
 */
function schedTeacherRows(): array
{
    $t = static fn(string $name, string $dept, int $load, array $subjects, array $availability, string $note): array =>
        ['name' => $name, 'department' => $dept, 'employment_type' => 'full_time', 'load_units' => $load,
         'subjects' => $subjects, 'availability' => $availability, 'availability_note' => $note];
    $ccs = 'College of Computer Studies';
    return [
        1 => $t('Prof. Mark Villanueva', $ccs, 18, ['IT301', 'IT305', 'IT231'], [
                [[1, 2, 3, 4, 5], '07:00', '12:00', 'preferred'], [[1, 5], '12:00', '17:00', 'available'],
                [[2, 4], '12:00', '17:00', 'prefer_not'], [[3], '12:00', '17:00', 'unavailable'], [[6], '08:00', '17:00', 'available']],
                'prefers weekday mornings'),
        2 => $t('Ms. Joy Aquino', $ccs, 21, ['IT302', 'IT221', 'IT222'], [
                [[1, 3, 5], '07:00', '12:00', 'preferred'], [[2, 4], '07:00', '12:00', 'available'], [[2, 4], '12:00', '17:00', 'prefer_not']],
                'prefers MWF mornings'),
        3 => $t('Engr. Ramon Dela Cruz', $ccs, 12, ['IT302', 'IT303', 'IT311'], [
                [[1, 3, 5], '07:00', '12:00', 'available'], [[6], '08:00', '17:00', 'available']],
                'available MWF mornings and Saturdays'),
        4 => $t('Ms. Kristine Bautista', $ccs, 24, ['GE301', 'GE302', 'GE303', 'GE305'], [
                [[1, 3, 5], '07:00', '12:00', 'preferred'], [[2, 4], '07:00', '12:00', 'available']],
                'prefers MWF mornings'),
        5 => $t('Mr. Paolo Garcia', $ccs, 18, ['GE301', 'GE302', 'GE305'], [
                [[2, 4], '07:00', '17:00', 'preferred'], [[1, 3, 5], '07:00', '12:00', 'available']],
                'prefers TTh'),
        6 => $t('Engr. Leo Ramirez', $ccs, 27, ['IT301', 'IT302', 'IT215', 'IT221', 'IT231'], [
                [[1, 3, 5], '07:00', '17:00', 'preferred'], [[2, 4], '07:00', '09:00', 'prefer_not'], [[2, 4], '09:00', '12:00', 'available']],
                'prefers MWF'),
        7 => $t('Ms. Rina Flores', $ccs, 26, ['IT302', 'IT222', 'IT305', 'IT311', 'CS101', 'CS102'], [
                [[1, 3, 5], '07:00', '12:00', 'available'], [[2, 4], '07:00', '16:00', 'available'],
                [[2, 4], '16:00', '18:00', 'prefer_not'], [[6], '08:00', '17:00', 'available']],
                'available most days'),
        8 => $t('Mr. Carlo Ramos', 'General Education', 20, ['PE301', 'PE302'], [
                [[1, 3, 5], '07:00', '12:00', 'available'], [[3], '13:00', '17:00', 'available'],
                [[5], '13:00', '17:00', 'preferred'], [[6], '08:00', '17:00', 'available']],
                'prefers Friday afternoons'),
        9 => $t('Ms. Ana Dizon', 'General Education', 16, ['PE301', 'PE302'], [], 'availability not submitted'),
        10 => $t('Dr. Liza Manalo', 'College of Business Administration', 21, ['BA101', 'BA103', 'GE303'], [], 'availability not submitted'),
        11 => $t('Mr. Jose Rivera', 'College of Business Administration', 18, ['BA102', 'BA104'], [], 'availability not submitted'),
        12 => $t('Ms. Grace Tan', 'College of Hospitality Management', 15, ['HM101'], [], 'availability not submitted'),
        13 => $t('Mr. Allan Bernardo', 'College of Criminology', 18, ['CR201'], [], 'availability not submitted'),
    ];
}

// ================================================================ SOURCE: schedule rows

/**
 * Draft schedule rows of the term (scheduling_schedule_entries + meetings).
 * One row = section + subject + teacher + room + time block.
 * A subject of a section with no row yet is "not scheduled".
 */
function schedScheduleRowsSource(): array
{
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
 */
function schedConflictRows(): array
{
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

/** Conflict types (scheduling_conflict_types). */
function schedConflictTypes(): array
{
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
        'outside_preferred_hours' => ['Outside preferred hours', 'soft'],
        'long_section_gap' => ['Long gap for section', 'soft'],
        'room_nearly_full' => ['Room nearly full', 'soft'],
    ];
}

/** When the last full conflict check ran. */
function schedLastConflictCheck(): string
{
    return '2026-07-20 08:29';
}

// ================================================================ SOURCE: Auto-Assign

/** The latest finished Auto-Assign job and its proposal (scheduling_solver_jobs). */
function schedAutoAssignProposal(): array
{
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
    ];
}

// ================================================================ SOURCE: special classes

/**
 * Special class requests (scheduling_special_classes + _meetings): make-up,
 * extra lab or petition classes outside the regular rows. Every request uses a
 * time block; with a date it meets once on that date, without one every week. status: submitted (DB 'pending'),
 * returned (needs a schema change), approved.
 */
function schedSpecialClassRows(): array
{
    $sc = static fn(array $r): array => $r + ['date' => null,
        'reviewed_by' => null, 'reviewed_at' => null, 'review_comment' => null];
    return [
        301 => $sc(['title' => 'HM205 lab', 'kind' => 'Extra lab', 'group' => 'BSHM-42001', 'subject' => 'HM205',
            'subject_name' => 'Kitchen Essentials (lab)', 'teacher_id' => 12, 'room' => 'MB-210',
            'block' => 'SAT-L1', 'date' => '2026-08-22',
            'encoder' => 'Nina Torres', 'submitted_at' => '2026-07-20 07:25', 'status' => 'submitted',
            'reason' => 'A second lab meeting is needed before the practical exam.']),
        302 => $sc(['title' => 'NSTP2 make-up', 'kind' => 'Make-up class', 'group' => 'BSIT-42003', 'subject' => 'NSTP2',
            'subject_name' => 'National Service Training Program 2', 'teacher_id' => 9, 'room' => 'COURT',
            'block' => 'WED-PE', 'date' => '2026-08-26',
            'encoder' => 'Ana Cruz', 'submitted_at' => '2026-07-15 09:40', 'status' => 'submitted',
            'reason' => 'Replaces the Saturday meeting lost to the campus event on 22 Aug.']),
        303 => $sc(['title' => 'CJ311 petition', 'kind' => 'Petition class', 'group' => '12 students', 'subject' => 'CJ311',
            'subject_name' => 'Criminal Investigation', 'teacher_id' => 13, 'room' => 'MB-210', 'block' => 'SAT-L2',
            'encoder' => 'Carlo Santos', 'submitted_at' => '2026-07-19 14:10', 'status' => 'submitted',
            'reason' => '12 irregular students need CJ311 to graduate this term.']),
    ];
}

/** Published versions of the schedule (scheduling_schedules, status published/archived), newest first. */
function schedPublishedVersions(): array
{
    return [
        ['term' => 'AY 2025-2026 · 2nd Sem', 'term_id' => 2, 'version' => 3, 'published_at' => '2026-01-12 16:20', 'published_by' => 'Dr. Elena Ramos'],
        ['term' => 'AY 2025-2026 · 2nd Sem', 'term_id' => 2, 'version' => 2, 'published_at' => '2025-12-18 10:05', 'published_by' => 'Dr. Elena Ramos'],
        ['term' => 'AY 2025-2026 · 1st Sem', 'term_id' => 1, 'version' => 1, 'published_at' => '2025-08-08 09:30', 'published_by' => 'Dr. Elena Ramos'],
    ];
}

/** People notified when the schedule is published (counts for the Confirm Publish modal). */
function schedPublishAudience(): array
{
    $encoders = array_unique(array_filter(array_column(schedSectionRows(), 'assigned_to')));
    return ['faculty' => count(schedTeacherRows()), 'staff' => count($encoders)];
}

// ================================================================ SOURCE: faculty self-service

/** Teacher record of the signed-in Faculty member. Back end: scheduling_faculty.user_id = current user. */
function schedCurrentTeacherId(): int
{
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

/**
 * Availability submissions (scheduling_availability_submissions): when the
 * teacher submitted, load preference, note and ranked preferred subjects.
 * The hours themselves are in schedTeacherRows()['availability'].
 */
function schedAvailabilitySubmissionRows(): array
{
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
 */
function schedFacultyDutyRows(): array
{
    return [
        1 => [[[5], '15:00', '17:00', 'Consultation']],
    ];
}

/**
 * Absences received from other modules (scheduling_absence_requests): approved
 * leave (leave.approved from Faculty Management) and missed classes
 * (attendance.no_show). substitutes = schedule row id => substitute teacher id.
 * status: pending (a class still needs cover) or covered.
 */
function schedAbsenceRows(): array
{
    return [
        401 => ['teacher_id' => 1, 'date' => '2026-08-26', 'half_day' => null, 'source' => 'leave',
                'category' => 'Official business', 'received_at' => '2026-07-20 09:02', 'substitutes' => []],
    ];
}

/** Notices sent to each teacher (notifications), newest first. */
function schedTeacherNoticeRows(): array
{
    return [
        1 => [
            ['icon' => 'ti-plane-departure', 'text' => 'Leave for Wed, 26 Aug approved in Faculty Management · 2 classes sent for cover', 'at' => '2026-07-20 09:02'],
            ['icon' => 'ti-circle-check', 'text' => 'Availability received', 'at' => '2026-07-17 16:20'],
            ['icon' => 'ti-calendar-event', 'text' => 'Submit your availability for AY 2026-2027 · 1st Semester by Wed, 22 Jul', 'at' => '2026-07-03 10:00'],
        ],
    ];
}

/** Admin setup checklist items. */
function schedSetupChecklist(): array
{
    return [
        ['task' => 'Time blocks', 'done' => true, 'page' => 'time-block-customizer', 'page_label' => 'Time Block Customizer', 'detail' => null],
        ['task' => 'Rooms', 'done' => true, 'page' => 'room-management', 'page_label' => 'Room Management', 'detail' => null],
        ['task' => 'Clone last term', 'done' => true, 'page' => 'schedule-cloning-tool', 'page_label' => 'Schedule Cloning Tool', 'detail' => 'AY 2025-2026 1st Sem cloned as drafts · 7 Jul'],
    ];
}

/** Rows that used a room when it was closed: [room => total]. Used for "1 of 3 fixed". */
function schedRoomClosureHistory(): array
{
    return ['CL-204' => 3];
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
        $out[$id] = ['id' => $id, 'max_units' => (int) $max] + $t;
    }
    return $out;
}

function schedTeacher(?int $id): ?array
{
    return $id === null ? null : (schedTeachers()[$id] ?? null);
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
 * Rooms free for the whole range on $day: type and seats must match and the
 * room must be available. Each result has the free window around the range.
 */
function schedFreeRooms(int $day, string $from, string $to, ?string $roomType, int $minSeats): array
{
    $a = schedMinutes($from);
    $b = schedMinutes($to);
    $out = [];
    foreach (schedRooms() as $room) {
        if ($room['status'] !== 'available' || $room['capacity'] < $minSeats
            || ($roomType !== null && $roomType !== '' && $room['room_type'] !== $roomType)) {
            continue;
        }
        $winStart = schedMinutes(SCHED_CAMPUS_OPEN);
        $winEnd = schedMinutes(SCHED_CAMPUS_CLOSE);
        $busy = false;
        foreach (schedRowsOn($day, null, $room['code']) as $r) {
            $s = schedMinutes($r['start']);
            $e = schedMinutes($r['end']);
            if ($s < $b && $a < $e) {
                $busy = true;
                break;
            }
            if ($e <= $a) {
                $winStart = max($winStart, $e);
            }
            if ($s >= $b) {
                $winEnd = min($winEnd, $s);
            }
        }
        if (!$busy) {
            $out[] = $room + ['free_from' => schedHm($winStart), 'free_to' => schedHm($winEnd)];
        }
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
        $items[] = ['key' => 'sc-' . $r['id'], 'kind' => 'special', 'code' => $r['group'], 'title' => $r['title'] . ' · ' . $r['group'],
            'type' => 'Special class', 'encoder' => $r['encoder'], 'submitted_at' => $r['submitted_at'], 'status' => $r['status'],
            'hard' => 0, 'soft' => 0, 'reviewed_by' => $r['reviewed_by'], 'reviewed_at' => $r['reviewed_at'],
            'review_comment' => $r['review_comment'], 'special' => $r];
    }
    return $items;
}

/**
 * The five publish checks. Each: label, detail, pass, fix (page slug) and fix label.
 */
function schedPublishChecks(): array
{
    $counts = schedSectionCounts();
    $conf = schedConflictCounts();
    $teachers = schedTeachers();
    $over = array_filter($teachers, static fn(array $t): bool => $t['load_units'] > $t['max_units']);
    $max = $teachers ? max(array_column($teachers, 'max_units')) : 24;
    $blocks = array_filter(schedTimeBlocks(), static fn(array $b): bool => (int) $b['is_active'] === 1);
    $rooms = array_filter(schedRooms(), static fn(array $r): bool => $r['status'] === 'available');
    $term = schedCurrentTerm();
    $deadlinesSet = $term && !in_array('', array_column(schedTermDeadlines(), 'due_date'), true);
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

/** Absences of one teacher (or all) with the classes they affect and who covers each. */
function schedAbsences(?int $teacherId = null): array
{
    $teachers = schedTeacherRows();
    $out = [];
    foreach (schedAbsenceRows() as $id => $a) {
        if ($teacherId !== null && $a['teacher_id'] !== $teacherId) {
            continue;
        }
        $day = (int) date('N', strtotime($a['date']));
        $classes = [];
        foreach (schedScheduleRows() as $r) {
            if ($r['teacher_id'] === $a['teacher_id'] && in_array($day, $r['days'], true)) {
                $sub = $a['substitutes'][$r['id']] ?? null;
                $classes[] = $r + ['substitute_id' => $sub, 'substitute' => $sub ? ($teachers[$sub]['name'] ?? '') : null];
            }
        }
        usort($classes, static fn(array $x, array $y): int => strcmp($x['start'], $y['start']));
        $covered = $classes && !array_filter($classes, static fn(array $c): bool => $c['substitute_id'] === null);
        $out[$id] = $a + ['id' => $id, 'teacher' => $teachers[$a['teacher_id']]['name'] ?? '', 'classes' => $classes,
                          'status' => $covered ? 'covered' : 'pending'];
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
 * day, with the date. kind = class | leave (an absence on that date).
 */
function schedTeacherWeek(int $teacherId, string $monday): array
{
    $term = schedCurrentTerm();
    $absenceByDate = [];
    foreach (schedAbsences($teacherId) as $a) {
        $absenceByDate[$a['date']] = $a;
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
            if (isset($absenceByDate[$date])) {
                $a = $absenceByDate[$date];
                $item['kind'] = 'leave';
                $item['absence'] = $a;
                foreach ($a['classes'] as $c) {
                    if ($c['id'] === $r['id']) {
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
