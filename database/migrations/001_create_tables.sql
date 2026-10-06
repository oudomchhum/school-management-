-- ================================================================
-- 001_create_tables.sql
-- Full schema for the School Management System.
-- Layers: users/auth → people (students/teachers/workers) →
--         academic (classes/subjects/enrollments) →
--         attendance & grades → notifications → audit logs.
-- Includes seed data for the default admin user.
-- ================================================================

CREATE DATABASE IF NOT EXISTS `student_management`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `student_management`;

-- ---------------------------------------------------------------
-- Users — authentication + role for the authorization layer.
-- role: admin | registrar | teacher | student | worker
-- ---------------------------------------------------------------
CREATE TABLE `users` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username`      VARCHAR(60)  NOT NULL UNIQUE,
  `email`         VARCHAR(120) NOT NULL UNIQUE,
  `password`      VARCHAR(255) NOT NULL,                                  -- bcrypt hash
  `role`          ENUM('admin','registrar','teacher','student','worker') NOT NULL DEFAULT 'student',
  `full_name`     VARCHAR(120) DEFAULT NULL,
  `is_active`     TINYINT(1)    NOT NULL DEFAULT 1,
  `last_login_at` DATETIME      DEFAULT NULL,
  `last_activity` DATETIME      DEFAULT NULL,
  `login_failures` INT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`  DATETIME      DEFAULT NULL,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Teachers / Lecturers
-- (before classes: classes.teacher_id references this table)
-- ---------------------------------------------------------------
CREATE TABLE `teachers` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `staff_number`   VARCHAR(40)  NOT NULL UNIQUE,
  `full_name`      VARCHAR(120) NOT NULL,
  `email`          VARCHAR(120) DEFAULT NULL UNIQUE,
  `phone`          VARCHAR(20)  DEFAULT NULL,
  `department`     VARCHAR(100) DEFAULT NULL,
  `specialization` VARCHAR(100) DEFAULT NULL,
  `status`         ENUM('active','inactive') DEFAULT 'active',
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Workers (non-teaching staff)
-- ---------------------------------------------------------------
CREATE TABLE `workers` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` VARCHAR(40)  NOT NULL UNIQUE,
  `full_name`   VARCHAR(120) NOT NULL,
  `email`       VARCHAR(120) DEFAULT NULL UNIQUE,
  `phone`       VARCHAR(20)  DEFAULT NULL,
  `department`  VARCHAR(100) DEFAULT NULL,
  `designation` VARCHAR(100) DEFAULT NULL,
  `status`      ENUM('active','inactive') DEFAULT 'active',
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Classes / Courses
-- ---------------------------------------------------------------
CREATE TABLE `classes` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`        VARCHAR(20)  NOT NULL UNIQUE,
  `name`        VARCHAR(120) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `teacher_id`  INT UNSIGNED DEFAULT NULL,
  `status`      ENUM('active','inactive') DEFAULT 'active',
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Students (after classes: students.class_id references classes)
-- ---------------------------------------------------------------
CREATE TABLE `students` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `reg_number`    VARCHAR(40)  NOT NULL UNIQUE,
  `full_name`     VARCHAR(120) NOT NULL,
  `email`         VARCHAR(120) DEFAULT NULL,
  `phone`         VARCHAR(20)  DEFAULT NULL,
  `course`        VARCHAR(100) DEFAULT NULL,
  `year_of_study` VARCHAR(20)  DEFAULT NULL,
  `academic_year` VARCHAR(20)  DEFAULT NULL,
  `class_id`      INT UNSIGNED DEFAULT NULL,
  `status`        ENUM('active','inactive','graduated') DEFAULT 'active',
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_students_class` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Subjects — the academic catalogue taught in classes
-- ---------------------------------------------------------------
CREATE TABLE `subjects` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`       VARCHAR(20)  NOT NULL UNIQUE,
  `name`       VARCHAR(120) NOT NULL,
  `class_id`   INT UNSIGNED DEFAULT NULL,
  `teacher_id` INT UNSIGNED DEFAULT NULL,
  `credits`    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `status`     ENUM('active','inactive') DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_subjects_class`   FOREIGN KEY (`class_id`)   REFERENCES `classes`(`id`)   ON DELETE SET NULL,
  CONSTRAINT `fk_subjects_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Enrollments — which student takes which subject in which year
