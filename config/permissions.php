<?php
/**
 * config/permissions.php — Role / permission matrix (AUTHORIZATION layer).
 *
 * Every page declares the module it belongs to; PermissionMiddleware checks
 * that the logged-in user's role has been granted that module. The special
 * permission '*' grants everything (admin only, keep it that way).
 */

return [
    // Human-readable role labels (used in UI dropdowns and user lists).
    'roles' => [
        'admin'     => 'Administrator',
        'registrar' => 'Academic Registrar',
        'teacher'   => 'Teacher',
        'student'   => 'Student',
        'parent'    => 'Parent / Guardian',
        'worker'    => 'Non-teaching Staff',
        'investor'  => 'Investor',
        'accountant' => 'Accountant',
        'finance'   => 'Finance',
    ],

    // role => allowed modules ('*' = all modules).
    'map' => [
        'admin'     => ['*'],
        'registrar' => [
            'dashboard', 'students', 'teachers', 'workers', 'parents', 'classes',
            'subjects', 'enrollments', 'schedules', 'attendance', 'grades',
            'reports', 'books', 'visitor_log', 'inquiries',
            'notifications', 'users', 'profile', 'qr_checkin',
        ],
        'teacher' => [
            'dashboard', 'classes', 'subjects', 'enrollments', 'schedules',
            'attendance', 'grades', 'reports', 'notifications', 'profile', 'qr_checkin',
        ],
        'student' => [
            'dashboard', 'attendance', 'grades', 'fees', 'school_payments', 'profile',
        ],
        'parent' => [
            'dashboard', 'attendance', 'grades', 'reports', 'fees', 'school_payments', 'notifications', 'profile',
        ],
        'worker' => [
            'dashboard', 'notifications', 'profile', 'qr_checkin',
        ],
        // Read-only stakeholder: the investor dashboard + investor report,
        // the ability to read broadcasts aimed at them, and their own profile.
        'investor' => [
            'dashboard', 'reports', 'investor_report', 'notifications', 'profile',
        ],
        // Finance oversight: verifies fee collection, runs payroll and
        // prepares reports. Does not register students or enter grades.
        'accountant' => [
            'dashboard', 'fees', 'school_payments', 'transfers',
            'teacher_payments', 'reports', 'investor_report',
            'notifications', 'profile', 'qr_checkin',
        ],
        // Cashier: collects fees and school payments day to day.
        // Payroll and the investor report stay with accountant/admin.
        'finance' => [
            'dashboard', 'fees', 'school_payments', 'transfers',
            'notifications', 'profile', 'qr_checkin',
        ],
    ],
];
