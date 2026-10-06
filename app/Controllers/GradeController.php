<?php

namespace App\Controllers;

use App\Models\Assessment;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Services\AuditService;
use PDO;

class GradeController
{
    private Grade $model;
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new Grade($db);
    }

    public function forSubject(int $subjectId, string $term): array
    {
        return $this->model->forSubject($subjectId, $term);
    }

    public function store(array $data, ?int $recordedBy): int
    {
        $score = (float) $data['score'];
        $max = (float) ($data['max_score'] ?? 100);
        if ($max <= 0 || $score < 0 || $score > $max) {
            throw new \InvalidArgumentException("Score must be between 0 and {$max}.");
        }

        // Link to the assessments catalogue (migration 022): an explicit
        // assessment_id wins; otherwise get-or-create from the label.
        $assessmentId = (int) ($data['assessment_id'] ?? 0);
        $label = (string) ($data['assessment'] ?? 'exam');
        if (!$assessmentId) {
            $assessmentId = (int) ((new Assessment($this->db))->findOrCreate(
                (int) $data['subject_id'],
                (string) $data['term'],
                $label,
                (string) ($data['assessment_type'] ?? $label),
                $max,
                $recordedBy
            ) ?? 0);
        }
        $data['assessment_id'] = $assessmentId ?: null;

        // Grades reference enrollments directly: resolve the row for this
        // student+subject+year ("2026/2027 - Term 1" → "2026/2027").
        $year = trim(explode(' - ', (string) $data['term'], 2)[0]);
        if ($year !== '') {
            $data['enrollment_id'] = (new Enrollment($this->db))->findId(
                (int) $data['student_id'], (int) $data['subject_id'], $year
            );
        } else {
            $data['enrollment_id'] = null;
        }

        $id = $this->model->create($data, $recordedBy);
        AuditService::log('create', 'grade', $id,
            "Grade {$score}/{$max} recorded for student #{$data['student_id']}, subject #{$data['subject_id']} ({$data['term']})");
        $this->notifyStudent((int) $data['student_id'], (int) $data['subject_id'],
            $data['assessment'] ?? 'exam', $score, $max, false, $recordedBy);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::log('update', 'grade', $id, 'Score updated to ' . $data['score']);
            $grade = $this->model->find($id);
            if ($grade) {
                $this->notifyStudent((int) $grade['student_id'], (int) $grade['subject_id'],
                    $grade['assessment'], (float) $data['score'], (float) ($data['max_score'] ?? $grade['max_score']),
                    true, null);
            }
        }
        return $ok;
    }

    private function notifyStudent(int $studentId, int $subjectId, string $assessment,
                                    float $score, float $max, bool $updated, ?int $byUserId): void
    {
        $subject = (new \App\Models\Subject($this->db))->find($subjectId);
        (new \App\Services\NotificationService($this->db))->notifyGrade(
            $studentId, $subject['name'] ?? ('subject #' . $subjectId),
            $assessment, $score, $max, $updated, $byUserId
        );
    }

    public function destroy(int $id): bool
    {
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'grade', $id, '#' . $id);
        }
        return $ok;
    }

    public function forStudent(int $studentId): array
    {
        return $this->model->forStudent($studentId);
    }
}
