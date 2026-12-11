-- ================================================================
-- 030_sms_controls.sql
-- SMS governance seeds (Priority 8): configurable notification rules
-- and a daily spend guard. The sms_logs table (migration 024) already
-- records every attempt; these settings decide WHAT may send and HOW
-- MUCH per day.
--
--   sms_daily_limit            max SMS rows with status='sent' per day;
--                              0 or empty = unlimited
--   notify_absence_sms         '1'/'0' — SMS on student absence
--   notify_low_attendance_sms  '1'/'0' — SMS when attendance is low
--   notify_fees_reminder_sms   '1'/'0' — SMS fee reminders
--
-- INSERT IGNORE so an administrator's edited values are never reset.
-- ================================================================

USE `student_management`;

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
  ('sms_daily_limit',           '', 'Max SMS per calendar day (0/empty = unlimited)'),
  ('notify_absence_sms',        '1', 'Send an SMS to student/parents on absence (1 = yes, 0 = no)'),
  ('notify_low_attendance_sms', '1', 'Send an SMS when a student''s attendance rate is low (1 = yes, 0 = no)'),
  ('notify_fees_reminder_sms',  '1', 'Send SMS fee reminders (1 = yes, 0 = no)');
