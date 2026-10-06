<?php

namespace App\Models;

use PDO;

/**
 * Book — catalogue entry in the Book Storage / Sale module.
 */
class Book
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'title ASC'): string
    {
        $allowed = ['title', 'author', 'isbn', 'publisher', 'category', 'quantity', 'purchase_price', 'sale_price', 'is_active', 'created_by', 'created_at'];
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

    public function all(string $orderBy = 'title ASC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $stmt = $this->db->query(
            "SELECT b.*,
                    (SELECT COUNT(*) FROM book_sales bs WHERE bs.book_id = b.id) AS units_sold
             FROM books b
             ORDER BY b.$orderBy"
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM books WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO books (title, author, isbn, publisher, category, quantity, purchase_price, sale_price, is_active, created_by)
             VALUES (:title, :author, :isbn, :publisher, :category, :quantity, :purchase_price, :sale_price, :is_active, :created_by)'
        );
        $quantity = max(0, (int) ($data['quantity'] ?? 0));
        $stmt->execute([
            'title'          => $data['title'],
            'author'         => $data['author'] ?? null,
            'isbn'           => $data['isbn'] ?? null,
            'publisher'      => $data['publisher'] ?? null,
            'category'       => $data['category'] ?? null,
            'quantity'       => $quantity,
            'purchase_price' => (float) ($data['purchase_price'] ?? 0),
            'sale_price'     => (float) ($data['sale_price'] ?? 0),
            'is_active'      => (int) ($data['is_active'] ?? 1),
            'created_by'     => $data['created_by'] ?? null,
        ]);
        $id = (int) $this->db->lastInsertId();
        if ($quantity > 0) {
            // opening stock entry in the book_stock ledger
            (new BookStock($this->db))->record(
                $id, 'in', $quantity, $quantity, 'Opening stock', null, $data['created_by'] ?? null
            );
        }
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $current = $this->find($id);
        $sql = 'UPDATE books SET
                    title = :title, author = :author, isbn = :isbn, publisher = :publisher,
                    category = :category, quantity = :quantity,
                    purchase_price = :purchase_price, sale_price = :sale_price,
                    is_active = :is_active
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute([
            'title'          => $data['title'],
            'author'         => $data['author'] ?? null,
            'isbn'           => $data['isbn'] ?? null,
            'publisher'      => $data['publisher'] ?? null,
            'category'       => $data['category'] ?? null,
            'quantity'       => max(0, (int) ($data['quantity'] ?? 0)),
            'purchase_price' => (float) ($data['purchase_price'] ?? 0),
            'sale_price'     => (float) ($data['sale_price'] ?? 0),
            'is_active'      => (int) ($data['is_active'] ?? 1),
            'id'             => $id,
        ]);
        if ($ok && $current !== null) {
            $delta = max(0, (int) ($data['quantity'] ?? 0)) - (int) $current['quantity'];
            if ($delta !== 0) {
                $movement = $delta > 0 ? 'in' : 'out';
                (new BookStock($this->db))->record(
                    $id, $movement, $delta, (int) $data['quantity'],
                    'Manual stock correction', null, $data['updated_by'] ?? null
                );
            }
        }
        return $ok;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM books WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Titles at or below a stock threshold — used for the low-stock call-out.
     */
    public function lowStock(int $threshold = 5): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, title, author, quantity FROM books
             WHERE is_active = 1 AND quantity <= :t ORDER BY quantity ASC'
        );
        $stmt->execute(['t' => max(1, $threshold)]);
        return $stmt->fetchAll();
    }

    public function stockValue(): float
    {
        return (float) $this->db->query(
            'SELECT COALESCE(SUM(quantity * purchase_price), 0) FROM books WHERE is_active = 1'
        )->fetchColumn();
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM books')->fetchColumn();
    }
}
