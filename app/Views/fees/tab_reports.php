<div class="card">
    <h2>Defaulters — <?= e($year) ?> <?= e($term) ?></h2>
    <form method="get" class="filters">
        <input type="hidden" name="tab" value="reports">
        <div class="field">
            <label for="d-year">Academic year</label>
            <input id="d-year" type="text" name="year" value="<?= e($year) ?>">
        </div>
        <div class="field">
            <label for="d-term">Term</label>
            <select id="d-term" name="term"><?= select_options(
                array_map(fn($t) => ['t' => $t, 'label' => $t], $terms), 't', 'label', $term) ?></select>
        </div>
        <button class="btn btn-outline" type="submit">Filter</button>
    </form>
    <form method="post" style="margin-bottom:16px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="send_reminders">
        <input type="hidden" name="academic_year" value="<?= e($year) ?>">
        <input type="hidden" name="term" value="<?= e($term) ?>">
        <button class="btn" type="submit"><?= sms_icon('bell') ?> Send fee reminders (<?= count($outstanding) ?> with balance)</button>
    </form>
    <?php if (!$outstanding): ?><p class="empty">Nobody owes anything for this period</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student</th><th>Class</th><th>Invoice</th><th>Due</th><th class="right">Balance</th><th>Parents to call</th></tr>
        <?php foreach ($outstanding as $inv): $over = App\Models\FeeInvoice::isOverdue($inv); ?>
        <tr<?= $over ? ' style="background:#fef2f2"' : '' ?>>
            <td><?= e($inv['full_name']) ?> <span class="muted">(<?= e($inv['reg_number']) ?>)</span></td>
            <td><?= e($inv['class_name'] ?? '—') ?></td>
            <td><a href="fees.php?tab=view&invoice_id=<?= (int) $inv['id'] ?>">#<?= (int) $inv['id'] ?></a></td>
            <td><?= e($inv['due_date']) ?><?= $over ? ' <span class="badge badge-danger">overdue</span>' : '' ?></td>
            <td class="right"><strong><?= e(money($inv['balance'])) ?></strong></td>
            <td class="muted"><?= e($inv['parent_phones'] ?: 'no parents linked') ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<div class="grid-2">
    <div class="card" style="margin-bottom:0">
        <h2>Daily collection</h2>
        <form method="get" class="filters">
            <input type="hidden" name="tab" value="reports">
            <div class="field">
                <label for="d-day">Date</label>
                <input id="d-day" type="date" name="day" value="<?= e($day) ?>">
            </div>
            <button class="btn btn-outline" type="submit">Show</button>
        </form>
        <?php if (!$daily): ?><p class="empty">No money moved on <?= e($day) ?>.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Method</th><th class="right">Transactions</th><th class="right">Net collected</th></tr>
            <?php foreach ($daily as $r): ?>
            <tr>
                <td><?= e(ucfirst(str_replace('_', ' ', $r['method']))) ?></td>
                <td class="right"><?= (int) $r['txn'] ?></td>
                <td class="right"><?= e(money($r['net'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <tr><th>Total</th><th></th><th class="right"><?= e(money($dayNet)) ?></th></tr>
        </table></div>
        <h2 style="margin-top:16px">Transactions</h2>
        <div class="table-wrap"><table>
            <tr><th>Receipt</th><th>Student</th><th>Type</th><th class="right">Amount</th><th>By</th></tr>
            <?php foreach ($dayRows as $p): ?>
            <tr>
                <td><a href="receipt_print.php?payment_id=<?= (int) $p['id'] ?>" target="_blank"><?= e($p['receipt_no']) ?></a></td>
                <td><?= e($p['student_name']) ?></td>
                <td><span class="badge badge-<?= $p['type'] === 'refund' ? 'warning' : 'success' ?>"><?= e(ucfirst($p['type'])) ?></span></td>
                <td class="right"><?= e(money($p['type'] === 'refund' ? -$p['amount'] : $p['amount'])) ?></td>
                <td class="muted"><?= e($p['collector_name'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
        <h2>Term collection — <?= e($year) ?> <?= e($term) ?></h2>
        <?php if (!$summary): ?><p class="empty">No invoices for this period.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Class</th><th class="right">Invoices</th><th class="right">Expected</th><th class="right">Collected</th><th class="right">Outstanding</th></tr>
            <?php foreach ($summary as $row): ?>
            <tr>
                <td><?= e($row['class_name']) ?></td>
                <td class="right"><?= (int) $row['invoices'] ?></td>
                <td class="right"><?= e(money($row['expected'])) ?></td>
                <td class="right" style="color:var(--success)"><?= e(money($row['collected'])) ?></td>
                <td class="right" style="color:var(--danger)"><?= e(money($row['outstanding'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php
            $exp = array_sum(array_map(fn($r) => (float) $r['expected'], $summary));
            $col = array_sum(array_map(fn($r) => (float) $r['collected'], $summary));
            $out = array_sum(array_map(fn($r) => (float) $r['outstanding'], $summary));
            ?>
            <tr>
                <th>Total</th>
                <th></th>
                <th class="right"><?= e(money($exp)) ?></th>
                <th class="right"><?= e(money($col)) ?></th>
                <th class="right"><?= e(money($out)) ?></th>
            </tr>
        </table></div>
        <p class="muted mt">Collection rate: <strong><?= $exp > 0 ? e((string) round($col / $exp * 100, 1)) : '0' ?>%</strong> of expected.</p>
        <?php endif; ?>
    </div>
</div>
