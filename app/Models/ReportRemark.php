<?php

namespace App\Models;

use PDO;

class ReportRemark
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function find(int $studentId, string $term): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM report_remarks WHERE student_id = :sid AND term = :term LIMIT 1'
        );
        $stmt->execute(['sid' => $studentId, 'term' => $term]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function upsert(int $studentId, string $term, ?string $remark, ?int $updatedBy): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO report_remarks (student_id, term, remark, updated_by)
             VALUES (:sid, :term, :remark, :by)
             ON DUPLICATE KEY UPDATE remark = VALUES(remark), updated_by = VALUES(updated_by)'
        );
        $stmt->execute([
            'sid'    => $studentId,
            'term'   => $term,
            'remark' => mb_substr((string) $remark, 0, 500),
            'by'     => $updatedBy,
        ]);
    }
}
