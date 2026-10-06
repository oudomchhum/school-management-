# Operations Guide

Setup, installation, LAN serving, backups, SMS, deployment and troubleshooting
for the School Management System.

## Requirements

- **PHP 8.1+** (project uses `match`, `readonly`-era syntax and `never`;
  tested on 8.4). Extensions: `pdo_mysql`, `mbstring`; `curl` only when a
  real SMS gateway is used.
- **MySQL 5.7+ / MariaDB 10.3+** (db `student_management`, utf8mb4).
- No Composer, no Node, no build step.

## First-time install

```
# 1. Check credentials first: config/database.php
#    (default: 127.0.0.1:3306, db student_management, user root, empty password)

# 2. Create/recreate the database + seed the admin  (⚠ DESTROYS EXISTING DATA)
php install.php

# 3. Optional demo data (fresh install only)
php database\seeders\seed_demo.php

# 4. Run the web server, document root = public/
php -S localhost:8000 -t public
```

## Updating an existing installation

For live installations, use the non-destructive migration runner:

```bash
php scripts/migrate.php
```

This applies only pending migrations, preserving all existing data. The `migrations` table tracks which migrations have been applied.

## Public deployment (HTTPS)

For public internet deployment, enable HTTPS enforcement:

1. In `config/school.php`, set `'force_https' => true`
2. Configure your web server (Apache/Nginx) with SSL/TLS certificates
3. The system will:
   - Redirect all HTTP requests to HTTPS
   - Set the `Secure` flag on session cookies
   - Add HTTP Strict Transport Security (HSTS) headers
   - Prevent access over unencrypted connections

**Important:** Never enable `force_https` on LAN testing or until you have valid SSL certificates configured.

Open `http://localhost:8000/`. Log in with **admin / admin123**, then change
the password immediately (Users → Reset pwd, or My Profile).

`install.php` is a CLI script: it connects to the MySQL server (no DB
selected), `DROP DATABASE IF EXISTS`, recreates the DB, and runs every
migration from `database/migrations/` one statement at a time, reporting any
failure.

## Running

### Local only
```
php -S localhost:8000 -t public
```

### On your LAN (Windows)

1. Set the Wi-Fi network to **Private**
   (Settings → Network & internet → Wi-Fi → your network).
2. Run PowerShell **as Administrator**:
   ```powershell
   cd "path\to\student-management"
   .\scripts\start-lan-server.ps1
   ```
3. The script prints the address to share, e.g.
   `http://192.168.100.112:8000/`. It creates a firewall rule for the port on
   the **Private** profile → LocalSubnet only, starts
   `php -S 0.0.0.0:8000 -t public` hidden in the background, and logs to
   `storage/logs/lan-server*.log`.
4. Allowing the Windows firewall prompt is expected the first time.

## Backups

### Two built-in tools
| Tool | What it does |
|------|--------------|
| `backup.php` UI (admin) | Create / download / delete dumps from the browser. |
| `scripts/backup.php` (CLI) | Unattended dump for scheduling; exit code 0 = ok, 1 = failure. |

Dumps: `storage/backups/backup_YYYYmmdd_HHMMSS.sql`; created quickly even on
sizable data; keeps the **newest 10** automatically.

### Scheduling

Linux cron (daily at 02:00):
```cron
0 2 * * * php /path/to/student-management/scripts/backup.php >> /var/log/sms-backup.log 2>&1
```

Windows Task Scheduler: action = `php.exe` (full path), arguments =
`C:\…\student-management\scripts\backup.php`, start in =
`C:\…\student-management`.

### Restoring a dump

```powershell
mysql -u root -p student_management < storage\backups\backup_20260817_124852.sql
```

Each dump contains `DROP TABLE IF EXISTS` per table + `FOREIGN_KEY_CHECKS=0`,
so you can restore it into a fresh `student_management` database.

> Older snapshots also exist at the project's root `backups/` folder
> (e.g. `20260817_201334_student_management.sql` and the code zip
> `20260817_201628_student-management_code.zip`).

## Configuration cheatsheet

| File | What you may change |
|------|---------------------|
| `config/database.php` | DB host/port/name/user/password. |
| `config/school.php` | `name`, `short`, `currency` — flows into the sidebar, login, receipts, report cards, money formatting. |
| `config/permissions.php` | Role labels + the module grant matrix. |
| `config/sms.php` | `enabled`, `driver`, provider credentials. |

### Enabling real SMS

1. Set `driver` to `twilio` or `africastalking` and fill in that section's
   credentials (in `config/sms.php`), then set `'enabled' => true`.
2. Make sure cURL is enabled in PHP.
3. Delivery points: the "Also send as SMS" option in notifications and
   automatic absence notices. With driver `log` (default) everything is
   written to `storage/logs/sms.log` instead of being sent.

## Logs & troubleshooting

| File | When |
|------|------|
| `storage/logs/sms.log` | SMS outbox / failed sends (driver `log`). |
| `storage/logs/lan-server.log` | LAN PHP server stdout. |
| `storage/logs/lan-server-error.log` | LAN PHP server stderr — check here if it won't start. |
| PHP `error_log` (per `php.ini`) | PHP errors; `error_log()` is also used for audit-write failures. |

Common issues:

- **"Could not connect to MySQL"** on `php install.php` → wrong credentials in
  `config/database.php`, or MySQL isn't running.
- **Port already in use** (LAN script) → stop the other server or use
  `.\scripts\start-lan-server.ps1 -Port 9000`.
- **Firewall rule failed** → run PowerShell as Administrator (the script only
  opens Private + LocalSubnet).
- **CSRF/session errors on POST** → refresh the page so a fresh token is
  issued; the session cookie is httponly + SameSite=Lax (same-origin forms
  work normally).
- **Odd characters** → files should be UTF-8; the DB is utf8mb4.

> ⚠ Do **not** use the PHP development server for public internet hosting.

## Deploying to a web host

1. Upload the project so the host's document root points at `public/`. Keep
   `app/`, `config/`, `database/`, `storage/`, `scripts/` one level up and out
   of the web root.
2. Update `config/database.php` for the host's MySQL.
3. Create the schema + admin: `php install.php` via SSH, or import
   `database/migrations/*.sql` with phpMyAdmin (in order).
4. CSV import needs PHP `file_uploads` enabled and a writable upload temp dir.
5. HTTPS: use a reverse proxy / Let's Encrypt — the app sends security
   *headers* but intentionally does not force HTTPS.
6. Schedule `scripts/backup.php` with the host's cron.
7. Keep the `.htaccess` that ships inside `storage/backups/` — it blocks HTTP
   access to dump files.