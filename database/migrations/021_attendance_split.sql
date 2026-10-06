-- ================================================================
-- 021_attendance_split.sql
-- Split attendance into its three real-world concerns:
--
--   attendance_sessions   one row per taught lesson/register
--                         (subject + date + academic year)
--   attendance            per-student marks, now linked to a session
--   teacher_attendance    staff check-in/out for teachers
--   worker_attendance     staff check-in/out for non-teaching staff
--
-- Legacy rows keep working: attendance.session_id is nullable and
-- backfilled from existing (subject_id, date) pairs. The generated
-- subject_key column (COALESCE(subject_id,0)) lets the UNIQUE key
-- cover general day registers too, because MySQL treats NULLs as
-- distinct in unique indexes.
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Register sessions
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance_sessions` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_id`    INT UNSIGNED NULL,
  `session_date`  DATE         NOT NULL,
  `academic_year` VARCHAR(20)  NOT NULL,
  `taken_by`      INT UNSIGNED NULL,
  `note`          VARCHAR(255) NULL,
  `subject_key`   INT UNSIGNED GENERATED ALWAYS AS (COALESCE(`subject_id`, 0)) VIRTUAL,
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_session` (`session_date`, `academic_year`, `subject_key`),
  KEY `idx_sessions_subject` (`subject_id`, `session_date`),
  CONSTRAINT `fk_sessions_subject` FOREIGN KEY (`subject_id`)
    REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sessions_taken_by` FOREIGN KEY (`taken_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Student marks: link to their session (nullable for legacy rows)
-- ---------------------------------------------------------------
ALTER TABLE `attendance`
  ADD COLUMN `session_id` INT UNSIGNED NULL AFTER `student_id`,
  ADD KEY `idx_attendance_session` (`session_id`),
  ADD CONSTRAINT `fk_attendance_session` FOREIGN KEY (`session_id`)
    REFERENCES `attendance_sessions` (`id`) ON DELETE SET NULL;

-- Backfill: one session per existing (subject, date) combination.
-- The academic year is derived from the students' enrollments where
-- possible ("legacy" is only a last-resort label for orphan marks).
INSERT IGNORE INTO `attendance_sessions` (`subject_id`, `session_date`, `academic_year`, `taken_by`)
SELECT a.subject_id, a.attendance_date,
       COALESCE(MIN(e.academic_year), 'legacy'), MIN(a.recorded_by)
FROM attendance a
LEFT JOIN enrollments e
       ON e.student_id = a.student_id AND e.subject_id = a.subject_id
GROUP BY a.subject_id, a.attendance_date;

UPDATE attendance a
JOIN attendance_sessions s
  ON s.subject_key = COALESCE(a.subject_id, 0)
 AND s.session_date = a.attendance_date
SET a.session_id = s.id
WHERE a.session_id IS NULL;

-- ---------------------------------------------------------------
-- Staff attendance (teachers)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `teacher_attendance` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_id` INT UNSIGNED NOT NULL,
  `att_date`   DATE NOT NULL,
  `status`     ENUM('present','absent','late','excused','leave') NOT NULL DEFAULT 'present',
  `check_in`   TIME NULL,
  `check_out`  TIME NULL,
  `remarks`    VARCHAR(255) NULL,
  `recorded_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teacher_attendance_day` (`teacher_id`, `att_date`),
  KEY `idx_ta_date` (`att_date`),
  CONSTRAINT `fk_ta_teacher` FOREIGN KEY (`teacher_id`)
    REFERENCES `teachers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ta_recorded_by` FOREIGN KEY (`recorded_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- Staff attendance (non-teaching workers)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `worker_attendance` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `worker_id`  INT UNSIGNED NOT NULL,
  `att_date`   DATE NOT NULL,
  `status`     ENUM('present','absent','late','excused','leave') NOT NULL DEFAULT 'present',
  `check_in`   TIME NULL,
  `check_out`  TIME NULL,
  `remarks`    VARCHAR(255) NULL,
  `recorded_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_worker_attendance_day` (`worker_id`, `att_date`),
  KEY `idx_wa_date` (`att_date`),
  CONSTRAINT `fk_wa_worker` FOREIGN KEY (`worker_id`)
    REFERENCES `workers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wa_recorded_by` FOREIGN KEY (`recorded_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
