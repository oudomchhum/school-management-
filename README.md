# 🌍 International English Language School — Management System

A hand-rolled **PHP 8 MVC** system (no framework, no Composer) covering the full
stack: users → authentication → role/permission authorization → backend modules →
PDO data access → MySQL, with fees & payments, notifications, reports, audit
logging and backups.

```
USERS
  └─ WEB FRONTEND (public/ pages, plain HTML/CSS/JS)
       └─ AUTHENTICATION (login, bcrypt, sessions — AuthService + AuthMiddleware)
            └─ AUTHORIZATION (roles & permissions — PermissionMiddleware + config/permissions.php)
                 └─ PHP BACKEND (app/Controllers + app/Services)
                 │    Student · Teacher · Worker · Classes · Subjects · Enrollments
                 │    Attendance · Grades · Fees & Payments · Reports · Notifications · Users · Audit · Backup
                      └─ DATA ACCESS (app/Models — PDO, prepared statements for user input)
                           └─ MySQL (database/migrations/001_create_tables.sql)
                                └─ Backup (storage/backups) + Audit Log (audit_logs table)
```

## Documentation

This README is the entry point. The full reference lives in **[`docs/`](docs/)**:

| Doc | Contents |
|-----|----------|
| [`docs/README.md`](docs/README.md) | Documentation index + quick start. |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | System design, request lifecycle, every file, conventions. |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Complete MySQL schema — all 41 tables, keys, indexes, relationships. |
| [`docs/MODULES.md`](docs/MODULES.md) | Module-by-module reference (pages, controllers, models, flows). |
| [`docs/ROUTES_API.md`](docs/ROUTES_API.md) | Route table and page → controller mapping. |
| [`docs/SECURITY.md`](docs/SECURITY.md) | Every security control and where it lives. |
| [`docs/OPERATIONS.md`](docs/OPERATIONS.md) | Setup, LAN serving, backups, SMS, deployment, troubleshooting. |
| [`docs/DEVELOPMENT.md`](docs/DEVELOPMENT.md) | How to add a module/table/page/route, conventions, reference values. |

## Tech stack
- PHP 8.1+ (uses `never` and `match`; tested on 8.2)
- PDO + MySQL/MariaDB, prepared statements for user input
- Session auth with **bcrypt** + CSRF tokens on every POST
- Plain HTML/CSS (single stylesheet, no build step)

## Directory structure
```
student-management/
├── bootstrap.php               # app boot: env, autoload, session, db(), CSRF, flash
├── install.php                 # CLI: drop & recreate DB from migration
├── .env                        # local credentials (never committed)
├── .env.example                # environment template — copy to .env
├── config/
│   ├── database.php            # DB settings (values from .env)
│   ├── permissions.php         # role → allowed modules matrix
│   └── sms.php                 # SMS SERVICE settings (log / twilio / africastalking)
├── database/migrations/        # numbered SQL files — 000_create_tables … 030_sms_controls
│                               # install.php recreates the DB from them; scripts/migrate.php
│                               # applies just the pending ones (non-destructive)
├── database/seeders/
│   └── seed_demo.php           # demo people + data (run after install.php)
├── scripts/
│   ├── backup.php              # CLI backup for cron / Task Scheduler
│   └── seed-demo-accounts.php  # one demo login per role (local testing only)
├── storage/
│   ├── logs/                   # PHP error log target
│   └── backups/                # .sql dumps (HTTP-denied via .htaccess)
├── app/
│   ├── Controllers/            # thin: parse request → model/service → redirect
│   ├── Models/                 # PDO data access, one class per table
│   ├── Services/               # Auth, Audit, Backup, Grade, Notification, Report, SMS
│   ├── Views/                  # templates extracted from pages (fees first)
│   └── Middleware/             # Auth, Role, Permission gates
└── public/                     # web root (point your vhost here)
    ├── index.php               # front controller
    ├── login.php / logout.php
    ├── dashboard.php           # summary + recent activity
    ├── students/teachers/workers/classes/subjects/enrollments.php
    ├── attendance.php          # daily register (bulk mark sheet)
    ├── grades.php              # mark entry/edit, letters auto-derived
    ├── fees.php                # bursar: structures, invoices, payments, discounts, reports
    ├── books.php               # book catalogue, live stock & sales (Book Store)
    ├── teacher_payments.php    # teacher payroll ledger
    ├── school_payments.php     # non-fee money collected from students
    ├── transfers.php           # student transfer records (internal / in / out)
    ├── receipt_print.php       # printable serial-numbered fee receipt
    ├── reports.php             # summaries, report cards, CSV export
    ├── notifications.php       # inbox + send/broadcast
    ├── users.php               # accounts & roles (admin)
    ├── audit.php               # audit trail viewer (admin)
    ├── backup.php              # backup manager (admin)
    ├── partials/layout.php     # shared chrome (nav filtered by permissions)
    └── assets/css/style.css
```

