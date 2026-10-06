<?php

namespace App\Controllers;

use App\Models\ClassModel;
use App\Services\AuditService;
use PDO;

class ClassController
{
    private ClassModel $model;

    public function __construct(PDO $db)
    {
        $this->model = new ClassModel($db);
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
        AuditService::crud('create', 'class', $id, $data['name']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'class', $id, $data['name']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $class = $this->model->find($id);
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'class', $id, $class['name'] ?? (string) $id);
        }
        return $ok;
    }
}
