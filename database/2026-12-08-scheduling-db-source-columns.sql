-- =====================================================================
-- SMS 2 · Class Scheduling System · Columns the pages read (step 2)
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Applied by database/migrate.php after 2026-12-08-scheduling-registrar-access.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- Found while replacing the sample with queries (back-end step 2): the pages
-- use five values that had no column yet. Numbers follow the list in
-- modules/scheduling/README.md ("Database changes the mockups need", 15-19).
--
-- SAFE TO RUN AGAIN
--   Every statement can run a second time without an error (ADD COLUMN IF
--   NOT EXISTS, ADD KEY IF NOT EXISTS, DROP FOREIGN KEY IF EXISTS before
--   ADD CONSTRAINT). No rows are inserted: sample data stays in PHP.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- (15) Kind of subject: GE, major, PE or NSTP (PE and NSTP get no written exam).
ALTER TABLE `scheduling_subjects`
  ADD COLUMN IF NOT EXISTS `kind` ENUM('GE','Major','PE','NSTP') NOT NULL DEFAULT 'Major' COMMENT 'GE, Major, PE or NSTP (PE and NSTP get no written exam)' AFTER `title`;

-- (16) Room type a subject normally needs. Copied to
--      scheduling_section_subjects.required_room_type_id when a section gets
--      the subject, and used by the special-class check. NULL = not set yet.
ALTER TABLE `scheduling_subjects`
  ADD COLUMN IF NOT EXISTS `room_type_id` INT UNSIGNED NULL COMMENT 'Room type the subject normally needs (NULL = not set yet)' AFTER `lab_units`,
  ADD KEY IF NOT EXISTS `ix_subject_room_type` (`room_type_id`);
ALTER TABLE `scheduling_subjects` DROP FOREIGN KEY IF EXISTS `fk_s_subjects_room_type_id`;
ALTER TABLE `scheduling_subjects`
  ADD CONSTRAINT `fk_s_subjects_room_type_id` FOREIGN KEY (`room_type_id`) REFERENCES `scheduling_room_types` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

-- (17) Title shown before a teacher's name: Prof., Dr., Engr., Ms., Mr.
ALTER TABLE `scheduling_faculty`
  ADD COLUMN IF NOT EXISTS `title` VARCHAR(20) NULL COMMENT 'Title shown before the name, e.g. Prof., Dr., Engr.' AFTER `employee_no`;

-- (18) Staff member who encodes the section ("my sections").
ALTER TABLE `scheduling_sections`
  ADD COLUMN IF NOT EXISTS `assigned_staff_id` INT UNSIGNED NULL COMMENT 'Staff member who encodes the section (NULL = not assigned yet)' AFTER `enrollment_section_key`,
  ADD KEY IF NOT EXISTS `ix_section_staff` (`assigned_staff_id`);
ALTER TABLE `scheduling_sections` DROP FOREIGN KEY IF EXISTS `fk_s_sections_assigned_staff_id`;
ALTER TABLE `scheduling_sections`
  ADD CONSTRAINT `fk_s_sections_assigned_staff_id` FOREIGN KEY (`assigned_staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;

-- (19) When the full conflict check last ran on a schedule version (a check
--      that finds nothing new adds no conflict row, so the time is kept here).
ALTER TABLE `scheduling_schedules`
  ADD COLUMN IF NOT EXISTS `last_conflict_check_at` DATETIME NULL COMMENT 'When the full conflict check last ran on this version' AFTER `data_revision`;

SET FOREIGN_KEY_CHECKS = 1;
