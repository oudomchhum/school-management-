-- ================================================================
-- 026_grades_created_at.sql
-- Monthly grade reporting groups marks by when they were ENTERED.
--
-- grades already carries `created_at` / `updated_at` from the base
-- schema (001_create_tables.sql) — every mark is stamped on insert,
-- so no structural change is needed. This migration only adds the
-- index the monthly GROUP BY/DATE_FORMAT lookups rely on.
-- ================================================================

USE `student_management`;

ALTER TABLE `grades`
  ADD KEY `idx_grades_created_at` (`created_at`);
