<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Worker;
use PDO;

/**
 * REPORTS layer. Aggregates data from the other modules into the
 * summaries shown on reports.php (and powers their CSV exports).
 */
class ReportService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Headline numbers for the dashboard cards.
     */
    public function overview(): array
    {
        return [
            'students'       => (new Student($this->db))->count(),
            'teachers'       => (new Teacher($this->db))->count(),
            'workers'        => (new Worker($this->db))->count(),
            'attendance_today' => (new Attendance($this->db))->countToday(),
        ];
    }

    /**
     * Attendance summary per student, optionally scoped.
     */
    public function attendanceSummary(?int $subjectId = null, string $from = '', string $to = ''): array
    {
        return (new Attendance($this->db))->summary($subjectId, $from, $to);
    }

    /**
     * Monthly attendance per student for one calendar month ("YYYY-MM"),
     * optionally narrowed to a class and/or subject.
     */
    public function monthlyAttendance(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        return (new Attendance($this->db))->monthlySummary($month, $classId, $subjectId);
    }

    /**
     * Day-by-day attendance totals inside one calendar month.
     */
    public function monthlyAttendanceDaily(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        return (new Attendance($this->db))->monthlyDaily($month, $classId, $subjectId);
    }

    /**
     * Performance on grade marks entered during one calendar month,
     * per student+subject. Uses grades.created_at (stamped on insert).
     */
    public function monthlyGrades(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        $rows = (new Grade($this->db))->monthlySummary($month, $classId, $subjectId);
        foreach ($rows as &$row) {
            $row['letter'] = GradeService::letter(isset($row['percentage']) ? (float) $row['percentage'] : null);
        }
        return $rows;
    }

    /**
     * Grade summary per student+subject, optionally scoped.
     */
    public function gradeSummary(?int $subjectId = null, string $term = ''): array
    {
        $rows = (new Grade($this->db))->subjectAverages($subjectId, $term);
        foreach ($rows as &$row) {
            $row['letter'] = GradeService::letter((float) $row['percentage']);
        }
        return $rows;
    }

    /**
     * Class result sheet for one class + term: every subject the class
     * studies as a column, each student's per-subject percentage, and a
     * credit-weighted overall average with letter grade and class rank.
     * $subjectIds whitelists the columns (teacher scoping).
     */
    public function classResultSheet(int $classId, string $term, array $subjectIds = []): array
    {
        $subjects = (new Grade($this->db))::subjectsOfClass($this->db, $classId);
        if ($subjectIds) {
            $subjects = array_values(array_filter(
                $subjects,
                static fn($s) => in_array((int) $s['id'], array_map('intval', $subjectIds), true)
            ));
        }

        // Pivot grades into scores[student][subject].
        $students = [];
        foreach ((new Grade($this->db))->classResults($classId, $term, $subjectIds) as $r) {
            $sid = (int) $r['student_id'];
            $students[$sid] ??= [
                'reg_number' => $r['reg_number'],
                'full_name'  => $r['full_name'],
                'scores'     => [],
            ];
            $pct = (float) $r['max_sum'] > 0
                ? round((float) $r['score_sum'] / (float) $r['max_sum'] * 100, 2)
                : null;
            $students[$sid]['scores'][(int) $r['subject_id']] = [
                'percentage' => $pct,
                'credits'    => (int) $r['credits'],
            ];
        }

        // Overall grade of study: credit-weighted mean across marked subjects.
        $rows = [];
        foreach ($students as $sid => $st) {
            $weighted = 0.0;
            $credits  = 0;
            foreach ($st['scores'] as $score) {
                $weighted += ($score['percentage'] ?? 0.0) * $score['credits'];
                $credits  += $score['credits'];
            }
            $average = $credits > 0 ? round($weighted / $credits, 2) : null;
            $rows[] = [
                'student_id' => $sid,
                'reg_number' => $st['reg_number'],
                'full_name'  => $st['full_name'],
                'scores'     => $st['scores'],
                'average'    => $average,
                'letter'     => GradeService::letter($average),
            ] + ['rank' => 0];
        }

        // Rank: dense ranking on average, best first.
        usort($rows, static fn($a, $b) => ($b['average'] ?? -1) <=> ($a['average'] ?? -1));
        $rank = 0;
        $prev = null;
        foreach ($rows as &$row) {
            if ($row['average'] === null) {
                $row['rank'] = null;
                continue;
            }
            if ($prev === null || $row['average'] < $prev) {
                $rank++;
                $prev = $row['average'];
            }
            $row['rank'] = $rank;
        }
        unset($row);

        return ['subjects' => $subjects, 'rows' => $rows, 'term' => $term];
    }

    /**
     * Full report card for one student: attendance + grades per term.
     */
    public function reportCard(int $studentId): array
    {
        $student = (new Student($this->db))->find($studentId);
        if (!$student) {
            return [];
        }
        $grades = (new Grade($this->db))->forStudent($studentId);
        $attendance = (new Attendance($this->db))->forStudent($studentId);

        // Collate grades per term → subject → category & overall percentage.
        $byTerm = [];
        foreach ($grades as $g) {
            $term = $g['term'];
            $key = $g['subject_id'];
            $credits = (int) ($g['credits'] ?? 1);
            if ($credits <= 0) {
                $credits = 1;
            }
            $byTerm[$term][$key] ??= [
                'subject_code' => $g['subject_code'],
                'subject_name' => $g['subject_name'],
                'credits'      => $credits,
                '_rows'        => [],
            ];
            $byTerm[$term][$key]['_rows'][] = $g;
        }
        foreach ($byTerm as $term => &$subjects) {
            $weighted = 0.0;
            $credits = 0;
            foreach ($subjects as &$s) {
                $summary = GradeService::summarizeStudentGrades($s['_rows']);
                $s['percentage'] = $summary['percentage'];
                $s['letter']     = $summary['letter'];
                $s['score_sum']  = $summary['score_sum'];
                $s['max_sum']    = $summary['max_sum'];
                $s['categories'] = $summary['categories'];
                $s['items']      = $summary['items'];
                unset($s['_rows']);
                if ($s['percentage'] !== null) {
                    $weighted += $s['percentage'] * $s['credits'];
                    $credits  += $s['credits'];
                }
            }
            unset($s);
            $byTerm[$term]['_average'] = $credits > 0 ? round($weighted / $credits, 2) : null;
        }
        unset($subjects);

        // Attendance totals for the same student.
        $att = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        foreach ($attendance as $a) {
            $att[$a['status']]++;
        }

        return ['student' => $student, 'terms' => $byTerm, 'attendance' => $att];
    }

    /**
     * Generic CSV export: header row + data rows.
     * Includes formula injection guard: cells starting with =, +, -, @ are prefixed with '
     */
    public static function toCsv(array $headers, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, array_map(
                static function($v) {
                    if ($v === null) {
                        return '';
                    }
                    $str = (string) $v;
                    // Formula injection guard for Excel/LibreOffice
                    if (str_starts_with($str, '=') || str_starts_with($str, '+') ||
                        str_starts_with($str, '-') || str_starts_with($str, '@')) {
                        return "'" . $str;
                    }
                    return $str;
                },
                array_values($row)
            ));
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        return $csv;
    }

    /**
     * Stream a CSV download and exit.
     */
    public static function downloadCsv(string $filename, array $headers, array $rows): never
    {
        AuditService::log('export', 'report', null, 'CSV export: ' . $filename);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo self::toCsv($headers, $rows);
        exit;
    }
}
