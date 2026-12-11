<div class="card">
    <h2>Add a fee item</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_structure">
        <div class="form-grid">
            <div class="field">
                <label for="fs-class">Class</label>
                <select id="fs-class" name="class_id">
                    <option value="">All classes (school-wide)</option>
                    <?= select_options(
                        array_map(fn($c) => ['id' => (string) $c['id'], 'label' => $c['name'] . ' (' . $c['code'] . ')'], $classes),
                        'id', 'label', $_POST['class_id'] ?? '') ?>
                </select>
            </div>
            <div class="field">
                <label for="fs-year">Academic year</label>
                <input id="fs-year" type="text" name="academic_year" value="<?= e($year) ?>" placeholder="2026/2027" required>
            </div>
            <div class="field">
                <label for="fs-term">Term</label>
                <select id="fs-term" name="term"><?= select_options(
                    array_map(fn($t) => ['t' => $t, 'label' => $t], $terms), 't', 'label', $term) ?></select>
            </div>
            <div class="field">
                <label for="fs-item">Fee item</label>
                <input id="fs-item" type="text" name="item_name" maxlength="100" placeholder="Tuition / Transport / Exam fee…" required>
            </div>
            <div class="field">
                <label for="fs-amount">Amount (<?= e(school('currency')) ?>)</label>
                <input id="fs-amount" type="number" name="amount" min="0.01" step="0.01" required>
            </div>
        </div>
        <button class="btn" type="submit">Add fee item</button>
    </form>
</div>

<div class="card">
    <h2>Fee structure catalogue</h2>
    <?php if (!$structures): ?><p class="empty">No fee items yet — add the first one above (e.g. Tuition for Term 1).</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Academic year</th><th>Term</th><th>Class</th><th>Fee item</th><th class="right">Amount</th><th>Status</th><th></th></tr>
        <?php foreach ($structures as $s): ?>
        <tr>
            <td><?= e($s['academic_year']) ?></td>
            <td><?= e($s['term']) ?></td>
            <td><?= $s['class_id'] === null ? '<span class="badge badge-info">All classes</span>' : e($s['class_name'] . ' (' . $s['class_code'] . ')') ?></td>
            <td><?= e($s['item_name']) ?></td>
            <td class="right"><?= e(money($s['amount'])) ?></td>
            <td><?= $s['is_active'] ? '<span class="badge badge-success">active</span>' : '<span class="badge badge-muted">retired</span>' ?></td>
            <td><?php if ($s['is_active']): ?>
                <form class="inline" method="post" onsubmit="return confirm('Retire this fee item? Existing invoices are not affected.')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="deactivate_structure"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Retire</button>
                </form>
                <?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <p class="muted mt">Fee items are copied into each invoice when it is generated — retiring an item never changes past invoices.</p>
    <?php endif; ?>
</div>
