<?php

namespace App\Models;

use PDO;

/**
 * Assessment — a graded item defined per subject + term ("Quiz 1",
 * "Final exam"), with its own max score and type. Grades link to an
 * assessment via grades.assessment_id (migration 022) while keeping
 * their legacy free-text `assessment` column in sync.
 */
class Assessment
{
    public const TYPES = ['exam', 'assignment', 'quiz', 'project'];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** Assessments already defined for a subject + term (mark sheets). */
    public function forSubject(int $subjectId, string $term): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, (SELECT COUNT(*) FROM grades g WHERE g.assessment_id = a.id) AS grade_count
             FROM assessments a
             WHERE a.subject_id = :sid AND a.term = :term
             ORDER BY a.id'
        );
        $stmt->execute(['sid' => $subjectId, 'term' => $term]);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM assessments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Get-or-create by (subject, term, name). Type falls back to 'exam'
     * for unknown labels; maxScore is only used on create.
     */
    public function findOrCreate(int $subjectId, string $term, string $name,
                                 string $type = 'exam', float $maxScore = 100.0, ?int $createdBy = null): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT id FROM assessments WHERE subject_id = :sid AND term = :term AND name = :n LIMIT 1'
            );
            $stmt->execute(['sid' => $subjectId, 'term' => $term, 'n' => $name]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
            if (!in_array($type, self::TYPES, true)) {
                $type = 'exam';
            }
            $this->db->prepare(
                'INSERT IGNORE INTO assessments (subject_id, term, name, type, max_score, created_by)
                 VALUES (:sid, :term, :n, :t, :max, :by)'
            )->execute([
                'sid' => $subjectId, 'term' => $term, 'n' => $name,
                't' => $type, 'max' => $maxScore, 'by' => $createdBy,
            ]);
            $id = $this->db->lastInsertId();
            if (!$id) {
                // lost a race → fetch the winner
                $stmt->execute(['sid' => $subjectId, 'term' => $term, 'n' => $name]);
                $id = $stmt->fetchColumn();
            }
            return $id ? (int) $id : null;
        } catch (\PDOException) {
            return null;
        }
    }
}
