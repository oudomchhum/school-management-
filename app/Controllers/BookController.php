<?php

namespace App\Controllers;

use App\Models\Book;
use App\Models\BookSale;
use App\Services\AuditService;
use PDO;

/**
 * BookController — Book Storage / Sale module.
 */
class BookController
{
    private Book $book;
    private BookSale $sale;

    public function __construct(PDO $db)
    {
        $this->book = new Book($db);
        $this->sale = new BookSale($db);
    }

    public function index(): array
    {
        return $this->book->all();
    }

    public function show(int $id): ?array
    {
        return $this->book->find($id);
    }

    public function store(array $data): int
    {
        $id = $this->book->create($data);
        AuditService::crud('create', 'book', $id, $data['title']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->book->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'book', $id, $data['title']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $book = $this->book->find($id);
        $ok = $this->book->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'book', $id, $book['title'] ?? (string) $id);
        }
        return $ok;
    }

    /**
     * Record a sale (single line or multiple items).
     * @throws \RuntimeException on insufficient stock
     */
    public function sell(array $data, int $soldBy): array
    {
        $id = $this->sale->create($data, $soldBy);
        AuditService::log('sell', 'book_sale', $id, 'Book sale — receipt ' . 'B-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT));
        return ['id' => $id, 'receipt' => 'B-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT)];
    }

    public function sales(): array
    {
        return $this->sale->all();
    }

    public function summary(): array
    {
        return [
            'books'         => $this->book->count(),
            'stock_value'   => $this->book->stockValue(),
            'low_stock'     => $this->book->lowStock(5),
            'revenue'       => $this->sale->revenue(),
            'revenue_today' => $this->sale->todayRevenue(),
        ];
    }
}
