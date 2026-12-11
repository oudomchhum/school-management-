<?php

namespace App\Models;

use PDO;

class Attendance
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Register for one subject + date (or general day attendance when $subjectId === 0),
     * joined with student data. Optional class filter matches how the roster is assembled.
     */
    public function forSubject(int $subjectId, string $date, string $academicYear, ?int $classId = null): array
    {
        if ($subjectId <= 0) {
            $sql = 'SELECT a.*, s.reg_number, s.full_name AS student_name
                    FROM attendance a
                    JOIN students s ON s.id = a.student_id
                    WHERE a.subject_id IS NULL AND a.attendance_date = :d';
            $params = ['d' => $date];
            if ($classId !== null && $classId > 0) {
                $sql .= ' AND s.class_id = :cid';
                $params['cid'] = $classId;
            }
            $sql .= ' ORDER BY s.full_name';
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        }

        $sql = 'SELECT a.*, s.reg_number, s.full_name AS student_name
                FROM attendance a
                JOIN students s ON s.id = a.student_id
                WHERE a.subject_id = :sid AND a.attendance_date = :d
                  AND s.id IN (SELECT student_id FROM enrollments
                               WHERE subject_id = :sid2 AND academic_year = :ay AND status = "enrolled")';
        $params = ['sid' => $subjectId, 'sid2' => $subjectId, 'd' => $date, 'ay' => $academicYear];
        if ($classId !== null) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        $sql .= ' ORDER BY s.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Upsert one record (student, subject, date) — UNIQUE key makes this idempotent.
     * $sessionId links the mark to its attendance_sessions row (nullable
     * for legacy data). Handles NULL subject_id (general daily attendance) safely.
     */
    public function mark(int $studentId, ?int $subjectId, string $date, string $status, ?string $remarks, ?int $recordedBy, ?int $sessionId = null): void
    {
        if ($subjectId === null || $subjectId <= 0) {
            $find = $this->db->prepare(
                'SELECT id FROM attendance
                 WHERE student_id = :sid AND subject_id IS NULL AND attendance_date = :d
                 LIMIT 1'
            );
            $find->execute(['sid' => $studentId, 'd' => $date]);
            $existingId = $find->fetchColumn();
            if ($existingId !== false) {
                $upd = $this->db->prepare(
                    'UPDATE attendance
                     SET session_id = COALESCE(:session_id, session_id),
                         status = :status,
                         remarks = :remarks,
                         recorded_by = :recorded_by
                     WHERE id = :id'
                );
                $upd->execute([
                    'session_id'  => $sessionId,
                    'status'      => $status,
                    'remarks'     => $remarks,
                    'recorded_by' => $recordedBy,
                    'id'          => (int) $existingId,
                ]);
                return;
            }
            $subjectId = null;
        }

        $sql = 'INSERT INTO attendance (student_id, session_id, subject_id, attendance_date, status, remarks, recorded_by)
                VALUES (:student_id, :session_id, :subject_id, :d, :status, :remarks, :recorded_by)
                ON DUPLICATE KEY UPDATE
                    session_id = COALESCE(VALUES(session_id), session_id),
                    status = VALUES(status),
                    remarks = VALUES(remarks),
                    recorded_by = VALUES(recorded_by)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'student_id'  => $studentId,
            'session_id'  => $sessionId,
            'subject_id'  => $subjectId,
            'd'           => $date,
            'status'      => $status,
            'remarks'     => $remarks,
            'recorded_by' => $recordedBy,
        ]);
    }

    /**
     * A student's own attendance history.
     */
    public function forStudent(int $studentId, int $limit = 200): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT a.*, sub.code AS subject_code, sub.name AS subject_name
             FROM attendance a
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             WHERE a.student_id = :sid
             ORDER BY a.attendance_date DESC, sub.name
             LIMIT :limit'
        );
        $stmt->bindValue('sid', $studentId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Recent register entries (admin/registrar overview + audit trail view).
     */
    public function recent(int $limit = 50): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT a.*, s.reg_number, s.full_name, sub.code AS subject_code
             FROM attendance a
             JOIN students s ON s.id = a.student_id
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             ORDER BY a.attendance_date DESC, s.full_name
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Per-student status totals within an optional subject/date window.
     */
    public function summary(?int $subjectId = null, string $from = '', string $to = ''): array
    {
        $sql = 'SELECT s.id AS student_id, s.reg_number, s.full_name,
                       SUM(a.status = "present") AS present,
                       SUM(a.status = "absent")  AS absent,
                       SUM(a.status = "late")    AS late,
                       SUM(a.status = "excused") AS excused,
                       COUNT(a.id)               AS total
                FROM students s
                JOIN attendance a ON a.student_id = s.id';
        $where = [];
        $params = [];
        if ($subjectId !== null) {
            $where[] = 'a.subject_id = :sid';
            $params['sid'] = $subjectId;
        }
        if ($from !== '') {
            $where[] = 'a.attendance_date >= :from';
            $params['from'] = $from;
        }
        if ($to !== '') {
            $where[] = 'a.attendance_date <= :to';
            $params['to'] = $to;
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' GROUP BY s.id, s.reg_number, s.full_name ORDER BY s.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countToday(): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM attendance WHERE attendance_date = CURDATE()');
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * Monthly totals per student for one calendar month ("YYYY-MM"),
     * with the same rate rule as everywhere else: present+excused attend.
     * Optional class/subject filters narrow the month register.
     */
    public function monthlySummary(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        $sql = 'SELECT s.id AS student_id, s.reg_number, s.full_name, c.name AS class_name,
                       SUM(a.status = "present") AS present,
                       SUM(a.status = "absent")  AS absent,
                       SUM(a.status = "late")    AS late,
                       SUM(a.status = "excused") AS excused,
                       COUNT(a.id)               AS total
                FROM students s
                JOIN attendance a ON a.student_id = s.id
                LEFT JOIN classes c ON c.id = s.class_id
                WHERE DATE_FORMAT(a.attendance_date, "%Y-%m") = :m';
        $params = ['m' => $month];
        if ($classId !== null) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        if ($subjectId !== null) {
            $sql .= ' AND a.subject_id = :sid';
            $params['sid'] = $subjectId;
        }
        $sql .= ' GROUP BY s.id, s.reg_number, s.full_name, c.name ORDER BY s.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Day-by-day totals inside one calendar month ("YYYY-MM") — the
     * monthly sheet's daily breakdown. Rate uses present+excused.
     */
    public function monthlyDaily(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        $sql = 'SELECT a.attendance_date AS day,
                       SUM(a.status = "present") + SUM(a.status = "excused") AS attending,
                       COUNT(*) AS total
                FROM attendance a
                JOIN students s ON s.id = a.student_id
                WHERE DATE_FORMAT(a.attendance_date, "%Y-%m") = :m';
        $params = ['m' => $month];
        if ($classId !== null) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        if ($subjectId !== null) {
            $sql .= ' AND a.subject_id = :sid';
            $params['sid'] = $subjectId;
        }
        $sql .= ' GROUP BY a.attendance_date ORDER BY a.attendance_date';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['rate'] = (int) $row['total'] > 0
                ? round((int) $row['attending'] / (int) $row['total'] * 100, 1)
                : 0;
        }
        return $rows;
    }

    /**
     * Excel-style month matrix for the register page: every enrolled
     * student × every date that has marks in the month. Returns
     * ['days' => ['2026-08-01', …], 'rows' => [['student_id', 'reg_number',
     * 'full_name', 'cells' => [day => status], 'present'|'absent'|'late'|
     * 'excused'|'total', 'rate'], …]] with students ordered by name.
     */
    public function monthGrid(string $month, ?int $classId = null, ?int $subjectId = null): array
    {
        $sql = 'SELECT a.attendance_date AS day, a.status, a.student_id,
                       st.reg_number, st.full_name
                FROM attendance a
                JOIN students st ON st.id = a.student_id
                WHERE DATE_FORMAT(a.attendance_date, "%Y-%m") = :m';
        $params = ['m' => $month];
        if ($classId !== null) {
            $sql .= ' AND st.class_id = :cid';
            $params['cid'] = $classId;
        }
        if ($subjectId !== null) {
            $sql .= ' AND a.subject_id = :sid';
            $params['sid'] = $subjectId;
        }
        $sql .= ' ORDER BY st.full_name, a.attendance_date';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $days = [];
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $sid = (int) $r['student_id'];
            if (!isset($rows[$sid])) {
                $rows[$sid] = [
                    'student_id' => $sid,
                    'reg_number' => $r['reg_number'],
                    'full_name'  => $r['full_name'],
                    'cells'      => [],
                    'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0,
                    'total'   => 0,
                ];
            }
            $day = (string) $r['day'];
            $rows[$sid]['cells'][$day] = $r['status'];
            $rows[$sid][$r['status']]++;
            $rows[$sid]['total']++;
            if (!in_array($day, $days, true)) {
                $days[] = $day;
            }
        }
        sort($days);
        foreach ($rows as &$row) {
            $attended = $row['present'] + $row['excused'];
            $row['rate'] = $row['total'] > 0
                ? round($attended / $row['total'] * 100, 1) : null;
        }
        return ['days' => $days, 'rows' => array_values($rows)];
    }

    /**
     * One student's attendance rate (present+excused count as attending).
     */
    public function studentRate(int $studentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(status = "present"), 0) AS present,
                    COALESCE(SUM(status = "excused"), 0) AS excused,
                    COALESCE(SUM(status = "late"), 0)     AS late,
                    COALESCE(SUM(status = "absent"), 0)   AS absent,
                    COUNT(*)                              AS total
             FROM attendance WHERE student_id = :sid'
        );
        $stmt->execute(['sid' => $studentId]);
        $row = $stmt->fetch() ?: [];
        $row['rate'] = $row['total'] > 0
            ? round(((int) $row['present'] + (int) $row['excused']) / (int) $row['total'] * 100, 1)
            : null;
        return $row;
    }

    /**
     * Batch attendance rates for a list of student IDs (one query).
     * Returns [student_id => ['present', 'absent', 'late', 'excused', 'total', 'rate']].
     */
    public function ratesFor(array $studentIds, ?int $subjectId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn($id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT student_id,
                       COALESCE(SUM(status = 'present'), 0) AS present,
                       COALESCE(SUM(status = 'absent'), 0)  AS absent,
                       COALESCE(SUM(status = 'late'), 0)    AS late,
                       COALESCE(SUM(status = 'excused'), 0) AS excused,
                       COUNT(*)                             AS total
                FROM attendance
                WHERE student_id IN ($placeholders)";
        $params = $ids;
        if ($subjectId !== null && $subjectId > 0) {
            $sql .= ' AND subject_id = ?';
            $params[] = $subjectId;
        }
        $sql .= ' GROUP BY student_id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $tot = (int) $r['total'];
            $p   = (int) $r['present'];
            $e   = (int) $r['excused'];
            $out[(int) $r['student_id']] = [
                'present' => $p,
                'absent'  => (int) $r['absent'],
                'late'    => (int) $r['late'],
                'excused' => $e,
                'total'   => $tot,
                'rate'    => $tot > 0 ? round(($p + $e) / $tot * 100, 1) : null,
            ];
        }
        return $out;
    }

    /**
     * Today's absent/late students (dashboard alert list).
     */
    public function absentToday(): array
    {
        $stmt = $this->db->query(
            'SELECT a.status, a.attendance_date, s.reg_number, s.full_name, sub.code AS subject_code
             FROM attendance a
             JOIN students s ON s.id = a.student_id
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             WHERE a.attendance_date = CURDATE() AND a.status IN ("absent", "late")
             ORDER BY s.full_name'
        );
        return $stmt->fetchAll();
    }

    /**
     * Daily attendance rate for the last N days (dashboard chart).
     */
    public function trend(int $days = 14): array
    {
        $stmt = $this->db->prepare(
            'SELECT attendance_date AS day,
                    COALESCE(SUM(status = "present") + SUM(status = "excused"), 0) AS attending,
                    COUNT(*) AS total
             FROM attendance
             WHERE attendance_date >= CURDATE() - INTERVAL :d DAY
             GROUP BY attendance_date
             ORDER BY day'
        );
        $stmt->bindValue('d', $days, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['rate'] = $row['total'] > 0 ? round($row['attending'] / $row['total'] * 100, 1) : 0;
        }
        return $rows;
    }

    /**
     * Register entries recorded by one user (teacher dashboard).
     */
    public function recentBy(int $userId, int $limit = 5): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT a.*, s.reg_number, s.full_name, sub.code AS subject_code
             FROM attendance a
             JOIN students s ON s.id = a.student_id
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             WHERE a.recorded_by = :uid
             ORDER BY a.attendance_date DESC, a.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
