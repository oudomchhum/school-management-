<?php

namespace App\Models;

use PDO;

class Student
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'created_at DESC'): string
    {
        $allowed = ['created_at', 'full_name', 'reg_number', 'status', 'class_id', 'email', 'phone', 'course', 'year_of_study', 'academic_year'];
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
            'SELECT s.*, c.name AS class_name, u.username AS account_username, u.visible_password AS account_password
             FROM students s
             LEFT JOIN classes c ON c.id = s.class_id
             LEFT JOIN users u   ON u.id = s.user_id
             ORDER BY s.' . $orderBy
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM students WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM students WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function userIdOf(int $studentId): ?int
    {
        $stmt = $this->db->prepare('SELECT user_id FROM students WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $studentId]);
        $uid = $stmt->fetchColumn();
        return $uid === false || $uid === null ? null : (int) $uid;
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO students (reg_number, full_name, email, phone, course, year_of_study, academic_year, class_id, status)
                VALUES (:reg_number, :full_name, :email, :phone, :course, :year_of_study, :academic_year, :class_id, :status)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'reg_number'    => $data['reg_number'],
            'full_name'     => $data['full_name'],
            'email'         => $data['email'] ?? null,
            'phone'         => $data['phone'] ?? null,
            'course'        => $data['course'] ?? null,
            'year_of_study' => $data['year_of_study'] ?? null,
            'academic_year' => $data['academic_year'] ?? null,
            'class_id'      => !empty($data['class_id']) ? (int) $data['class_id'] : null,
            'status'        => $data['status'] ?? 'active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE students SET
                    reg_number    = :reg_number,
                    full_name     = :full_name,
                    email         = :email,
                    phone         = :phone,
                    course        = :course,
                    year_of_study = :year_of_study,
                    academic_year = :academic_year,
                    class_id      = :class_id,
                    status        = :status
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'reg_number'    => $data['reg_number'],
            'full_name'     => $data['full_name'],
            'email'         => $data['email'] ?? null,
            'phone'         => $data['phone'] ?? null,
            'course'        => $data['course'] ?? null,
            'year_of_study' => $data['year_of_study'] ?? null,
            'academic_year' => $data['academic_year'] ?? null,
            'class_id'      => !empty($data['class_id']) ? (int) $data['class_id'] : null,
            'status'        => $data['status'] ?? 'active',
            'id'            => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM students WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(string $status = 'active'): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM students WHERE status = :s');
        $stmt->execute(['s' => $status]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Search + paginate the student list.
     * Returns ['rows' => ..., 'total' => matched rows, 'pages' => page count].
     */
    public function search(string $query, int $page = 1, int $perPage = 15, string $orderBy = 's.full_name ASC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy, 's.full_name ASC');
        $where = '1 = 1';
        $params = [];
        if ($query !== '') {
            // Native prepares don't allow reusing one named parameter,
            // so give each LIKE its own.
            $where = '(s.full_name LIKE :q1 OR s.reg_number LIKE :q2 OR s.course LIKE :q3)';
            $params = ['q1' => '%' . $query . '%', 'q2' => '%' . $query . '%', 'q3' => '%' . $query . '%'];
        }

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM students s WHERE $where"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);
        $sql = "SELECT s.*, c.name AS class_name, u.username AS account_username, u.visible_password AS account_password
                FROM students s
                LEFT JOIN classes c ON c.id = s.class_id
                LEFT JOIN users u   ON u.id = s.user_id
                WHERE $where
                ORDER BY $orderBy
                LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows'  => $stmt->fetchAll(),
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Students enrolled in a given subject (for attendance/grades sheets).
     * Optional class filter narrows to one class's students.
     */
    public function bySubject(int $subjectId, string $academicYear, ?int $classId = null): array
    {
        $sql = 'SELECT s.id, s.reg_number, s.full_name, s.class_id, s.course, s.year_of_study, c.name AS class_name
                FROM students s
                JOIN enrollments e ON e.student_id = s.id
                LEFT JOIN classes c ON c.id = s.class_id
                WHERE e.subject_id = :sid AND e.academic_year = :ay AND e.status = "enrolled"';
        $params = ['sid' => $subjectId, 'ay' => $academicYear];
        if ($classId !== null) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        $sql .= ' ORDER BY s.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Active students filtered by optional class and search string
     * (used by the general/class Attendance Table on students.php and attendance.php).
     */
    public function byClassOrAll(?int $classId = null, string $search = ''): array
    {
        $sql = 'SELECT s.id, s.reg_number, s.full_name, s.class_id, s.course, s.year_of_study, c.name AS class_name
                FROM students s
                LEFT JOIN classes c ON c.id = s.class_id
                WHERE s.status = "active"';
        $params = [];
        if ($classId !== null && $classId > 0) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        if ($search !== '') {
            $sql .= ' AND (s.full_name LIKE :q1 OR s.reg_number LIKE :q2 OR s.course LIKE :q3)';
            $params['q1'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
            $params['q3'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY s.full_name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Students that have no login account yet (for bulk generation).
     */
    public function withoutAccount(): array
    {
        return $this->db->query(
            'SELECT id, reg_number, full_name, email FROM students
             WHERE user_id IS NULL AND status = "active"
             ORDER BY full_name'
        )->fetchAll();
    }

    public function linkUser(int $studentId, int $userId): bool
    {
        $stmt = $this->db->prepare('UPDATE students SET user_id = :uid WHERE id = :id');
        return $stmt->execute(['uid' => $userId, 'id' => $studentId]);
    }
}
