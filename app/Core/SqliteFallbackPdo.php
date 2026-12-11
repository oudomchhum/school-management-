<?php

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * SqliteFallbackPdo — zero-config SQLite fallback when MySQL is offline.
 *
 * Translates the handful of MySQL SQL idioms used by the models into SQLite-
 * compatible SQL and registers equivalent user functions (CURDATE, NOW,
 * DATE_FORMAT, CONCAT, IF, YEAR, etc.), then auto-creates and seeds the
 * school database on first run.
 */
class SqliteFallbackPdo extends PDO
{
    public function __construct(string $sqlitePath)
    {
        $dir = dirname($sqlitePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        parent::__construct('sqlite:' . $sqlitePath, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $this->exec('PRAGMA foreign_keys = ON');
        $this->registerMysqlFunctions();
        $this->ensureSchemaAndSeed();
    }

    private function registerMysqlFunctions(): void
    {
        $this->sqliteCreateFunction('CURDATE', static fn(): string => date('Y-m-d'), 0);
        $this->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'), 0);
        $this->sqliteCreateFunction('YEAR', static function ($date): int {
            if (!$date) {
                return (int) date('Y');
            }
            $ts = strtotime((string) $date);
            return $ts ? (int) date('Y', $ts) : (int) substr((string) $date, 0, 4);
        }, 1);
        $this->sqliteCreateFunction('DATE_FORMAT', static function ($date, $format): ?string {
            if ($date === null || $date === '') {
                return null;
            }
            $ts = strtotime((string) $date);
            if ($ts === false) {
                return (string) $date;
            }
            $phpFmt = strtr((string) $format, [
                '%Y' => 'Y',
                '%y' => 'y',
                '%m' => 'm',
                '%d' => 'd',
                '%H' => 'H',
                '%i' => 'i',
                '%s' => 's',
                '%b' => 'M',
                '%M' => 'F',
            ]);
            return date($phpFmt, $ts);
        }, 2);
        $this->sqliteCreateFunction('CONCAT', static function (...$args): string {
            return implode('', array_map(static fn($v) => (string) ($v ?? ''), $args));
        });
        $this->sqliteCreateFunction('IF', static function ($cond, $trueVal, $falseVal) {
            return $cond ? $trueVal : $falseVal;
        }, 3);
        $this->sqliteCreateFunction('GREATEST', static function (...$args) {
            $vals = array_filter($args, static fn($v) => $v !== null);
            return $vals ? max($vals) : null;
        });
        $this->sqliteCreateFunction('LEAST', static function (...$args) {
            $vals = array_filter($args, static fn($v) => $v !== null);
            return $vals ? min($vals) : null;
        });
        $this->sqliteCreateFunction('LEFT', static function ($str, $len): string {
            return substr((string) $str, 0, (int) $len);
        }, 2);
        $this->sqliteCreateFunction('SUBSTRING_INDEX', static function ($str, $delim, $count): string {
            $str = (string) $str;
            $delim = (string) $delim;
            $count = (int) $count;
            if ($delim === '' || $count === 0) {
                return '';
            }
            $parts = explode($delim, $str);
            if ($count > 0) {
                return implode($delim, array_slice($parts, 0, $count));
            }
            return implode($delim, array_slice($parts, $count));
        }, 3);
    }

    /**
     * Translate MySQL-specific SQL constructs to SQLite before preparing/executing.
     */
    public function translateSql(string $sql): string
    {
        $trimmed = trim($sql);

        if (preg_match('/^SHOW\s+TABLES$/i', $trimmed)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'";
        }

        // Row locks: SQLite serialises writers itself, so FOR UPDATE is dropped.
        $sql = preg_replace('/\s+FOR\s+UPDATE\b/i', '', $sql);

        // INSERT IGNORE -> INSERT OR IGNORE
        $sql = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT OR IGNORE INTO', $sql);

        // CURDATE() - INTERVAL :d DAY  or  CURDATE() - INTERVAL 30 DAY
        $sql = preg_replace(
            '/CURDATE\(\)\s*-\s*INTERVAL\s+(:[a-zA-Z0-9_]+|\d+)\s+DAY/i',
            "date('now', '-' || ($1) || ' days')",
            $sql
        );
        $sql = preg_replace(
            '/NOW\(\)\s*-\s*INTERVAL\s+(:[a-zA-Z0-9_]+|\d+)\s+DAY/i',
            "datetime('now', '-' || ($1) || ' days')",
            $sql
        );

        // GROUP_CONCAT(expr ORDER BY ... SEPARATOR 'sep') -> GROUP_CONCAT(expr, 'sep')
        $sql = preg_replace(
            '/GROUP_CONCAT\(\s*(.+?)\s+ORDER\s+BY\s+[^()]+?\s+SEPARATOR\s+(\'[^\']*\'|"[^"]*")\s*\)/is',
            'GROUP_CONCAT($1, $2)',
            $sql
        );
        $sql = preg_replace(
            '/GROUP_CONCAT\(\s*(.+?)\s+SEPARATOR\s+(\'[^\']*\'|"[^"]*")\s*\)/is',
            'GROUP_CONCAT($1, $2)',
            $sql
        );

        // ON DUPLICATE KEY UPDATE for attendance, report_remarks, system_settings, staff_attendance
        if (stripos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
            if (stripos($sql, 'INTO attendance') !== false) {
                $sql = preg_replace(
                    '/ON\s+DUPLICATE\s+KEY\s+UPDATE.*$/is',
                    'ON CONFLICT(student_id, subject_id, attendance_date) DO UPDATE SET '
                    . 'session_id = COALESCE(excluded.session_id, attendance.session_id), '
                    . 'status = excluded.status, '
                    . 'remarks = excluded.remarks, '
                    . 'recorded_by = excluded.recorded_by, '
                    . 'updated_at = CURRENT_TIMESTAMP',
                    $sql
                );
            } elseif (stripos($sql, 'INTO report_remarks') !== false) {
                $sql = preg_replace(
                    '/ON\s+DUPLICATE\s+KEY\s+UPDATE.*$/is',
                    'ON CONFLICT(student_id, term) DO UPDATE SET '
                    . 'remark = excluded.remark, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP',
                    $sql
                );
            } elseif (stripos($sql, 'INTO system_settings') !== false) {
                $sql = preg_replace(
                    '/ON\s+DUPLICATE\s+KEY\s+UPDATE.*$/is',
                    'ON CONFLICT(setting_key) DO UPDATE SET '
                    . 'setting_value = excluded.setting_value, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP',
                    $sql
                );
            } elseif (stripos($sql, 'INTO teacher_attendance') !== false) {
                $sql = preg_replace(
                    '/ON\s+DUPLICATE\s+KEY\s+UPDATE.*$/is',
                    'ON CONFLICT(teacher_id, att_date) DO UPDATE SET '
                    . 'status = excluded.status, check_in = excluded.check_in, check_out = excluded.check_out, '
                    . 'remarks = excluded.remarks, recorded_by = excluded.recorded_by, updated_at = CURRENT_TIMESTAMP',
                    $sql
                );
            } elseif (stripos($sql, 'INTO worker_attendance') !== false) {
                $sql = preg_replace(
                    '/ON\s+DUPLICATE\s+KEY\s+UPDATE.*$/is',
                    'ON CONFLICT(worker_id, att_date) DO UPDATE SET '
                    . 'status = excluded.status, check_in = excluded.check_in, check_out = excluded.check_out, '
                    . 'remarks = excluded.remarks, recorded_by = excluded.recorded_by, updated_at = CURRENT_TIMESTAMP',
                    $sql
                );
            }
        }

        return $sql;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($this->translateSql($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $translated = $this->translateSql($query);
        if ($fetchMode === null) {
            return parent::query($translated);
        }
        return parent::query($translated, $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec($this->translateSql($statement));
    }

    /**
     * Add columns that older fallback databases were created without.
     */
    private function upgradeExistingSchema(): void
    {
        $cols = array_column(parent::query('PRAGMA table_info(users)')->fetchAll(), 'name');
        if (!in_array('last_failed_login', $cols, true)) {
            parent::exec('ALTER TABLE users ADD COLUMN last_failed_login TEXT DEFAULT NULL');
        }
        if (!in_array('visible_password', $cols, true)) {
            parent::exec('ALTER TABLE users ADD COLUMN visible_password TEXT DEFAULT NULL');
        }
        parent::exec("UPDATE users SET visible_password = 'admin123' WHERE username = 'admin' AND (visible_password IS NULL OR visible_password = '')");
        parent::exec("UPDATE users SET visible_password = 'demo123'  WHERE username = 'jdoe'  AND (visible_password IS NULL OR visible_password = '')");
    }

    private function ensureSchemaAndSeed(): void
    {
        $hasUsers = (int) parent::query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='users'"
        )->fetchColumn();

        if ($hasUsers > 0) {
            $this->upgradeExistingSchema();
            return;
        }

        $schema = <<<'SQL'
CREATE TABLE IF NOT EXISTS roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    module_key TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INTEGER NOT NULL,
    permission_id INTEGER NOT NULL,
    PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    email TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    visible_password TEXT DEFAULT NULL,
    role TEXT NOT NULL DEFAULT 'student',
    role_id INTEGER DEFAULT NULL,
    full_name TEXT DEFAULT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT DEFAULT NULL,
    last_activity TEXT DEFAULT NULL,
    login_failures INTEGER NOT NULL DEFAULT 0,
    locked_until TEXT DEFAULT NULL,
    last_failed_login TEXT DEFAULT NULL,
    must_change_password INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS user_permissions (
    user_id INTEGER NOT NULL,
    permission_id INTEGER NOT NULL,
    granted_at TEXT DEFAULT CURRENT_TIMESTAMP,
    granted_by INTEGER DEFAULT NULL,
    PRIMARY KEY (user_id, permission_id)
);

CREATE TABLE IF NOT EXISTS academic_years (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    start_date TEXT DEFAULT NULL,
    end_date TEXT DEFAULT NULL,
    is_current INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS semesters (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    academic_year_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    start_date TEXT DEFAULT NULL,
    end_date TEXT DEFAULT NULL,
    is_current INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (academic_year_id, name)
);

CREATE TABLE IF NOT EXISTS departments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    code TEXT DEFAULT NULL,
    head_teacher_id INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS rooms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    building TEXT DEFAULT NULL,
    capacity INTEGER DEFAULT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS teachers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL UNIQUE,
    staff_number TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    email TEXT DEFAULT NULL UNIQUE,
    phone TEXT DEFAULT NULL,
    department TEXT DEFAULT NULL,
    department_id INTEGER DEFAULT NULL,
    specialization TEXT DEFAULT NULL,
    status TEXT DEFAULT 'active',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS workers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL UNIQUE,
    employee_id TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    email TEXT DEFAULT NULL UNIQUE,
    phone TEXT DEFAULT NULL,
    department TEXT DEFAULT NULL,
    designation TEXT DEFAULT NULL,
    status TEXT DEFAULT 'active',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS classes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT DEFAULT NULL,
    teacher_id INTEGER DEFAULT NULL,
    status TEXT DEFAULT 'active',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL UNIQUE,
    reg_number TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    email TEXT DEFAULT NULL,
    phone TEXT DEFAULT NULL,
    course TEXT DEFAULT NULL,
    year_of_study TEXT DEFAULT NULL,
    academic_year TEXT DEFAULT NULL,
    class_id INTEGER DEFAULT NULL,
    status TEXT DEFAULT 'active',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS parents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL UNIQUE,
    full_name TEXT NOT NULL,
    phone TEXT DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS parent_student (
    parent_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    PRIMARY KEY (parent_id, student_id)
);

CREATE TABLE IF NOT EXISTS subjects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    class_id INTEGER DEFAULT NULL,
    teacher_id INTEGER DEFAULT NULL,
    credits INTEGER NOT NULL DEFAULT 1,
    status TEXT DEFAULT 'active',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS enrollments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    subject_id INTEGER NOT NULL,
    academic_year TEXT NOT NULL,
    status TEXT DEFAULT 'enrolled',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (student_id, subject_id, academic_year)
);

CREATE TABLE IF NOT EXISTS teacher_schedules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    teacher_id INTEGER NOT NULL,
    subject_id INTEGER DEFAULT NULL,
    class_id INTEGER DEFAULT NULL,
    academic_year_id INTEGER DEFAULT NULL,
    day_of_week INTEGER NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    room TEXT DEFAULT NULL,
    room_id INTEGER DEFAULT NULL,
    status TEXT DEFAULT 'active',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (teacher_id, day_of_week, start_time)
);

CREATE TABLE IF NOT EXISTS attendance_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER DEFAULT NULL,
    class_id INTEGER DEFAULT NULL,
    session_date TEXT NOT NULL,
    start_time TEXT DEFAULT NULL,
    end_time TEXT DEFAULT NULL,
    academic_year TEXT NOT NULL,
    taken_by INTEGER DEFAULT NULL,
    note TEXT DEFAULT NULL,
    subject_key INTEGER GENERATED ALWAYS AS (COALESCE(subject_id, 0)) VIRTUAL,
    class_key INTEGER GENERATED ALWAYS AS (COALESCE(class_id, 0)) VIRTUAL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (session_date, academic_year, subject_key, class_key)
);

CREATE TABLE IF NOT EXISTS attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    session_id INTEGER DEFAULT NULL,
    subject_id INTEGER DEFAULT NULL,
    attendance_date TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'present',
    remarks TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (student_id, subject_id, attendance_date)
);

CREATE TABLE IF NOT EXISTS teacher_attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    teacher_id INTEGER NOT NULL,
    att_date TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'present',
    check_in TEXT DEFAULT NULL,
    check_out TEXT DEFAULT NULL,
    remarks TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (teacher_id, att_date)
);

CREATE TABLE IF NOT EXISTS worker_attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    worker_id INTEGER NOT NULL,
    att_date TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'present',
    check_in TEXT DEFAULT NULL,
    check_out TEXT DEFAULT NULL,
    remarks TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (worker_id, att_date)
);

CREATE TABLE IF NOT EXISTS assessments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER NOT NULL,
    term TEXT NOT NULL,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'exam',
    max_score REAL NOT NULL DEFAULT 100.00,
    weight REAL DEFAULT NULL,
    created_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (subject_id, term, name)
);

