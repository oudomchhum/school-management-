<?php

namespace App\Models;

use PDO;

/**
 * Schedule — weekly teaching slots (teacher + weekday + time range).
 * Backed by the teacher_schedules table (renamed from timetable_slots
 * in migration 020). `room` stays free-text; `room_id` links to the
 * rooms catalogue and is resolved automatically on save.
 *
 * Since migration 027 every slot also carries an optional
 * academic_year_id so a timetable can be rebuilt per school year,
 * and slots are expected to name their subject AND class.
 */
class Schedule
{
    /** ISO-8601 weekdays as stored in day_of_week (1=Monday … 7=Sunday). */
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Every slot, joined with teacher/subject/class/room/year names, ordered
     * Monday→Sunday then by start time.
     */
    private function validateOrderBy(string $orderBy, string $default = 'sch.day_of_week, sch.start_time'): string
    {
        $allowed = ['id', 'teacher_id', 'subject_id', 'class_id', 'academic_year_id', 'day_of_week', 'start_time', 'end_time', 'room', 'room_id', 'status', 'full_name', 'subject_code', 'subject_name', 'class_name', 'academic_year'];
        $parts = preg_split('/\s+/', trim($orderBy), 2);
        $rawCol = strtolower(trim($parts[0]));
        $col = $rawCol;
        if (str_contains($col, '.')) {
            $segments = explode('.', $col);
            $col = end($segments);
        }
        $dir = isset($parts[1]) ? strtoupper(trim($parts[1])) : '';
        if (!in_array($col, $allowed, true) || !in_array($dir, ['ASC', 'DESC', ''], true)) {
            return $default;
        }
        return $orderBy;
    }

