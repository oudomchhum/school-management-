-- Migration 000: Create the migrations tracking table
-- This table tracks which migrations have been applied to support
-- non-destructive, incremental migration runs on live installations.
-- Note: This migration is special - it runs in the context of an existing database.

CREATE TABLE IF NOT EXISTS `migrations` (
  `filename` VARCHAR(255) NOT NULL PRIMARY KEY,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;