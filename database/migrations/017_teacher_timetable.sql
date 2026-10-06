-- ================================================================
-- 017_teacher_timetable.sql
-- TIMETABLE / SCHEDULING module: recurring weekly teaching slots.
--
-- One row = a weekly slot a teacher is booked for: weekday, time
-- range, room, and optionally the subject and class it belongs to.
--
-- teacher_id is NOT NULL on purpose: slots are teacher-centric (the
-- timetable answers "who is teaching when/where"). subject/class are
-- optional context; deleting them must not orphan slots.
--
-- The UNIQUE key prevents booking one teacher twice at the same
-- weekday/start time; duplicate attempts are caught as SQLSTATE 23000
-- by ScheduleController, like enrollments.
-- ================================================================

USE `student_management`;

CREATE TABLE IF NOT EXISTS `timetable_slots` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_id`  INT UNSIGNED NOT NULL,
  `subject_id`  INT UNSIGNED DEFAULT NULL,
  `class_id`    INT UNSIGNED DEFAULT NULL,
  `day_of_week` TINYINT UNSIGNED NOT NULL,               -- 1=Monday … 7=Sunday (ISO-8601)
  `start_time`  TIME NOT NULL,
  `end_time`    TIME NOT NULL,
  `room`        VARCHAR(60) DEFAULT NULL,
  `status`      ENUM('active','inactive') DEFAULT 'active',
  `created_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_timetable_slot` (`teacher_id`, `day_of_week`, `start_time`),
  KEY `idx_timetable_window` (`day_of_week`, `start_time`, `end_time`),
  KEY `fk_tt_subject` (`subject_id`),
  KEY `fk_tt_class` (`class_id`),
  CONSTRAINT `fk_tt_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tt_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tt_class`   FOREIGN KEY (`class_id`)   REFERENCES `classes`  (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
