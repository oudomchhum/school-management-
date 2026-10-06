<?php

namespace App\Models;

use PDO;

/**
 * AcademicYear — catalogue of school years ("2026/2027"), seeded from
 * live data by migration 019. The free-text academic_year columns on
 * students/enrollments stay authoritative at rest; this table drives
 * the dropdowns and marks which year is current.
 */
class AcademicYear
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT * FROM academic_years ORDER BY is_current DESC, name DESC'
        )->fetchAll();
    }

    /**
     * Year names for filter/entry dropdowns (current first, newest next).
     * Falls back to years seen in enrollments when the catalogue is empty.
     */
    public function options(): array
    {
        try {
            $names = $this->db->query(
                'SELECT name FROM academic_years ORDER BY is_current DESC, name DESC'
            )->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            $names = [];
        }
        if (!$names) {
            $names = $this->db->query(
                'SELECT DISTINCT academic_year FROM enrollments ORDER BY academic_year DESC'
            )->fetchAll(PDO::FETCH_COLUMN);
        }
        $current = $this->computedCurrent();
        if (!in_array($current, $names, true)) {
            array_unshift($names, $current);
        }
        return $names;
    }

    public function currentName(): string
    {
        try {
            $name = $this->db->query('SELECT name FROM academic_years WHERE is_current = 1 LIMIT 1')
                             ->fetchColumn();
            if ($name) {
                return (string) $name;
            }
        } catch (\PDOException) {
            // fall through
        }
        return $this->computedCurrent();
    }

    private function computedCurrent(): string
    {
        return date('Y') . '/' . (date('Y') + 1);
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM academic_years WHERE name = :n LIMIT 1');
        $stmt->execute(['n' => $name]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Get-or-create by name. Returns the row id or null on failure.
     */
    public function findOrCreate(string $name): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $existing = $this->findByName($name);
        if ($existing) {
            return (int) $existing['id'];
        }
        $stmt = $this->db->prepare('INSERT IGNORE INTO academic_years (name) VALUES (:n)');
        $stmt->execute(['n' => $name]);
        return (int) $this->db->lastInsertId() ?: null;
    }
}
