-- ================================================================
-- 027_timetable_integrity.sql
-- Stronger timetable relationships (Priority 5):
--
--   1. Legacy slots that name a subject without a class adopt the
--      subject's home class, so a slot always identifies WHO it is
--      taught to whenever it says WHAT is taught.
--   2. teacher_schedules.academic_year_id links each slot to the
--      academic_years catalogue (migration 019). Nullable so old
--      rows survive; backfilled from the flagged current year.
--
-- Going forward ScheduleController REQUIRES a subject and a class
-- on every slot (see app/Controllers/ScheduleController.php) and
-- stamps academic_year_id automatically when omitted.
-- ================================================================

USE `student_management`;

-- 1) Slots with a subject but no class inherit the subject's home class.
UPDATE `teacher_schedules` sch
JOIN `subjects` sub ON sub.id = sch.subject_id
SET sch.class_id = sub.class_id
WHERE sch.class_id IS NULL AND sub.class_id IS NOT NULL;

-- 2) Academic year link (nullable — recurring weekly slots outlive terms).
ALTER TABLE `teacher_schedules`
  ADD COLUMN `academic_year_id` INT UNSIGNED NULL AFTER `class_id`,
  ADD KEY `idx_schedules_year` (`academic_year_id`),
  ADD CONSTRAINT `fk_schedules_year` FOREIGN KEY (`academic_year_id`)
    REFERENCES `academic_years` (`id`) ON DELETE SET NULL;

-- 3) Backfill: every existing slot belongs to the school's current year.
UPDATE `teacher_schedules` sch
JOIN `academic_years` ay ON ay.is_current = 1
SET sch.academic_year_id = ay.id
WHERE sch.academic_year_id IS NULL;
