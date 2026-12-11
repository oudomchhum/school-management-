<?php
/**
 * transfers.php — Transfer module (student movement).
 * internal → class change · incoming → joining from another school ·
 * outgoing → leaving for another school. Completing a transfer updates
 * the student's class. (admin / registrar)
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('transfers');

$ctrl     = new App\Controllers\TransferController(db());
$students = (new App\Controllers\StudentController(db()))->index();
$classes  = (new App\Controllers\ClassController(db()))->index();
$types    = ['internal' => 'Internal (change of class)', 'incoming' => 'Transfer in (from another school)', 'outgoing' => 'Transfer out (leaving school)'];
$statuses = ['pending', 'approved', 'completed', 'cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $data = [
        'student_id'     => (int) ($_POST['student_id'] ?? 0),
        'transfer_type'  => $_POST['transfer_type'] ?? 'internal',
        'from_class_id'  => $_POST['from_class_id'] ?? '',
        'to_class_id'    => $_POST['to_class_id'] ?? '',
        'from_school'    => trim($_POST['from_school'] ?? '') ?: null,
        'to_school'      => trim($_POST['to_school'] ?? '') ?: null,
        'reason'         => trim($_POST['reason'] ?? '') ?: null,
        'transfer_date'  => trim($_POST['transfer_date'] ?? '') ?: date('Y-m-d'),
        'certificate_no' => trim($_POST['certificate_no'] ?? '') ?: null,
        'status'         => in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'pending',
    ];
    try {
        if (($action === 'store_transfer' || $action === 'update_transfer') && $data['student_id'] > 0) {
            $data['recorded_by'] = (int) auth()->user()['id'];
            if ($action === 'store_transfer') {
                $ctrl->store($data);
                flash('Transfer recorded.');
            } else {
                $ctrl->update((int) $_POST['id'], $data);
                flash('Transfer updated.');
            }
        } elseif ($action === 'set_status' && !empty($_POST['id'])) {
            $status = in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'pending';
            $ctrl->setStatus((int) $_POST['id'], $status, auth()->userId());
            flash('Transfer status set to ' . $status . '.');
        } elseif ($action === 'delete_transfer' && !empty($_POST['id'])) {
            $ctrl->destroy((int) $_POST['id']);
            flash('Transfer record deleted.', 'warning');
        } else {
            flash('Pick a student to record the transfer for.', 'error');
        }
    } catch (\InvalidArgumentException | \RuntimeException $e) {
        flash($e->getMessage(), 'error');
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('transfers.php');
}

$transfers = $ctrl->index();

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $ctrl->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start('Transfers', 'transfers');
?>

<div class="card">
    <h2><?= $edit ? 'Edit transfer #' . (int) $edit['id'] : 'Record a transfer' ?></h2>
    <form method="post" action="transfers.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update_transfer' : 'store_transfer' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Student *</label>
                <select name="student_id" required>
                    <option value="">— choose —</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= $edit && (int) $edit['student_id'] === (int) $s['id'] ? ' selected' : '' ?>>
                            <?= e($s['reg_number'] . ' — ' . $s['full_name'] . ($s['class_name'] ? ' (' . $s['class_name'] . ')' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Type *</label>
                <select name="transfer_type">
                    <?php foreach ($types as $key => $label): ?>
                        <option value="<?= $key ?>"<?= $edit && $edit['transfer_type'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>From class</label>
                <select name="from_class_id">
                    <option value="">— none —</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= $edit && (int) $edit['from_class_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>To class</label>
                <select name="to_class_id">
                    <option value="">— none —</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= $edit && (int) $edit['to_class_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>From school (incoming)</label>
                <input type="text" name="from_school" value="<?= e($edit['from_school'] ?? '') ?>"></div>
            <div class="field"><label>To school (outgoing)</label>
                <input type="text" name="to_school" value="<?= e($edit['to_school'] ?? '') ?>"></div>
            <div class="field"><label>Transfer date *</label>
                <input type="date" name="transfer_date" required value="<?= e($edit['transfer_date'] ?? date('Y-m-d')) ?>"></div>
            <div class="field"><label>Certificate no.</label>
                <input type="text" name="certificate_no" value="<?= e($edit['certificate_no'] ?? '') ?>"></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= $st ?>"<?= $edit && $edit['status'] === $st ? ' selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field" style="grid-column: 1 / -1"><label>Reason</label>
                <input type="text" name="reason" value="<?= e($edit['reason'] ?? '') ?>"></div>
        </div>
        <p class="muted"><?= sms_icon('lightbulb', 15, 'icon-warning') ?> Completing an <strong>internal</strong> or <strong>incoming</strong> transfer moves the student to the “To class”.</p>
        <div class="mt">
            <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Record transfer' ?></button>
            <?php if ($edit): ?><a class="btn btn-outline" href="transfers.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <h2>Transfer history (<?= count($transfers) ?>)</h2>
    <?php if (!$transfers): ?><p class="empty">No transfers recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student</th><th>Type</th><th>From → To</th><th>Date</th><th>Certificate</th><th>Status</th><th></th></tr>
        <?php foreach ($transfers as $t): ?>
        <tr>
            <td><?= e($t['student_name'] ?? '—') ?><br><span class="muted"><?= e($t['reg_number'] ?? '') ?></span></td>
            <td><?= e(ucfirst($t['transfer_type'])) ?></td>
            <td>
                <?php if ($t['transfer_type'] === 'incoming'): ?>
                    <?= e($t['from_school'] ?? 'Another school') ?> → <strong><?= e($t['to_class_name'] ?? '—') ?></strong>
                <?php elseif ($t['transfer_type'] === 'outgoing'): ?>
                    <?= e($t['from_class_name'] ?? '—') ?> → <?= e($t['to_school'] ?? 'Another school') ?>
                <?php else: ?>
                    <?= e($t['from_class_name'] ?? '—') ?> → <strong><?= e($t['to_class_name'] ?? '—') ?></strong>
                <?php endif; ?>
            </td>
            <td><?= e($t['transfer_date']) ?></td>
            <td><?= e($t['certificate_no'] ?? '—') ?></td>
            <td>
                <?php
                $badgeClass = match ($t['status']) {
                    'completed' => 'success',
                    'approved'  => 'info',
                    'cancelled' => 'danger',
                    default     => 'warning',
                };
                ?>
                <span class="badge badge-<?= $badgeClass ?>"><?= ucfirst($t['status']) ?></span>
                <?php if (!empty($t['approved_by_name'])): ?>
                    <div class="muted" style="font-size:11.5px; margin-top:2px">by <?= e($t['approved_by_name']) ?></div>
                <?php endif; ?>
            </td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="transfers.php?edit=<?= (int) $t['id'] ?>">Edit</a>
                <?php if ($t['status'] === 'pending'): ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <input type="hidden" name="status" value="approved">
                    <button class="btn btn-sm btn-outline" type="submit">Approve</button>
                </form>
                <?php endif; ?>
                <?php if (in_array($t['status'], ['pending', 'approved'], true)): ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <input type="hidden" name="status" value="completed">
                    <button class="btn btn-sm" type="submit">Complete</button>
                </form>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <input type="hidden" name="status" value="cancelled">
                    <button class="btn btn-sm btn-outline" type="submit">Cancel</button>
                </form>
                <?php endif; ?>
                <form class="inline" method="post" onsubmit="return confirm('Delete this transfer record?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_transfer">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>


