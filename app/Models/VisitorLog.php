<?php

namespace App\Models;

use PDO;

/**
 * VisitorLog — front desk visitor register (module 'visitor_log').
 * One row per visit: who came, who they came to see, time in / out.
 */
class VisitorLog
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(string $date = '', string $q = ''): array
    {
        $sql = 'SELECT v.*, u.username AS recorded_by_name
                FROM visitors v
                LEFT JOIN users u ON u.id = v.recorded_by';
        $where = [];
        $params = [];
        if ($date !== '') {
            $where[] = 'date(v.time_in) = :vdate';
            $params['vdate'] = $date;
        }
        if ($q !== '') {
            $where[] = '(v.visitor_name LIKE :q OR v.phone LIKE :q OR v.purpose LIKE :q OR v.person_to_visit LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY v.time_in DESC, v.id DESC LIMIT 200';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM visitors WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO visitors (visitor_name, phone, organization, person_to_visit, purpose, time_in, time_out, recorded_by)
             VALUES (:visitor_name, :phone, :organization, :person_to_visit, :purpose, :time_in, :time_out, :recorded_by)'
        );
        $stmt->execute([
            'visitor_name'    => $data['visitor_name'],
            'phone'           => $data['phone'] ?? null,
            'organization'    => $data['organization'] ?? null,
            'person_to_visit' => $data['person_to_visit'] ?? null,
            'purpose'         => $data['purpose'] ?? null,
            'time_in'         => $data['time_in'],
            'time_out'        => $data['time_out'] ?? null,
            'recorded_by'     => $data['recorded_by'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE visitors SET visitor_name = :visitor_name, phone = :phone,
                    organization = :organization, person_to_visit = :person_to_visit,
                    purpose = :purpose, time_in = :time_in, time_out = :time_out,
                    updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        return $stmt->execute([
            'visitor_name'    => $data['visitor_name'],
            'phone'           => $data['phone'] ?? null,
            'organization'    => $data['organization'] ?? null,
            'person_to_visit' => $data['person_to_visit'] ?? null,
            'purpose'         => $data['purpose'] ?? null,
            'time_in'         => $data['time_in'],
            'time_out'        => $data['time_out'] ?? null,
            'id'              => $id,
        ]);
    }

    public function checkOut(int $id, string $when): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE visitors SET time_out = :when, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND time_out IS NULL'
        );
        return $stmt->execute(['when' => $when, 'id' => $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM visitors WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function countOn(string $date): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM visitors WHERE date(time_in) = :d');
        $stmt->execute(['d' => $date]);
        return (int) $stmt->fetchColumn();
    }

    public function countInside(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM visitors WHERE time_out IS NULL')->fetchColumn();
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM visitors')->fetchColumn();
    }
}
