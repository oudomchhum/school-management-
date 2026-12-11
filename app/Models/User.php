<?php

namespace App\Models;

use PDO;

class User
{
    private PDO $db;
    private static bool $columnChecked = false;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        self::ensureSchema($db);
    }

    public static function ensureSchema(PDO $db): void
    {
        if (self::$columnChecked) {
            return;
        }
        self::$columnChecked = true;
        try {
            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $cols = array_column($db->query('PRAGMA table_info(users)')->fetchAll(), 'name');
                if (!in_array('visible_password', $cols, true)) {
                    $db->exec('ALTER TABLE users ADD COLUMN visible_password TEXT DEFAULT NULL');
                }
            } else {
                $cols = $db->query("SHOW COLUMNS FROM users LIKE 'visible_password'")->fetchAll();
                if (!$cols) {
                    $db->exec('ALTER TABLE users ADD COLUMN visible_password VARCHAR(255) DEFAULT NULL AFTER password');
                }
            }
            $db->exec("UPDATE users SET visible_password = 'admin123' WHERE username = 'admin' AND (visible_password IS NULL OR visible_password = '')");
            $db->exec("UPDATE users SET visible_password = 'demo123'  WHERE username = 'jdoe'  AND (visible_password IS NULL OR visible_password = '')");
        } catch (\Throwable) {
            // Ignore if read-only or table not yet created
        }
    }

    public function getDb(): PDO
    {
        return $this->db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'created_at DESC'): string
    {
        $allowed = ['id', 'username', 'email', 'role', 'full_name', 'is_active', 'last_login_at', 'last_activity', 'login_failures', 'locked_until', 'must_change_password', 'created_at'];
        $parts = preg_split('/\s+/', trim($orderBy), 2);
        $rawCol = strtolower(trim($parts[0]));
        $col = $rawCol;
        if (str_contains($col, '.')) {
            $segments = explode('.', $col);
            $col = end($segments);
        }
        $dir = isset($parts[1]) ? strtoupper(trim($parts[1])) : '';
        if (!in_array($col, $allowed, true) || !in_array($dir, ['ASC', 'DESC', ''], true)) {
            return $default;
        }
        return $orderBy;
    }

    public function all(string $orderBy = 'created_at DESC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $stmt = $this->db->query("SELECT id, username, email, visible_password, role, full_name, is_active, last_login_at, last_activity, login_failures, locked_until, must_change_password, created_at FROM users ORDER BY $orderBy");
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, username, email, visible_password, role, full_name, is_active, last_login_at, last_activity, must_change_password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = :u LIMIT 1');
        $stmt->execute(['u' => $username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Every role the authorization layer actually understands.
     * Source of truth: the `roles` table (migration 018); falls back to
     * config/permissions.php when RBAC tables are not migrated yet.
     */
    public static function validRoles(): array
    {
        static $roles = null;
        if ($roles === null) {
            try {
                $stmt = function_exists('db') ? db()->query('SELECT slug FROM roles WHERE is_active = 1 ORDER BY sort_order') : null;
                $fromDb = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
                $roles = $fromDb ?: self::rolesFromConfig();
            } catch (\PDOException) {
                $roles = self::rolesFromConfig();
            }
        }
        return $roles;
    }

    private static function rolesFromConfig(): array
    {
        $path = defined('CONFIG_PATH')
            ? CONFIG_PATH . '/permissions.php'
            : dirname(__DIR__) . '/../config/permissions.php';
        return array_keys((require $path)['roles'] ?? []);
    }

    /**
     * Guard: never let an unknown role reach the ENUM column. MySQL would
     * truncate it and PDO would surface "Data truncated for column 'role'".
     */
    private function assertValidRole(string $role): void
    {
        $allowed = self::validRoles();
        if (!in_array($role, $allowed, true)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid role "%s" — allowed roles: %s.', $role, implode(', ', $allowed))
            );
        }
    }

    /**
     * Resolve a role slug to roles.id (null when unknown/not migrated).
     */
    private function roleIdFor(string $role): ?int
    {
        try {
            $stmt = $this->db->prepare('SELECT id FROM roles WHERE slug = :slug LIMIT 1');
            $stmt->execute(['slug' => $role]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int) $id;
        } catch (\PDOException) {
            return null;
        }
    }

    public function create(array $data, string $plainPassword, bool $mustChangePassword = false): int
    {
        $role = (string) ($data['role'] ?? 'student');
        $this->assertValidRole($role);

        $sql = 'INSERT INTO users (username, email, password, visible_password, role, role_id, full_name, is_active, must_change_password)
                VALUES (:username, :email, :password, :visible_password, :role, :role_id, :full_name, :is_active, :must_change)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'username'         => $data['username'],
            'email'            => $data['email'],
            'password'         => password_hash($plainPassword, PASSWORD_BCRYPT),
            'visible_password' => $plainPassword,
            'role'             => $role,
            'role_id'          => $this->roleIdFor($role),
            'full_name'        => $data['full_name'] ?? null,
            'is_active'        => (int) ($data['is_active'] ?? 1),
            'must_change'      => $mustChangePassword ? 1 : 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $role = (string) ($data['role'] ?? 'student');
        $this->assertValidRole($role);

        $sql = 'UPDATE users SET
                    username   = :username,
                    email      = :email,
                    role       = :role,
                    role_id    = :role_id,
                    full_name  = :full_name,
                    is_active  = :is_active
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'username'  => $data['username'],
            'email'     => $data['email'],
            'role'      => $role,
            'role_id'   => $this->roleIdFor($role),
            'full_name' => $data['full_name'] ?? null,
            'is_active' => (int) ($data['is_active'] ?? 1),
            'id'        => $id,
        ]);
    }

    public function updatePassword(int $id, string $plainPassword): bool
    {
        $stmt = $this->db->prepare('UPDATE users SET password = :p, visible_password = :vp, must_change_password = 0 WHERE id = :id');
        return $stmt->execute([
            'p'  => password_hash($plainPassword, PASSWORD_BCRYPT),
            'vp' => $plainPassword,
            'id' => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM users WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }
}
