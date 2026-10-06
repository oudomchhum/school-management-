# Documentation — School Management System

This folder is the full documentation for the **International English Language
School — Management System** (`student-management/`). It is written from the
actual codebase, so every table, endpoint and class referenced here exists.

## Documentation index

| Document | What it covers |
|----------|----------------|
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | System design: layers, request lifecycle, every file in the project, conventions, frontend behaviour. |
| [`DATABASE.md`](DATABASE.md) | Complete MySQL schema: all 41 tables, columns, keys, indexes, relationships, migrations and seed data. |
| [`MODULES.md`](MODULES.md) | Module-by-module reference: purpose, access (roles), pages, controllers, models, services and key flows. |
| [`ROUTES_API.md`](ROUTES_API.md) | The canonical route table: every page → controller → service mapping. |
| [`SECURITY.md`](SECURITY.md) | Every security control and where it lives in the code. |
| [`OPERATIONS.md`](OPERATIONS.md) | Setup, install, LAN serving, backups, SMS gateway configuration, deployment and troubleshooting. |
| [`DEVELOPMENT.md`](DEVELOPMENT.md) | How to extend the system: add a module, table, page or route; conventions and reference values. |

## Quick start (3 commands)

```powershell
# 1. Install the database (WARNING: drops and recreates the DB)
php install.php

# 2. (Optional) load demo data on the fresh install
php database/seeders/seed_demo.php

# 3. Run locally
php -S localhost:8000 -t public
```

Open `http://localhost:8000/` and log in with **admin / admin123**.

## Conventions used in these documents

- `app/Models` classes map to DB tables; `app/Services` contain business logic;
  `app/Controllers` are thin request handlers; `public/*.php` pages are the views.
- Module names match the strings passed to `PermissionMiddleware::handle(<module>)`
  and the keys in `config/permissions.php`.
- Academic year format is `YYYY/YYYY` (e.g. `2026/2027`); term names are free-form
  but the system uses `Term 1`, `Term 2`, `Term 3`.
- Money is stored as `DECIMAL` and rendered via the `money()` helper with the
  currency configured in `config/school.php`.