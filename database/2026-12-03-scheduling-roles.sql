-- Class Schedule roles and module access.
-- Roles from the design: Super Admin (superadmin), Admin (sms_admin), Staff (staff),
-- Academic Officer (academic_officer), Faculty Member (faculty).
-- What each role may do inside Class Schedule is checked per page and action in code.
-- Keep database/seed_accounts.php in step: it rebuilds role_permissions from its own list.
INSERT INTO `roles` (`role_key`, `label`, `description`, `is_system`) VALUES
  ('sms_admin', 'Admin', 'Operational administrator access', 1),
  ('academic_officer', 'Academic Officer', 'Reviews, approves and publishes class schedules', 1),
  ('staff', 'Staff', 'Encodes class schedule drafts', 1),
  ('faculty', 'Faculty Member', 'Own teaching schedule and availability', 1)
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`), `description` = VALUES(`description`);

INSERT INTO `role_permissions` (`role_key`, `module_key`, `granted`) VALUES
  ('superadmin', 'scheduling', 1),
  ('sms_admin', 'scheduling', 1),
  ('academic_officer', 'scheduling', 1),
  ('academic_officer', 'enrollment', 1),
  ('academic_officer', 'curriculum', 1),
  ('staff', 'scheduling', 1),
  ('faculty', 'scheduling', 1)
ON DUPLICATE KEY UPDATE `granted` = 1;
