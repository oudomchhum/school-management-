-- ================================================================
-- 035_finance_role.sql
-- New Finance (cashier) role, approved by the school owner
-- 2026-11-17. Day-to-day money collection only: fees, school
-- payments and transfers. Payroll (teacher_payments) and the
-- investor report stay with the accountant and admin; student
-- registration and grades stay with the front office / teachers.
-- ================================================================

USE `student_management`;

INSERT INTO `roles` (`slug`, `label`, `is_active`, `sort_order`)
VALUES ('finance', 'Finance', 1, 9)
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`), `is_active` = 1;

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p
  ON p.module_key IN ('dashboard', 'fees', 'school_payments', 'transfers',
                      'notifications', 'profile')
WHERE r.slug = 'finance';
