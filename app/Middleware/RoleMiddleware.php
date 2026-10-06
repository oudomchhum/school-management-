<?php

namespace App\Middleware;

use App\Services\AuthService;

/**
 * Ensures the logged-in user has one of the given roles.
 * Use sparingly — module-level checks belong to PermissionMiddleware.
 */
class RoleMiddleware
{
    private AuthService $auth;

    public function __construct(AuthService $auth)
    {
        $this->auth = $auth;
    }

    /**
     * @param string ...$roles one or more allowed roles
     */
    public function handle(string ...$roles): void
    {
        $this->auth->isLoggedIn(); // session sanity check

        if (empty($_SESSION['role']) || !in_array($_SESSION['role'], $roles, true)) {
            http_response_code(403);
            exit('Forbidden: your role cannot access this area.');
        }
    }
}
