-- ================================================================
-- 018_rbac.sql
-- RBAC: move roles & permissions from code into the database.
--
-- Before: roles were a hardcoded ENUM on users.role and the role →
-- module matrix lived in config/permissions.php.
-- After:  the `roles`, `permissions` and `role_permissions` tables are
-- the source of truth (seeded here with exactly what the config file
-- used), users get a `role_id` FK, and PermissionMiddleware reads the
-- matrix through App\Services\RbacService — which still falls back to
-- the config file when the tables are missing (pre-018 installs).
--
-- The legacy users.role ENUM column is KEPT and mirrored on write:
-- dozens of queries filter by it (dashboards, scoped lists), and
-- dropping an ENUM column safely is a separate, deliberate step.
--
-- Numbering note: filenames 013/014 were reused at some point and
-- 015/016 were applied on some live installs then removed from the
-- repo — new migrations therefore start at 018 to stay unique.
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Roles (the users.role slugs + human labels)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`       VARCHAR(30)  NOT NULL,
  `label`      VARCHAR(60)  NOT NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `roles` (`slug`, `label`, `sort_order`) VALUES
  ('admin',     'Administrator',      1),
  ('registrar', 'Academic Registrar', 2),
  ('teacher',   'Teacher',            3),
  ('student',   'Student',            4),
  ('parent',    'Parent / Guardian',  5),
  ('worker',    'Non-teaching Staff', 6),
  ('investor',  'Investor',           7);

-- ---------------------------------------------------------------
-- Permissions = one row per module key ('*' = admin wildcard)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `permissions` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module_key` VARCHAR(60)  NOT NULL,
  `label`      VARCHAR(80)  NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_module` (`module_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `permissions` (`module_key`, `label`) VALUES
  ('*',                'All modules (wildcard)'),
  ('dashboard',        'Dashboard'),
  ('students',         'Students'),
  ('teachers',         'Teachers'),
  ('workers',          'Workers'),
  ('parents',          'Parents'),
  ('classes',          'Classes'),
  ('subjects',         'Subjects'),
  ('enrollments',      'Enrollments'),
  ('schedules',        'Timetable'),
  ('attendance',       'Attendance'),
  ('grades',           'Grades'),
  ('reports',          'Reports'),
  ('investor_report',  'Investor Report'),
  ('fees',             'Fees & Payments'),
  ('books',            'Book Store'),
  ('teacher_payments', 'Teacher Payments'),
  ('school_payments',  'School Payments'),
  ('transfers',        'Transfers'),
  ('notifications',    'Notifications'),
  ('users',            'Users & Roles'),
  ('audit',            'Audit Log'),
  ('backup',           'Backups'),
  ('profile',          'My Profile'),
  ('staff_attendance', 'Staff Attendance'),
  ('settings',         'System Settings'),
  ('sms_logs',         'SMS Log');

-- ---------------------------------------------------------------
-- Role → permission grants (the old config/permissions.php map)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id`       INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- admin holds the wildcard; everyone else is enumerated exactly as before.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
WHERE (r.slug = 'admin' AND p.module_key = '*')
   OR (r.slug = 'registrar' AND p.module_key IN (
        'dashboard','students','teachers','workers','parents','classes',
        'subjects','enrollments','schedules','attendance','grades',
        'reports','fees','books','teacher_payments','school_payments','transfers',
        'notifications','users','profile','investor_report'))
   OR (r.slug = 'teacher' AND p.module_key IN (
        'dashboard','classes','subjects','enrollments','schedules',
        'attendance','grades','reports','notifications','profile'))
   OR (r.slug IN ('student','parent') AND p.module_key IN (
        'dashboard','attendance','grades','reports','fees','school_payments','notifications','profile'))
   OR (r.slug = 'worker' AND p.module_key IN (
        'dashboard','notifications','profile'))
   OR (r.slug = 'investor' AND p.module_key IN (
        'dashboard','reports','investor_report','notifications','profile'));

-- New modules introduced alongside RBAC: office staff manage staff
-- attendance and read the SMS log; only admins touch system settings.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
WHERE p.module_key IN ('staff_attendance', 'sms_logs') AND r.slug IN ('admin', 'registrar');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
WHERE p.module_key = 'settings' AND r.slug = 'admin';

-- ---------------------------------------------------------------
-- users.role_id FK + backfill from the ENUM values
-- ---------------------------------------------------------------
ALTER TABLE `users`
  ADD COLUMN `role_id` INT UNSIGNED NULL AFTER `role`,
  ADD KEY `idx_users_role_id` (`role_id`),
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE;

UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'admin')     WHERE role = 'admin' AND role_id IS NULL;
UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'registrar') WHERE role = 'registrar' AND role_id IS NULL;
UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'teacher')   WHERE role = 'teacher' AND role_id IS NULL;
UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'student')   WHERE role = 'student' AND role_id IS NULL;
UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'parent')    WHERE role = 'parent' AND role_id IS NULL;
UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'worker')    WHERE role = 'worker' AND role_id IS NULL;
UPDATE users SET role_id = (SELECT id FROM roles WHERE slug = 'investor')  WHERE role = 'investor' AND role_id IS NULL;
