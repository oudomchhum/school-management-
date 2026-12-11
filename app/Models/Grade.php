<?php

namespace App\Models;

use PDO;

class Grade
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * All grades for one subject + term (teacher's mark sheet).
     */
    public function forSubject(int $subjectId, string $term): array
    {
        $stmt = $this->db->prepare(
            'SELECT g.*, s.reg_number, s.full_name AS student_name,
                    a.type AS assessment_type
             FROM grades g
             JOIN students s ON s.id = g.student_id
             LEFT JOIN assessments a ON a.id = g.assessment_id
             WHERE g.subject_id = :sid AND g.term = :term
             ORDER BY s.full_name, g.id'
        );
        $stmt->execute(['sid' => $subjectId, 'term' => $term]);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM grades WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Find an existing grade row for a student + subject + term + assessment
     * so bulk mark-sheet saves can upsert cleanly without duplicates.
     */
    public function findForStudentAssessment(int $studentId, int $subjectId, string $term, string $assessment, ?int $assessmentId = null): ?array
    {
        if ($assessmentId !== null && $assessmentId > 0) {
            $stmt = $this->db->prepare(
                'SELECT * FROM grades
                 WHERE student_id = :stid AND subject_id = :subid AND term = :term
                   AND (assessment_id = :aid OR LOWER(assessment) = LOWER(:assess))
                 ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([
                'stid'   => $studentId,
                'subid'  => $subjectId,
                'term'   => $term,
                'aid'    => $assessmentId,
                'assess' => $assessment,
            ]);
        } else {
            $stmt = $this->db->prepare(
                'SELECT * FROM grades
                 WHERE student_id = :stid AND subject_id = :subid AND term = :term
                   AND LOWER(assessment) = LOWER(:assess)
                 ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([
                'stid'   => $studentId,
                'subid'  => $subjectId,
                'term'   => $term,
                'assess' => $assessment,
            ]);
        }
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data, ?int $recordedBy): int
    {
        $sql = 'INSERT INTO grades (student_id, enrollment_id, assessment_id, subject_id, term, assessment, score, max_score, remarks, recorded_by)
                VALUES (:student_id, :enrollment_id, :assessment_id, :subject_id, :term, :assessment, :score, :max_score, :remarks, :recorded_by)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'student_id'     => (int) $data['student_id'],
            'enrollment_id'  => !empty($data['enrollment_id']) ? (int) $data['enrollment_id'] : null,
            'assessment_id'  => !empty($data['assessment_id']) ? (int) $data['assessment_id'] : null,
            'subject_id'     => (int) $data['subject_id'],
            'term'           => $data['term'],
            'assessment'     => $data['assessment'] ?? 'exam',
            'score'          => (float) $data['score'],
            'max_score'      => (float) ($data['max_score'] ?? 100),
            'remarks'        => $data['remarks'] ?? null,
            'recorded_by'    => $recordedBy,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        if (array_key_exists('assessment_id', $data) && !empty($data['assessment_id'])) {
            $sql = 'UPDATE grades SET
                        score         = :score,
                        max_score     = :max_score,
                        remarks       = :remarks,
                        assessment_id = :assessment_id
                    WHERE id = :id';
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                'score'         => (float) $data['score'],
                'max_score'     => (float) ($data['max_score'] ?? 100),
                'remarks'       => $data['remarks'] ?? null,
                'assessment_id' => (int) $data['assessment_id'],
                'id'            => $id,
            ]);
        }
        $sql = 'UPDATE grades SET
                    score     = :score,
                    max_score = :max_score,
                    remarks   = :remarks
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'score'     => (float) $data['score'],
            'max_score' => (float) ($data['max_score'] ?? 100),
            'remarks'   => $data['remarks'] ?? null,
            'id'        => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM grades WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    /**
     * A student's grades, newest term first (student's own view).
     */
    public function forStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT g.*, sub.code AS subject_code, sub.name AS subject_name, sub.credits,
                    a.type AS assessment_type
             FROM grades g
             JOIN subjects sub ON sub.id = g.subject_id
             LEFT JOIN assessments a ON a.id = g.assessment_id
             WHERE g.student_id = :sid
             ORDER BY g.term DESC, sub.name, g.id'
        );
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * Per-student weighted average per subject for a term (report cards).
     */
    public function subjectAverages(?int $subjectId = null, string $term = ''): array
    {
        $sql = 'SELECT s.id AS student_id, s.reg_number, s.full_name,
                       sub.id AS subject_id, sub.code AS subject_code, sub.name AS subject_name, sub.credits,
                       g.term,
                       COUNT(g.id) AS items,
                       ROUND(SUM(g.score), 2) AS score_sum,
                       ROUND(SUM(g.max_score), 2) AS max_sum,
                       ROUND(SUM(g.score) / NULLIF(SUM(g.max_score), 0) * 100, 2) AS percentage
                FROM grades g
                JOIN students s ON s.id = g.student_id
                JOIN subjects sub ON sub.id = g.subject_id';
        $where = [];
        $params = [];
        if ($subjectId !== null) {
            $where[] = 'g.subject_id = :sid';
            $params['sid'] = $subjectId;
        }
        if ($term !== '') {
            $where[] = 'g.term = :term';
            $params['term'] = $term;
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' GROUP BY s.id, s.reg_number, s.full_name, sub.id, sub.code, sub.name, sub.credits, g.term ORDER BY s.full_name, sub.name, g.term DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Per-student × per-subject aggregate for ONE class + term — the raw
     * material of the class result sheet. Only student×subject pairs that
     * have marks appear; subjects without marks come from the caller.
     * $subjectIds whitelists the columns (teacher scoping).
     */
    public function classResults(int $classId, string $term, array $subjectIds = []): array
    {
        $sql = 'SELECT s.id AS student_id, s.reg_number, s.full_name,
                       sub.id AS subject_id, sub.code AS subject_code,
                       sub.name AS subject_name, sub.credits,
                       SUM(g.score) AS score_sum, SUM(g.max_score) AS max_sum
                FROM grades g
                JOIN students s  ON s.id  = g.student_id
                JOIN subjects sub ON sub.id = g.subject_id
                WHERE s.class_id = :cid AND g.term = :term';
        $params = ['cid' => $classId, 'term' => $term];
        if ($subjectIds) {
            $marks = implode(',', array_map(static fn($id) => (int) $id, $subjectIds));
            $sql .= " AND g.subject_id IN ($marks)";
        }
        $sql .= ' GROUP BY s.id, s.reg_number, s.full_name, sub.id, sub.code, sub.name, sub.credits
                 ORDER BY s.full_name, sub.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Subjects attached to one class — result-sheet columns.
     */
    public static function subjectsOfClass(PDO $db, int $classId): array
    {
        $stmt = $db->prepare(
            'SELECT id, code, name FROM subjects WHERE class_id = :cid ORDER BY name'
        );
        $stmt->execute(['cid' => $classId]);
        return $stmt->fetchAll();
    }

    /**
     * Performance on marks ENTERED during one calendar month ("YYYY-MM").
     * Same SUM/SUM rule as the term averages; every grade row carries a
     * created_at stamp (base schema), so history is fully covered.
     * Optional class/subject filters narrow the month.
     */
    public function monthlySummary(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        $sql = 'SELECT s.id AS student_id, s.reg_number, s.full_name,
                       sub.code AS subject_code, sub.name AS subject_name, c.name AS class_name,
                       COUNT(g.id) AS items,
                       ROUND(SUM(g.score) / NULLIF(SUM(g.max_score), 0) * 100, 2) AS percentage
                FROM grades g
                JOIN students s ON s.id = g.student_id
                JOIN subjects sub ON sub.id = g.subject_id
                LEFT JOIN classes c ON c.id = s.class_id
                WHERE DATE_FORMAT(g.created_at, "%Y-%m") = :m';
        $params = ['m' => $month];
        if ($classId !== null) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        if ($subjectId !== null) {
            $sql .= ' AND g.subject_id = :sid';
            $params['sid'] = $subjectId;
        }
        $sql .= ' GROUP BY s.id, s.reg_number, s.full_name, sub.code, sub.name, c.name ORDER BY s.full_name, sub.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
