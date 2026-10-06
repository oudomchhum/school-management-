-- Migration 009: Make teacher payroll append-only
-- This migration adds a type column to teacher_payments to support reversals,
-- making the ledger append-only like fee_payments.
-- NOTE: This column is now included in the base schema (001_create_tables.sql)
-- This migration is kept for backwards compatibility with existing installations.

-- Simple column addition - will fail gracefully if column already exists
ALTER TABLE teacher_payments ADD COLUMN type ENUM('payment','reversal') NOT NULL DEFAULT 'payment' AFTER id;