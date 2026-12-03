-- =====================================================================
-- SMS 2 · Class Scheduling System · Database schema (3NF)
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Generated from the design document. 37 tables, 3 views.
-- Applied by database/migrate.php after 2026-12-03-drop-scheduling-v1.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- BEFORE RUNNING
--   * `users` is the existing SMS 2 core table. Its `id` must be INT UNSIGNED.
--     If it is a different type, change every *_by / user_id column to match.
--   * Day numbers: 1 = Monday … 7 = Sunday (same as WEEKDAY()+1).
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- [A] Term & Setup
CREATE TABLE `scheduling_academic_terms` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `academic_year` VARCHAR(9) NOT NULL COMMENT 'School year, e.g. 2026-2027',
  `semester` ENUM('1st','2nd','Summer') NOT NULL COMMENT 'Semester of the school year',
  `classes_start` DATE NOT NULL COMMENT 'First day of classes',
  `classes_end` DATE NOT NULL COMMENT 'Last day of classes',
  `max_units_full_time` DECIMAL(4,1) NOT NULL DEFAULT 24.0 COMMENT 'Unit limit for full-time faculty this term',
  `max_units_part_time` DECIMAL(4,1) NOT NULL DEFAULT 12.0 COMMENT 'Unit limit for part-time faculty this term',
  `allow_cloning` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = schedules may be cloned from the previous term',
  `require_approval` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Academic Officer approval is required before publishing',
  `status` ENUM('planning','active','closed') NOT NULL DEFAULT 'planning' COMMENT 'Term life cycle',
  `created_by` INT UNSIGNED NULL COMMENT 'Super Admin who opened the term',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the row was created',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'When the row was last changed',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_term_year_sem` (`academic_year`, `semester`),
  CONSTRAINT `ck_term_dates` CHECK (classes_end > classes_start),
  CONSTRAINT `ck_term_units` CHECK (max_units_full_time > 0 AND max_units_part_time > 0),
  CONSTRAINT `fk_s_academic_terms_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One school term. Every schedule, section, time block and exam period belongs to a term.';

-- [A] Term & Setup
CREATE TABLE `scheduling_term_deadlines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term the deadline belongs to',
  `deadline_type` ENUM('faculty_availability','staff_drafts','officer_review','publishing') NOT NULL COMMENT 'Which step the deadline is for',
  `due_date` DATE NOT NULL COMMENT 'Last day to finish the step',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_deadline` (`term_id`, `deadline_type`),
  CONSTRAINT `fk_s_term_deadlines_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Deadline per role for a term (replaces four deadline columns, so new deadline types need no schema change).';

-- [A] Term & Setup
CREATE TABLE `scheduling_buildings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `code` VARCHAR(20) NOT NULL COMMENT 'Short code, e.g. MAIN',
  `name` VARCHAR(100) NOT NULL COMMENT 'Building name',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_building_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Campus buildings (stored once instead of repeating the building name on every room).';

-- [A] Term & Setup
CREATE TABLE `scheduling_room_types` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `code` VARCHAR(30) NOT NULL COMMENT 'Short code, e.g. computer_lab',
  `name` VARCHAR(80) NOT NULL COMMENT 'Display name',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_room_type_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Kinds of rooms: lecture room, computer lab, science lab, AVR, gym.';

-- [A] Term & Setup
CREATE TABLE `scheduling_rooms` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `building_id` INT UNSIGNED NOT NULL COMMENT 'Building the room is in',
  `room_type_id` INT UNSIGNED NOT NULL COMMENT 'Kind of room',
  `code` VARCHAR(20) NOT NULL COMMENT 'Room code shown on schedules, e.g. Rm 301, Lab 2',
  `floor` TINYINT UNSIGNED NOT NULL COMMENT 'Floor number',
  `capacity` SMALLINT UNSIGNED NOT NULL COMMENT 'Number of seats',
  `status` ENUM('available','under_repair','inactive') NOT NULL DEFAULT 'available' COMMENT 'Whether the room can be booked',
  `unavailable_until` DATE NULL COMMENT 'Expected date the room is usable again',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'When the row was last changed',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_room_code` (`code`),
  CONSTRAINT `ck_room_capacity` CHECK (capacity > 0),
  CONSTRAINT `fk_s_rooms_building_id` FOREIGN KEY (`building_id`) REFERENCES `scheduling_buildings` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_rooms_room_type_id` FOREIGN KEY (`room_type_id`) REFERENCES `scheduling_room_types` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rooms that classes and exams can use.';

-- [A] Term & Setup
CREATE TABLE `scheduling_time_blocks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term the block belongs to',
  `label` VARCHAR(40) NOT NULL COMMENT 'Block code, e.g. TB-01',
  `block_type` ENUM('lecture','laboratory') NOT NULL DEFAULT 'lecture' COMMENT 'Kind of class the block is for',
  `start_time` TIME NOT NULL COMMENT 'Start time',
  `end_time` TIME NOT NULL COMMENT 'End time',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = hidden from new assignments',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_block_label` (`term_id`, `label`),
  CONSTRAINT `ck_block_time` CHECK (end_time > start_time),
  CONSTRAINT `fk_s_time_blocks_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Allowed class periods for a term, e.g. 7:30–9:00 lecture block.';

-- [A] Term & Setup
CREATE TABLE `scheduling_time_block_days` (
  `time_block_id` INT UNSIGNED NOT NULL COMMENT 'Time block',
  `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday … 7 = Sunday',
  PRIMARY KEY (`time_block_id`, `day_of_week`),
  CONSTRAINT `ck_block_day` CHECK (day_of_week BETWEEN 1 AND 7),
  CONSTRAINT `fk_s_time_block_days_time_block_id` FOREIGN KEY (`time_block_id`) REFERENCES `scheduling_time_blocks` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Days a time block runs on (one row per day — removes the ''Mon/Wed'' repeating group).';

