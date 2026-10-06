-- ================================================================
-- 003_parent_portal.sql
-- Parent/guardian portal: 'parent' role, parents linked to students
-- (many-to-many), and saved class-teacher remarks for report cards.
-- ================================================================

USE `student_management`;

ALTER TABLE `users`
  MODIFY `role` ENUM('admin','registrar','teacher','student','worker','parent') NOT NULL DEFAULT 'student';

ALTER TABLE `notifications`
  MODIFY `recipient_role` ENUM('admin','registrar','teacher','student','worker','parent') DEFAULT NULL;

-- ---------------------------------------------------------------
-- Parents / guardians (one optional login account each)
-- ---------------------------------------------------------------
CREATE TABLE `parents` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT UNSIGNED DEFAULT NULL,
  `full_name`  VARCHAR(120) NOT NULL,
  `phone`      VARCHAR(20)  DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_parents_user` (`user_id`),
  CONSTRAINT `fk_parents_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Parent ↔ child links (many-to-many: siblings, mother + father)
-- ---------------------------------------------------------------
CREATE TABLE `parent_student` (
  `parent_id`  INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`parent_id`, `student_id`),
  CONSTRAINT `fk_ps_parent`  FOREIGN KEY (`parent_id`)  REFERENCES `parents`(`id`)  ON DELETE CASCADE,
  CONSTRAINT `fk_ps_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Class-teacher remarks shown on printed report cards
-- ---------------------------------------------------------------
CREATE TABLE `report_remarks` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `term`       VARCHAR(20)  NOT NULL,
  `remark`     VARCHAR(500) DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_remark` (`student_id`, `term`),
  CONSTRAINT `fk_rr_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rr_user`    FOREIGN KEY (`updated_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
