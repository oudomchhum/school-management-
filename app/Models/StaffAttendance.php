<?php

namespace App\Models;

use PDO;

/**
 * StaffAttendance — daily check-in/out records for teachers and
 * non-teaching workers (teacher_attendance / worker_attendance tables,
 * migration 021). Both tables share the same shape, so one model
 * drives both.
 */
class StaffAttendance
{
    public const STATUSES = ['present', 'absent', 'late', 'excused', 'leave'];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function table(string $kind): string
    {
        if ($kind === 'worker') {
            return 'worker_attendance';
        }
        return 'teacher_attendance';
    }

    /**
     * Today's register for one kind of staff, joined with names —
     * everyone active appears, with their mark when one exists.
     */
    public function today(string $kind): array
    {
        if ($kind === 'worker') {
            $sql = 'SELECT w.id, w.full_name, w.employee_id AS number, wa.status,
                           wa.check_in, wa.check_out, wa.remarks, wa.att_date
                    FROM workers w
                    LEFT JOIN worker_attendance wa
                        ON wa.worker_id = w.id AND wa.att_date = CURDATE()
                    WHERE w.status = "active"
                    ORDER BY w.full_name';
        } else {
            $sql = 'SELECT t.id, t.full_name, t.staff_number AS number, ta.status,
                           ta.check_in, ta.check_out, ta.remarks, ta.att_date
                    FROM teachers t
                    LEFT JOIN teacher_attendance ta
                        ON ta.teacher_id = t.id AND ta.att_date = CURDATE()
                    WHERE t.status = "active"
                    ORDER BY t.full_name';
        }
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Upsert one staff day row (UNIQUE(person, att_date)).
     */
    public function mark(string $kind, int $personId, string $date, string $status,
                         ?string $checkIn, ?string $checkOut, ?string $remarks, ?int $recordedBy): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid attendance status.');
        }
        $table = $this->table($kind);
        $personKey = $kind === 'worker' ? 'worker_id' : 'teacher_id';
        $stmt = $this->db->prepare(
            "INSERT INTO {$table} ({$personKey}, att_date, status, check_in, check_out, remarks, recorded_by)
             VALUES (:pid, :d, :status, :ci, :co, :remarks, :by)
             ON DUPLICATE KEY UPDATE
                status = VALUES(status), check_in = VALUES(check_in),
                check_out = VALUES(check_out), remarks = VALUES(remarks),
                recorded_by = VALUES(recorded_by)"
        );
        return $stmt->execute([
            'pid'     => $personId,
            'd'       => $date,
            'status'  => $status,
            'ci'      => $checkIn ?: null,
            'co'      => $checkOut ?: null,
            'remarks' => $remarks ?: null,
            'by'      => $recordedBy,
        ]);
    }

    /**
     * Recent entries across both tables for the audit-style list.
     */
    public function recent(int $limit = 30): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT ta.att_date, "teacher" AS kind, t.full_name, t.staff_number AS number,
                    ta.status, ta.check_in, ta.check_out
               FROM teacher_attendance ta JOIN teachers t ON t.id = ta.teacher_id
             UNION ALL
             SELECT wa.att_date, "worker" AS kind, w.full_name, w.employee_id AS number,
                    wa.status, wa.check_in, wa.check_out
               FROM worker_attendance wa JOIN workers w ON w.id = wa.worker_id
             ORDER BY att_date DESC, full_name
             LIMIT ' . $limit
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Present counts for the dashboard cards. */
    public function todayCounts(): array
    {
        $teachers = (int) $this->db->query(
            "SELECT COUNT(*) FROM teacher_attendance WHERE att_date = CURDATE() AND status IN ('present','late')"
        )->fetchColumn();
        $workers = (int) $this->db->query(
            "SELECT COUNT(*) FROM worker_attendance WHERE att_date = CURDATE() AND status IN ('present','late')"
        )->fetchColumn();
        return ['teachers' => $teachers, 'workers' => $workers];
    }
}
