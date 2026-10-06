# Development Guide

How to extend the School Management System, and the conventions to follow so
the code stays consistent. Start with ARCHITECTURE.md and MODULES.md if you
haven't read them.

## Golden rules

1. **No new dependencies.** Everything is hand-rolled PHP + PDO + MySQL.
2. **Prepared statements only** in models; never interpolate user input into
   SQL strings. Dynamic column/order segments must come from a whitelist (or
   be casts like `(int) $x`).
3. **Thin controllers, fat services.** Controllers parse input and redirect;
   business logic lives in `app/Services`; data access in `app/Models`.
4. **Every state change is audited** via `AuditService::log()`/
   `AuditService::crud()`.
5. **Permission check first.** Every page begins with bootstrap + a
   `PermissionMiddleware::handle('<module>')` call *before* any HTML.
6. **CSRF is automatic** for POSTs (bootstrap `csrf_verify()`), but every
   mutated form must still include `<?= csrf_field() ?>`.
7. Output user data with `e()`; format money with `money()`; use
   `flash('<msg>')` + `redirect('page.php')` for feedback.

## Adding a new module (end to end)

Say you want a module "labs". Steps:

1. **Permission matrix** (`config/permissions.php`): add `'labs'` to the
   arrays of the roles that may use it (not admin — admin gets it via `*`).
2. **Nav entry** (`public/partials/layout.php` → `sms_nav()`): add
   `['labs', 'Labs', '<icon-name>', 'labs.php']`. Icons come from the
   `sms_icon()` map in bootstrap.php (add a new SVG path there if needed).
3. **Migration** (`database/migrations/006_…sql`): create table(s), then run
   `php install.php` (destructive) or apply the SQL by hand.
4. **Model** (`app/Models/Lab.php`): constructor takes `PDO $db`; add
   `all()`, `find()`, `create()`, `update()`, `delete()` and any domain
   queries. Always prepared statements.
5. **Controller** (`app/Controllers/LabController.php`): thin CRUD, audits
   each mutation. Record the routes in `docs/ROUTES_API.md`.
6. **Page** (`public/labs.php`):
   ```php
   require __DIR__ . '/../bootstrap.php';
   (new App\Middleware\PermissionMiddleware(auth()))->handle('labs');
   // ... handle POSTs (action field) → flash() → redirect('labs.php')
   require __DIR__ . '/partials/layout.php';
   layout_start('Labs', 'labs');
   // ... page HTML ...
   layout_end();
   ```
7. **Sidebar shows it automatically** (filtered by permissions).

### Adding an account-linked login for a new person type

Follow the `students` pattern:
- migration: `ALTER TABLE <t> ADD COLUMN user_id … UNIQUE … ON DELETE SET NULL`;
- model: `findByUserId()`, `withoutAccount()`, `linkUser()`;
- generator: add a `createFor…()` method to `AccountService`.

## Adding a migration / table

- Number the file `NNN_description.sql` (sequence after 005). `install.php`
  sorts by filename and runs each statement on `;` line-ends.
- Follow existing style: MySQL `CREATE TABLE IF NOT EXISTS`, `utf8mb4`, FK
  constraints with explicit `ON DELETE`.
- If the migration must run on an existing install (not fresh), make it
  idempotent:
  ```sql
  SET @exists := (SELECT COUNT(*) FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'x');
  SET @sql := IF(@exists = 0, 'CREATE TABLE x (…)', 'SELECT 1');
  PREPARE s FROM @sql; EXECUTE s;
  ```
  (or just use `CREATE TABLE IF NOT EXISTS` / `ADD COLUMN IF NOT EXISTS` on
  MySQL 8).

## Reference values used across the app

### Grade scale (`GradeService`)
| % | Letter | Pass? |
|---|--------|-------|
| ≥ 90 | A | ✔ |
| 80–89 | B | ✔ |
| 70–79 | C | ✔ |
| 60–69 | D | ✔ |
| 50–59 | E | ✔ |
| < 50 | F | ✘ |

### Attendance statuses
`present` · `absent` · `late` · `excused` (rate counts present + excused).

### Academic year
Format `YYYY/YYYY`. Both `FeeService::defaultAcademicYear()` and
`Subject::academicYears()` derive the current year pair: **September rollover**
(Sept–Dec → `2026/2027`, Jan–Aug → `2025/2026`). The `academic_years`
catalogue (migration 019) feeds the dropdowns first, with these computed
values as fallback.

### Terms
Free-form `VARCHAR(20)`, e.g. `Term 1`. Stay consistent (`Term 1`, `Term 2`,
`Term 3`) so reports and report-card lookups align.

### Receipt serials
- Fee payments: `R-%06d` of the `fee_payments.id`.
- Book sales: `B-%06d` of the `book_sales.id`.
- School payments: `S-%06d` of the `school_payments.id`.

### Payment / fee methods
`cash` · `bank_transfer` · `mobile_money` · `card`.

## Useful learning shortcuts

| Need | Reference |
|------|-----------|
| Scoped teacher lists | `ClassModel::allForTeacher()`, `Subject::allForTeacher()` |
| Role → record id | `AuthService::studentId() / teacherId() / parentId()` |
| Batch fee summary | `FeeInvoice::summariesFor([$ids])` (one query per page) |
| Report-card math | `ReportService::reportCard()` (weights by credits) |
| Dedupe an alert | `Notification::recentTitleExists($title, 7)` |
| CSV export pattern | `ReportService::toCsv()` + `downloadCsv()`, `StudentController::exportCsv()` |
| Transaction + row lock | `BookSale::create()`, `Transfer::setStatus()` |
| Pure-PHP dump | `BackupService` |
| Role-gated sidebar | `PermissionMiddleware::allows('<module>')` |

## Testing locally

1. `php install.php` (fresh DB), then `php database/seeders/seed_demo.php`
   for demo data.
2. `php -S localhost:8000 -t public`.
3. Test each role with a second browser / incognito: exit a teacher account,
   browse as a student, etc. Verify the sidebar and 403s.
4. POST flows: watch `audit_logs` (admin → Audit Log) to confirm each action
   is recorded.
5. Backups: run `php scripts/backup.php`, then restore the SQL into a scratch
   DB to confirm the dump round-trips.