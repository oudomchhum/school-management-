<?php

namespace App\Models;

use PDO;

/**
 * BookStock — append-only ledger behind books.quantity (migration 023).
 * Every stock change is one row: 'in' (purchases), 'out' (sales),
 * 'adjust' (corrections/opening balances). balance_after snapshots the
 * on-hand count so the ledger can be audited without replaying.
 */
class BookStock
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Record one movement. $delta may be negative for 'out'/'adjust';
     * it is stored as given and mirrored in movement semantics:
     *   in     → copies received (positive delta)
     *   out    → copies sold/shipped (negative delta)
     *   adjust → correction either way
     */
    public function record(int $bookId, string $movement, int $delta, int $balanceAfter,
                           ?string $reason = null, ?string $reference = null, ?int $userId = null): void
    {
        if (!in_array($movement, ['in', 'out', 'adjust'], true)) {
            throw new \InvalidArgumentException('Invalid stock movement type.');
        }
        $this->db->prepare(
            'INSERT INTO book_stock (book_id, movement, quantity, balance_after, reason, reference, user_id)
             VALUES (:bid, :m, :q, :b, :reason, :ref, :uid)'
        )->execute([
            'bid' => $bookId, 'm' => $movement, 'q' => $delta, 'b' => max(0, $balanceAfter),
            'reason' => $reason ?: null, 'ref' => $reference ?: null, 'uid' => $userId,
        ]);
    }

    /** Ledger for one book, newest first. */
    public function forBook(int $bookId, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT bs.*, u.username AS user_name
             FROM book_stock bs
             LEFT JOIN users u ON u.id = bs.user_id
             WHERE bs.book_id = :bid
             ORDER BY bs.id DESC
             LIMIT ' . $limit
        );
        $stmt->execute(['bid' => $bookId]);
        return $stmt->fetchAll();
    }
}
