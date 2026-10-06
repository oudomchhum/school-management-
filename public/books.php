<?php
/**
 * books.php — Book Storage / Sale module.
 * Manage the book catalogue & live stock, record sales, view revenue.
 * (admin / registrar)
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('books');

$ctrl     = new App\Controllers\BookController(db());
$students = (new App\Controllers\StudentController(db()))->index();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'store_book' || $action === 'update_book') {
            $data = [
                'title'          => trim($_POST['title'] ?? ''),
                'author'         => trim($_POST['author'] ?? '') ?: null,
                'isbn'           => trim($_POST['isbn'] ?? '') ?: null,
                'publisher'      => trim($_POST['publisher'] ?? '') ?: null,
                'category'       => trim($_POST['category'] ?? '') ?: null,
                'quantity'       => (int) ($_POST['quantity'] ?? 0),
                'purchase_price' => (float) ($_POST['purchase_price'] ?? 0),
                'sale_price'     => (float) ($_POST['sale_price'] ?? 0),
                'is_active'      => isset($_POST['is_active']) ? 1 : 0,
            ];
            if ($data['title'] === '') {
                flash('Book needs a title.', 'error');
            } elseif ($action === 'store_book') {
                $data['created_by'] = (int) auth()->user()['id'];
                $ctrl->store($data);
                flash('Book added to the catalogue.');
            } else {
                $ctrl->update((int) $_POST['id'], $data);
                flash('Book updated (stock field = current on-hand count).');
            }
        } elseif ($action === 'delete_book' && !empty($_POST['id'])) {
            $ctrl->destroy((int) $_POST['id']);
            flash('Book removed from the catalogue.', 'warning');
        } elseif ($action === 'sell') {
            // Multi-item sale: items[<n>][book_id|quantity|unit_price];
            // falls back to the single-line fields when no items posted.
            $items = [];
            foreach (($_POST['items'] ?? []) as $line) {
                if (!empty($line['book_id'])) {
                    $items[] = [
                        'book_id'    => (int) $line['book_id'],
                        'quantity'   => max(1, (int) ($line['quantity'] ?? 1)),
                        'unit_price' => (float) ($line['unit_price'] ?? 0),
                    ];
                }
            }
            $result = $ctrl->sell(array_filter([
                'items'      => $items,
                'book_id'    => (int) ($_POST['book_id'] ?? 0),
                'student_id' => $_POST['student_id'] ?? '',
                'quantity'   => (int) ($_POST['quantity'] ?? 1),
                'unit_price' => (float) ($_POST['unit_price'] ?? 0),
                'method'     => $_POST['method'] ?? 'cash',
                'reference'  => trim($_POST['reference'] ?? '') ?: null,
                'sold_at'    => trim($_POST['sold_at'] ?? '') ?: date('Y-m-d H:i:s'),
                'note'       => trim($_POST['note'] ?? '') ?: null,
            ]), (int) auth()->user()['id']);
            flash('Sale recorded — receipt ' . $result['receipt'] . '.');
        } else {
            flash('Nothing to do.', 'error');
        }
    } catch (\RuntimeException $e) {
        flash($e->getMessage(), 'error');
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('books.php');
}

$books   = $ctrl->index();
$sales   = $ctrl->sales();
$summary = $ctrl->summary();

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $ctrl->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start('Book Store', 'books');
?>

<div class="stat-grid">
    <div class="stat"><div class="num"><?= (int) $summary['books'] ?></div><div class="lbl">Books in catalogue</div></div>
    <div class="stat"><div class="num"><?= e(money($summary['stock_value'])) ?></div><div class="lbl">Stock value (at cost)</div></div>
    <div class="stat"><div class="num"><?= e(money($summary['revenue_today'])) ?></div><div class="lbl">Sales today</div></div>
    <div class="stat"><div class="num"><?= e(money($summary['revenue'])) ?></div><div class="lbl">Total sales revenue</div></div>
</div>

<?php if ($summary['low_stock']): ?>
<div class="card">
    <h2><?= sms_icon('alert-triangle', 18, 'icon-warning') ?> Low stock</h2>
    <p class="muted"><?= implode(', ', array_map(fn($b) => e($b['title']) . ' (' . (int) $b['quantity'] . ' left)', $summary['low_stock'])) ?></p>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h2><?= $edit ? 'Edit book #' . (int) $edit['id'] : 'Add a book' ?></h2>
        <form method="post" action="books.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $edit ? 'update_book' : 'store_book' ?>">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="field" style="grid-column: 1 / -1"><label>Title *</label>
                    <input type="text" name="title" required value="<?= e($edit['title'] ?? '') ?>"></div>
                <div class="field"><label>Author</label>
                    <input type="text" name="author" value="<?= e($edit['author'] ?? '') ?>"></div>
                <div class="field"><label>ISBN</label>
                    <input type="text" name="isbn" value="<?= e($edit['isbn'] ?? '') ?>"></div>
                <div class="field"><label>Publisher</label>
                    <input type="text" name="publisher" value="<?= e($edit['publisher'] ?? '') ?>"></div>
                <div class="field"><label>Category</label>
                    <input type="text" name="category" value="<?= e($edit['category'] ?? '') ?>" placeholder="Textbook, storybook…"></div>
                <div class="field"><label>Quantity (stock on hand)</label>
                    <input type="number" name="quantity" min="0" value="<?= (int) ($edit['quantity'] ?? 0) ?>"></div>
                <div class="field"><label>Purchase price (per copy)</label>
                    <input type="number" step="0.01" min="0" name="purchase_price" value="<?= e($edit['purchase_price'] ?? '0') ?>"></div>
                <div class="field"><label>Sale price (per copy)</label>
                    <input type="number" step="0.01" min="0" name="sale_price" value="<?= e($edit['sale_price'] ?? '0') ?>"></div>
            </div>
            <label class="mt"><input type="checkbox" name="is_active" value="1"<?= !isset($edit['is_active']) || $edit['is_active'] ? ' checked' : '' ?>> Active</label>
            <div class="mt">
                <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add book' ?></button>
                <?php if ($edit): ?><a class="btn btn-outline" href="books.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Record a sale</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="sell">
            <div class="table-wrap"><table style="margin-bottom:12px">
                <tr><th>Book</th><th>Qty</th><th>Unit price</th></tr>
                <tbody id="saleLines">
                <?php for ($n = 0; $n < 3; $n++): ?>
                <tr>
                    <td>
                        <select name="items[<?= $n ?>][book_id]" class="saleBook" <?= $n > 0 ? '' : 'required' ?>>
                            <option value="">— choose —</option>
                            <?php foreach ($books as $b): if (!(int) $b['is_active']) continue; ?>
                                <option value="<?= (int) $b['id'] ?>" data-price="<?= e($b['sale_price']) ?>">
                                    <?= e($b['title']) ?> (<?= (int) $b['quantity'] ?> in stock)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="number" name="items[<?= $n ?>][quantity]" class="saleQty" min="1" value="1"></td>
                    <td><input type="number" step="0.01" min="0" name="items[<?= $n ?>][unit_price]" class="salePrice"></td>
                </tr>
                <?php endfor; ?>
                </tbody>
            </table></div>
            <div class="form-grid">
                <div class="field"><label>Buyer (student, optional)</label>
                    <select name="student_id">
                        <option value="">— none —</option>
                        <?php foreach ($students as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['reg_number'] . ' — ' . $s['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field"><label>Method</label>
                    <select name="method">
                        <?php foreach (['cash', 'bank_transfer', 'mobile_money', 'card'] as $m): ?>
                            <option value="<?= $m ?>"><?= ucwords(str_replace('_', ' ', $m)) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field"><label>Reference</label>
                    <input type="text" name="reference"></div>
                <div class="field"><label>Sold at</label>
                    <input type="datetime-local" name="sold_at" value="<?= date('Y-m-d\TH:i') ?>"></div>
                <div class="field" style="grid-column: 1 / -1"><label>Note</label>
                    <input type="text" name="note"></div>
            </div>
            <button class="btn" type="submit">Sell</button>
        </form>
        <p class="muted">A receipt can cover several titles — empty lines are ignored.</p>
    </div>
</div>

<div class="card">
    <h2>Catalogue (<?= count($books) ?>)</h2>
    <?php if (!$books): ?><p class="empty">No books in the catalogue yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Title</th><th>Author</th><th>ISBN</th><th>Category</th><th>Stock</th><th>Sale price</th><th>Sold</th><th></th></tr>
        <?php foreach ($books as $b): ?>
        <tr>
            <td><?= e($b['title']) ?><?= !(int) $b['is_active'] ? ' <span class="muted">(inactive)</span>' : '' ?></td>
            <td><?= e($b['author'] ?? '—') ?></td>
            <td><?= e($b['isbn'] ?? '—') ?></td>
            <td><?= e($b['category'] ?? '—') ?></td>
            <td>
                <?= (int) $b['quantity'] ?>
                <?php if ((int) $b['quantity'] <= 5): ?><span class="badge badge-warning">low</span><?php endif; ?>
            </td>
            <td><?= e(money($b['sale_price'])) ?></td>
            <td><?= (int) $b['units_sold'] ?></td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="books.php?edit=<?= (int) $b['id'] ?>">Edit</a>
                <form class="inline" method="post" onsubmit="return confirm('Remove this book from the catalogue?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_book">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Sales ledger (<?= count($sales) ?>)</h2>
    <?php if (!$sales): ?><p class="empty">No sales yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Receipt</th><th>Items</th><th>Buyer</th><th>Qty</th><th>Amount</th><th>Method</th><th>Sold at</th><th>By</th></tr>
        <?php foreach ($sales as $s): ?>
        <tr>
            <td><?= e($s['receipt_no'] ?? '—') ?></td>
            <td><?= e((int) $s['item_count'] > 1 ? '(' . (int) $s['item_count'] . ' lines) ' : '') ?><?= e($s['items_summary'] ?: ($s['book_title'] ?? '—')) ?></td>
            <td><?= e($s['student_name'] ?? '—') ?></td>
            <td><?= (int) $s['quantity'] ?></td>
            <td><?= e(money($s['amount'])) ?></td>
            <td><?= ucwords(str_replace('_', ' ', (string) $s['method'])) ?></td>
            <td><?= e($s['sold_at']) ?></td>
            <td><?= e($s['sold_by'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<script>
// Picking a book pre-fills that line's unit price with its list price.
document.querySelectorAll('.saleBook').forEach(function (sel) {
    sel.addEventListener('change', function () {
        const opt = this.selectedOptions[0];
        const row = this.closest('tr');
        const price = row?.querySelector('.salePrice');
        if (opt?.dataset.price && price) { price.value = opt.dataset.price; }
    });
});
</script>

<?php layout_end(); ?>


