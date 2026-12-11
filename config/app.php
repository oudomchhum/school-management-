<?php
/**
 * config/app.php â€” application-level settings.
 *
 * Complements the other config files (school identity â†’ school.php,
 * role matrix â†’ permissions.php, SMS gateway â†’ sms.php, DB â†’ database.php)
 * with the general runtime knobs of the app itself.
 */

return [
    // PHP timezone for all date()/strtotime() work; MySQL server time is used
    // for SQL-side dates (CURDATE() etc.), so keep the two aligned.
    'timezone' => 'Asia/Phnom_Penh',

    // Auto-logout after this many minutes without a request
    // (enforced by the session-timeout check in bootstrap.php).
    'session_timeout_minutes' => 30,

    // Where user-uploaded files live (relative to the project root).
    // HTTP access rules: storage/uploads/.htaccess.
    'uploads_path' => 'storage/uploads',
];
