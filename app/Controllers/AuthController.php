<?php

namespace App\Controllers;

use App\Services\AuthService;
use PDO;

class AuthController
{
    private AuthService $auth;

    public function __construct(PDO $db)
    {
        $this->auth = new AuthService($db);
    }

    public function login(string $username, string $password): ?array
    {
        return $this->auth->login($username, $password);
    }

    public function logout(): void
    {
        $this->auth->logout();
    }

    public function user(): ?array
    {
        return $this->auth->user();
    }
}
