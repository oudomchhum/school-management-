<?php

namespace App\Models;

use PDO;

/**
 * Department — catalogue of teaching departments. teachers.department
 * stays free-text; teachers.department_id links to this table and the
 * model keeps the two in step (see Teacher::create/update).
 */
class Department
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT d.*, COUNT(t.id) AS teacher_count
             FROM departments d
             LEFT JOIN teachers t ON t.department_id = d.id
             GROUP BY d.id ORDER BY d.name'
        )->fetchAll();
    }

    /** Names for datalists/dropdowns. */
    public function options(): array
    {
        try {
            return $this->db->query('SELECT name FROM departments ORDER BY name')
                            ->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return [];
        }
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM departments WHERE name = :n LIMIT 1');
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
            $this->db->prepare('INSERT IGNORE INTO departments (name) VALUES (:n)')
                     ->execute(['n' => $name]);
            return (int) $this->db->lastInsertId() ?: null;
        } catch (\PDOException) {
            return null;
        }
    }
}
