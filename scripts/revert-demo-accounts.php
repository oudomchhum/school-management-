<?php

/**
 * scripts/revert-demo-accounts.php
 *
 * Removes the demo/test accounts created by scripts/seed-demo-accounts.php
 * and the demo person-records the seeder added, returning the database to
 * its pre-demo state:
 *
 *   Demo users removed : demo.teacher, demo.student, demo.parent,
 *                       demo.worker, demo.investor, registrar
 *                       (only when it is the seeder's 'Demo Registrar'),
 *                       dem-tch-* and dem-std-* bulk accounts.
 *   Demo people removed: students DEM-STD-*, teachers DEM-TCH-*,
 *                       worker DEM-WRK-01, parent 'Chan Demo (Parent)'.
 *   Cascade (FKs)     : their enrollments, grades, attendance, fees,
 *                       teacher_schedules, parent links, notifications.
 *
 * Real accounts (admin, jdoe from seed_demo.sql, personally-created
 * accounts, …) are never touched. 'registrar' is only removed when it
 * matches the exact seeder record (full_name = 'Demo Registrar').
 *
 * Safeguards:
 *   - Dry-run by default: prints exactly what would be deleted.
 *   - Pass --commit to actually delete (inside one transaction, so a
 *     failure mid-way rolls everything back).
 *
 * Usage: php scripts/revert-demo-accounts.php            # dry run
 *        php scripts/revert-demo-accounts.php --commit   # apply
 */

require __DIR__ . '/../bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$commit = in_array('--commit', $argv, true);

$pdo = db();

// ---------------------------------------------------------------------
// 1. Collect the demo user accounts.
// ---------------------------------------------------------------------
$fixedDemoUsernames = [
    'demo.teacher',
    'demo.student',
    'demo.parent',
    'demo.worker',
    'demo.investor',
];

$placeholders = implode(',', array_fill(0, count($fixedDemoUsernames), '?'));
$sql = "SELECT id, username, role, full_name FROM users
        WHERE username IN ({$placeholders})
           OR username LIKE 'dem-tch-%'
           OR username LIKE 'dem-std-%'
           OR (username = 'registrar' AND full_name = 'Demo Registrar')
        ORDER BY id";
$stmt = $pdo->prepare($sql);
$stmt->execute($fixedDemoUsernames);
$demoUsers = $stmt->fetchAll();

echo "== Demo account revert ==\n";
echo str_repeat('-', 78) . "\n";
if (!$demoUsers) {
    echo "No demo accounts found — nothing to do.\n";
    exit(0);
}

printf("%-5s %-16s %-11s %s\n", 'id', 'username', 'role', 'full_name');
foreach ($demoUsers as $u) {
    printf("%-5d %-16s %-11s %s\n", $u['id'], $u['username'], $u['role'], $u['full_name']);
}

$userIdList   = array_map('intval', array_column($demoUsers, 'id'));
$userIds      = implode(',', $userIdList);

// ---------------------------------------------------------------------
// 2. Collect the demo person-records the seeder created.
// ---------------------------------------------------------------------
$demoStudents = $pdo->query("SELECT id, reg_number, full_name FROM students WHERE reg_number LIKE 'DEM-STD-%' ORDER BY id")->fetchAll();
$demoTeachers = $pdo->query("SELECT id, staff_number, full_name FROM teachers WHERE staff_number LIKE 'DEM-TCH-%' ORDER BY id")->fetchAll();
$demoWorkers  = $pdo->query("SELECT id, employee_id, full_name FROM workers WHERE employee_id = 'DEM-WRK-01' ORDER BY id")->fetchAll();
$demoParents  = $pdo->query(
    "SELECT id, full_name FROM parents
     WHERE full_name = 'Chan Demo (Parent)' OR user_id IN ({$userIds}) ORDER BY id"
)->fetchAll();

$studentIds = array_map('intval', array_column($demoStudents, 'id'));
$teacherIds = array_map('intval', array_column($demoTeachers, 'id'));
$studentIdList = $studentIds ? implode(',', $studentIds) : 'NULL';
$teacherIdList = $teacherIds ? implode(',', $teacherIds) : 'NULL';

