<?php

namespace App\Controllers;

use App\Models\User;
use App\Services\AuditService;
use PDO;

class UserController
{
    private User $model;

    public function __construct(PDO $db)
    {
        $this->model = new User($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function store(array $data, string $password, bool $mustChangePassword = false): int
    {
        $id = $this->model->create($data, $password, $mustChangePassword);
        AuditService::crud('create', 'user', $id, $data['username']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'user', $id, $data['username']);
        }
        return $ok;
    }

    public function updatePassword(int $id, string $password): bool
    {
        $ok = $this->model->updatePassword($id, $password);
        if ($ok) {
            $user = $this->model->find($id);
            AuditService::log('password_change', 'user', $id, 'Password changed for "' . ($user['username'] ?? $id) . '"');
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $user = $this->model->find($id);
        if ($user && ($user['username'] ?? '') === 'admin') {
            return false; // the default admin can never remove itself/the seed admin
        }
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'user', $id, $user['username'] ?? (string) $id);
        }
        return $ok;
    }

    /**
     * Unlock a locked account (reset failed login counter).
     */
    public function unlockAccount(int $id): bool
    {
        $user = $this->model->find($id);
        if (!$user) {
            return false;
        }

        $stmt = $this->model->getDb()->prepare('UPDATE users SET login_failures = 0, locked_until = NULL WHERE id = :id');
        $ok = $stmt->execute(['id' => $id]);

        if ($ok) {
            AuditService::log('account_unlocked', 'user', $id, "Account unlocked for '{$user['username']}'");
        }
        return $ok;
    }
}
