<div class="card">
    <h2>Grant a discount</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_discount">
        <div class="form-grid">
            <div class="field">
                <label for="dc-student">Student</label>
                <select id="dc-student" name="student_id" required>
                    <option value="">— pick a student —</option>
                    <?= select_options(
                        array_map(fn($s) => ['id' => (string) $s['id'], 'label' => $s['full_name'] . ' (' . $s['reg_number'] . ')'], $students),
                        'id', 'label', '') ?>
                </select>
            </div>
            <div class="field">
                <label for="dc-kind">Kind</label>
                <select id="dc-kind" name="kind">
                    <option value="sibling">Sibling discount</option>
                    <option value="scholarship">Scholarship</option>
                    <option value="staff_child">Staff child</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div class="field">
                <label for="dc-year">Academic year</label>
                <input id="dc-year" type="text" name="academic_year" value="<?= e($year) ?>" required>
            </div>
            <div class="field">
                <label for="dc-term">Term</label>
                <select id="dc-term" name="term">
                    <option value="">All terms of the year</option>
                    <?php foreach ($terms as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="dc-percent">Percent (e.g. 10)</label>
                <input id="dc-percent" type="number" name="percent" min="0.01" max="100" step="0.01" placeholder="or →">
            </div>
            <div class="field">
                <label for="dc-amount">Flat amount (<?= e(school('currency')) ?>)</label>
                <input id="dc-amount" type="number" name="amount" min="0.01" step="0.01" placeholder="one of the two">
            </div>
            <div class="field" style="grid-column:1/-1">
                <label for="dc-reason">Reason (recorded for approval trail)</label>
                <input id="dc-reason" type="text" name="reason" maxlength="255" placeholder="e.g. 2nd child of the Abdi family">
            </div>
        </div>
        <button class="btn" type="submit">Add discount</button>
    </form>
    <p class="muted mt">Discounts are applied when invoices are generated, appearing as negative line items on the bill.</p>
</div>

<div class="card">
    <h2>Granted discounts</h2>
    <?php if (!$discounts): ?><p class="empty">No discounts yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student</th><th>Kind</th><th>Year</th><th>Term</th><th>Value</th><th>Reason</th><th></th></tr>
        <?php foreach ($discounts as $d): ?>
        <tr>
            <td><?= e($d['student_name']) ?> <span class="muted">(<?= e($d['reg_number']) ?>)</span></td>
            <td><span class="badge badge-info"><?= e(str_replace('_', ' ', $d['kind'])) ?></span></td>
            <td><?= e($d['academic_year']) ?></td>
            <td><?= e($d['term'] ?? 'All terms') ?></td>
            <td><?= $d['percent'] !== null
                ? e(rtrim(rtrim((string) $d['percent'], '0'), '.')) . '%'
                : e(money($d['amount'])) ?></td>
            <td class="muted"><?= e($d['reason'] ?? '—') ?></td>
            <td>
                <form class="inline" method="post" onsubmit="return confirm('Remove this discount? Already-issued invoices keep their amounts.')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_discount"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Remove</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>
