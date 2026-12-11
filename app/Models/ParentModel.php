<?php

namespace App\Models;

use PDO;

/**
 * ParentModel — "Parent" is a reserved word in PHP, hence the name.
 */
class ParentModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'p.full_name ASC'): string
    {
        $allowed = ['full_name', 'phone', 'created_at'];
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

    public function all(string $orderBy = 'p.full_name ASC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $stmt = $this->db->query(
            "SELECT p.*, u.username AS account_username, u.visible_password AS account_password,
                    (SELECT COUNT(*) FROM parent_student ps WHERE ps.parent_id = p.id) AS children_count
             FROM parents p
             LEFT JOIN users u ON u.id = p.user_id
             ORDER BY $orderBy"
        );
        return $stmt->fetchAll();
    }

    /**
     * Filtered listing — optional text query (name, phone, child name or
     * registration number) and login-account filter.
     */
    public function search(string $q = '', string $login = ''): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $like    = '%' . $q . '%';
            $where[] = '(p.full_name LIKE :q1 OR p.phone LIKE :q2 OR EXISTS (
                SELECT 1 FROM parent_student ps
                JOIN students s ON s.id = ps.student_id
                WHERE ps.parent_id = p.id AND (s.full_name LIKE :q3 OR s.reg_number LIKE :q4)))';
            foreach (['q1', 'q2', 'q3', 'q4'] as $key) {
                $params[$key] = $like;
            }
        }
        if ($login === 'has') {
            $where[] = 'u.username IS NOT NULL';
        } elseif ($login === 'none') {
            $where[] = 'u.username IS NULL';
        }

        $sql = "SELECT p.*, u.username AS account_username, u.visible_password AS account_password,
                    (SELECT COUNT(*) FROM parent_student ps WHERE ps.parent_id = p.id) AS children_count
                FROM parents p
                LEFT JOIN users u ON u.id = p.user_id";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY p.full_name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM parents WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM parents WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare('INSERT INTO parents (full_name, phone) VALUES (:full_name, :phone)');
        $stmt->execute([
            'full_name' => $data['full_name'],
            'phone'     => $data['phone'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare('UPDATE parents SET full_name = :full_name, phone = :phone WHERE id = :id');
        return $stmt->execute([
            'full_name' => $data['full_name'],
            'phone'     => $data['phone'] ?? null,
            'id'        => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM parents WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Children (student rows) linked to a parent.
     */
    public function childrenOf(int $parentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT s.id, s.reg_number, s.full_name, s.course, s.class_id, c.name AS class_name
             FROM parent_student ps
             JOIN students s ON s.id = ps.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE ps.parent_id = :pid
             ORDER BY s.full_name'
        );
        $stmt->execute(['pid' => $parentId]);
        return $stmt->fetchAll();
    }

    /**
     * Parents (with login usernames) linked to a student — used to fan
     * out absence / low-attendance notices.
     */
    public function parentsOf(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.full_name, p.phone, p.user_id, u.username
             FROM parent_student ps
             JOIN parents p ON p.id = ps.parent_id
             LEFT JOIN users u ON u.id = p.user_id
             WHERE ps.student_id = :sid'
        );
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * Replace a parent's children links with the given student ids.
     */
    public function syncChildren(int $parentId, array $studentIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $studentIds)));
        $this->db->prepare('DELETE FROM parent_student WHERE parent_id = :pid')->execute(['pid' => $parentId]);
        $stmt = $this->db->prepare('INSERT IGNORE INTO parent_student (parent_id, student_id) VALUES (:pid, :sid)');
        foreach ($ids as $sid) {
            if ($sid > 0) {
                $stmt->execute(['pid' => $parentId, 'sid' => $sid]);
            }
        }
    }

    public function withoutAccount(): array
    {
        return $this->db->query(
            'SELECT id, full_name, phone FROM parents WHERE user_id IS NULL ORDER BY full_name'
        )->fetchAll();
    }

    public function linkUser(int $parentId, int $userId): bool
    {
        $stmt = $this->db->prepare('UPDATE parents SET user_id = :uid WHERE id = :id');
        return $stmt->execute(['uid' => $userId, 'id' => $parentId]);
    }
}
