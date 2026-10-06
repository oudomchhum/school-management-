<?php

namespace App\Controllers;

use App\Models\ClassModel;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\AuditService;
use PDO;

class ScheduleController
{
    private Schedule $model;
    private Teacher $teachers;
    private Subject $subjects;
    private ClassModel $classes;

    public function __construct(PDO $db)
    {
        $this->model = new Schedule($db);
        $this->teachers = new Teacher($db);
        $this->subjects = new Subject($db);
        $this->classes = new ClassModel($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    /**
     * Slots booked for one teacher — used to scope the read-only view.
     */
    public function forTeacher(int $teacherId): array
    {
        return $this->model->forTeacher($teacherId);
    }

    public function store(array $data): int
    {
        $data = $this->validate($data);
        $id = $this->model->create($data);
        AuditService::crud('create', 'schedule', $id, $this->label($data));
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $data = $this->validate($data);
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'schedule', $id, $this->label($data));
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $slot = $this->model->find($id);
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'schedule', $id,
                $slot ? $this->label($slot) : (string) $id);
        }
        return $ok;
    }

    /**
     * Shared input checks for store/update. Throws InvalidArgumentException
     * with a user-facing message; duplicate-slot collisions surface as
     * PDOException 23000 from the UNIQUE (teacher, day, start) key.
     */
    private function validate(array $data): array
    {
        $teacherId = (int) ($data['teacher_id'] ?? 0);
        if ($teacherId <= 0 || !$this->teachers->find($teacherId)) {
            throw new \InvalidArgumentException('Choose a valid teacher.');
        }
        $subjectId = (int) ($data['subject_id'] ?? 0);
        if ($subjectId > 0 && !$this->subjects->find($subjectId)) {
            throw new \InvalidArgumentException('Choose a valid subject.');
        }
        $classId = (int) ($data['class_id'] ?? 0);
        if ($classId > 0 && !$this->classes->find($classId)) {
            throw new \InvalidArgumentException('Choose a valid class.');
        }
        $day = (int) ($data['day_of_week'] ?? 0);
        if (!isset(Schedule::DAYS[$day])) {
            throw new \InvalidArgumentException('Choose a valid weekday.');
        }
        $start = $this->timeValue($data['start_time'] ?? '', 'Start time');
        $end   = $this->timeValue($data['end_time'] ?? '', 'End time');
        if ($end <= $start) {
            throw new \InvalidArgumentException('End time must be after start time.');
        }
        $status = $data['status'] ?? 'active';
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new \InvalidArgumentException('Status must be active or inactive.');
        }
        return [
            'teacher_id'  => $teacherId,
            'subject_id'  => $subjectId,
            'class_id'    => $classId,
            'day_of_week' => $day,
            'start_time'  => $start,
            'end_time'    => $end,
            'room'        => trim((string) ($data['room'] ?? '')) ?: null,
            'status'      => $status,
        ];
    }

    /**
     * Normalise an "HH:MM"/"HH:MM:SS" input to "HH:MM:SS" for TIME columns.
     */
    private function timeValue($value, string $field): string
    {
        $value = trim((string) $value);
        foreach (['H:i', 'H:i:s'] as $format) {
            $dt = \DateTime::createFromFormat($format, $value);
            if ($dt !== false && $dt->format($format) === $value) {
                return $dt->format('H:i:s');
            }
        }
        throw new \InvalidArgumentException($field . ' must be a valid time.');
    }

    private function label(array $slot): string
    {
        return sprintf('%s %s–%s',
            Schedule::DAYS[(int) $slot['day_of_week']] ?? '?',
            substr((string) $slot['start_time'], 0, 5),
            substr((string) $slot['end_time'], 0, 5)
        );
    }
}