-- [B] Academic Structure
CREATE TABLE `scheduling_departments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `code` VARCHAR(20) NOT NULL COMMENT 'Short code, e.g. CCS',
  `name` VARCHAR(120) NOT NULL COMMENT 'Department name',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = no longer used',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_department_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Colleges / departments, e.g. College of Computer Studies.';

-- [B] Academic Structure
CREATE TABLE `scheduling_programs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `department_id` INT UNSIGNED NOT NULL COMMENT 'Department offering the program',
  `code` VARCHAR(20) NOT NULL COMMENT 'Program code, e.g. BSIT',
  `name` VARCHAR(150) NOT NULL COMMENT 'Program name',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = no longer offered',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_program_code` (`code`),
  CONSTRAINT `fk_s_programs_department_id` FOREIGN KEY (`department_id`) REFERENCES `scheduling_departments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Degree programs, e.g. BSIT. Each program belongs to one department.';

-- [B] Academic Structure
CREATE TABLE `scheduling_subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `department_id` INT UNSIGNED NOT NULL COMMENT 'Department that owns the subject',
  `code` VARCHAR(30) NOT NULL COMMENT 'Subject code, e.g. IT 101',
  `title` VARCHAR(150) NOT NULL COMMENT 'Descriptive title',
  `lecture_units` DECIMAL(3,1) NOT NULL DEFAULT 3.0 COMMENT 'Lecture units',
  `lab_units` DECIMAL(3,1) NOT NULL DEFAULT 0.0 COMMENT 'Laboratory units',
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active' COMMENT 'Whether the subject can be offered',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subject_code` (`code`),
  CONSTRAINT `ck_subject_units` CHECK (lecture_units >= 0 AND lab_units >= 0 AND lecture_units + lab_units > 0),
  CONSTRAINT `fk_s_subjects_department_id` FOREIGN KEY (`department_id`) REFERENCES `scheduling_departments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Subjects from the curriculum. Total units are computed (lecture + lab), not stored.';

-- [B] Academic Structure
CREATE TABLE `scheduling_sections` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term of the section',
  `program_id` INT UNSIGNED NOT NULL COMMENT 'Program of the section (department is reached through the program)',
  `code` VARCHAR(30) NOT NULL COMMENT 'Section code, e.g. BSIT 1-A',
  `year_level` TINYINT UNSIGNED NOT NULL COMMENT 'Year level 1–6',
  `expected_students` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Headcount from Enrollment (used for room capacity checks)',
  `enrollment_section_key` VARCHAR(40) NULL COMMENT 'Key of the same section in the Enrollment module (section_code)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_section_term_code` (`term_id`, `code`),
  CONSTRAINT `ck_section_year` CHECK (year_level BETWEEN 1 AND 6),
  CONSTRAINT `fk_s_sections_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_sections_program_id` FOREIGN KEY (`program_id`) REFERENCES `scheduling_programs` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Class sections for a term, e.g. BSIT 1-A. Headcount is supplied by the Enrollment module.';

