<?php

namespace App\Services;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\Worker;
use App\Models\User;
use PDO;

/**
 * ACCOUNTS — provisions login accounts linked to student/teacher records.
 *
 * Convention: username = registration/staff number, password = a RANDOM
 * one-time value (shown once to the office when the account is created —
 * never derived from the username, which is guessable). The user must
 * change it on first login via the profile page (must_change_password).
 * Email falls back to <number>@school.local when the record has none,
 * because users.email is unique and required.
 */
class AccountService
{
    private PDO $db;
    private User $users;
    private Student $students;
    private Teacher $teachers;
    private Worker $workers;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->users = new User($db);
        $this->students = new Student($db);
        $this->teachers = new Teacher($db);
        $this->workers = new Worker($db);
    }

    /**
     * Random one-time password for provisioned accounts (12 hex chars,
     * comfortably above the 8-character minimum). Shown exactly once by
     * the caller; only its bcrypt hash is stored.
     */
    private static function randomPassword(): string
    {
        return bin2hex(random_bytes(6));
    }

    /**
     * Create (or reuse) a login for one student. Returns
     * ['username' => string, 'created' => bool, 'password' => ?string]
     * (the plain password only when the account was just created).
     */
    public function createForStudent(int $studentId, ?int $createdBy = null): array
    {
        $student = $this->students->find($studentId);
        if (!$student) {
            throw new \InvalidArgumentException('Student not found.');
        }
        if (!empty($student['user_id'])) {
            $user = $this->users->find((int) $student['user_id']);
            return ['username' => $user['username'] ?? '?', 'created' => false, 'password' => null];
        }

        $username = strtolower($student['reg_number']);
        if ($this->users->findByUsername($username)) {
            // Account exists but unlinked (e.g. created manually): link it.
            $this->students->linkUser($studentId, (int) $this->users->findByUsername($username)['id']);
            return ['username' => $username, 'created' => false, 'password' => null];
        }

        $plainPassword = self::randomPassword();
        $userId = $this->users->create([
            'username'  => $username,
            'email'     => $student['email'] ?: $username . '@school.local',
            'role'      => 'student',
            'full_name' => $student['full_name'],
        ], $plainPassword, true);
        $this->students->linkUser($studentId, $userId);
        AuditService::log('create', 'account', $userId,
            "Student account '{$username}' for {$student['full_name']}");
        return ['username' => $username, 'created' => true, 'password' => $plainPassword];
    }

    /**
     * Same for a teacher.
     */
    public function createForTeacher(int $teacherId, ?int $createdBy = null): array
    {
        $teacher = $this->teachers->find($teacherId);
        if (!$teacher) {
            throw new \InvalidArgumentException('Teacher not found.');
        }
        if (!empty($teacher['user_id'])) {
            $user = $this->users->find((int) $teacher['user_id']);
            return ['username' => $user['username'] ?? '?', 'created' => false];
        }

        $username = strtolower($teacher['staff_number']);
        if ($this->users->findByUsername($username)) {
            $this->teachers->linkUser($teacherId, (int) $this->users->findByUsername($username)['id']);
            return ['username' => $username, 'created' => false, 'password' => null];
        }

        $plainPassword = self::randomPassword();
        $userId = $this->users->create([
            'username'  => $username,
            'email'     => $teacher['email'] ?: $username . '@school.local',
            'role'      => 'teacher',
            'full_name' => $teacher['full_name'],
        ], $plainPassword, true);
        $this->teachers->linkUser($teacherId, $userId);
        AuditService::log('create', 'account', $userId,
            "Teacher account '{$username}' for {$teacher['full_name']}");
        return ['username' => $username, 'created' => true, 'password' => $plainPassword];
    }

    /**
     * Bulk-generate accounts for every active student without one.
     * Returns ['created' => n, 'skipped' => n].
     */
    public function createForAllStudents(): array
    {
        $created = 0;
        $skipped = 0;
        foreach ($this->students->withoutAccount() as $student) {
            try {
                $result = $this->createForStudent((int) $student['id']);
                $result['created'] ? $created++ : $skipped++;
            } catch (\Throwable $e) {
                $skipped++;
            }
        }
        AuditService::log('create', 'account', null, "Bulk student accounts: {$created} created, {$skipped} skipped");
        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Bulk-generate accounts for every active teacher without one.
     */
    public function createForAllTeachers(): array
    {
        $created = 0;
        $skipped = 0;
        foreach ($this->teachers->withoutAccount() as $teacher) {
            try {
                $result = $this->createForTeacher((int) $teacher['id']);
                $result['created'] ? $created++ : $skipped++;
            } catch (\Throwable $e) {
                $skipped++;
            }
        }
        AuditService::log('create', 'account', null, "Bulk teacher accounts: {$created} created, {$skipped} skipped");
        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Create (or reuse) a login for one parent. Username is derived from
     * the full name (firstname.lastname), password = a random one-time
     * value shown once on creation.
     */
    public function createForParent(int $parentId): array
    {
        $parent = (new \App\Models\ParentModel($this->db))->find($parentId);
        if (!$parent) {
            throw new \InvalidArgumentException('Parent not found.');
        }
        if (!empty($parent['user_id'])) {
            $user = $this->users->find((int) $parent['user_id']);
            return ['username' => $user['username'] ?? '?', 'created' => false, 'password' => null];
        }

        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $parent['full_name']) ?? 'parent');
        $base = trim($base, '.') ?: 'parent';
        $base = mb_substr($base, 0, 20);
        $username = $base;
        $n = 2;
        while ($this->users->findByUsername($username)) {
            $username = $base . '-' . $n++;
        }

        $plainPassword = self::randomPassword();
        $userId = $this->users->create([
            'username'  => $username,
            'email'     => $username . '@school.local',
            'role'      => 'parent',
            'full_name' => $parent['full_name'],
        ], $plainPassword, true);
        (new \App\Models\ParentModel($this->db))->linkUser($parentId, $userId);
        AuditService::log('create', 'account', $userId,
            "Parent account '{$username}' for {$parent['full_name']}");
        return ['username' => $username, 'created' => true, 'password' => $plainPassword];
    }

    /**
     * Create (or reuse) a login for one worker.
     * Username = employee_id (lowercased), default password = the same.
     */
    public function createForWorker(int $workerId, ?int $createdBy = null): array
    {
        $worker = $this->workers->find($workerId);
        if (!$worker) {
            throw new \InvalidArgumentException('Worker not found.');
        }
        if (!empty($worker['user_id'])) {
            $user = $this->users->find((int) $worker['user_id']);
            return ['username' => $user['username'] ?? '?', 'created' => false];
        }

        $username = strtolower($worker['employee_id']);
        if ($this->users->findByUsername($username)) {
            $this->workers->linkUser($workerId, (int) $this->users->findByUsername($username)['id']);
            return ['username' => $username, 'created' => false, 'password' => null];
        }

        $plainPassword = self::randomPassword();
        $userId = $this->users->create([
            'username'  => $username,
            'email'     => $worker['email'] ?: $username . '@school.local',
            'role'      => 'worker',
            'full_name' => $worker['full_name'],
        ], $plainPassword, true);
        $this->workers->linkUser($workerId, $userId);
        AuditService::log('create', 'account', $userId,
            "Worker account '{$username}' for {$worker['full_name']}");
        return ['username' => $username, 'created' => true, 'password' => $plainPassword];
    }

    /**
     * Bulk-generate accounts for every active worker without one.
     */
    public function createForAllWorkers(): array
    {
        $created = 0;
        $skipped = 0;
        foreach ($this->workers->withoutAccount() as $worker) {
            try {
                $result = $this->createForWorker((int) $worker['id']);
                $result['created'] ? $created++ : $skipped++;
            } catch (\Throwable $e) {
                $skipped++;
            }
        }
        AuditService::log('create', 'account', null, "Bulk worker accounts: {$created} created, {$skipped} skipped");
        return ['created' => $created, 'skipped' => $skipped];
    }
}
