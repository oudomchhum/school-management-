<?php
/**
 * qr_checkin.php — QR self check-in / check-out for teachers & workers.
 *
 * Flow: staff scan the printed QR code (public/qr_code.php generates it,
 * admin/registrar only). The QR link carries a shared token (?k=...) that
 * proves the person actually scanned the code at the school; the token is
 * stored in storage/qr_token.txt (outside the web root) and can be
 * regenerated from the QR Code page, which invalidates old printouts.
 *
 * First confirmed scan of the day records check-in, the next one records
 * check-out, writing into the existing teacher_attendance /
 * worker_attendance tables through App\Models\StaffAttendance, so the
 * Staff Attendance register and dashboard counts pick the marks up
 * automatically. Status is left untouched when the office already set
 * one (e.g. "late"); otherwise it becomes "present".
 */
require __DIR__ . '/../bootstrap.php';

// --- QR token gate -------------------------------------------------------
// Runs BEFORE the permission middleware on purpose: a teacher who scans
// the code while logged out is redirected to the login page by the
// middleware, and the scan must survive that trip. The valid token sets
// the session flags here; login.php then sends the user back to this
// page after a successful login (see $_SESSION['qr_after_login']).
$tokenFile = STORAGE_PATH . '/qr_token.txt';
$expectedToken = is_file($tokenFile) ? trim((string) file_get_contents($tokenFile)) : '';
$givenToken = $_GET['k'] ?? '';
if ($expectedToken !== '' && is_string($givenToken) && $givenToken !== ''
    && hash_equals($expectedToken, $givenToken)) {
    $_SESSION['qr_scan_ok'] = true;
    $_SESSION['qr_after_login'] = true;
}
$scanned = !empty($_SESSION['qr_scan_ok']);

(new App\Middleware\PermissionMiddleware(auth()))->handle('qr_checkin');

$user = auth()->user();
$role = (string) ($user['role'] ?? '');
$userId = (int) $user['id'];

// --- Who is checking in? -------------------------------------------------
$kind = null;   // 'teacher' | 'worker'
$person = null; // row from teachers / workers
if ($role === 'teacher') {
    $kind = 'teacher';
    $person = (new App\Models\Teacher(db()))->findByUserId($userId);
} elseif ($role === 'worker' || $role === 'registrar' || $role === 'accountant' || $role === 'finance') {
    // Non-teaching staff, front-office (registrar) and finance-office
    // (accountant, finance) accounts check in as workers: their
    // attendance is kept in worker_attendance, linked through a worker
    // record (Worker::findByUserId). An account with no linked worker
    // record gets the "not linked" message below. (Owner's rule,
    // 2026-11-17: every staff role checks in by QR scan; only admin,
    // investor, student and parent are exempt.)
    $kind = 'worker';
    $person = (new App\Models\Worker(db()))->findByUserId($userId);
}

// --- Today's state -------------------------------------------------------
$staff = new App\Models\StaffAttendance(db());
$todayRow = null;
$todayDate = null;
$nowTime = null;
if ($kind !== null && $person !== null) {
    $now = db()->query('SELECT NOW() AS now')->fetch();
    $todayDate = substr((string) $now['now'], 0, 10);
    $nowTime = substr((string) $now['now'], 11, 8);
    $table = $kind === 'worker' ? 'worker_attendance' : 'teacher_attendance';
    $personKey = $kind === 'worker' ? 'worker_id' : 'teacher_id';
    $stmt = db()->prepare(
        "SELECT status, check_in, check_out, remarks FROM {$table}
         WHERE {$personKey} = :pid AND att_date = :d LIMIT 1"
    );
    $stmt->execute(['pid' => (int) $person['id'], 'd' => $todayDate]);
    $todayRow = $stmt->fetch() ?: null;
}
$checkedIn = $todayRow !== null && !empty($todayRow['check_in']);
$checkedOut = $todayRow !== null && !empty($todayRow['check_out']);

