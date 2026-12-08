-- =====================================================================
-- SMS 2 · Class Scheduling System · Changes from the mockups and the AI design
-- Bestlink College of the Philippines
-- Target: MariaDB 10.4+ / InnoDB / utf8mb4   Database: sms2_db
-- Applied by database/migrate.php after 2026-12-03-scheduling-roles.sql.
-- Never edit this file once applied: add a new migration file instead.
--
-- The 14 database changes listed in modules/scheduling/README.md
-- ("Database changes the mockups need"). Numbers in the comments below
-- follow that list.
--
-- SAFE TO RUN AGAIN
--   MariaDB commits every ALTER on its own, so a run that stops half way
--   cannot be rolled back. Every statement here can run a second time
--   without an error (ADD COLUMN IF NOT EXISTS, MODIFY with the full list,
--   DROP CONSTRAINT IF EXISTS before ADD CONSTRAINT, CREATE TABLE IF NOT
--   EXISTS), so the runner can simply apply the file again.
--   No rows are inserted: sample data stays in PHP.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- [A] Term & Setup ------------------------------------------------------

-- (1) Admin's setup-data deadline.
ALTER TABLE `scheduling_term_deadlines`
  MODIFY `deadline_type` ENUM('setup_data','faculty_availability','staff_drafts','officer_review','publishing') NOT NULL COMMENT 'Which step the deadline is for (setup_data = Admin finishes rooms, blocks and subjects)';

-- (2) Campus shown on the term header.
ALTER TABLE `scheduling_academic_terms`
  ADD COLUMN IF NOT EXISTS `campus` VARCHAR(100) NULL COMMENT 'Campus the term is scheduled for, e.g. Main Campus' AFTER `semester`;

-- (3) PE / NSTP blocks.
ALTER TABLE `scheduling_time_blocks`
  MODIFY `block_type` ENUM('lecture','laboratory','pe_nstp') NOT NULL DEFAULT 'lecture' COMMENT 'Kind of class the block is for (pe_nstp = PE and NSTP classes)';

-- (4) Short note on a room, e.g. "Aircon repair".
ALTER TABLE `scheduling_rooms`
  ADD COLUMN IF NOT EXISTS `note` VARCHAR(255) NULL COMMENT 'Short note shown with the room, e.g. Aircon repair' AFTER `unavailable_until`;

-- [C] Faculty -------------------------------------------------------------

-- (5) "Prefer not" hours. Meetings in these hours raise the soft warning
--     "Outside preferred hours"; times outside every slot are not available.
ALTER TABLE `scheduling_availability_slots`
  MODIFY `kind` ENUM('available','preferred','prefer_not','unavailable') NOT NULL DEFAULT 'available' COMMENT 'Meaning of the slot (prefer_not = can teach, but would rather not)';

-- (8) Load preference on the availability form (willing_overload stays).
ALTER TABLE `scheduling_availability_submissions`
  ADD COLUMN IF NOT EXISTS `load_preference` ENUM('full','regular','light') NOT NULL DEFAULT 'full' COMMENT 'Teaching load the teacher asks for this term' AFTER `willing_overload`;

-- [D] Schedule Core -------------------------------------------------------