-- [B] Academic Structure
CREATE TABLE `scheduling_section_subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `section_id` INT UNSIGNED NOT NULL COMMENT 'Section',
  `subject_id` INT UNSIGNED NOT NULL COMMENT 'Subject',
  `component` ENUM('lecture','laboratory') NOT NULL DEFAULT 'lecture' COMMENT 'Lecture or laboratory part of the subject',
  `weekly_minutes` SMALLINT UNSIGNED NOT NULL COMMENT 'Required minutes per week',
  `sessions_per_week` TINYINT UNSIGNED NOT NULL COMMENT 'Number of meetings per week',
  `required_room_type_id` INT UNSIGNED NOT NULL COMMENT 'Kind of room the component needs',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_section_subject` (`section_id`, `subject_id`, `component`),
  CONSTRAINT `ck_ss_minutes` CHECK (weekly_minutes > 0 AND sessions_per_week > 0),
  CONSTRAINT `fk_s_section_subjects_section_id` FOREIGN KEY (`section_id`) REFERENCES `scheduling_sections` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_section_subjects_subject_id` FOREIGN KEY (`subject_id`) REFERENCES `scheduling_subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_section_subjects_required_room_type_id` FOREIGN KEY (`required_room_type_id`) REFERENCES `scheduling_room_types` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='What each section must take this term — one row per subject component (lecture or laboratory).';

-- [C] Faculty
CREATE TABLE `scheduling_faculty` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `user_id` INT UNSIGNED NULL COMMENT 'SMS 2 login of the teacher (one login per faculty record)',
  `employee_no` VARCHAR(30) NOT NULL COMMENT 'Employee number',
  `last_name` VARCHAR(80) NOT NULL COMMENT 'Last name',
  `first_name` VARCHAR(80) NOT NULL COMMENT 'First name',
  `department_id` INT UNSIGNED NOT NULL COMMENT 'Home department',
  `employment_type` ENUM('full_time','part_time') NOT NULL DEFAULT 'full_time' COMMENT 'Decides which term unit limit applies',
  `max_units_override` DECIMAL(4,1) NULL COMMENT 'Personal unit limit; NULL = use the term limit for the employment type',
  `status` ENUM('active','on_leave','inactive') NOT NULL DEFAULT 'active' COMMENT 'Whether the teacher can be assigned',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the row was created',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'When the row was last changed',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_faculty_employee` (`employee_no`),
  UNIQUE KEY `uq_faculty_user` (`user_id`),
  CONSTRAINT `fk_s_faculty_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_faculty_department_id` FOREIGN KEY (`department_id`) REFERENCES `scheduling_departments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Teachers who can be scheduled. user_id links to their SMS 2 login (for ''My Schedule'').';

-- [C] Faculty
CREATE TABLE `scheduling_faculty_qualifications` (
  `faculty_id` INT UNSIGNED NOT NULL COMMENT 'Teacher',
  `subject_id` INT UNSIGNED NOT NULL COMMENT 'Subject',
  `verified_by` INT UNSIGNED NULL COMMENT 'User who confirmed the qualification',
  `verified_at` DATETIME NULL COMMENT 'When it was confirmed',
  PRIMARY KEY (`faculty_id`, `subject_id`),
  CONSTRAINT `fk_s_faculty_qualifications_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_faculty_qualifications_subject_id` FOREIGN KEY (`subject_id`) REFERENCES `scheduling_subjects` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_faculty_qualifications_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Subjects a teacher is qualified to teach (many-to-many between faculty and subjects).';

-- [C] Faculty
CREATE TABLE `scheduling_availability_submissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `faculty_id` INT UNSIGNED NOT NULL COMMENT 'Teacher',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term',
  `willing_overload` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = teacher accepts overload',
  `note` VARCHAR(255) NULL COMMENT 'Message to the Academic Officer',
  `status` ENUM('draft','submitted','locked') NOT NULL DEFAULT 'draft' COMMENT 'locked = after the deadline',
  `submitted_at` DATETIME NULL COMMENT 'When it was submitted',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_avail_sub` (`faculty_id`, `term_id`),
  CONSTRAINT `fk_s_availability_submissions_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_availability_submissions_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One availability form per teacher per term (header of the slots and preferences).';

-- [C] Faculty
CREATE TABLE `scheduling_availability_slots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `submission_id` INT UNSIGNED NOT NULL COMMENT 'Availability form',
  `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday … 7 = Sunday',
  `start_time` TIME NOT NULL COMMENT 'Start',
  `end_time` TIME NOT NULL COMMENT 'End',
  `kind` ENUM('available','preferred','unavailable') NOT NULL DEFAULT 'available' COMMENT 'Meaning of the slot',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_avail_slot` (`submission_id`, `day_of_week`, `start_time`),
  CONSTRAINT `ck_slot_day` CHECK (day_of_week BETWEEN 1 AND 7),
  CONSTRAINT `ck_slot_time` CHECK (end_time > start_time),
  CONSTRAINT `fk_s_availability_slots_submission_id` FOREIGN KEY (`submission_id`) REFERENCES `scheduling_availability_submissions` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Hours a teacher marked available, preferred or not available.';

-- [C] Faculty
CREATE TABLE `scheduling_subject_preferences` (
  `submission_id` INT UNSIGNED NOT NULL COMMENT 'Availability form',
  `subject_id` INT UNSIGNED NOT NULL COMMENT 'Preferred subject',
  `preference_rank` TINYINT UNSIGNED NOT NULL COMMENT '1 = most preferred',
  PRIMARY KEY (`submission_id`, `subject_id`),
  UNIQUE KEY `uq_pref_rank` (`submission_id`, `preference_rank`),
  CONSTRAINT `ck_pref_rank` CHECK (preference_rank >= 1),
  CONSTRAINT `fk_s_subject_preferences_submission_id` FOREIGN KEY (`submission_id`) REFERENCES `scheduling_availability_submissions` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_subject_preferences_subject_id` FOREIGN KEY (`subject_id`) REFERENCES `scheduling_subjects` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Subjects a teacher prefers this term, in ranked order.';

-- [D] Schedule Core
CREATE TABLE `scheduling_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term',
  `version_no` SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1, 2, 3 … per term',
  `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'draft' COMMENT 'draft = editable; published = locked',
  `data_revision` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Increases on every change; solver jobs compare it before applying results',
  `cloned_from_schedule_id` INT UNSIGNED NULL COMMENT 'Schedule this one was copied from',
  `created_by` INT UNSIGNED NULL COMMENT 'User who created the version',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When created',
  `published_by` INT UNSIGNED NULL COMMENT 'Academic Officer who published',
  `published_at` DATETIME NULL COMMENT 'When published',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_schedule_version` (`term_id`, `version_no`),
  CONSTRAINT `ck_schedule_published` CHECK ((status = 'published') = (published_at IS NOT NULL) OR status = 'archived'),
  CONSTRAINT `fk_s_schedules_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedules_cloned_from_schedule_id` FOREIGN KEY (`cloned_from_schedule_id`) REFERENCES `scheduling_schedules` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedules_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedules_published_by` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='A version of a term''s timetable. Only one version is published at a time; changes after publishing go into a new draft version.';

