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
        $label = trim((string) ($data['assessment'] ?? 'exam')) ?: 'exam';
        $type  = Assessment::inferType($label, $data['assessment_type'] ?? null);
        if (!$assessmentId) {
            $assessmentId = (int) ((new Assessment($this->db))->findOrCreate(
                (int) $data['subject_id'],
                (string) $data['term'],
                $label,
                $type,
                $max,
                $recordedBy
            ) ?? 0);
        }
        $data['assessment']      = $label;
        $data['assessment_type'] = $type;
        $data['assessment_id']   = $assessmentId ?: null;

        // Upsert guard: if this student already has a grade row for the
        // same subject + term + assessment, update it instead of creating
        // a duplicate row that would double-count in grade calculations.
        $existing = $this->model->findForStudentAssessment(
            (int) $data['student_id'],
            (int) $data['subject_id'],
            (string) $data['term'],
            $label,
            $assessmentId ?: null
        );
        if ($existing) {
            $this->update((int) $existing['id'], [
                'score'         => $score,
                'max_score'     => $max,
                'remarks'       => $data['remarks'] ?? null,
                'assessment_id' => $assessmentId ?: null,
            ]);
            return (int) $existing['id'];
        }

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
            $label, $score, $max, false, $recordedBy);
        return $id;
    }

    /**
     * Save or update scores in bulk from the Teacher Score Input Table (mark sheet).
     *
     * @param array<int|string, array{score?: string|float|null, remarks?: string|null}> $rows
     * @return array{created: int, updated: int, total: int}
     */
    public function saveSheet(
        int $subjectId,
        string $term,
        string $assessmentLabel,
        string $assessmentType,
        float $maxScore,
        array $rows,
        ?int $recordedBy,
        ?int $assessmentId = null
    ): array {
        $assessmentLabel = trim($assessmentLabel);
        if ($assessmentLabel === '') {
            throw new \InvalidArgumentException('Choose an assessment or enter a new assessment name.');
        }
        if ($maxScore <= 0) {
            throw new \InvalidArgumentException('Max score must be greater than 0.');
        }

        $assessmentType = Assessment::inferType($assessmentLabel, $assessmentType);

        if (!$assessmentId || $assessmentId <= 0) {
            $assessmentId = (int) ((new Assessment($this->db))->findOrCreate(
                $subjectId,
                $term,
                $assessmentLabel,
                $assessmentType,
                $maxScore,
                $recordedBy
            ) ?? 0);
        }

        $created = 0;
        $updated = 0;

        foreach ($rows as $studentId => $entry) {
            $studentId = (int) $studentId;
            if ($studentId <= 0) {
                continue;
            }
            $rawScore = isset($entry['score']) ? trim((string) $entry['score']) : '';
            if ($rawScore === '') {
                continue;
            }
            if (!is_numeric($rawScore)) {
                throw new \InvalidArgumentException("Invalid score '{$rawScore}' for student #{$studentId}.");
            }
            $score = (float) $rawScore;
            if ($score < 0 || $score > $maxScore) {
                throw new \InvalidArgumentException("Score must be between 0 and {$maxScore}.");
            }
            $remarks = isset($entry['remarks']) && trim((string) $entry['remarks']) !== ''
                ? trim((string) $entry['remarks'])
                : null;

            $existing = $this->model->findForStudentAssessment(
                $studentId,
                $subjectId,
                $term,
                $assessmentLabel,
                $assessmentId ?: null
            );

            if ($existing) {
                $sameScore   = abs((float) $existing['score'] - $score) < 0.0001;
                $sameMax     = abs((float) $existing['max_score'] - $maxScore) < 0.0001;
                $sameRemarks = (string) ($existing['remarks'] ?? '') === (string) ($remarks ?? '');
                $sameAssess  = (int) ($existing['assessment_id'] ?? 0) === (int) ($assessmentId ?: 0);
                if (!$sameScore || !$sameMax || !$sameRemarks || !$sameAssess) {
                    $this->update((int) $existing['id'], [
                        'score'         => $score,
                        'max_score'     => $maxScore,
                        'remarks'       => $remarks,
                        'assessment_id' => $assessmentId ?: null,
                    ]);
                    $updated++;
                }
            } else {
                $this->store([
                    'student_id'      => $studentId,
                    'subject_id'      => $subjectId,
                    'term'            => $term,
                    'assessment'      => $assessmentLabel,
                    'assessment_type' => $assessmentType,
                    'assessment_id'   => $assessmentId ?: null,
                    'score'           => $score,
                    'max_score'       => $maxScore,
                    'remarks'         => $remarks,
                ], $recordedBy);
                $created++;
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'total'   => $created + $updated,
        ];
    }

    public function update(int $id, array $data): bool
    {
        $score = (float) ($data['score'] ?? 0);
        $max   = (float) ($data['max_score'] ?? 100);
        if ($max <= 0 || $score < 0 || $score > $max) {
            throw new \InvalidArgumentException("Score must be between 0 and {$max}.");
        }
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::log('update', 'grade', $id, 'Score updated to ' . $score);
            $grade = $this->model->find($id);
            if ($grade) {
                $this->notifyStudent((int) $grade['student_id'], (int) $grade['subject_id'],
                    $grade['assessment'], $score, (float) ($data['max_score'] ?? $grade['max_score']),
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
