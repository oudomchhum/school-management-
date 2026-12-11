<?php
/**
 * fees.php — the bursar's office + the family view.
 *
 *   admin/registrar → structures · invoices (generate & view) · record
 *                     payment/refund · discounts · defaulters, daily
 *                     collection and term summary reports
 *   student         → my invoices, my payments, my receipts (read-only)
 *   parent          → same, per child (child picker)
 *
 * POST handling and per-tab data preparation live here; all markup is in
 * app/Views/fees/.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('fees');

$role     = auth()->role();
$userId   = (int) auth()->user()['id'];
$isOffice = in_array($role, ['admin', 'registrar'], true);

$ctrl   = new App\Controllers\FeeController(db());
$fees   = $ctrl->service();
$terms  = ['Term 1', 'Term 2', 'Term 3'];
$year   = trim($_GET['year'] ?? '') ?: App\Services\FeeService::defaultAcademicYear();
$term   = in_array(trim($_GET['term'] ?? ''), $terms, true) ? trim($_GET['term']) : $terms[0];

require APP_PATH . '/Views/fees/_helpers.php';
require __DIR__ . '/partials/layout.php';

// =====================================================================
// POST actions (office only)
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isOffice) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_structure') {
        $item = trim($_POST['item_name'] ?? '');
        $amount = (float) ($_POST['amount'] ?? 0);
        if ($item === '' || $amount <= 0) {
            flash('Fee item needs a name and a positive amount.', 'error');
        } else {
            try {
                $ctrl->storeStructure([
                    'class_id'       => $_POST['class_id'] ?? '',
                    'academic_year'  => trim($_POST['academic_year'] ?? ''),
                    'term'           => $_POST['term'] ?? '',
                    'item_name'      => $item,
                    'amount'         => $amount,
                ], $userId);
                flash('Fee item added.');
            } catch (\PDOException $e) {
                // uq_fs_item (migration 014): same item name already exists
                // for this year/term/scope.
                flash($e->getCode() === '23000'
                    ? "A fee item named \"{$item}\" already exists for that year/term and class scope."
                    : 'Database error: ' . $e->getMessage(), 'error');
            }
        }
        redirect('fees.php?tab=structures');

    } elseif ($action === 'deactivate_structure') {
        $ctrl->deactivateStructure((int) ($_POST['id'] ?? 0));
        flash('Fee item deactivated (existing invoices keep their history).');
        redirect('fees.php?tab=structures');

    } elseif ($action === 'generate') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $due     = trim($_POST['due_date'] ?? '');
        if ($classId <= 0 || $due === '') {
            flash('Pick a class and a due date to generate invoices.', 'error');
        } else {
            $result = $ctrl->generateInvoices([
                'class_id'       => $classId,
                'academic_year'  => trim($_POST['academic_year'] ?? ''),
                'term'           => $_POST['term'] ?? '',
                'due_date'       => $due,
                'note'           => trim($_POST['note'] ?? ''),
            ], $userId);
            flash("Invoices generated: {$result['created']} created, {$result['skipped']} already had one.");
        }
        redirect('fees.php?tab=invoices&year=' . urlencode(trim($_POST['academic_year'] ?? '')) . '&term=' . urlencode($_POST['term'] ?? ''));

    } elseif ($action === 'record_payment') {
        [$paymentId, $error] = $ctrl->storePayment($_POST, $userId);
        if ($error !== null) {
            flash($error, 'error');
        } else {
            flash('Payment recorded — receipt ' . 'R-' . str_pad((string) $paymentId, 6, '0', STR_PAD_LEFT) . '.');
        }
        $back = 'fees.php?tab=payments';
        if (!empty($_POST['invoice_id'])) {
            $back = 'fees.php?tab=view&invoice_id=' . (int) $_POST['invoice_id'];
        }
        redirect($back);

    } elseif ($action === 'add_discount') {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $percent   = $_POST['percent'] ?? '';
        $amount    = $_POST['amount'] ?? '';
        if ($studentId <= 0 || ($percent === '' && $amount === '')) {
            flash('Pick a student and give either a percent or a flat amount.', 'error');
        } else {
            $ctrl->storeDiscount([
                'student_id'    => $studentId,
                'academic_year' => trim($_POST['academic_year'] ?? ''),
                'term'          => $_POST['term'] ?? '',
                'kind'          => $_POST['kind'] ?? 'other',
                'percent'       => $percent,
                'amount'        => $amount,
                'reason'        => trim($_POST['reason'] ?? ''),
            ], $userId);
            flash('Discount added — it applies to the next generated invoices.');
        }
        redirect('fees.php?tab=discounts');

    } elseif ($action === 'delete_discount') {
        $ctrl->destroyDiscount((int) ($_POST['id'] ?? 0));
        flash('Discount removed.');
        redirect('fees.php?tab=discounts');

    } elseif ($action === 'send_reminders') {
        $count = $ctrl->sendReminders(trim($_POST['academic_year'] ?? ''), $_POST['term'] ?? '', $userId);
        flash("Fee reminders sent for {$count} student account(s) with a balance (max once per 7 days per student).");
        redirect('fees.php?tab=reports&year=' . urlencode(trim($_POST['academic_year'] ?? '')) . '&term=' . urlencode($_POST['term'] ?? ''));
    }
}

// =====================================================================
// STUDENT / PARENT — read-only family view
// =====================================================================
if (!$isOffice):
    if ($role === 'student') {
        $studentId = (int) (auth()->studentId() ?? 0);
        $children  = $studentId ? [['id' => $studentId, 'full_name' => 'My fees']] : [];
        $studentId = $studentId ?: null;
    } else { // parent
        $parentId  = auth()->parentId();
        $children  = $parentId ? (new App\Models\ParentModel(db()))->childrenOf($parentId) : [];
        $studentId = (int) ($_GET['child'] ?? 0);
        if ($studentId === 0 && $children) {
            $studentId = (int) $children[0]['id'];
        }
        if (!in_array($studentId, array_map(fn($c) => (int) $c['id'], $children), true)) {
            $studentId = 0;
        }
    }

    $invoices = [];
    $payments = [];
    $summary  = [];
    $child    = null;
    if ($studentId) {
        $invoiceModel = new App\Models\FeeInvoice(db());
        $invoices     = $invoiceModel->forStudent($studentId);
        $payments     = (new App\Models\FeePayment(db()))->forStudent($studentId);
        $summary      = $invoiceModel->studentSummary($studentId);
        foreach ($children as $c) {
            if ((int) $c['id'] === $studentId) { $child = $c; break; }
        }
    }

    layout_start('My Fees', 'fees');
    view('fees/family', [
        'role'      => $role,
        'studentId' => $studentId,
        'children'  => $children,
        'invoices'  => $invoices,
        'payments'  => $payments,
        'summary'   => $summary,
        'child'     => $child,
    ]);
    layout_end();
    exit;
endif;

// =====================================================================
// OFFICE VIEW (admin / registrar)
// =====================================================================
$classes  = (new App\Models\ClassModel(db()))->all('name ASC');
$students = (new App\Models\Student(db()))->all('full_name ASC');
$tab      = $_GET['tab'] ?? 'structures';
$validTabs = ['structures', 'invoices', 'view', 'payments', 'discounts', 'reports'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'structures';
}

$detail = null;
if ($tab === 'view') {
    $detail = (new App\Models\FeeInvoice(db()))->find((int) ($_GET['invoice_id'] ?? 0));
}

layout_start('Fees & Payments', 'fees');
view('fees/nav', ['tab' => $tab]);

if ($tab === 'structures') {
    view('fees/tab_structures', [
        'classes'    => $classes,
        'terms'      => $terms,
        'year'       => $year,
        'term'       => $term,
        'structures' => $fees->structureModel()->all(),
    ]);
} elseif ($tab === 'invoices') {
    view('fees/tab_invoices', [
        'classes'     => $classes,
        'terms'       => $terms,
        'year'        => $year,
        'term'        => $term,
        'classFilter' => (int) ($_GET['class_id'] ?? 0),
        'invoices'    => (new App\Models\FeeInvoice(db()))->listing($year, $term, (int) ($_GET['class_id'] ?? 0)),
    ]);
} elseif ($tab === 'view') {
    if ($detail) {
        view('fees/tab_view', [
            'detail'   => $detail,
            'items'    => (new App\Models\FeeInvoice(db()))->items((int) $detail['id']),
            'payments' => (new App\Models\FeePayment(db()))->forInvoice((int) $detail['id']),
        ]);
    } else {
        echo '<div class="card"><p class="empty">Invoice not found.</p></div>';
    }
} elseif ($tab === 'payments') {
    view('fees/tab_payments', [
        'outstanding' => array_filter(
            (new App\Models\FeeInvoice(db()))->listing('', ''),
            fn($i) => (float) $i['balance'] > 0.005 && (float) $i['total'] > 0
        ),
        'recent' => (new App\Models\FeePayment(db()))->recent(20),
    ]);
} elseif ($tab === 'discounts') {
    view('fees/tab_discounts', [
        'students'  => $students,
        'terms'     => $terms,
        'year'      => $year,
        'discounts' => $fees->discountModel()->all(),
    ]);
} else {
    $day          = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['day'] ?? '') ? $_GET['day'] : date('Y-m-d');
    $daily        = (new App\Models\FeePayment(db()))->dailyCollection($day);
    $invoiceModel = new App\Models\FeeInvoice(db());
    view('fees/tab_reports', [
        'year'        => $year,
        'term'        => $term,
        'terms'       => $terms,
        'outstanding' => $invoiceModel->outstanding($year, $term),
        'summary'     => $invoiceModel->collectionSummary($year, $term),
        'day'         => $day,
        'daily'       => $daily,
        'dayRows'     => (new App\Models\FeePayment(db()))->onDate($day),
        'dayNet'      => array_sum(array_map(fn($r) => (float) $r['net'], $daily)),
    ]);
}

layout_end();
