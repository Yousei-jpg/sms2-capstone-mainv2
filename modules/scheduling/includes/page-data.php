<?php
/**
 * SMS 2 - Class Schedule - page data.
 *
 * FRONT-END PHASE: every function returns sample values that match the
 * high-fidelity mockups (AY 2026-2027, 1st Semester, shown on 20 Jul 2026).
 *
 * BACK-END PHASE: replace the body of each function with a database query
 * (database/2026-12-03-scheduling-schema.sql) that returns the SAME array
 * shape. The pages do not change. Keys follow the table columns; extra keys
 * that need a schema change are listed in modules/scheduling/README.md.
 */
declare(strict_types=1);

/** The date the pages treat as today. Back end: return date('Y-m-d'). */
function schedToday(): string
{
    return '2026-07-20';
}

// ---------------------------------------------------------------- Terms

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

// ---------------------------------------------------------------- Time blocks

/** Block uses. 'pe_nstp' needs a schema change (block_type is lecture/laboratory). */
const SCHED_BLOCK_TYPES = ['lecture' => 'Lecture', 'laboratory' => 'Laboratory', 'pe_nstp' => 'PE / NSTP'];

/** Time blocks of the open term. days: 1 = Monday … 7 = Sunday. */
function schedTimeBlocks(): array
{
    return [
        ['id' => 1, 'label' => 'TTh-A', 'days' => [2, 4], 'start_time' => '07:30', 'end_time' => '09:00', 'block_type' => 'lecture', 'is_active' => 1, 'in_use' => true],
        ['id' => 2, 'label' => 'TTh-B', 'days' => [2, 4], 'start_time' => '09:00', 'end_time' => '10:30', 'block_type' => 'lecture', 'is_active' => 1, 'in_use' => true],
        ['id' => 3, 'label' => 'TTh-E', 'days' => [2, 4], 'start_time' => '13:00', 'end_time' => '14:30', 'block_type' => 'lecture', 'is_active' => 1, 'in_use' => true],
        ['id' => 4, 'label' => 'MWF-A', 'days' => [1, 3, 5], 'start_time' => '07:30', 'end_time' => '08:30', 'block_type' => 'lecture', 'is_active' => 1, 'in_use' => true],
        ['id' => 5, 'label' => 'MWF-C', 'days' => [1, 3, 5], 'start_time' => '09:30', 'end_time' => '10:30', 'block_type' => 'lecture', 'is_active' => 1, 'in_use' => true],
        ['id' => 6, 'label' => 'SAT-L1', 'days' => [6], 'start_time' => '08:00', 'end_time' => '11:00', 'block_type' => 'laboratory', 'is_active' => 1, 'in_use' => true],
        ['id' => 7, 'label' => 'SAT-L2', 'days' => [6], 'start_time' => '13:00', 'end_time' => '16:00', 'block_type' => 'laboratory', 'is_active' => 1, 'in_use' => true],
        ['id' => 8, 'label' => 'FRI-PE', 'days' => [5], 'start_time' => '13:00', 'end_time' => '15:00', 'block_type' => 'pe_nstp', 'is_active' => 1, 'in_use' => true],
        ['id' => 9, 'label' => 'TTh-N', 'days' => [2, 4], 'start_time' => '18:00', 'end_time' => '19:30', 'block_type' => 'lecture', 'is_active' => 0, 'in_use' => false],
    ];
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

// ---------------------------------------------------------------- Rooms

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

/**
 * Rooms. 'note' needs a schema change; 'draft_rows' are the draft schedule
 * rows that use the room (from scheduling_schedule_entries).
 */
function schedRooms(): array
{
    return [
        ['id' => 1, 'code' => 'MB-301', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 3, 'room_type_id' => 1, 'room_type' => 'Lecture', 'capacity' => 50, 'status' => 'available', 'unavailable_until' => null, 'note' => '', 'draft_rows' => []],
        ['id' => 2, 'code' => 'MB-305', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 3, 'room_type_id' => 1, 'room_type' => 'Lecture', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => '', 'draft_rows' => []],
        ['id' => 3, 'code' => 'CL-201', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => '', 'draft_rows' => []],
        ['id' => 4, 'code' => 'CL-202', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 45, 'status' => 'available', 'unavailable_until' => null, 'note' => '', 'draft_rows' => []],
        ['id' => 5, 'code' => 'CL-204', 'building_id' => 2, 'building' => 'Annex', 'floor' => 2, 'room_type_id' => 2, 'room_type' => 'Computer lab', 'capacity' => 40, 'status' => 'under_repair', 'unavailable_until' => '2026-07-31', 'note' => 'Aircon repair', 'draft_rows' => ['BSIT-41001', 'BSIT-42003', 'BSCS-41002']],
        ['id' => 6, 'code' => 'GYM-1', 'building_id' => 3, 'building' => 'Gymnasium', 'floor' => 1, 'room_type_id' => 5, 'room_type' => 'PE / Gym', 'capacity' => 120, 'status' => 'available', 'unavailable_until' => null, 'note' => '', 'draft_rows' => []],
        ['id' => 7, 'code' => 'AVR', 'building_id' => 1, 'building' => 'Main Bldg', 'floor' => 1, 'room_type_id' => 4, 'room_type' => 'Audio-visual', 'capacity' => 150, 'status' => 'available', 'unavailable_until' => null, 'note' => '', 'draft_rows' => []],
    ];
}

/** '3F' style floor label. */
function schedFloor(int $floor): string
{
    return $floor . 'F';
}

// ---------------------------------------------------------------- Overview

/** Section counts for the open term. */
function schedSectionCounts(): array
{
    return ['total' => 140, 'approved' => 38, 'submitted' => 22, 'returned' => 6, 'draft' => 49, 'not_started' => 25];
}

/** Per program: total, approved, submitted, draft_or_returned, not_started. */
function schedProgramProgress(): array
{
    return [
        ['program' => 'BSIT', 'total' => 26, 'approved' => 9, 'submitted' => 6, 'draft_or_returned' => 9, 'not_started' => 2],
        ['program' => 'BSCS', 'total' => 10, 'approved' => 4, 'submitted' => 2, 'draft_or_returned' => 3, 'not_started' => 1],
        ['program' => 'BSBA', 'total' => 28, 'approved' => 8, 'submitted' => 4, 'draft_or_returned' => 11, 'not_started' => 5],
        ['program' => 'BSHM', 'total' => 20, 'approved' => 5, 'submitted' => 3, 'draft_or_returned' => 9, 'not_started' => 3],
        ['program' => 'BSCrim', 'total' => 30, 'approved' => 6, 'submitted' => 4, 'draft_or_returned' => 12, 'not_started' => 8],
        ['program' => 'BSEd', 'total' => 26, 'approved' => 6, 'submitted' => 3, 'draft_or_returned' => 11, 'not_started' => 6],
    ];
}

/** Special class requests waiting for the Academic Officer. */
function schedSpecialClassesWaiting(): int
{
    return 3;
}

/** Open conflicts in the term's drafts. */
function schedConflictCounts(): array
{
    return ['hard' => 4, 'soft' => 9];
}

/** Publish checks passing out of the total. */
function schedPublishReadiness(): array
{
    return ['passing' => 2, 'total' => 5];
}

/** Absence requests still needing a substitute. */
function schedOpenAbsenceRequests(): int
{
    return 0;
}

/** Draft rows flagged because setup data changed (closed rooms, edited blocks). */
function schedSetupFlags(): array
{
    return ['flagged' => 2, 'detail' => 'CL-204 closed · 1 of 3 fixed'];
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

/** The sections assigned to the signed-in Staff member. rows_done / rows_total = clean rows. */
function schedMySections(): array
{
    return [
        ['code' => 'BSIT-41005', 'year_level' => '1st Year', 'rows_done' => 4, 'rows_total' => 6, 'status' => 'Draft'],
        ['code' => 'BSIT-41006', 'year_level' => '1st Year', 'rows_done' => 0, 'rows_total' => 6, 'status' => 'Draft'],
        ['code' => 'BSIT-42001', 'year_level' => '2nd Year', 'rows_done' => 2, 'rows_total' => 7, 'status' => 'Draft'],
        ['code' => 'BSIT-41003', 'year_level' => '1st Year', 'rows_done' => 6, 'rows_total' => 6, 'status' => 'Submitted'],
        ['code' => 'BSIT-41002', 'year_level' => '1st Year', 'rows_done' => 6, 'rows_total' => 6, 'status' => 'Submitted'],
        ['code' => 'BSIT-41004', 'year_level' => '1st Year', 'rows_done' => 6, 'rows_total' => 6, 'status' => 'Submitted'],
        ['code' => 'BSIT-42004', 'year_level' => '2nd Year', 'rows_done' => 7, 'rows_total' => 7, 'status' => 'Submitted'],
        ['code' => 'BSIT-42003', 'year_level' => '2nd Year', 'rows_done' => 7, 'rows_total' => 7, 'status' => 'Returned'],
        ['code' => 'BSIT-41001', 'year_level' => '1st Year', 'rows_done' => 6, 'rows_total' => 6, 'status' => 'Approved'],
        ['code' => 'BSIT-41007', 'year_level' => '1st Year', 'rows_done' => 6, 'rows_total' => 6, 'status' => 'Approved'],
        ['code' => 'BSIT-42002', 'year_level' => '2nd Year', 'rows_done' => 7, 'rows_total' => 7, 'status' => 'Approved'],
        ['code' => 'BSIT-42005', 'year_level' => '2nd Year', 'rows_done' => 0, 'rows_total' => 7, 'status' => 'Not started'],
    ];
}

/** Sections returned to the signed-in Staff member, with the officer's comment. */
function schedReturnedToMe(): array
{
    return [
        ['code' => 'BSIT-42003', 'reviewer' => 'Dr. Elena Ramos', 'returned_on' => '2026-07-17',
         'comment' => 'IT311 lab needs a 3-hour Saturday block, not two 1.5-hour blocks.'],
    ];
}
