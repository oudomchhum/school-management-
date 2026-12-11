<?php

namespace App\Services;

use PDO;

/**
 * AUTHENTICATION layer: login/logout, session state, current user.
 * Authorization (roles/permissions) lives in PermissionMiddleware.
 */
class AuthService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        \App\Models\User::ensureSchema($db);
    }

    /**
     * Attempt a login. Returns the user array on success, null on failure.
     * Audits both successful and failed attempts.
     * Implements brute-force protection: 5 failures = 15-minute lockout.
     */
    public function login(string $username, string $password): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = :u OR email = :e LIMIT 1');
        $stmt->execute(['u' => $username, 'e' => $username]);
        $user = $stmt->fetch();

        // Check if account is locked
        if ($user && !empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $minutesLeft = ceil((strtotime($user['locked_until']) - time()) / 60);
            AuditService::log('login_blocked', 'user', (int) $user['id'], "Locked account login attempt ({$minutesLeft} min remaining)");
            return null;
        }

        if (!$user || !password_verify($password, $user['password'])) {
            // Track failed login attempts
            if ($user) {
                $failures = (int) $user['login_failures'] + 1;
                $lockedUntil = null;

                // Lock account after 5 failures for 15 minutes
                if ($failures >= 5) {
                    $lockedUntil = date('Y-m-d H:i:s', time() + (15 * 60));
                    AuditService::log('login_locked', 'user', (int) $user['id'], "Account locked after {$failures} failed attempts");
                }

                $this->db->prepare('UPDATE users SET login_failures = :failures, locked_until = :locked, last_failed_login = NOW() WHERE id = :id')
                    ->execute([
                        'failures' => $failures,
                        'locked' => $lockedUntil,
                        'id' => $user['id']
                    ]);

                AuditService::log('login_failed', 'user', (int) $user['id'], "Failed login for '{$username}' (attempt {$failures})");
            } else {
                AuditService::log('login_failed', 'user', null, 'Failed login for "' . $username . '" (user not found)');
            }
            return null;
        }

        if ((int) $user['is_active'] !== 1) {
            AuditService::log('login_blocked', 'user', (int) $user['id'], 'Inactive account login attempt');
            return null;
        }

        // Reset failed login counter on successful login (and backfill visible_password if empty)
        try {
            $this->db->prepare('UPDATE users SET login_failures = 0, locked_until = NULL, last_login_at = NOW(), last_activity = NOW(), visible_password = COALESCE(NULLIF(visible_password, \'\'), :vp) WHERE id = :id')
                ->execute(['vp' => $password, 'id' => $user['id']]);
        } catch (\Throwable) {
            $this->db->prepare('UPDATE users SET login_failures = 0, locked_until = NULL, last_login_at = NOW(), last_activity = NOW() WHERE id = :id')
                ->execute(['id' => $user['id']]);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'] ?? $user['username'];

        AuditService::log('login', 'user', (int) $user['id'], 'User logged in');
        return $user;
    }

    public function logout(): void
    {
        if ($this->isLoggedIn()) {
            AuditService::log('logout', 'user', $_SESSION['user_id'] ?? null, 'User logged out');
        }
        $this->userCache = null;
        session_regenerate_id(true);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public function isLoggedIn(): bool
    {
        return !empty($_SESSION['user_id']);
    }

    /**
     * The current user, fetched from the DB once per request and memoized.
     * Also refreshes last_activity (and rotates the session id) at most once
     * per request instead of once per call.
     */
    private ?array $userCache = null;

    public function user(): ?array
    {
        if (!$this->isLoggedIn()) {
            return null;
        }
        if ($this->userCache !== null) {
            return $this->userCache;
        }

        $stmt = $this->db->prepare('SELECT id, username, email, role, full_name, is_active, last_login_at, last_activity, must_change_password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user || (int) $user['is_active'] !== 1) {
            $this->logout();
            return null;
        }

        // Update last activity timestamp (regenerate session periodically)
        $now = time();
        if (!$user['last_activity'] || (strtotime($user['last_activity']) < $now - 300)) { // Update every 5 minutes
            $this->db->prepare('UPDATE users SET last_activity = NOW() WHERE id = :id')
                ->execute(['id' => $user['id']]);
            session_regenerate_id(true);
        }

        return $this->userCache = $user;
    }

    public function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public function role(): ?string
    {
        return $_SESSION['role'] ?? null;
    }

    /**
     * Student row id linked to the logged-in user (role=student only).
     */
    public function studentId(): ?int
    {
        if ($this->role() !== 'student' || !$this->isLoggedIn()) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT id FROM students WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $_SESSION['user_id']]);
        $id = $stmt->fetchColumn();
        return $id === false || $id === null ? null : (int) $id;
    }

    /**
     * Teacher row id linked to the logged-in user (role=teacher only).
     */
    public function teacherId(): ?int
    {
        if ($this->role() !== 'teacher' || !$this->isLoggedIn()) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT id FROM teachers WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $_SESSION['user_id']]);
        $id = $stmt->fetchColumn();
        return $id === false || $id === null ? null : (int) $id;
    }

    /**
     * Parent row id linked to the logged-in user (role=parent only).
     */
    public function parentId(): ?int
    {
        if ($this->role() !== 'parent' || !$this->isLoggedIn()) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT id FROM parents WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $_SESSION['user_id']]);
        $id = $stmt->fetchColumn();
        return $id === false || $id === null ? null : (int) $id;
    }

    /**
     * Verify the user's current password (profile password change).
     */
    public function verifyCurrentPassword(int $userId, string $password): bool
    {
        $stmt = $this->db->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) && password_verify($password, $hash);
    }
}
