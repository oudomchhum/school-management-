-- ================================================================
-- 036_registrar_money_removal.sql
-- Money handling made exclusive, approved by the school owner
-- 2026-11-17: fee collection now belongs only to the Finance
-- (cashier) role and verification/payroll to the Accountant role.
-- The front office (registrar) loses fees, school_payments and
-- transfers; it keeps student information, staff attendance and
-- the book store.
-- ================================================================

USE `student_management`;

DELETE rp FROM `role_permissions` rp
JOIN `roles` r ON r.id = rp.role_id
JOIN `permissions` p ON p.id = rp.permission_id
WHERE r.slug = 'registrar'
  AND p.module_key IN ('fees', 'school_payments', 'transfers');
