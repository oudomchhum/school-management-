-- ================================================================
-- 002_link_accounts.sql
-- Links login accounts (users) to the people they belong to, so
-- views can be scoped: students see their own data, teachers see
-- their own subjects. One account maps to at most one person.
-- ================================================================

USE `student_management`;

ALTER TABLE `students`
  ADD COLUMN `user_id` INT UNSIGNED DEFAULT NULL AFTER `id`,
  ADD UNIQUE KEY `uq_students_user` (`user_id`),
  ADD CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL;

ALTER TABLE `teachers`
  ADD COLUMN `user_id` INT UNSIGNED DEFAULT NULL AFTER `id`,
  ADD UNIQUE KEY `uq_teachers_user` (`user_id`),
  ADD CONSTRAINT `fk_teachers_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL;
