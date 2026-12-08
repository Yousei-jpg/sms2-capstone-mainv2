-- =====================================================================
-- SMS 2 · Class Scheduling System · History the dashboards read (step 2)
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Applied by database/migrate.php after 2026-12-08-scheduling-db-source-columns.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- Found while replacing the sample with queries (back-end step 2): three
-- dashboard values need history the tables did not keep. Numbers follow the
-- list in modules/scheduling/README.md ("Database changes the mockups need", 20-22).
--
-- SAFE TO RUN AGAIN
--   Every statement can run a second time without an error (ADD COLUMN IF
--   NOT EXISTS, ADD KEY IF NOT EXISTS, DROP FOREIGN KEY IF EXISTS before
--   ADD CONSTRAINT, CREATE TABLE IF NOT EXISTS). No rows are inserted:
--   sample data stays in PHP.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- [D] Schedule Core -------------------------------------------------------

-- (20) The room a room conflict is about. It stays when the row moves to
--      another room, so "CL-204 closed · 1 of 3 fixed" can still count the
--      rows that were in the closed room.
ALTER TABLE `scheduling_conflicts`
  ADD COLUMN IF NOT EXISTS `room_id` INT UNSIGNED NULL COMMENT 'Room the conflict is about (room conflicts; kept when the row moves)' AFTER `special_class_id`,
  ADD KEY IF NOT EXISTS `ix_conflict_room` (`room_id`);
ALTER TABLE `scheduling_conflicts` DROP FOREIGN KEY IF EXISTS `fk_s_conflicts_room_id`;
ALTER TABLE `scheduling_conflicts`
  ADD CONSTRAINT `fk_s_conflicts_room_id` FOREIGN KEY (`room_id`) REFERENCES `scheduling_rooms` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;

-- (21) Room use of a closed term, saved by Close Term: booked and open hours a
--      week (Monday to Saturday) per room group. Rooms and campus hours change
--      later, so the numbers are kept as they were when the term closed.
CREATE TABLE IF NOT EXISTS `scheduling_term_room_use` (
  `term_id` INT UNSIGNED NOT NULL COMMENT 'Closed term',
  `room_group` ENUM('computer_lab','lecture','other') NOT NULL COMMENT 'Computer labs, lecture rooms or other rooms',
  `booked_hours` DECIMAL(7,1) NOT NULL COMMENT 'Hours a week booked by the term''s classes',
  `open_hours` DECIMAL(7,1) NOT NULL COMMENT 'Hours a week the group''s rooms were open',
  `saved_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When Close Term saved it',
  PRIMARY KEY (`term_id`, `room_group`),
  CONSTRAINT `ck_room_use_hours` CHECK (booked_hours >= 0 AND open_hours >= 0),
  CONSTRAINT `fk_s_term_room_use_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Room use of each closed term per room group, saved when the term closes.';

-- (22) Every review of a section: approved or returned, with the reason and
--      comment, and when it was sent and decided. A section returned and sent
--      again has one row per review (scheduling_section_submissions keeps only
--      the latest state). The return statistics and the return-risk model read it.
CREATE TABLE IF NOT EXISTS `scheduling_section_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `submission_id` INT UNSIGNED NOT NULL COMMENT 'Section submission that was reviewed',
  `decision` ENUM('approved','returned') NOT NULL COMMENT 'What the Academic Officer decided',
  `return_reason` ENUM('lab_split','hard_conflict','teacher_load','room','gap','other') NULL COMMENT 'Reason category when returned',
  `review_comment` VARCHAR(500) NULL COMMENT 'Comment to Staff when returned',
  `submitted_at` DATETIME NOT NULL COMMENT 'When the section was sent for this review',
  `reviewed_by` INT UNSIGNED NULL COMMENT 'Academic Officer who decided',
  `reviewed_at` DATETIME NOT NULL COMMENT 'When decided',
  PRIMARY KEY (`id`),
  KEY `ix_review_submission` (`submission_id`),
  KEY `ix_review_reviewed_at` (`reviewed_at`),
  CONSTRAINT `ck_review_return` CHECK (decision <> 'returned' OR (return_reason IS NOT NULL AND review_comment IS NOT NULL)),
  CONSTRAINT `ck_review_order` CHECK (reviewed_at >= submitted_at),
  CONSTRAINT `fk_s_section_reviews_submission_id` FOREIGN KEY (`submission_id`) REFERENCES `scheduling_section_submissions` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_section_reviews_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One row per review of a section (approved or returned): the review history.';

SET FOREIGN_KEY_CHECKS = 1;