## Setup
1. **Install the database** (destroys any existing data in the DB):
   ```
   php install.php
   ```
   It reads `config/database.php`, recreates the `student_management`
   database and seeds the default admin.
2. **Update credentials** in `config/database.php` if needed.
3. **Serve the project.** Point the web server document root at `public/`.
   For this computer only, run `php -S localhost:8000 -t public`, then open
   `http://localhost:8000/`.

## Testing from other devices on the same network

The included LAN launcher starts PHP on all network interfaces and opens only
port 8000 to devices on the local subnet. Before using it, set the Wi-Fi
network to **Private** in Windows (Settings → Network & internet → Wi-Fi →
your connected network). This prevents the app from being exposed on public
networks.

Open PowerShell **as Administrator**, then run:

```powershell
cd "path\to\student-management"
.\scripts\start-lan-server.ps1
```

The command prints the address to share, for example
`http://192.168.100.112:8000/`. All test devices must be connected to the
same Wi-Fi/LAN. Keep this computer powered on and connected while testing.
Pressing Windows firewall prompts is expected the first time; allow access on
**Private networks only**. Do not use the PHP development server as a public
internet deployment server.

## First login

Use the admin account created during installation, then change its password
immediately (Users page → Reset pwd). Demo accounts are for local testing only —
delete or re-password them before any real deployment.

## Roles & permissions
Defined in `config/permissions.php`:

| Role      | Access |
|-----------|--------|
| admin     | everything |
| registrar | people, parents, academic, attendance, grades, reports, fees, notifications, users |
| teacher   | classes, subjects, enrollments, attendance, grades, reports, notifications |
| student   | attendance (own view), grades, reports, fees (own view), notifications |
| parent    | children's attendance/grades/report cards/fees, notifications |
| worker    | dashboard, notifications |

Pages call `PermissionMiddleware::handle('module')`; the sidebar only shows
modules the current role may open. New roles/grants = one edit in the matrix.

## Module notes
- **Role scoping** — students only ever see their own attendance/grades/report
  card; teachers only see subjects and classes assigned to them (read-only on
  classes/subjects/enrollments, full mark access on their own registers).
  Scoping is enforced server-side in each page, not just hidden in the UI.
- **Linked accounts** — students.php / teachers.php can generate login
  accounts (single or bulk): username = registration/staff number, default
  password = the same number, linked via `students.user_id` / `teachers.user_id`
  (migration 002). Users change it on **My Profile**.
- **Attendance** — pick subject + date + academic year → roster of enrolled
  students → mark present/absent/late/excused in bulk. Re-saving a date
  updates it (upsert). Saving a register auto-notifies marked-absent students
  and alerts admins when someone's rate drops below 75% (min. 5 records,
  max one alert per student per 7 days).
- **Grades** — scores per subject/term/assessment, entered only for enrolled
  students. Percentage = Σscore/Σmax; letters (A ≥90 … F <50) come from
  `GradeService`. Recording/updating a grade notifies the student.
- **Students list** — live search (name/reg/course), pagination (15/page),
  CSV template + import (duplicates skipped, per-line errors reported),
  CSV export, and a live **Fees column**: paid/partial/not-paid badge with
  the outstanding amount, due date and a countdown ("1 day left to pay",
  "3 days overdue"), linking straight to the invoice to collect payment.
- **Reports** — attendance rate (present+excused)/total, grade summaries and
  credit-weighted report cards, each with CSV export. Students are locked to
  their own report card.
- **Fees & payments** — the bursar's office. Fee structures per class/year/term
  (plus school-wide items), sibling/scholarship/staff discounts applied as
  transparent negative invoice lines, one-click invoice generation per class,
  payments & refunds on an **append-only ledger** (corrections are reversing
  entries, never edits/deletes), printable serial-numbered receipts
  (`receipt_print.php`, reprintable by the office/student/parent), defaulter
  report with parent phone numbers, daily collection reconciliation per method,
  term collection summary per class, and one-click fee reminders to students
  & parents (max one per student per 7 days). Balances are always derived from
  items + payments, so they can never drift. Students and parents get a
  read-only view of their invoices, payments and receipts.
