<p class="mt"><a class="btn btn-outline btn-sm" href="fees.php?tab=invoices&year=<?= e($detail['academic_year']) ?>&term=<?= e($detail['term']) ?>">← Back to invoices</a></p>

<div class="stat-grid">
    <div class="stat"><span class="icon"><?= sms_icon('receipt', 28) ?></span><div><div class="num" style="font-size:19px"><?= e($detail['full_name']) ?></div><div class="lbl"><?= e($detail['reg_number']) ?><?= $detail['class_name'] ? ' · ' . e($detail['class_name']) : '' ?></div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('calendar', 28) ?></span><div><div class="num" style="font-size:19px"><?= e($detail['academic_year'] . ' · ' . $detail['term']) ?></div><div class="lbl">Issued <?= e($detail['issue_date']) ?> · Due <?= e($detail['due_date']) ?></div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('banknote', 28) ?></span><div><div class="num"><?= e(money($detail['total'])) ?></div><div class="lbl">Invoice total</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon((float) $detail['balance'] > 0.005 ? 'alert-triangle' : 'check-circle', 28, (float) $detail['balance'] > 0.005 ? 'icon-danger' : 'icon-success') ?></span><div><div class="num" style="color:<?= (float) $detail['balance'] > 0.005 ? 'var(--danger)' : 'var(--success)' ?>"><?= e(money(max($detail['balance'], 0))) ?></div><div class="lbl"><?= fee_status_badge($detail) ?></div></div></div>
</div>

<div class="grid-2">
    <div class="card" style="margin-bottom:0">
        <h2>Invoice items — #<?= (int) $detail['id'] ?><?= $detail['note'] ? ' · ' . e($detail['note']) : '' ?></h2>
        <div class="table-wrap"><table>
            <tr><th>Item</th><th class="right">Amount</th></tr>
            <?php foreach ($items as $it): ?>
            <tr>
                <td><?= e($it['label']) ?></td>
                <td class="right"><?= e(money($it['amount'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <tr><th>Total</th><th class="right"><?= e(money($detail['total'])) ?></th></tr>
        </table></div>
    </div>

    <div class="card" style="margin-bottom:0">
        <h2>Payments on this invoice</h2>
        <?php if (!$payments): ?><p class="empty">Nothing paid yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Receipt</th><th>When</th><th>Type</th><th>Method</th><th class="right">Amount</th><th>By</th><th></th></tr>
            <?php foreach ($payments as $p): ?>
            <tr>
                <td><strong><?= e($p['receipt_no']) ?></strong></td>
                <td><?= e(substr((string) $p['paid_at'], 0, 16)) ?></td>
                <td><span class="badge badge-<?= $p['type'] === 'refund' ? 'warning' : 'success' ?>"><?= e(ucfirst($p['type'])) ?></span></td>
                <td><?= e(str_replace('_', ' ', $p['method'])) ?><?= $p['reference'] ? ' <span class="muted">(' . e($p['reference']) . ')</span>' : '' ?></td>
                <td class="right"><?= e(money($p['type'] === 'refund' ? -$p['amount'] : $p['amount'])) ?></td>
                <td class="muted"><?= e($p['collector_name'] ?? '—') ?></td>
                <td><a class="btn btn-sm btn-outline" href="receipt_print.php?payment_id=<?= (int) $p['id'] ?>" target="_blank"><?= sms_icon('printer', 16) ?></a></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>
</div>

<?php if ((float) $detail['total'] > 0): ?>
<div class="card mt">
    <h2>Record a payment / refund on invoice #<?= (int) $detail['id'] ?></h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="record_payment">
        <input type="hidden" name="invoice_id" value="<?= (int) $detail['id'] ?>">
        <div class="form-grid">
            <div class="field">
                <label for="rp-type">Type</label>
                <select id="rp-type" name="type">
                    <option value="payment">Payment (money in)</option>
                    <option value="refund">Refund (money out)</option>
                </select>
            </div>
            <div class="field">
                <label for="rp-amount">Amount (<?= e(school('currency')) ?>)</label>
                <input id="rp-amount" type="number" name="amount" min="0.01" step="0.01" required>
            </div>
            <div class="field">
                <label for="rp-method">Method</label>
                <select id="rp-method" name="method">
                    <option value="cash">Cash</option>
                    <option value="bank_transfer">Bank transfer</option>
                    <option value="mobile_money">Mobile money</option>
                    <option value="card">Card</option>
                </select>
            </div>
            <div class="field">
                <label for="rp-when">Date &amp; time</label>
                <input id="rp-when" type="datetime-local" name="paid_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required>
            </div>
            <div class="field">
                <label for="rp-ref">Reference (slip / txn no.)</label>
                <input id="rp-ref" type="text" name="reference" maxlength="80">
            </div>
            <div class="field">
                <label for="rp-note">Note</label>
                <input id="rp-note" type="text" name="note" maxlength="255">
            </div>
        </div>
        <button class="btn" type="submit">Record &amp; issue receipt</button>
    </form>
</div>
<?php endif; ?>
