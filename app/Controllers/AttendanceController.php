<?php

namespace App\Controllers;

use App\Models\Attendance;
use App\Services\AttendanceService;
use PDO;

/**
 * Thin handler over AttendanceService: request-facing wrapper that keeps the
 * public API used by public/attendance.php and the route tables unchanged.
 */
class AttendanceController
{
    private AttendanceService $service;
    private Attendance $model;

    public function __construct(PDO $db)
    {
        $this->service = new AttendanceService($db);
        $this->model = $this->service->model();
    }

    /**
     * Roster of enrolled students for a subject+date, with any existing
     * attendance merged in — the markup sheet the UI renders.
     */
    public function sheet(int $subjectId, string $date, string $academicYear, ?int $classId = null, string $search = ''): array
    {
        return $this->service->sheet($subjectId, $date, $academicYear, $classId, $search);
    }

    /**
     * Save the whole sheet at once: [student_id => [status, remarks]].
     * Fires absence/low-attendance notifications and writes the audit entry.
     */
    public function saveSheet(int $subjectId, string $date, array $marks, ?int $recordedBy,
                              string $academicYear = '', ?int $classId = null,
                              ?string $startTime = null, ?string $endTime = null): int
    {
        return $this->service->saveSheet($subjectId, $date, $marks, $recordedBy, $academicYear, $classId, $startTime, $endTime);
    }

    public function recent(int $limit = 50): array
    {
        return $this->model->recent($limit);
    }

    public function forStudent(int $studentId): array
    {
        return $this->model->forStudent($studentId);
    }
}
