-- ================================================================
-- 034_accountant_role.sql
-- New Accountant role, approved by the school owner 2026-11-17.
-- Finance oversight: verifies fee collection (fees, school
-- payments, transfers), runs payroll (teacher_payments) and
-- prepares reports incl. the investor report. The accountant does
-- NOT register students, enter grades, manage users or change
-- system settings.
-- ================================================================

USE `student_management`;

INSERT INTO `roles` (`slug`, `label`, `is_active`, `sort_order`)
VALUES ('accountant', 'Accountant', 1, 8)
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`), `is_active` = 1;

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p
  ON p.module_key IN ('dashboard', 'reports', 'investor_report', 'fees',
                      'school_payments', 'transfers', 'teacher_payments',
                      'notifications', 'profile')
WHERE r.slug = 'accountant';
