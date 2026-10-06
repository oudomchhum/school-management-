-- Migration 007: Add login security and brute-force protection
-- This migration adds fields to track failed login attempts and account lockouts.
-- NOTE: These fields are now included in the base schema (001_create_tables.sql)
-- This migration is kept for backwards compatibility with existing installations.

-- Simple column additions - will fail gracefully if columns already exist
ALTER TABLE users ADD COLUMN login_failures INT UNSIGNED NOT NULL DEFAULT 0 AFTER is_active;
ALTER TABLE users ADD COLUMN locked_until DATETIME NULL AFTER login_failures;
ALTER TABLE users ADD COLUMN last_failed_login DATETIME NULL AFTER locked_until;