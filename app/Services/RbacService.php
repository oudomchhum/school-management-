<?php

namespace App\Services;

use PDO;

/**
 * RBAC SERVICE — roles & permissions read from the database
 * (tables `roles`, `permissions`, `role_permissions`, seeded by
 * migration 018).
 *
 * The matrix is loaded once per request and memoized. When the tables
 * are missing (an install not yet migrated), everything falls back to
 * config/permissions.php so the app never hard-fails on authz.
 */
class RbacService
{
    private static ?array $roles = null;      // slug => label
    private static ?array $map = null;        // slug => ['*', 'module', …]
    private ?PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db;
    }

    /**
     * All active roles as [slug => label], ordered for dropdowns.
     */
    public function roles(): array
    {
        $this->load();
        return self::$roles;
    }

    /**
     * Modules granted to a role ('*' present means "everything").
     */
    public function modulesFor(string $roleSlug): array
    {
        $this->load();
        return self::$map[$roleSlug] ?? [];
    }

    public function allows(string $roleSlug, string $module): bool
    {
        $allowed = $this->modulesFor($roleSlug);
        return in_array('*', $allowed, true) || in_array($module, $allowed, true);
    }

    /**
     * Full grant matrix for admin screens: [slug => [module_key, …]].
     */
    public function matrix(): array
    {
        $this->load();
        return self::$map;
    }

    // ------------------------------------------------------------------
    // Per-user extra grants (migration 029, table user_permissions).
    // A user holds their ROLE's modules PLUS anything granted personally —
    // this is how two workers with the same role can hold different access
    // (librarian → books, bursar → fees) without inventing global roles.
    // ------------------------------------------------------------------

    /** Modules personally granted to one user (fail-soft, memoised). */
    public function userModules(int $userId): array
    {
        static $cache = [];
        if ($this->db === null || $userId <= 0) {
            return [];
        }
        if (!array_key_exists($userId, $cache)) {
            try {
                $stmt = $this->db->prepare(
                    'SELECT p.module_key FROM user_permissions up
                     JOIN permissions p ON p.id = up.permission_id
                     WHERE up.user_id = :u'
                );
                $stmt->execute(['u' => $userId]);
                $cache[$userId] = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } catch (\PDOException) {
                $cache[$userId] = []; // table not migrated yet
            }
        }
        return $cache[$userId];
    }

    /**
     * Final access decision for a logged-in user: wildcard / role matrix /
     * personal grant.
     */
    public function allowsUser(?int $userId, string $roleSlug, string $module): bool
    {
        if ($this->allows($roleSlug, $module)) {
            return true;
        }
        if ($userId === null) {
            return false;
        }
        $personal = $this->userModules((int) $userId);
        return in_array('*', $personal, true) || in_array($module, $personal, true);
    }

    /**
     * Replace one user's personal grants with the given module list.
     * Unknown module keys are ignored; changes are audited. Returns the
     * number of rows written.
     */
    public function setUserModules(int $userId, array $modules, ?int $grantedBy = null): int
    {
        if ($this->db === null || $userId <= 0) {
            return 0;
        }
        $current = $this->userModules($userId);
        sort($modules);
        $written = 0;
        try {
            foreach (array_unique(array_diff($modules, $current)) as $mk) {
                if ($this->grantToUser($userId, $mk, $grantedBy)) { $written++; }
            }
            foreach (array_diff($current, $modules) as $mk) {
                if ($this->revokeFromUser($userId, $mk)) { $written++; }
            }
        } catch (\PDOException) {
            return $written;
        }
        return $written;
    }

    private function grantToUser(int $userId, string $module, ?int $grantedBy): bool
    {
        try {
            $permId = $this->permissionId($module);
            if (!$permId) {
                return false;
            }
            $this->db->prepare(
                'INSERT IGNORE INTO user_permissions (user_id, permission_id, granted_by) VALUES (:u, :p, :by)'
            )->execute(['u' => $userId, 'p' => $permId, 'by' => $grantedBy]);
            AuditService::log('grant', 'user_permission', $userId,
                'Personally granted "' . $module . '" to user #' . $userId);
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    private function revokeFromUser(int $userId, string $module): bool
    {
        try {
            $permId = $this->permissionId($module);
            if (!$permId) {
                return false;
            }
            $this->db->prepare(
                'DELETE FROM user_permissions WHERE user_id = :u AND permission_id = :p'
            )->execute(['u' => $userId, 'p' => $permId]);
            AuditService::log('revoke', 'user_permission', $userId,
                'Personally revoked "' . $module . '" from user #' . $userId);
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    private function permissionId(string $moduleKey): int|false
    {
        $stmt = $this->db->prepare('SELECT id FROM permissions WHERE module_key = :mk LIMIT 1');
        $stmt->execute(['mk' => $moduleKey]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        // Module never seeded (e.g. brand-new page) — create it on demand so
        // personal grants work even before migration 018's seed catches up.
        try {
            $this->db->prepare('INSERT IGNORE INTO permissions (module_key, label) VALUES (:mk, :lb)')
                ->execute(['mk' => $moduleKey, 'lb' => ucwords(str_replace('_', ' ', $moduleKey))]);
            return (int) $this->db->lastInsertId();
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Grant one module to a role. Returns false when unknown inputs.
     */
    public function grant(string $roleSlug, string $module): bool
    {
        return $this->toggle($roleSlug, $module, true);
    }

    /**
     * Revoke one module from a role (the '*' wildcard cannot be revoked,
     * nor can any module be revoked from admin — keep at least one
     * superuser path alive).
     */
    public function revoke(string $roleSlug, string $module): bool
    {
        if ($roleSlug === 'admin' || $module === '*') {
            return false;
        }
        return $this->toggle($roleSlug, $module, false);
    }

    private function toggle(string $roleSlug, string $module, bool $grant): bool
    {
        if ($this->db === null) {
            return false;
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT r.id FROM roles r WHERE r.slug = :slug AND r.is_active = 1 LIMIT 1'
            );
            $stmt->execute(['slug' => $roleSlug]);
            $roleId = $stmt->fetchColumn();
            $stmt = $this->db->prepare(
                'SELECT id FROM permissions WHERE module_key = :mk LIMIT 1'
            );
            $stmt->execute(['mk' => $module]);
            $permId = $stmt->fetchColumn();
            if (!$roleId || !$permId) {
                return false;
            }

            if ($grant) {
                $this->db->prepare(
                    'INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:r, :p)'
                )->execute(['r' => $roleId, 'p' => $permId]);
            } else {
                $this->db->prepare(
                    'DELETE FROM role_permissions WHERE role_id = :r AND permission_id = :p'
                )->execute(['r' => $roleId, 'p' => $permId]);
            }

            self::$roles = self::$map = null; // invalidate request cache
            AuditService::log($grant ? 'grant' : 'revoke', 'permission', null,
                ($grant ? 'Granted "' : 'Revoked "') . $module . '" ' . ($grant ? 'to ' : 'from ') . $roleSlug);
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Load from DB once per request; fall back to the config file when
     * the tables do not exist yet.
     */
    private function load(): void
    {
        if (self::$roles !== null) {
            return;
        }
        if ($this->db !== null) {
            try {
                $rows = $this->db->query(
                    'SELECT r.slug, r.label, COALESCE(GROUP_CONCAT(p.module_key ORDER BY p.module_key SEPARATOR "|"), "") AS mods
                     FROM roles r
                     LEFT JOIN role_permissions rp ON rp.role_id = r.id
                     LEFT JOIN permissions p ON p.id = rp.permission_id
                     WHERE r.is_active = 1
                     GROUP BY r.id, r.slug, r.label, r.sort_order
                     ORDER BY r.sort_order, r.id'
                )->fetchAll(PDO::FETCH_ASSOC);

                if ($rows) {
                    self::$roles = [];
                    self::$map = [];
                    foreach ($rows as $row) {
                        self::$roles[$row['slug']] = $row['label'];
                        self::$map[$row['slug']] = $row['mods'] === '' ? [] : explode('|', $row['mods']);
                    }
                    return;
                }
            } catch (\PDOException) {
                // table missing / not migrated yet → fall through to config
            }
        }

        $config = require CONFIG_PATH . '/permissions.php';
        self::$roles = $config['roles'];
        self::$map = $config['map'];
    }
}
