-- ================================================================
-- 028_transfer_workflow.sql
-- Transfer approval chain (Priority 6): Pending → Approved → Completed,
-- with Cancelled reachable from either open state.
--
--   transfers.status ENUM gains 'approved'
--   approved_by / approved_at record WHO approved and WHEN
--
-- History stays intact: the transfers row itself keeps from/to/school/
-- reason forever, the student-class change happens only on completion,
-- and every transition is written to audit_logs by the controller.
-- ================================================================

USE `student_management`;

ALTER TABLE `transfers`
  MODIFY COLUMN `status` ENUM('pending','approved','completed','cancelled') NOT NULL DEFAULT 'pending';

ALTER TABLE `transfers`
  ADD COLUMN `approved_by` INT UNSIGNED NULL AFTER `status`,
  ADD COLUMN `approved_at` DATETIME NULL AFTER `approved_by`,
  ADD CONSTRAINT `fk_transfers_approved_by` FOREIGN KEY (`approved_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL;
