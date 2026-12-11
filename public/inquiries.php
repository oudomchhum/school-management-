<?php
/**
 * inquiries.php — Front Desk admission inquiries (admin / registrar).
 * Record every incoming question about enrollment and follow it
 * through: new → contacted → follow_up → enrolled / closed.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('inquiries');

use App\Models\Inquiry;
use App\Services\AuditService;

$model  = new Inquiry(db());
$userId = (int) auth()->user()['id'];

$label = static fn(string $s): string => ucwords(str_replace('_', ' ', $s));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'store_inquiry' || $action === 'update_inquiry') {
            $status = $_POST['status'] ?? 'new';
            $source = $_POST['source'] ?? 'walk_in';
            $data = [
                'contact_name'     => trim($_POST['contact_name'] ?? ''),
                'phone'            => trim($_POST['phone'] ?? '') ?: null,
                'email'            => trim($_POST['email'] ?? '') ?: null,
                'student_name'     => trim($_POST['student_name'] ?? '') ?: null,
                'interested_class' => trim($_POST['interested_class'] ?? '') ?: null,
                'source'           => in_array($source, Inquiry::SOURCES, true) ? $source : 'walk_in',
                'message'          => trim($_POST['message'] ?? '') ?: null,
                'status'           => in_array($status, Inquiry::STATUSES, true) ? $status : 'new',
                'follow_up_date'   => trim($_POST['follow_up_date'] ?? '') ?: null,
                'notes'            => trim($_POST['notes'] ?? '') ?: null,
            ];
            if ($data['contact_name'] === '') {
                flash('Inquiry needs a contact name.', 'error');
            } elseif ($action === 'store_inquiry') {
                $data['recorded_by'] = $userId;
                $id = $model->create($data);
                AuditService::crud('create', 'inquiry', $id, $data['contact_name']);
                flash('Inquiry recorded for ' . $data['contact_name'] . '.');
            } else {
                $id = (int) $_POST['id'];
                $model->update($id, $data);
                AuditService::crud('update', 'inquiry', $id, $data['contact_name']);
                flash('Inquiry updated.');
            }
        } elseif ($action === 'status' && !empty($_POST['id'])) {
            $id = (int) $_POST['id'];
            $row = $model->find($id);
            if ($row && $model->setStatus($id, (string) ($_POST['status'] ?? ''))) {
                AuditService::log('status', 'inquiry', $id, 'Inquiry "' . $row['contact_name'] . '" set to ' . $_POST['status']);
                flash('Inquiry status updated.');
            } else {
                flash('Could not update that inquiry.', 'error');
            }
        } elseif ($action === 'delete_inquiry' && !empty($_POST['id'])) {
            $id = (int) $_POST['id'];
            $row = $model->find($id);
            $model->delete($id);
            if ($row) {
                AuditService::crud('delete', 'inquiry', $id, $row['contact_name']);
            }
            flash('Inquiry removed.', 'warning');
        } else {
            flash('Nothing to do.', 'error');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('inquiries.php');
}

$statusFilter = in_array($_GET['status'] ?? '', Inquiry::STATUSES, true) ? $_GET['status'] : '';
$q            = trim($_GET['q'] ?? '');
$inquiries    = $model->all($statusFilter, $q);
$today        = date('Y-m-d');

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit   = $editId ? $model->find($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start('Inquiries', 'inquiries');
?>

<div class="stat-grid">
    <div class="stat"><div class="num"><?= $model->countByStatus('new') ?></div><div class="lbl">New inquiries</div></div>
    <div class="stat"><div class="num"><?= $model->countByStatus('follow_up') ?></div><div class="lbl">Waiting for follow-up</div></div>
    <div class="stat"><div class="num"><?= $model->countByStatus('enrolled') ?></div><div class="lbl">Became enrollments</div></div>
    <div class="stat"><div class="num"><?= $model->count() ?></div><div class="lbl">Total inquiries</div></div>
</div>

<div class="grid-2">
    <div class="card">
        <h2><?= $edit ? 'Edit inquiry #' . (int) $edit['id'] : 'Record an inquiry' ?></h2>
        <form method="post" action="inquiries.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $edit ? 'update_inquiry' : 'store_inquiry' ?>">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="field"><label>Contact name *</label>
                    <input type="text" name="contact_name" required value="<?= e($edit['contact_name'] ?? '') ?>" placeholder="Parent / guardian name"></div>
                <div class="field"><label>Phone</label>
                    <input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
                <div class="field"><label>Email</label>
                    <input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
                <div class="field"><label>Student name</label>
                    <input type="text" name="student_name" value="<?= e($edit['student_name'] ?? '') ?>"></div>
                <div class="field"><label>Interested class / level</label>
                    <input type="text" name="interested_class" value="<?= e($edit['interested_class'] ?? '') ?>" placeholder="e.g. Grade 1, Kindergarten…"></div>
                <div class="field"><label>How did they contact us?</label>
                    <select name="source">
                        <?php foreach (Inquiry::SOURCES as $s): ?>
                            <option value="<?= $s ?>"<?= ($edit['source'] ?? 'walk_in') === $s ? ' selected' : '' ?>><?= $label($s) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field" style="grid-column: 1 / -1"><label>What did they ask?</label>
                    <input type="text" name="message" value="<?= e($edit['message'] ?? '') ?>"></div>
                <div class="field"><label>Status</label>
                    <select name="status">
                        <?php foreach (Inquiry::STATUSES as $s): ?>
                            <option value="<?= $s ?>"<?= ($edit['status'] ?? 'new') === $s ? ' selected' : '' ?>><?= $label($s) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="field"><label>Follow-up date</label>
                    <input type="date" name="follow_up_date" value="<?= e($edit['follow_up_date'] ?? '') ?>"></div>
                <div class="field" style="grid-column: 1 / -1"><label>Notes</label>
                    <input type="text" name="notes" value="<?= e($edit['notes'] ?? '') ?>"></div>
            </div>
            <div class="mt">
                <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Record inquiry' ?></button>
                <?php if ($edit): ?><a class="btn btn-outline" href="inquiries.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Find inquiries</h2>
        <form class="filters" method="get">
            <div class="field"><label>Status</label>
                <select name="status">
                    <option value="">All</option>
                    <?php foreach (Inquiry::STATUSES as $s): ?>
                        <option value="<?= $s ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= $label($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Search (name, phone, student)</label>
                <input type="text" name="q" value="<?= e($q) ?>"></div>
            <div class="field"><button class="btn" type="submit">Show</button></div>
        </form>
        <p class="muted">When an inquiry becomes a real student, mark it <strong>Enrolled</strong> here and register the student under Students / Enrollments as usual.</p>
    </div>
</div>

<div class="card">
    <h2>Inquiries (<?= count($inquiries) ?>)</h2>
    <?php if (!$inquiries): ?><p class="empty">No inquiries recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>When</th><th>Contact</th><th>Phone</th><th>Student</th><th>Interested in</th><th>Source</th><th>Question</th><th>Follow-up</th><th>Status</th><th></th></tr>
        <?php foreach ($inquiries as $i): ?>
        <?php $due = $i['follow_up_date'] && $i['follow_up_date'] <= $today && in_array($i['status'], ['new', 'contacted', 'follow_up'], true); ?>
        <tr>
            <td><?= e($i['created_at']) ?></td>
            <td><?= e($i['contact_name']) ?></td>
            <td><?= e($i['phone'] ?? '—') ?></td>
            <td><?= e($i['student_name'] ?? '—') ?></td>
            <td><?= e($i['interested_class'] ?? '—') ?></td>
            <td><?= $label((string) $i['source']) ?></td>
            <td><?= e($i['message'] ?? '—') ?></td>
            <td><?= e($i['follow_up_date'] ?? '—') ?><?php if ($due): ?> <span class="badge badge-warning">due</span><?php endif; ?></td>
            <td>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
                    <select name="status" onchange="this.form.submit()">
                        <?php foreach (Inquiry::STATUSES as $s): ?>
                            <option value="<?= $s ?>"<?= $i['status'] === $s ? ' selected' : '' ?>><?= $label($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="inquiries.php?edit=<?= (int) $i['id'] ?>">Edit</a>
                <form class="inline" method="post" onsubmit="return confirm('Remove this inquiry?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_inquiry">
                    <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