CREATE TABLE IF NOT EXISTS grades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    enrollment_id INTEGER DEFAULT NULL,
    assessment_id INTEGER DEFAULT NULL,
    subject_id INTEGER NOT NULL,
    term TEXT NOT NULL,
    assessment TEXT NOT NULL DEFAULT 'exam',
    score REAL NOT NULL,
    max_score REAL NOT NULL DEFAULT 100.00,
    remarks TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS report_remarks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    term TEXT NOT NULL,
    remark TEXT DEFAULT NULL,
    updated_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (student_id, term)
);

CREATE TABLE IF NOT EXISTS fee_structures (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    class_id INTEGER DEFAULT NULL,
    academic_year TEXT NOT NULL,
    term TEXT NOT NULL,
    item_name TEXT NOT NULL,
    amount REAL NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS fee_discounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    academic_year TEXT NOT NULL,
    term TEXT DEFAULT NULL,
    kind TEXT NOT NULL DEFAULT 'other',
    percent REAL DEFAULT NULL,
    amount REAL DEFAULT NULL,
    reason TEXT DEFAULT NULL,
    created_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS fee_invoices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    academic_year TEXT NOT NULL,
    term TEXT NOT NULL,
    issue_date TEXT NOT NULL,
    due_date TEXT NOT NULL,
    note TEXT DEFAULT NULL,
    created_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (student_id, academic_year, term)
);

