<?php
/**
 * scripts/algorithm_tests.php — self-contained checks for the core business
 * algorithms (grading, attendance rates, attendance upserts, fee balances,
 * payment/refund validation, invoice discounts, login lockout).
 *
 * Runs against a throw-away SQLite database so real data is never touched:
 *   php -d extension=pdo_sqlite scripts/algorithm_tests.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$tmpDb = sys_get_temp_dir() . '/sms_algo_test_' . getmypid() . '.sqlite';
@unlink($tmpDb);
putenv('SQLITE_PATH=' . $tmpDb);
putenv('DB_HOST=127.0.0.1');
putenv('DB_PORT=1'); // force the SQLite fallback, never touch a real MySQL

ob_start(); // keep "headers" unsent so session_regenerate_id() behaves like on the web
require __DIR__ . '/../bootstrap.php';

use App\Models\Attendance;
use App\Models\FeeInvoice;
use App\Services\AttendanceService;
use App\Services\FeeService;
use App\Services\GradeService;

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  [PASS] $name\n"; }
    else     { $fail++; echo "  [FAIL] $name" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$pdo = db();
check('Using isolated SQLite fallback', $pdo instanceof App\Core\SqliteFallbackPdo);
$_SESSION['user_id'] = 1; $_SESSION['role'] = 'admin'; $_SESSION['username'] = 'admin';

// ------------------------------------------------------------------
echo "\n1. Grading scale (GradeService)\n";
$cases = [[100,'A'],[90,'A'],[89.99,'B'],[80,'B'],[79.5,'C'],[70,'C'],[69,'D'],[60,'D'],[59,'E'],[50,'E'],[49.99,'F'],[0,'F']];
foreach ($cases as [$pct, $want]) {
    $got = GradeService::letter((float) $pct);
    check("letter($pct) = $want", $got === $want, "got $got");
}
check('letter(null) = "-"', GradeService::letter(null) === '-');
check('passes(50) true, passes(49.9) false', GradeService::passes(50.0) && !GradeService::passes(49.9));

// ------------------------------------------------------------------
echo "\n2. Attendance rate (present + excused count as attending)\n";
$att = new Attendance($pdo);
$rates = $att->ratesFor([1, 2, 3, 4, 5]);
// Seed: student 2 → today absent (subj 1), yesterday present (subj 2) → 1/2 = 50%
check('Student 2 rate = 50%', ($rates[2]['rate'] ?? null) == 50.0, json_encode($rates[2] ?? null));
// Student 3 → late + present → late does NOT count → 50%
check('Student 3 (late+present) rate = 50%', ($rates[3]['rate'] ?? null) == 50.0, json_encode($rates[3] ?? null));
// Student 5 → excused + present → 100%
check('Student 5 (excused+present) rate = 100%', ($rates[5]['rate'] ?? null) == 100.0, json_encode($rates[5] ?? null));
check('Student with no records has no rate', !isset($att->ratesFor([8])[8]));
$single = $att->studentRate(2);
check('studentRate() agrees with ratesFor()', (float) $single['rate'] === (float) $rates[2]['rate']);
$sub1 = $att->ratesFor([2], 1);
check('Subject filter: student 2 in subject 1 = 0%', ($sub1[2]['rate'] ?? null) == 0.0, json_encode($sub1[2] ?? null));

$grid = $att->monthGrid(date('Y-m'));
$g2 = null;
foreach ($grid['rows'] as $r) { if ($r['student_id'] === 2) { $g2 = $r; } }
$sameMonth = date('Y-m') === date('Y-m', strtotime('-1 day'));
check('monthGrid() rate matches ratesFor() for student 2',
    $g2 !== null && (!$sameMonth || $g2['rate'] == $rates[2]['rate']), json_encode($g2));

// ------------------------------------------------------------------
echo "\n3. Attendance upsert (no duplicate rows)\n";
$d = '2026-11-02';
$count = fn(int $sid, ?int $sub) => (int) $pdo->query(
    "SELECT COUNT(*) FROM attendance WHERE student_id = $sid AND attendance_date = '$d' AND "
    . ($sub === null ? 'subject_id IS NULL' : "subject_id = $sub"))->fetchColumn();

$att->mark(6, null, $d, 'present', null, 1);
$att->mark(6, null, $d, 'absent', 'sick', 1);
$att->mark(6, 0, $d, 'late', null, 1);
check('General attendance marked 3× → 1 row', $count(6, null) === 1, (string) $count(6, null));
$st = $pdo->query("SELECT status FROM attendance WHERE student_id = 6 AND subject_id IS NULL AND attendance_date = '$d'")->fetchColumn();
check('General attendance keeps the latest status (late)', $st === 'late', (string) $st);

$att->mark(6, 3, $d, 'present', null, 1);
$att->mark(6, 3, $d, 'excused', 'doctor', 1);
check('Subject attendance marked 2× → 1 row', $count(6, 3) === 1, (string) $count(6, 3));
$st = $pdo->query("SELECT status FROM attendance WHERE student_id = 6 AND subject_id = 3 AND attendance_date = '$d'")->fetchColumn();
check('Subject attendance keeps the latest status (excused)', $st === 'excused', (string) $st);

$svc = new AttendanceService($pdo);
$saved = $svc->saveSheet(0, $d, [7 => ['status' => 'present', 'remarks' => ''], 8 => ['status' => 'bogus', 'remarks' => '']], 1, '2026/2027', 2);
check('saveSheet() rejects invalid statuses (1 of 2 saved)', $saved === 1, (string) $saved);
$roster = $svc->sheet(0, $d, '2026/2027', 2);
$byId = array_column($roster, null, 'id');
check('sheet() merges saved marks into class roster', ($byId[7]['status'] ?? '') === 'present' && !empty($byId[7]['has_record']));
check('sheet() defaults unmarked students to present', ($byId[8]['status'] ?? '') === 'present' && empty($byId[8]['has_record']));

// ------------------------------------------------------------------
echo "\n4. Fees: derived balance, payment & refund validation\n";
$fees = new FeeService($pdo);
$inv = $fees->invoiceModel()->find(2); // total 1250, paid 600
check('Invoice #2 total = 1250', (float) $inv['total'] === 1250.0, (string) $inv['total']);
check('Invoice #2 balance = 650', abs((float) $inv['balance'] - 650) < 0.01, (string) $inv['balance']);
check('Invoice #2 status = partial', FeeInvoice::statusOf($inv) === 'partial', FeeInvoice::statusOf($inv));

[$id, $err] = $fees->recordPayment(['invoice_id' => 2, 'amount' => 700, 'paid_at' => date('Y-m-d H:i:s')], 1);
check('Overpayment (700 > 650) rejected', $id === 0 && $err !== null, (string) $err);
[$id, $err] = $fees->recordPayment(['invoice_id' => 2, 'amount' => -5, 'paid_at' => date('Y-m-d H:i:s')], 1);
check('Negative amount rejected', $id === 0 && $err !== null);
[$id, $err] = $fees->recordPayment(['invoice_id' => 2, 'amount' => 650, 'paid_at' => date('Y-m-d H:i:s')], 1);
check('Exact remaining payment (650) accepted', $id > 0, (string) $err);
$inv = $fees->invoiceModel()->find(2);
check('Invoice #2 now paid, balance 0', abs((float) $inv['balance']) < 0.01 && FeeInvoice::statusOf($inv) === 'paid',
    $inv['balance'] . ' / ' . FeeInvoice::statusOf($inv));
[$id, $err] = $fees->recordPayment(['invoice_id' => 2, 'amount' => 2000, 'type' => 'refund', 'paid_at' => date('Y-m-d H:i:s')], 1);
check('Refund larger than net paid (2000 > 1250) rejected', $id === 0 && $err !== null, (string) $err);
[$id, $err] = $fees->recordPayment(['invoice_id' => 2, 'amount' => 100, 'type' => 'refund', 'paid_at' => date('Y-m-d H:i:s')], 1);
check('Valid refund (100) accepted', $id > 0, (string) $err);
$inv = $fees->invoiceModel()->find(2);
check('Refund re-opens balance to 100', abs((float) $inv['balance'] - 100) < 0.01, (string) $inv['balance']);

echo "\n5. Fees: invoice generation with discounts\n";
$pdo->exec("INSERT INTO fee_discounts (student_id, academic_year, term, kind, percent, reason) VALUES (3, '2026/2027', NULL, 'scholarship', 10, 'test')");
$pdo->exec("INSERT INTO fee_discounts (student_id, academic_year, term, kind, amount, reason) VALUES (4, '2026/2027', NULL, 'other', 5000, 'too big')");
$res = $fees->generateInvoices(1, '2026/2027', 'Term 1', date('Y-m-d', strtotime('+30 days')), null, 1);
// Class 1 has students 1–5; 1 and 2 already invoiced.
check('generateInvoices: 3 created, 2 skipped', $res === ['created' => 3, 'skipped' => 2], json_encode($res));
$byStudent = [];
foreach ($pdo->query("SELECT id, student_id FROM fee_invoices WHERE term = 'Term 1'")->fetchAll() as $r) {
    $byStudent[(int) $r['student_id']] = $fees->invoiceModel()->find((int) $r['id']);
}
check('Student 3: 1250 − 10% = 1125', abs((float) $byStudent[3]['total'] - 1125) < 0.01, (string) $byStudent[3]['total']);
check('Student 4: discount above subtotal ignored (1250)', abs((float) $byStudent[4]['total'] - 1250) < 0.01, (string) $byStudent[4]['total']);
check('Student 5: no discount (1250)', abs((float) $byStudent[5]['total'] - 1250) < 0.01, (string) $byStudent[5]['total']);
$res2 = $fees->generateInvoices(1, '2026/2027', 'Term 1', date('Y-m-d'), null, 1);
check('Re-running generateInvoices creates no duplicates', $res2['created'] === 0, json_encode($res2));

// ------------------------------------------------------------------
echo "\n6. Login security (AuthService)\n";
$auth = auth();
check('Seeded teacher jdoe / demo123 verifies', $auth->verifyCurrentPassword(2, 'demo123'));
check('admin / admin123 verifies', $auth->verifyCurrentPassword(1, 'admin123'));
for ($i = 1; $i <= 5; $i++) {
    $auth->login('admin', 'wrong-password');
}
$u = $pdo->query('SELECT login_failures, locked_until FROM users WHERE id = 1')->fetch();
check('5 wrong passwords → account locked', (int) $u['login_failures'] === 5 && !empty($u['locked_until']), json_encode($u));
$_SESSION = [];
check('Correct password refused while locked', $auth->login('admin', 'admin123') === null);
$pdo->exec("UPDATE users SET locked_until = '2000-01-01 00:00:00' WHERE id = 1");
check('Login succeeds after lock expires', $auth->login('admin', 'admin123') !== null);
$u = $pdo->query('SELECT login_failures FROM users WHERE id = 1')->fetch();
check('Successful login resets failure counter', (int) $u['login_failures'] === 0);

// ------------------------------------------------------------------
echo "\n7. Student deletion guard (StudentController::destroy)\n";
$sCtrl = new App\Controllers\StudentController($pdo);
$pdo->exec("INSERT INTO school_payments (student_id, type, purpose, amount, method, paid_at) VALUES (8, 'payment', 'Bus fee', 25.00, 'cash', '" . date('Y-m-d H:i:s') . "')");
$pdo->exec("INSERT INTO transfers (student_id, transfer_type, transfer_date, status) VALUES (8, 'internal', '" . date('Y-m-d') . "', 'pending')");
$blockedMsg = '';
try {
    $sCtrl->destroy(8);
} catch (\RuntimeException $e) {
    $blockedMsg = $e->getMessage();
}
check('Deleting student with school_payments & transfers is blocked',
    str_contains($blockedMsg, 'school_payments') && str_contains($blockedMsg, 'transfers'), $blockedMsg);

// ------------------------------------------------------------------
echo "\n8. Database Backup (BackupService)\n";
$backupSvc = new App\Services\BackupService($pdo);
$backupFile = $backupSvc->create();
$backupPath = $backupSvc->pathOf($backupFile);
check('Backup file created and non-empty', is_file($backupPath) && filesize($backupPath) > 500, $backupFile);
$sqlDump = (string) file_get_contents($backupPath);
check('Backup SQL contains CREATE TABLE and INSERT INTO statements',
    str_contains($sqlDump, 'CREATE TABLE') && str_contains($sqlDump, 'INSERT INTO `students`'), substr($sqlDump, 0, 120));
$restorePdo = new PDO('sqlite::memory:');
$restorePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$restoreOk = true;
$restoreErr = '';
try {
    $restorePdo->exec($sqlDump);
} catch (\Throwable $e) {
    $restoreOk = false;
    $restoreErr = $e->getMessage();
}
check('Generated SQLite backup dump restores cleanly into fresh DB', $restoreOk, $restoreErr);
check('Backup delete cleans up file', $backupSvc->delete($backupFile) && !is_file($backupPath));

// ------------------------------------------------------------------
echo "\n9. Teacher bulk score input & multi-quiz (Quiz 1..6 + Assignment + Exam) calculation\n";
$gradeCtrl = new App\Controllers\GradeController($pdo);
$res1 = $gradeCtrl->saveSheet(1, '2026/2027 - Term 1', 'Quiz 1', 'quiz', 100.0, [
    1 => ['score' => '92', 'remarks' => 'Great work'],
    2 => ['score' => '84.5', 'remarks' => 'Good'],
    3 => ['score' => '', 'remarks' => 'Absent'],
], 1);
check('saveSheet() creates 2 grades and skips blank row', $res1['created'] === 2 && $res1['updated'] === 0, json_encode($res1));
$res2 = $gradeCtrl->saveSheet(1, '2026/2027 - Term 1', 'Quiz 1', 'quiz', 100.0, [
    1 => ['score' => '92', 'remarks' => 'Great work'], // unchanged
    2 => ['score' => '88', 'remarks' => 'Improved'],   // updated
], 1);
check('saveSheet() updates changed score without duplicating unchanged row', $res2['created'] === 0 && $res2['updated'] === 1, json_encode($res2));

// Record Quiz 2, Quiz 3, Quiz 4, Quiz 5, Quiz 6, Assignment 1, Final Exam for Student 1 in Subject 1
foreach ([
    ['Quiz 2', 20.0, 18.0],
    ['Quiz 3', 20.0, 19.0],
    ['Quiz 4', 20.0, 17.0],
    ['Quiz 5', 20.0, 20.0],
    ['Quiz 6', 20.0, 16.0],
    ['Assignment 1', 50.0, 45.0],
    ['Final Exam', 100.0, 90.0],
] as [$aLabel, $aMax, $aScore]) {
    $gradeCtrl->saveSheet(1, '2026/2027 - Term 1', $aLabel, 'exam', $aMax, [
        1 => ['score' => (string) $aScore, 'remarks' => ''],
    ], 1);
}
// Calling store() again for an existing assessment (Quiz 6) should update, not duplicate
$gradeCtrl->store([
    'student_id' => 1,
    'subject_id' => 1,
    'term'       => '2026/2027 - Term 1',
    'assessment' => 'Quiz 6',
    'score'      => 18.0,
    'max_score'  => 20.0,
], 1);

$sub1Grades = $gradeCtrl->forSubject(1, '2026/2027 - Term 1');
$st1Sub1Grades = array_values(array_filter($sub1Grades, static fn($g) => (int) $g['student_id'] === 1));
$summary1 = GradeService::summarizeStudentGrades($st1Sub1Grades);
// Student 1 in Subject 1 has:
// Quizzes: Quiz 1 (92/100) + Quiz 2 (18/20) + Quiz 3 (19/20) + Quiz 4 (17/20) + Quiz 5 (20/20) + Quiz 6 (18/20) = 184 / 200 (92%)
// Assignment: Assignment 1 (45/50) = 45 / 50 (90%)
// Exams: seeded 'exam' (88/100) + 'Final Exam' (90/100) = 178 / 200 (89%)
// Overall: (184 + 45 + 178) / (200 + 50 + 200) = 407 / 450 = 90.44% (A)
check('All 6 quizzes (Quiz 1..6) counted and summed (184/200 = 92%)',
    $summary1['categories']['quiz']['count'] === 6
    && abs($summary1['categories']['quiz']['score_sum'] - 184.0) < 0.01
    && abs($summary1['categories']['quiz']['max_sum'] - 200.0) < 0.01
    && abs($summary1['categories']['quiz']['percentage'] - 92.0) < 0.01,
    json_encode($summary1['categories']['quiz']));
check('Assignment 1 classified as assignment and summed (45/50 = 90%)',
    $summary1['categories']['assignment']['count'] === 1
    && abs($summary1['categories']['assignment']['percentage'] - 90.0) < 0.01,
    json_encode($summary1['categories']['assignment']));
check('Exams classified and summed (178/200 = 89%)',
    $summary1['categories']['exam']['count'] === 2
    && abs($summary1['categories']['exam']['percentage'] - 89.0) < 0.01,
    json_encode($summary1['categories']['exam']));
check('Overall subject score combines all quizzes, assignments & exams (407/450 = 90.44%, A)',
    abs($summary1['score_sum'] - 407.0) < 0.01
    && abs($summary1['max_sum'] - 450.0) < 0.01
    && abs($summary1['percentage'] - 90.44) < 0.01
    && $summary1['letter'] === 'A',
    json_encode($summary1));

$reportCard1 = (new App\Services\ReportService($pdo))->reportCard(1);
$term1Card = $reportCard1['terms']['2026/2027 - Term 1'] ?? [];
// Subject 1 (4 credits): 90.44%, Subject 2 (5 credits): 85.00% -> weighted avg = (90.44*4 + 85*5)/9 = 786.76/9 = 87.42%
check('ReportCard calculates subject credits and weighted term average (87.42%)',
    isset($term1Card['_average']) && abs((float) $term1Card['_average'] - 87.42) < 0.01,
    json_encode($term1Card['_average'] ?? null));

// ------------------------------------------------------------------
echo "\n10. Transfer approval workflow (TransferController & Transfer)\n";
$txCtrl = new App\Controllers\TransferController($pdo);
$txId = $txCtrl->store([
    'student_id'    => 1,
    'transfer_type' => 'internal',
    'from_class_id' => 1,
    'to_class_id'   => 2,
    'transfer_date' => date('Y-m-d'),
    'status'        => 'pending',
    'recorded_by'   => 1,
]);
$txRow = $txCtrl->show($txId);
check('New transfer starts as pending', ($txRow['status'] ?? '') === 'pending');
$txCtrl->setStatus($txId, 'approved', 1);
$txRow = $txCtrl->show($txId);
check('Transfer transitions pending -> approved and stamps approved_by/approved_at',
    ($txRow['status'] ?? '') === 'approved' && (int) ($txRow['approved_by'] ?? 0) === 1 && !empty($txRow['approved_at']),
    json_encode($txRow));
$txCtrl->setStatus($txId, 'completed', 1);
$txRow = $txCtrl->show($txId);
$st1Class = (int) $pdo->query('SELECT class_id FROM students WHERE id = 1')->fetchColumn();
check('Transfer transitions approved -> completed and updates student class_id',
    ($txRow['status'] ?? '') === 'completed' && $st1Class === 2);

// ------------------------------------------------------------------
echo "\n==============================\n";
echo "Passed: $pass   Failed: $fail\n";
$pdo = null;
@unlink($tmpDb);
exit($fail > 0 ? 1 : 0);
