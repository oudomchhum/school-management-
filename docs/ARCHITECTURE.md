# Architecture

A hand-rolled **PHP 8 MVC** application (no framework, no Composer, no build
step). The whole stack is: browser → `public/` pages → controllers → services →
models → MySQL, with authentication, authorization, audit logging and backups
built into the boot process.

## System overview

```
┌──────────────────────────────────────────────────────────────────────┐
│ USERS                                                                │
│   student · teacher · parent · worker · registrar · admin            │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
┌───────────────────────────────▼──────────────────────────────────────┐
│ WEB FRONTEND  (public/*.php — plain HTML forms, no framework)        │
│   shared chrome in public/partials/layout.php                        │
│   progressive enhancement: in-page fetch navigation                  │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
┌───────────────────────────────▼──────────────────────────────────────┐
│ AUTHENTICATION  (AuthService + AuthMiddleware + login.php)           │
│   bcrypt · sessions · session regeneration on login · CSRF on POST   │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
┌───────────────────────────────▼──────────────────────────────────────┐
│ AUTHORIZATION  (PermissionMiddleware + config/permissions.php)       │
│   role → permitted modules matrix · '*' wildcard for admin           │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
┌───────────────────────────────▼──────────────────────────────────────┐
│ CONTROLLERS (app/Controllers) + SERVICES (app/Services)              │
│   Students · Teachers · Workers · Parents · Classes · Subjects       │
│   Enrollments · Attendance · Grades · Reports · Notifications        │
│   Fees & Payments · Book Store · Teacher Payments · Transfers ·      │
│   Users · Audit · Backup                                             │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
┌───────────────────────────────▼──────────────────────────────────────┐
│ DATA ACCESS  (app/Models — PDO, prepared statements only)            │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
┌───────────────────────────────▼──────────────────────────────────────┐
│ MySQL  (database/student_management)                                 │
│  migrations 000→030 + seeders/seed_demo.php                          │
└───────────────────────────────┬──────────────────────────────────────┘
                                │
        ┌───────────────────────┴───────────────────────┐
        ▼                                                ▼
┌──────────────┐                            ┌───────────────────────┐
│ storage/     │                            │ Audit log             │
│ · backups/   │                            │ (audit_logs table)    │
│ · logs/      │                            │ SMS outbox            │
└──────────────┘                            │ (storage/logs)        │
                                            └───────────────────────┘
```

## Request lifecycle

1. The web server (Apache/Nginx vhost or `php -S`) points its document root at
   **`public/`**. `public/index.php` is the front controller: it boots the app
   and redirects to `dashboard.php` (authenticated) or `login.php` (guest).
