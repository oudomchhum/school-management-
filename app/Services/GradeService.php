<?php

namespace App\Services;

use App\Models\Assessment;

/**
 * Grading scale and calculation engine used across grades and reports.
 * One place to tune thresholds and aggregate Quizzes (Quiz 1..N),
 * Assignments, Projects, and Exams into category and subject totals.
 */
class GradeService
{
    public static function letter(?float $percentage): string
    {
        if ($percentage === null) {
            return '-';
        }
        return match (true) {
            $percentage >= 90 => 'A',
            $percentage >= 80 => 'B',
            $percentage >= 70 => 'C',
            $percentage >= 60 => 'D',
            $percentage >= 50 => 'E',
            default           => 'F',
        };
    }

    public static function passes(?float $percentage): bool
    {
        return $percentage !== null && $percentage >= 50;
    }

    /**
     * Sort assessment descriptors in logical academic order:
     *   1. Quizzes in natural numeric order (Quiz, Quiz 1, Quiz 2, ..., Quiz 10)
     *   2. Assignments & Projects in natural numeric order
     *   3. Exams (Midterm before Final, then natural order)
     *
     * @param array<string, array{key: string, name: string, type: string, max_score: float}> $catalog
     * @return array<string, array{key: string, name: string, type: string, max_score: float}>
     */
    public static function sortAssessmentCatalog(array $catalog): array
    {
        $typeOrder = [
            'quiz'       => 1,
            'assignment' => 2,
            'project'    => 3,
            'exam'       => 4,
        ];
        uasort($catalog, static function (array $a, array $b) use ($typeOrder): int {
            $ta = $typeOrder[$a['type'] ?? 'exam'] ?? 9;
            $tb = $typeOrder[$b['type'] ?? 'exam'] ?? 9;
            if ($ta !== $tb) {
                return $ta <=> $tb;
            }
            $na = strtolower(trim($a['name'] ?? ''));
            $nb = strtolower(trim($b['name'] ?? ''));
            if (($a['type'] ?? '') === 'exam') {
                $examRank = static function (string $n): int {
                    if (str_contains($n, 'mid')) return 1;
                    if (str_contains($n, 'final')) return 3;
                    return 2;
                };
                $ra = $examRank($na);
                $rb = $examRank($nb);
                if ($ra !== $rb) {
                    return $ra <=> $rb;
                }
            }
            return strnatcasecmp($na, $nb);
        });
        return $catalog;
    }

    /**
     * Find the next sequential quiz number (e.g. if Quiz 1..5 exist, returns 6).
     *
     * @param array<int|string, mixed> $assessmentNamesOrCatalog
     */
    public static function nextQuizNumber(array $assessmentNamesOrCatalog, int $minDefault = 5): int
    {
        $maxNum = $minDefault;
        foreach ($assessmentNamesOrCatalog as $k => $item) {
            $name = is_array($item) ? (string) ($item['name'] ?? $k) : (string) $item;
            if (preg_match('/\bquiz\s*(\d+)\b/i', $name, $m)) {
                $n = (int) $m[1];
                if ($n > $maxNum) {
                    $maxNum = $n;
                }
            }
        }
        return $maxNum + 1;
    }

    /**
     * Summarize a student's grade rows (for a subject + term) by category
     * (quiz, assignment, project, exam) and overall total.
     * Every Quiz (Quiz 1, Quiz 2, Quiz 3, Quiz 4, Quiz 5, ...), Assignment,
     * Project, and Exam is included in both its category subtotal and the
     * overall subject calculation.
     */
    public static function summarizeStudentGrades(array $grades): array
    {
        $categories = [
            'quiz'       => ['score_sum' => 0.0, 'max_sum' => 0.0, 'count' => 0, 'percentage' => null, 'letter' => '-', 'items' => []],
            'assignment' => ['score_sum' => 0.0, 'max_sum' => 0.0, 'count' => 0, 'percentage' => null, 'letter' => '-', 'items' => []],
            'project'    => ['score_sum' => 0.0, 'max_sum' => 0.0, 'count' => 0, 'percentage' => null, 'letter' => '-', 'items' => []],
            'exam'       => ['score_sum' => 0.0, 'max_sum' => 0.0, 'count' => 0, 'percentage' => null, 'letter' => '-', 'items' => []],
        ];

        $totalScore = 0.0;
        $totalMax   = 0.0;
        $allItems   = [];

        foreach ($grades as $g) {
            $name  = trim((string) ($g['assessment'] ?? 'exam'));
            $type  = Assessment::inferType($name, $g['assessment_type'] ?? null);
            $score = (float) ($g['score'] ?? 0);
            $max   = (float) ($g['max_score'] ?? 100);
            if ($max <= 0) {
                continue;
            }
            $pct = round($score / $max * 100, 1);
            $item = [
                'id'         => isset($g['id']) ? (int) $g['id'] : null,
                'name'       => $name,
                'type'       => $type,
                'score'      => $score,
                'max_score'  => $max,
                'percentage' => $pct,
                'letter'     => self::letter($pct),
                'remarks'    => (string) ($g['remarks'] ?? ''),
            ];
            $categories[$type]['score_sum'] += $score;
            $categories[$type]['max_sum']   += $max;
            $categories[$type]['count']++;
            $categories[$type]['items'][] = $item;

            $totalScore += $score;
            $totalMax   += $max;
            $allItems[]  = $item;
        }

        foreach ($categories as $t => &$cat) {
            $cat['score_sum']  = round($cat['score_sum'], 2);
            $cat['max_sum']    = round($cat['max_sum'], 2);
            $cat['percentage'] = $cat['max_sum'] > 0 ? round($cat['score_sum'] / $cat['max_sum'] * 100, 1) : null;
            $cat['letter']     = self::letter($cat['percentage']);
        }
        unset($cat);

        // Combined coursework (assignments + projects) helper for compact tables
        $cwScore = round($categories['assignment']['score_sum'] + $categories['project']['score_sum'], 2);
        $cwMax   = round($categories['assignment']['max_sum'] + $categories['project']['max_sum'], 2);
        $cwPct   = $cwMax > 0 ? round($cwScore / $cwMax * 100, 1) : null;
        $categories['coursework'] = [
            'score_sum'  => $cwScore,
            'max_sum'    => $cwMax,
            'count'      => $categories['assignment']['count'] + $categories['project']['count'],
            'percentage' => $cwPct,
            'letter'     => self::letter($cwPct),
            'items'      => array_merge($categories['assignment']['items'], $categories['project']['items']),
        ];

        $overallPct = $totalMax > 0 ? round($totalScore / $totalMax * 100, 2) : null;

        return [
            'categories'  => $categories,
            'items'       => $allItems,
            'total_count' => count($allItems),
            'score_sum'   => round($totalScore, 2),
            'max_sum'     => round($totalMax, 2),
            'percentage'  => $overallPct,
            'letter'      => self::letter($overallPct),
            'passed'      => self::passes($overallPct),
        ];
    }

