<?php

namespace App\Middleware;

use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\RbacService;

/**
 * AUTHORIZATION gate (roles & permissions).
 *
 * Each page declares the module it belongs to; the DB-backed RBAC
 * matrix (RbacService, seeded from config/permissions.php) decides
 * which roles may enter. Admin holds the '*' wildcard and always
 * passes. Falls back to the config file when the RBAC tables are not
 * migrated yet.
 */
class PermissionMiddleware
{
    private AuthService $auth;
    private static ?RbacService $rbac = null;

    public function __construct(AuthService $auth)
    {
        $this->auth = $auth;
    }

    private function rbac(): RbacService
    {
        return self::$rbac ??= new RbacService(function_exists('db') ? db() : null);
    }

    public function handle(string $module): void
    {
        if (!$this->auth->isLoggedIn()) {
            header('Location: login.php?error=auth');
            exit;
        }

        $role   = $_SESSION['role'] ?? '';
        $allowed = $this->rbac()->modulesFor($role);

        if (!in_array('*', $allowed, true) && !in_array($module, $allowed, true)) {
            AuditService::log('access_denied', 'module', null, 'Role "' . $role . '" denied module "' . $module . '"');
            http_response_code(403);
            exit('Forbidden: you do not have permission to access this module.');
        }
    }

    /**
     * Non-fatal check — handy for hiding nav links and inline UI.
     */
    public function allows(string $module): bool
    {
        if (!$this->auth->isLoggedIn()) {
            return false;
        }
        return $this->rbac()->allows($_SESSION['role'] ?? '', $module);
    }

    /**
     * All roles with labels (for user-management dropdowns).
     */
    public static function roles(): array
    {
        return (self::$rbac ??= new RbacService(function_exists('db') ? db() : null))->roles();
    }

    /**
     * The full grant matrix [slug => modules] — admin screens.
     */
    public static function matrix(): array
    {
        return (self::$rbac ??= new RbacService(function_exists('db') ? db() : null))->matrix();
    }
}
