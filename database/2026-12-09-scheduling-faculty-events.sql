-- =====================================================================
-- SMS 2 · Class Scheduling System · Events from Faculty Management (API phase)
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Applied by database/migrate.php after 2026-12-08-scheduling-ai-prediction-target.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- Found while building the API phase, slice 2: Class Scheduling reads the
-- events Faculty Management writes to sys_integration_events (leave.approved,
-- leave.cancelled, faculty.updated, duty.updated, attendance.no_show). Numbers
-- follow the list in modules/scheduling/README.md ("Database changes the
-- mockups need", 24-26).
--
-- SAFE TO RUN AGAIN
--   Every statement can run a second time without an error (CREATE TABLE IF
--   NOT EXISTS, ADD COLUMN IF NOT EXISTS, DROP ... IF EXISTS before ADD
--   CONSTRAINT). No rows are inserted: sample data stays in PHP.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- [C] Faculty ----------------------------------------------------------------

-- (24) Non-teaching duties from Faculty Management (Schedule Assignment):
--      consultation, office hours, committees. Faculty Management owns them;
--      this is the copy duty.updated keeps (each event replaces the teacher's
--      duties for that term). They are locked hours in P23, and a class on
--      them is "Teacher not available".
CREATE TABLE IF NOT EXISTS `scheduling_faculty_duties` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `faculty_id` INT UNSIGNED NOT NULL COMMENT 'Teacher',
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Term',
  `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
  `start_time` TIME NOT NULL COMMENT 'Start',
  `end_time` TIME NOT NULL COMMENT 'End',
  `duty_type` VARCHAR(60) NOT NULL COMMENT 'What the duty is, as Faculty Management names it, e.g. Consultation',
  `fms_ref` VARCHAR(40) NULL COMMENT 'Duty record ID in Faculty Management, when sent',
  `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the event arrived',
  PRIMARY KEY (`id`),
  KEY `ix_duty_faculty_term` (`faculty_id`, `term_id`),
  CONSTRAINT `ck_duty_day` CHECK (day_of_week BETWEEN 1 AND 7),
  CONSTRAINT `ck_duty_time` CHECK (end_time > start_time),
  CONSTRAINT `fk_s_faculty_duties_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_faculty_duties_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Copy of the non-teaching duties Faculty Management sends (duty.updated). One row per day.';

-- [E] Special Classes & In-Term -------------------------------------------------

-- (25) A no-show (attendance.no_show) is one missed meeting, not the whole
--      day: the meeting it is about. Leave has none.
ALTER TABLE `scheduling_absence_requests`
  ADD COLUMN IF NOT EXISTS `meeting_id` INT UNSIGNED NULL COMMENT 'Missed weekly meeting (no_show only)' AFTER `fms_ref`;
ALTER TABLE `scheduling_absence_requests` DROP FOREIGN KEY IF EXISTS `fk_s_absence_requests_meeting_id`;
ALTER TABLE `scheduling_absence_requests`
  ADD CONSTRAINT `fk_s_absence_requests_meeting_id` FOREIGN KEY (`meeting_id`) REFERENCES `scheduling_schedule_entry_meetings` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `scheduling_absence_requests` DROP CONSTRAINT IF EXISTS `ck_absence_meeting`;
ALTER TABLE `scheduling_absence_requests`
  ADD CONSTRAINT `ck_absence_meeting` CHECK ((source = 'no_show') = (meeting_id IS NOT NULL));

-- [F] System & Integration -----------------------------------------------------

-- (26) Why an event could not be processed, so a failed delivery can be read
--      and the sender can fix the event.
ALTER TABLE `sys_integration_event_deliveries`
  ADD COLUMN IF NOT EXISTS `last_error` VARCHAR(255) NULL COMMENT 'Why the last try failed (NULL when done)' AFTER `processed_at`;

SET FOREIGN_KEY_CHECKS = 1;
