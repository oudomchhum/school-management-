<?php

/**
 * scripts/seed-demo-accounts.php
 *
 * Provisions ONE demo login for EVERY role defined in the RBAC system,
 * each linked to a real person record so role-scoped pages (teacher
 * subjects, student dashboard, parent children, …) have data to render.
 *
 *   Roles covered : admin, registrar, teacher, student, parent, worker, investor
 *   Demo password : the same for every demo account (see DEMO_PASSWORD)
 *
 * Idempotent: re-running skips accounts that already exist (it will still
 * repair missing person-record links and clear must_change_password on the
 * demo accounts only). Existing non-demo accounts are never touched.
 *
 * Usage:  php scripts/seed-demo-accounts.php
 */

require __DIR__ . '/../bootstrap.php';

use App\Models\ParentModel;
use App\Models\Schedule;
use App\Models\Teacher;
use App\Models\User;
use App\Models\Worker;
use App\Services\RbacService;

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

const DEMO_PASSWORD = 'demo1234';

$pdo    = db();
$users  = new User($pdo);
$rbac   = new RbacService($pdo);

echo "== School Management System — demo account seeder ==\n\n";

/**
 * Create-or-fetch a user. Returns [userId, created].
 */
function upsertUser(User $users, string $username, string $role, string $fullName, string $email): array
{
    $existing = $users->findByUsername($username);
    if ($existing) {
        // Make sure testing is not interrupted by a forced password change.
        $users->getDb()->prepare(
            'UPDATE users SET is_active = 1, must_change_password = 0 WHERE id = :id'
        )->execute(['id' => $existing['id']]);
        return [(int) $existing['id'], false];
    }
    $id = $users->create([
        'username'  => $username,
        'email'     => $email,
        'role'      => $role,
        'full_name' => $fullName,
    ], DEMO_PASSWORD, false); // false = no forced password change (testing convenience)
    return [$id, true];
}

$report = [];   // rows printed at the end

// ---------------------------------------------------------------------
// 1. ADMIN — the seeded account already holds the '*' wildcard.
// ---------------------------------------------------------------------
$admin = $users->findByUsername('admin');
$report['admin'] = [
    'user'    => $admin ? $admin['username'] : '(none!)',
    'created' => false,
    'linked'  => '— (superuser)',
];

// ---------------------------------------------------------------------
// 2. REGISTRAR — pure back-office role, no person record needed.
// ---------------------------------------------------------------------
[$uid, $created] = upsertUser($users, 'registrar', 'registrar', 'Demo Registrar', 'registrar@school.local');
$report['registrar'] = ['user' => 'registrar', 'created' => $created, 'linked' => '— (office role)'];

// ---------------------------------------------------------------------
// 3. TEACHER — linked to a teachers row (staff_number convention).
// ---------------------------------------------------------------------
[$uid, $created] = upsertUser($users, 'demo.teacher', 'teacher', 'Dara Demo', 'dara.teacher@school.local');
$stmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_number = :sn LIMIT 1');
$stmt->execute(['sn' => 'DEM-TCH-01']);
$teacherId = $stmt->fetchColumn();
if (!$teacherId) {
    $pdo->prepare(
        'INSERT INTO teachers (staff_number, full_name, email, phone, department, specialization, status)
         VALUES ("DEM-TCH-01", "Dara Demo", "dara.teacher@school.local", "012-000-001", "Languages", "English", "active")'
    )->execute();
    $teacherId = (int) $pdo->lastInsertId();
}
(new Teacher($pdo))->linkUser((int) $teacherId, $uid);
$report['teacher'] = ['user' => 'demo.teacher', 'created' => $created, 'linked' => "teachers #{$teacherId}"];

