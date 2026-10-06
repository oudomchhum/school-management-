<?php

namespace App\Models;

use PDO;

class FeeStructure
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * All fee items, newest first, joined with the class name.
     */
    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT fs.*, c.code AS class_code, c.name AS class_name
                FROM fee_structures fs
                LEFT JOIN classes c ON c.id = fs.class_id';
        if ($activeOnly) {
            $sql .= ' WHERE fs.is_active = 1';
        }
        $sql .= ' ORDER BY fs.academic_year DESC, fs.term, fs.item_name';
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Active fee items that apply to one class in a year/term:
     * items scoped to the class itself plus school-wide (class NULL).
     */
    public function applicableTo(?int $classId, string $academicYear, string $term): array
    {
        $sql = 'SELECT fs.item_name, fs.amount
                FROM fee_structures fs
                WHERE fs.is_active = 1
                  AND fs.academic_year = :ay AND fs.term = :term
                  AND (fs.class_id = :cid OR fs.class_id IS NULL)
                ORDER BY fs.item_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['ay' => $academicYear, 'term' => $term, 'cid' => $classId]);
        return $stmt->fetchAll();
    }

    public function create(array $data, ?int $userId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO fee_structures (class_id, academic_year, term, item_name, amount, created_by)
             VALUES (:class_id, :ay, :term, :item_name, :amount, :uid)'
        );
        $stmt->execute([
            'class_id'   => $data['class_id'] !== '' && $data['class_id'] !== null ? (int) $data['class_id'] : null,
            'ay'         => $data['academic_year'],
            'term'       => $data['term'],
            'item_name'  => $data['item_name'],
            'amount'     => (float) $data['amount'],
            'uid'        => $userId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Soft-remove: deactivate instead of DELETE so invoices already
     * generated from this item keep their historical meaning visible.
     */
    public function deactivate(int $id): bool
    {
        return $this->db->prepare('UPDATE fee_structures SET is_active = 0 WHERE id = :id')
                        ->execute(['id' => $id]);
    }
}