-- [D] Schedule Core
CREATE TABLE `scheduling_section_submissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `schedule_id` INT UNSIGNED NOT NULL COMMENT 'Schedule version',
  `section_id` INT UNSIGNED NOT NULL COMMENT 'Section',
  `status` ENUM('in_progress','submitted','returned','approved') NOT NULL DEFAULT 'in_progress' COMMENT 'Review state of the whole section',
  `submitted_by` INT UNSIGNED NULL COMMENT 'Staff who submitted',
  `submitted_at` DATETIME NULL COMMENT 'When submitted',
  `reviewed_by` INT UNSIGNED NULL COMMENT 'Academic Officer who approved or returned',
  `reviewed_at` DATETIME NULL COMMENT 'When reviewed',
  `review_comment` VARCHAR(500) NULL COMMENT 'Required when returned',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_submission` (`schedule_id`, `section_id`),
  CONSTRAINT `ck_return_comment` CHECK (status <> 'returned' OR review_comment IS NOT NULL),
  CONSTRAINT `fk_s_section_submissions_schedule_id` FOREIGN KEY (`schedule_id`) REFERENCES `scheduling_schedules` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_section_submissions_section_id` FOREIGN KEY (`section_id`) REFERENCES `scheduling_sections` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_section_submissions_submitted_by` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_section_submissions_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Review status of one section inside one schedule version (Staff submit → Academic Officer approves or returns).';

-- [D] Schedule Core
CREATE TABLE `scheduling_schedule_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `schedule_id` INT UNSIGNED NOT NULL COMMENT 'Schedule version',
  `section_subject_id` INT UNSIGNED NOT NULL COMMENT 'Section + subject + component being scheduled',
  `faculty_id` INT UNSIGNED NULL COMMENT 'Assigned teacher (NULL = not yet assigned)',
  `room_id` INT UNSIGNED NULL COMMENT 'Assigned room (NULL = not yet assigned)',
  `source` ENUM('manual','cloned','auto_assign') NOT NULL DEFAULT 'manual' COMMENT 'How the row was created',
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = final; Staff and Auto-Assign may not change it',
  `locked_by` INT UNSIGNED NULL COMMENT 'Academic Officer who locked it',
  `encoded_by` INT UNSIGNED NULL COMMENT 'Staff who encoded it',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the row was created',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'When the row was last changed',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_entry` (`schedule_id`, `section_subject_id`),
  KEY `ix_entry_faculty` (`faculty_id`),
  KEY `ix_entry_room` (`room_id`),
  CONSTRAINT `fk_s_schedule_entries_schedule_id` FOREIGN KEY (`schedule_id`) REFERENCES `scheduling_schedules` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedule_entries_section_subject_id` FOREIGN KEY (`section_subject_id`) REFERENCES `scheduling_section_subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedule_entries_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedule_entries_room_id` FOREIGN KEY (`room_id`) REFERENCES `scheduling_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedule_entries_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_schedule_entries_encoded_by` FOREIGN KEY (`encoded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One scheduled class: a section-subject component with its teacher and room inside a schedule version.';

