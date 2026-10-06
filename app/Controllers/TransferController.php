<?php

namespace App\Controllers;

use App\Models\Transfer;
use App\Services\AuditService;
use PDO;

/**
 * TransferController — Transfer module (internal / incoming / outgoing).
 */
class TransferController
{
    private Transfer $model;

    public function __construct(PDO $db)
    {
        $this->model = new Transfer($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function store(array $data): int
    {
        $id = $this->model->create($data);
        AuditService::crud('create', 'transfer', $id, 'Transfer for student #' . (int) $data['student_id']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'transfer', $id, 'Transfer #' . $id);
        }
        return $ok;
    }

    public function setStatus(int $id, string $status): bool
    {
        $ok = $this->model->setStatus($id, $status);
        if ($ok) {
            AuditService::log($status, 'transfer', $id, 'Transfer #' . $id . ' set to ' . $status);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'transfer', $id, 'Transfer #' . $id);
        }
        return $ok;
    }
}