// ---------------------------------------------------------------------
// 4. STUDENT — linked to a students row (+ enrolled in every subject).
// ---------------------------------------------------------------------
[$uid, $created] = upsertUser($users, 'demo.student', 'student', 'Sok Demo', 'sok.student@school.local');
$stmt = $pdo->prepare('SELECT id FROM students WHERE reg_number = :rn LIMIT 1');
$stmt->execute(['rn' => 'DEM-STD-01']);
$studentId = $stmt->fetchColumn();
if (!$studentId) {
    $classId = $pdo->query('SELECT id FROM classes ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare(
        'INSERT INTO students (reg_number, full_name, email, phone, course, year_of_study, academic_year, class_id, status)
         VALUES ("DEM-STD-01", "Sok Demo", "sok.student@school.local", "012-000-002", "English Program", "Year 1", "2026/2027", :cid, "active")'
    )->execute(['cid' => $classId ?: null]);
    $studentId = (int) $pdo->lastInsertId();

    // Enroll in every subject so grades/attendance screens are populated.
    $ins = $pdo->prepare(
        'INSERT IGNORE INTO enrollments (student_id, subject_id, academic_year) VALUES (:sid, :sjid, "2026/2027")'
    );
    foreach ($pdo->query('SELECT id FROM subjects')->fetchAll(PDO::FETCH_COLUMN) as $subjectId) {
        $ins->execute(['sid' => $studentId, 'sjid' => $subjectId]);
    }
}
$pdo->prepare('UPDATE students SET user_id = :uid WHERE id = :id')->execute(['uid' => $uid, 'id' => $studentId]);
$report['student'] = ['user' => 'demo.student', 'created' => $created, 'linked' => "students #{$studentId}"];

// ---------------------------------------------------------------------
// 4b. BULK demo teachers & students — enough rows to test lists,
//     filters, pagination and role scoping. Usernames follow the
//     system convention (staff/reg number, lowercased). Idempotent:
//     looked up by staff_number / reg_number.
// ---------------------------------------------------------------------
$demoTeacherNames = [
    2 => 'Sopheak Demo',
    3 => 'Malis Demo',
    4 => 'Ravy Demo',
];
foreach ($demoTeacherNames as $n => $name) {
    $staffNo = sprintf('DEM-TCH-%02d', $n);
    $username = strtolower($staffNo);
    [$uid, $created] = upsertUser($users, $username, 'teacher', $name, "{$username}@school.local");
    $stmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_number = :sn LIMIT 1');
    $stmt->execute(['sn' => $staffNo]);
    $tid = $stmt->fetchColumn();
    if (!$tid) {
        $pdo->prepare(
            'INSERT INTO teachers (staff_number, full_name, email, phone, department, specialization, status)
             VALUES (:sn, :fn, :em, :ph, "Languages", "English", "active")'
        )->execute(['sn' => $staffNo, 'fn' => $name, 'em' => "{$username}@school.local", 'ph' => sprintf('012-001-%03d', $n)]);
        $tid = (int) $pdo->lastInsertId();
    }
    (new Teacher($pdo))->linkUser((int) $tid, $uid);
    $report["teacher{$n}"] = ['user' => $username, 'created' => $created, 'linked' => "teachers #{$tid}"];
}

$demoStudentNames = [
    2  => 'Chanlina Demo', 3  => 'Dara Demo Jr.', 4  => 'Srey Nich Demo',
    5  => 'Vuthy Demo',    6  => 'Bopha Demo',    7  => 'Kanha Demo',
    8  => 'Rithy Demo',    9  => 'Sokha Demo',   10  => 'Pisey Demo',
    11 => 'Veasna Demo',
];
$classIds = $pdo->query('SELECT id FROM classes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$subjectIds = $pdo->query('SELECT id FROM subjects')->fetchAll(PDO::FETCH_COLUMN);
$i = 0;
$studentsBulkCreated = false;
foreach ($demoStudentNames as $n => $name) {
    $regNo = sprintf('DEM-STD-%02d', $n);
    $username = strtolower($regNo);
    [$uid, $created] = upsertUser($users, $username, 'student', $name, "{$username}@school.local");
    $stmt = $pdo->prepare('SELECT id FROM students WHERE reg_number = :rn LIMIT 1');
    $stmt->execute(['rn' => $regNo]);
    $sid = $stmt->fetchColumn();
    if (!$sid) {
        // Spread across available classes.
        $cid = $classIds ? (int) $classIds[$i % count($classIds)] : null;
        $pdo->prepare(
            'INSERT INTO students (reg_number, full_name, email, phone, course, year_of_study, academic_year, class_id, status)
             VALUES (:rn, :fn, :em, :ph, "English Program", "Year 1", "2026/2027", :cid, "active")'
        )->execute([
            'rn' => $regNo, 'fn' => $name, 'em' => "{$username}@school.local",
            'ph' => sprintf('012-002-%03d', $n), 'cid' => $cid,
        ]);
        $sid = (int) $pdo->lastInsertId();

        // Enroll in every subject so grades/attendance screens have data.
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO enrollments (student_id, subject_id, academic_year) VALUES (:sid, :sjid, "2026/2027")'
        );
        foreach ($subjectIds as $sjid) {
            $ins->execute(['sid' => $sid, 'sjid' => $sjid]);
        }
    }
    $pdo->prepare('UPDATE students SET user_id = :uid WHERE id = :id')->execute(['uid' => $uid, 'id' => $sid]);
    $studentsBulkCreated = $studentsBulkCreated || $created;
    $i++;
}
$firstBulk = key($demoStudentNames);
$lastBulkKey = array_key_last($demoStudentNames);
$report['students_bulk'] = [
    'user'    => strtolower(sprintf('DEM-STD-%02d', $firstBulk)) . ' … ' . strtolower(sprintf('DEM-STD-%02d', $lastBulkKey)),
    'created' => $studentsBulkCreated,
    'linked'  => count($demoStudentNames) . ' students across ' . max(1, count($classIds)) . ' classes',
];



