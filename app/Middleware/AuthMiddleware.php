<?php

namespace App\Middleware;

use App\Services\AuthService;

/**
 * AUTHENTICATION gate: every page behind this middleware requires an
 * active session. Visitors without one are sent to the login page.
 */
class AuthMiddleware
{
    private AuthService $auth;

    public function __construct(AuthService $auth)
    {
        $this->auth = $auth;
    }

    public function handle(): void
    {
        if (!$this->auth->isLoggedIn()) {
            header('Location: login.php?error=auth');
            exit;
        }
    }
}
