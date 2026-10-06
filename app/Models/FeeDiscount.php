<?php

namespace App\Models;

use PDO;

class FeeDiscount
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT fd.*, s.reg_number, s.full_name AS student_name
             FROM fee_discounts fd
             JOIN students s ON s.id = fd.student_id
             ORDER BY fd.created_at DESC'
        )->fetchAll();
    }

    /**
     * Discounts applying to a student in a year/term:
     * rows for the exact term plus rows with term NULL (whole year).
     */
    public function forStudent(int $studentId, string $academicYear, string $term): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM fee_discounts
             WHERE student_id = :sid AND academic_year = :ay
               AND (term = :term OR term IS NULL)'
        );
        $stmt->execute(['sid' => $studentId, 'ay' => $academicYear, 'term' => $term]);
        return $stmt->fetchAll();
    }

    public function create(array $data, ?int $userId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO fee_discounts (student_id, academic_year, term, kind, percent, amount, reason, created_by)
             VALUES (:sid, :ay, :term, :kind, :percent, :amount, :reason, :uid)'
        );
        $stmt->execute([
            'sid'     => (int) $data['student_id'],
            'ay'      => $data['academic_year'],
            'term'    => $data['term'] !== '' && $data['term'] !== null ? $data['term'] : null,
            'kind'    => $data['kind'],
            'percent' => $data['percent'] !== '' && $data['percent'] !== null ? (float) $data['percent'] : null,
            'amount'  => $data['amount'] !== '' && $data['amount'] !== null ? (float) $data['amount'] : null,
            'reason'  => $data['reason'] ?: null,
            'uid'     => $userId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): bool
    {
        return $this->db->prepare('DELETE FROM fee_discounts WHERE id = :id')
                        ->execute(['id' => $id]);
    }
}
