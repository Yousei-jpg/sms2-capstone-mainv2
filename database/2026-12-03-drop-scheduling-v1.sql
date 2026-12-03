-- Class Schedule rebuild: remove the v1 tables (33) on databases that still have them.
-- Safe on a fresh database (IF EXISTS). Back up the database before running it on HostForge.
-- No other module reads these tables. activity_logs is kept as the audit history.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `calendar_integration_events`;
DROP TABLE IF EXISTS `calendar_integration_history`;
DROP TABLE IF EXISTS `calendar_integrations`;
DROP TABLE IF EXISTS `conflict_results`;
DROP TABLE IF EXISTS `exam_schedules`;
DROP TABLE IF EXISTS `exam_timetable_batches`;
DROP TABLE IF EXISTS `exam_timetable_history`;
DROP TABLE IF EXISTS `exam_timetable_shares`;
DROP TABLE IF EXISTS `room_assignment_history`;
DROP TABLE IF EXISTS `room_facilities`;
DROP TABLE IF EXISTS `rooms`;
DROP TABLE IF EXISTS `schedule_clone_batch_entries`;
DROP TABLE IF EXISTS `schedule_clone_batches`;
DROP TABLE IF EXISTS `schedule_clone_history`;
DROP TABLE IF EXISTS `schedule_entries`;
DROP TABLE IF EXISTS `scheduling_notifications`;
DROP TABLE IF EXISTS `section_subjects`;
DROP TABLE IF EXISTS `sections`;
DROP TABLE IF EXISTS `special_class_history`;
DROP TABLE IF EXISTS `special_class_students`;
DROP TABLE IF EXISTS `special_classes`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `substitute_assignment_history`;
DROP TABLE IF EXISTS `substitute_assignments`;
DROP TABLE IF EXISTS `teacher_availability`;
DROP TABLE IF EXISTS `teacher_subject_qualifications`;
DROP TABLE IF EXISTS `teachers`;
DROP TABLE IF EXISTS `time_block_history`;
DROP TABLE IF EXISTS `time_block_set_items`;
DROP TABLE IF EXISTS `time_block_sets`;
DROP TABLE IF EXISTS `time_blocks`;
DROP TABLE IF EXISTS `validation_run_records`;
DROP TABLE IF EXISTS `validation_runs`;
SET FOREIGN_KEY_CHECKS = 1;
