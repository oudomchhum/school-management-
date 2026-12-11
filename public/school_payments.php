<?php
/**
 * school_payments.php — School Payments module.
 *
 * A flexible, non-fee money ledger: records payments a student makes to the
 * school for any purpose, independent of the fee/invoice system — e.g. a
 * student paying $400 for a "Computer Science course · Term 1".
 *
 *   admin/registrar → record payment / refund, view totals & history
 *   student         → my school payments (read-only)
 *   parent          → linked children's school payments (read-only)
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('school_payments');

$role     = auth()->role();
$userId   = (int) auth()->user()['id'];
$isOffice = in_array($role, ['admin', 'registrar'], true);

$ctrl = new App\Controllers\SchoolPaymentController(db());

// ---- which student ids may this account see? (null = office: all) --------
$visibleStudentIds = null;
if ($role === 'student') {
    $sid = auth()->studentId();
    $visibleStudentIds = $sid !== null ? [(int) $sid] : [];
} elseif ($role === 'parent') {
    $parentId = auth()->parentId();
    $visibleStudentIds = $parentId !== null
        ? array_map(static fn($c) => (int) $c['id'], (new App\Models\ParentModel(db()))->childrenOf($parentId))
        : [];
}

// ---- POST actions (office only) ------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isOffice) {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'store_payment') {
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $purpose   = trim($_POST['purpose'] ?? '');
            $amount    = (float) ($_POST['amount'] ?? 0);
            if ($studentId <= 0 || $purpose === '') {
                flash('Pick a student and enter the purpose of the payment.', 'error');
            } elseif ($amount <= 0) {
                flash('Payment amount must be positive.', 'error');
            } else {
                $id = $ctrl->store([
                    'student_id'     => $studentId,
                    'purpose'        => $purpose,
                    'academic_year'  => trim($_POST['academic_year'] ?? ''),
                    'term'           => trim($_POST['term'] ?? ''),
                    'amount'         => $amount,
                    'method'         => $_POST['method'] ?? 'cash',
                    'reference'      => trim($_POST['reference'] ?? '') ?: null,
                    'paid_at'        => trim($_POST['paid_at'] ?? '') ?: date('Y-m-d H:i:s'),
                    'note'           => trim($_POST['note'] ?? '') ?: null,
                    'recorded_by'    => $userId,
                ]);
                flash('School payment recorded — receipt S-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT) . '.');
            }
        } elseif ($action === 'reverse_payment' && !empty($_POST['id']) && !empty($_POST['reversal_note'])) {
            $ctrl->reverse((int) $_POST['id'], trim($_POST['reversal_note']), $userId);
            flash('Refund recorded. A reversal entry has been added to the ledger.');
        } else {
            flash('Fill in the required fields.', 'error');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    } catch (\InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('school_payments.php');
}

// ---- load data -----------------------------------------------------------
$totals  = $ctrl->totals();
$payments = $ctrl->index();
if ($visibleStudentIds !== null) {
    $payments = array_values(array_filter(
        $payments,
        static fn($p) => in_array((int) $p['student_id'], $visibleStudentIds, true)
    ));
}

$students = $isOffice ? (new App\Controllers\StudentController(db()))->index() : [];
$yearDefault = App\Services\FeeService::defaultAcademicYear();

require __DIR__ . '/partials/layout.php';
layout_start('School Payments', 'school_payments');
?>

<?php if ($isOffice): ?>
<div class="stat-grid">
    <div class="stat"><div class="num"><?= e(money($totals['this_month'])) ?></div><div class="lbl">Collected this month</div></div>
    <div class="stat"><div class="num"><?= e(money($totals['total'])) ?></div><div class="lbl">Total collected</div></div>
    <div class="stat"><div class="num"><?= (int) $totals['students_paid'] ?></div><div class="lbl">Students paid</div></div>
    <div class="stat"><div class="num"><?= (int) $totals['count'] ?></div><div class="lbl">Payment records</div></div>
</div>

<div class="card">
    <h2>Record a school payment</h2>
    <p class="muted">Collect money from a student for anything the school offers that is not part of the fee invoice system — e.g. “Computer Science course”, “Extra classes”, “Sports kit”.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="store_payment">
        <div class="form-grid">
            <div class="field"><label>Student *</label>
                <select name="student_id" required>
                    <option value="">— choose —</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= e(($s['reg_number'] ?? '') . ' — ' . $s['full_name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Purpose *</label>
                <input type="text" name="purpose" required maxlength="120"
                       placeholder="e.g. Computer Science course"></div>
            <div class="field"><label>Academic year</label>
                <input type="text" name="academic_year" value="<?= e($yearDefault) ?>" maxlength="20"></div>
            <div class="field"><label>Term</label>
                <input type="text" name="term" value="Term 1" maxlength="20" placeholder="Term 1"></div>
            <div class="field"><label>Amount *</label>
                <input type="number" step="0.01" min="0.01" name="amount" required></div>
            <div class="field"><label>Method</label>
                <select name="method">
                    <?php foreach (['cash', 'bank_transfer', 'mobile_money', 'card'] as $m): ?>
                        <option value="<?= $m ?>"><?= ucwords(str_replace('_', ' ', $m)) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Reference</label>
                <input type="text" name="reference"></div>
            <div class="field"><label>Paid at</label>
                <input type="datetime-local" name="paid_at" value="<?= date('Y-m-d\TH:i') ?>"></div>
            <div class="field" style="grid-column: 1 / -1"><label>Note</label>
                <input type="text" name="note" placeholder="First installment, full term, extra sessions…"></div>
        </div>
        <div class="mt">
            <button class="btn" type="submit">Record payment</button>
        </div>
    </form>
</div>
<?php else: ?>
<div class="card">
    <h2><?= $role === 'parent' ? 'My children’s school payments' : 'My school payments' ?></h2>
    <p class="muted">Payments made to the school outside of the fee invoices (courses, extra classes, kits…). Receipts can be reprinted anytime.</p>
</div>
<?php endif; ?>


<div class="card">
    <h2>Payment history (<?= count($payments) ?>)</h2>
    <?php if (!$payments): ?><p class="empty">No school payments recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Receipt</th><th>Student</th><th>Purpose</th><th>Period</th><th>Type</th><th>Amount</th><th>Method</th><th>Reference</th><th>Paid at</th><?php if ($isOffice): ?><th></th><?php endif; ?></tr>
        <?php foreach ($payments as $p): ?>
        <tr>
            <td><a href="school_receipt_print.php?payment_id=<?= (int) $p['id'] ?>" target="_blank"><?= e($p['receipt_no']) ?></a></td>
            <td><?= e($p['student_name']) ?><?php if (($p['reg_number'] ?? '') !== ''): ?> <span class="muted">(<?= e($p['reg_number']) ?>)</span><?php endif; ?></td>
            <td><?= e($p['purpose']) ?></td>
            <td><?= e(trim(($p['academic_year'] ?? '') . ' ' . ($p['term'] ?? '')) ?: '—') ?></td>
            <td><span class="badge badge-<?= ($p['type'] ?? 'payment') === 'payment' ? 'success' : 'danger' ?>"><?= e(ucfirst($p['type'] ?? 'payment')) ?></span></td>
            <td><?= e(money(($p['type'] ?? 'payment') === 'refund' ? -$p['amount'] : $p['amount'])) ?></td>
            <td><?= ucwords(str_replace('_', ' ', (string) $p['method'])) ?></td>
            <td><?= e($p['reference'] ?? '—') ?></td>
            <td><?= e($p['paid_at']) ?></td>
            <?php if ($isOffice): ?>
            <td class="right">
                <?php if (($p['type'] ?? 'payment') === 'payment'): ?>
                <form class="inline" method="post" onsubmit="return submitReversal(this)">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reverse_payment">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="reversal_note" value="">
                    <button class="btn btn-sm btn-warning" type="submit">Refund</button>
                </form>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<script>
function submitReversal(form) {
    const note = prompt('Reason for the refund (required):');
    if (!note || note.trim() === '') { return false; }
    form.querySelector('[name=reversal_note]').value = note.trim();
    return confirm('This will add a refund (reversal) entry to the ledger. Continue?');
}
</script>

<?php layout_end(); ?>