2. Every page starts with `require __DIR__ . '/../bootstrap.php';`, which:
   - defines path constants (`BASE_PATH`, `APP_PATH`, `CONFIG_PATH`,
     `STORAGE_PATH`, `PUBLIC_PATH`);
   - registers the PSR-4-style autoloader for the `App\` namespace;
   - starts the hardened session (`sms_session`, httponly + SameSite=Lax);
   - exposes the shared PDO factory `db()`;
   - exposes `auth()`, `sms()`, CSRF helpers, `e()`, `sms_icon()`, `flash()`,
     `redirect()`, `school()`, `money()`;
   - finally calls `csrf_verify()`, which rejects **every POST request**
     without a valid `csrf_token` field.
3. The page runs `(new PermissionMiddleware(auth()))->handle('<module>')`
   (or `AuthMiddleware`/`RoleMiddleware`), so access is decided **in the page
   before any output**.
4. The page builds controllers/services/models with `db()` and renders HTML.
5. Authenticated pages call `layout_start('Title', 'module')` /
   `layout_end()` from `public/partials/layout.php` for the shared chrome.

## Directory reference

### Root

| File | Purpose |
|------|---------|
| `bootstrap.php` | Single entry bootstrap for every page (see *Layers* below). |
| `install.php` | CLI script that drops + recreates the database from `database/migrations/*.sql` and seeds the default admin. |
| `README.md` | Project overview (entry point). |

### `config/`

| File | Purpose |
|------|---------|
| `database.php` | PDO credentials/driver/options used by `db()` and `install.php`. |
| `permissions.php` | Role labels and the role → module map (the authorization matrix). |
| `school.php` | School identity: `name`, `short`, `currency` — used by the `school()` and `money()` helpers everywhere. |
| `sms.php` | SMS gateway settings: master `enabled` switch, `driver` (`log` \| `twilio` \| `africastalking`) and per-provider credentials. |

### `database/`

| File | Purpose |
|------|---------|
| `migrations/001_create_tables.sql` | Full core schema + default admin seed. |
| `migrations/002_link_accounts.sql` | Links `students.user_id` / `teachers.user_id` to `users`. |
| `migrations/003_parent_portal.sql` | Adds `parent` role, `parents`, `parent_student`, `report_remarks`. |
| `migrations/004_fees_payments.sql` | Fee structures, discounts, invoices, invoice items, payments. |
| `migrations/005_books_teacher_payments_transfers.sql` | Books, book sales, teacher payments, transfers. |
| `migrations/017_teacher_timetable.sql` | Timetable slots (renamed `teacher_schedules` by 020). |
| `seeders/seed_demo.php` | One-command demo people + data: `php database/seeders/seed_demo.php`. |
| `scripts/seed-demo-accounts.php` | One demo login per role (password `demo1234`), linked to real people. |

> Newer schema additions 018–030 are documented in `docs/DATABASE.md` — see the
> migration table there for RBAC, academic calendar, timetable integrity,
> attendance sessions, transfers workflow and SMS controls.
>
> `install.php` runs every `*.sql` migration in sorted order on a fresh DB;
> `php scripts/migrate.php` applies only the pending ones non-destructively.

### `app/`

| Folder | Purpose |
|--------|---------|
| `Controllers/` | Thin handlers: parse the request → validate → call a model/service → audit → return data or trigger a redirect. |
| `Models/` | One PDO data-access class per table. Prepared statements only. `ClassModel` and `ParentModel` are named that because `Class`/`Parent` are reserved words in PHP. |
| `Services/` | Business logic: `AccountService`, `AttendanceService`, `AuditService`, `AuthService`, `BackupService`, `FeeService`, `GradeService`, `InvestorService`, `NotificationService`, `ReportService`, `SmsService`. |
| `Middleware/` | `AuthMiddleware`, `PermissionMiddleware`, `RoleMiddleware`. |

> **Compatibility names.** The payment domain is deliberately split by ledger
> (`Fee*`, `SchoolPayment*`, `TeacherPayment*`). Generic single-module names are
> provided as thin facades: `Models/Payment.php` extends `FeePayment`,
> `Services/PaymentService.php` extends `FeeService`,
> `Controllers/PaymentController.php` extends `FeeController`. `Models/Parent.php`
> is a placeholder only — PHP forbids declaring any class named `Parent`
> (reserved word; even `class_alias()` rejects it), so the real model stays
> `ParentModel`.

### `routes/`

| File | Purpose |
|------|---------|
| `web.php` | Canonical web route table — `'METHOD /path' => [Controller, method]` for every browser-facing action (see ROUTES_API.md). |
| `api.php` | The same convention for the future JSON `/api` layer (session + CSRF, module authorization identical to the pages). |

Clean URLs (`/students` instead of `/students.php`) are served by the optional
front controller `public/router.php`: run the server with
`php -S 0.0.0.0:8000 -t public public/router.php`. Plain `*.php` URLs keep
working unchanged; both styles can coexist.

### `scripts/`

| File | Purpose |
|------|---------|
| `backup.php` | CLI backup for cron / Windows Task Scheduler (`php scripts/backup.php`). |
| `start-lan-server.ps1` | PowerShell launcher: starts PHP on `0.0.0.0:8000`, opens the port to the LAN subnet only, prints LAN addresses to share. |

### `public/` (web root)

Login/logout, dashboard and one page per module (see MODULES.md); plus:

| File | Purpose |
|------|---------|
| `index.php` | Front controller: boot + redirect. |
| `router.php` | Optional clean-URL dispatcher (see `routes/` above). |
| `partials/layout.php` | Shared chrome (`layout_start`/`layout_end`): sidebar filtered by permissions, topbar, flash messages, inline SVG icon map, fee-status banner and progressive-enhancement JS. |
| `assets/css/style.css` | The single stylesheet (no build step). |
| `receipt_print.php` | Standalone printable fee receipt. |
| `report_card_print.php` | Standalone printable report card. |

### `storage/`

| Folder | Purpose |
|--------|---------|
| `logs/sms.log` | SMS outbox written by `SmsService` (default `log` driver and failed sends). |
| `logs/lan-server*.log` | stdout/stderr of the LAN PHP server started by `scripts/start-lan-server.ps1`. |
| `backups/` | `.sql` dumps produced by `BackupService`; `.htaccess` denies HTTP access. |
| `uploads/` | User-uploaded files (created for future features); `.htaccess` blocks script execution. |

## Layers (bootstrap helpers)

bootstrap.php is the one file every page includes. Know these helpers:

| Helper | What it does |
|--------|--------------|
| `db()` | Lazily builds and returns the shared `PDO` connection (from `config/database.php`) with exceptions + `FETCH_ASSOC` + native prepares. |
| `auth()` | Returns the shared `AuthService` instance. |
| `sms()` | Returns the shared `SmsService` configured from `config/sms.php`. |
| `csrf_token()` / `csrf_field()` / `csrf_verify()` | Per-session token; `csrf_verify()` aborts every POST without a valid token. |
| `e()` | `htmlspecialchars()` for template output. |
| `sms_icon()` | Renders a Lucide-style stroke SVG icon by name (map lives in bootstrap; falls back to a `page` icon). |
| `flash()` | One-request success/error/notice messages. |
| `redirect()` | Location header + exit. |
| `school()` | Reads `config/school.php` values. |
| `money()` | Formats a number with 2 decimals + the configured currency code. |

## Frontend behaviour

- Plain server-rendered HTML. One stylesheet, no bundler.
- The layout injects a small vanilla-JS enhancement: **in-app links, GET search
  forms and GET `onchange` dropdowns are fetched and swapped in place**
  (History API, with an out-of-order guard). GET downloads, `logout`, `#`
  links and external links fall back to full-page navigation; if
  `fetch`/`DOMParser` are unavailable, everything works as classic page loads.
- POST forms always do a classic full reload (the server then `flash()`es and
  `redirect()`s).
- Everything works without JavaScript — the JS is strictly an enhancement.

## Conventions

- Namespace `App\` → folder under `app/`; PSR-4 mapping
  (`App\Controllers\X` ⇒ `app/Controllers/X.php`).
- Controllers are thin: request → model/service → audit → redirect.
- Models contain **no raw strings concatenated into SQL**; anything dynamic is
  whitelisted or bound as a parameter.
- Services funnel state changes through `AuditService::log()`.
- No third-party packages anywhere (the only external calls are optional SMS
  gateways in `config/sms.php`).