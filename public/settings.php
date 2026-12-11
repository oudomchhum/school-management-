<?php
/**
 * settings.php — system settings (admin only).
 * Edits the whitelisted keys in the system_settings table (migration
 * 024); anything not set here falls back to config/*.php defaults.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('settings');

$model = new App\Models\Setting(db());
$editable = App\Models\Setting::editable();
$userId = auth()->userId();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $saved = 0;
    foreach ($editable as $key => $label) {
        if (!array_key_exists($key, $_POST)) {
            continue;
        }
        $value = trim((string) $_POST[$key]);
        if ($model->set($key, $value, $userId)) {
            $saved++;
        }
    }
    App\Services\AuditService::log('update', 'setting', null, "Updated {$saved} system setting(s)");
    flash($saved > 0 ? "Saved {$saved} setting(s)." : 'Nothing to save.');
    redirect('settings.php');
}

$rows = [];
foreach ($model->all() as $row) {
    $rows[$row['setting_key']] = $row;
}

require __DIR__ . '/partials/layout.php';
layout_start('System Settings', 'settings');
?>

<div class="card">
    <h2>System settings</h2>
    <p class="muted">These keys are stored in the database and override the
        defaults in <code>config/school.php</code> / <code>config/app.php</code>.
        Leave a field empty to fall back to the file default.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <div class="form-grid">
            <?php foreach ($editable as $key => $description):
                $current = $rows[$key]['setting_value'] ?? ''; ?>
            <div class="field" style="grid-column: 1 / -1">
                <label><?= e(ucwords(str_replace('_', ' ', $key))) ?> <span class="muted">(<?= e($key) ?>)</span></label>
                <input type="text" name="<?= e($key) ?>" value="<?= e($current) ?>" placeholder="<?= e($description) ?>">
                <small class="muted"><?= e($description) ?></small>
            </div>
            <?php endforeach; ?>
        </div>
        <button class="btn" type="submit">Save settings</button>
    </form>
</div>

<div class="card">
    <h2>All stored settings (<?= count($rows) ?>)</h2>
    <?php if (!$rows): ?><p class="empty">No settings stored yet — the app is running on file defaults.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Key</th><th>Value</th><th>Description</th><th>Updated by</th><th>Updated at</th></tr>
        <?php foreach ($rows as $row): ?>
        <tr>
            <td><code><?= e($row['setting_key']) ?></code></td>
            <td><?= e($row['setting_value']) ?></td>
            <td class="muted"><?= e($row['description'] ?? '') ?></td>
            <td><?= e($row['updated_by_name'] ?? '—') ?></td>
            <td><?= e($row['updated_at']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
