-- =====================================================================
-- SMS 2 · Class Scheduling System · Teacher-match predictions for empty rows
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Applied by database/migrate.php after 2026-12-08-scheduling-history-tables.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- Found while replacing the sample with queries (back-end step 2). Number
-- follows the list in modules/scheduling/README.md ("Database changes the
-- mockups need", 23).
--
-- SAFE TO RUN AGAIN
--   MODIFY sets the same column again. No rows are inserted: sample data
--   stays in PHP.
-- =====================================================================

SET NAMES utf8mb4;

-- (23) The teacher-match model ranks teachers for an EMPTY row: a section's
--      subject that has no schedule entry yet. Such a row has no
--      scheduling_schedule_entries id, so its predictions point at
--      scheduling_section_subjects (target type section_subject).
ALTER TABLE `scheduling_ai_predictions`
  MODIFY `target_type` ENUM('program','section_submission','schedule_entry','section_subject','absence_meeting') NOT NULL
    COMMENT 'program = demand; section_submission = return risk; section_subject = teacher match for an empty row; schedule_entry = teacher match for a row; absence_meeting = substitute';
