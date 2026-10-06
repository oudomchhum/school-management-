-- ================================================================
-- 012_investor_role.sql
-- Adds the INVESTOR role — a read-only stakeholder account that can see
-- the investor dashboard (public/dashboard.php) and the Investor Report
-- (public/investor_report.php) but none of the operational modules.
--
-- Two ENUMs grow by one member:
--   users.role                 -> ... , 'investor'
--   notifications.recipient_role -> ... , 'investor'  (broadcast target)
--
-- Idempotent: ALTER ... MODIFY with the same definition is a no-op
-- warning on MySQL, and the migration runner records it after success.
-- ================================================================

USE `student_management`;

ALTER TABLE `users`
  MODIFY `role` ENUM('admin','registrar','teacher','student','worker','parent','investor') NOT NULL DEFAULT 'student';

ALTER TABLE `notifications`
  MODIFY `recipient_role` ENUM('admin','registrar','teacher','student','worker','parent','investor') DEFAULT NULL;
