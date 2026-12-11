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

    /**
     * Infer the assessment type ('quiz', 'assignment', 'project', 'exam')
     * from its label (e.g. "Quiz 1".."Quiz 10", "Assignment 2", "Midterm", "Final")
     * with fallback to an explicit type if valid.
     */
    public static function inferType(string $name, ?string $explicitType = null): string
    {
        $clean = strtolower(trim($name));
        if ($clean !== '') {
            if (preg_match('/\bquiz\b|^q\s*\d+\b/i', $clean)) {
                return 'quiz';
            }
            if (preg_match('/\b(assign|assignment|homework|hw|task|coursework)\b/i', $clean)) {
                return 'assignment';
            }
            if (preg_match('/\b(project|presentation|lab|practical)\b/i', $clean)) {
                return 'project';
            }
            if (preg_match('/\b(exam|midterm|mid-term|final|test)\b/i', $clean)) {
                return 'exam';
            }
        }
        $explicit = strtolower(trim((string) $explicitType));
        if (in_array($explicit, self::TYPES, true)) {
            return $explicit;
        }
        return 'exam';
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
     * Get-or-create by (subject, term, name). Type is inferred or validated;
     * if the assessment already exists, keeps type and max_score in sync.
     */
    public function findOrCreate(int $subjectId, string $term, string $name,
                                 string $type = 'exam', float $maxScore = 100.0, ?int $createdBy = null): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $type = self::inferType($name, $type);
        if ($maxScore <= 0) {
            $maxScore = 100.0;
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT id, type, max_score FROM assessments
                 WHERE subject_id = :sid AND term = :term AND LOWER(name) = LOWER(:n)
                 LIMIT 1'
            );
            $stmt->execute(['sid' => $subjectId, 'term' => $term, 'n' => $name]);
            $existing = $stmt->fetch();
            if ($existing) {
                $id = (int) $existing['id'];
                if ($existing['type'] !== $type || abs((float) $existing['max_score'] - $maxScore) > 0.0001) {
                    $this->db->prepare(
                        'UPDATE assessments SET type = :t, max_score = :max WHERE id = :id'
                    )->execute(['t' => $type, 'max' => $maxScore, 'id' => $id]);
                }
                return $id;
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
                $row = $stmt->fetch();
                $id = $row ? $row['id'] : false;
            }
            return $id ? (int) $id : null;
        } catch (\PDOException) {
            return null;
        }
    }
}
