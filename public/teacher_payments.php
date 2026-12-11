<?php
/**
 * teacher_payments.php — Teacher Payment module (payroll for teaching staff).
 * Record/monthly payments per teacher, review totals & history. (admin / registrar)
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('teacher_payments');

$ctrl     = new App\Controllers\TeacherPaymentController(db());
$teachers = (new App\Controllers\TeacherController(db()))->index();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $data = [
        'teacher_id' => (int) ($_POST['teacher_id'] ?? 0),
        'period'     => trim($_POST['period'] ?? ''),
        'amount'     => (float) ($_POST['amount'] ?? 0),
        'method'     => $_POST['method'] ?? 'bank_transfer',
        'reference'  => trim($_POST['reference'] ?? '') ?: null,
        'paid_at'    => trim($_POST['paid_at'] ?? '') ?: date('Y-m-d H:i:s'),
        'note'       => trim($_POST['note'] ?? '') ?: null,
    ];
    try {
        if ($action === 'store_payment' && $data['teacher_id'] > 0 && $data['period'] !== '') {
            if ($data['amount'] <= 0) {
                flash('Payment amount must be positive.', 'error');
            } else {
                $data['recorded_by'] = (int) auth()->user()['id'];
                $ctrl->store($data);
                flash('Teacher payment recorded.');
            }
        } elseif ($action === 'reverse_payment' && !empty($_POST['id']) && !empty($_POST['reversal_note'])) {
            $ctrl->reverse((int) $_POST['id'], $_POST['reversal_note'], (int) auth()->user()['id']);
            flash('Payment reversal recorded. A new reversal entry has been added to the ledger.');
        } else {
            flash('Pick a teacher and a pay period.', 'error');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    } catch (\InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('teacher_payments.php');
}

$payments = $ctrl->index();
$totals   = $ctrl->totals();

require __DIR__ . '/partials/layout.php';
layout_start('Teacher Payments', 'teacher_payments');
?>

<div class="stat-grid">
    <div class="stat"><div class="num"><?= e(money($totals['this_month'])) ?></div><div class="lbl">Paid this month</div></div>
    <div class="stat"><div class="num"><?= e(money($totals['total'])) ?></div><div class="lbl">Total paid</div></div>
    <div class="stat"><div class="num"><?= (int) $totals['teachers_paid'] ?></div><div class="lbl">Teachers paid</div></div>
    <div class="stat"><div class="num"><?= (int) $totals['count'] ?></div><div class="lbl">Payment records</div></div>
</div>

<div class="card">
    <h2>Record a teacher payment</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="store_payment">
        <div class="form-grid">
            <div class="field"><label>Teacher *</label>
                <select name="teacher_id" required>
                    <option value="">— choose —</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int) $t['id'] ?>">
                            <?= e($t['staff_number'] . ' — ' . $t['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Pay period *</label>
                <input type="text" name="period" required placeholder="2026-08 or 2026/2027 - Term 1"></div>
            <div class="field"><label>Amount *</label>
                <input type="number" step="0.01" min="0.01" name="amount" required></div>
            <div class="field"><label>Method</label>
                <select name="method">
                    <?php foreach (['bank_transfer', 'cash', 'mobile_money', 'card'] as $m): ?>
                        <option value="<?= $m ?>"><?= ucwords(str_replace('_', ' ', $m)) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Reference</label>
                <input type="text" name="reference"></div>
            <div class="field"><label>Paid at</label>
                <input type="datetime-local" name="paid_at" value="<?= date('Y-m-d\TH:i') ?>"></div>
            <div class="field" style="grid-column: 1 / -1"><label>Note</label>
                <input type="text" name="note" placeholder="Salary for August, bonus, arrears…"></div>
        </div>
        <div class="mt">
            <button class="btn" type="submit">Record payment</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>Payment history (<?= count($payments) ?>)</h2>
    <?php if (!$payments): ?><p class="empty">No payments recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Teacher</th><th>Period</th><th>Type</th><th>Amount</th><th>Method</th><th>Reference</th><th>Paid at</th><th></th></tr>
        <?php foreach ($payments as $p): ?>
        <tr>
            <td><?= e($p['teacher_name'] ?? '—') ?></td>
            <td><?= e($p['period']) ?></td>
            <td>
                <span class="badge badge-<?= $p['type'] === 'payment' ? 'success' : 'danger' ?>">
                    <?= e(ucfirst($p['type'] ?? 'payment')) ?>
                </span>
            </td>
            <td><?= e(money($p['amount'])) ?></td>
            <td><?= ucwords(str_replace('_', ' ', (string) $p['method'])) ?></td>
            <td><?= e($p['reference'] ?? '—') ?></td>
            <td><?= e($p['paid_at']) ?></td>
            <td class="right">
                <?php if (($p['type'] ?? 'payment') === 'payment'): ?>
                <form class="inline" method="post" onsubmit="return submitReversal(this)">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reverse_payment">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="reversal_note" value="">
                    <button class="btn btn-sm btn-warning" type="submit">Reverse</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<script>
function submitReversal(form) {
    const note = prompt('Reason for reversal (required):');
    if (!note || note.trim() === '') { return false; }
    form.querySelector('[name=reversal_note]').value = note.trim();
    return confirm('This will create a reversal entry in the ledger. Continue?');
}
</script>

<?php layout_end(); ?>