-- [D] Schedule Core
CREATE TABLE `scheduling_schedule_entry_meetings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `entry_id` INT UNSIGNED NOT NULL COMMENT 'Scheduled class',
  `time_block_id` INT UNSIGNED NOT NULL COMMENT 'Time block used',
  `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT 'Day of this meeting — must be one of the block''s days',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_meeting` (`entry_id`, `day_of_week`, `time_block_id`),
  CONSTRAINT `ck_meeting_day` CHECK (day_of_week BETWEEN 1 AND 7),
  CONSTRAINT `fk_s_schedule_entry_meetings_entry_id` FOREIGN KEY (`entry_id`) REFERENCES `scheduling_schedule_entries` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_meeting_block_day` FOREIGN KEY (`time_block_id`, `day_of_week`) REFERENCES `scheduling_time_block_days` (`time_block_id`, `day_of_week`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='When a class meets: one row per weekly meeting. Start and end times come from the time block (not stored again).';

-- [D] Schedule Core
CREATE TABLE `scheduling_conflict_types` (
  `code` VARCHAR(40) NOT NULL COMMENT 'Type code, e.g. teacher_overlap',
  `name` VARCHAR(100) NOT NULL COMMENT 'Display name',
  `severity` ENUM('hard','soft') NOT NULL COMMENT 'hard = blocks publishing; soft = warning that can be accepted',
  `description` VARCHAR(255) NOT NULL COMMENT 'What the rule checks',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Kinds of conflicts and their fixed severity (severity depends on the type, so it is stored here once).';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_special_classes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term',
  `class_type` ENUM('petition','makeup','laboratory','irregular') NOT NULL COMMENT 'Kind of special class',
  `subject_id` INT UNSIGNED NOT NULL COMMENT 'Subject taught',
  `section_id` INT UNSIGNED NULL COMMENT 'Section (for make-up classes)',
  `faculty_id` INT UNSIGNED NULL COMMENT 'Teacher',
  `room_id` INT UNSIGNED NULL COMMENT 'Room',
  `min_students` TINYINT UNSIGNED NULL COMMENT 'Minimum students for a petition',
  `reason` VARCHAR(500) NOT NULL COMMENT 'Why the class is needed',
  `status` ENUM('draft','pending','approved','rejected','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Approval state',
  `requested_by` INT UNSIGNED NULL COMMENT 'Staff who encoded it',
  `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When encoded',
  `decided_by` INT UNSIGNED NULL COMMENT 'Academic Officer who approved / rejected',
  `decided_at` DATETIME NULL COMMENT 'When decided',
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_makeup_section` CHECK (class_type <> 'makeup' OR section_id IS NOT NULL),
  CONSTRAINT `fk_s_special_classes_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_special_classes_subject_id` FOREIGN KEY (`subject_id`) REFERENCES `scheduling_subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_special_classes_section_id` FOREIGN KEY (`section_id`) REFERENCES `scheduling_sections` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_special_classes_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_special_classes_room_id` FOREIGN KEY (`room_id`) REFERENCES `scheduling_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_special_classes_requested_by` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_special_classes_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Petition, make-up, laboratory and irregular classes scheduled outside the regular section timetable.';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_special_class_meetings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `special_class_id` INT UNSIGNED NOT NULL COMMENT 'Special class',
  `time_block_id` INT UNSIGNED NOT NULL COMMENT 'Time block',
  `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT 'Day — must be one of the block''s days',
  `meeting_date` DATE NULL COMMENT 'Exact date for one-time meetings; NULL = every week',
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_spm_day` CHECK (day_of_week BETWEEN 1 AND 7),
  CONSTRAINT `ck_spm_date_day` CHECK (meeting_date IS NULL OR WEEKDAY(meeting_date) + 1 = day_of_week),
  CONSTRAINT `fk_s_special_class_meetings_special_class_id` FOREIGN KEY (`special_class_id`) REFERENCES `scheduling_special_classes` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_spmeeting_block_day` FOREIGN KEY (`time_block_id`, `day_of_week`) REFERENCES `scheduling_time_block_days` (`time_block_id`, `day_of_week`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='When a special class meets: weekly (meeting_date NULL) or on one date (make-up).';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_special_class_students` (
  `special_class_id` INT UNSIGNED NOT NULL COMMENT 'Special class',
  `student_no` VARCHAR(20) NOT NULL COMMENT 'Student number from Enrollment, e.g. 2026-000125',
  PRIMARY KEY (`special_class_id`, `student_no`),
  CONSTRAINT `fk_s_special_class_students_special_class_id` FOREIGN KEY (`special_class_id`) REFERENCES `scheduling_special_classes` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Students in a petition or irregular class (student number is owned by the Enrollment module).';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_absence_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `faculty_id` INT UNSIGNED NOT NULL COMMENT 'Absent teacher',
  `source` ENUM('leave','no_show') NOT NULL COMMENT 'leave = leave.approved event; no_show = attendance.no_show event',
  `fms_ref` VARCHAR(40) NOT NULL COMMENT 'Leave or attendance record ID in Faculty Management',
  `date_from` DATE NOT NULL COMMENT 'First day absent',
  `date_to` DATE NOT NULL COMMENT 'Last day absent',
  `half_day` ENUM('none','am','pm') NOT NULL DEFAULT 'none' COMMENT 'Half-day leave',
  `reason` ENUM('sick','official','personal','other') NOT NULL COMMENT 'Leave category only (Staff see ''On leave'')',
  `status` ENUM('submitted','partially_covered','covered','cancelled') NOT NULL DEFAULT 'submitted' COMMENT 'Coverage state; cancelled = leave.cancelled',
  `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the event arrived',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_absence_fms_ref` (`source`, `fms_ref`),
  CONSTRAINT `ck_absence_dates` CHECK (date_to >= date_from),
  CONSTRAINT `fk_s_absence_requests_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='An absence to cover, created from a Faculty Management event (approved leave or a no-show). No documents are stored here.';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_substitutions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `absence_request_id` INT UNSIGNED NOT NULL COMMENT 'Absence being covered',
  `meeting_id` INT UNSIGNED NOT NULL COMMENT 'Weekly meeting being covered',
  `class_date` DATE NOT NULL COMMENT 'Date of the covered class',
  `substitute_faculty_id` INT UNSIGNED NOT NULL COMMENT 'Teacher who covers the class',
  `assigned_by` INT UNSIGNED NULL COMMENT 'Academic Officer who assigned',
  `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When assigned',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_substitution` (`meeting_id`, `class_date`),
  CONSTRAINT `fk_s_substitutions_absence_request_id` FOREIGN KEY (`absence_request_id`) REFERENCES `scheduling_absence_requests` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_substitutions_meeting_id` FOREIGN KEY (`meeting_id`) REFERENCES `scheduling_schedule_entry_meetings` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_substitutions_substitute_faculty_id` FOREIGN KEY (`substitute_faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_substitutions_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='A substitute teacher for one meeting on one date. The published schedule is never changed.';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_exam_periods` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term',
  `period` ENUM('prelim','midterm','prefinal','final') NOT NULL COMMENT 'Which exam',
  `start_date` DATE NOT NULL COMMENT 'First exam day',
  `end_date` DATE NOT NULL COMMENT 'Last exam day',
  `exam_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 120 COMMENT 'Length of each exam',
  `max_exams_per_day` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Limit per student per day',
  `status` ENUM('draft','published') NOT NULL DEFAULT 'draft' COMMENT 'published = visible to faculty and students',
  `published_by` INT UNSIGNED NULL COMMENT 'Academic Officer who published',
  `published_at` DATETIME NULL COMMENT 'When published',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_period` (`term_id`, `period`),
  CONSTRAINT `ck_exam_dates` CHECK (end_date >= start_date),
  CONSTRAINT `ck_exam_minutes` CHECK (exam_minutes > 0 AND max_exams_per_day > 0),
  CONSTRAINT `fk_s_exam_periods_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_exam_periods_published_by` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Exam weeks of a term (prelim, midterm, prefinal, final).';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_exams` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `exam_period_id` INT UNSIGNED NOT NULL COMMENT 'Exam period',
  `subject_id` INT UNSIGNED NOT NULL COMMENT 'Subject examined',
  `exam_date` DATE NOT NULL COMMENT 'Date',
  `start_time` TIME NOT NULL COMMENT 'Start',
  `end_time` TIME NOT NULL COMMENT 'End',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_subject` (`exam_period_id`, `subject_id`),
  CONSTRAINT `ck_exam_time` CHECK (end_time > start_time),
  CONSTRAINT `fk_s_exams_exam_period_id` FOREIGN KEY (`exam_period_id`) REFERENCES `scheduling_exam_periods` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_exams_subject_id` FOREIGN KEY (`subject_id`) REFERENCES `scheduling_subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One exam slot per subject in an exam period (common exam for all its sections).';

-- [E] Special Classes & In-Term
CREATE TABLE `scheduling_exam_rooms` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `exam_id` INT UNSIGNED NOT NULL COMMENT 'Exam slot',
  `section_id` INT UNSIGNED NOT NULL COMMENT 'Section taking the exam',
  `room_id` INT UNSIGNED NOT NULL COMMENT 'Exam room',
  `proctor_faculty_id` INT UNSIGNED NULL COMMENT 'Proctor',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_section` (`exam_id`, `section_id`),
  CONSTRAINT `fk_s_exam_rooms_exam_id` FOREIGN KEY (`exam_id`) REFERENCES `scheduling_exams` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_exam_rooms_section_id` FOREIGN KEY (`section_id`) REFERENCES `scheduling_sections` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_exam_rooms_room_id` FOREIGN KEY (`room_id`) REFERENCES `scheduling_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_exam_rooms_proctor_faculty_id` FOREIGN KEY (`proctor_faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Room and proctor for each section taking an exam.';

-- [F] System & Integration
CREATE TABLE `scheduling_notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `recipient_user_id` INT UNSIGNED NOT NULL COMMENT 'User who receives the notice',
  `category` ENUM('deadline','submission','return','approval','publish','substitution','exam','system') NOT NULL COMMENT 'Kind of notice',
  `title` VARCHAR(150) NOT NULL COMMENT 'Short title',
  `message` VARCHAR(500) NOT NULL COMMENT 'Body text',
  `link_url` VARCHAR(255) NULL COMMENT 'Page to open',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = opened by the user',
  `email_status` ENUM('not_required','pending','sent','failed') NOT NULL DEFAULT 'not_required' COMMENT 'Email delivery (planned)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When created',
  `read_at` DATETIME NULL COMMENT 'When read',
  PRIMARY KEY (`id`),
  KEY `ix_notif_unread` (`recipient_user_id`, `is_read`),
  CONSTRAINT `fk_s_notifications_recipient_user_id` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app (and later email) notices for users: deadlines, returns, approvals, publishing, substitutions.';

-- [F] System & Integration
CREATE TABLE `scheduling_calendar_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `user_id` INT UNSIGNED NOT NULL COMMENT 'Owner of the link',
  `scope` ENUM('faculty','section') NOT NULL COMMENT 'faculty = the owner''s own classes; section = one section''s classes',
  `section_id` INT UNSIGNED NULL COMMENT 'Section, when scope = section',
  `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 hash of the secret token',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When created',
  `last_used_at` DATETIME NULL COMMENT 'Last time a calendar app read it',
  `revoked_at` DATETIME NULL COMMENT 'When it was turned off',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_hash` (`token_hash`),
  CONSTRAINT `ck_token_scope` CHECK ((scope = 'section') = (section_id IS NOT NULL)),
  CONSTRAINT `fk_s_calendar_tokens_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_calendar_tokens_section_id` FOREIGN KEY (`section_id`) REFERENCES `scheduling_sections` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Secret links for .ics calendar subscriptions (only a hash of the token is stored).';

-- [F] System & Integration
CREATE TABLE `sys_integration_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `event_type` VARCHAR(60) NOT NULL COMMENT 'e.g. schedule.published, schedule.updated',
  `source_module` VARCHAR(40) NOT NULL COMMENT 'Module that raised the event, e.g. scheduling',
  `aggregate_type` VARCHAR(40) NOT NULL COMMENT 'Kind of record, e.g. schedule',
  `aggregate_id` INT UNSIGNED NOT NULL COMMENT 'Id of that record, e.g. the schedule id',
  `payload` LONGTEXT NOT NULL COMMENT 'Event data (JSON document)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When raised',
  PRIMARY KEY (`id`),
  KEY `ix_event_type` (`event_type`, `created_at`),
  CONSTRAINT `ck_event_payload` CHECK (JSON_VALID(payload))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Shared SMS 2 integration queue: events such as schedule.published that other modules read.';

-- [F] System & Integration
CREATE TABLE `sys_integration_event_deliveries` (
  `event_id` BIGINT UNSIGNED NOT NULL COMMENT 'Event',
  `consumer_module` VARCHAR(40) NOT NULL COMMENT 'Module that reads it, e.g. enrollment, registrar, lms',
  `status` ENUM('pending','done','failed') NOT NULL DEFAULT 'pending' COMMENT 'Processing state',
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Times processing was tried',
  `processed_at` DATETIME NULL COMMENT 'When processed',
  PRIMARY KEY (`event_id`, `consumer_module`),
  CONSTRAINT `fk_sie_event_deliveries_event_id` FOREIGN KEY (`event_id`) REFERENCES `sys_integration_events` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Which module has processed which event (one row per event per consuming module).';

-- [D] Schedule Core
CREATE TABLE `scheduling_conflicts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `conflict_type_code` VARCHAR(40) NOT NULL COMMENT 'Kind of conflict',
  `entry_id` INT UNSIGNED NULL COMMENT 'First scheduled class involved',
  `other_entry_id` INT UNSIGNED NULL COMMENT 'Second class involved (for overlaps)',
  `special_class_id` INT UNSIGNED NULL COMMENT 'Special class involved (when the clash is with a special class)',
  `detail` VARCHAR(500) NOT NULL COMMENT 'Human-readable explanation',
  `status` ENUM('open','accepted','resolved') NOT NULL DEFAULT 'open' COMMENT 'accepted = soft warning accepted with a reason',
  `detected_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When found',
  `resolved_by` INT UNSIGNED NULL COMMENT 'User who resolved or accepted it',
  `resolved_at` DATETIME NULL COMMENT 'When resolved',
  `resolution_note` VARCHAR(500) NULL COMMENT 'How it was fixed / why it was accepted',
  PRIMARY KEY (`id`),
  KEY `ix_conflict_status` (`status`),
  CONSTRAINT `ck_conflict_subject` CHECK (entry_id IS NOT NULL OR special_class_id IS NOT NULL),
  CONSTRAINT `ck_conflict_pair` CHECK (other_entry_id IS NULL OR other_entry_id <> entry_id),
  CONSTRAINT `fk_s_conflicts_conflict_type_code` FOREIGN KEY (`conflict_type_code`) REFERENCES `scheduling_conflict_types` (`code`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_conflicts_entry_id` FOREIGN KEY (`entry_id`) REFERENCES `scheduling_schedule_entries` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_conflicts_other_entry_id` FOREIGN KEY (`other_entry_id`) REFERENCES `scheduling_schedule_entries` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_conflicts_special_class_id` FOREIGN KEY (`special_class_id`) REFERENCES `scheduling_special_classes` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_conflicts_resolved_by` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Conflicts found by the Conflict Checker (soft-flagging: rows are saved but flagged).';

-- [D] Schedule Core
CREATE TABLE `scheduling_solver_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `job_type` ENUM('auto_assign','exam_timetable') NOT NULL COMMENT 'What the solver is asked to do',
  `schedule_id` INT UNSIGNED NULL COMMENT 'Schedule version (Auto-Assign jobs)',
  `exam_period_id` INT UNSIGNED NULL COMMENT 'Exam period (Exam Timetable jobs)',
  `status` ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued' COMMENT 'Job state',
  `input_revision` INT UNSIGNED NOT NULL COMMENT 'schedules.data_revision when the job started',
  `result_status` ENUM('optimal','feasible','infeasible') NULL COMMENT 'Solver outcome',
  `result_payload` LONGTEXT NULL COMMENT 'Proposal returned by the solver (JSON document, applied only after re-check)',
  `failure_reason` VARCHAR(500) NULL COMMENT 'Why it failed / which rule blocks a solution',
  `requested_by` INT UNSIGNED NULL COMMENT 'Academic Officer who started it',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Queued at',
  `started_at` DATETIME NULL COMMENT 'Started at',
  `finished_at` DATETIME NULL COMMENT 'Finished at',
  PRIMARY KEY (`id`),
  KEY `ix_job_status` (`status`),
  CONSTRAINT `ck_job_target` CHECK ((job_type = 'auto_assign' AND schedule_id IS NOT NULL AND exam_period_id IS NULL) OR (job_type = 'exam_timetable' AND exam_period_id IS NOT NULL AND schedule_id IS NULL)),
  CONSTRAINT `ck_job_payload` CHECK (result_payload IS NULL OR JSON_VALID(result_payload)),
  CONSTRAINT `fk_s_solver_jobs_schedule_id` FOREIGN KEY (`schedule_id`) REFERENCES `scheduling_schedules` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_solver_jobs_exam_period_id` FOREIGN KEY (`exam_period_id`) REFERENCES `scheduling_exam_periods` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_solver_jobs_requested_by` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Background jobs for the OR-Tools CP-SAT optimizer (Auto-Assign and Exam Timetable).';

-- [D] Schedule Core
CREATE TABLE `scheduling_solver_job_sections` (
  `job_id` INT UNSIGNED NOT NULL COMMENT 'Solver job',
  `section_id` INT UNSIGNED NOT NULL COMMENT 'Section to fill',
  PRIMARY KEY (`job_id`, `section_id`),
  CONSTRAINT `fk_s_solver_job_sections_job_id` FOREIGN KEY (`job_id`) REFERENCES `scheduling_solver_jobs` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_solver_job_sections_section_id` FOREIGN KEY (`section_id`) REFERENCES `scheduling_sections` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Sections included in an Auto-Assign job.';

SET FOREIGN_KEY_CHECKS = 1;

-- Reference data: conflict types (severity is decided by the type)
INSERT INTO `scheduling_conflict_types` (`code`, `name`, `severity`, `description`) VALUES
  ('teacher_overlap', 'Teacher overlap', 'hard', 'Same teacher in two classes at overlapping times'),
  ('room_overlap', 'Room double-booked', 'hard', 'Same room used by two classes at overlapping times'),
  ('section_overlap', 'Section overlap', 'hard', 'Same section has two classes at overlapping times'),
  ('room_capacity', 'Over capacity', 'hard', 'Section headcount is larger than room capacity'),
  ('room_type_mismatch', 'Room type mismatch', 'hard', 'Room type differs from the required room type'),
  ('room_unavailable', 'Unavailable room', 'hard', 'Room is under repair or inactive'),
  ('faculty_unavailable', 'Teacher not available', 'hard', 'Meeting falls in the teacher''s unavailable hours, approved leave or a Faculty Management duty, or the teacher is inactive'),
  ('load_limit', 'Load limit exceeded', 'hard', 'Teacher''s units exceed the limit that applies'),
  ('missing_qualification', 'Missing qualification', 'hard', 'Teacher is not qualified for the subject'),
  ('missing_meetings', 'Missing meetings', 'hard', 'Fewer meetings or minutes than the section-subject requires'),
  ('outside_preferred_hours', 'Outside preferred hours', 'soft', 'Meeting is outside the teacher''s preferred hours'),
  ('long_section_gap', 'Long gap for section', 'soft', 'A section waits too long between two classes on the same day'),
  ('room_nearly_full', 'Room nearly full', 'soft', 'Section headcount is close to the room capacity');

-- Each meeting with its real start/end time (taken from the time block).
CREATE OR REPLACE VIEW `scheduling_v_meeting_times` AS
SELECT m.id AS meeting_id, m.entry_id, e.schedule_id, e.faculty_id, e.room_id, ss.section_id,
       m.day_of_week, tb.start_time, tb.end_time, tb.id AS time_block_id
FROM scheduling_schedule_entry_meetings m
JOIN scheduling_schedule_entries e   ON e.id = m.entry_id
JOIN scheduling_section_subjects ss  ON ss.id = e.section_subject_id
JOIN scheduling_time_blocks tb       ON tb.id = m.time_block_id;

-- Units each teacher carries in each schedule version, with the limit that applies.
CREATE OR REPLACE VIEW `scheduling_v_faculty_load` AS
SELECT e.schedule_id, f.id AS faculty_id,
       SUM(CASE ss.component WHEN 'lecture' THEN s.lecture_units ELSE s.lab_units END) AS assigned_units,
       COALESCE(f.max_units_override,
                CASE f.employment_type WHEN 'full_time' THEN t.max_units_full_time ELSE t.max_units_part_time END) AS max_units
FROM scheduling_schedule_entries e
JOIN scheduling_faculty f           ON f.id = e.faculty_id
JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
JOIN scheduling_subjects s          ON s.id = ss.subject_id
JOIN scheduling_schedules sc        ON sc.id = e.schedule_id
JOIN scheduling_academic_terms t    ON t.id = sc.term_id
GROUP BY e.schedule_id, f.id, f.max_units_override, f.employment_type, t.max_units_full_time, t.max_units_part_time;

-- Open hard conflicts per schedule version (publishing is blocked while any exist).
CREATE OR REPLACE VIEW `scheduling_v_open_hard_conflicts` AS
SELECT e.schedule_id, COUNT(*) AS open_hard_conflicts
FROM scheduling_conflicts c
JOIN scheduling_conflict_types ct   ON ct.code = c.conflict_type_code
JOIN scheduling_schedule_entries e  ON e.id = c.entry_id
WHERE c.status = 'open' AND ct.severity = 'hard'
GROUP BY e.schedule_id;
