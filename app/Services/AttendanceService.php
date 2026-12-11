<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Student;
use App\Models\Subject;
use PDO;

/**
 * ATTENDANCE layer: roster assembly and bulk register saves, including the
 * automatic notifications that follow a save (absence notices, low-attendance
 * alerts) and the audit trail entry.
 */
class AttendanceService
{
    private PDO $db;
    private Attendance $model;
    private Student $students;

    public const STATUSES = ['present', 'absent', 'late', 'excused'];

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new Attendance($db);
        $this->students = new Student($db);
    }

    public function model(): Attendance
    {
        return $this->model;
    }

    /**
     * Roster of enrolled students for a subject+date (or general/class students when $subjectId === 0),
     * with any existing attendance merged in — the markup sheet the UI renders.
     * Optional class filter narrows the roster to one class.
     */
    public function sheet(int $subjectId, string $date, string $academicYear, ?int $classId = null, string $search = ''): array
    {
        $existing = [];
        foreach ($this->model->forSubject($subjectId, $date, $academicYear, $classId) as $row) {
            $existing[(int) $row['student_id']] = $row;
        }

        if ($subjectId > 0) {
            $students = $this->students->bySubject($subjectId, $academicYear, $classId);
            // If no explicit subject enrollments exist yet, fall back to the subject's assigned class (or selected class)
            if (!$students) {
                $sub = (new Subject($this->db))->find($subjectId);
                $fallbackClassId = $classId ?: (!empty($sub['class_id']) ? (int) $sub['class_id'] : null);
                if ($fallbackClassId !== null) {
                    $students = $this->students->byClassOrAll($fallbackClassId, $search);
                }
            }
        } else {
            $students = $this->students->byClassOrAll($classId, $search);
        }

        $roster = [];
        foreach ($students as $student) {
            if ($search !== '' && $subjectId > 0) {
                $hay = strtolower(($student['full_name'] ?? '') . ' ' . ($student['reg_number'] ?? '') . ' ' . ($student['class_name'] ?? ''));
                if (!str_contains($hay, strtolower($search))) {
                    continue;
                }
            }
            $sid = (int) $student['id'];
            $roster[] = $student + [
                'status'     => $existing[$sid]['status'] ?? 'present',
                'remarks'    => $existing[$sid]['remarks'] ?? '',
                'has_record' => isset($existing[$sid]),
            ];
        }
        return $roster;
    }

    /**
     * Save the whole sheet at once: [student_id => [status, remarks]].
     * The register itself becomes an attendance_sessions row (migration
     * 021) and every mark links to it. Class + slot times are stamped on
     * the session when the register was opened from the timetable. Also
     * fires automatic notifications: absent notices to the students
     * affected, and low-attendance alerts to admins.
     */
    public function saveSheet(int $subjectId, string $date, array $marks, ?int $recordedBy,
                              string $academicYear = '', ?int $classId = null,
                              ?string $startTime = null, ?string $endTime = null): int
    {
        $count = 0;
        $notifier = new NotificationService($this->db);
        $subjectName = $subjectId > 0
            ? ((new Subject($this->db))->find($subjectId)['name'] ?? ('subject #' . $subjectId))
            : 'General Attendance';
        $absentees = [];
        $sessionId = (new AttendanceSession($this->db))->findOrCreate(
            $subjectId, $date, $academicYear ?: (date('Y') . '/' . (date('Y') + 1)), $recordedBy, $classId, $startTime, $endTime);

        foreach ($marks as $studentId => $mark) {
            $status = $mark['status'] ?? 'present';
            if (!in_array($status, self::STATUSES, true)) {
                continue;
            }
            $this->model->mark((int) $studentId, $subjectId > 0 ? $subjectId : null, $date, $status, $mark['remarks'] ?: null, $recordedBy, $sessionId);
            $count++;
            if ($status === 'absent') {
                $absentees[] = (int) $studentId;
            }
        }

        foreach ($absentees as $studentId) {
            $notifier->notifyAbsent($studentId, $subjectName, $date, $recordedBy);
        }
        // Low-attendance check for everyone just marked (needs a sample of
        // at least 5 records before alerts fire).
        foreach ($marks as $studentId => $_) {
            $rate = $this->model->studentRate((int) $studentId);
            if ($rate['total'] >= 5 && $rate['rate'] !== null && $rate['rate'] < 75.0) {
                $notifier->notifyLowAttendance((int) $studentId, (float) $rate['rate'], $recordedBy);
            }
        }

        AuditService::log('attendance_save', 'attendance', null,
            "Saved {$count} records for subject #{$subjectId} on {$date}");
        return $count;
    }

    /**
     * Validate one mark against the allowed statuses.
     */
    public static function isValidStatus(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }
}
