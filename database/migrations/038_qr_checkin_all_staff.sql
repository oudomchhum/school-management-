-- ================================================================
-- 038_qr_checkin_all_staff.sql
-- Owner's rule, 2026-11-17: EVERY staff user must check in and
-- out by QR scan — except the superadmin (admin), investor,
-- student and parent roles, which are exempt.
-- Teacher, worker and registrar already hold 'qr_checkin'
-- (migration 031). This grants it to the two remaining staff
-- roles: accountant and finance.
-- Note: an account also needs a linked staff (worker) record for
-- the scan to save attendance — create it under Workers and link
-- the login, the same as for the registrar.
-- ================================================================

USE `student_management`;

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
WHERE p.module_key = 'qr_checkin'
  AND r.slug IN ('accountant', 'finance');