CREATE TABLE IF NOT EXISTS fee_invoice_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    label TEXT NOT NULL,
    amount REAL NOT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS fee_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    type TEXT NOT NULL DEFAULT 'payment',
    amount REAL NOT NULL,
    method TEXT NOT NULL DEFAULT 'cash',
    reference TEXT DEFAULT NULL,
    receipt_no TEXT NOT NULL,
    paid_at TEXT NOT NULL,
    received_by INTEGER DEFAULT NULL,
    note TEXT DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS school_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    type TEXT NOT NULL DEFAULT 'payment',
    purpose TEXT NOT NULL,
    academic_year TEXT DEFAULT NULL,
    term TEXT DEFAULT NULL,
    amount REAL NOT NULL,
    method TEXT NOT NULL DEFAULT 'cash',
    reference TEXT DEFAULT NULL,
    receipt_no TEXT DEFAULT NULL,
    paid_at TEXT NOT NULL,
    note TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS books (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    author TEXT DEFAULT NULL,
    isbn TEXT DEFAULT NULL,
    publisher TEXT DEFAULT NULL,
    category TEXT DEFAULT NULL,
    quantity INTEGER NOT NULL DEFAULT 0,
    purchase_price REAL NOT NULL DEFAULT 0.00,
    sale_price REAL NOT NULL DEFAULT 0.00,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS book_stock (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    book_id INTEGER NOT NULL,
    movement TEXT NOT NULL,
    quantity INTEGER NOT NULL,
    balance_after INTEGER NOT NULL DEFAULT 0,
    reason TEXT DEFAULT NULL,
    reference TEXT DEFAULT NULL,
    user_id INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS book_sales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    book_id INTEGER NOT NULL,
    student_id INTEGER DEFAULT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    unit_price REAL NOT NULL,
    amount REAL NOT NULL,
    method TEXT NOT NULL DEFAULT 'cash',
    reference TEXT DEFAULT NULL,
    receipt_no TEXT DEFAULT NULL,
    sold_at TEXT NOT NULL,
    sold_by INTEGER DEFAULT NULL,
    note TEXT DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS book_sale_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sale_id INTEGER NOT NULL,
    book_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    unit_price REAL NOT NULL DEFAULT 0.00,
    amount REAL NOT NULL DEFAULT 0.00,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS teacher_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type TEXT NOT NULL DEFAULT 'payment',
    teacher_id INTEGER NOT NULL,
    period TEXT NOT NULL,
    amount REAL NOT NULL,
    method TEXT NOT NULL DEFAULT 'bank_transfer',
    reference TEXT DEFAULT NULL,
    paid_at TEXT NOT NULL,
    note TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS transfers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    transfer_type TEXT NOT NULL DEFAULT 'internal',
    from_class_id INTEGER DEFAULT NULL,
    to_class_id INTEGER DEFAULT NULL,
    from_school TEXT DEFAULT NULL,
    to_school TEXT DEFAULT NULL,
    reason TEXT DEFAULT NULL,
    transfer_date TEXT NOT NULL,
    certificate_no TEXT DEFAULT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    approved_by INTEGER DEFAULT NULL,
    approved_at TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    recipient_id INTEGER DEFAULT NULL,
    recipient_role TEXT DEFAULT NULL,
    title TEXT NOT NULL,
    message TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'info',
    is_read INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL,
    username TEXT DEFAULT NULL,
    action TEXT NOT NULL,
    entity TEXT NOT NULL,
    entity_id INTEGER DEFAULT NULL,
    details TEXT DEFAULT NULL,
    ip_address TEXT DEFAULT NULL,
    user_agent TEXT DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sms_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    phone_to TEXT NOT NULL,
    message TEXT NOT NULL,
    driver TEXT NOT NULL DEFAULT 'log',
    status TEXT NOT NULL DEFAULT 'sent',
    provider_id TEXT DEFAULT NULL,
    error TEXT DEFAULT NULL,
    sent_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS visitors (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    visitor_name TEXT NOT NULL,
    phone TEXT DEFAULT NULL,
    organization TEXT DEFAULT NULL,
    person_to_visit TEXT DEFAULT NULL,
    purpose TEXT DEFAULT NULL,
    time_in TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    time_out TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS inquiries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    contact_name TEXT NOT NULL,
    phone TEXT DEFAULT NULL,
    email TEXT DEFAULT NULL,
    student_name TEXT DEFAULT NULL,
    interested_class TEXT DEFAULT NULL,
    source TEXT NOT NULL DEFAULT 'walk_in',
    message TEXT DEFAULT NULL,
    status TEXT NOT NULL DEFAULT 'new',
    follow_up_date TEXT DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    recorded_by INTEGER DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT DEFAULT NULL,
    description TEXT DEFAULT NULL,
    updated_by INTEGER DEFAULT NULL,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
SQL;

        parent::exec($schema);

        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $due = date('Y-m-d', strtotime('+30 days'));
        $now = date('Y-m-d H:i:s');
        $dow = (int) date('N');

        // Seed RBAC roles & permissions
        parent::exec("
            INSERT OR IGNORE INTO roles (id, slug, label, sort_order) VALUES
              (1, 'admin',     'Administrator',      1),
              (2, 'registrar', 'Academic Registrar', 2),
              (3, 'teacher',   'Teacher',            3),
              (4, 'student',   'Student',            4),
              (5, 'parent',    'Parent / Guardian',  5),
              (6, 'worker',    'Non-teaching Staff', 6),
              (7, 'investor',  'Investor',           7),
              (8, 'accountant', 'Accountant',        8),
              (9, 'finance',   'Finance',           9);

            INSERT OR IGNORE INTO permissions (id, module_key, label) VALUES
              (1, '*', 'All modules (wildcard)'),
              (2, 'dashboard', 'Dashboard'),
              (3, 'students', 'Students'),
              (4, 'teachers', 'Teachers'),
              (5, 'workers', 'Workers'),
              (6, 'parents', 'Parents'),
              (7, 'classes', 'Classes'),
              (8, 'subjects', 'Subjects'),
              (9, 'enrollments', 'Enrollments'),
              (10, 'schedules', 'Timetable'),
              (11, 'attendance', 'Attendance'),
              (12, 'grades', 'Grades'),
              (13, 'reports', 'Reports'),
              (14, 'investor_report', 'Investor Report'),
              (15, 'fees', 'Fees & Payments'),
              (16, 'books', 'Book Store'),
              (17, 'teacher_payments', 'Teacher Payments'),
              (18, 'school_payments', 'School Payments'),
              (19, 'transfers', 'Transfers'),
              (20, 'notifications', 'Notifications'),
              (21, 'users', 'Users & Roles'),
              (22, 'audit', 'Audit Log'),
              (23, 'backup', 'Backups'),
              (24, 'profile', 'My Profile'),
              (25, 'staff_attendance', 'Staff Attendance'),
              (26, 'settings', 'System Settings'),
              (27, 'sms_logs', 'SMS Log'),
              (28, 'qr_checkin', 'QR Check-In'),
              (29, 'visitor_log', 'Visitor Log'),
              (30, 'inquiries', 'Inquiries');

            -- Full role matrix, mirroring database/migrations/018_rbac.sql
            -- (+ 031_qr_checkin.sql). Seeding only (1, 1) here left every
            -- non-admin role with no modules at all on the fallback DB.
            INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES
              (1, 1),
              (2, 2), (2, 3), (2, 4), (2, 5), (2, 6), (2, 7), (2, 8), (2, 9),
              (2, 10), (2, 11), (2, 12), (2, 13), (2, 16),
              (2, 20), (2, 21), (2, 24), (2, 25),
              (2, 27), (2, 28), (2, 29), (2, 30),
              (3, 2), (3, 7), (3, 8), (3, 9), (3, 10), (3, 11), (3, 12),
              (3, 13), (3, 20), (3, 24), (3, 28),
              (4, 2), (4, 11), (4, 12), (4, 15), (4, 18), (4, 24),
              (5, 2), (5, 11), (5, 12), (5, 13), (5, 15), (5, 18), (5, 20), (5, 24),
              (6, 2), (6, 20), (6, 24), (6, 28),
              (7, 2), (7, 13), (7, 14), (7, 20), (7, 24),
              (8, 2), (8, 13), (8, 14), (8, 15), (8, 17), (8, 18), (8, 19), (8, 20), (8, 24), (8, 28),
              (9, 2), (9, 15), (9, 18), (9, 19), (9, 20), (9, 24), (9, 28),
              (1, 25), (1, 26), (1, 27), (1, 28);
        ");

        // Users: admin (password: admin123, must_change_password = 0 for immediate UX access) + teacher jdoe
        parent::exec("
            INSERT INTO users (id, username, email, password, visible_password, role, role_id, full_name, must_change_password) VALUES
              (1, 'admin', 'admin@school.com', '\$2y\$12\$nhqHxSI6ZtFpHlMfqvdc/.WfDCJZR7Xcqm1ftmVa9VcS9fTPUG9.q', 'admin123', 'admin', 1, 'System Administrator', 0),
              (2, 'jdoe',  'jdoe@school.com',  '\$2y\$12\$q0qQoxPbDLhKPedOZwjeWODHRwmXEU.gnvX2dCGlxmuqYnIDz3qOy', 'demo123',  'teacher', 3, 'Jane Doe', 0);

            INSERT INTO academic_years (id, name, is_current) VALUES (1, '2026/2027', 1);
            INSERT INTO semesters (academic_year_id, name, is_current) VALUES (1, 'Term 1', 1), (1, 'Term 2', 0), (1, 'Term 3', 0);
            INSERT INTO departments (id, name, code) VALUES (1, 'Computer Science', 'CS'), (2, 'English & Languages', 'ENG');
            INSERT INTO rooms (id, name, building, capacity) VALUES (1, 'Room A-101', 'Main Building', 35), (2, 'Room B-202', 'Science Wing', 30);

            INSERT INTO teachers (id, user_id, staff_number, full_name, email, phone, department, department_id, specialization) VALUES
              (1, 2, 'TCH-001', 'Jane Doe', 'jdoe@school.com', '012-345-678', 'Computer Science', 1, 'Algorithms & Data Structures'),
              (2, NULL, 'TCH-002', 'Sokha Chan', 'sokha@school.com', '012-888-999', 'English & Languages', 2, 'Academic English');

            INSERT INTO classes (id, code, name, description, teacher_id) VALUES
              (1, 'CS-201', 'Computer Science Year 2', 'Second-year CS cohort', 1),
              (2, 'ENG-101', 'English Foundation Level 1', 'First-year intensive English cohort', 2);

            INSERT INTO students (id, reg_number, full_name, email, phone, course, year_of_study, academic_year, class_id, status) VALUES
              (1, 'STD-001', 'Alice Johnson',    'alice@school.com',   '012-111-001', 'Computer Science', 'Year 2', '2026/2027', 1, 'active'),
              (2, 'STD-002', 'Bob Smith',        'bob@school.com',     '012-111-002', 'Computer Science', 'Year 2', '2026/2027', 1, 'active'),
              (3, 'STD-003', 'Clara Nebu',       'clara@school.com',   '012-111-003', 'Computer Science', 'Year 2', '2026/2027', 1, 'active'),
              (4, 'STD-004', 'Dara Sok',         'dara@school.com',    '012-111-004', 'Computer Science', 'Year 2', '2026/2027', 1, 'active'),
              (5, 'STD-005', 'Bopha Meas',       'bopha@school.com',   '012-111-005', 'Computer Science', 'Year 2', '2026/2027', 1, 'active'),
              (6, 'STD-006', 'Vannak Pich',      'vannak@school.com',  '012-111-006', 'English Foundation', 'Year 1', '2026/2027', 2, 'active'),
              (7, 'STD-007', 'Sreyneang Keo',    'sreyneang@school.com', '012-111-007', 'English Foundation', 'Year 1', '2026/2027', 2, 'active'),
              (8, 'STD-008', 'Channary Lim',     'channary@school.com', '012-111-008', 'English Foundation', 'Year 1', '2026/2027', 2, 'active');

            INSERT INTO subjects (id, code, name, class_id, teacher_id, credits) VALUES
              (1, 'MTH-101', 'Linear Algebra',       1, 1, 4),
              (2, 'CSC-201', 'Data Structures',      1, 1, 5),
              (3, 'ENG-101', 'Academic Writing',     2, 2, 3);

            INSERT INTO enrollments (student_id, subject_id, academic_year) VALUES
              (1, 1, '2026/2027'), (1, 2, '2026/2027'),
              (2, 1, '2026/2027'), (2, 2, '2026/2027'),
              (3, 1, '2026/2027'), (3, 2, '2026/2027'),
              (4, 1, '2026/2027'), (4, 2, '2026/2027'),
              (5, 1, '2026/2027'), (5, 2, '2026/2027'),
              (6, 3, '2026/2027'),
              (7, 3, '2026/2027'),
              (8, 3, '2026/2027');

            INSERT INTO teacher_schedules (teacher_id, subject_id, class_id, academic_year_id, day_of_week, start_time, end_time, room, room_id) VALUES
              (1, 1, 1, 1, {$dow}, '08:00:00', '09:30:00', 'Room A-101', 1),
              (1, 2, 1, 1, {$dow}, '10:00:00', '11:30:00', 'Room A-101', 1),
              (2, 3, 2, 1, {$dow}, '13:30:00', '15:00:00', 'Room B-202', 2);

            INSERT INTO attendance_sessions (id, subject_id, class_id, session_date, start_time, end_time, academic_year, taken_by) VALUES
              (1, 1, 1, '{$today}', '08:00:00', '09:30:00', '2026/2027', 1),
              (2, 2, 1, '{$yesterday}', '10:00:00', '11:30:00', '2026/2027', 1);

            INSERT INTO attendance (student_id, session_id, subject_id, attendance_date, status, remarks, recorded_by) VALUES
              (1, 1, 1, '{$today}', 'present', '', 1),
              (2, 1, 1, '{$today}', 'absent',  'Unexcused absence', 1),
              (3, 1, 1, '{$today}', 'late',    'Arrived 10m late', 1),
              (4, 1, 1, '{$today}', 'present', '', 1),
              (5, 1, 1, '{$today}', 'excused', 'Medical appointment', 1),
              (1, 2, 2, '{$yesterday}', 'present', '', 1),
              (2, 2, 2, '{$yesterday}', 'present', '', 1),
              (3, 2, 2, '{$yesterday}', 'present', '', 1),
              (4, 2, 2, '{$yesterday}', 'present', '', 1),
              (5, 2, 2, '{$yesterday}', 'present', '', 1);

            INSERT INTO grades (student_id, subject_id, term, assessment, score, max_score, recorded_by) VALUES
              (1, 1, '2026/2027 - Term 1', 'exam',       88, 100, 1),
              (2, 1, '2026/2027 - Term 1', 'exam',       62, 100, 1),
              (3, 1, '2026/2027 - Term 1', 'exam',       94, 100, 1),
              (4, 1, '2026/2027 - Term 1', 'exam',       81, 100, 1),
              (5, 1, '2026/2027 - Term 1', 'exam',       76, 100, 1),
              (1, 2, '2026/2027 - Term 1', 'exam',       85, 100, 1),
              (2, 2, '2026/2027 - Term 1', 'exam',       70, 100, 1),
              (3, 2, '2026/2027 - Term 1', 'exam',       91, 100, 1);

            INSERT INTO fee_structures (class_id, academic_year, term, item_name, amount, created_by) VALUES
              (NULL, '2026/2027', 'Term 1', 'Tuition',  1200.00, 1),
              (1,    '2026/2027', 'Term 1', 'Exam fee',   50.00, 1);

            INSERT INTO fee_invoices (id, student_id, academic_year, term, issue_date, due_date, note, created_by) VALUES
              (1, 1, '2026/2027', 'Term 1', '{$today}', '{$due}', 'Payable at the school office', 1),
              (2, 2, '2026/2027', 'Term 1', '{$today}', '{$due}', 'Payable at the school office', 1);

            INSERT INTO fee_invoice_items (invoice_id, label, amount) VALUES
              (1, 'Tuition',  1200.00),
              (1, 'Exam fee',   50.00),
              (2, 'Tuition',  1200.00),
              (2, 'Exam fee',   50.00);

            INSERT INTO fee_payments (invoice_id, student_id, type, amount, method, reference, receipt_no, paid_at, received_by, note) VALUES
              (1, 1, 'payment', 1250.00, 'cash', NULL, 'R-000001', '{$now}', 1, 'Paid in full'),
              (2, 2, 'payment',  600.00, 'bank_transfer', 'TRF-88231', 'R-000002', '{$now}', 1, 'First installment');

            INSERT INTO notifications (recipient_id, title, message, type) VALUES
              (1, 'Welcome to the system', 'International English Language School system is running with full Khmer translation and Student Attendance Table.', 'success');

            INSERT OR IGNORE INTO system_settings (setting_key, setting_value, description) VALUES
              ('school_name',              'International English Language School', 'School name shown across the app'),
              ('school_short',             'IELS',                                  'Short name / initials'),
              ('currency',                 'USD',                                   'Currency code for all money display'),
              ('session_timeout_minutes',  '30',                                    'Idle minutes before auto-logout'),
              ('attendance_low_rate',      '75',                                    'Attendance % below which alerts fire'),
              ('book_low_stock_threshold', '5',                                     'Copies left before a book is low stock');
        ");
    }
}
