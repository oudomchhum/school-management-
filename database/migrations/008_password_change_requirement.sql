-- Migration 008: Add forced password change requirement
-- This migration adds a field to require users to change their password on first login.
-- NOTE: This field is now included in the base schema (001_create_tables.sql)
-- This migration is kept for backwards compatibility with existing installations.

-- Simple column addition - will fail gracefully if column already exists
ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER locked_until;