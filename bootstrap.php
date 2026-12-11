<?php
/**
 * bootstrap.php — single entry bootstrap shared by every public page.
 *
 *   1. Paths + PSR-4 style autoloader for the App\ namespace.
 *   2. Hardened session start (httponly, samesite).
 *   3. Shared PDO connection (db()).
 *   4. Security helpers: CSRF token generation/validation, HTML escaping.
 *   5. Flash messages for one-request feedback.
 */

declare(strict_types=1);

define('BASE_PATH', __DIR__);
define('APP_PATH', BASE_PATH . '/app');
define('CONFIG_PATH', BASE_PATH . '/config');
define('STORAGE_PATH', BASE_PATH . '/storage');
define('PUBLIC_PATH', BASE_PATH . '/public');

load_env(BASE_PATH . '/.env');

// Application runtime settings (config/app.php).
date_default_timezone_set((string) app_config('timezone', 'UTC'));

// Sensible browser protections for both the local server and a future web host.
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

// HTTPS enforcement for public deployments
if (school('force_https') && (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on')) {
    $httpsUrl = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    header('Location: ' . $httpsUrl);
    exit;
}

/**
 * Autoload classes from app/ using the "App\" namespace (PSR-4 style).
 */
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = APP_PATH . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

function load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
        $name  = trim($name);
        $value = trim($value);
        $len   = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        if ($name !== '' && getenv($name) === false) {
            putenv("$name=$value");
            $_ENV[$name]   = $value;
            $_SERVER[$name] = $value;
        }
    }
}

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

/**
 * Session: only start once, with sane cookie flags.
 */
if (session_status() === PHP_SESSION_NONE) {
    $secure = school('force_https');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $secure,
    ]);
    session_name('sms_session');
    session_start();

    // Add HSTS header when HTTPS is forced
    if ($secure) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Language selection & Khmer (ភាសាខ្មែរ) translation helpers.
 * Defaults to Khmer ('km') and allows instant switching via ?lang=km|en
 * or the topbar language toggle.
 */
