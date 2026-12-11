<?php

namespace App\Models;

use PDO;

/**
 * Semester — terms inside an academic year ("Term 1", "Semester 2"…).
 *
 * Historical grade/invoice term strings look like "2026/2027 - Term 1";
 * termOptions() produces exactly those labels so existing data and new
 * dropdowns agree.
 */
class Semester
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT s.*, ay.name AS year_name
             FROM semesters s
             JOIN academic_years ay ON ay.id = s.academic_year_id
             ORDER BY ay.name DESC, s.id'
        )->fetchAll();
    }

    /**
     * "2026/2027 - Term 1"-style labels for entry dropdowns.
     * Current year first, then newest → oldest, terms in insert order.
     */
    public function termOptions(): array
    {
        try {
            $rows = $this->db->query(
                'SELECT ay.name AS year_name, s.name AS semester_name, ay.is_current
                 FROM semesters s
                 JOIN academic_years ay ON ay.id = s.academic_year_id
                 ORDER BY ay.is_current DESC, ay.name DESC, s.id'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return [];
        }
        $labels = [];
        foreach ($rows as $r) {
            $labels[] = $r['year_name'] . ' - ' . $r['semester_name'];
        }
        return $labels;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM semesters WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Split a legacy term label ("2026/2027 - Term 1") into
     * [academicYear, semesterName] — nulls when it doesn't parse.
     */
    public static function splitTermLabel(string $term): array
    {
        $parts = array_map('trim', explode(' - ', $term, 2));
        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            return [$parts[0], $parts[1]];
        }
        return [null, null];
    }
}
