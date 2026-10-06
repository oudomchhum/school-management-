<?php

namespace App\Controllers;

use App\Models\Subject;
use App\Services\AuditService;
use PDO;

class SubjectController
{
    private Subject $model;

    public function __construct(PDO $db)
    {
        $this->model = new Subject($db);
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
        AuditService::crud('create', 'subject', $id, $data['name']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'subject', $id, $data['name']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $subject = $this->model->find($id);
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'subject', $id, $subject['name'] ?? (string) $id);
        }
        return $ok;
    }

    public function academicYears(): array
    {
        return $this->model->academicYears();
    }
}