if (isset($_GET['lang']) && in_array($_GET['lang'], ['km', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
    if (!headers_sent()) {
        setcookie('sms_lang', $_GET['lang'], [
            'expires'  => time() + 86400 * 365,
            'path'     => '/',
            'samesite' => 'Lax',
        ]);
    }
}

function current_lang(): string
{
    $lang = $_SESSION['lang'] ?? $_COOKIE['sms_lang'] ?? 'km';
    return in_array($lang, ['km', 'en'], true) ? $lang : 'km';
}

function is_khmer(): bool
{
    return current_lang() === 'km';
}

function __(string $text): string
{
    if (!is_khmer()) {
        return $text;
    }
    static $dict = null;
    if ($dict === null) {
        $file = CONFIG_PATH . '/lang/km.php';
        $dict = is_file($file) ? (require $file) : [];
    }
    return $dict[$text] ?? $text;
}

/**
 * Build the shared PDO connection (with automatic SQLite fallback when MySQL is offline).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $config = require CONFIG_PATH . '/database.php';
        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $config['driver'],
            $config['host'],
            $config['port'],
            $config['dbname'],
            $config['charset']
        );
        try {
            $opts = $config['options'] ?? [];
            $opts[PDO::ATTR_TIMEOUT] = 1;
            $pdo = new PDO($dsn, $config['username'], $config['password'], $opts);
        } catch (PDOException $e) {
            if (extension_loaded('pdo_sqlite')) {
                $pdo = new App\Core\SqliteFallbackPdo((string) env('SQLITE_PATH', STORAGE_PATH . '/database.sqlite'));
            } else {
                throw $e;
            }
        }
    }
    return $pdo;
}

/**
 * Shared AuthService instance.
 */
function auth(): App\Services\AuthService
{
    static $auth = null;
    return $auth ??= new App\Services\AuthService(db());
}

/**
 * Check if user must change password and redirect to profile if needed.
 * This check runs after authentication but before any page content.
 */
function check_password_change(): void
{
    // Skip check for login, logout, and profile pages to avoid redirect loops
    $currentPath = basename($_SERVER['PHP_SELF'] ?? '');
    $exemptPaths = ['login.php', 'logout.php', 'profile.php'];

    if (in_array($currentPath, $exemptPaths, true)) {
        return;
    }

    $user = auth()->user();
    if ($user && !empty($user['must_change_password'])) {
        redirect('profile.php?must_change=1');
    }
}

/**
 * Shared SMS service instance (config/sms.php) — sends are logged to
 * the sms_logs table (when migrated) and mirrored to storage/logs/sms.log.
 */
function sms(): App\Services\SmsService
{
    static $sms = null;
    return $sms ??= new App\Services\SmsService(require CONFIG_PATH . '/sms.php', db());
}

/**
 * CSRF: token for forms, and validation hook for every POST request.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_verify(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid CSRF token. Go back, refresh the page and try again.');
    }
}

/**
 * HTML-escape shortcut for templates.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
/**
 * Bold inline SVG icon (Lucide-style, 24x24 viewBox, stroke-based).
 * Renders exactly the same in every browser — far more reliable than emoji
 * glyphs, which can show as black-and-white or missing boxes on Windows.
 *
 *   sms_icon('home')                          -> 20px bold stroke icon
 *   sms_icon('check-circle', 28, 'is-ok')     -> bigger + colored via CSS class
 */
function sms_icon(string $name, int $size = 20, string $class = ''): string
{
    static $icons = [
        'home'             => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'graduation-cap'   => '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>',
        'presentation'     => '<path d="M2 3h20"/><path d="M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3"/><path d="m7 21 5-5 5 5"/>',
        'wrench'           => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'users'            => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'school'           => '<path d="M14 22v-4a2 2 0 1 0-4 0v4"/><path d="m18 10 3.447 1.724a1 1 0 0 1 .553.894V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-7.382a1 1 0 0 1 .553-.894L6 10"/><path d="M18 5v17"/><path d="m4 6 8-4 8 4"/><path d="M6 5v17"/>',
        'book-open'        => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
        'library'          => '<path d="m16 6 4 14"/><path d="M12 6v14"/><path d="M8 8v12"/><path d="M4 4v16"/>',
        'clipboard-list'   => '<rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/>',
        'file-text'        => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'calendar'         => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
        'calendar-check'   => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="m9 16 2 2 4-4"/>',
        'award'            => '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
        'bar-chart-3'      => '<path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'credit-card'      => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'wallet'           => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'banknote'         => '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'arrow-left-right' => '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/>',
        'bell'             => '<path d="M10.268 21a2 2 0 0 0 3.464 0"/><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326"/>',
        'key-round'        => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/>',
        'scroll-text'      => '<path d="M15 12h-5"/><path d="M15 8h-5"/><path d="M19 17V5a2 2 0 0 0-2-2H4"/><path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3"/>',
        'database'         => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/>',
        'user-round'       => '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>',
        'globe'            => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
        'check-circle'     => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>',
        'x-circle'         => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'alert-triangle'   => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'info'             => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'target'           => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'receipt'          => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'lightbulb'        => '<path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/>',
        'printer'          => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/>',
        'pen-line'         => '<path d="M12 20h9"/><path d="M16.376 3.622a1 1 0 0 1 3.002 3.002L7.368 18.635a2 2 0 0 1-.855.506l-2.872.838a.5.5 0 0 1-.62-.62l.838-2.872a2 2 0 0 1 .506-.855z"/>',
        'clock'            => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'page'             => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
        'trending-up'      => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
        'languages'        => '<path d="m5 8 6 6"/><path d="m4 14 6-6 2-3"/><path d="M2 5h12"/><path d="M7 2h1"/><path d="m22 22-5-10-5 10"/><path d="M14 18h6"/>',
        'table'            => '<path d="M12 3v18"/><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/>',
        'list'             => '<line x1="8" x2="21" y1="6" y2="6"/><line x1="8" x2="21" y1="12" y2="12"/><line x1="8" x2="21" y1="18" y2="18"/><line x1="3" x2="3.01" y1="6" y2="6"/><line x1="3" x2="3.01" y1="12" y2="12"/><line x1="3" x2="3.01" y1="18" y2="18"/>',
        'search'           => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'plus'             => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'filter'           => '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
        'menu'             => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'shield-check'     => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
    ];

    $cls = $class !== '' ? ' ' . $class : '';
    $inner = $icons[$name] ?? $icons['page'];
    return '<svg class="sms-icon' . $cls . '" xmlns="http://www.w3.org/2000/svg"'
        . ' width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24"'
        . ' fill="none" stroke="currentColor" stroke-width="2.5"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $inner . '</svg>';
}

/**
 * Flash messages: flash('Student added.') sets, flash() pulls & clears.
 */
function flash(?string $message = null, string $type = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Redirect and stop execution.
 */
function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

/**
 * Render a template from app/Views/ with extracted data.
 */
function view(string $template, array $data = []): void
{
    $template = str_replace(['\\', '..'], ['/', ''], $template);
    extract($data, EXTR_SKIP);
    require APP_PATH . '/Views/' . $template . '.php';
}

/**
 * School identity (config/school.php), overridable per key from the
 * system_settings table (migration 024). DB lookups fail soft: when
 * the table is missing or MySQL is down the file value is used.
 */
function school(string $key = 'name'): string
{
    static $config = null;
    $config ??= require CONFIG_PATH . '/school.php';

    $settingKey = ['name' => 'school_name', 'short' => 'school_short', 'currency' => 'currency'][$key] ?? null;
    if ($settingKey !== null && function_exists('db')) {
        try {
            $stmt = db()->prepare('SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1');
            $stmt->execute(['k' => $settingKey]);
            $value = $stmt->fetchColumn();
            if ($value !== false && $value !== null && trim((string) $value) !== '') {
                return (string) $value;
            }
        } catch (\Throwable) {
            // not migrated / DB unavailable → keep file default
        }
    }
    return (string) ($config[$key] ?? '');
}

/**
 * Application settings (config/app.php): timezone, session timeout,
 * uploads path. Numeric knobs may be overridden from system_settings.
 */
function app_config(string $key, $default = null)
{
    static $config = null;
    $config ??= require CONFIG_PATH . '/app.php';

    if (in_array($key, ['session_timeout_minutes'], true) && function_exists('db')) {
        try {
            $stmt = db()->prepare('SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1');
            $stmt->execute(['k' => $key]);
            $value = $stmt->fetchColumn();
            if ($value !== false && $value !== null && trim((string) $value) !== '') {
                return $key === 'session_timeout_minutes' ? (int) $value : $value;
            }
        } catch (\Throwable) {
            // fall back to file config
        }
    }
    return array_key_exists($key, $config) ? $config[$key] : $default;
}

/**
 * Format a fee/payment amount with the configured currency code.
 */
function money(float|int|string|null $amount): string
{
    return number_format((float) $amount, 2) . ' ' . school('currency');
}

// Every POST must carry a valid CSRF token.
csrf_verify();

// Check if user must change password (runs after auth check)
check_password_change();

// Check for session timeout (config/app.php: session_timeout_minutes)
if (auth()->isLoggedIn()) {
    $user = auth()->user();
    if ($user && $user['last_activity']) {
        $timeoutMinutes = (int) app_config('session_timeout_minutes', 30);
        $lastActivity = strtotime($user['last_activity']);
        $inactiveMinutes = (time() - $lastActivity) / 60;
        if ($inactiveMinutes > $timeoutMinutes) {
            \App\Services\AuditService::log('session_timeout', 'user', $_SESSION['user_id'] ?? null, 'Session expired due to inactivity');
            $_SESSION['session_timed_out'] = true;
            auth()->logout();
            redirect('login.php');
        }
    }
}