- **Book Store / Storage & Sales** — a library/book-store catalogue (title,
  author, ISBN, publisher, category) with live stock on hand, low-stock &
  stock-value call-outs, and a sales till that atomically decrements stock
  (a sale can never oversell). Each sale gets a serial receipt (`B-000123`);
  revenue today / total is shown on the page. Access: admin/registrar.
- **School Payments** — a flexible, **non-fee** money ledger: collect money
  from a student for anything the school offers that is not part of the fee
  invoice system (e.g. a "Computer Science course — Term 1" at $400), with
  serial-numbered receipts (`S-000001`), append-only payments/refunds, and
  this-month/overall totals. Access: admin/registrar record; students and
  parents see their own payments read-only.
- **Teacher Payments** — a payroll ledger for teaching staff: one payment
  record per teacher per period (month or term), with method, reference and
  paid-at date, plus running totals (this month / overall) and editable
  history. Access: admin/registrar.
- **Transfers** — student movement records: `internal` (change of class),
  `incoming` (transfer in from another school) or `outgoing` (leaving school),
  each with reason, date and transfer-certificate number. Completing an
  internal/incoming transfer moves the student to the new class. Access:
  admin/registrar.
- **SMS Service** — the Notifications module can also deliver via SMS.
  `config/sms.php` picks a gateway driver: `log` (default — writes an outbox
  to `storage/logs/sms.log` so you can review what would be sent), `twilio`,
  or `africastalking` (both via cURL, no Composer). Send a notification with
  the “Also send as SMS” checkbox, and absence notices are automatically
  SMS'd to the student and any linked parent with a phone number on file.
- **Dashboard** — role-focused: admin/registrar get headline stats, a 14-day
  attendance chart and today's absentees; teachers get their subjects with
  one-click register/grade links; students get a welcome hero, a colored
  "have I paid?" status banner (✅ fully paid · ⚠️ partially paid · ❌ not paid
  yet, with an overdue flag), their attendance rate, overall average, a fee
  payment progress bar with the next due date, latest grades and recent
  records; parents get per-child cards (attendance, grades, a paid/not-paid
  fee badge) with quick links. Students with an outstanding balance also see
  a "!" badge on the Fees & Payments sidebar item on every page.
- **Parents & guardians** — office manages parents (parents.php), links any
  number of children (siblings; both parents allowed), and generates logins
  (username from the name, default password = username). Parents get a
  read-only portal: dashboard cards per child (attendance rate, overall
  grade), the child's attendance/grades/report card via a child picker, and
  automatic absence + low-attendance notices for their children.
- **Printable report cards** — reports → "Printable report card" opens a
  standalone print sheet (school header, student info, per-term tables,
  class-teacher remark, signature lines). Admin/registrar/teacher can save
  a remark per term (with suggestions from the average); use the browser's
  Print → "Save as PDF" for PDF. Access: teachers only for their own
  students, students for themselves, parents for their children.
- **Notifications** — direct messages or role broadcasts (fan-out per user so
  unread counts work), plus the automatic alerts above; everyone has an inbox.
- **Audit log** — every login (success/fail), CRUD action, import/export,
  account generation, backup and denied access is recorded with user, IP and
  user agent. Filterable viewer.
- **Backups** — pure-PHP dump (no mysqldump needed): create, download, delete;
  keeps the newest 10. Schedule `php scripts/backup.php` for daily runs
  (cron: `0 2 * * *`; Windows Task Scheduler → `php.exe path\to\scripts\backup.php`).

## Security features
- bcrypt password hashing; inactive accounts cannot log in
- CSRF token on every POST (`csrf_verify()` in bootstrap)
- prepared statements for user input; role gating server-side, not just in the UI
- session cookie flags (httponly, samesite); ID regeneration on login
- backup directory HTTP-denied; backup filenames validated against traversal

## Extending
1. Add the module to the nav + permission matrix.
2. Model under `app/Models`, controller under `app/Controllers`.
3. Page in `public/` that requires `partials/layout.php`.
4. Record the new routes in `docs/ROUTES_API.md`.
