-- ================================================================
-- 031_qr_checkin.sql
-- QR self check-in / check-out for teachers & workers.
--
-- Adds one RBAC module, 'qr_checkin', and grants it to the roles
-- that scan the code (teacher, worker) plus the office roles that
-- supervise attendance (registrar; admin already holds '*').
-- No new tables: marks land in teacher_attendance /
-- worker_attendance (migration 021) via the StaffAttendance model,
-- and the shared scan token lives in storage/qr_token.txt, managed
-- from public/qr_code.php (gated by the existing 'staff_attendance'
-- module).
-- ================================================================

USE `student_management`;

INSERT IGNORE INTO `permissions` (`module_key`, `label`) VALUES
  ('qr_checkin', 'QR Check-In');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
WHERE p.module_key = 'qr_checkin'
  AND r.slug IN ('admin', 'registrar', 'teacher', 'worker');
