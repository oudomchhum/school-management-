<?php

namespace App\Models;

use PDO;

/**
 * AttendanceSession — one row per taught register (subject + date +
 * academic year). Student marks in `attendance` reference their
 * session via attendance.session_id (migration 021).
 */
class AttendanceSession
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Get-or-create the session for a register. The UNIQUE key
     * (session_date, academic_year, subject_key, class_key) makes concurrent
     * saves race-safe: the loser's INSERT IGNORE simply finds the winner's row.
     * Class + slot times come from the timetable when the register is opened
     * from it; both are nullable for general/legacy registers.
     */
    public function findOrCreate(int $subjectId, string $date, string $academicYear, ?int $takenBy = null,
                                 ?int $classId = null, ?string $startTime = null, ?string $endTime = null): ?int
    {
        $match  = ['d' => $date, 'ay' => $academicYear,
                   'sid' => $subjectId ?: null, 'cid' => $classId ?: null];
        $insert = ['sid' => $subjectId ?: null, 'cid' => $classId,
                   'st' => $startTime ?: null, 'et' => $endTime ?: null,
                   'd' => $date, 'ay' => $academicYear, 'by' => $takenBy];
        try {
            $stmt = $this->db->prepare(
                'SELECT id FROM attendance_sessions
                 WHERE session_date = :d AND academic_year = :ay
                   AND subject_key = COALESCE(:sid, 0) AND class_key = COALESCE(:cid, 0)
                 LIMIT 1'
            );
            $stmt->execute($match);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                // Fill in slot context left blank by earlier saves or the
                // migration backfill — COALESCE never overwrites known values.
                if ($classId || $startTime || $endTime) {
                    $this->db->prepare(
                        'UPDATE attendance_sessions SET
                            class_id   = COALESCE(class_id, :cid),
                            start_time = COALESCE(start_time, :st),
                            end_time   = COALESCE(end_time, :et)
                         WHERE id = :id'
                    )->execute(['cid' => $classId, 'st' => $startTime ?: null, 'et' => $endTime ?: null, 'id' => $id]);
                }
                return (int) $id;
            }

            $this->db->prepare(
                'INSERT IGNORE INTO attendance_sessions
                    (subject_id, class_id, start_time, end_time, session_date, academic_year, taken_by)
                 VALUES (:sid, :cid, :st, :et, :d, :ay, :by)'
            )->execute($insert);

            $stmt->execute($match);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int) $id;
        } catch (\PDOException) {
            return null; // sessions are metadata — never block a register save
        }
    }

    /**
     * The teacher's slots for one weekday joined with the state of the
     * matching register session for a given date: NULL session_id =
     * not submitted yet, otherwise marks = how many students recorded.
     * Powers the dashboard checklist and the attendance page's
     * today card ("Submitted ✓" vs "Not taken").
     */
    public function forTeacherDay(int $teacherId, int $dayOfWeek, string $date, string $academicYear): array
    {
        $stmt = $this->db->prepare(
            'SELECT sch.id AS slot_id, sch.subject_id, sch.class_id, sch.room,
                    sch.start_time, sch.end_time,
                    sub.code AS subject_code, sub.name AS subject_name,
                    c.name AS class_name,
                    s.id AS session_id, s.taken_by,
                    s.start_time AS session_start, s.end_time AS session_end,
                    (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS marks,
                    u.full_name AS taken_by_name
             FROM teacher_schedules sch
             LEFT JOIN subjects sub ON sub.id = sch.subject_id
             LEFT JOIN classes c    ON c.id  = sch.class_id
             LEFT JOIN attendance_sessions s
                    ON s.subject_key = COALESCE(sch.subject_id, 0)
                   AND s.class_key   = COALESCE(sch.class_id, 0)
                   AND s.session_date = :d AND s.academic_year = :ay
             LEFT JOIN users u ON u.id = s.taken_by
             WHERE sch.teacher_id = :tid AND sch.day_of_week = :dow AND sch.status = "active"
             ORDER BY sch.start_time'
        );
        $stmt->execute(['tid' => $teacherId, 'dow' => $dayOfWeek, 'd' => $date, 'ay' => $academicYear]);
        return $stmt->fetchAll();
    }

    /**
     * Existing session row for one register context (subject + class +
     * date + year), with mark count and who submitted it. NULL when the
     * register has never been saved — used to show the
     * "already submitted / not taken yet" banner on the sheet.
     */
    public function findFor(int $subjectId, ?int $classId, string $date, string $academicYear): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT s.*, u.full_name AS taken_by_name,
                        (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS marks
                 FROM attendance_sessions s
                 LEFT JOIN users u ON u.id = s.taken_by
                 WHERE s.session_date = :d AND s.academic_year = :ay
                   AND s.subject_key = COALESCE(:sid, 0) AND s.class_key = COALESCE(:cid, 0)
                 LIMIT 1'
            );
            $stmt->execute(['d' => $date, 'ay' => $academicYear,
                            'sid' => $subjectId ?: null, 'cid' => $classId ?: null]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\PDOException) {
            return null;
        }
    }

    /**
     * Recent sessions with mark counts, newest first.
     */
    public function recent(int $limit = 20): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT s.*, sub.code AS subject_code, sub.name AS subject_name,
                    c.name AS class_name,
                    u.full_name AS taken_by_name,
                    (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS marks
             FROM attendance_sessions s
             LEFT JOIN subjects sub ON sub.id = s.subject_id
             LEFT JOIN classes c    ON c.id  = s.class_id
             LEFT JOIN users u      ON u.id  = s.taken_by
             ORDER BY s.session_date DESC, s.start_time, s.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countToday(): int
    {
        return (int) $this->db->query(
            'SELECT COUNT(*) FROM attendance_sessions WHERE session_date = CURDATE()'
        )->fetchColumn();
    }
}
