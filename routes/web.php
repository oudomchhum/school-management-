<?php
/**
 * routes/web.php — CANONICAL WEB ROUTE TABLE.
 *
 * Every browser-facing action of the application in one place, using the
 * convention documented in docs/ROUTES_API.md:
 *
 *     'METHOD /path' => ['App\Controllers\XController', 'method'],
 *
 * The app itself is page-based: each URL is a file in public/ that wires the
 * listed controller to its view (see MODULES.md for per-page behaviour).
 * This file is the machine-readable map of those pages — the single source of
 * truth for tooling, tests and any future clean-URL/API layer.
 *
 * Clean URLs (e.g. /students instead of /students.php) are served by the
 * optional front controller public/router.php together with routes map below.
 */

use App\Controllers\AttendanceController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\BackupController;
use App\Controllers\BookController;
use App\Controllers\ClassController;
use App\Controllers\EnrollmentController;
use App\Controllers\FeeController;
use App\Controllers\GradeController;
use App\Controllers\InvestorController;
use App\Controllers\NotificationController;
use App\Controllers\ParentController;
use App\Controllers\ReportController;
use App\Controllers\ScheduleController;
use App\Controllers\SchoolPaymentController;
use App\Controllers\StudentController;
use App\Controllers\SubjectController;
use App\Controllers\TeacherController;
use App\Controllers\TeacherPaymentController;
use App\Controllers\TransferController;
use App\Controllers\UserController;
use App\Controllers\WorkerController;

