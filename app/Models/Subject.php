<?php

namespace App\Models;

use PDO;

class Subject
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'created_at DESC'): string
    {
        $allowed = ['created_at', 'name', 'code', 'class_id', 'teacher_id', 'credits', 'status'];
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
            'SELECT sub.*, c.name AS class_name, t.full_name AS teacher_name
             FROM subjects sub
             LEFT JOIN classes c  ON c.id = sub.class_id
             LEFT JOIN teachers t ON t.id = sub.teacher_id
             ORDER BY sub.' . $orderBy
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM subjects WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO subjects (code, name, class_id, teacher_id, credits, status)
                VALUES (:code, :name, :class_id, :teacher_id, :credits, :status)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'code'       => $data['code'],
            'name'       => $data['name'],
            'class_id'   => !empty($data['class_id']) ? (int) $data['class_id'] : null,
            'teacher_id' => !empty($data['teacher_id']) ? (int) $data['teacher_id'] : null,
            'credits'    => (int) ($data['credits'] ?? 1),
            'status'     => $data['status'] ?? 'active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE subjects SET
                    code       = :code,
                    name       = :name,
                    class_id   = :class_id,
                    teacher_id = :teacher_id,
                    credits    = :credits,
                    status     = :status
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'code'       => $data['code'],
            'name'       => $data['name'],
            'class_id'   => !empty($data['class_id']) ? (int) $data['class_id'] : null,
            'teacher_id' => !empty($data['teacher_id']) ? (int) $data['teacher_id'] : null,
            'credits'    => (int) ($data['credits'] ?? 1),
            'status'     => $data['status'] ?? 'active',
            'id'         => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM subjects WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM subjects')->fetchColumn();
    }

    /**
     * Subjects a teacher owns: taught by them, attached to a class they
     * are the class teacher of, OR booked to them in the timetable (active
     * slots) — the timetable is the authoritative "who teaches what/when".
     * Used to scope teacher views so a booked slot never 403s.
     */
    public function allForTeacher(int $teacherId): array
    {
        $stmt = $this->db->prepare(
            'SELECT sub.*, c.name AS class_name, t.full_name AS teacher_name
             FROM subjects sub
             LEFT JOIN classes c  ON c.id = sub.class_id
             LEFT JOIN teachers t ON t.id = sub.teacher_id
             WHERE sub.teacher_id = :tid1
                OR sub.class_id IN (SELECT id FROM classes WHERE teacher_id = :tid2)
                OR sub.id IN (SELECT subject_id FROM teacher_schedules
                              WHERE teacher_id = :tid3 AND status = "active" AND subject_id IS NOT NULL)
             ORDER BY sub.name'
        );
        $stmt->execute(['tid1' => $teacherId, 'tid2' => $teacherId, 'tid3' => $teacherId]);
        return $stmt->fetchAll();
    }

    /**
     * Subjects with enrolled-student counts (teacher dashboard cards).
     */
    public function withEnrolledCounts(?int $teacherId = null): array
    {
        $sql = 'SELECT sub.id, sub.code, sub.name,
                       (SELECT COUNT(*) FROM enrollments e
                         WHERE e.subject_id = sub.id AND e.status = "enrolled") AS enrolled
                FROM subjects sub';
        $params = [];
        if ($teacherId !== null) {
            $sql .= ' WHERE sub.teacher_id = :tid1
                       OR sub.class_id IN (SELECT id FROM classes WHERE teacher_id = :tid2)';
            $params = ['tid1' => $teacherId, 'tid2' => $teacherId];
        }
        $sql .= ' ORDER BY sub.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Academic years for filter dropdowns: the academic_years catalogue
     * first (DB-driven, migration 019), then any older year still
     * referenced by enrollments, with the computed current pair last.
     */
    public function academicYears(): array
    {
        $catalogue = [];
        try {
            $catalogue = $this->db->query(
                'SELECT name FROM academic_years ORDER BY is_current DESC, name DESC'
            )->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            // table not migrated yet → fall back to enrollment data
        }
        $years = $this->db->query('SELECT DISTINCT academic_year FROM enrollments ORDER BY academic_year DESC')
                          ->fetchAll(PDO::FETCH_COLUMN);
        $merged = array_values(array_unique(array_merge($catalogue, $years)));
        $current = date('Y') . '/' . (date('Y') + 1);
        if (!in_array($current, $merged, true)) {
            array_unshift($merged, $current);
        }
        return $merged;
    }
}
