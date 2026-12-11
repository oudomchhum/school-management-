-- ================================================================
-- 029_user_module_grants.sql
-- Per-user module grants (Priority 7): workers (and any role) can be
-- given EXTRA modules beyond their role's matrix without inventing a
-- new global role for every position.
--
--   user_permissions (user_id, permission_id)
--
-- Resolution order in the middleware: admin wildcard → role modules →
-- personal user_permissions grants. Revoking a module from a role
-- therefore never strands someone who was personally granted it, and
-- two workers with the same "worker" role can hold different access
-- (e.g. a librarian gets `books`, a bursar gets `fees`).
-- ================================================================

USE `student_management`;

CREATE TABLE IF NOT EXISTS `user_permissions` (
  `user_id`       INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  `granted_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `granted_by`    INT UNSIGNED NULL,
  PRIMARY KEY (`user_id`, `permission_id`),
  CONSTRAINT `fk_up_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_up_permission` FOREIGN KEY (`permission_id`)
    REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_up_granted_by` FOREIGN KEY (`granted_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
