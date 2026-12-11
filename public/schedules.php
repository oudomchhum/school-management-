<?php
/**
 * schedules.php — weekly timetable.
 *   admin/registrar → full CRUD for any teacher
 *   teacher         → read-only timetable of their own slots
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('schedules');
$controller = new App\Controllers\ScheduleController(db());

$teacherId = auth()->teacherId();
$readOnly  = $teacherId !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$readOnly) {
    $action = $_POST['action'] ?? '';
    $data = [
        'teacher_id'  => $_POST['teacher_id'] ?? '',
        'subject_id'  => $_POST['subject_id'] ?? '',
        'class_id'    => $_POST['class_id'] ?? '',
        'day_of_week' => $_POST['day_of_week'] ?? '',
        'start_time'  => trim($_POST['start_time'] ?? ''),
        'end_time'    => trim($_POST['end_time'] ?? ''),
        'room'        => trim($_POST['room'] ?? ''),
        'status'      => $_POST['status'] ?? 'active',
    ];
    try {
        if ($action === 'store') {
            $controller->store($data);
            flash('Timetable slot added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            flash('Timetable slot updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Timetable slot deleted.', 'warning');
        } else {
            flash('Nothing to do — check the required fields.', 'error');
        }
    } catch (\InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'That teacher already has a slot starting at this time on this day.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('schedules.php');
}

$slots = $readOnly ? $controller->forTeacher($teacherId) : $controller->index();

// Group the flat list into weekday blocks for the grid.
$week = array_fill_keys(array_keys(App\Models\Schedule::DAYS), []);
foreach ($slots as $slot) {
    $week[(int) $slot['day_of_week']][] = $slot;
}

$teachers = (new App\Controllers\TeacherController(db()))->index();
$subjects = (new App\Controllers\SubjectController(db()))->index();
$classes  = (new App\Controllers\ClassController(db()))->index();
$rooms    = (new App\Models\Room(db()))->options();
$editId   = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit     = ($editId && !$readOnly) ? $controller->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start($readOnly ? 'My Timetable' : 'Timetable', 'schedules');
?>

<?php if (!$readOnly): ?>
<div class="card">
    <h2><?= $edit ? 'Edit slot #' . (int) $edit['id'] : 'Add a timetable slot' ?></h2>
    <form method="post" action="schedules.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Teacher *</label>
                <select name="teacher_id" required>
                    <option value="">— choose —</option>
                    <?= select_options($teachers, 'id', 'full_name', $edit['teacher_id'] ?? '') ?>
                </select></div>
            <div class="field"><label>Subject</label>
                <select name="subject_id">
                    <option value="">— none —</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= (int) $sub['id'] ?>"<?= (int) $sub['id'] === (int) ($edit['subject_id'] ?? 0) ? ' selected' : '' ?>>
                            <?= e(($sub['code'] ?? '') . ' — ' . $sub['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Class</label>
                <select name="class_id">
                    <option value="">— none —</option>
                    <?= select_options($classes, 'id', 'name', $edit['class_id'] ?? '') ?>
                </select></div>
            <div class="field"><label>Day *</label>
                <select name="day_of_week" required>
                    <?php foreach (\App\Models\Schedule::DAYS as $num => $name): ?>
                        <option value="<?= $num ?>"<?= $num === (int) ($edit['day_of_week'] ?? 1) ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Starts *</label>
                <input type="time" name="start_time" required value="<?= e(substr((string) ($edit['start_time'] ?? ''), 0, 5)) ?>"></div>
            <div class="field"><label>Ends *</label>
                <input type="time" name="end_time" required value="<?= e(substr((string) ($edit['end_time'] ?? ''), 0, 5)) ?>"></div>
            <div class="field"><label>Room</label>
                <input type="text" name="room" list="roomOptions" value="<?= e($edit['room'] ?? '') ?>" placeholder="e.g. Block B, Room 3">
                <datalist id="roomOptions">
                    <?php foreach ($rooms as $roomName): ?>
                        <option value="<?= e($roomName) ?>">
                    <?php endforeach; ?>
                </datalist></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['active', 'inactive'] as $s): ?>
                        <option value="<?= $s ?>"<?= ($edit['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add slot' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="schedules.php">Cancel</a><?php endif; ?>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2><?= $readOnly ? 'My teaching timetable' : 'Weekly timetable' ?> (<?= count($slots) ?> slots)</h2>

    <?php if (!$slots): ?>
        <p class="empty">No timetable slots <?= $readOnly ? 'assigned to you' : 'yet' ?>.</p>
    <?php else: ?>
        <?php foreach (\App\Models\Schedule::DAYS as $num => $dayName): ?>
            <?php if (!$week[$num]) { continue; } ?>
            <h3 style="margin:18px 0 8px"><?= e($dayName) ?></h3>
            <div class="table-wrap"><table>
                <tr><th>Time</th><th>Teacher</th><th>Subject</th><th>Class</th><th>Room</th><th>Status</th><th></th></tr>
                <?php foreach ($week[$num] as $slot): ?>
                <tr>
                    <td><span class="muted"><?= e(substr($slot['start_time'], 0, 5)) ?> – <?= e(substr($slot['end_time'], 0, 5)) ?></span></td>
                    <td><?= e($slot['teacher_name']) ?></td>
                    <td><?= $slot['subject_code'] ? e($slot['subject_code'] . ' — ' . $slot['subject_name']) : '<span class="muted">—</span>' ?></td>
                    <td><?= e($slot['class_name'] ?? '—') ?></td>
                    <td><?= e($slot['room'] ?? '—') ?></td>
                    <td><span class="badge badge-<?= e($slot['status']) ?>"><?= e(ucfirst($slot['status'])) ?></span></td>
                    <td class="right">
                        <?php if (!$readOnly): ?>
                        <a class="btn btn-sm btn-outline" href="schedules.php?edit=<?= (int) $slot['id'] ?>">Edit</a>
                        <form class="inline" method="post" onsubmit="return confirm('Delete this timetable slot?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $slot['id'] ?>">
                            <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table></div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
