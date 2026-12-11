-- ================================================================
-- 024_sms_logs_settings.sql
--   sms_logs         every SMS the system attempts lives in the DB
--                    (was: storage/logs/sms.log only)
--   system_settings  editable key/value runtime settings (school
--                    identity, session timeout, thresholds…), read
--                    through App\Models\Setting with config fallback
-- ================================================================

USE `student_management`;

CREATE TABLE IF NOT EXISTS `sms_logs` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `phone_to`    VARCHAR(20) NOT NULL,
  `message`     TEXT        NOT NULL,
  `driver`      VARCHAR(20) NOT NULL DEFAULT 'log',
  `status`      ENUM('sent','failed','skipped') NOT NULL DEFAULT 'sent',
  `provider_id` VARCHAR(80) NULL,
  `error`       VARCHAR(255) NULL,
  `sent_by`     INT UNSIGNED NULL,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sms_logs_created` (`created_at`),
  KEY `idx_sms_logs_phone` (`phone_to`),
  CONSTRAINT `fk_sms_logs_user` FOREIGN KEY (`sent_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key`   VARCHAR(60)  NOT NULL,
  `setting_value` TEXT         NULL,
  `description`   VARCHAR(255) NULL,
  `updated_by`    INT UNSIGNED NULL,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  CONSTRAINT `fk_settings_updated_by` FOREIGN KEY (`updated_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Defaults mirror config/school.php + config/app.php. The Setting
-- model falls back to the config files for any missing key, so these
-- rows are an editable overlay, not a hard requirement.
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
  ('school_name',              'International English Language School', 'School name shown across the app'),
  ('school_short',             'IELS',                                  'Short name / initials'),
  ('currency',                 'USD',                                   'Currency code for all money display'),
  ('session_timeout_minutes',  '30',                                    'Idle minutes before auto-logout'),
  ('attendance_low_rate',      '75',                                    'Attendance % below which alerts fire'),
  ('book_low_stock_threshold', '5',                                     'Copies left before a book is "low stock"');
