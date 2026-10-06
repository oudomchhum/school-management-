<?php

namespace App\Controllers;

use App\Services\ReportService;
use PDO;

class ReportController
{
    private ReportService $reports;

    public function __construct(PDO $db)
    {
        $this->reports = new ReportService($db);
    }

    public function overview(): array
    {
        return $this->reports->overview();
    }

    public function attendanceSummary(?int $subjectId = null, string $from = '', string $to = ''): array
    {
        return $this->reports->attendanceSummary($subjectId, $from, $to);
    }

    public function monthlyAttendance(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        return $this->reports->monthlyAttendance($month, $classId, $subjectId);
    }

    public function monthlyAttendanceDaily(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        return $this->reports->monthlyAttendanceDaily($month, $classId, $subjectId);
    }

    public function monthlyGrades(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        return $this->reports->monthlyGrades($month, $classId, $subjectId);
    }

    public function classResultSheet(int $classId, string $term, array $subjectIds = []): array
    {
        return $this->reports->classResultSheet($classId, $term, $subjectIds);
    }

    public function gradeSummary(?int $subjectId = null, string $term = ''): array
    {
        return $this->reports->gradeSummary($subjectId, $term);
    }

    public function reportCard(int $studentId): array
    {
        return $this->reports->reportCard($studentId);
    }
}
