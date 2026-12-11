-- ================================================================
-- 032_registrar_permissions.sql
-- Front office (registrar) permission tightening, approved by the
-- school owner 2026-11-17: payroll (teacher_payments) and the
-- owner-level investor_report stay admin-only. The registrar keeps
-- fees / school_payments for fee collection.
-- ================================================================

USE `student_management`;

DELETE rp FROM `role_permissions` rp
JOIN `roles` r ON r.id = rp.role_id
JOIN `permissions` p ON p.id = rp.permission_id
WHERE r.slug = 'registrar'
  AND p.module_key IN ('teacher_payments', 'investor_report');
