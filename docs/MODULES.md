# Module Reference

Every module of the School Management System: its purpose, who can access it,
the pages/controllers/models that implement it, and the flows behind it.

Module keys (**bold**) are the strings passed to
`PermissionMiddleware::handle(<module>)` and the `permissions.module_key`
rows in the database (migration 018; `config/permissions.php` is the seed
and fallback).

## Roles & the permission matrix

Roles and grants live in the **database** (`roles`, `permissions`,
`role_permissions`, seeded by migration 018) and are read through
`App\Services\RbacService`. Admins edit them live on Users & Roles →
"Roles & permissions". The table below mirrors the seed:

| Role | Label used in the UI |
|------|----------------------|
| admin | Administrator |
| registrar | Academic Registrar |
| teacher | Teacher |
| student | Student |
| parent | Parent / Guardian |
| worker | Non-teaching Staff |
| investor | Investor |

Module grants (`'*'` for admin = everything):

| Role | Modules |
|------|---------|
| **admin** | `*` (all) |
| **registrar** | dashboard, students, teachers, workers, parents, classes, subjects, enrollments, schedules, attendance, staff_attendance, grades, reports, fees, books, teacher_payments, school_payments, transfers, notifications, users, profile, investor_report, sms_logs |
| **teacher** | dashboard, classes (read-only), subjects (read-only), enrollments (read-only), schedules (own, read-only), attendance, grades, reports, notifications, profile |
| **student** | dashboard, attendance (own), grades (own), reports (own), fees (own), school_payments (own), notifications, profile |
| **parent** | dashboard, attendance (children), grades (children), reports (children), fees (children), school_payments (children), notifications, profile |
| **worker** | dashboard, notifications, profile |
| **investor** | dashboard, reports, investor_report, notifications, profile |

> `audit`, `backup` and `settings` are admin-only in practice (no other role
> grants them). Teachers get *read-only* classes/subjects/enrollments and
> mark-entry only for subjects/classes assigned to them - that scoping is
> enforced in the service/model layer, not just the sidebar.

## Modules

### 1. Authentication (`login.php`, `logout.php`)

- **Files:** `public/login.php`, `public/logout.php`; `App\Services\AuthService`,
  `app/Middleware/AuthMiddleware.php`.
- **Flow:** username-or-email + password -> `password_verify` against the bcrypt
  hash -> inactive accounts blocked -> `session_regenerate_id(true)` ->
  session vars (`user_id`, `username`, `role`, `full_name`) -> `last_login_at`
  updated -> audit `login` / `login_failed` / `login_blocked`.
- **Session cookie:** name `sms_session`, `httponly`, `SameSite=Lax`
  (bootstrap.php). HTTPS is intentionally not forced (LAN testing over HTTP).
- **Each protected page** calls `(new PermissionMiddleware(auth()))->handle(<module>)`,
  which checks both the session and the module grant.

### 2. Profile (`profile.php`)

- **Module key:** profile (all roles).
- Shows identity, the linked student/teacher record (if any), and a
  self-service password change that requires the **current** password, a
  confirm match and writes a fresh bcrypt hash. Everyone can reach this page -
  students use it to change the generated default password.

### 3. Dashboard (`dashboard.php`)

Role-focused landing page after login:

