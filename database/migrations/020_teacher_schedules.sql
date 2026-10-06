-- ================================================================
-- 020_teacher_schedules.sql
-- Rename timetable_slots → teacher_schedules so the table name says
-- what it is (recurring weekly slots a teacher is booked for), and
-- link slots to the new rooms catalogue.
--
-- RENAME preserves every row, index and FK; the Schedule model is
-- updated in the same change set, so nothing else references the old
-- name afterwards.
-- ================================================================

USE `student_management`;

RENAME TABLE `timetable_slots` TO `teacher_schedules`;

-- Optional structured room reference alongside the free-text label.
ALTER TABLE `teacher_schedules`
  ADD COLUMN `room_id` INT UNSIGNED NULL AFTER `room`,
  ADD KEY `fk_ts_room` (`room_id`),
  ADD CONSTRAINT `fk_ts_room` FOREIGN KEY (`room_id`)
    REFERENCES `rooms` (`id`) ON DELETE SET NULL;

UPDATE teacher_schedules ts
JOIN rooms r ON r.name = ts.room
SET ts.room_id = r.id
WHERE ts.room IS NOT NULL AND ts.room <> '' AND ts.room_id IS NULL;
