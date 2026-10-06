<?php
/**
 * routes/api.php — API ROUTE TABLE (JSON endpoints).
 *
 * Mirrors the web routes of routes/web.php as a machine-readable contract for
 * an /api layer, using the same convention:
 *
 *     'METHOD /api/path' => ['App\Controllers\XController', 'method'],
 *
 * Contract notes (see docs/ROUTES_API.md):
 *   - Sessions are cookie-based; every mutation additionally requires the
 *     `csrf_token` field enforced by csrf_verify() in bootstrap.php.
 *   - Module authorization is identical to the pages: PermissionMiddleware
 *     checks config/permissions.php for the module that owns the resource
 *     (e.g. POST /api/students/store requires the "students" module).
 *   - Controllers return plain arrays; an API runner would JSON-encode them.
 */

use App\Controllers\AttendanceController;
use App\Controllers\AuthController;
use App\Controllers\BookController;
use App\Controllers\ClassController;
use App\Controllers\EnrollmentController;
use App\Controllers\FeeController;
use App\Controllers\GradeController;
use App\Controllers\NotificationController;
use App\Controllers\ScheduleController;
use App\Controllers\SchoolPaymentController;
use App\Controllers\StudentController;
use App\Controllers\SubjectController;
use App\Controllers\TeacherPaymentController;
use App\Controllers\TransferController;

return [

    // Authentication
    ['POST', '/api/login',                     [AuthController::class, 'login']],
    ['GET',  '/api/logout',                    [AuthController::class, 'logout']],
    ['GET',  '/api/me',                        [AuthController::class, 'user']],          // session identity

    // People
    ['GET',  '/api/students',                  [StudentController::class, 'index']],
    ['POST', '/api/students/store',            [StudentController::class, 'store']],
    ['POST', '/api/students/update',           [StudentController::class, 'update']],
    ['POST', '/api/students/delete',           [StudentController::class, 'destroy']],

    // Academic
    ['GET',  '/api/classes',                   [ClassController::class, 'index']],
    ['GET',  '/api/subjects',                  [SubjectController::class, 'index']],
    ['GET',  '/api/enrollments',               [EnrollmentController::class, 'index']],
    ['POST', '/api/enrollments/store',         [EnrollmentController::class, 'store']],
    ['GET',  '/api/schedules',                 [ScheduleController::class, 'index']],      // weekly timetable
    ['GET',  '/api/schedules/teacher/{id}',    [ScheduleController::class, 'forTeacher']],
    ['POST', '/api/schedules/store',           [ScheduleController::class, 'store']],
    ['POST', '/api/schedules/update',          [ScheduleController::class, 'update']],
    ['POST', '/api/schedules/delete',          [ScheduleController::class, 'destroy']],
    ['GET',  '/api/attendance/sheet',          [AttendanceController::class, 'sheet']],   // ?subject_id&date&year
    ['POST', '/api/attendance/save',           [AttendanceController::class, 'saveSheet']],
    ['GET',  '/api/grades',                    [GradeController::class, 'forSubject']],
    ['POST', '/api/grades/store',              [GradeController::class, 'store']],
    ['POST', '/api/grades/update',             [GradeController::class, 'update']],
    ['POST', '/api/grades/delete',             [GradeController::class, 'destroy']],

    // Fees & money
    ['GET',  '/api/fees/student/{id}',         [FeeController::class, 'family']],
    ['POST', '/api/fees/payments',             [FeeController::class, 'storePayment']],
    ['POST', '/api/books/sell',                [BookController::class, 'sell']],
    ['POST', '/api/teacher-payments/store',    [TeacherPaymentController::class, 'store']],
    ['GET',  '/api/school-payments',           [SchoolPaymentController::class, 'index']],
    ['POST', '/api/school-payments/refund',    [SchoolPaymentController::class, 'reverse']],
    ['POST', '/api/transfers/store',           [TransferController::class, 'store']],
    ['POST', '/api/transfers/status',          [TransferController::class, 'setStatus']],

    // Notifications
    ['GET',  '/api/notifications',             [NotificationController::class, 'inbox']],
    ['POST', '/api/notifications/send',        [NotificationController::class, 'send']],
    ['POST', '/api/notifications/read-all',    [NotificationController::class, 'markAllRead']],
];
