<?php if (!$studentId): ?>
    <div class="flash flash-warning" style="margin:0 0 20px">
        <?= $role === 'student' ? 'No student record is linked to your account — ask the office to link it.'
                                : 'No child is linked to your account — ask the office to link your children.' ?>
    </div>
<?php else: ?>
    <?php if (count($children) > 1): ?>
    <div class="card" style="padding:14px 20px">
        <form method="get" class="filters" style="margin:0">
            <div class="field" style="flex:1">
                <label for="child">Child</label>
                <select id="child" name="child" onchange="this.form.submit()">
                    <?= select_options(
                        array_map(fn($c) => ['id' => (string) $c['id'], 'label' => $c['full_name'] . ' (' . $c['reg_number'] . ')'], $children),
                        'id', 'label', (string) $studentId) ?>
                </select>
            </div>
            <noscript><button class="btn btn-sm" type="submit">Show</button></noscript>
        </form>
    </div>
    <?php endif; ?>

    <?= fee_status_banner($summary) ?>

    <div class="stat-grid">
        <div class="stat"><span class="icon"><?= sms_icon('receipt', 28) ?></span><div><div class="num"><?= e(money($summary['total'])) ?></div><div class="lbl">Total billed<?= $child ? ' — ' . e($child['full_name']) : '' ?></div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('check-circle', 28, 'icon-success') ?></span><div><div class="num" style="color:var(--success)"><?= e(money($summary['paid'] - $summary['refunded'])) ?></div><div class="lbl">Paid</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon($summary['balance'] > 0.005 ? 'alert-triangle' : 'check-circle', 28, $summary['balance'] > 0.005 ? 'icon-danger' : 'icon-success') ?></span><div><div class="num" style="color:<?= $summary['balance'] > 0.005 ? 'var(--danger)' : 'var(--success)' ?>"><?= e(money(max($summary['balance'], 0))) ?></div><div class="lbl">Outstanding balance</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('calendar', 28) ?></span><div><div class="num" style="font-size:18px"><?= $summary['next_due'] ? e($summary['next_due']) : '—' ?></div><div class="lbl">Next payment due</div></div></div>
    </div>

    <div class="card">
        <h2>Invoices</h2>
        <?php if (!$invoices): ?><p class="empty">No invoices issued yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Invoice</th><th>Period</th><th>Issued</th><th>Due</th><th class="right">Total</th><th class="right">Paid</th><th class="right">Balance</th><th>Status</th><th></th></tr>
            <?php foreach ($invoices as $inv): ?>
            <tr>
                <td>#<?= (int) $inv['id'] ?></td>
                <td><?= e($inv['academic_year'] . ' · ' . $inv['term']) ?></td>
                <td class="muted"><?= e($inv['issue_date']) ?></td>
                <td><?= e($inv['due_date']) ?></td>
                <td class="right"><?= e(money($inv['total'])) ?></td>
                <td class="right"><?= e(money($inv['paid'] - $inv['refunded'])) ?></td>
                <td class="right"><strong><?= e(money(max($inv['balance'], 0))) ?></strong></td>
                <td><?= fee_status_badge($inv) ?></td>
                <td><a class="btn btn-sm btn-outline" href="fees.php?tab=view&invoice_id=<?= (int) $inv['id'] ?>">Details</a></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Payments &amp; receipts</h2>
        <?php if (!$payments): ?><p class="empty">No payments recorded yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Receipt</th><th>Date</th><th>Period</th><th>Type</th><th>Method</th><th class="right">Amount</th><th></th></tr>
            <?php foreach ($payments as $p): ?>
            <tr>
                <td><strong><?= e($p['receipt_no']) ?></strong></td>
                <td><?= e(substr((string) $p['paid_at'], 0, 16)) ?></td>
                <td class="muted"><?= e($p['academic_year'] . ' · ' . $p['term']) ?></td>
                <td><span class="badge badge-<?= $p['type'] === 'refund' ? 'warning' : 'success' ?>"><?= e(ucfirst($p['type'])) ?></span></td>
                <td><?= e(str_replace('_', ' ', $p['method'])) ?></td>
                <td class="right"><?= e(money($p['type'] === 'refund' ? -$p['amount'] : $p['amount'])) ?></td>
                <td><a class="btn btn-sm btn-outline" href="receipt_print.php?payment_id=<?= (int) $p['id'] ?>" target="_blank"><?= sms_icon('printer', 15) ?> Receipt</a></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
        <p class="muted mt">Receipts can be reprinted at any time. Questions about your balance? Contact the school office.</p>
    </div>
<?php endif; ?>
