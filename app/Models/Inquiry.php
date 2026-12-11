<?php

namespace App\Models;

use PDO;

/**
 * Inquiry — front desk record of an incoming admission inquiry
 * (module 'inquiries'). Tracks a prospective family from first
 * contact to enrollment: new → contacted → follow_up → enrolled,
 * or closed.
 */
class Inquiry
{
    public const STATUSES = ['new', 'contacted', 'follow_up', 'enrolled', 'closed'];
    public const SOURCES  = ['walk_in', 'phone', 'facebook', 'referral', 'website', 'other'];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(string $status = '', string $q = ''): array
    {
        $sql = 'SELECT i.*, u.username AS recorded_by_name
                FROM inquiries i
                LEFT JOIN users u ON u.id = i.recorded_by';
        $where = [];
        $params = [];
        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $where[] = 'i.status = :status';
            $params['status'] = $status;
        }
        if ($q !== '') {
            $where[] = '(i.contact_name LIKE :q OR i.phone LIKE :q OR i.student_name LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY i.created_at DESC, i.id DESC LIMIT 200';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM inquiries WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO inquiries (contact_name, phone, email, student_name, interested_class,
                    source, message, status, follow_up_date, notes, recorded_by)
             VALUES (:contact_name, :phone, :email, :student_name, :interested_class,
                    :source, :message, :status, :follow_up_date, :notes, :recorded_by)'
        );
        $stmt->execute([
            'contact_name'     => $data['contact_name'],
            'phone'            => $data['phone'] ?? null,
            'email'            => $data['email'] ?? null,
            'student_name'     => $data['student_name'] ?? null,
            'interested_class' => $data['interested_class'] ?? null,
            'source'           => $data['source'] ?? 'walk_in',
            'message'          => $data['message'] ?? null,
            'status'           => $data['status'] ?? 'new',
            'follow_up_date'   => $data['follow_up_date'] ?? null,
            'notes'            => $data['notes'] ?? null,
            'recorded_by'      => $data['recorded_by'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE inquiries SET contact_name = :contact_name, phone = :phone, email = :email,
                    student_name = :student_name, interested_class = :interested_class,
                    source = :source, message = :message, status = :status,
                    follow_up_date = :follow_up_date, notes = :notes,
                    updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        return $stmt->execute([
            'contact_name'     => $data['contact_name'],
            'phone'            => $data['phone'] ?? null,
            'email'            => $data['email'] ?? null,
            'student_name'     => $data['student_name'] ?? null,
            'interested_class' => $data['interested_class'] ?? null,
            'source'           => $data['source'] ?? 'walk_in',
            'message'          => $data['message'] ?? null,
            'status'           => $data['status'] ?? 'new',
            'follow_up_date'   => $data['follow_up_date'] ?? null,
            'notes'            => $data['notes'] ?? null,
            'id'               => $id,
        ]);
    }

    public function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $stmt = $this->db->prepare(
            'UPDATE inquiries SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        return $stmt->execute(['status' => $status, 'id' => $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM inquiries WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function countByStatus(string $status): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM inquiries WHERE status = :s');
        $stmt->execute(['s' => $status]);
        return (int) $stmt->fetchColumn();
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM inquiries')->fetchColumn();
    }
}