// ---------------------------------------------------------------------
// 4c. GROUP BOOKINGS — wire demo people into the real groups:
//     • the subject gets a teacher (where none assigned yet)
//     • the demo student's class gets a class teacher (where none)
//     • every class gets weekly teacher_schedules slots, so
//       demo.teacher's timetable and attendance registers are usable
//     • every student is enrolled in every active subject for the
//       current academic year (re-run picks up subjects added later)
// ---------------------------------------------------------------------
$academicYear = '2026/2027';
$classIds  = $classIds  ?: $pdo->query('SELECT id FROM classes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$subjectIds = $subjectIds ?: $pdo->query('SELECT id FROM subjects WHERE status = "active" ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

if ($classIds && $subjectIds) {
    // Subject(s) taught by the main demo teacher where unassigned.
    $pdo->prepare('UPDATE subjects SET teacher_id = :tid WHERE teacher_id IS NULL')
        ->execute(['tid' => $teacherId]);

    // Class teacher for the demo student's class where unassigned.
    $stmt = $pdo->prepare('SELECT class_id FROM students WHERE id = :id');
    $stmt->execute(['id' => $studentId]);
    $demoClassId = (int) ($stmt->fetchColumn() ?: $classIds[0]);
    $pdo->prepare('UPDATE classes SET teacher_id = :tid WHERE id = :cid AND teacher_id IS NULL')
        ->execute(['tid' => $teacherId, 'cid' => $demoClassId]);

    // Weekly slots: one demo teacher per class, staggered so the unique
    // key (teacher_id, day_of_week, start_time) never collides.
    $demoTeacherIds = $pdo->query(
        'SELECT id FROM teachers WHERE staff_number LIKE "DEM-TCH-%" ORDER BY id'
    )->fetchAll(PDO::FETCH_COLUMN);
    $schedule = new Schedule($pdo);
    $slotsBooked = 0;
    foreach ($classIds as $idx => $cid) {
        $tid = $demoTeacherIds
            ? (int) $demoTeacherIds[$idx % count($demoTeacherIds)]
            : (int) $teacherId;
        $startHour = 8 + ($idx * 2) % 6;                 // 08:00, 10:00, 12:00 …
        foreach ([1, 3, 5] as $day) {                    // Mon / Wed / Fri
            $exists = $pdo->prepare(
                'SELECT id FROM teacher_schedules WHERE teacher_id = :t AND day_of_week = :d AND start_time = :s LIMIT 1'
            );
            $exists->execute(['t' => $tid, 'd' => $day, 's' => sprintf('%02d:00:00', $startHour)]);
            if ($exists->fetchColumn()) {
                continue;
            }
            $schedule->create([
                'teacher_id'  => $tid,
                'subject_id'  => (int) $subjectIds[0],
                'class_id'    => (int) $cid,
                'day_of_week' => $day,
                'start_time'  => sprintf('%02d:00', $startHour),
                'end_time'    => sprintf('%02d:00', $startHour + 1),
                'room'        => 'Room ' . chr(65 + $idx) . '1',
                'status'      => 'active',
            ]);
            $slotsBooked++;
        }
    }
    $report['group_bookings'] = [
        'user'    => count($classIds) . ' classes × ' . count([1, 3, 5]) . ' days',
        'created' => $slotsBooked > 0,
        'linked'  => $slotsBooked > 0
            ? "{$slotsBooked} new slots in teacher_schedules"
            : count($classIds) * 3 . ' slots already booked',
    ];

    // Enrolments repair: every student in every active subject — also
    // covers students created before this section existed.
    $ins = $pdo->prepare(
        'INSERT IGNORE INTO enrollments (student_id, subject_id, academic_year) VALUES (:sid, :sjid, :ay)'
    );
    $added = 0;
    foreach ($pdo->query('SELECT id FROM students ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $sid) {
        foreach ($subjectIds as $sjid) {
            $ins->execute(['sid' => $sid, 'sjid' => $sjid, 'ay' => $academicYear]);
            $added += $ins->rowCount();
        }
    }
    $report['enrollments_sync'] = [
        'user'    => 'all students',
        'created' => $added > 0,
        'linked'  => $added > 0 ? "{$added} enrolment rows added" : 'already in sync',
    ];
} else {
    $report['group_bookings'] = [
        'user'    => '—',
        'created' => false,
        'linked'  => 'skipped (no classes or no subjects exist yet)',
    ];
}

// ---------------------------------------------------------------------
// 5. PARENT — linked to parents row AND to the demo student as child.
// ---------------------------------------------------------------------
[$uid, $created] = upsertUser($users, 'demo.parent', 'parent', 'Chan Demo (Parent)', 'chan.parent@school.local');
$stmt = $pdo->prepare('SELECT id FROM parents WHERE full_name = :fn LIMIT 1');
$stmt->execute(['fn' => 'Chan Demo (Parent)']);
$parentId = $stmt->fetchColumn();
if (!$parentId) {
    $pdo->prepare('INSERT INTO parents (full_name, phone) VALUES ("Chan Demo (Parent)", "012-000-003")')->execute();
    $parentId = (int) $pdo->lastInsertId();
}
(new ParentModel($pdo))->linkUser((int) $parentId, $uid);
// Parent can see exactly one child: the demo student (server-side scoping test).
(new ParentModel($pdo))->syncChildren((int) $parentId, [(int) $studentId]);
$report['parent'] = ['user' => 'demo.parent', 'created' => $created, 'linked' => "parents #{$parentId} → child students #{$studentId}"];

// ---------------------------------------------------------------------
// 6. WORKER — linked to a workers row (employee_id convention).
// ---------------------------------------------------------------------
[$uid, $created] = upsertUser($users, 'demo.worker', 'worker', 'Van Demo (Staff)', 'van.worker@school.local');
$stmt = $pdo->prepare('SELECT id FROM workers WHERE employee_id = :eid LIMIT 1');
$stmt->execute(['eid' => 'DEM-WRK-01']);
$workerId = $stmt->fetchColumn();
if (!$workerId) {
    $pdo->prepare(
        'INSERT INTO workers (employee_id, full_name, email, phone, department, designation, status)
         VALUES ("DEM-WRK-01", "Van Demo (Staff)", "van.worker@school.local", "012-000-004", "Administration", "Office Assistant", "active")'
    )->execute();
    $workerId = (int) $pdo->lastInsertId();
}
(new Worker($pdo))->linkUser((int) $workerId, $uid);
$report['worker'] = ['user' => 'demo.worker', 'created' => $created, 'linked' => "workers #{$workerId}"];

// ---------------------------------------------------------------------
// 7. INVESTOR — read-only stakeholder, no person record.
// ---------------------------------------------------------------------
[$uid, $created] = upsertUser($users, 'demo.investor', 'investor', 'Nita Demo (Investor)', 'nita.investor@school.local');
$report['investor'] = ['user' => 'demo.investor', 'created' => $created, 'linked' => '— (read-only stakeholder)'];

// ---------------------------------------------------------------------
// Report: credentials + the live permission matrix straight from RBAC.
// ---------------------------------------------------------------------
echo "Demo accounts (password for ALL demo accounts: " . DEMO_PASSWORD . ")\n";
echo str_repeat('-', 100) . "\n";
printf("%-11s %-15s %-9s %s\n", 'ROLE', 'USERNAME', 'STATUS', 'LINKED RECORD');
echo str_repeat('-', 100) . "\n";
foreach ($report as $role => $row) {
    printf("%-11s %-15s %-9s %s\n", $role, $row['user'], $row['created'] ? 'CREATED' : 'exists', $row['linked']);
}
echo str_repeat('-', 100) . "\n";
echo "Note: 'admin' keeps its original password (default install: admin / admin123).\n\n";

echo "Permission matrix (live from roles / role_permissions tables):\n";
foreach ($rbac->matrix() as $roleSlug => $modules) {
    echo '  ' . str_pad($roleSlug, 10) . ' => ' . implode(', ', $modules) . "\n";
}
echo "\nDone. Log in at http://localhost:8000/ and try each account.\n";

