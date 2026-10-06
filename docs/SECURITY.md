# Security

Every control implemented in this system and where it lives. The design goal:
defense in depth with **no third-party packages**.

## Authentication & sessions

| Control | Where |
|---------|-------|
| bcrypt password hashing (`PASSWORD_BCRYPT`) | `User::create`, `User::updatePassword`, `AccountService` |
| Username-or-email lookup + `password_verify` | `AuthService::login` |
| Inactive accounts cannot log in | `AuthService::login` (checks `is_active`); `AuthService::user()` re-checks every request and logs the user out if deactivated |
| Session ID regeneration on login (`session_regenerate_id(true)`) | `AuthService::login` — prevents fixation |
| Hardened session cookie | bootstrap.php: name `sms_session`, `httponly`, `SameSite=Lax` |
| Login auditing (success, failed, blocked attempts) | `AuditService` |
| Self-service password change requires the current password | `public/profile.php` |

## Request security

| Control | Type |
| --- | --- |
| **CSRF token on every POST** — `csrf_verify()` runs for every request at the end of bootstrap and aborts with 403 unless the posted `csrf_token` matches the session token (`hash_equals`) | `bootstrap.php` |
| Output escaping via `e()` (htmlspecialchars, ENT_QUOTES) used on all user content in templates | `bootstrap.php` + every page |
| Prepared statements only (native prepares: `PDO::ATTR_EMULATE_PREPARES => false`) | every model |
| No string-concatenated SQL with user input; dynamic identifiers come from whitelists or integer casts | models |
| Security headers on every response | `bootstrap.php`: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera/mic/geolocation denied), `X-Powered-By` removed |

## Authorization

| Control | Where |
| --- | --- |
| Role → module matrix used by `PermissionMiddleware::handle()` before **any** page output | `config/permissions.php` + `app/Middleware/PermissionMiddleware.php` |
| Admins hold `'*'` wildcard, everyone else is explicitly enumerated | `config/permissions.php` |
| Denied access is audited (`access_denied`) and returns HTTP 403 | `PermissionMiddleware` |
| **Row-level scoping is server-side**, never just hidden in the UI: students see only their own rows, teachers only their assigned subjects/classes, parents only their linked children (whitelist `in_array($requested, $childIds)`) | models/services/pages (e.g. `AuthService::studentId()`, `ParentModel::childrenOf`, `roles.php` logic in each page) |
| The default `admin` account cannot be deleted | `UserController::destroy` |

## Input validation

| Control | Where |
| --- | --- |
| Grade scores validated (`0 ≤ score ≤ max`, `max > 0`) | `GradeController::store` |
| Attendance statuses whitelisted | `AttendanceController::STATUSES` |
| Backups filenames validated against `.sql` pattern + `basename()` | `BackupService::pathOf` |
| CSV import: extension + header-row checks, per-line validation | `StudentController::importCsv` |
| Phone numbers normalised/rejected before SMS | `SmsService::normalize` |

## Data & filesystem

| Control | Where |
| --- | --- |
| `storage/backups/` HTTP-denied via `.htaccess` | `storage/backups/.htaccess` |
| Backup dumps only reachable through `BackupController::download` (admin + validated filename) | `app/Controllers/BackupController.php` |
| Append-only financial ledger — corrections are refund rows, never DELETE/UPDATE | `FeePayment` docs in DATABASE.md |
| Append-only school-payments ledger (non-fee) — corrections are refund rows, never DELETE/UPDATE | `SchoolPayment` docs in DATABASE.md |
| Book stock cannot go negative (transaction + row-lock) | `BookSale::create` |
| Foreign keys with deliberate `ON DELETE` semantics everywhere | migrations 001–005 |

## Operational cautions

- The PHP built-in server (`php -S`) is for **local/LAN testing only** —
  never expose it to the public internet. The LAN launcher opens the port to
  `LocalSubnet` and **Private** firewall profile only; Wi-Fi must be set to
  Private before running it.
- HTTPS is intentionally not forced because LAN testing uses plain HTTP;
  enable a TLS terminator/reverse proxy before any public deployment.
- Change the seeded `admin / admin123` password immediately after the first
  login.
- SMS credentials in `config/sms.php` are secrets — keep the config file out
  of public documents.