-- (6) The reason Staff give for a soft warning when they submit
--     (resolution_note stays the officer's reason when accepting).
ALTER TABLE `scheduling_conflicts`
  ADD COLUMN IF NOT EXISTS `staff_reason` VARCHAR(500) NULL COMMENT 'Why Staff left the soft warning when submitting' AFTER `detail`;

-- (14) Category the Academic Officer picks when returning a section.
ALTER TABLE `scheduling_section_submissions`
  ADD COLUMN IF NOT EXISTS `return_reason` ENUM('lab_split','hard_conflict','teacher_load','room','gap','other') NULL COMMENT 'Main reason for returning (Staff dashboard and the return-risk model use it)' AFTER `review_comment`;
ALTER TABLE `scheduling_section_submissions` DROP CONSTRAINT IF EXISTS `ck_submission_return_reason`;
ALTER TABLE `scheduling_section_submissions`
  ADD CONSTRAINT `ck_submission_return_reason` CHECK (status <> 'returned' OR return_reason IS NOT NULL);

-- (11) Solver settings, e.g. exam slots per day, room set, class teacher
--      proctors, max exams per day.
-- (13) AI training jobs: job type, model, and a wider target check
--      (an ai_training job needs neither a schedule nor an exam period).
ALTER TABLE `scheduling_solver_jobs`
  MODIFY `job_type` ENUM('auto_assign','exam_timetable','ai_training') NOT NULL COMMENT 'What the job is asked to do (ai_training = train a new version of an AI model)',
  ADD COLUMN IF NOT EXISTS `model_key` ENUM('demand','teacher_match','return_risk','substitute') NULL COMMENT 'AI model to train (ai_training jobs)' AFTER `exam_period_id`,
  ADD COLUMN IF NOT EXISTS `settings_json` LONGTEXT NULL COMMENT 'Settings the job ran with (JSON document)' AFTER `input_revision`,
  COMMENT = 'Background jobs: the OR-Tools CP-SAT optimizer (Auto-Assign, Exam Timetable) and AI model training.';
ALTER TABLE `scheduling_solver_jobs` DROP CONSTRAINT IF EXISTS `ck_job_target`;
ALTER TABLE `scheduling_solver_jobs`
  ADD CONSTRAINT `ck_job_target` CHECK (
    (job_type = 'auto_assign' AND schedule_id IS NOT NULL AND exam_period_id IS NULL AND model_key IS NULL)
    OR (job_type = 'exam_timetable' AND exam_period_id IS NOT NULL AND schedule_id IS NULL AND model_key IS NULL)
    OR (job_type = 'ai_training' AND model_key IS NOT NULL AND schedule_id IS NULL AND exam_period_id IS NULL)
  );
ALTER TABLE `scheduling_solver_jobs` DROP CONSTRAINT IF EXISTS `ck_job_settings`;
ALTER TABLE `scheduling_solver_jobs`
  ADD CONSTRAINT `ck_job_settings` CHECK (settings_json IS NULL OR JSON_VALID(settings_json));

-- [E] Special Classes & In-Term -------------------------------------------

-- (7)  A request can be returned to Staff with a comment, like a section.
-- (9)  The petition or memo, and the number of students of a petition
--      before their names are listed in scheduling_special_class_students.
-- (14) The same return category as a section.
ALTER TABLE `scheduling_special_classes`
  MODIFY `status` ENUM('draft','pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Approval state (returned = sent back to Staff to fix)',
  ADD COLUMN IF NOT EXISTS `student_count` SMALLINT UNSIGNED NULL COMMENT 'Students of a petition before their names are listed' AFTER `min_students`,
  ADD COLUMN IF NOT EXISTS `attachment_path` VARCHAR(255) NULL COMMENT 'Stored file of the petition or memo (path under storage/)' AFTER `reason`,
  ADD COLUMN IF NOT EXISTS `review_comment` VARCHAR(500) NULL COMMENT 'Academic Officer''s comment, required when returned' AFTER `decided_at`,
  ADD COLUMN IF NOT EXISTS `return_reason` ENUM('lab_split','hard_conflict','teacher_load','room','gap','other') NULL COMMENT 'Main reason for returning' AFTER `review_comment`;
ALTER TABLE `scheduling_special_classes` DROP CONSTRAINT IF EXISTS `ck_special_return`;
ALTER TABLE `scheduling_special_classes`
  ADD CONSTRAINT `ck_special_return` CHECK (status <> 'returned' OR (review_comment IS NOT NULL AND return_reason IS NOT NULL));

-- (11) Exam slots are 1.5 hours.
ALTER TABLE `scheduling_exam_periods`
  MODIFY `exam_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 90 COMMENT 'Length of each exam (one slot = 1.5 hours)';

-- [F] System & Integration ------------------------------------------------

-- (10) What the calendar feed includes, and the token's last 4 characters
--      so the link can be shown masked. Hash only (decided 8 Dec 2026):
--      the full link is shown once, right after Make link / Reset link.
ALTER TABLE `scheduling_calendar_tokens`
  ADD COLUMN IF NOT EXISTS `token_hint` CHAR(4) NOT NULL COMMENT 'Last 4 characters of the token, to show the link masked' AFTER `token_hash`,
  ADD COLUMN IF NOT EXISTS `include_substitute` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = feed includes classes the owner covers as a substitute' AFTER `token_hint`,
  ADD COLUMN IF NOT EXISTS `include_proctor` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = feed includes exams the owner proctors' AFTER `include_substitute`,
  ADD COLUMN IF NOT EXISTS `include_room_section` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = event titles show the room and section' AFTER `include_proctor`;
-- The check also refuses an empty hint when the server is not in strict mode.
ALTER TABLE `scheduling_calendar_tokens` DROP CONSTRAINT IF EXISTS `ck_token_hint`;
ALTER TABLE `scheduling_calendar_tokens`
  ADD CONSTRAINT `ck_token_hint` CHECK (CHAR_LENGTH(token_hint) = 4);

-- (12) AI models ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `scheduling_ai_models` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `model_key` ENUM('demand','teacher_match','return_risk','substitute') NOT NULL COMMENT 'Which of the four prediction models',
  `version` SMALLINT UNSIGNED NOT NULL COMMENT 'Version number, 1, 2, 3 … per model',
  `method` VARCHAR(60) NOT NULL COMMENT 'Learning method, e.g. Gradient boosting',
  `library` VARCHAR(40) NOT NULL DEFAULT 'scikit-learn' COMMENT 'Library that trained it',
  `data_range` VARCHAR(255) NOT NULL COMMENT 'What it learned from, e.g. 6 terms (AY 2023-2024 to AY 2025-2026)',
  `term_count` TINYINT UNSIGNED NOT NULL COMMENT 'Number of terms in the training data',
  `row_count` INT UNSIGNED NOT NULL COMMENT 'Training rows',
  `test_term` VARCHAR(60) NOT NULL COMMENT 'Term held out for the test, e.g. AY 2025-2026 · 2nd Semester (older terms may exist only in imported data)',
  `metric` ENUM('off_by','top3','auc') NOT NULL COMMENT 'off_by = average sections off (lower is better); top3 = % right person in the first three; auc = 0.5 is guessing',
  `score` DECIMAL(7,2) NOT NULL COMMENT 'Model score on the test term',
  `rule_score` DECIMAL(7,2) NOT NULL COMMENT 'Score of the simple rule the model must beat, same test term',
  `status` ENUM('active','candidate','previous','retired') NOT NULL DEFAULT 'candidate' COMMENT 'candidate = trained, waiting for the Super Admin; previous = roll back possible',
  `active_model` VARCHAR(20) AS (IF(`status` = 'active', `model_key`, NULL)) STORED COMMENT 'model_key while active (keeps one active version per model)',
  `training_job_id` INT UNSIGNED NULL COMMENT 'Training job that made this version',
  `trained_by` INT UNSIGNED NULL COMMENT 'Super Admin who started the training',
  `trained_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When training finished',
  `activated_by` INT UNSIGNED NULL COMMENT 'Super Admin who switched this version on',
  `activated_at` DATETIME NULL COMMENT 'When it was switched on',
  `file_path` VARCHAR(255) NOT NULL COMMENT 'Saved model file (path under storage/)',
  `test_results_json` LONGTEXT NULL COMMENT 'Test results per program or per measure, model against the rule (JSON document)',
  `drivers_json` LONGTEXT NULL COMMENT 'Share of the decisions per input, % (JSON document)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_model_version` (`model_key`, `version`),
  UNIQUE KEY `uq_ai_model_active` (`active_model`),
  CONSTRAINT `ck_ai_model_rows` CHECK (row_count > 0 AND term_count > 0),
  CONSTRAINT `ck_ai_model_activated` CHECK (status <> 'active' OR activated_at IS NOT NULL),
  CONSTRAINT `ck_ai_model_tests` CHECK (test_results_json IS NULL OR JSON_VALID(test_results_json)),
  CONSTRAINT `ck_ai_model_drivers` CHECK (drivers_json IS NULL OR JSON_VALID(drivers_json)),
  CONSTRAINT `fk_s_ai_models_training_job_id` FOREIGN KEY (`training_job_id`) REFERENCES `scheduling_solver_jobs` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_ai_models_trained_by` FOREIGN KEY (`trained_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_ai_models_activated_by` FOREIGN KEY (`activated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One row per trained version of an AI model. At most one active version per model; none active = model switched off.';

CREATE TABLE IF NOT EXISTS `scheduling_ai_predictions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Surrogate primary key',
  `model_id` INT UNSIGNED NOT NULL COMMENT 'Model version that made the prediction',
  `term_id` INT UNSIGNED NULL COMMENT 'Term the prediction is for',
  `target_type` ENUM('program','section_submission','schedule_entry','absence_meeting') NOT NULL COMMENT 'program = demand; section_submission = return risk; schedule_entry = teacher match; absence_meeting = substitute',
  `target_id` INT UNSIGNED NOT NULL COMMENT 'Id of the row in the table named by target_type (absence_meeting: scheduling_schedule_entry_meetings.id)',
  `target_date` DATE NULL COMMENT 'Class date (absence_meeting only)',
  `faculty_id` INT UNSIGNED NULL COMMENT 'Suggested teacher (teacher match and substitute)',
  `rank_no` TINYINT UNSIGNED NULL COMMENT 'Place in the suggestion list, 1 = best',
  `score` DECIMAL(7,2) NOT NULL COMMENT 'Predicted value: sections (demand), % match, or % chance of return',
  `range_low` DECIMAL(7,2) NULL COMMENT 'Low end of the likely range (demand)',
  `range_high` DECIMAL(7,2) NULL COMMENT 'High end of the likely range (demand)',
  `reasons_json` LONGTEXT NULL COMMENT 'Main reasons shown with the prediction (JSON document)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When predicted',
  PRIMARY KEY (`id`),
  KEY `ix_ai_prediction_target` (`target_type`, `target_id`),
  CONSTRAINT `ck_ai_prediction_range` CHECK (range_low IS NULL OR range_high IS NULL OR range_high >= range_low),
  CONSTRAINT `ck_ai_prediction_date` CHECK ((target_type = 'absence_meeting') = (target_date IS NOT NULL)),
  CONSTRAINT `ck_ai_prediction_reasons` CHECK (reasons_json IS NULL OR JSON_VALID(reasons_json)),
  CONSTRAINT `fk_s_ai_predictions_model_id` FOREIGN KEY (`model_id`) REFERENCES `scheduling_ai_models` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_ai_predictions_term_id` FOREIGN KEY (`term_id`) REFERENCES `scheduling_academic_terms` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_s_ai_predictions_faculty_id` FOREIGN KEY (`faculty_id`) REFERENCES `scheduling_faculty` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Predictions of the AI models, with their reasons. Remade when a new version is switched on.';

SET FOREIGN_KEY_CHECKS = 1;
