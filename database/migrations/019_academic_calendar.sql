-- ================================================================
-- 019_academic_calendar.sql
-- Academic calendar entities: years, semesters/terms, departments,
-- rooms.
--
-- Before these were free-text VARCHARs scattered across tables
-- (students.academic_year, enrollments.academic_year, grades.term,
-- teachers.department, timetable_slots.room). They stay free-text at
-- rest for compatibility, but each gains an optional FK link to a
-- catalogue row, and the catalogue is backfilled from live data so
-- dropdowns become DB-driven immediately.
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Academic years ("2026/2027")
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `academic_years` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(20)  NOT NULL,
  `start_date` DATE NULL,
  `end_date`   DATE NULL,
  `is_current` TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_academic_years_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Backfill from every year already referenced anywhere.
INSERT IGNORE INTO `academic_years` (`name`)
SELECT DISTINCT t.year FROM (
    SELECT academic_year AS year FROM enrollments   WHERE academic_year IS NOT NULL AND academic_year <> ''
    UNION
    SELECT academic_year FROM students              WHERE academic_year IS NOT NULL AND academic_year <> ''
) t;

-- Make the "current" pair (e.g. 2026/2027) explicit so the app can
-- highlight it; every other year stays is_current = 0.
UPDATE `academic_years`
SET `is_current` = 1
WHERE `name` = CONCAT(YEAR(CURDATE()), '/', YEAR(CURDATE()) + 1);

-- ---------------------------------------------------------------
-- Semesters / terms per academic year ("Term 1", "Semester 1"…)
--
-- Historical term strings look like "2026/2027 - Term 1": the label
-- after " - " is the semester name. Seed Term 1..3 for each known
-- year — schools can rename/add rows freely afterwards.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `semesters` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `academic_year_id` INT UNSIGNED NOT NULL,
  `name`             VARCHAR(40)  NOT NULL,
  `start_date`       DATE NULL,
  `end_date`         DATE NULL,
  `is_current`       TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_semesters_year_name` (`academic_year_id`, `name`),
  CONSTRAINT `fk_semesters_year` FOREIGN KEY (`academic_year_id`)
    REFERENCES `academic_years` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `semesters` (`academic_year_id`, `name`)
SELECT ay.id, s.name
FROM academic_years ay
CROSS JOIN (SELECT 'Term 1' AS name UNION SELECT 'Term 2' UNION SELECT 'Term 3') s;

-- ---------------------------------------------------------------
-- Departments (backfilled from teachers.department free text)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `departments` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(100) NOT NULL,
  `code`            VARCHAR(20)  NULL,
  `head_teacher_id` INT UNSIGNED NULL,
  `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_departments_name` (`name`),
  KEY `idx_departments_head` (`head_teacher_id`),
  CONSTRAINT `fk_departments_head` FOREIGN KEY (`head_teacher_id`)
    REFERENCES `teachers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `departments` (`name`)
SELECT DISTINCT t.dept FROM (
    SELECT department AS dept FROM teachers WHERE department IS NOT NULL AND department <> ''
) t;

ALTER TABLE `teachers`
  ADD COLUMN `department_id` INT UNSIGNED NULL AFTER `department`,
  ADD KEY `idx_teachers_department` (`department_id`),
  ADD CONSTRAINT `fk_teachers_department` FOREIGN KEY (`department_id`)
    REFERENCES `departments` (`id`) ON DELETE SET NULL;

UPDATE teachers te
JOIN departments d ON d.name = te.department
SET te.department_id = d.id
WHERE te.department IS NOT NULL AND te.department <> '' AND te.department_id IS NULL;

-- ---------------------------------------------------------------
-- Rooms (backfilled from timetable_slots.room free text)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rooms` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(60)  NOT NULL,
  `building`   VARCHAR(60)  NULL,
  `capacity`   SMALLINT UNSIGNED NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `rooms` (`name`)
SELECT DISTINCT t.room FROM (
    SELECT room AS room FROM timetable_slots WHERE room IS NOT NULL AND room <> ''
) t;
