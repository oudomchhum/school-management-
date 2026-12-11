-- ================================================================
-- 023_book_stock_sales.sql
-- Book store: stock movements ledger + itemised sales.
--
--   book_stock        append-only ledger of every stock change
--                     (purchase in, sale out, correction adjust)
--   book_sale_items   line items of a sale (a receipt can now cover
--                     several titles)
--
-- books.quantity stays the denormalised on-hand count (all existing
-- queries keep working); the ledger is the audit trail behind it.
-- Existing single-book sales get their row mirrored into items so
-- every receipt is itemised.
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Stock movement ledger (append-only)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `book_stock` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `book_id`       INT UNSIGNED NOT NULL,
  `movement`      ENUM('in','out','adjust') NOT NULL,
  `quantity`      INT NOT NULL,
  `balance_after` INT UNSIGNED NOT NULL DEFAULT 0,
  `reason`        VARCHAR(160) NULL,
  `reference`     VARCHAR(80)  NULL,
  `user_id`       INT UNSIGNED NULL,
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_book_stock_book` (`book_id`, `created_at`),
  CONSTRAINT `fk_book_stock_book` FOREIGN KEY (`book_id`)
    REFERENCES `books` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_book_stock_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Opening balances: one 'adjust' row per book reflecting the current
-- on-hand quantity, clearly labelled as a backfill.
INSERT INTO `book_stock` (`book_id`, `movement`, `quantity`, `balance_after`, `reason`)
SELECT b.id, 'adjust', b.quantity, b.quantity,
       'Opening balance (backfilled by migration 023)'
FROM books b
WHERE NOT EXISTS (
    SELECT 1 FROM book_stock bs WHERE bs.book_id = b.id AND bs.reason LIKE 'Opening balance%'
);

-- ---------------------------------------------------------------
-- Itemised sales
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `book_sale_items` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sale_id`    INT UNSIGNED NOT NULL,
  `book_id`    INT UNSIGNED NOT NULL,
  `quantity`   INT UNSIGNED NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `amount`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bsi_sale` (`sale_id`),
  KEY `idx_bsi_book` (`book_id`),
  CONSTRAINT `fk_bsi_sale` FOREIGN KEY (`sale_id`)
    REFERENCES `book_sales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bsi_book` FOREIGN KEY (`book_id`)
    REFERENCES `books` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mirror every legacy one-book sale into an item row.
INSERT IGNORE INTO `book_sale_items` (`sale_id`, `book_id`, `quantity`, `unit_price`, `amount`)
SELECT bs.id, bs.book_id, bs.quantity, bs.unit_price, bs.amount
FROM book_sales bs;