return [

    // ------------------------------------------------------------------
    // Authentication & profile
    // ------------------------------------------------------------------
    ['GET',  '/',                              [AuthController::class, 'entry']],        // index.php → dashboard or login
    ['POST', '/login',                         [AuthController::class, 'login']],        // by username or email; audits outcome
    ['GET',  '/logout',                        [AuthController::class, 'logout']],       // destroys session
    ['POST', '/profile/password',              [AuthController::class, 'changePassword']],

    // ------------------------------------------------------------------
    // Users & roles
    // ------------------------------------------------------------------
    ['GET',  '/users',                         [UserController::class, 'index']],
    ['POST', '/users/store',                   [UserController::class, 'store']],        // bcrypts password
    ['POST', '/users/update',                  [UserController::class, 'update']],       // role, active flag
    ['POST', '/users/password',                [UserController::class, 'updatePassword']],
    ['POST', '/users/unlock',                  [UserController::class, 'unlockAccount']],
    ['POST', '/users/delete',                  [UserController::class, 'destroy']],      // refuses to delete admin

    // ------------------------------------------------------------------
    // People
    // ------------------------------------------------------------------
    ['GET',  '/students',                      [StudentController::class, 'index']],
    ['POST', '/students/store',                [StudentController::class, 'store']],
    ['POST', '/students/import',               [StudentController::class, 'importCsv']],
    ['POST', '/students/update',               [StudentController::class, 'update']],
    ['POST', '/students/delete',               [StudentController::class, 'destroy']],
    ['POST', '/students/accounts',             [StudentController::class, 'generateAccount']],
    ['GET',  '/teachers',                      [TeacherController::class, 'index']],
    ['POST', '/teachers/store',                [TeacherController::class, 'store']],
    ['POST', '/teachers/update',               [TeacherController::class, 'update']],
    ['POST', '/teachers/delete',               [TeacherController::class, 'destroy']],
    ['GET',  '/workers',                       [WorkerController::class, 'index']],
    ['POST', '/workers/store',                 [WorkerController::class, 'store']],
    ['POST', '/workers/update',                [WorkerController::class, 'update']],
    ['POST', '/workers/delete',                [WorkerController::class, 'destroy']],
    ['GET',  '/parents',                       [ParentController::class, 'index']],
    ['POST', '/parents/store',                 [ParentController::class, 'store']],
    ['POST', '/parents/update',                [ParentController::class, 'update']],
    ['POST', '/parents/delete',                [ParentController::class, 'destroy']],

    // ------------------------------------------------------------------
    // Academic: classes, subjects, enrollments, timetable
    // ------------------------------------------------------------------
    ['GET',  '/classes',                       [ClassController::class, 'index']],
    ['POST', '/classes/store',                 [ClassController::class, 'store']],
    ['POST', '/classes/update',                [ClassController::class, 'update']],
    ['POST', '/classes/delete',                [ClassController::class, 'destroy']],
    ['GET',  '/subjects',                      [SubjectController::class, 'index']],
    ['POST', '/subjects/store',                [SubjectController::class, 'store']],
    ['POST', '/subjects/update',               [SubjectController::class, 'update']],
    ['POST', '/subjects/delete',               [SubjectController::class, 'destroy']],
    ['GET',  '/enrollments',                   [EnrollmentController::class, 'index']],
    ['POST', '/enrollments/store',             [EnrollmentController::class, 'store']],
    ['POST', '/enrollments/status',            [EnrollmentController::class, 'updateStatus']],
    ['POST', '/enrollments/delete',            [EnrollmentController::class, 'destroy']],
    ['GET',  '/schedules',                     [ScheduleController::class, 'index']],     // weekly timetable
    ['GET',  '/schedules/teacher/{id}',        [ScheduleController::class, 'forTeacher']],
    ['POST', '/schedules/store',               [ScheduleController::class, 'store']],
    ['POST', '/schedules/update',              [ScheduleController::class, 'update']],
    ['POST', '/schedules/delete',              [ScheduleController::class, 'destroy']],

    // Attendance & grades
    ['GET',  '/attendance',                    [AttendanceController::class, 'recent']], // register overview
    ['GET',  '/attendance/sheet',              [AttendanceController::class, 'sheet']],  // roster for subject+date
    ['POST', '/attendance/save',               [AttendanceController::class, 'saveSheet']],
    ['GET',  '/grades',                        [GradeController::class, 'forSubject']],
    ['POST', '/grades/store',                  [GradeController::class, 'store']],
    ['POST', '/grades/update',                 [GradeController::class, 'update']],
    ['POST', '/grades/delete',                 [GradeController::class, 'destroy']],

    // ------------------------------------------------------------------
    // Reports & printables
    // ------------------------------------------------------------------
    ['GET',  '/reports',                       [ReportController::class, 'index']],
    ['GET',  '/reports/attendance',            [ReportController::class, 'attendanceSummary']],
    ['GET',  '/reports/grades',                [ReportController::class, 'gradeSummary']],
    ['GET',  '/reports/report-card',           [ReportController::class, 'reportCard']],
    ['GET',  '/reports/export',                [ReportController::class, 'export']],     // CSV downloads
    ['GET',  '/investor-report',               [InvestorController::class, 'report']],

    // ------------------------------------------------------------------
    // Fees & payments
    // ------------------------------------------------------------------
    ['GET',  '/fees',                          [FeeController::class, 'family']],
    ['POST', '/fees/structures',               [FeeController::class, 'storeStructure']],
    ['POST', '/fees/structures/retire',        [FeeController::class, 'deactivateStructure']],
    ['POST', '/fees/invoices/generate',        [FeeController::class, 'generateInvoices']],
    ['POST', '/fees/payments',                 [FeeController::class, 'storePayment']],
    ['POST', '/fees/discounts',                [FeeController::class, 'storeDiscount']],
    ['POST', '/fees/discounts/delete',         [FeeController::class, 'destroyDiscount']],
    ['POST', '/fees/reminders',                [FeeController::class, 'sendReminders']],
    ['GET',  '/receipt-print',                 [FeeController::class, 'receiptPrint']],
    ['GET',  '/books',                         [BookController::class, 'index']],
    ['POST', '/books/store',                   [BookController::class, 'store']],
    ['POST', '/books/update',                  [BookController::class, 'update']],
    ['POST', '/books/delete',                  [BookController::class, 'destroy']],
    ['POST', '/books/sell',                    [BookController::class, 'sell']],
    ['GET',  '/teacher-payments',              [TeacherPaymentController::class, 'index']],
    ['POST', '/teacher-payments/store',        [TeacherPaymentController::class, 'store']],
    ['POST', '/teacher-payments/update',       [TeacherPaymentController::class, 'update']],
    ['POST', '/teacher-payments/delete',       [TeacherPaymentController::class, 'destroy']],
    ['GET',  '/school-payments',               [SchoolPaymentController::class, 'index']],
    ['POST', '/school-payments/store',         [SchoolPaymentController::class, 'store']],
    ['POST', '/school-payments/refund',        [SchoolPaymentController::class, 'reverse']],
    ['GET',  '/school-receipt-print',          [SchoolPaymentController::class, 'receiptPrint']],
    ['GET',  '/transfers',                     [TransferController::class, 'index']],
    ['POST', '/transfers/store',               [TransferController::class, 'store']],
    ['POST', '/transfers/update',              [TransferController::class, 'update']],
    ['POST', '/transfers/status',              [TransferController::class, 'setStatus']],
    ['POST', '/transfers/delete',              [TransferController::class, 'destroy']],

    // ------------------------------------------------------------------
    // Notifications
    // ------------------------------------------------------------------
    ['GET',  '/notifications',                 [NotificationController::class, 'inbox']],
    ['POST', '/notifications/send',            [NotificationController::class, 'send']],   // user:<id> | role:<role>
    ['POST', '/notifications/read',            [NotificationController::class, 'markRead']],
    ['POST', '/notifications/read-all',        [NotificationController::class, 'markAllRead']],
    ['POST', '/notifications/delete',          [NotificationController::class, 'destroy']],

    // ------------------------------------------------------------------
    // Audit & backup (admin)
    // ------------------------------------------------------------------
    ['GET',  '/audit',                         [AuditController::class, 'index']],
    ['GET',  '/backup',                        [BackupController::class, 'index']],
    ['POST', '/backup/create',                 [BackupController::class, 'create']],
    ['GET',  '/backup/download',               [BackupController::class, 'download']],
    ['POST', '/backup/delete',                 [BackupController::class, 'destroy']],
];
