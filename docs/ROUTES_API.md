# Routes & Pages Reference

The app is a page-based PHP application: each URL *is a file* in `public/`
(`students.php`, `fees.php`, …). The live route tables live in `routes/`:
`web.php` is the canonical `[Controller, method]` map of every page action,
and `api.php` holds the same contract for the future `/api` JSON layer.
This document **is** the human-readable version of those tables.

Extension-less clean URLs (`/students`, `/fees`, …) are served by the
optional front controller `public/router.php`; start it with:

```
php -S 0.0.0.0:8000 -t public public/router.php
```

Plain `*.php` URLs keep working unchanged alongside the clean ones.

The convention used below:

```php
'METHOD /path' => ['App\Controllers\XController', 'method'],
```

## Pages → behaviour map

| URL (file) | Module | Roles (per config/permissions.php) | POST actions handled |
|------------|--------|-------------------------------------|----------------------|
| `/` (index.php) | — | anyone | redirects to dashboard or login |
| `/login.php` | — | guest only | username + password → `AuthService::login` |
| `/logout.php` | — | logged in | `AuthService::logout` → redirect |
| `/dashboard.php` | dashboard | all roles (role-specific views) | — |
| `/profile.php` | profile | all roles | `action=change_password` (verifies current, bcrypt new) |
| `/students.php` | students | admin, registrar | store / update / delete / generate_account / generate_all_accounts / import CSV |
| `/teachers.php` | teachers | admin, registrar | store / update / delete / generate_account / bulk account |
| `/workers.php` | workers | admin, registrar | store / update / delete |
| `/parents.php` | parents | admin, registrar | store / update / delete / generate_account |
| `/classes.php` | classes | admin, registrar (teachers read-only) | store / update / delete |
| `/subjects.php` | subjects | admin, registrar (teachers read-only) | store / update / delete |
| `/enrollments.php` | enrollments | admin, registrar (teachers read-only) | store / update_status / delete |
| `/schedules.php` | schedules (timetable) | admin, registrar; teacher read-only (own slots) | store / update / delete |
| `/attendance.php` | attendance | admin/registrar/teacher/student/parent | save_sheet (creates an `attendance_sessions` row, migration 021) |
| `/staff_attendance.php` | staff_attendance | admin, registrar | mark_staff (teacher/worker daily check-in/out) |
| `/grades.php` | grades | admin/registrar/teacher/student | store / update / delete (store links to `assessments` + `enrollments`) |
| `/fees.php` | fees | admin, registrar, student (own), parent (children) | structure store/retire · invoices generate · payment/job · discount store/delete · send_reminders |
| `/books.php` | books | admin, registrar | store / update / delete / sell (multi-item sales → `book_sale_items`, stock → `book_stock`) |
| `/teacher_payments.php` | teacher_payments | admin, registrar | store / update / delete |
| `/school_payments.php` | school_payments | admin, registrar, student (own), parent (children) | store / reverse (refund) |
| `/transfers.php` | transfers | admin, registrar | store / update / set_status / delete |
| `/reports.php` | reports | admin/registrar/teacher/student/parent | CSV exports (`?export=…`) |
| `/report_card_print.php` | reports | per role scoping | remark save |
| `/receipt_print.php` | fees | per role scoping | — (GET print) |
| `/school_receipt_print.php` | school_payments | per role scoping | — (GET print) |
| `/notifications.php` | notifications | all roles | send / read / read-all / delete |
| `/users.php` | users | admin, registrar | store / update / password / delete / unlock / grant / revoke (RBAC matrix) |
| `/sms_logs.php` | sms_logs | admin, registrar | — (filter viewer) |
| `/settings.php` | settings | admin | save (whitelisted `system_settings` keys) |
| `/audit.php` | audit | admin | — (filter viewer) |
| `/backup.php` | backup | admin | create / delete (`GET download`) |

> Teachers get read-only lists on classes/subjects/enrollments and full
> mark-entry on attendance/grades only for **their** subjects.
> Parent/student views are always scoped to the account holder
> (implemented in the page + model, not just hidden in the UI).

## Canonical route table

### Authentication
| Route | Controller method | Notes |
|-------|-------------------|-------|
| `POST /login` | `AuthController::login` | by username or email; audits success/fail/blocked |
| `GET /logout` | `AuthController::logout` | destroys session |

### Users & roles
| Route | Controller method | Notes |
|-------|-------------------|-------|
| `GET /users` | `UserController::index` | all accounts |
| `POST /users/store` | `UserController::store` | bcrypts password |
| `POST /users/update` | `UserController::update` | role, active flag |
| `POST /users/password` | `UserController::updatePassword` | reset by admin |
| `POST /users/unlock` | `UserController::unlockAccount` | clears login lockout |
| `POST /users/delete` | `UserController::destroy` | refuses to delete `admin` |

