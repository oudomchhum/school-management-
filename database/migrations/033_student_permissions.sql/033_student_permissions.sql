-- ================================================================
-- 033_student_permissions.sql
-- Student portal trimmed by the school owner 2026-11-17: students
-- see only their own attendance, grades and payments (fees +
-- school_payments), plus the dashboard landing page and their
-- profile (needed for the first-login password change). Reports
-- and notifications are removed for the student role. The parent
-- role is intentionally left unchanged.
-- ================================================================

USE `student_management`;

DELETE rp FROM `role_permissions` rp
JOIN `roles` r ON r.id = rp.role_id
JOIN `permissions` p ON p.id = rp.permission_id
WHERE r.slug = 'student'
  AND p.module_key IN ('reports', 'notifications');
