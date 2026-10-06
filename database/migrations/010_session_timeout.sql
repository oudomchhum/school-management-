-- Migration 010: Add session timeout support
-- This migration adds a last_activity column to users to track session activity
-- for implementing idle timeout functionality.
-- NOTE: This column is now included in the base schema (001_create_tables.sql)
-- This migration is kept for backwards compatibility with existing installations.

-- Simple column addition - will fail gracefully if column already exists
ALTER TABLE users ADD COLUMN last_activity DATETIME NULL AFTER last_login_at;