### People
| Route | Controller method |
|-------|-------------------|
| `GET /students` · `POST /students/store` · `POST /students/update` · `POST /students/delete` | `StudentController::index/store/update/destroy` |
| `GET /teachers` · `POST /teachers/store` · `POST /teachers/update` · `POST /teachers/delete` | `TeacherController::index/store/update/destroy` |
| `GET /workers` · `POST /workers/store` · `POST /workers/update` · `POST /workers/delete` | `WorkerController::index/store/update/destroy` |
| `GET /classes` · `POST /classes/store` · `POST /classes/update` · `POST /classes/delete` | `ClassController::index/store/update/destroy` |

### Academic
| Route | Controller method |
|-------|-------------------|
| `GET /subjects` · `POST /subjects/store` · `POST /subjects/update` · `POST /subjects/delete` | `SubjectController::…` |
| `GET /enrollments` · `POST /enrollments/store` · `POST /enrollments/status` · `POST /enrollments/delete` | `EnrollmentController::index/store/updateStatus/destroy` |
| `GET /schedules` · `GET /schedules/teacher/{id}` | `ScheduleController::index/forTeacher` (weekly timetable) |
| `POST /schedules/store` · `POST /schedules/update` · `POST /schedules/delete` | `ScheduleController::store/update/destroy` (UNIQUE: teacher+day+start) |
| `GET /attendance` | `AttendanceController::recent` |
| `POST /attendance/save` | `AttendanceController::saveSheet` (bulk upsert + auto-notifications) |
| `GET /grades` · `POST /grades/store` · `POST /grades/update` · `POST /grades/delete` | `GradeController::forSubject/store/update/destroy` |

### Reports
| Route | Controller method |
|-------|-------------------|
| `GET /reports/attendance` | `ReportController::attendanceSummary` |
| `GET /reports/grades` | `ReportController::gradeSummary` |
| `GET /reports/report-card` | `ReportController::reportCard` |
| `GET /reports/export` | `ReportService::downloadCsv` |

### Fees & payments
| Route | Controller method |
|-------|-------------------|
| `POST /fees/structures` | `FeeController::storeStructure` |
| `POST /fees/structures/retire` | `FeeController::deactivateStructure` (soft delete) |
| `POST /fees/invoices/generate` | `FeeController::generateInvoices` (per class per year+term) |
| `POST /fees/payments` | `FeeController::storePayment` (payment or refund) |
| `POST /fees/discounts` | `FeeController::storeDiscount` |
| `POST /fees/discounts/delete` | `FeeController::destroyDiscount` |
| `POST /fees/reminders` | `FeeController::sendReminders` (once per student per 7 days) |

### Books & bookstore
| Route | Controller method |
|-------|-------------------|
| `GET /books` · `POST /books/store` · `POST /books/update` · `POST /books/delete` | `BookController::…` |
| `POST /books/sell` | `BookController::sell` (transactional stock decrement) |

### Teacher payments
| Route | Controller method |
|-------|-------------------|
| `GET /teacher-payments` · `POST /teacher-payments/store` · `POST /teacher-payments/update` · `POST /teacher-payments/delete` | `TeacherPaymentController::…` |

### School payments (non-fee money collected from students)
| Route | Controller method |
|-------|-------------------|
| `GET /school-payments` · `POST /school-payments/store` · `POST /school-payments/refund` | `SchoolPaymentController::index/store/reverse` |

### Transfers
| Route | Controller method |
|-------|-------------------|
| `GET /transfers` · `POST /transfers/store` · `POST /transfers/update` · `POST /transfers/status` · `POST /transfers/delete` | `TransferController::index/store/update/setStatus/destroy` |

### Notifications
| Route | Controller method |
|-------|-------------------|
| `GET /notifications` | `NotificationController::inbox` |
| `POST /notifications/send` | `send` — target `user:<id>` or `role:<role>`; optional SMS |
| `POST /notifications/read` | `markRead` |
| `POST /notifications/read-all` | `markAllRead` |
| `POST /notifications/delete` | `destroy` |

### Audit & backup (admin)
| Route | Controller method |
|-------|-------------------|
| `GET /audit` | `AuditController::index` (filters: action/entity/username/from/to) |
| `GET /backup` | `BackupController::index` |
| `POST /backup/create` | `BackupController::create` |
| `GET /backup/download` | `BackupController::download` (filename validated) |
| `POST /backup/delete` | `BackupController::destroy` |

## Notes on inputs & contracts

- Every mutation is a POST with a hidden `csrf_token` (required by
  `csrf_verify()` in bootstrap).
- All forms that mutate data use the `action` field convention:
  `<form action="page.php" method="post"><input type="hidden" name="action"
  value="store">…`.
- Controllers return plain arrays/ids; the page is responsible for rendering
  and redirecting (never returns JSON today).
- Receipt series: fee payments `R-%06d` (row id), book sales `B-%06d`,
  school payments `S-%06d`.
- CSV import (students) expects headers exactly: `reg_number, full_name, email,
  phone, course, year_of_study, academic_year, class_code` (see
  `StudentController::CSV_HEADERS`).
- Default academic year (`FeeService::defaultAcademicYear`) rolls over in
  **September**: Sept–Dec ⇒ `<cur>/<cur+1>`, Jan–Aug ⇒ `<cur-1>/<cur>`.