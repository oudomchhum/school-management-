<div class="card">
    <h2>Generate invoices for a class</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generate">
        <div class="form-grid">
            <div class="field">
                <label for="gen-class">Class</label>
                <select id="gen-class" name="class_id" required>
                    <option value="">— pick a class —</option>
                    <?= select_options(
                        array_map(fn($c) => ['id' => (string) $c['id'], 'label' => $c['name'] . ' (' . $c['code'] . ')'], $classes),
                        'id', 'label', '') ?>
                </select>
            </div>
            <div class="field">
                <label for="gen-year">Academic year</label>
                <input id="gen-year" type="text" name="academic_year" value="<?= e($year) ?>" required>
            </div>
            <div class="field">
                <label for="gen-term">Term</label>
                <select id="gen-term" name="term"><?= select_options(
                    array_map(fn($t) => ['t' => $t, 'label' => $t], $terms), 't', 'label', $term) ?></select>
            </div>
            <div class="field">
                <label for="gen-due">Due date</label>
                <input id="gen-due" type="date" name="due_date" value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>" required>
            </div>
            <div class="field">
                <label for="gen-note">Note (optional)</label>
                <input id="gen-note" type="text" name="note" maxlength="255" placeholder="Shown on the invoice">
            </div>
        </div>
        <button class="btn" type="submit">Generate invoices</button>
    </form>
    <p class="muted mt">Every active student in the class gets one invoice: all matching fee items (class-specific + school-wide) minus their discounts. Students who already have an invoice for that year &amp; term are skipped.</p>
</div>

<div class="card">
    <h2>Invoices</h2>
    <form method="get" class="filters">
        <input type="hidden" name="tab" value="invoices">
        <div class="field">
            <label for="f-year">Academic year</label>
            <input id="f-year" type="text" name="year" value="<?= e($year) ?>">
        </div>
        <div class="field">
            <label for="f-term">Term</label>
            <select id="f-term" name="term"><?= select_options(
                array_map(fn($t) => ['t' => $t, 'label' => $t], $terms), 't', 'label', $term) ?></select>
        </div>
        <div class="field">
            <label for="f-class">Class</label>
            <select id="f-class" name="class_id">
                <option value="">All classes</option>
                <?= select_options(
                    array_map(fn($c) => ['id' => (string) $c['id'], 'label' => $c['name']], $classes),
                    'id', 'label', (string) $classFilter) ?>
            </select>
        </div>
        <button class="btn btn-outline" type="submit">Filter</button>
    </form>
    <?php if (!$invoices): ?><p class="empty">No invoices for this period — generate some above.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Invoice</th><th>Student</th><th>Class</th><th>Due</th><th class="right">Total</th><th class="right">Paid</th><th class="right">Balance</th><th>Status</th><th></th></tr>
        <?php foreach ($invoices as $inv): ?>
        <tr>
            <td>#<?= (int) $inv['id'] ?></td>
            <td><?= e($inv['full_name']) ?> <span class="muted">(<?= e($inv['reg_number']) ?>)</span></td>
            <td><?= e($inv['class_name'] ?? '—') ?></td>
            <td><?= e($inv['due_date']) ?></td>
            <td class="right"><?= e(money($inv['total'])) ?></td>
            <td class="right"><?= e(money($inv['paid'] - $inv['refunded'])) ?></td>
            <td class="right"><strong><?= e(money(max($inv['balance'], 0))) ?></strong></td>
            <td><?= fee_status_badge($inv) ?></td>
            <td><a class="btn btn-sm" href="fees.php?tab=view&invoice_id=<?= (int) $inv['id'] ?>">Open</a></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>