-- ---------------------------------------------------------------
CREATE TABLE `enrollments` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`    INT UNSIGNED NOT NULL,
  `subject_id`    INT UNSIGNED NOT NULL,
  `academic_year` VARCHAR(20)  NOT NULL,
  `status`        ENUM('enrolled','dropped','completed') DEFAULT 'enrolled',
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_enrollment` (`student_id`, `subject_id`, `academic_year`),
  CONSTRAINT `fk_enroll_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_enroll_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Attendance — daily per-subject register
-- ---------------------------------------------------------------
CREATE TABLE `attendance` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`     INT UNSIGNED NOT NULL,
  `subject_id`     INT UNSIGNED DEFAULT NULL,           -- NULL = general/day attendance
  `attendance_date` DATE NOT NULL,
  `status`         ENUM('present','absent','late','excused') NOT NULL DEFAULT 'present',
  `remarks`        VARCHAR(255) DEFAULT NULL,
  `recorded_by`    INT UNSIGNED DEFAULT NULL,           -- users.id
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_attendance` (`student_id`, `subject_id`, `attendance_date`),
  INDEX `idx_attendance_date` (`attendance_date`),
  CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_subject` FOREIGN KEY (`subject_id`)  REFERENCES `subjects`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_att_user`    FOREIGN KEY (`recorded_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Grades — scores per assessment; letter/GPA derived in GradeService
-- ---------------------------------------------------------------
CREATE TABLE `grades` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id`  INT UNSIGNED NOT NULL,
  `subject_id`  INT UNSIGNED NOT NULL,
  `term`        VARCHAR(20)  NOT NULL,                  -- e.g. 2025/2026 - Term 1
  `assessment`  VARCHAR(60)  NOT NULL DEFAULT 'exam',   -- exam | assignment | quiz | project
  `score`       DECIMAL(5,2) NOT NULL,
  `max_score`   DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  `remarks`     VARCHAR(255) DEFAULT NULL,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_grades_lookup` (`student_id`, `subject_id`, `term`),
  CONSTRAINT `fk_grade_student` FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_grade_subject` FOREIGN KEY (`subject_id`)  REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_grade_user`    FOREIGN KEY (`recorded_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Notifications — to a single user or broadcast to a whole role
-- ---------------------------------------------------------------
CREATE TABLE `notifications` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `recipient_id`   INT UNSIGNED DEFAULT NULL,            -- NULL + recipient_role set = broadcast
  `recipient_role` ENUM('admin','registrar','teacher','student','worker') DEFAULT NULL,
  `title`          VARCHAR(150) NOT NULL,
  `message`        TEXT NOT NULL,
  `type`           ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
  `is_read`        TINYINT(1) NOT NULL DEFAULT 0,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_notif_recipient` (`recipient_id`, `is_read`),
  CONSTRAINT `fk_notif_user`   FOREIGN KEY (`recipient_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_author` FOREIGN KEY (`created_by`)  REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Audit log — who did what, when, from where (append-only)
-- ---------------------------------------------------------------
CREATE TABLE `audit_logs` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT UNSIGNED DEFAULT NULL,
  `username`   VARCHAR(60)  DEFAULT NULL,                -- denormalized: survives user deletion
  `action`     VARCHAR(60)  NOT NULL,                    -- login, create, update, delete, backup, export...
  `entity`     VARCHAR(60)  NOT NULL,                    -- student, grade, attendance, backup...
  `entity_id`  INT UNSIGNED DEFAULT NULL,
  `details`    TEXT         DEFAULT NULL,
  `ip_address` VARCHAR(45)  DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_created` (`created_at`),
  INDEX `idx_audit_entity` (`entity`, `entity_id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ================================================================
-- Seed: default admin user
--   username:  admin
--   password:  admin123
--   email:     admin@school.com
-- The bcrypt hash below is for "admin123" (cost 12).
-- ================================================================
INSERT INTO `users` (`username`, `email`, `password`, `role`, `full_name`, `must_change_password`)
VALUES (
  'admin',
  'admin@school.com',
  '$2y$12$nhqHxSI6ZtFpHlMfqvdc/.WfDCJZR7Xcqm1ftmVa9VcS9fTPUG9.q',  -- "admin123"
  'admin',
  'System Administrator',
  1  -- must change password on first login
);
