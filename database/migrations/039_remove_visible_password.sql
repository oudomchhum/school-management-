-- ================================================================
-- 039_remove_visible_password.sql
-- Security fix, 2026-12-11: plain-text passwords are no longer
-- stored. The visible_password column held readable passwords
-- next to the bcrypt hashes; clear it. Forgotten passwords are
-- handled by admin reset from now on. The column itself can be
-- dropped manually once this has run everywhere:
--   ALTER TABLE `users` DROP COLUMN `visible_password`;
-- ================================================================

USE `student_management`;

UPDATE `users` SET `visible_password` = NULL WHERE `visible_password` IS NOT NULL;
