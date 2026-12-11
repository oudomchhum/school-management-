<?php
/**
 * staff_attendance.php — daily check-in/out for teachers & workers.
 *   admin / registrar → mark and review staff attendance
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('staff_attendance');

$staff = new App\Models\StaffAttendance(db());
$userId = auth()->userId();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_staff') {
    try {
        $kind = ($_POST['kind'] ?? 'teacher') === 'worker' ? 'worker' : 'teacher';
        $date = $_POST['att_date'] ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new \InvalidArgumentException('Invalid date.');
        }
        $status = $_POST['status'] ?? 'present';
        $checkIn  = trim($_POST['check_in'] ?? '');
        $checkOut = trim($_POST['check_out'] ?? '');
        foreach ([$checkIn, $checkOut] as $t) {
            if ($t !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $t)) {
                throw new \InvalidArgumentException('Check-in/out must be a time (HH:MM).');
            }
        }
        $staff->mark($kind, (int) $_POST['person_id'], $date, $status,
            $checkIn, $checkOut, trim($_POST['remarks'] ?? ''), $userId);
        App\Services\AuditService::log('attendance_save', 'staff_attendance', null,
            ucfirst($kind) . " #{$_POST['person_id']} marked {$status} for {$date}");
        flash('Staff attendance saved.');
    } catch (\InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('staff_attendance.php');
}

$teachersToday = $staff->today('teacher');
$workersToday  = $staff->today('worker');
$counts        = $staff->todayCounts();
$recent        = $staff->recent(20);

// Wording (owner, 2026-11-18): in the Workers section, status "present"
// shows as វត្តមាន (presence at work), not មករៀន — that is the student
// wording ("came to study"). Printing the Khmer word directly in Khmer
// mode also keeps the frontend translator from swapping it back, since
// it only replaces exact English dictionary keys.
$statusLabel = static fn(string $s, string $kind): string =>
    ($kind === 'worker' && $s === 'present' && is_khmer()) ? 'វត្តមាន' : ucfirst($s);

require __DIR__ . '/partials/layout.php';
layout_start('Staff Attendance', 'staff_attendance');
?>

<div class="stat-grid">
    <div class="stat"><span class="icon"><?= sms_icon('presentation', 28) ?></span><div><div class="num"><?= $counts['teachers'] ?></div><div class="lbl">Teachers in today</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('wrench', 28) ?></span><div><div class="num"><?= $counts['workers'] ?></div><div class="lbl">Workers in today</div></div></div>
</div>

<div class="card">
    <h2>Teachers — today</h2>
    <?php if (!$teachersToday): ?><p class="empty">No active teachers on file.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>#</th><th>Name</th><th>Status</th><th>In</th><th>Out</th><th>Mark</th></tr>
        <?php foreach ($teachersToday as $i => $p): ?>
        <tr>
            <td class="right"><?= $i + 1 ?></td>
            <td><?= e($p['full_name']) ?> <span class="muted">(<?= e($p['number']) ?>)</span></td>
            <td><?= $p['status'] ? '<span class="badge badge-' . e($p['status']) . '">' . e(ucfirst($p['status'])) . '</span>' : '<span class="muted">—</span>' ?></td>
            <td><?= e(substr((string) ($p['check_in'] ?? ''), 0, 5)) ?></td>
            <td><?= e(substr((string) ($p['check_out'] ?? ''), 0, 5)) ?></td>
            <td>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_staff">
                    <input type="hidden" name="kind" value="teacher">
                    <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                    <select name="status" style="width:auto">
                        <?php foreach (App\Models\StaffAttendance::STATUSES as $s): ?>
                            <option value="<?= $s ?>"<?= ($p['status'] ?? '') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="time" name="check_in" style="width:110px" value="<?= e(substr((string) ($p['check_in'] ?? ''), 0, 5)) ?>">
                    <input type="time" name="check_out" style="width:110px" value="<?= e(substr((string) ($p['check_out'] ?? ''), 0, 5)) ?>">
                    <button class="btn btn-sm" type="submit">Save</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Workers — today</h2>
    <?php if (!$workersToday): ?><p class="empty">No active workers on file.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>#</th><th>Name</th><th>Status</th><th>In</th><th>Out</th><th>Mark</th></tr>
        <?php foreach ($workersToday as $i => $p): ?>
        <tr>
            <td class="right"><?= $i + 1 ?></td>
            <td><?= e($p['full_name']) ?> <span class="muted">(<?= e($p['number']) ?>)</span></td>
            <td><?= $p['status'] ? '<span class="badge badge-' . e($p['status']) . '">' . e($statusLabel($p['status'], 'worker')) . '</span>' : '<span class="muted">—</span>' ?></td>
            <td><?= e(substr((string) ($p['check_in'] ?? ''), 0, 5)) ?></td>
            <td><?= e(substr((string) ($p['check_out'] ?? ''), 0, 5)) ?></td>
            <td>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_staff">
                    <input type="hidden" name="kind" value="worker">
                    <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                    <select name="status" style="width:auto">
                        <?php foreach (App\Models\StaffAttendance::STATUSES as $s): ?>
                            <option value="<?= $s ?>"<?= ($p['status'] ?? '') === $s ? ' selected' : '' ?>><?= e($statusLabel($s, 'worker')) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="time" name="check_in" style="width:110px" value="<?= e(substr((string) ($p['check_in'] ?? ''), 0, 5)) ?>">
                    <input type="time" name="check_out" style="width:110px" value="<?= e(substr((string) ($p['check_out'] ?? ''), 0, 5)) ?>">
                    <button class="btn btn-sm" type="submit">Save</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Recent staff entries</h2>
    <?php if (!$recent): ?><p class="empty">Nothing recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Date</th><th>Kind</th><th>Name</th><th>Status</th><th>In</th><th>Out</th></tr>
        <?php foreach ($recent as $r): ?>
        <tr>
            <td><?= e($r['att_date']) ?></td>
            <td><?= e(ucfirst($r['kind'])) ?></td>
            <td><?= e($r['full_name']) ?> <span class="muted">(<?= e($r['number']) ?>)</span></td>
            <td><span class="badge badge-<?= e($r['status']) ?>"><?= e($statusLabel($r['status'], $r['kind'])) ?></span></td>
            <td><?= e(substr((string) ($r['check_in'] ?? ''), 0, 5)) ?></td>
            <td><?= e(substr((string) ($r['check_out'] ?? ''), 0, 5)) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
