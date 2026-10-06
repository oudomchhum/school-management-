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
    ],

    // role => allowed modules ('*' = all modules).
    'map' => [
        'admin'     => ['*'],
        'registrar' => [
            'dashboard', 'students', 'teachers', 'workers', 'parents', 'classes',
            'subjects', 'enrollments', 'schedules', 'attendance', 'grades',
            'reports', 'fees', 'books', 'teacher_payments', 'school_payments', 'transfers',
            'notifications', 'users', 'profile', 'investor_report',
        ],
        'teacher' => [
            'dashboard', 'classes', 'subjects', 'enrollments', 'schedules',
            'attendance', 'grades', 'reports', 'notifications', 'profile',
        ],
        'student' => [
            'dashboard', 'attendance', 'grades', 'reports', 'fees', 'school_payments', 'notifications', 'profile',
        ],
        'parent' => [
            'dashboard', 'attendance', 'grades', 'reports', 'fees', 'school_payments', 'notifications', 'profile',
        ],
        'worker' => [
            'dashboard', 'notifications', 'profile',
        ],
        // Read-only stakeholder: the investor dashboard + investor report,
        // the ability to read broadcasts aimed at them, and their own profile.
        'investor' => [
            'dashboard', 'reports', 'investor_report', 'notifications', 'profile',
        ],
    ],
];
