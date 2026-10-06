<?php

namespace App\Models;

use PDO;

/**
 * BookSale — bookstore till. Recording a sale atomically decrements
 * books.quantity so stock can never go negative.
 */
class BookSale
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'bs.sold_at DESC'): string
    {
        $allowed = ['id', 'book_id', 'student_id', 'quantity', 'unit_price', 'amount', 'method', 'reference', 'sold_at', 'sold_by', 'note', 'receipt_no', 'title', 'full_name'];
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

    public function all(string $orderBy = 'bs.sold_at DESC', ?int $bookId = null): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $where = $bookId ? ' WHERE bs.book_id = :bid' : '';
        $stmt = $this->db->prepare(
            "SELECT bs.*, b.title AS book_title, s.full_name AS student_name,
                    (SELECT COUNT(*) FROM book_sale_items i WHERE i.sale_id = bs.id) AS item_count,
                    (SELECT GROUP_CONCAT(CONCAT(b2.title, ' ×', i.quantity) SEPARATOR ', ')
                       FROM book_sale_items i JOIN books b2 ON b2.id = i.book_id
                      WHERE i.sale_id = bs.id) AS items_summary
             FROM book_sales bs
             LEFT JOIN books b    ON b.id = bs.book_id
             LEFT JOIN students s ON s.id = bs.student_id
             $where
             ORDER BY $orderBy"
        );
        if ($bookId) {
            $stmt->bindValue('bid', $bookId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Record a sale. Accepts either the legacy single-book shape
     * (book_id/quantity/unit_price) or multiple items:
     *   ['items' => [['book_id'=>..,'quantity'=>..,'unit_price'=>..], …]]
     * The transaction locks each book row FOR UPDATE so stock can never
     * go negative; every line is mirrored into book_sale_items and the
     * book_stock ledger. Header columns keep the FIRST line for legacy
     * queries/receipts.
     *
     * @return int the new sale id
     * @throws \RuntimeException when any requested quantity exceeds stock
     */
    public function create(array $data, int $soldBy): int
    {
        // Normalise input into an item list.
        if (!empty($data['items']) && is_array($data['items'])) {
            $items = [];
            foreach ($data['items'] as $line) {
                $bid = (int) ($line['book_id'] ?? 0);
                $qty = max(1, (int) ($line['quantity'] ?? 1));
                if ($bid > 0) {
                    $items[$bid] = [ // merge duplicate lines for the same title
                        'book_id'    => $bid,
                        'quantity'   => ($items[$bid]['quantity'] ?? 0) + $qty,
                        'unit_price' => (float) ($line['unit_price'] ?? 0),
                    ];
                }
            }
            $items = array_values($items);
        } else {
            $items = [[
                'book_id'    => (int) ($data['book_id'] ?? 0),
                'quantity'   => max(1, (int) ($data['quantity'] ?? 1)),
                'unit_price' => (float) ($data['unit_price'] ?? 0),
            ]];
        }
        $items = array_values(array_filter($items, fn($i) => $i['book_id'] > 0));
        if (!$items) {
            throw new \RuntimeException('Choose at least one book to sell.');
        }

        $this->db->beginTransaction();
        try {
            // Lock + validate stock for every line first.
            foreach ($items as &$item) {
                $stmt = $this->db->prepare('SELECT quantity FROM books WHERE id = :id FOR UPDATE');
                $stmt->execute(['id' => $item['book_id']]);
                $stock = (int) $stmt->fetchColumn();
                $item['stock_before'] = $stock;
                if ($stock < $item['quantity']) {
                    throw new \RuntimeException('Not enough stock: only ' . $stock . ' copy/copies left of book #' . $item['book_id'] . '.');
                }
                $item['amount'] = round($item['quantity'] * $item['unit_price'], 2);
            }
            unset($item);

            $total = round(array_sum(array_column($items, 'amount')), 2);
            $first = $items[0];

            $ins = $this->db->prepare(
                'INSERT INTO book_sales (book_id, student_id, quantity, unit_price, amount, method, reference, sold_at, sold_by, note)
                 VALUES (:book_id, :student_id, :quantity, :unit_price, :amount, :method, :reference, :sold_at, :sold_by, :note)'
            );
            $ins->execute([
                'book_id'    => $first['book_id'],
                'student_id' => !empty($data['student_id']) ? (int) $data['student_id'] : null,
                'quantity'   => $first['quantity'],
                'unit_price' => $first['unit_price'],
                'amount'     => $total,
                'method'     => $data['method'] ?? 'cash',
                'reference'  => $data['reference'] ?? null,
                'sold_at'    => $data['sold_at'] ?? date('Y-m-d H:i:s'),
                'sold_by'    => $soldBy,
                'note'       => $data['note'] ?? null,
            ]);
            $id = (int) $this->db->lastInsertId();
            $receipt = 'B-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
            $this->db->prepare('UPDATE book_sales SET receipt_no = :r WHERE id = :id')
                ->execute(['r' => $receipt, 'id' => $id]);

            $ledger = new BookStock($this->db);
            foreach ($items as $item) {
                $this->db->prepare(
                    'INSERT INTO book_sale_items (sale_id, book_id, quantity, unit_price, amount)
                     VALUES (:sid, :bid, :q, :up, :amt)'
                )->execute([
                    'sid' => $id, 'bid' => $item['book_id'],
                    'q' => $item['quantity'], 'up' => $item['unit_price'], 'amt' => $item['amount'],
                ]);
                $this->db->prepare('UPDATE books SET quantity = quantity - :q WHERE id = :id')
                    ->execute(['q' => $item['quantity'], 'id' => $item['book_id']]);
                $ledger->record(
                    $item['book_id'], 'out', -$item['quantity'],
                    $item['stock_before'] - $item['quantity'],
                    'Sale ' . $receipt, $receipt, $soldBy
                );
            }

            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function revenue(): float
    {
        return (float) $this->db->query('SELECT COALESCE(SUM(amount), 0) FROM book_sales')->fetchColumn();
    }

    public function todayRevenue(): float
    {
        return (float) $this->db->query(
            'SELECT COALESCE(SUM(amount), 0) FROM book_sales WHERE DATE(sold_at) = CURDATE()'
        )->fetchColumn();
    }
}
