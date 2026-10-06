-- Migration 006: Add user accounts for workers
-- This migration adds the ability for workers to have login accounts,
-- following the same pattern as students and teachers.

ALTER TABLE workers
ADD COLUMN user_id INT UNSIGNED NULL UNIQUE AFTER id,
ADD CONSTRAINT fk_workers_user FOREIGN KEY (user_id)
REFERENCES users(id) ON DELETE SET NULL;