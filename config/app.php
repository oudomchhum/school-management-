<?php
/**
 * config/app.php — application-level settings.
 *
 * Complements the other config files (school identity → school.php,
 * role matrix → permissions.php, SMS gateway → sms.php, DB → database.php)
 * with the general runtime knobs of the app itself.
 */

return [
    // PHP timezone for all date()/strtotime() work; MySQL server time is used
    // for SQL-side dates (CURDATE() etc.), so keep the two aligned.
    'timezone' => 'UTC',

    // Auto-logout after this many minutes without a request
    // (enforced by the session-timeout check in bootstrap.php).
    'session_timeout_minutes' => 30,

    // Where user-uploaded files live (relative to the project root).
    // HTTP access rules: storage/uploads/.htaccess.
    'uploads_path' => 'storage/uploads',
];
