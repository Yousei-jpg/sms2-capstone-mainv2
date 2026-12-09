-- =====================================================================
-- SMS 2 · Class Scheduling System · E-mail of the notices (API phase)
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Applied by database/migrate.php after 2026-12-09-scheduling-faculty-events.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- Found while building the API phase, slice 5: the job worker sends the
-- notices saved with email_status 'pending' (deadlines, returns, publishing)
-- and needs to know how often a send failed, why, and when it went out.
-- Numbers follow the list in modules/scheduling/README.md ("Database changes
-- the mockups need", 27-28).
--
-- SAFE TO RUN AGAIN
--   Every statement can run a second time without an error (ADD COLUMN IF
--   NOT EXISTS, ADD KEY IF NOT EXISTS). No rows are inserted: sample data
--   stays in PHP.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- [F] System & Integration -----------------------------------------------------

-- (27) E-mail delivery of a notice: how many sends failed (a failed send is
--      tried again on the next pass, at most 3 times), why the last one
--      failed, and when the e-mail went out.
ALTER TABLE `scheduling_notifications`
  ADD COLUMN IF NOT EXISTS `email_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Sends that failed (the worker stops at 3)' AFTER `email_status`,
  ADD COLUMN IF NOT EXISTS `email_error` VARCHAR(255) NULL COMMENT 'Why the last send failed (NULL when sent)' AFTER `email_attempts`,
  ADD COLUMN IF NOT EXISTS `emailed_at` DATETIME NULL COMMENT 'When the e-mail was sent' AFTER `email_error`;

-- (28) The worker reads the waiting e-mails oldest first.
ALTER TABLE `scheduling_notifications`
  ADD KEY IF NOT EXISTS `ix_notif_email` (`email_status`, `id`);

SET FOREIGN_KEY_CHECKS = 1;
