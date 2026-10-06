-- ================================================================
-- 005_books_teacher_payments_transfers.sql
-- Adds the three remaining CORE MODULES from the architecture diagram:
--   BOOK STORAGE / SALE   (books + book_sales)
--   TEACHER PAYMENTS      (teacher_payments)
--   TRANSFER              (transfers — internal / incoming / outgoing)
-- Idempotent: safe to re-run on an existing install (IF NOT EXISTS).
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Books — library / book-store catalogue with live stock on hand.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `books` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title`          VARCHAR(150)   NOT NULL,
  `author`         VARCHAR(120)   DEFAULT NULL,
  `isbn`           VARCHAR(30)    DEFAULT NULL,
  `publisher`      VARCHAR(120)   DEFAULT NULL,
  `category`       VARCHAR(80)    DEFAULT NULL,        -- textbook, storybook, reference…
  `quantity`       INT UNSIGNED   NOT NULL DEFAULT 0,  -- stock on hand
  `purchase_price` DECIMAL(10,2)  NOT NULL DEFAULT 0.00, -- cost per copy
  `sale_price`     DECIMAL(10,2)  NOT NULL DEFAULT 0.00, -- selling price per copy
  `is_active`      TINYINT(1)     NOT NULL DEFAULT 1,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_books_lookup` (`title`, `author`, `category`),
  CONSTRAINT `fk_books_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Book sales — the bookstore till. Recording a sale atomically
-- decrements books.quantity (stock can never go negative).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `book_sales` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `book_id`    INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED DEFAULT NULL,               -- optional buyer
  `quantity`   INT UNSIGNED NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(10,2) NOT NULL,                  -- price copy at time of sale
  `amount`     DECIMAL(10,2) NOT NULL,                  -- quantity × unit_price
  `method`     ENUM('cash','bank_transfer','mobile_money','card') NOT NULL DEFAULT 'cash',
  `reference`  VARCHAR(80)  DEFAULT NULL,
  `receipt_no` VARCHAR(20)  DEFAULT NULL,               -- B-000123, filled after insert
  `sold_at`    DATETIME NOT NULL,
  `sold_by`    INT UNSIGNED DEFAULT NULL,
  `note`       VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_bs_book`    (`book_id`),
  INDEX `idx_bs_student` (`student_id`),
  CONSTRAINT `fk_bs_book`    FOREIGN KEY (`book_id`)    REFERENCES `books`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_bs_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bs_user`    FOREIGN KEY (`sold_by`)    REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Teacher payments — payroll ledger for teaching staff.
-- Records one payment per teacher per period (month/term).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `teacher_payments` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `type`        ENUM('payment','reversal') NOT NULL DEFAULT 'payment',
  `teacher_id`  INT UNSIGNED NOT NULL,
  `period`      VARCHAR(20) NOT NULL,                   -- e.g. 2026-08 or 2026/2027 - Term 1
  `amount`      DECIMAL(10,2) NOT NULL,
  `method`      ENUM('cash','bank_transfer','mobile_money','card') NOT NULL DEFAULT 'bank_transfer',
  `reference`   VARCHAR(80)  DEFAULT NULL,
  `paid_at`     DATETIME NOT NULL,
  `note`        VARCHAR(255) DEFAULT NULL,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_tp_teacher` (`teacher_id`, `period`),
  INDEX `idx_tp_paid_at` (`paid_at`),
  CONSTRAINT `fk_tp_teacher` FOREIGN KEY (`teacher_id`)  REFERENCES `teachers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tp_user`    FOREIGN KEY (`recorded_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Transfers — student movement record:
--   internal  → moving between classes (from_class → to_class)
--   incoming  → joining from another school (to_class)
--   outgoing  → leaving for another school (from_class → to_school)
-- Completing an internal/incoming transfer updates the student's class.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transfers` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`     INT UNSIGNED NOT NULL,
  `transfer_type`  ENUM('internal','incoming','outgoing') NOT NULL DEFAULT 'internal',
  `from_class_id`  INT UNSIGNED DEFAULT NULL,           -- NULL for incoming
  `to_class_id`    INT UNSIGNED DEFAULT NULL,           -- NULL for outgoing
  `from_school`    VARCHAR(120) DEFAULT NULL,           -- previous school (incoming)
  `to_school`      VARCHAR(120) DEFAULT NULL,           -- next school (outgoing)
  `reason`         VARCHAR(255) DEFAULT NULL,
  `transfer_date`  DATE NOT NULL,
  `certificate_no` VARCHAR(40)  DEFAULT NULL,
  `status`         ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  `recorded_by`    INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_tf_student` (`student_id`),
  INDEX `idx_tf_date`    (`transfer_date`),
  CONSTRAINT `fk_tf_student`  FOREIGN KEY (`student_id`)    REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tf_from`     FOREIGN KEY (`from_class_id`) REFERENCES `classes`(`id`)  ON DELETE SET NULL,
  CONSTRAINT `fk_tf_to`       FOREIGN KEY (`to_class_id`)   REFERENCES `classes`(`id`)  ON DELETE SET NULL,
  CONSTRAINT `fk_tf_user`     FOREIGN KEY (`recorded_by`)   REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

