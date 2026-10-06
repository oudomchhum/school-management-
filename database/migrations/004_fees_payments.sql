-- ================================================================
-- 004_fees_payments.sql
-- Fees & payments module:
--   fee_structures  → what a class is charged per year/term (fee items)
--   fee_discounts   → sibling / scholarship / staff-child reductions
--   fee_invoices    → one bill per student per year+term
--   fee_invoice_items → invoice line items (discounts are negative lines)
--   fee_payments    → append-only ledger (payments AND refunds);
--                     corrections are reversing entries, never deletes.
-- Idempotent: safe to re-run on an existing install (IF NOT EXISTS).
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Fee structures — catalogue of fee items per class/year/term.
-- class_id NULL = applies to every class (school-wide item).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fee_structures` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `class_id`       INT UNSIGNED DEFAULT NULL,
  `academic_year`  VARCHAR(20)  NOT NULL,
  `term`           VARCHAR(20)  NOT NULL,                   -- e.g. 'Term 1'
  `item_name`      VARCHAR(100) NOT NULL,                   -- Tuition, Transport, Exam fee...
  `amount`         DECIMAL(10,2) NOT NULL,
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_fs_lookup` (`academic_year`, `term`, `class_id`),
  CONSTRAINT `fk_fs_class` FOREIGN KEY (`class_id`)   REFERENCES `classes`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fs_user`  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Discounts — granted per student, optionally per term
-- (term NULL = applies to every term of that academic year).
-- percent and amount are mutually exclusive; both NULL = ignored.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fee_discounts` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`     INT UNSIGNED NOT NULL,
  `academic_year`  VARCHAR(20)  NOT NULL,
  `term`           VARCHAR(20)  DEFAULT NULL,
  `kind`           ENUM('sibling','scholarship','staff_child','other') NOT NULL DEFAULT 'other',
  `percent`        DECIMAL(5,2) DEFAULT NULL,               -- e.g. 10.00 = -10%
  `amount`         DECIMAL(10,2) DEFAULT NULL,              -- flat reduction
  `reason`         VARCHAR(255) DEFAULT NULL,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_fd_student` (`student_id`, `academic_year`),
  CONSTRAINT `fk_fd_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fd_user`    FOREIGN KEY (`created_by`)  REFERENCES `users`(`id`)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Invoices — one per student per academic year + term.
-- Totals/status are derived from items + payments, never stored
-- denormalized (no drift possible).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fee_invoices` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`     INT UNSIGNED NOT NULL,
  `academic_year`  VARCHAR(20)  NOT NULL,
  `term`           VARCHAR(20)  NOT NULL,
  `issue_date`     DATE NOT NULL,
  `due_date`       DATE NOT NULL,
  `note`           VARCHAR(255) DEFAULT NULL,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_invoice` (`student_id`, `academic_year`, `term`),
  INDEX `idx_invoice_period` (`academic_year`, `term`),
  CONSTRAINT `fk_inv_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_user`    FOREIGN KEY (`created_by`)  REFERENCES `users`(`id`)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Invoice line items — copies of fee_structures plus negative
-- discount lines, so a bill is a fully itemised, printable record.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fee_invoice_items` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_id`  INT UNSIGNED NOT NULL,
  `label`       VARCHAR(120) NOT NULL,
  `amount`      DECIMAL(10,2) NOT NULL,                     -- discounts are negative
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ii_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Payments ledger — APPEND-ONLY. 'payment' adds money, 'refund'
-- reverses it (recorded as its own row, never a DELETE/UPDATE).
-- receipt_no is the printable serial: R-000123.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fee_payments` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_id`  INT UNSIGNED NOT NULL,
  `student_id`  INT UNSIGNED NOT NULL,                      -- denormalized for fast lookups
  `type`        ENUM('payment','refund') NOT NULL DEFAULT 'payment',
  `amount`      DECIMAL(10,2) NOT NULL,
  `method`      ENUM('cash','bank_transfer','mobile_money','card') NOT NULL DEFAULT 'cash',
  `reference`   VARCHAR(80)  DEFAULT NULL,                  -- slip / transaction number
  `receipt_no`  VARCHAR(20)  NOT NULL,                      -- R-000123, filled after insert
  `paid_at`     DATETIME NOT NULL,
  `received_by` INT UNSIGNED DEFAULT NULL,                  -- users.id of the collector
  `note`        VARCHAR(255) DEFAULT NULL,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_fp_student` (`student_id`),
  INDEX `idx_fp_paid_at` (`paid_at`),
  INDEX `idx_fp_receipt` (`receipt_no`),
  CONSTRAINT `fk_fp_invoice` FOREIGN KEY (`invoice_id`)  REFERENCES `fee_invoices`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fp_student` FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_fp_user`    FOREIGN KEY (`received_by`) REFERENCES `users`(`id`)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