| Role | Content |
|------|---------|
| admin / registrar | Headline counts (students/teachers/workers, today's attendance), a 14-day attendance trend chart, "today's absentees" alert list, recent activity |
| teacher | Their subjects with one-click register/grade links, recent attendance entries they recorded |
| student | Welcome hero, "have I paid?" banner, attendance rate, overall average, latest grades, recent attendance |
| parent | Per-child cards: attendance rate, overall grade, paid/not-paid badge, quick links |
| worker | Latest notices |

Students with an outstanding balance see a "**!**" badge on the **Fees &
Payments** sidebar item on every page (layout).

### 4. People: Students, Teachers, Workers, Parents

**Files (per entity):** `public/students.php | teachers.php | workers.php |
parents.php`; controllers `StudentController | TeacherController | WorkerController |
ParentController`; models `Student | Teacher | Worker | ParentModel`; plus
`app/Services/AccountService.php`.

Common abilities for each:
- **CRUD + search.** Students: text search + pagination (15/page) across
  name / reg number / course, status filter, CSV **import**, **export** and a
  downloadable **template** (`StudentController::CSV_HEADERS`). Teachers:
  search across staff number / name / email / phone / dept / specialization +
  status + has/no-login filter. Workers: search + status. Parents: search by
  name, phone or child name / reg number + has/no-login filter.
- **Linked login accounts** (`AccountService`):
  - *Student:* username = `reg_number` (lowercased), default password = same,
    email falls back to `<number>@school.local`.
  - *Teacher:* username = `staff_number`, default password = same.
  - *Parent:* username = slug from the name (`firstname.lastname`, deduped
    with `-2`, `-3`, ...), default password = username.
  - One-click per record, plus **bulk generation** for every active student or
    teacher without an account. Account generation is audited
    (`action=create, entity=account`).

**Parents & guardians** additionally support **child linking** (checkboxes);
`ParentModel::syncChildren()` replaces the link set, and `parentsOf($studentId)`
is the reverse lookup used for absence / low-attendance / fee notices.

### 5. Academic: Classes, Subjects, Enrollments

**Files:** `public/classes.php | subjects.php | enrollments.php`; controllers
`ClassController | SubjectController | EnrollmentController`; models
`ClassModel | Subject | Enrollment`.

- **Classes** - code (unique), name, description, class teacher
  (`classes.teacher_id`), active/inactive.
- **Subjects** - code, name, class, teacher, credits, active/inactive; and
  `academicYears()` for dropdowns (enrollments' distinct years + the current
  calendar-year pair).
- **Enrollments** - student + subject + year, status enrolled/dropped/completed;
  the UNIQUE key makes duplicates a caught `23000` (`EnrollmentController`).

Teachers see **read-only** lists restricted to their own scope:
`ClassModel::allForTeacher()`, `Subject::allForTeacher()`, and enrollments for
their subjects.

### 6. Attendance (`attendance.php`)

- **Module key:** attendance.
- **Roles:** admin/registrar (any subject), teacher (their subjects),
  student/parent (own/children history).
- **Flow (bulk sheet):** pick subject + date + academic year -> roster of
  enrolled students merged with any existing marks -> `save_sheet` upserts one
  row per student (status present/absent/late/excused + remark) - the UNIQUE
  key makes re-saving idempotent.
- **Automatic notifications after a save:**
  - `NotificationService::notifyAbsent()` - "You were marked absent" to the
    student's account + an absence notice to linked parents, and - when SMS is
    enabled - an SMS to the student/parents with a phone on file.
  - `notifyLowAttendance()` - once a student has >= 5 recorded marks and an
    attendance rate < 75%, notifies all admins + the student's parents
    (deduped to every 7 days per title).
- **Data:** `Attendance::mark()` ON DUPLICATE KEY UPDATE; summaries in
  `summary()`, `studentRate()`, `trend()`, `absentToday()`, `recentBy()`.
### 7. Grades (`grades.php`)

- **Module key:** grades.
- **Roles:** student (own), teacher (mark sheet for own subjects), admin/registrar (any).
- **Flow:** pick subject + term -> enrolled students + existing marks ->
  `store`/`update`/`delete` per row (score validated 0..max; max > 0).
- **Grade scale** (`GradeService`): A >= 90, B >= 80, C >= 70, D >= 60, E >= 50,
  F < 50; pass = >= 50. Used by grades, reports and report cards.
- Each save/update notifies the student with the letter (`notifyGrade`).

### 8. Reports (`reports.php`, `report_card_print.php`, `receipt_print.php`)

- **Module key:** reports (receipt print uses fees).
- **Roles:** student (own data), parent (children), teacher (own subjects),
  admin/registrar (everything).
- **Views:**
  - *Attendance summary* per student (filter by subject / date window).
  - *Grade summary* per student+subject (filter by subject / term) with
    letter derived from the percentage.
  - *Per-student report card* - attendance totals + per-term subjects with
    weighted averages (credits), letters, class-teacher remark and signature
    lines; **standalone printable page** (`report_card_print.php`).
  - *CSV exports* via `?export=attendance|grades` (plus a students list export
    on students.php). Downloads are audited (`export`).
- **Report cards:** admins/registrars/teachers can save a remark per
  student+term (`report_remarks`); teachers only for their own students.

### 9. Fees & Payments (`fees.php`)

- **Module key:** fees. The bursar's office + the family view.
- **Roles:** admin/registrar (full), student (own invoices/payments/receipts),
  parent (same per child - child picker).
- **Building blocks (`FeeService` + models):**
  - *Structures*: catalogue of fee items per class/year/term (class-specific
    or school-wide when `class_id` is NULL). "Delete" is a soft `is_active = 0`.
  - *Discounts*: per student per year, optionally per term; percent or flat
    amount; kinds sibling/scholarship/staff_child/other.
  - *Invoice generation*: for a class + year + term -> one invoice per active
    student, items copied from applicable structures, discounts applied as
    visible **negative line items** (capped so they never exceed the subtotal);
    existing invoices for the same year+term are skipped.
  - *Payments / refunds*: append-only ledger; paying first inserts the row,
    back-fills the receipt serial `R-000123`, and notifies the student and
    linked parents. Refunds are separate rows (never edits/deletes).
  - *Reminders*: for every outstanding invoice in a year/term, notify the
    student + parents with login accounts, at most once per 7 days per title.
- **Office screens:** invoice listing (year/term/class filters), defaulter
  report (with parent phone numbers), daily collections per method, term
  collection summary per class, and a student fee-position table.
- **Receipts:** `receipt_print.php` - standalone printable receipt; staff/account,
  student (own), parent (children); reprints always allowed and carry the
  receipt serial.

### 10. Book Store (`books.php`)

- **Module key:** books. **Roles:** admin/registrar.
- **Files:** `BookController`, models `Book`, `BookSale`.
- **Flows:**
  - Catalogue CRUD with live stock, purchase/sale prices, active flag.
  - **Selling** is transactional: `SELECT ... FOR UPDATE` -> check quantity ->
    insert sale -> back-fill receipt `B-000123` ->
    `UPDATE books SET quantity = quantity - n` (stock can never go negative).
  - Headline stats: stock value, revenue, today's revenue, low-stock
    call-outs (<= 5 copies).

### 11. Teacher Payments (`teacher_payments.php`)

- **Module key:** teacher_payments. Payroll ledger.
- **Roles:** admin/registrar.
- Per-teacher per-period rows (`2026-08` or `2026/2027 - Term 1`), method,
  reference, paid-at; totals (count, sum, this-month, distinct teachers paid)
  and editable history.
### 12. School Payments (`school_payments.php`)

- **Module key:** school_payments. **Roles:** admin/registrar (full),
  student (own, read-only), parent (children, read-only).
- **Files:** `SchoolPaymentController`, model `SchoolPayment`, page
  `school_payments.php`, receipt `school_receipt_print.php`.
- A **flexible, non-fee money ledger**: collect money from a student for any
  purpose the school offers that is *not* part of the fee invoice system —
  e.g. `purpose = "Computer Science course"`, `term = "Term 1"`,
  `amount = 400.00` → receipt `S-000001`.
- **Append-only ledger** (same contract as `fee_payments`): recording a
  payment inserts a row and back-fills the serial `S-%06d`; a refund is a
  new `type='refund'` row (reference `REFUND-<id>`), never an edit/delete.
- Fields: student, purpose, academic year + term, amount, method, reference,
  paid-at, note, recorded-by. Totals: collected this month / overall,
  students paid, record count.
- **Receipts:** `school_receipt_print.php` — standalone printable receipt with
  the same role scoping as fee receipts (office any, student own, parent children).
### 13. Transfers (`transfers.php`)

- **Module key:** transfers. **Roles:** admin/registrar.
- Records **internal** (class change: from_class -> to_class), **incoming**
  (from another school -> to_class) and **outgoing** (from_class -> next school)
  movements with reason, date and transfer-certificate number.
- **Workflow:** pending -> completed/cancelled. **Completing an internal or
  incoming transfer moves the student to the new class in the same
  transaction** (`Transfer::setStatus()`).

### 14. Notifications (`notifications.php`)

- **Module key:** notifications (everyone).
- **Files:** `NotificationController`, model `Notification`, service `NotificationService`.
- Inbox combines direct rows (`recipient_id`) and role broadcasts
  (`recipient_role`); unread badge in the sidebar; mark-read / mark-all-read /
  delete (own inbox only).
- Sending (admin/registrar): target either `user:<id>` or `role:<role>` (a
  **fan-out** that materialises one real row per active user so per-user unread
  counts work).
- **SMS option:** `NotificationController::send(..., $sendSms)` resolves the
  recipient's phone from the role-linked record and hands it to `SmsService`.
- **Automatic notifications (module-generated):** absence notices,
  low-attendance warnings, grade recorded/updated, fee payment/refund advice,
  fee reminders - all via `NotificationService`.

### 15. SMS Service

- **Config:** `config/sms.php` - master `enabled` switch + driver:
  - `log` (default, zero config): every message goes to `storage/logs/sms.log`
    so you can review what *would* be sent.
  - `twilio` and `africastalking`: real delivery via cURL REST.
- **`SmsService::send()`** normalises the number (E.164-ish, strips local
  leading 0, rejects implausible lengths) and returns
  `['success', 'driver', 'to', 'provider_id', 'label']` so callers can show
  and audit the outcome.
- Triggered by: absence notices and notification sends with "Also send as SMS".
- When disabled, messages are marked `SKIPPED (SMS disabled in config)` and
  still logged - nothing is silently dropped.

### 16. Users & Roles (`users.php`)

- **Module key:** users. **Roles:** admin (registrar also granted).
- Create/update/delete accounts, assign roles (role labels from
  `PermissionMiddleware::roles()`), activate/deactivate, reset passwords.
- `UserController::destroy` **refuses to delete the `admin` seed account**.
- The default admin (admin/admin123) should get a new password in *My Profile*
  or via this page right after first login.

### 17. Audit Log (`audit.php`)

- **Module key:** audit (admin only in practice).
- Append-only trail written exclusively through `AuditService::log()` /
  `crud()` - never UPDATE/DELETE. Every record stores user (denormalised
  username), action, entity(+id), details (<= 2000 chars), IP and user agent.
- **What gets logged:** logins (success/failed/blocked), logout, all CRUD,
  account generation, attendance sheet saves, grade saves/updates,
  notifications (sent, read-all), SMS dispatch outcomes, CSV exports/imports,
  backup create/download/delete, denied-access attempts.
- Reader: filterable by action / entity / username / date range.

### 18. Backups (`backup.php`, `scripts/backup.php`)

- **Module key:** backup (admin only).
- `BackupService` produces **full logical dumps with pure PDO** - no
  mysqldump, no shell (Windows + shared-hosting friendly): `SHOW CREATE TABLE`
  per table + chunked INSERTs (200 rows/flush), wrapped in
  `FOREIGN_KEY_CHECKS=0`.
- Files go to `storage/backups/backup_YYYYmmdd_HHMMSS.sql`; retention keeps
  the **newest 10**; filenames are validated against traversal; HTTP access is
  denied by `.htaccess`.
- UI: create / download / delete (all audited).
- CLI: `php scripts/backup.php` (exit 0 on success, 1 on failure) for cron /
  Windows Task Scheduler.

### 19. Parents & guardians portal

Parents log in with their generated account and see **read-only** views for
each linked child (child picker per page):
- dashboard cards (attendance rate, overall grade, fee badge),
- attendance history, grades, report card and fee invoices/receipts,
- automatic absence / low-attendance notices and fee reminders.

Everything is server-side scoped: a parent can only ever reach children linked
in `parent_student` (the page checks the `child` GET parameter against the
linked child ids before serving data).

### 20. Timetable (`schedules.php`)

- **Module key:** schedules. **Roles:** admin/registrar (full CRUD), teacher
  (read-only view of their own slots).
- **Files:** `public/schedules.php`; `ScheduleController`, model `Schedule`,
  table `teacher_schedules` (migration 017, renamed from `timetable_slots`
  by migration 020; rooms catalogue linked via `room_id`).
- A **slot** = teacher + weekday (1=Monday…7=Sunday) + start/end time + room,
  with optional subject and class context, plus an active/inactive flag.
  Slots are teacher-centric: the timetable answers "who is teaching when,
  where".
- **Integrity:** UNIQUE key `(teacher_id, day_of_week, start_time)` blocks
  booking one teacher twice at the same weekday/start time (caught as
  SQLSTATE 23000, like enrollments); FKs cascade on teacher/subject delete
  and keep slots alive when a class disappears (SET NULL).
- **View:** weekly grid grouped by day with time/teacher/subject/class/room;
  teachers only ever see their own slots.
- Every store/update/delete is audited (`entity=schedule`).

### 21. Staff Attendance (`staff_attendance.php`)

- **Module key:** staff_attendance. **Roles:** admin/registrar.
- **Files:** `public/staff_attendance.php`; model `StaffAttendance`; tables
  `teacher_attendance` / `worker_attendance` (migration 021).
- Daily check-in/out for teachers and non-teaching workers: one upsert per
  person per day (`UNIQUE(person, att_date)`), status present/absent/late/
  excused/leave plus times and remarks.

### 22. SMS Log (`sms_logs.php`)

- **Module key:** sms_logs. **Roles:** admin/registrar.
- **Files:** `public/sms_logs.php`; `SmsService` writes every attempt to the
  `sms_logs` table (migration 024) with status sent/failed/skipped,
  provider reference and error; `storage/logs/sms.log` remains a file mirror.
- Filterable latest-100 view plus sent/failed/skipped counters.

### 23. System Settings (`settings.php`)

- **Module key:** settings. **Roles:** admin.
- **Files:** `public/settings.php`; model `Setting`; table
  `system_settings` (migration 024).
- Whitelisted keys (school name/currency, session timeout, thresholds) are
  stored in the DB and override `config/school.php` / `config/app.php`;
  empty value = fall back to the file default.
