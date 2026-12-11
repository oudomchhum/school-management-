<?php
/**
 * backup.php — create / download / delete database backups (admin only).
 * Backups are produced by BackupService (pure-PHP dump) into
 * storage/backups, with automatic retention of the newest 10 files.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('backup');

$controller = new App\Controllers\BackupController(db());

try {
    if (isset($_GET['download'])) {
        $controller->download($_GET['download']); // exits with file stream
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $name = $controller->create();
            flash('Backup created: ' . $name);
        } elseif ($action === 'delete' && !empty($_POST['file'])) {
            $controller->destroy($_POST['file']);
            flash('Backup deleted.', 'warning');
        }
        redirect('backup.php');
    }
    $backups = $controller->index();
    $error = null;
} catch (\Throwable $e) {
    $backups = [];
    $error = $e->getMessage();
}

require __DIR__ . '/partials/layout.php';
layout_start('Backups', 'backup');
?>

<?php if ($error): ?>
    <div class="flash flash-error" style="margin:0 0 20px">Backup problem: <?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <h2>Create a backup now</h2>
    <p class="muted"><span>Dumps every table (schema + data) into a plain</span> <code>.sql</code> <span>file stored on the server. Only the newest 10 files are kept.</span></p>
    <form method="post" class="mt">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <button class="btn" type="submit"><?= sms_icon('database') ?> Backup database</button>
    </form>
    <p class="muted mt"><span>For unattended scheduled backups, run from the project root:</span>
        <code>php scripts/backup.php</code> <span>(see README for Task Scheduler / cron).</span></p>
</div>

<div class="card">
    <h2>Existing backups (<?= count($backups) ?>)</h2>
    <?php if (!$backups): ?>
        <p class="empty">No backups yet — create the first one above.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>File</th><th>Created</th><th>Size</th><th></th></tr>
        <?php foreach ($backups as $b): ?>
        <tr>
            <td><?= e($b['name']) ?></td>
            <td><?= e(date('Y-m-d H:i', $b['created'])) ?></td>
            <td><?= e(number_format($b['size'] / 1024, 1)) ?> KB</td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="backup.php?download=<?= urlencode($b['name']) ?>">Download</a>
                <form class="inline" method="post" onsubmit="return confirm('Delete this backup file?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="file" value="<?= e($b['name']) ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
