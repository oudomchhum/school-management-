-- ================================================================
-- 011_school_payments.sql
-- Adds the SCHOOL PAYMENTS module — a flexible, non-fee money ledger.
-- Records payments made to the school office for any purpose
-- (e.g. "Computer Science course — Term 1 · $400"), completely independent
-- of the fee/invoice system. Append-only like fee_payments:
-- corrections are new 'refund' rows, never an UPDATE or DELETE.
-- Idempotent: safe to re-run on an existing install (IF NOT EXISTS).
-- ================================================================

USE `student_management`;

CREATE TABLE IF NOT EXISTS `school_payments` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`  INT UNSIGNED NOT NULL,
  `type`         ENUM('payment','refund') NOT NULL DEFAULT 'payment',
  `purpose`      VARCHAR(120) NOT NULL,                       -- e.g. "Computer Science course"
  `academic_year` VARCHAR(20) DEFAULT NULL,                       -- e.g. "2026/2027"
  `term`         VARCHAR(20) DEFAULT NULL,                       -- e.g. "Term 1"
  `amount`       DECIMAL(10,2) NOT NULL,
  `method`       ENUM('cash','bank_transfer','mobile_money','card') NOT NULL DEFAULT 'cash',
  `reference`    VARCHAR(80) DEFAULT NULL,
  `receipt_no`   VARCHAR(20) DEFAULT NULL,                       -- S-000001, filled after insert
  `paid_at`     DATETIME NOT NULL,
  `note`         VARCHAR(255) DEFAULT NULL,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `created_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_sp_student` (`student_id`),
  INDEX `idx_sp_paid_at` (`paid_at`),
  CONSTRAINT `fk_sp_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sp_user`    FOREIGN KEY (`recorded_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;