    /**
     * Build a full per-student calculation matrix for a subject + term:
     * - Columns for all recorded Quizzes (Quiz 1, Quiz 2, Quiz 3, Quiz 4, Quiz 5, ...),
     *   Assignments/Projects, and Exams
     * - Per-student Quiz Subtotal & %, Assignment Subtotal & %, Exam Subtotal & %,
     *   Overall Score (sum / max), Overall %, and Final Letter Grade.
     */
    public static function buildSubjectCalculationMatrix(array $roster, array $grades): array
    {
        $recordedAssessments = [];
        $gradesByStudent = [];

        foreach ($grades as $g) {
            $sid   = (int) $g['student_id'];
            $aName = trim((string) ($g['assessment'] ?? 'exam'));
            $key   = strtolower($aName);
            $type  = Assessment::inferType($aName, $g['assessment_type'] ?? null);
            $max   = (float) ($g['max_score'] ?? 100);

            if ($key !== '' && !isset($recordedAssessments[$key])) {
                $recordedAssessments[$key] = [
                    'key'       => $key,
                    'name'      => $aName,
                    'type'      => $type,
                    'max_score' => $max,
                ];
            }
            $gradesByStudent[$sid][] = $g;
        }

        $recordedAssessments = self::sortAssessmentCatalog($recordedAssessments);

        $quizColumns       = array_values(array_filter($recordedAssessments, static fn($a) => $a['type'] === 'quiz'));
        $assignmentColumns = array_values(array_filter($recordedAssessments, static fn($a) => in_array($a['type'], ['assignment', 'project'], true)));
        $examColumns       = array_values(array_filter($recordedAssessments, static fn($a) => $a['type'] === 'exam'));

        // Map roster students + any graded student not in roster
        $studentMap = [];
        foreach ($roster as $st) {
            $sid = (int) $st['id'];
            $studentMap[$sid] = [
                'id'         => $sid,
                'reg_number' => $st['reg_number'] ?? '',
                'full_name'  => $st['full_name'] ?? '',
                'class_name' => $st['class_name'] ?? $st['course'] ?? '—',
            ];
        }
        foreach ($grades as $g) {
            $sid = (int) $g['student_id'];
            if (!isset($studentMap[$sid])) {
                $studentMap[$sid] = [
                    'id'         => $sid,
                    'reg_number' => $g['reg_number'] ?? '',
                    'full_name'  => $g['student_name'] ?? ('Student #' . $sid),
                    'class_name' => '—',
                ];
            }
        }

        $rows = [];
        foreach ($studentMap as $sid => $stInfo) {
            $stGrades = $gradesByStudent[$sid] ?? [];
            $summary  = self::summarizeStudentGrades($stGrades);
            $byKey    = [];
            foreach ($summary['items'] as $it) {
                $byKey[strtolower($it['name'])] = $it;
            }
            $rows[] = [
                'student' => $stInfo,
                'by_key'  => $byKey,
                'summary' => $summary,
            ];
        }

        return [
            'assessments'        => $recordedAssessments,
            'quiz_columns'       => $quizColumns,
            'assignment_columns' => $assignmentColumns,
            'exam_columns'       => $examColumns,
            'rows'               => $rows,
        ];
    }
}
