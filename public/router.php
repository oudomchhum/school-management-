<?php
/**
 * router.php — OPTIONAL FRONT CONTROLLER for clean URLs.
 *
 * The app normally runs as plain files (`php -S 0.0.0.0:8000 -t public`,
 * URLs like /students.php). This dispatcher additionally serves extension-less
 * paths (/students, /fees) by mapping them onto those same pages, so both
 * styles work side by side.
 *
 * Enable it by using this file as the server's router script, e.g.:
 *
 *   php -S 0.0.0.0:8000 -t public public/router.php
 *
 * (Apache: rewrite every request that is not a real file/folder to this file;
 *  Nginx: try_files $uri $uri/ /router.php?$query_string.)
 *
 * Route resolution order:
 *   1. Real files/directories inside public/ are served as-is (assets,
 *      legacy *.php URLs) — returning false hands them back to the
 *      PHP built-in server untouched.
 *   2. Clean paths listed in ROUTES below are dispatched to their page.
 *   3. Anything else gets a 404.
 */

declare(strict_types=1);

// Clean URL path (relative to public/) => page file that implements it.
const ROUTES = [
    '/'                  => 'index.php',
    '/login'             => 'login.php',
    '/logout'            => 'logout.php',
    '/dashboard'         => 'dashboard.php',
    '/profile'           => 'profile.php',
    '/students'          => 'students.php',
    '/teachers'          => 'teachers.php',
    '/workers'           => 'workers.php',
    '/parents'           => 'parents.php',
    '/classes'           => 'classes.php',
    '/subjects'          => 'subjects.php',
    '/enrollments'       => 'enrollments.php',
    '/schedules'         => 'schedules.php',
    '/attendance'        => 'attendance.php',
    '/staff-attendance'  => 'staff_attendance.php',
    '/staff_attendance'  => 'staff_attendance.php',
    '/grades'            => 'grades.php',
    '/reports'           => 'reports.php',
    '/report-card'       => 'report_card_print.php',
    '/receipt'           => 'receipt_print.php',
    '/school-receipt'    => 'school_receipt_print.php',
    '/investor-report'   => 'investor_report.php',
    '/investor_report'   => 'investor_report.php',
    '/fees'              => 'fees.php',
    '/books'             => 'books.php',
    '/teacher-payments'  => 'teacher_payments.php',
    '/teacher_payments'  => 'teacher_payments.php',
    '/school-payments'   => 'school_payments.php',
    '/school_payments'   => 'school_payments.php',
    '/transfers'         => 'transfers.php',
    '/notifications'     => 'notifications.php',
    '/users'             => 'users.php',
    '/sms-logs'          => 'sms_logs.php',
    '/sms_logs'          => 'sms_logs.php',
    '/settings'          => 'settings.php',
    '/audit'             => 'audit.php',
    '/backup'            => 'backup.php',
];

$publicDir = __DIR__;

// --- Resolve the requested path relative to this directory -------------
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);

// Strip any deployment sub-folder prefix (e.g. /school/public/router.php).
// Only trust SCRIPT_NAME when it actually points at THIS script: the PHP
// built-in server in router mode reports the *requested* path there.
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$base = '';
if (substr($scriptName, -10) === '/router.php') {
    $base = rtrim(dirname($scriptName), '/');
}
if ($base !== '' && $base !== '/') {
    if (strncasecmp($path, $base, strlen($base)) === 0) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    // Requesting the dispatcher itself under a sub-folder: go to the app root.
    if ($path === '/router.php') {
        header('Location: ' . $base . '/');
        exit;
    }
}

// Collapse a trailing slash (keep "/" itself).
if ($path !== '/') {
    $path = rtrim($path, '/');
    if ($path === '') {
        $path = '/';
    }
}

// --- 1. Real files pass straight through -------------------------------
$candidate = $publicDir . $path;
if ($path !== '/' && (is_file($candidate) || is_dir($candidate))) {
    if ($path === '/router.php') {
        // Never re-execute or expose this dispatcher itself.
        header('Location: /');
        exit;
    }
    if (!is_dir($candidate) && strtolower(substr($candidate, -4)) === '.php') {
        // Legacy *.php URL: make SCRIPT_NAME point at the page so the shared
        // layout highlights the right sidebar entry, then run it.
        $_SERVER['SCRIPT_NAME'] = $path;
        chdir($publicDir);
        require $candidate;
        exit;
    }
    return false; // assets (css/js/images) → handled by the web server
}

// --- 2. Clean route lookup --------------------------------------------
if (isset(ROUTES[$path])) {
    $target = ROUTES[$path];
    if (!is_file($publicDir . '/' . $target)) {
        http_response_code(500);
        exit('Router misconfiguration: missing page ' . htmlspecialchars($target));
    }
    $_SERVER['SCRIPT_NAME'] = '/' . $target;
    chdir($publicDir);
    require $publicDir . '/' . $target;
    exit;
}

// --- 3. Nothing matched ------------------------------------------------
http_response_code(404);
header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>404 Not Found</title></head>
<body style="font-family:sans-serif;text-align:center;padding-top:60px">
    <h1>404 — Page not found</h1>
    <p>No route matches <code><?= htmlspecialchars($path) ?></code>.</p>
    <p><a href="/">Back to the school portal</a></p>
</body>
</html>
