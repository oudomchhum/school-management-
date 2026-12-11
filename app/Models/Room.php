<?php

namespace App\Models;

use PDO;

/**
 * Room — catalogue of physical rooms used by the timetable.
 * teacher_schedules.room stays free-text; room_id is the structured
 * link, resolved automatically when slots are saved.
 */
class Room
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT r.*, COUNT(ts.id) AS slot_count
             FROM rooms r
             LEFT JOIN teacher_schedules ts ON ts.room_id = r.id
             GROUP BY r.id ORDER BY r.name'
        )->fetchAll();
    }

    /** Active room names for datalists/dropdowns. */
    public function options(): array
    {
        try {
            return $this->db->query('SELECT name FROM rooms WHERE is_active = 1 ORDER BY name')
                            ->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return [];
        }
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM rooms WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM rooms WHERE name = :n LIMIT 1');
        $stmt->execute(['n' => trim($name)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Get-or-create by name → id. Null for blank input or DB failure.
     */
    public function findOrCreate(?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        try {
            $existing = $this->findByName($name);
            if ($existing) {
                return (int) $existing['id'];
            }
            $this->db->prepare('INSERT IGNORE INTO rooms (name) VALUES (:n)')
                     ->execute(['n' => $name]);
            return (int) $this->db->lastInsertId() ?: null;
        } catch (\PDOException) {
            return null;
        }
    }
}
