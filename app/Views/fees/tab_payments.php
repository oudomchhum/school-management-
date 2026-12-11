<div class="card">
    <h2>Record a payment</h2>
    <?php if (!$outstanding): ?>
        <p class="empty">No invoice currently has an outstanding balance — generate invoices first.</p>
    <?php else: ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="record_payment">
        <div class="form-grid">
            <div class="field" style="grid-column:1/-1">
                <label for="rp-inv">Invoice</label>
                <select id="rp-inv" name="invoice_id" required>
                    <?php foreach ($outstanding as $inv): ?>
                    <option value="<?= (int) $inv['id'] ?>">#<?= (int) $inv['id'] ?> — <?= e($inv['full_name']) ?> (<?= e($inv['reg_number']) ?>), <?= e($inv['academic_year'] . ' ' . $inv['term']) ?>, balance <?= e(money($inv['balance'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="rp2-amount">Amount (<?= e(school('currency')) ?>)</label>
                <input id="rp2-amount" type="number" name="amount" min="0.01" step="0.01" required>
            </div>
            <div class="field">
                <label for="rp2-method">Method</label>
                <select id="rp2-method" name="method">
                    <option value="cash">Cash</option>
                    <option value="bank_transfer">Bank transfer</option>
                    <option value="mobile_money">Mobile money</option>
                    <option value="card">Card</option>
                </select>
            </div>
            <div class="field">
                <label for="rp2-when">Date &amp; time</label>
                <input id="rp2-when" type="datetime-local" name="paid_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required>
            </div>
            <div class="field">
                <label for="rp2-ref">Reference (slip / txn no.)</label>
                <input id="rp2-ref" type="text" name="reference" maxlength="80">
            </div>
        </div>
        <button class="btn" type="submit">Record &amp; issue receipt</button>
    </form>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Recent payments &amp; refunds</h2>
    <?php if (!$recent): ?><p class="empty">Nothing recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Receipt</th><th>When</th><th>Student</th><th>Type</th><th>Method</th><th class="right">Amount</th><th>By</th><th></th></tr>
        <?php foreach ($recent as $p): ?>
        <tr>
            <td><strong><?= e($p['receipt_no']) ?></strong></td>
            <td><?= e(substr((string) $p['paid_at'], 0, 16)) ?></td>
            <td><?= e($p['student_name']) ?> <span class="muted">(<?= e($p['reg_number']) ?>)</span></td>
            <td><span class="badge badge-<?= $p['type'] === 'refund' ? 'warning' : 'success' ?>"><?= e(ucfirst($p['type'])) ?></span></td>
            <td><?= e(str_replace('_', ' ', $p['method'])) ?></td>
            <td class="right"><?= e(money($p['type'] === 'refund' ? -$p['amount'] : $p['amount'])) ?></td>
            <td class="muted"><?= e($p['collector_name'] ?? '—') ?></td>
            <td><a class="btn btn-sm btn-outline" href="receipt_print.php?payment_id=<?= (int) $p['id'] ?>" target="_blank"><?= sms_icon('printer', 15) ?> Receipt</a></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <p class="muted mt">The ledger is append-only: to correct a mistake, record a refund — never edit or delete a payment.</p>
    <?php endif; ?>
</div>
