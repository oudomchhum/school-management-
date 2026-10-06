<?php

namespace App\Controllers;

use App\Models\Enrollment;
use App\Services\AuditService;
use PDO;

class EnrollmentController
{
    private Enrollment $model;

    public function __construct(PDO $db)
    {
        $this->model = new Enrollment($db);
    }

    public function index(string $academicYear = ''): array
    {
        return $this->model->all($academicYear);
    }

    public function store(array $data): int
    {
        try {
            $id = $this->model->create($data);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return 0; // duplicate enrollment (same student+subject+year)
            }
            throw $e;
        }
        AuditService::log('create', 'enrollment', $id,
            'Enrolled student #' . $data['student_id'] . ' in subject #' . $data['subject_id'] . ' (' . $data['academic_year'] . ')');
        return $id;
    }

    public function updateStatus(int $id, string $status): bool
    {
        $ok = $this->model->updateStatus($id, $status);
        if ($ok) {
            AuditService::log('update', 'enrollment', $id, 'Status set to ' . $status);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'enrollment', $id, '#' . $id);
        }
        return $ok;
    }
}
