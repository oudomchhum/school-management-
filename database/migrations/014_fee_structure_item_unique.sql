-- ================================================================
-- 014_fee_structure_item_unique.sql
-- One fee item per (academic_year, term, scope, item_name):
-- prevents the bursar from creating the same fee item twice for the
-- same class/year/term (a common double-charge mistake).
--
-- class_id NULL means "school-wide". MySQL treats NULLs as distinct
-- in UNIQUE indexes, so a generated column COALESCEs it to 0 and
-- school-wide items are covered by the constraint too.
-- VIRTUAL (not STORED): adding a STORED column to a table that carries
-- foreign keys fails on some MySQL builds with errno 1215; virtual
-- columns with a secondary unique index are fully supported in 8.0+.
-- Idempotent-ish: existing duplicate rows are deactivated first
-- (oldest copy stays active) so the ALTER cannot fail on live data.
-- ================================================================

USE `student_management`;

UPDATE fee_structures older
JOIN fee_structures newer
  ON newer.item_name      = older.item_name
 AND newer.academic_year  = older.academic_year
 AND newer.term           = older.term
 AND COALESCE(newer.class_id, 0) = COALESCE(older.class_id, 0)
 AND newer.id > older.id
SET newer.is_active = 0;

ALTER TABLE `fee_structures`
  ADD COLUMN `class_key` INT UNSIGNED GENERATED ALWAYS AS (COALESCE(`class_id`, 0)) VIRTUAL,
  ADD UNIQUE KEY `uq_fs_item` (`academic_year`, `term`, `class_key`, `item_name`);
