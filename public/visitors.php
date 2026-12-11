<?php
/**
 * visitors.php — Front Desk visitor log (admin / registrar).
 * Record who visited the school, who they came to see, and when
 * they arrived / left.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('visitor_log');

use App\Models\VisitorLog;
use App\Services\AuditService;

$model  = new VisitorLog(db());
$userId = (int) auth()->user()['id'];

// Normalise a datetime-local value ("2026-11-17T08:30") to a DB datetime.
$dt = static function (?string $v): ?string {
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    $v = str_replace('T', ' ', $v);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v)) {
        $v .= ':00';
    }
    return $v;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'store_visitor' || $action === 'update_visitor') {
            $data = [
                'visitor_name'    => trim($_POST['visitor_name'] ?? ''),
                'phone'           => trim($_POST['phone'] ?? '') ?: null,
                'organization'    => trim($_POST['organization'] ?? '') ?: null,
                'person_to_visit' => trim($_POST['person_to_visit'] ?? '') ?: null,
                'purpose'         => trim($_POST['purpose'] ?? '') ?: null,
                'time_in'         => $dt($_POST['time_in'] ?? '') ?: date('Y-m-d H:i:s'),
                'time_out'        => $dt($_POST['time_out'] ?? ''),
            ];
            if ($data['visitor_name'] === '') {
                flash('Visitor needs a name.', 'error');
            } elseif ($action === 'store_visitor') {
                $data['recorded_by'] = $userId;
                $id = $model->create($data);
                AuditService::crud('create', 'visitor', $id, $data['visitor_name']);
                flash('Visitor recorded — ' . $data['visitor_name'] . ' is checked in.');
            } else {
                $id = (int) $_POST['id'];
                $model->update($id, $data);
                AuditService::crud('update', 'visitor', $id, $data['visitor_name']);
                flash('Visitor entry updated.');
            }
        } elseif ($action === 'checkout' && !empty($_POST['id'])) {
            $id = (int) $_POST['id'];
            $row = $model->find($id);
            if ($row && $model->checkOut($id, date('Y-m-d H:i:s'))) {
                AuditService::log('checkout', 'visitor', $id, 'Visitor "' . $row['visitor_name'] . '" checked out');
                flash('Visitor checked out.');
            } else {
                flash('That visitor is already checked out.', 'error');
            }
        } elseif ($action === 'delete_visitor' && !empty($_POST['id'])) {
            $id = (int) $_POST['id'];
            $row = $model->find($id);
            $model->delete($id);
            if ($row) {
                AuditService::crud('delete', 'visitor', $id, $row['visitor_name']);
            }
            flash('Visitor entry removed.', 'warning');
        } else {
            flash('Nothing to do.', 'error');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('visitors.php');
}

$today = date('Y-m-d');
$date  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : $today;
$q     = trim($_GET['q'] ?? '');

$visitors = $model->all($q !== '' ? '' : $date, $q);
$editId   = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit     = $editId ? $model->find($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start('Visitor Log', 'visitor_log');
?>

<div class="stat-grid">
    <div class="stat"><div class="num"><?= $model->countOn($today) ?></div><div class="lbl">Visitors today</div></div>
    <div class="stat"><div class="num"><?= $model->countInside() ?></div><div class="lbl">Currently inside</div></div>
    <div class="stat"><div class="num"><?= $model->count() ?></div><div class="lbl">Total visits recorded</div></div>
</div>

<div class="grid-2">
    <div class="card">
        <h2><?= $edit ? 'Edit visitor #' . (int) $edit['id'] : 'Record a visitor' ?></h2>
        <form method="post" action="visitors.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $edit ? 'update_visitor' : 'store_visitor' ?>">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="field"><label>Visitor name *</label>
                    <input type="text" name="visitor_name" required value="<?= e($edit['visitor_name'] ?? '') ?>"></div>
                <div class="field"><label>Phone</label>
                    <input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
                <div class="field"><label>From (company / organisation)</label>
                    <input type="text" name="organization" value="<?= e($edit['organization'] ?? '') ?>"></div>
                <div class="field"><label>Person to visit</label>
                    <input type="text" name="person_to_visit" value="<?= e($edit['person_to_visit'] ?? '') ?>" placeholder="Teacher, front office, director…"></div>
                <div class="field" style="grid-column: 1 / -1"><label>Purpose of visit</label>
                    <input type="text" name="purpose" value="<?= e($edit['purpose'] ?? '') ?>" placeholder="Enrollment question, meeting, delivery…"></div>
                <div class="field"><label>Time in</label>
                    <input type="datetime-local" name="time_in" value="<?= e($edit ? str_replace(' ', 'T', substr((string) $edit['time_in'], 0, 16)) : date('Y-m-d\TH:i')) ?>"></div>
                <?php if ($edit): ?>
                <div class="field"><label>Time out (blank = still inside)</label>
                    <input type="datetime-local" name="time_out" value="<?= e($edit['time_out'] ? str_replace(' ', 'T', substr((string) $edit['time_out'], 0, 16)) : '') ?>"></div>
                <?php endif; ?>
            </div>
            <div class="mt">
                <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Check in visitor' ?></button>
                <?php if ($edit): ?><a class="btn btn-outline" href="visitors.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Find visits</h2>
        <form class="filters" method="get">
            <div class="field"><label>Date</label>
                <input type="date" name="date" value="<?= e($date) ?>"></div>
            <div class="field"><label>Search (name, phone, purpose)</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search all dates…"></div>
            <div class="field"><button class="btn" type="submit">Show</button></div>
        </form>
        <p class="muted">Pick a date to see that day's register, or type a search to look across all dates.</p>
    </div>
</div>

<div class="card">
    <h2><?= $q !== '' ? 'Search results' : 'Visitors on ' . e($date) ?> (<?= count($visitors) ?>)</h2>
    <?php if (!$visitors): ?><p class="empty">No visitors recorded.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Time in</th><th>Visitor</th><th>Phone</th><th>From</th><th>To see</th><th>Purpose</th><th>Time out</th><th>Recorded by</th><th></th></tr>
        <?php foreach ($visitors as $v): ?>
        <tr>
            <td><?= e($v['time_in']) ?></td>
            <td><?= e($v['visitor_name']) ?></td>
            <td><?= e($v['phone'] ?? '—') ?></td>
            <td><?= e($v['organization'] ?? '—') ?></td>
            <td><?= e($v['person_to_visit'] ?? '—') ?></td>
            <td><?= e($v['purpose'] ?? '—') ?></td>
            <td>
                <?php if ($v['time_out']): ?>
                    <?= e($v['time_out']) ?>
                <?php else: ?>
                    <span class="badge badge-warning">Inside</span>
                    <form class="inline" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="checkout">
                        <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                        <button class="btn btn-sm" type="submit">Check out</button>
                    </form>
                <?php endif; ?>
            </td>
            <td><?= e($v['recorded_by_name'] ?? '—') ?></td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="visitors.php?edit=<?= (int) $v['id'] ?>">Edit</a>
                <form class="inline" method="post" onsubmit="return confirm('Remove this visitor entry?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_visitor">
                    <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
