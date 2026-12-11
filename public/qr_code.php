<?php
/**
 * qr_code.php — printable staff check-in QR code (office page).
 *
 * Gated by the existing 'staff_attendance' module (admin / registrar).
 * The QR encodes the absolute URL of qr_checkin.php on whatever host
 * this page is opened through (LAN address, Tailscale Funnel, domain…),
 * plus the shared scan token from storage/qr_token.txt. Regenerating
 * the token invalidates every previously printed copy.
 *
 * The QR itself is rendered in the browser with the vendored
 * qrcode-generator library (assets/js/qrcode-generator.min.js,
 * MIT © Kazuhiko Arase) and the school logo is composited into its
 * centre on a <canvas>, so the Download button produces one PNG file
 * with the logo embedded — no server-side image library needed.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('staff_attendance');

$tokenFile = STORAGE_PATH . '/qr_token.txt';
$readToken = static function () use ($tokenFile): string {
    return is_file($tokenFile) ? trim((string) file_get_contents($tokenFile)) : '';
};
$writeToken = static function () use ($tokenFile): string {
    $token = bin2hex(random_bytes(16));
    file_put_contents($tokenFile, $token . PHP_EOL, LOCK_EX);
    return $token;
};

$token = $readToken();
if ($token === '') {
    $token = $writeToken();
    App\Services\AuditService::log('qr_token_create', 'staff_attendance', null,
        'Staff QR check-in token generated');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'regen_token') {
    if ((auth()->user()['role'] ?? '') !== 'admin') {
        flash('Only an administrator can regenerate the QR code.', 'error');
    } else {
        $token = $writeToken();
        App\Services\AuditService::log('qr_token_regenerate', 'staff_attendance', null,
            'Staff QR check-in token regenerated — old printouts invalidated');
        flash('New QR code generated. Please reprint it — the old copies no longer work.');
    }
    redirect('qr_code.php');
}

// Absolute check-in URL based on how this page was reached, so the QR
// always matches the address staff actually use.
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/qr_code.php'))), '/');
$checkinUrl = $scheme . '://' . $host . $dir . '/qr_checkin.php?k=' . urlencode($token);

require __DIR__ . '/partials/layout.php';
layout_start('Staff QR Code', 'staff_attendance');
?>

<style>
    .qr-print-area { text-align: center; }
    .qr-print-area canvas { max-width: 100%; height: auto; }
    @media print {
        body * { visibility: hidden; }
        .qr-print-area, .qr-print-area * { visibility: visible; }
        .qr-print-area { position: absolute; inset: 0; }
        .no-print { display: none !important; }
    }
</style>

<div class="card qr-print-area">
    <img src="<?= e(school('logo')) ?>" alt="" style="max-height:80px;max-width:60%">
    <h2><?= e(school()) ?></h2>
    <p style="font-size:1.2em"><strong>Staff Check-In / Check-Out</strong></p>
    <p class="muted">Scan with your phone camera, log in, then tap Check In or Check Out.</p>
    <div id="qrBox">
        <canvas id="qrCanvas" width="880" height="880" style="width:440px;height:440px;max-width:100%"></canvas>
    </div>
    <p class="muted" style="word-break:break-all"><?= e($checkinUrl) ?></p>
</div>

<div class="card no-print">
    <h2>Use this code</h2>
    <p>
        <button class="btn" type="button" onclick="window.print()"><?= sms_icon('printer', 18) ?> Print</button>
        <a class="btn btn-outline" id="qrDownload" href="#" download="staff-checkin-qr.png">Download PNG (with logo)</a>
    </p>
    <p class="muted">Print it and place it where staff arrive. Anyone who scans it must
        log in with their own account, and the mark is written to the Staff Attendance
        register with their name and the time.</p>
    <p class="muted">This code was generated for the address you opened this page with
        (<strong><?= e($scheme . '://' . $host) ?></strong>). If staff will use a different
        address (for example a public link), open this page through that address and
        reprint, so the code points the right way.</p>

    <h3>Regenerate</h3>
    <p class="muted">If a copy of the code is lost or shared too widely, regenerate it.
        All previously printed copies stop working immediately.</p>
    <form method="post" onsubmit="return confirm('Generate a new QR code? All old printed copies will stop working.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="regen_token">
        <button class="btn btn-outline" type="submit" <?= (auth()->user()['role'] ?? '') !== 'admin' ? 'disabled title="Administrators only"' : '' ?>>Regenerate QR code (admin only)</button>
    </form>
</div>

<script src="assets/js/qrcode-generator.min.js?v=1"></script>
<script>
(function () {
    var url = <?= json_encode($checkinUrl) ?>;
    var logoSrc = <?= json_encode(school('logo')) ?>;

    var qr = qrcode(0, 'H'); // type 0 = auto size, 'H' = high error correction (logo-safe)
    qr.addData(url);
    qr.make();

    var count = qr.getModuleCount();
    var quiet = 4;                       // quiet-zone modules on each side
    var total = count + quiet * 2;
    var scale = Math.floor(880 / total);
    var size = total * scale;
    var canvas = document.getElementById('qrCanvas');
    canvas.width = size;
    canvas.height = size;
    canvas.style.width = Math.min(size, 440) + 'px';
    canvas.style.height = Math.min(size, 440) + 'px';
    var ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, size, size);
    ctx.fillStyle = '#000000';
    for (var r = 0; r < count; r++) {
        for (var c = 0; c < count; c++) {
            if (qr.isDark(r, c)) {
                ctx.fillRect((c + quiet) * scale, (r + quiet) * scale, scale, scale);
            }
        }
    }

    // Composite the school logo into the centre (with a white pad so the
    // code stays scannable), then arm the download link with the result.
    var logo = new Image();
    logo.onload = function () {
        var logoW = Math.floor(size * 0.22);
        var logoH = Math.floor(logoW * logo.height / logo.width);
        if (logoH > size * 0.22) { logoH = Math.floor(size * 0.22); logoW = Math.floor(logoH * logo.width / logo.height); }
        var pad = Math.floor(size * 0.02);
        var x = Math.floor((size - logoW) / 2);
        var y = Math.floor((size - logoH) / 2);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(x - pad, y - pad, logoW + pad * 2, logoH + pad * 2);
        ctx.drawImage(logo, x, y, logoW, logoH);
        document.getElementById('qrDownload').href = canvas.toDataURL('image/png');
    };
    logo.onerror = function () {
        document.getElementById('qrDownload').href = canvas.toDataURL('image/png');
    };
    logo.src = logoSrc;
})();
</script>

<?php layout_end(); ?>