// Dependent rows that cascade — counted here for the report.
$cascade = [];
foreach ([
    'enrollments'    => fn() => $pdo->query("SELECT COUNT(*) FROM enrollments    WHERE student_id IN ({$studentIdList})")->fetchColumn(),
    'grades'         => fn() => $pdo->query("SELECT COUNT(*) FROM grades         WHERE student_id IN ({$studentIdList})")->fetchColumn(),
    'attendance'     => fn() => $pdo->query("SELECT COUNT(*) FROM attendance     WHERE student_id IN ({$studentIdList})")->fetchColumn(),
    'fee_invoices'   => fn() => $pdo->query("SELECT COUNT(*) FROM fee_invoices   WHERE student_id IN ({$studentIdList})")->fetchColumn(),
    'parent_student' => fn() => $pdo->query("SELECT COUNT(*) FROM parent_student WHERE student_id IN ({$studentIdList})")->fetchColumn(),
    'teacher_schedules' => fn() => $pdo->query("SELECT COUNT(*) FROM teacher_schedules WHERE teacher_id IN ({$teacherIdList})")->fetchColumn(),
    'notifications'  => fn() => $pdo->query("SELECT COUNT(*) FROM notifications  WHERE recipient_id IN ({$userIds})")->fetchColumn(),
] as $label => $countFn) {
    $cascade[$label] = (int) $countFn();
}

echo "\nDemo person-records the seeder created:\n";
echo str_repeat('-', 78) . "\n";
printf("  %-12s %-12s %-30s [%d row(s)]\n", 'students', 'DEM-STD-*', 'reg numbers', count($demoStudents));
printf("  %-12s %-12s %-30s [%d row(s)]\n", 'teachers', 'DEM-TCH-*', 'staff numbers', count($demoTeachers));
printf("  %-12s %-12s %-30s [%d row(s)]\n", 'workers', 'DEM-WRK-01', 'employee id', count($demoWorkers));
printf("  %-12s %-12s %-30s [%d row(s)]\n", 'parents', 'Chan Demo', '(seeder parent)', count($demoParents));

echo "\nDependent rows that will cascade away with them:\n";
foreach ($cascade as $label => $n) {
    printf("  %-18s %d\n", $label, $n);
}

if (!$commit) {
    echo "\nDRY RUN — nothing was deleted.\n";
    echo "Re-run with --commit to apply these deletions in a single transaction.\n";
    exit(0);
}

// ---------------------------------------------------------------------
// 3. Apply — one transaction; a failure rolls everything back.
// ---------------------------------------------------------------------
$pdo->beginTransaction();
try {
    // Users first (FKs from students/teachers/workers/parents are SET NULL,
    // notifications/user_permissions cascade).
    $pdo->exec("DELETE FROM users WHERE id IN ({$userIds})");

    // then the demo people (their enrollments/grades/attendance/fees/
    // schedules/parent links cascade or SET NULL as designed).
    foreach ([
        "DELETE FROM students WHERE id IN ({$studentIdList})",
        "DELETE FROM teachers WHERE id IN ({$teacherIdList})",
    ] as $sql) {
        $pdo->exec($sql);
    }

    $workerIdList = implode(',', array_map('intval', array_column($demoWorkers, 'id')));
    if ($workerIdList !== '') {
        $pdo->exec("DELETE FROM workers WHERE id IN ({$workerIdList})");
    }
    $parentIdList = implode(',', array_map('intval', array_column($demoParents, 'id')));
    if ($parentIdList !== '') {
        $pdo->exec("DELETE FROM parents WHERE id IN ({$parentIdList})");
    }

    // Faithful revert of the seeder's group-bookings assignment: subjects
    // and classes it gave to a demo teacher return to unassigned (NULL).
    if ($teacherIdList !== 'NULL') {
        $pdo->exec("UPDATE subjects SET teacher_id = NULL WHERE teacher_id IN ({$teacherIdList})");
        $pdo->exec("UPDATE classes  SET teacher_id = NULL WHERE teacher_id IN ({$teacherIdList})");
    }

    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Revert FAILED — all changes rolled back: " . $e->getMessage() . "\n");
    exit(1);
}

echo "\nApplied: " . count($demoUsers) . " demo account(s) and linked demo records removed.\n";
echo "Remaining users:\n";
printf("%-5s %-16s %-11s %s\n", 'id', 'username', 'role', 'full_name');
foreach ($pdo->query('SELECT id, username, role, full_name FROM users ORDER BY id') as $u) {
    printf("%-5d %-16s %-11s %s\n", $u['id'], $u['username'], $u['role'], (string) $u['full_name']);
}