// --- Actions -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $scanned && $kind !== null && $person !== null) {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'qr_check_in' && !$checkedIn) {
            $staff->mark($kind, (int) $person['id'], $todayDate,
                $todayRow['status'] ?? 'present',
                $nowTime, $todayRow['check_out'] ?? null,
                $todayRow['remarks'] ?? 'QR check-in', $userId);
            App\Services\AuditService::log('qr_check_in', 'staff_attendance', (int) $person['id'],
                ucfirst($kind) . ' ' . ($person['full_name'] ?? '') . " checked in at {$nowTime} via QR");
            flash('Check-in recorded at ' . substr($nowTime, 0, 5) . '. Have a good day!');
        } elseif ($action === 'qr_check_out' && $checkedIn && !$checkedOut) {
            $staff->mark($kind, (int) $person['id'], $todayDate,
                $todayRow['status'] ?? 'present',
                $todayRow['check_in'], $nowTime,
                $todayRow['remarks'] ?? 'QR check-in', $userId);
            App\Services\AuditService::log('qr_check_out', 'staff_attendance', (int) $person['id'],
                ucfirst($kind) . ' ' . ($person['full_name'] ?? '') . " checked out at {$nowTime} via QR");
            flash('Check-out recorded at ' . substr($nowTime, 0, 5) . '. See you tomorrow!');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('qr_checkin.php');
}

require __DIR__ . '/partials/layout.php';
layout_start('QR Check-In', 'qr_checkin');
?>

<div class="card" style="max-width:560px;margin:0 auto;text-align:center">
    <img src="<?= e(school('logo')) ?>" alt="<?= e(school('short')) ?> Logo" style="max-height:90px;max-width:70%">
    <h2><?= e(school()) ?></h2>
    <p class="muted">Staff QR Check-In / Check-Out</p>

    <?php if (!$scanned): ?>
        <p><?= sms_icon('alert-triangle', 28) ?></p>
        <p><strong>Please scan the QR code at the school to check in or out.</strong></p>
        <p class="muted">This page only records attendance when it is opened by scanning
            the official QR code. If you scanned it and still see this message, ask the
            office — the code may have been reprinted with a new link.</p>

    <?php elseif ($role === 'admin'): ?>
        <p>Hello, <?= e($user['full_name'] ?? $user['username']) ?>.</p>
        <p class="muted">QR check-in is for teachers and non-teaching staff.
            You can review the marks on the Staff Attendance page, and print or
            regenerate the QR code on the Staff QR Code page.</p>
        <p>
            <a class="btn" href="staff_attendance.php">Staff Attendance</a>
            <a class="btn btn-outline" href="qr_code.php">Staff QR Code</a>
        </p>

    <?php elseif ($kind === null): ?>
        <p><?= sms_icon('alert-triangle', 28) ?></p>
        <p><strong>QR check-in is only for teachers and staff.</strong></p>
        <p class="muted">Your account role is “<?= e(ucfirst($role)) ?>”, so there is no
            staff attendance record to mark.</p>

    <?php elseif ($person === null): ?>
        <p><?= sms_icon('alert-triangle', 28) ?></p>
        <p><strong>No <?= e($kind) ?> record is linked to your account.</strong></p>
        <p class="muted">Ask the office to link your login account to your
            <?= e($kind) ?> record, then scan again.</p>

    <?php else: ?>
        <p style="font-size:1.1em">Hello, <strong><?= e($person['full_name']) ?></strong>
            <span class="muted">(<?= e($kind === 'worker' ? ($person['employee_id'] ?? '') : ($person['staff_number'] ?? '')) ?>)</span></p>
        <p class="muted"><?= e($todayDate) ?></p>

        <?php if (!$checkedIn): ?>
            <p>You have not checked in yet today.</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="qr_check_in">
                <button class="btn" type="submit" style="font-size:1.15em;padding:14px 34px">
                    <?= sms_icon('check-circle', 22) ?> Check In Now
                </button>
            </form>
        <?php elseif (!$checkedOut): ?>
            <p>Checked in at <strong><?= e(substr((string) $todayRow['check_in'], 0, 5)) ?></strong>.</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="qr_check_out">
                <button class="btn" type="submit" style="font-size:1.15em;padding:14px 34px">
                    <?= sms_icon('check-circle', 22) ?> Check Out Now
                </button>
            </form>
        <?php else: ?>
            <p><?= sms_icon('check-circle', 28) ?></p>
            <p><strong>All done for today.</strong></p>
            <p class="muted">Check-in <?= e(substr((string) $todayRow['check_in'], 0, 5)) ?> ·
                Check-out <?= e(substr((string) $todayRow['check_out'], 0, 5)) ?></p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
