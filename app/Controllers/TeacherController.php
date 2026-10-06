<?php

namespace App\Controllers;

use App\Models\Teacher;
use App\Services\AccountService;
use App\Services\AuditService;
use PDO;

class TeacherController
{
    private Teacher $model;
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new Teacher($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function search(string $q = '', string $status = '', string $login = ''): array
    {
        return $this->model->search($q, $status, $login);
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function store(array $data): int
    {
        $id = $this->model->create($data);
        AuditService::crud('create', 'teacher', $id, $data['full_name']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'teacher', $id, $data['full_name']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $teacher = $this->model->find($id);
        if (!$teacher) {
            throw new \InvalidArgumentException('Teacher not found.');
        }

        $historyChecks = [
            'teacher_schedules'   => 'SELECT COUNT(*) FROM teacher_schedules WHERE teacher_id = :id',
            'subjects'            => 'SELECT COUNT(*) FROM subjects WHERE teacher_id = :id',
            'attendance_sessions' => 'SELECT COUNT(*) FROM attendance_sessions WHERE taken_by = :id',
            'grades'              => 'SELECT COUNT(*) FROM grades WHERE recorded_by = :id',
            'linked_account'      => 'SELECT COUNT(*) FROM users WHERE id = :id AND role = "teacher"',
        ];

        $hasHistory = false;
        $historyTypes = [];

        foreach ($historyChecks as $type => $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id' => $id]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $hasHistory = true;
                $historyTypes[] = $type;
            }
        }

        if ($hasHistory) {
            $types = implode(', ', $historyTypes);
            throw new \RuntimeException(
                "Cannot delete teacher: they have existing {$types}. " .
                "Set their status to 'inactive' instead to preserve records."
            );
        }

        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'teacher', $id, $teacher['full_name'] ?? (string) $id);
        }
        return $ok;
    }

    public function generateAccount(int $teacherId): array
    {
        return (new AccountService($this->db))->createForTeacher($teacherId);
    }
}
