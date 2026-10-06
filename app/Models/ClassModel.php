<?php

namespace App\Models;

use PDO;

/**
 * ClassModel — "Class" is a reserved word in PHP, hence the name.
 */
class ClassModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'created_at DESC'): string
    {
        $allowed = ['created_at', 'name', 'code', 'description', 'teacher_id', 'status'];
        $parts = preg_split('/\s+/', trim($orderBy), 2);
        $rawCol = strtolower(trim($parts[0]));
        $col = $rawCol;
        if (str_contains($col, '.')) {
            $segments = explode('.', $col);
            $col = end($segments);
        }
        $dir = isset($parts[1]) ? strtoupper(trim($parts[1])) : '';
        if (!in_array($col, $allowed, true) || !in_array($dir, ['ASC', 'DESC', ''], true)) {
            return $default;
        }
        return $orderBy;
    }

    public function all(string $orderBy = 'created_at DESC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $stmt = $this->db->query(
            'SELECT c.*, t.full_name AS teacher_name
             FROM classes c
             LEFT JOIN teachers t ON t.id = c.teacher_id
             ORDER BY c.' . $orderBy
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM classes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO classes (code, name, description, teacher_id, status)
                VALUES (:code, :name, :description, :teacher_id, :status)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'code'        => $data['code'],
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'teacher_id'  => !empty($data['teacher_id']) ? (int) $data['teacher_id'] : null,
            'status'      => $data['status'] ?? 'active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE classes SET
                    code        = :code,
                    name        = :name,
                    description = :description,
                    teacher_id  = :teacher_id,
                    status      = :status
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'code'        => $data['code'],
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'teacher_id'  => !empty($data['teacher_id']) ? (int) $data['teacher_id'] : null,
            'status'      => $data['status'] ?? 'active',
            'id'          => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM classes WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM classes')->fetchColumn();
    }

    /**
     * Classes a teacher is involved with: class-teacher of, or teaches a
     * subject in. Used to scope teacher views.
     */
    public function allForTeacher(int $teacherId): array
    {
        $stmt = $this->db->prepare(
            'SELECT DISTINCT c.*, t.full_name AS teacher_name
             FROM classes c
             LEFT JOIN teachers t ON t.id = c.teacher_id
             WHERE c.teacher_id = :tid1
                OR c.id IN (SELECT class_id FROM subjects WHERE teacher_id = :tid2)
             ORDER BY c.name'
        );
        $stmt->execute(['tid1' => $teacherId, 'tid2' => $teacherId]);
        return $stmt->fetchAll();
    }
}
