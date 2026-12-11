-- ================================================================
-- 037_front_desk.sql
-- Front Desk tools for the Registrar (approved by the school
-- owner 2026-11-17): a visitor log and admission inquiry
-- tracking. Announcements already exist (notifications +
-- sms_logs). Two new tables, two new RBAC modules granted to
-- admin + registrar only — money stays with finance/accountant,
-- and no other role sees front desk records.
-- ================================================================

USE `student_management`;

CREATE TABLE IF NOT EXISTS `visitors` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `visitor_name`    VARCHAR(120) NOT NULL,
  `phone`           VARCHAR(30)  NULL,
  `organization`    VARCHAR(120) NULL,
  `person_to_visit` VARCHAR(120) NULL,
  `purpose`         VARCHAR(255) NULL,
  `time_in`         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `time_out`        TIMESTAMP NULL,
  `recorded_by`     INT UNSIGNED NULL,
  `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_visitors_time_in` (`time_in`),
  CONSTRAINT `fk_visitors_user` FOREIGN KEY (`recorded_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `inquiries` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contact_name`     VARCHAR(120) NOT NULL,
  `phone`            VARCHAR(30)  NULL,
  `email`            VARCHAR(120) NULL,
  `student_name`     VARCHAR(120) NULL,
  `interested_class` VARCHAR(120) NULL,
  `source`           VARCHAR(20)  NOT NULL DEFAULT 'walk_in',
  `message`          TEXT NULL,
  `status`           VARCHAR(20)  NOT NULL DEFAULT 'new',
  `follow_up_date`   DATE NULL,
  `notes`            TEXT NULL,
  `recorded_by`      INT UNSIGNED NULL,
  `created_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inquiries_status` (`status`),
  KEY `idx_inquiries_created` (`created_at`),
  CONSTRAINT `fk_inquiries_user` FOREIGN KEY (`recorded_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `permissions` (`module_key`, `label`) VALUES
  ('visitor_log', 'Visitor Log'),
  ('inquiries', 'Inquiries');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
WHERE p.module_key IN ('visitor_log', 'inquiries')
  AND r.slug IN ('admin', 'registrar');
