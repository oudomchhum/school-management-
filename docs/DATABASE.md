# Database Reference

MySQL/MariaDB database `student_management` (charset `utf8mb4`; the running
server may show `utf8mb4_0900_ai_ci` for tables created after an upgrade).
Access is configured in `config/database.php`; the schema lives in
`database/migrations/`.

- **41 tables** on a fresh install (40 app tables + the `migrations`
  tracking table). Installs upgraded from very early versions may still carry
  the dormant, unused `sms_outbox` (migration 016 was removed from the repo),
  in which case they have 42. Schema is created by **29 sequential
  migrations** (000–030; files 015/016 are not in the repo).
- Every table is InnoDB with `utf8mb4`, timestamps
  `created_at`/`updated_at` where noted.
- API (code) never writes denormalised totals: invoice totals/balances are
  always derived at query time.
- `install.php` recreates the DB from the migrations in one command;
  `php scripts/migrate.php` applies pending migrations non-destructively.
- Numbering note: 013/014 were reused at some point and 015/016 were applied
  on some live installs then removed from the repo — migrations therefore
  jump 014 → 017 and the next free number is **031**.

## Migrations

| # | File | Adds |
|---|------|------|
| 000 | `000_migrations_table.sql` | `migrations` table - tracks applied migrations for non-destructive updates. |
| 001 | `001_create_tables.sql` | Core schema: users, teachers, workers, classes, students, subjects, enrollments, attendance, grades, notifications, audit_logs + default `admin` seed. |
| 002 | `002_link_accounts.sql` | `students.user_id`, `teachers.user_id` (unique, FK → users). |
| 003 | `003_parent_portal.sql` | `parent` role, `parents`, `parent_student` (M:N), `report_remarks`. |
| 004 | `004_fees_payments.sql` | `fee_structures`, `fee_discounts`, `fee_invoices`, `fee_invoice_items`, `fee_payments`. |
| 005 | `005_books_teacher_payments_transfers.sql` | `books`, `book_sales`, `teacher_payments`, `transfers`. |
| 006 | `006_worker_accounts.sql` | `workers.user_id` (unique, FK → users) - worker login support. |
| 007 | `007_login_security.sql` | `users.login_failures`, `users.locked_until`, `users.last_failed_login` - brute-force protection. |
| 008 | `008_password_change_requirement.sql` | `users.must_change_password` - forced password change on first login. |
| 009 | `009_teacher_payroll_append_only.sql` | `teacher_payments.type` - makes payroll ledger append-only with reversals. |
| 010 | `010_session_timeout.sql` | `users.last_activity` - idle session timeout (30 min). |
| 011 | `011_school_payments.sql` | `school_payments` - flexible non-fee money ledger (payments/refunds). |
| 012 | `012_investor_role.sql` | `investor` role — `users.role` & `notifications.recipient_role` ENUMs extended (read-only stakeholder). |
| 013 | `013_payment_reference_unique.sql` | UNIQUE `reference` keys on `school_payments` / `teacher_payments` - double-reversal guard for the append-only ledgers. |
| 014 | `014_fee_structure_item_unique.sql` | `fee_structures.class_key` (virtual) + UNIQUE `(academic_year, term, class_key, item_name)` - no duplicate fee items. |
| 015 | `015_scalability_indexes.sql` *(removed from repo; applied on some installs)* | performance indexes. |
| 016 | `016_sms_outbox.sql` *(removed from repo; applied on some installs)* | legacy `sms_outbox` (unused today). |
| 017 | `017_teacher_timetable.sql` | weekly timetable slots (renamed to `teacher_schedules` by 020). |
| 018 | `018_rbac.sql` | RBAC: `roles`, `permissions`, `role_permissions` + `users.role_id` FK, seeded with the full role/module matrix (source of truth moves out of `config/permissions.php`). |
| 019 | `019_academic_calendar.sql` | Academic calendar: `academic_years`, `semesters`, `departments` (+ `teachers.department_id`), `rooms` — all backfilled from existing free-text columns. |
| 020 | `020_teacher_schedules.sql` | Renames `timetable_slots` → `teacher_schedules` + `teacher_schedules.room_id` → `rooms`. |
| 021 | `021_attendance_split.sql` | `attendance_sessions` (register per subject+date) + `attendance.session_id`, plus `teacher_attendance` and `worker_attendance` staff check-in/out ledgers. |
| 022 | `022_assessments.sql` | `assessments` catalogue + `grades.enrollment_id` (grades reference enrollments directly) and `grades.assessment_id`. Legacy text/max columns stay in sync. |
| 023 | `023_book_stock_sales.sql` | `book_stock` append-only stock ledger + `book_sale_items` (itemised receipts); opening balances backfilled. |
| 024 | `024_sms_logs_settings.sql` | `sms_logs` (DB SMS outbox; file log kept as mirror) + `system_settings` editable key/value overlay seeded with defaults. |
| 025 | `025_session_class_slot.sql` | Timetable-driven registers: `attendance_sessions` gains `class_id`, `start_time`/`end_time` (the slot's period) + a `class_key` generated column so one subject can hold a separate register per class per day. |
| 026 | `026_grades_created_at.sql` | `grades.created_at` index — powers monthly "marks entered in" reporting (grades already carried the timestamp from 001). |
| 027 | `027_timetable_integrity.sql` | Stronger timetable links: slots with a subject inherit the subject's home class; `teacher_schedules.academic_year_id` → `academic_years`. |
| 028 | `028_transfer_workflow.sql` | Transfer approval chain: `transfers.status` ENUM gains `approved` (Pending → Approved → Completed/Cancelled) + `approved_by`/`approved_at`. |
| 029 | `029_user_module_grants.sql` | `user_permissions` (user_id, permission_id) — per-user EXTRA module grants beyond the role matrix (e.g. a librarian worker gets `books` without a new role). |
| 030 | `030_sms_controls.sql` | SMS governance seeds: `sms_daily_limit`, `notify_absence_sms`, `notify_low_attendance_sms`, `notify_fees_reminder_sms` in `system_settings`. |

## Relationships at a glance

```
users ──── 1:1 ──► students.user_id   (students)
users ──── 1:1 ──► teachers.user_id   (teachers)
users ──── 1:1 ──► parents.user_id    (parents)
users ──── 1:1 ──► workers.user_id    (workers)
roles  ◄─── n:1 ── users.role_id      roles n──n permissions (role_permissions)

teachers 1───n classes.teacher_id        teachers 1───n subjects.teacher_id
classes  1───n subjects.class_id
classes  1───n students.class_id         students 1───n enrollments
subjects 1───n enrollments               students n──n subjects (via enrollments)

academic_years 1───n semesters           departments 1───n teachers.department_id
rooms 1───n teacher_schedules.room_id    teachers 1───n teacher_schedules

students 1───n attendance                attendance n───1 attendance_sessions
subjects 1───n attendance_sessions       subjects 1───n assessments
enrollments 1───n grades                 assessments 1───n grades
teachers 1───n teacher_attendance        workers 1───n worker_attendance
students 1───n transfers                 students 1───n report_remarks
parents  n───n students (parent_student)

students 1───n fee_invoices              fee_invoices 1───n fee_invoice_items
students 1───n fee_payments              fee_invoices 1───n fee_payments
students 1───n fee_discounts             classes     1───n fee_structures
teachers 1───n teacher_payments
students 1───n school_payments
books    1───n book_stock (ledger)       book_sales 1───n book_sale_items
books    1───n book_sales                students 1───0..n book_sales (optional buyer)

users    1───n notifications (recipient / created_by)
users    1───n audit_logs   (FOREIGN KEY only)
users    1───n sms_logs     (sent_by)
```

## Table reference

### 1. `users`

Login accounts. `role` is the authorization key the middleware + permission
matrix read. Password stored as a **bcrypt** hash only when created through the
model (`User::create` / `AccountService`); the seed hash in 001 is bcrypt cost
12 for `admin123`.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| username | VARCHAR(60) NOT NULL UNIQUE | convention: lowercase reg/staff number, or `firstname.lastname[-#]` for parents |
| email | VARCHAR(120) NOT NULL UNIQUE | fallback is `<username>@school.local` |
| password | VARCHAR(255) NOT NULL | bcrypt |
| role | ENUM('admin','registrar','teacher','student','worker','parent','investor') NOT NULL DEF 'student' | parent (003) & investor (012) added by migrations |
| role_id | INT UNSIGNED NULL (m018) | FK → roles.id ON DELETE SET NULL; kept in step with `role` by the User model |
| full_name | VARCHAR(120) NULL | |
| is_active | TINYINT(1) NOT NULL DEF 1 | inactive accounts cannot log in |
| last_login_at | DATETIME NULL | |
| login_failures | INT UNSIGNED NOT NULL DEF 0 (m007) | tracks failed login attempts for brute-force protection |
| locked_until | DATETIME NULL (m007) | account lockout timestamp after too many failures |
| must_change_password | TINYINT(1) NOT NULL DEF 0 (m008) | forces password change on first login |
| created_at / updated_at | TIMESTAMP | |

### 2. `teachers`

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| user_id | INT UNSIGNED NULL UNIQUE (m002) | FK → users.id ON DELETE SET NULL (login link) |
| staff_number | VARCHAR(40) NOT NULL UNIQUE | |
| full_name | VARCHAR(120) NOT NULL | |
| email | VARCHAR(120) NULL UNIQUE | |
| phone | VARCHAR(20) NULL | used for SMS fallback |
| department / specialization | VARCHAR(100) NULL / VARCHAR(100) NULL | |
| status | ENUM('active','inactive') DEF 'active' | |
| created_at / updated_at | TIMESTAMP | |

### 3. `workers`

Non-teaching staff. **Note:** Login accounts are supported via `user_id`
(migration 006 added account linking, following the same pattern as students/teachers).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| employee_id | VARCHAR(40) NOT NULL UNIQUE | |
| full_name | VARCHAR(120) NOT NULL | |
| email | VARCHAR(120) NULL UNIQUE | |
| phone | VARCHAR(20) NULL | |
| department / designation | VARCHAR(100) NULL | |
| status | ENUM('active','inactive') DEF 'active' | |
| user_id | INT UNSIGNED NULL UNIQUE (m006) | FK → users.id ON DELETE SET NULL (login link) |
### 4. `classes`

`Class` is a reserved word in PHP, hence model name `ClassModel`.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| code | VARCHAR(20) NOT NULL UNIQUE | e.g. `CS-201` |
| name | VARCHAR(120) NOT NULL | |
| description | TEXT NULL | |
| teacher_id | INT UNSIGNED NULL | FK → teachers.id ON DELETE SET NULL (class teacher) |
| status | ENUM('active','inactive') DEF 'active' | |
| created_at / updated_at | TIMESTAMP | |

### 5. `students`

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| user_id | INT UNSIGNED NULL UNIQUE (m002) | FK → users.id ON DELETE SET NULL (login link) |
| reg_number | VARCHAR(40) NOT NULL UNIQUE | |
| full_name | VARCHAR(120) NOT NULL | |
| email | VARCHAR(120) NULL | |
| phone | VARCHAR(20) NULL | used for SMS absence notices |
| course | VARCHAR(100) NULL | |
| year_of_study | VARCHAR(20) NULL | e.g. `Year 2` |
| academic_year | VARCHAR(20) NULL | e.g. `2026/2027` |
| class_id | INT UNSIGNED NULL | FK → classes.id ON DELETE SET NULL |
| status | ENUM('active','inactive','graduated') DEF 'active' | |
| created_at / updated_at | TIMESTAMP | |

### 6. `subjects`

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| code | VARCHAR(20) NOT NULL UNIQUE | e.g. `MTH-101` |
| name | VARCHAR(120) NOT NULL | |
| class_id | INT UNSIGNED NULL | FK → classes.id ON DELETE SET NULL |
| teacher_id | INT UNSIGNED NULL | FK → teachers.id ON DELETE SET NULL |
| credits | TINYINT UNSIGNED NOT NULL DEF 1 | used in weighted report-card averages |
| status | ENUM('active','inactive') DEF 'active' | |
| created_at / updated_at | TIMESTAMP | |

### 7. `enrollments`

Unique `(student_id, subject_id, academic_year)`: one enrollment per student
per subject per year.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| subject_id | INT UNSIGNED NOT NULL | FK → subjects.id ON DELETE CASCADE |
| academic_year | VARCHAR(20) NOT NULL | |
| status | ENUM('enrolled','dropped','completed') DEF 'enrolled' | |
| created_at / updated_at | TIMESTAMP | |

### 8. `attendance`

One row per student+subject+date (`UNIQUE(student_id, subject_id, attendance_date)`),
so re-saving a register upserts (idempotent). `subject_id NULL` = general day
attendance. Since migration 021 every mark also points at its register via
`session_id` (nullable for pre-021 rows).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| session_id | INT UNSIGNED NULL (m021) | FK → attendance_sessions.id ON DELETE SET NULL |
| subject_id | INT UNSIGNED NULL | FK → subjects.id ON DELETE SET NULL |
| attendance_date | DATE NOT NULL | indexed |
| status | ENUM('present','absent','late','excused') DEF 'present' | |
| remarks | VARCHAR(255) NULL | |
| recorded_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |

### 9. `grades`

Since migration 022 a grade references its enrollment directly
(`enrollment_id`) and optionally the assessment definition it scores
(`assessment_id`). The legacy free-text `assessment` label and per-row
`max_score` are kept in sync so report cards and averages work unchanged.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| enrollment_id | INT UNSIGNED NULL (m022) | FK → enrollments.id ON DELETE SET NULL — grades reference enrollments directly |
| assessment_id | INT UNSIGNED NULL (m022) | FK → assessments.id ON DELETE SET NULL |
| subject_id | INT UNSIGNED NOT NULL | FK → subjects.id ON DELETE CASCADE |
| term | VARCHAR(20) NOT NULL | e.g. `2026/2027 - Term 1` |
| assessment | VARCHAR(60) NOT NULL DEF 'exam' | exam \| assignment \| quiz \| project |
| score | DECIMAL(5,2) NOT NULL | |
| max_score | DECIMAL(5,2) NOT NULL DEF 100.00 | |
| remarks | VARCHAR(255) NULL | |
| recorded_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |
| INDEX idx_grades_lookup | (student_id, subject_id, term) | |

### 10. `notifications`

Two delivery shapes: one row per recipient (`recipient_id` set), or a broadcast
 template with `recipient_id NULL` + `recipient_role` set (pages show broadcasts
 matching the reader's role). Automatic alerts are deduped with
`recentTitleExists()`.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| recipient_id | INT UNSIGNED NULL | FK → users.id ON DELETE CASCADE |
| recipient_role | ENUM('admin','registrar','teacher','student','worker','parent','investor') NULL | broadcast target |
| title | VARCHAR(150) NOT NULL | |
| message | TEXT NOT NULL | |
| type | ENUM('info','success','warning','danger') DEF 'info' | |
| is_read | TINYINT(1) NOT NULL DEF 0 | |
| created_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at | TIMESTAMP | |
| Index (recipient_id, is_read) | | |
### 11. `audit_logs`

Append-only. `username` is denormalized so the trail survives user deletion.
Writes go through `AuditService::log()` only.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| user_id | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| username | VARCHAR(60) NULL | denormalized actor name |
| action | VARCHAR(60) NOT NULL | login, login_failed, login_blocked, logout, create, update, delete, attendance_save, notify, notify_read_all, access_denied, backup_create/download/delete, export, import, sell … |
| entity | VARCHAR(60) NOT NULL | student, teacher, grade, account, attendance, fee_structure, fee_discount, book, book_sale, teacher_payment, transfer, backup, sms, notification, module, user, parent, class, subject, enrollment, worker, report, database… |
| entity_id | INT UNSIGNED NULL | |
| details | TEXT NULL | truncated to 2000 chars |
| ip_address | VARCHAR(45) NULL | |
| user_agent | VARCHAR(255) NULL | truncated |
| created_at | TIMESTAMP | indexed |
| Indexes | (created_at), (entity, entity_id) | |

### 12. `parents`

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| user_id | INT UNSIGNED NULL UNIQUE | FK → users.id ON DELETE SET NULL |
| full_name | VARCHAR(120) NOT NULL | |
| phone | VARCHAR(20) NULL | SMS + defaulter phone lists |
| created_at / updated_at | TIMESTAMP | |

### 13. `parent_student`

Many-to-many children (siblings; both parents). PK `(parent_id, student_id)`.

| Column | Type | Notes |
|--------|------|-------|
| parent_id | INT UNSIGNED NOT NULL | FK → parents.id ON DELETE CASCADE |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |

### 14. `report_remarks`

Class-teacher remark per student+term shown on printed report cards.
`UNIQUE(student_id, term)`; saved via upsert.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| term | VARCHAR(20) NOT NULL | |
| remark | VARCHAR(500) NULL | |
| updated_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |

### 15. `fee_structures`

Catalogue of fee items per class/year/term. `class_id NULL` = school-wide item
applies to every class. "Removing" = `is_active = 0` (soft), so historical
invoices keep their meaning.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| class_id | INT UNSIGNED NULL | FK → classes.id ON DELETE CASCADE (NULL = all classes) |
| academic_year | VARCHAR(20) NOT NULL | |
| term | VARCHAR(20) NOT NULL | |
| item_name | VARCHAR(100) NOT NULL | e.g. Tuition, Transport, Exam fee |
| amount | DECIMAL(10,2) NOT NULL | |
| is_active | TINYINT(1) NOT NULL DEF 1 | |
| created_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |
| Index (academic_year, term, class_id) | | |

### 16. `fee_discounts`

Per-student reduction. `term NULL` = applies to every term of the year.
`percent` and `amount` are mutually exclusive; both NULL = ignored.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| academic_year | VARCHAR(20) NOT NULL | |
| term | VARCHAR(20) NULL | NULL = all terms |
| kind | ENUM('sibling','scholarship','staff_child','other') DEF 'other' | |
| percent | DECIMAL(5,2) NULL | e.g. 10.00 = −10% |
| amount | DECIMAL(10,2) NULL | flat reduction |
| reason | VARCHAR(255) NULL | |
| created_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |
| Index (student_id, academic_year) | | |
### 17. `fee_invoices`

One bill per student per year+term (`UNIQUE(student_id, academic_year, term)`).
Totals/paid/balance are **derived at query time** from invoice items + payments
— never stored (no drift possible).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| academic_year | VARCHAR(20) NOT NULL | |
| term | VARCHAR(20) NOT NULL | |
| issue_date | DATE NOT NULL | |
| due_date | DATE NOT NULL | overdue = balance > 0.005 && due_date < today |
| note | VARCHAR(255) NULL | |
| created_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |
| Index (academic_year, term) | | |

Derived status (`FeeInvoice::statusOf`): **waived** (total ≈ 0) · **paid**
(balance ≈ 0) · **partial** (some money in) · **unpaid**.

### 18. `fee_invoice_items`

Snapshot line items of an invoice; discounts appear as **negative** amounts so
the bill is fully itemized and printable.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| invoice_id | INT UNSIGNED NOT NULL | FK → fee_invoices.id ON DELETE CASCADE |
| label | VARCHAR(120) NOT NULL | e.g. `Tuition`, `Discount — scholarship (10%)` |
| amount | DECIMAL(10,2) NOT NULL | discounts negative |
| created_at | TIMESTAMP | |

### 19. `fee_payments`

The money ledger — **append-only**. Recording a payment inserts a row;
correcting a mistake inserts a `refund` row (never UPDATE/DELETE). The receipt
serial `R-000123` is derived from the row id and back-filled after insert.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| invoice_id | INT UNSIGNED NOT NULL | FK → fee_invoices.id ON DELETE CASCADE |
| student_id | INT UNSIGNED NOT NULL | denormalized for fast lookups; FK → students.id CASCADE |
| type | ENUM('payment','refund') DEF 'payment' | |
| amount | DECIMAL(10,2) NOT NULL | |
| method | ENUM('cash','bank_transfer','mobile_money','card') DEF 'cash' | |
| reference | VARCHAR(80) NULL | slip/transaction number |
| receipt_no | VARCHAR(20) NOT NULL | `R-000123` |
| paid_at | DATETIME NOT NULL | |
| received_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL (collector) |
| note | VARCHAR(255) NULL | |
| created_at | TIMESTAMP | |
| Indexes | (student_id), (paid_at), (receipt_no) | |

### 20. `books`

Book-store catalogue with live stock. `quantity` stays the denormalised
on-hand count; every change is journaled in the `book_stock` ledger
(migration 023).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| title | VARCHAR(150) NOT NULL | |
| author | VARCHAR(120) NULL | |
| isbn | VARCHAR(30) NULL | |
| publisher | VARCHAR(120) NULL | |
| category | VARCHAR(80) NULL | textbook, storybook, reference… |
| quantity | INT UNSIGNED NOT NULL DEF 0 | stock on hand (mirrored by `book_stock`) |
| purchase_price | DECIMAL(10,2) NOT NULL DEF 0 | cost per copy |
| sale_price | DECIMAL(10,2) NOT NULL DEF 0 | |
| is_active | TINYINT(1) NOT NULL DEF 1 | |
| created_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |
| Index (title, author, category) | | |

### 21. `book_sales`

Store till header. A sale is recorded in one transaction that **decrements
`books.quantity`** (`SELECT ... FOR UPDATE` guard) so stock can never go
negative, writes every line into `book_sale_items` and the `book_stock`
ledger. Receipt serial `B-000123` back-filled from the row id. The legacy
single-book columns (`book_id`, `quantity`, `unit_price`) mirror the FIRST
line so old queries keep working; `amount` is always the receipt total.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| book_id | INT UNSIGNED NOT NULL | FK → books.id ON DELETE CASCADE (first line, legacy mirror) |
| student_id | INT UNSIGNED NULL | optional buyer; FK → students.id ON DELETE SET NULL |
| quantity | INT UNSIGNED NOT NULL DEF 1 | |
| unit_price | DECIMAL(10,2) NOT NULL | price per copy at time of sale |
| amount | DECIMAL(10,2) NOT NULL | quantity × unit_price |
| method | ENUM('cash','bank_transfer','mobile_money','card') DEF 'cash' | |
| reference | VARCHAR(80) NULL | |
| receipt_no | VARCHAR(20) NULL | `B-000123` |
| sold_at | DATETIME NOT NULL | |
| sold_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| note | VARCHAR(255) NULL | |
| created_at | TIMESTAMP | |
| Indexes | (book_id), (student_id) | |

### 22. `teacher_payments`

Payroll ledger. Append-only: corrections are new rows with type='reversal'
(mirroring fee_payments). One row per teacher per period (e.g. `2026-08` or
`2026/2027 - Term 1`).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| type | ENUM('payment','reversal') NOT NULL DEF 'payment' (m009) | payment = positive, reversal = negative effect |
| teacher_id | INT UNSIGNED NOT NULL | FK → teachers.id ON DELETE CASCADE |
| period | VARCHAR(20) NOT NULL | |
| amount | DECIMAL(10,2) NOT NULL | |
| method | ENUM('cash','bank_transfer','mobile_money','card') DEF 'bank_transfer' | |
| reference | VARCHAR(80) NULL | |
| paid_at | DATETIME NOT NULL | |
| note | VARCHAR(255) NULL | |
| recorded_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at | TIMESTAMP | |
| Indexes | (teacher_id, period), (paid_at) | |

### 23. `school_payments`

Flexible, **non-fee** money ledger (m011). Collects money from a student for
any purpose independent of the fee/invoice system — e.g. a student paying
for a "Computer Science course — Term 1 · $400". Append-only like
`fee_payments`: corrections are new `type='refund'` rows (reference
`REFUND-<id>`), never an UPDATE/DELETE. Receipt serial `S-%06d` of the row id.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| type | ENUM('payment','refund') NOT NULL DEF 'payment' | refund = negative effect |
| purpose | VARCHAR(120) NOT NULL | e.g. "Computer Science course" |
| academic_year | VARCHAR(20) NULL | |
| term | VARCHAR(20) NULL | |
| amount | DECIMAL(10,2) NOT NULL | |
| method | ENUM('cash','bank_transfer','mobile_money','card') DEF 'cash' | |
| reference | VARCHAR(80) NULL | |
| receipt_no | VARCHAR(20) NULL | S-000001, assigned from row id |
| paid_at | DATETIME NOT NULL | |
| note | VARCHAR(255) NULL | |
| recorded_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at | TIMESTAMP | |
| Indexes | (student_id), (paid_at) | |

### 24. `transfers`

Student movement: **internal** (class change), **incoming** (from another
school → `to_class_id`), **outgoing** (leaving → `to_school`). Completing an
internal/incoming transfer updates `students.class_id` in the same transaction.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| student_id | INT UNSIGNED NOT NULL | FK → students.id ON DELETE CASCADE |
| transfer_type | ENUM('internal','incoming','outgoing') DEF 'internal' | |
| from_class_id | INT UNSIGNED NULL | FK → classes.id ON DELETE SET NULL (NULL for incoming) |
| to_class_id | INT UNSIGNED NULL | FK → classes.id ON DELETE SET NULL (NULL for outgoing) |
| from_school | VARCHAR(120) NULL | previous school (incoming) |
| to_school | VARCHAR(120) NULL | next school (outgoing) |
| reason | VARCHAR(255) NULL | |
| transfer_date | DATE NOT NULL | |
| certificate_no | VARCHAR(40) NULL | |
| status | ENUM('pending','completed','cancelled') DEF 'pending' | |
| recorded_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |
| Indexes | (student_id), (transfer_date) | |

### 25. `teacher_schedules`

Recurring weekly teaching slots (migration 017, renamed from
`timetable_slots` by 020). One row = a weekly slot a teacher is booked
for. UNIQUE key prevents double-booking one teacher at the same
weekday/start time (SQLSTATE 23000 → friendly error in ScheduleController).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| teacher_id | INT UNSIGNED NOT NULL | FK → teachers.id ON DELETE CASCADE |
| subject_id / class_id | INT UNSIGNED NULL / NULL | optional context; FKs CASCADE / SET NULL |
| day_of_week | TINYINT UNSIGNED NOT NULL | 1=Monday … 7=Sunday (ISO-8601) |
| start_time / end_time | TIME NOT NULL | |
| room | VARCHAR(60) NULL | free-text label shown on the timetable |
| room_id | INT UNSIGNED NULL (m020) | FK → rooms.id ON DELETE SET NULL; resolved automatically on save |
| status | ENUM('active','inactive') DEF 'active' | |
| created_at / updated_at | TIMESTAMP | |
| Indexes/Keys | `uq_timetable_slot` (teacher_id, day_of_week, start_time), `idx_timetable_window` | |

### 26. `roles`

RBAC roles (migration 018) — the DB source of truth behind the former
hardcoded ENUM + config matrix.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| slug | VARCHAR(30) NOT NULL UNIQUE | matches the legacy users.role values |
| label | VARCHAR(60) NOT NULL | e.g. "Academic Registrar" |
| is_active | TINYINT(1) NOT NULL DEF 1 | |
| sort_order | INT UNSIGNED NOT NULL DEF 0 | dropdown order |

Seeded: admin, registrar, teacher, student, parent, worker, investor.
Read through `App\Services\RbacService` with automatic fallback to
`config/permissions.php` when the table is missing.

### 27. `permissions`

One row per module key; `'*'` is the admin wildcard.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| module_key | VARCHAR(60) NOT NULL UNIQUE | dashboard, students, …, settings, staff_attendance, sms_logs |
| label | VARCHAR(80) NOT NULL | display name |

### 28. `role_permissions`

Grant matrix: PK `(role_id, permission_id)`, both FKs ON DELETE CASCADE.
Edited live from Users & Roles → "Roles & permissions" (grant/revoke chips).

### 29. `academic_years`

Catalogue of school years ("2026/2027"), backfilled from enrollments and
students (migration 019). Free-text year columns elsewhere stay
authoritative at rest; this table drives dropdowns via
`Subject::academicYears()` / `AcademicYear::options()`.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| name | VARCHAR(20) NOT NULL UNIQUE | `2026/2027` |
| start_date / end_date | DATE NULL / DATE NULL | optional bounds |
| is_current | TINYINT(1) NOT NULL DEF 0 | current pair flagged by the migration |

### 30. `semesters`

Terms inside an academic year (`UNIQUE(academic_year_id, name)`); seeded
with Term 1–3 per known year. `Semester::termOptions()` produces the
legacy-style labels ("2026/2027 - Term 1") used by grades entry.

### 31. `departments`

Teaching departments, backfilled from `teachers.department`.
`teachers.department_id` (FK SET NULL) links to it and is resolved
automatically whenever a teacher is saved.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| name | VARCHAR(100) NOT NULL UNIQUE | |
| code | VARCHAR(20) NULL | |
| head_teacher_id | INT UNSIGNED NULL | FK → teachers.id ON DELETE SET NULL |

### 32. `rooms`

Physical rooms used by the timetable, backfilled from
`teacher_schedules.room`; `teacher_schedules.room_id` resolves to it
automatically (Room::findOrCreate).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| name | VARCHAR(60) NOT NULL UNIQUE | |
| building / capacity | VARCHAR(60) NULL / SMALLINT UNSIGNED NULL | |
| is_active | TINYINT(1) NOT NULL DEF 1 | |

### 33. `attendance_sessions`

One row per taught register — subject + date + academic year
(migration 021). Created lazily by AttendanceService when a sheet is
saved; `subject_key` is a virtual COALESCE(subject_id, 0) so general day
registers are covered by `UNIQUE(session_date, academic_year, subject_key)`.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| subject_id | INT UNSIGNED NULL | FK → subjects.id ON DELETE CASCADE |
| session_date | DATE NOT NULL | |
| academic_year | VARCHAR(20) NOT NULL | |
| taken_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| note | VARCHAR(255) NULL | |
| created_at / updated_at | TIMESTAMP | |

### 34. `teacher_attendance` / `worker_attendance`

Staff check-in/out ledgers (migration 021), identical shape, managed on
the Staff Attendance page (admin/registrar).

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| teacher_id / worker_id | INT UNSIGNED NOT NULL | FK → teachers/workers ON DELETE CASCADE |
| att_date | DATE NOT NULL | UNIQUE with the person id (one row per day) |
| status | ENUM('present','absent','late','excused','leave') DEF 'present' | |
| check_in / check_out | TIME NULL / TIME NULL | |
| remarks | VARCHAR(255) NULL | |
| recorded_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |

### 35. `assessments`

Graded items per subject + term (migration 022): "Quiz 1", "Final exam"…
`UNIQUE(subject_id, term, name)`. Grades link via `grades.assessment_id`;
creating a grade auto-defines the assessment when missing.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| subject_id | INT UNSIGNED NOT NULL | FK → subjects.id ON DELETE CASCADE |
| term | VARCHAR(20) NOT NULL | same labels as grades.term |
| name | VARCHAR(80) NOT NULL | |
| type | ENUM('exam','assignment','quiz','project') DEF 'exam' | |
| max_score | DECIMAL(5,2) NOT NULL DEF 100.00 | default for new grades of this item |
| weight | DECIMAL(5,2) NULL | reserved for weighted averages |
| created_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at / updated_at | TIMESTAMP | |

### 36. `book_stock`

Append-only stock ledger behind `books.quantity` (migration 023):
`in` (received), `out` (sold), `adjust` (corrections/opening balances).
`balance_after` snapshots on-hand so the trail audits without replaying.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| book_id | INT UNSIGNED NOT NULL | FK → books.id ON DELETE CASCADE |
| movement | ENUM('in','out','adjust') NOT NULL | |
| quantity | INT NOT NULL | signed delta |
| balance_after | INT UNSIGNED NOT NULL DEF 0 | |
| reason / reference | VARCHAR(160) NULL / VARCHAR(80) NULL | e.g. "Sale B-000123" |
| user_id | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at | TIMESTAMP | |

### 37. `book_sale_items`

Line items of a sale (migration 023) — one receipt can cover several
titles. Legacy single-book sales were mirrored into item rows.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| sale_id | INT UNSIGNED NOT NULL | FK → book_sales.id ON DELETE CASCADE |
| book_id | INT UNSIGNED NOT NULL | FK → books.id ON DELETE CASCADE |
| quantity / unit_price / amount | INT UNSIGNED / DECIMAL(10,2) / DECIMAL(10,2) | price per copy at time of sale |
| created_at | TIMESTAMP | |

### 38. `sms_logs`

Every SMS attempt lives here (migration 024), written by SmsService;
`storage/logs/sms.log` remains a file mirror.

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| phone_to | VARCHAR(20) NOT NULL | E.164-ish normalized number |
| message | TEXT NOT NULL | truncated to 1600 chars |
| driver | VARCHAR(20) NOT NULL DEF 'log' | log \| twilio \| africastalking |
| status | ENUM('sent','failed','skipped') DEF 'sent' | |
| provider_id | VARCHAR(80) NULL | gateway reference |
| error | VARCHAR(255) NULL | failure detail |
| sent_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| created_at | TIMESTAMP | indexed |

### 39. `system_settings`

Editable key/value overlay on the config files (migration 024), managed
on the System Settings page (admin). Read through `Setting::get` /
bootstrap helpers; missing keys fall back to `config/*.php`.

| Column | Type | Notes |
|--------|------|-------|
| setting_key | VARCHAR(60) PK | school_name, currency, session_timeout_minutes, attendance_low_rate, book_low_stock_threshold, … |
| setting_value | TEXT NULL | empty = use file default |
| description | VARCHAR(255) NULL | |
| updated_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |
| updated_at | TIMESTAMP | |

### 40. `user_permissions`

Per-user *extra* module grants (migration 029) — access beyond the role's
matrix without inventing a new global role for every position. Admin always
wins (wildcard); otherwise a user may access a module if its role grants it
**or** it is granted here. So two people on the same `worker` role can hold
different access (a librarian gets `books`, a bursar gets `fees`). Revoking a
module from a role never strands someone who was personally granted it.

| Column | Type | Notes |
|--------|------|-------|
| user_id | INT UNSIGNED PK(1) | FK → users.id ON DELETE CASCADE |
| permission_id | INT UNSIGNED PK(2) | FK → permissions.id ON DELETE CASCADE |
| granted_at | TIMESTAMP | |
| granted_by | INT UNSIGNED NULL | FK → users.id ON DELETE SET NULL |

## Seed & demo data

- **001** seeds the default admin: username `admin`, password `admin123`,
  email `admin@school.com`, role `admin`, bcrypt cost 12.
- **`php database/seeders/seed_demo.php`** (run once on a fresh install)
  provisions demo people + data. **`php scripts/seed-demo-accounts.php`**
  idempotently creates one demo login per role (password `demo1234`),
  linked to real person records so every role-scoped page has data. They add
  teachers/booked timetable slots, classes, students, enrollments, today's
  attendance + sessions, grades for `2026/2027 – Term 1`, fee
  structures/discounts/invoices and receipts.
- Root-level `backups/` and `storage/backups/` contain point-in-time `.sql`
  dumps produced by `BackupService` (see OPERATIONS.md).

## Derived values (never stored)

| Value | Where computed |
|-------|----------------|
| Invoice total / paid / refunded / balance | `FeeInvoice::baseSelect()` (subqueries over items + payments) |
| Invoice payment status | `FeeInvoice::statusOf()` / `overallStatusOf()` |
| Overdue flag + "n days to pay" | `FeeInvoice::isOverdue()` / `dueInfo()` |
| Student overall fee snapshot | `FeeInvoice::studentSummary()` |
| Attendance rate | `Attendance::studentRate()` (present+excused count as attending) |
| Daily attendance trend rate | `Attendance::trend()` |
| Grade letter | `GradeService::letter()` |
| Report-card weighted average | `ReportService::reportCard()` (weighted by subject credits) |
| Book stock value / revenue | `Book::stockValue()`, `BookSale::revenue()` |