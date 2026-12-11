-- ================================================================
-- 025_session_class_slot.sql
-- Timetable-driven registers: an attendance session now records
-- WHICH class it was taught for and WHEN (the slot's time range),
-- so one subject can hold separate registers per class per day.
--
--   attendance_sessions gains:
--     class_id     the class the lesson was taught to (nullable —
--                  general/whole-school registers keep NULL)
--     start_time /
--     end_time     the timetable slot's period, copied on save
--
-- The UNIQUE key widens from (date, year, subject) to
-- (date, year, subject, class) using a generated class_key column
-- (COALESCE(class_id,0)) — same pattern as subject_key in 021 —
-- because MySQL treats NULLs as distinct in unique indexes.
--
-- Backfill: existing sessions inherit the subject's home class.
-- Times stay NULL for legacy rows; they are only captured going
-- forward when a register is opened from the timetable.
-- ================================================================

USE `student_management`;

ALTER TABLE `attendance_sessions`
  ADD COLUMN `class_id` INT UNSIGNED NULL AFTER `subject_id`,
  ADD COLUMN `start_time` TIME NULL AFTER `session_date`,
  ADD COLUMN `end_time` TIME NULL AFTER `start_time`;

-- Generated column so the UNIQUE key can cover NULL classes.
ALTER TABLE `attendance_sessions`
  ADD COLUMN `class_key` INT UNSIGNED GENERATED ALWAYS AS (COALESCE(`class_id`, 0)) VIRTUAL AFTER `subject_key`;

ALTER TABLE `attendance_sessions`
  DROP KEY `uq_session`,
  ADD UNIQUE KEY `uq_session` (`session_date`, `academic_year`, `subject_key`, `class_key`),
  ADD KEY `idx_sessions_class` (`class_id`, `session_date`);

-- Legacy sessions: adopt the subject's default class where it has one.
UPDATE `attendance_sessions` s
JOIN `subjects` sub ON sub.id = s.subject_id
SET s.class_id = sub.class_id
WHERE s.class_id IS NULL AND sub.class_id IS NOT NULL;

ALTER TABLE `attendance_sessions`
  ADD CONSTRAINT `fk_sessions_class` FOREIGN KEY (`class_id`)
    REFERENCES `classes` (`id`) ON DELETE SET NULL;
