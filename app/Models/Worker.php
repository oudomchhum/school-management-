<?php

namespace App\Models;

use PDO;

class Worker
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function getDb(): PDO
    {
        return $this->db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'created_at DESC'): string
    {
        $allowed = ['created_at', 'full_name', 'employee_id', 'department', 'designation', 'status', 'email', 'phone'];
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
            'SELECT w.*, u.username AS account_username, u.visible_password AS account_password
             FROM workers w
             LEFT JOIN users u ON u.id = w.user_id
             ORDER BY w.' . $orderBy
        );
        return $stmt->fetchAll();
    }

    /**
     * Filtered listing — optional text query and status filter.
     */
    public function search(string $q = '', string $status = ''): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $like    = '%' . $q . '%';
            $where[] = '(w.employee_id LIKE :q1 OR w.full_name LIKE :q2 OR w.email LIKE :q3'
                . ' OR w.phone LIKE :q4 OR w.department LIKE :q5 OR w.designation LIKE :q6)';
            foreach (['q1', 'q2', 'q3', 'q4', 'q5', 'q6'] as $key) {
                $params[$key] = $like;
            }
        }
        if (in_array($status, ['active', 'inactive'], true)) {
            $where[]        = 'w.status = :status';
            $params['status'] = $status;
        }

        $sql = 'SELECT w.*, u.username AS account_username, u.visible_password AS account_password
                FROM workers w
                LEFT JOIN users u ON u.id = w.user_id';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY w.full_name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM workers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM workers WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO workers (employee_id, full_name, email, phone, department, designation, status)
                VALUES (:employee_id, :full_name, :email, :phone, :department, :designation, :status)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'employee_id' => $data['employee_id'],
            'full_name'   => $data['full_name'],
            'email'       => $data['email'] ?? null,
            'phone'       => $data['phone'] ?? null,
            'department'  => $data['department'] ?? null,
            'designation' => $data['designation'] ?? null,
            'status'      => $data['status'] ?? 'active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE workers SET
                    employee_id = :employee_id,
                    full_name   = :full_name,
                    email       = :email,
                    phone       = :phone,
                    department  = :department,
                    designation = :designation,
                    status      = :status
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'employee_id' => $data['employee_id'],
            'full_name'   => $data['full_name'],
            'email'       => $data['email'] ?? null,
            'phone'       => $data['phone'] ?? null,
            'department'  => $data['department'] ?? null,
            'designation' => $data['designation'] ?? null,
            'status'      => $data['status'] ?? 'active',
            'id'          => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM workers WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(string $status = 'active'): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM workers WHERE status = :s');
        $stmt->execute(['s' => $status]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Workers that have no login account yet (for bulk generation).
     */
    public function withoutAccount(): array
    {
        return $this->db->query(
            'SELECT id, employee_id, full_name, email FROM workers
             WHERE user_id IS NULL AND status = "active"
             ORDER BY full_name'
        )->fetchAll();
    }

    public function linkUser(int $workerId, int $userId): bool
    {
        $stmt = $this->db->prepare('UPDATE workers SET user_id = :uid WHERE id = :id');
        return $stmt->execute(['uid' => $userId, 'id' => $workerId]);
    }

    public function userIdOf(int $workerId): ?int
    {
        $stmt = $this->db->prepare('SELECT user_id FROM workers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $workerId]);
        $uid = $stmt->fetchColumn();
        return $uid === false || $uid === null ? null : (int) $uid;
    }
}
