-- =====================================================================
-- SMS 2 · Class Scheduling System · Registrar access to Class Schedule
-- Applied by database/migrate.php after 2026-12-08-scheduling-mockup-ai-changes.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- The Registrar sees the Class Schedule Overview (view only; see
-- SCHED_PAGE_ACCESS in modules/scheduling/includes/scheduling.php).
-- sms2_db.sql and database/seed_accounts.php already grant it; this turns the
-- grant back on in databases where it was switched off. Safe to run again.
-- =====================================================================

INSERT INTO `role_permissions` (`role_key`, `module_key`, `granted`) VALUES
  ('registrar', 'scheduling', 1)
ON DUPLICATE KEY UPDATE `granted` = 1;
