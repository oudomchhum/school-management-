<?php
/**
 * receipt_print.php — standalone, print-friendly official fee receipt.
 *
 * Access: admin/registrar → any payment; student → own payments;
 * parent → payments of linked children. Reprints are always allowed
 * (parents lose receipts); every copy carries the receipt serial so
 * the office can verify it against the ledger.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('fees');

$role      = auth()->role();
$paymentId = (int) ($_GET['payment_id'] ?? 0);
$payment   = $paymentId > 0 ? (new App\Models\FeePayment(db()))->find($paymentId) : null;

if (!$payment) {
    http_response_code(404);
    exit('Receipt not found.');
}

// ---- access check ---------------------------------------------------------
$denied = false;
if ($role === 'student') {
    $denied = (int) $payment['student_id'] !== (int) (auth()->studentId() ?? 0);
} elseif ($role === 'parent') {
    $parentId = auth()->parentId();
    $children = $parentId ? (new App\Models\ParentModel(db()))->childrenOf($parentId) : [];
    $denied = !in_array((int) $payment['student_id'], array_map(fn($c) => (int) $c['id'], $children), true);
} elseif (!in_array($role, ['admin', 'registrar'], true)) {
    $denied = true;
}
if ($denied) {
    http_response_code(403);
    exit('Forbidden: you cannot view this receipt.');
}

// Live invoice position AFTER this payment (includes refunds).
$invoice = (new App\Models\FeeInvoice(db()))->find((int) $payment['invoice_id']);
$isRefund = $payment['type'] === 'refund';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Receipt <?= e($payment['receipt_no']) ?> — <?= e(school()) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Battambang:wght@400;700&family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="/assets/js/i18n.js" defer></script>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: "Kantumruy Pro", "Battambang", "Segoe UI", Georgia, serif; color: #111; background: #eef2f7; padding: 24px; font-size: 14px; }
    .sheet { max-width: 720px; margin: 0 auto; background: #fff; padding: 40px 48px; border: 1px solid #cbd5e1; border-radius: 8px; }
    .school { text-align: center; border-bottom: 3px double #111; padding-bottom: 12px; margin-bottom: 18px; }
    .school h1 { font-size: 23px; letter-spacing: 1px; }
    .school p { color: #444; margin-top: 2px; }
    .receipt-head { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 14px; }
    .receipt-head .no { font-size: 17px; font-weight: 700; }
    .refund-tag { display: inline-block; background: #fef3c7; color: #92400e; border: 1px solid #fcd34d;
                  padding: 2px 12px; border-radius: 99px; font-weight: 700; font-size: 12px; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0 10px; }
    th, td { border: 1px solid #999; padding: 7px 10px; text-align: left; }
    th { background: #f1f5f9; font-size: 12px; text-transform: uppercase; }
    .info td { border: none; padding: 2px 0; }
    .info td:first-child { font-weight: 600; width: 150px; }
    .amount { font-size: 20px; font-weight: 700; }
    .muted { color: #555; }
    .balance-box { border: 1px solid #999; border-radius: 6px; padding: 10px 14px; margin: 12px 0;
                   display: flex; justify-content: space-between; align-items: center; }
    .signatures { display: flex; justify-content: space-between; gap: 24px; margin-top: 56px; }
    .sig { flex: 1; text-align: center; }
    .sig .line { border-top: 1px solid #111; margin-bottom: 6px; padding-top: 26px; }
    .sig small { color: #444; }
    .toolbar { max-width: 720px; margin: 0 auto 14px; display: flex; gap: 10px; justify-content: flex-end; }
    .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid #2563eb; background: #2563eb; color: #fff;
           font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
    .btn-outline { background: #fff; color: #111; border-color: #94a3b8; }
    .verify { text-align: center; color: #555; font-size: 12px; margin-top: 20px; border-top: 1px dashed #aaa; padding-top: 10px; }
    @media print {
        body { background: #fff; padding: 0; }
        .sheet { border: none; border-radius: 0; max-width: none; padding: 0; }
        .toolbar { display: none !important; }
        .signatures { page-break-inside: avoid; }
    }
</style>
</head>
<body>

<div class="toolbar">
    <a class="btn btn-outline" href="fees.php">← Back to fees</a>
    <button class="btn" onclick="window.print()"><?= sms_icon('printer') ?> Print / Save as PDF</button>
</div>

<div class="sheet">
    <div class="school">
        <img src="<?= e(school('logo')) ?>" alt="<?= e(school('short')) ?> Logo" style="width:68px;height:68px;object-fit:contain;margin-bottom:6px">
        <h1><?= e(strtoupper(school())) ?></h1>
        <p><?= $isRefund ? 'Official Fee Refund Note' : 'Official Fee Receipt' ?></p>
        <p>Issued: <?= e(date('F j, Y')) ?></p>
    </div>

    <div class="receipt-head">
        <div>
            <div class="no">Receipt No: <?= e($payment['receipt_no']) ?></div>
            <div class="muted">Paid on: <?= e(substr((string) $payment['paid_at'], 0, 16)) ?></div>
        </div>
        <?php if ($isRefund): ?><span class="refund-tag">REFUND</span><?php endif; ?>
    </div>

    <table class="info">
        <tr>
            <td>Student</td><td><?= e($payment['student_name']) ?></td>
            <td>Reg number</td><td><?= e($payment['reg_number']) ?></td>
        </tr>
        <tr>
            <td>Class</td><td><?= e($payment['class_name'] ?? '—') ?></td>
            <td>Invoice</td><td>#<?= (int) $payment['invoice_id'] ?> (<?= e($payment['academic_year'] . ' · ' . $payment['term']) ?>)</td>
        </tr>
        <tr>
            <td>Payment method</td><td><?= e(ucfirst(str_replace('_', ' ', $payment['method']))) ?></td>
            <td>Reference</td><td><?= e($payment['reference'] ?? '—') ?></td>
        </tr>
        <tr>
            <td>Received by</td><td><?= e($payment['collector_name'] ?? 'School office') ?></td>
            <td>Note</td><td><?= e($payment['note'] ?? '—') ?></td>
        </tr>
    </table>

    <table>
        <tr><th>Description</th><th style="width:220px">Amount</th></tr>
        <tr>
            <td><?= $isRefund ? 'Refund of school fees' : 'Payment of school fees' ?> — <?= e($payment['academic_year'] . ', ' . $payment['term']) ?></td>
            <td class="amount"><?= $isRefund ? '−' : '' ?><?= e(money($payment['amount'])) ?></td>
        </tr>
    </table>

    <?php if ($invoice): ?>
    <div class="balance-box">
        <span>Invoice total: <strong><?= e(money($invoice['total'])) ?></strong></span>
        <span>Paid to date: <strong><?= e(money($invoice['paid'] - $invoice['refunded'])) ?></strong></span>
        <span>Outstanding balance:
            <strong style="color:<?= (float) $invoice['balance'] > 0.005 ? '#b91c1c' : '#166534' ?>">
                <?= e(money(max((float) $invoice['balance'], 0))) ?>
            </strong>
        </span>
    </div>
    <?php endif; ?>

    <div class="signatures">
        <div class="sig"><div class="line"></div>Receiver / Bursar<small> (signature)</small></div>
        <div class="sig"><div class="line"></div>School Stamp<small> &amp; seal</small></div>
        <div class="sig"><div class="line"></div>Parent / Guardian<small> (signature)</small></div>
    </div>

    <p class="verify">
        This receipt was issued by <?= e(school()) ?> · serial <?= e($payment['receipt_no']) ?>.
        Keep it safe — reprints can be requested at the school office and are checked against the fees ledger.
    </p>
</div>

</body>
</html>
