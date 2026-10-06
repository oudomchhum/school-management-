-- ================================================================
-- 013_payment_reference_unique.sql
-- Reversal-ledger integrity for the two append-only money ledgers:
--   school_payments  → reversal reference "REFUND-<originalId>"
--   teacher_payments → reversal reference "REVERSAL-<originalId>"
-- A UNIQUE key on `reference` makes it impossible to reverse the same
-- payment twice, even under concurrent requests (multiple NULLs are
-- still allowed, so ordinary payments without a slip number are fine).
-- Idempotent-ish: safe to re-run on an existing install — duplicate
-- references are cleared first so the ALTER cannot fail on live data.
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Clear duplicated user-entered references first (keep the value
-- on the oldest row; later copies become NULL) so the UNIQUE keys
-- below can be created safely.
-- ---------------------------------------------------------------
UPDATE school_payments older
JOIN school_payments newer
  ON newer.reference IS NOT NULL
 AND newer.reference = older.reference
 AND newer.id > older.id
SET newer.reference = NULL;

UPDATE teacher_payments older
JOIN teacher_payments newer
  ON newer.reference IS NOT NULL
 AND newer.reference = older.reference
 AND newer.id > older.id
SET newer.reference = NULL;

ALTER TABLE `school_payments`
  ADD UNIQUE KEY `uq_sp_reference` (`reference`);

ALTER TABLE `teacher_payments`
  ADD UNIQUE KEY `uq_tp_reference` (`reference`);
