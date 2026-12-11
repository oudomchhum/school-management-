<?php

namespace App\Models;

use PDO;

class Teacher
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'created_at DESC'): string
    {
        $allowed = ['created_at', 'full_name', 'staff_number', 'department', 'specialization', 'status', 'email', 'phone'];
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
            "SELECT t.*, u.username AS account_username, u.visible_password AS account_password
             FROM teachers t
             LEFT JOIN users u ON u.id = t.user_id
             ORDER BY t.$orderBy"
        );
        return $stmt->fetchAll();
    }

    /**
     * Filtered listing — optional text query, status and login-account filter.
     */
    public function search(string $q = '', string $status = '', string $login = ''): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $like    = '%' . $q . '%';
            $where[] = '(t.staff_number LIKE :q1 OR t.full_name LIKE :q2 OR t.email LIKE :q3'
                . ' OR t.phone LIKE :q4 OR t.department LIKE :q5 OR t.specialization LIKE :q6)';
            foreach (['q1', 'q2', 'q3', 'q4', 'q5', 'q6'] as $key) {
                $params[$key] = $like;
            }
        }
        if (in_array($status, ['active', 'inactive'], true)) {
            $where[]        = 't.status = :status';
            $params['status'] = $status;
        }
        if ($login === 'has') {
            $where[] = 'u.username IS NOT NULL';
        } elseif ($login === 'none') {
            $where[] = 'u.username IS NULL';
        }

        $sql = 'SELECT t.*, u.username AS account_username, u.visible_password AS account_password
                FROM teachers t
                LEFT JOIN users u ON u.id = t.user_id';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY t.full_name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM teachers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM teachers WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function userIdOf(int $teacherId): ?int
    {
        $stmt = $this->db->prepare('SELECT user_id FROM teachers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $teacherId]);
        $uid = $stmt->fetchColumn();
        return $uid === false || $uid === null ? null : (int) $uid;
    }

    public function withoutAccount(): array
    {
        return $this->db->query(
            'SELECT id, staff_number, full_name, email FROM teachers
             WHERE user_id IS NULL AND status = "active"
             ORDER BY full_name'
        )->fetchAll();
    }

    public function linkUser(int $teacherId, int $userId): bool
    {
        $stmt = $this->db->prepare('UPDATE teachers SET user_id = :uid WHERE id = :id');
        return $stmt->execute(['uid' => $userId, 'id' => $teacherId]);
    }

    /**
     * Resolve the free-text department to the departments catalogue.
     */
    private function departmentIdFor(?string $department): ?int
    {
        if ($department === null || trim($department) === '') {
            return null;
        }
        try {
            return (new \App\Models\Department($this->db))->findOrCreate($department);
        } catch (\Throwable) {
            return null;
        }
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO teachers (staff_number, full_name, email, phone, department, department_id, specialization, status)
                VALUES (:staff_number, :full_name, :email, :phone, :department, :department_id, :specialization, :status)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'staff_number'   => $data['staff_number'],
            'full_name'      => $data['full_name'],
            'email'          => $data['email'] ?? null,
            'phone'          => $data['phone'] ?? null,
            'department'     => $data['department'] ?? null,
            'department_id'  => $this->departmentIdFor($data['department'] ?? null),
            'specialization' => $data['specialization'] ?? null,
            'status'         => $data['status'] ?? 'active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE teachers SET
                    staff_number   = :staff_number,
                    full_name      = :full_name,
                    email          = :email,
                    phone          = :phone,
                    department     = :department,
                    department_id  = :department_id,
                    specialization = :specialization,
                    status         = :status
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'staff_number'   => $data['staff_number'],
            'full_name'      => $data['full_name'],
            'email'          => $data['email'] ?? null,
            'phone'          => $data['phone'] ?? null,
            'department'     => $data['department'] ?? null,
            'department_id'  => $this->departmentIdFor($data['department'] ?? null),
            'specialization' => $data['specialization'] ?? null,
            'status'         => $data['status'] ?? 'active',
            'id'             => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM teachers WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(string $status = 'active'): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM teachers WHERE status = :s');
        $stmt->execute(['s' => $status]);
        return (int) $stmt->fetchColumn();
    }
}
