<?php

namespace App\Models;

use PDO;

class Enrollment
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(string $academicYear = ''): array
    {
        $sql = 'SELECT e.*, s.reg_number, s.full_name AS student_name, sub.code AS subject_code, sub.name AS subject_name
                FROM enrollments e
                JOIN students s ON s.id = e.student_id
                JOIN subjects sub ON sub.id = e.subject_id';
        $params = [];
        if ($academicYear !== '') {
            $sql .= ' WHERE e.academic_year = :ay';
            $params['ay'] = $academicYear;
        }
        $sql .= ' ORDER BY e.created_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO enrollments (student_id, subject_id, academic_year, status)
                VALUES (:student_id, :subject_id, :academic_year, :status)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'student_id'    => (int) $data['student_id'],
            'subject_id'    => (int) $data['subject_id'],
            'academic_year' => $data['academic_year'],
            'status'        => $data['status'] ?? 'enrolled',
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->db->prepare('UPDATE enrollments SET status = :s WHERE id = :id');
        return $stmt->execute(['s' => $status, 'id' => $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM enrollments WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM enrollments WHERE status = 'enrolled'")->fetchColumn();
    }

    /**
     * The enrollment row id for a student+subject+year (grades link to
     * it directly since migration 022). Null when not enrolled.
     */
    public function findId(int $studentId, int $subjectId, string $academicYear): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM enrollments
             WHERE student_id = :sid AND subject_id = :subid AND academic_year = :ay
             LIMIT 1'
        );
        $stmt->execute(['sid' => $studentId, 'subid' => $subjectId, 'ay' => $academicYear]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /**
     * Is the student enrolled in any of the given subjects? Used by the
     * printable report card to scope teacher access.
     */
    public function studentInAnySubject(int $studentId, array $subjectIds): bool
    {
        if (!$subjectIds) {
            return false;
        }
        $ids = implode(',', array_map('intval', $subjectIds));
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM enrollments
             WHERE student_id = :sid AND subject_id IN ($ids) AND status = 'enrolled'"
        );
        $stmt->execute(['sid' => $studentId]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