    public function all(string $orderBy = 'sch.day_of_week, sch.start_time'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $stmt = $this->db->query(
            'SELECT sch.*, t.full_name AS teacher_name,
                    sub.code AS subject_code, sub.name AS subject_name,
                    c.name AS class_name, ay.name AS academic_year
             FROM teacher_schedules sch
             JOIN teachers t      ON t.id  = sch.teacher_id
             LEFT JOIN subjects sub ON sub.id = sch.subject_id
             LEFT JOIN classes c    ON c.id   = sch.class_id
             LEFT JOIN academic_years ay ON ay.id = sch.academic_year_id
             ORDER BY ' . $orderBy
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM teacher_schedules WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Id of the flagged current academic year (dropdowns / defaults).
     * Fail-soft: NULL before migration 019 or with no year flagged.
     */
    public function currentYearId(): ?int
    {
        try {
            $id = $this->db->query('SELECT id FROM academic_years WHERE is_current = 1 LIMIT 1')->fetchColumn();
            return $id === false ? null : (int) $id;
        } catch (\PDOException) {
            return null;
        }
    }

    private function roomIdFor(?string $room): ?int
    {
        if ($room === null || trim($room) === '') {
            return null;
        }
        try {
            return (new Room($this->db))->findOrCreate($room);
        } catch (\Throwable) {
            return null;
        }
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO teacher_schedules (teacher_id, subject_id, class_id, academic_year_id, day_of_week, start_time, end_time, room, room_id, status)
             VALUES (:teacher_id, :subject_id, :class_id, :academic_year_id, :day_of_week, :start_time, :end_time, :room, :room_id, :status)'
        );
        $stmt->execute([
            'teacher_id'        => (int) $data['teacher_id'],
            'subject_id'        => !empty($data['subject_id']) ? (int) $data['subject_id'] : null,
            'class_id'          => !empty($data['class_id']) ? (int) $data['class_id'] : null,
            'academic_year_id'  => !empty($data['academic_year_id']) ? (int) $data['academic_year_id'] : $this->currentYearId(),
            'day_of_week'       => (int) $data['day_of_week'],
            'start_time'        => $data['start_time'],
            'end_time'          => $data['end_time'],
            'room'              => $data['room'] ?? null,
            'room_id'           => $this->roomIdFor($data['room'] ?? null),
            'status'            => $data['status'] ?? 'active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE teacher_schedules SET
                teacher_id       = :teacher_id,
                subject_id       = :subject_id,
                class_id         = :class_id,
                academic_year_id = :academic_year_id,
                day_of_week      = :day_of_week,
                start_time       = :start_time,
                end_time         = :end_time,
                room             = :room,
                room_id          = :room_id,
                status           = :status
             WHERE id = :id'
        );
        return $stmt->execute([
            'teacher_id'        => (int) $data['teacher_id'],
            'subject_id'        => !empty($data['subject_id']) ? (int) $data['subject_id'] : null,
            'class_id'          => !empty($data['class_id']) ? (int) $data['class_id'] : null,
            'academic_year_id'  => !empty($data['academic_year_id']) ? (int) $data['academic_year_id'] : $this->currentYearId(),
            'day_of_week'       => (int) $data['day_of_week'],
            'start_time'        => $data['start_time'],
            'end_time'          => $data['end_time'],
            'room'              => $data['room'] ?? null,
            'room_id'           => $this->roomIdFor($data['room'] ?? null),
            'status'            => $data['status'] ?? 'active',
            'id'                => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM teacher_schedules WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM teacher_schedules')->fetchColumn();
    }

    /**
     * ISO-8601 weekday number (1=Monday … 7=Sunday) for a date string.
     */
    public static function dayNumberFor(string $date): int
    {
        return (int) (new \DateTimeImmutable($date))->format('N');
    }

    private const SLOT_SELECT =
        'SELECT sch.*, t.full_name AS teacher_name,
                sub.code AS subject_code, sub.name AS subject_name,
                c.name AS class_name, ay.name AS academic_year
         FROM teacher_schedules sch
         JOIN teachers t        ON t.id  = sch.teacher_id
         LEFT JOIN subjects sub ON sub.id = sch.subject_id
         LEFT JOIN classes c    ON c.id   = sch.class_id
         LEFT JOIN academic_years ay ON ay.id = sch.academic_year_id';

    /**
     * Slots booked for one teacher on one weekday, in time order.
     */
    public function forTeacherDay(int $teacherId, int $dayOfWeek): array
    {
        $stmt = $this->db->prepare(
            self::SLOT_SELECT .
            ' WHERE sch.teacher_id = :tid AND sch.day_of_week = :dow AND sch.status = "active"
              ORDER BY sch.start_time'
        );
        $stmt->execute(['tid' => $teacherId, 'dow' => $dayOfWeek]);
        return $stmt->fetchAll();
    }

    /**
     * The active slot a teacher should be teaching right now — the slot
     * whose time window contains the given time. Returns the earliest match.
     */
    public function currentSlot(int $teacherId, int $dayOfWeek, string $time): ?array
    {
        $stmt = $this->db->prepare(
            self::SLOT_SELECT .
            ' WHERE sch.teacher_id = :tid AND sch.day_of_week = :dow
               AND sch.status = "active"
               AND sch.start_time <= :t AND sch.end_time > :t2
              ORDER BY sch.start_time
              LIMIT 1'
        );
        $stmt->execute(['tid' => $teacherId, 'dow' => $dayOfWeek, 't' => $time, 't2' => $time]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * The next slot later today after the given time ("up next" on the
     * teacher dashboard). Returns NULL when nothing remains today.
     */
    public function nextSlot(int $teacherId, int $dayOfWeek, string $time): ?array
    {
        $stmt = $this->db->prepare(
            self::SLOT_SELECT .
            ' WHERE sch.teacher_id = :tid AND sch.day_of_week = :dow
               AND sch.status = "active"
               AND sch.start_time > :t
              ORDER BY sch.start_time
              LIMIT 1'
        );
        $stmt->execute(['tid' => $teacherId, 'dow' => $dayOfWeek, 't' => $time]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Slots booked for one teacher, ordered through the week.
     */
    public function forTeacher(int $teacherId): array
    {
        $stmt = $this->db->prepare(
            self::SLOT_SELECT .
            ' WHERE sch.teacher_id = :tid
              ORDER BY sch.day_of_week, sch.start_time'
        );
        $stmt->execute(['tid' => $teacherId]);
        return $stmt->fetchAll();
    }
}
