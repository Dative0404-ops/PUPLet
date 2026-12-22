# PUP LET Reviewer

An adaptive web-based review system for the Licensure Examination for Teachers (LET), built for PUP students.

## ✨ Features

- **Reviewer catalog** — browse LET subjects, topics, and lessons; track lesson completion per student.
- **Practice quizzes** — topic drills with configurable item counts and optional per-quiz time limits.
- **Mock exam engine** — a 100-item simulation following the PRC blueprint (BEED and BSED weightings) with real-time countdown and auto-submit.
- **Decision Support System (DSS)** — analyses accuracy per subject/topic and recommends weak or untouched areas; admins tune the threshold and item limits.
- **Progress analytics** — attempt history, accuracy charts, and streaks on the student dashboard.
- **Study planner** — daily target items and dated study goals with completion tracking.
- **Bookmarks & question reports** — students save items for later and report faulty questions; admins triage reports.
- **Admin panel** — full CRUD for subjects, topics, and questions, plus a verification workflow (edited items must be re-verified) backed by a PostgreSQL audit trigger.
- **User management** — roles (student/admin), suspension/reactivation, and per-user activity summaries.
- **Site settings** — registration on/off, default study targets, DSS tuning, all editable at runtime.

## 🧰 Tech Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 12 (PHP 8.2+), MVC |
| Database | PostgreSQL 16 via Supabase (production) · SQLite (local dev & tests) |
| Frontend | Blade templates, vanilla CSS (PUP maroon design system), vanilla JavaScript |
| Testing | PHPUnit (feature + unit, in-memory SQLite) |

## 🚀 Quick Start

### 1. Prerequisites

- **PHP 8.2+** with the `pdo_pgsql` and `pdo_sqlite` extensions
- **Composer**
- **Node.js + npm** (for the frontend build)
- **PostgreSQL** client tools (`pg_dump`/`psql`) only if you want database backups

### 2. Installation (one command)

```bash
composer setup
```

This installs dependencies, creates `.env`, generates the app key, runs the
migrations, and builds the frontend assets.

<details>
<summary>Manual steps (equivalent)</summary>

```bash
git clone <repository-url>
cd Capstone
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install
npm run build
```

</details>

### 3. Running locally

```bash
php artisan serve
```

Visit `http://localhost:8000`.

**Demo accounts** (after seeding):

- Admin: `admin@letreviewer.test` / `password123`
- Student: `demo@letreviewer.test` / `password123`

## 🛠 Database Configuration

Environment behaviour is controlled entirely by `.env` (see `.env.example`,
which documents every key):

| Environment | `DB_CONNECTION` | Notes |
|---|---|---|
| Local development | `sqlite` (default) | Zero-setup file database |
| Tests | `sqlite` `:memory:` | Set in `phpunit.xml`; never touches real data |
| Production | `pgsql` | PostgreSQL 16 on Supabase |

For production, use the Supabase **session pooler** host
(`aws-0-<region>.pooler.supabase.com`) with the `postgres.<project-ref>`
username — the direct `db.<ref>.supabase.co` host is IPv6-only. See
[DATABASE_DOCUMENTATION.md](DATABASE_DOCUMENTATION.md) for the ERD, roles,
Row-Level Security policies, triggers, and backup/restore guides.

### Optional: local PostgreSQL for engine parity

Local dev defaults to SQLite for speed. To run the same engine locally as in
production, a Docker stack is included:

```bash
docker compose up -d
# then point the DB_* block in .env at 127.0.0.1:5433 (see docker-compose.yml)
php artisan migrate:fresh --seed
```

All PostgreSQL-only features (trigger, function, roles, RLS) run identically
against this stack, Supabase, and any plain PostgreSQL 16 server.

### Pushing local data up to Supabase

You can keep using fast SQLite locally and still get your data into Supabase:

```bash
php artisan db:sync-supabase
```

This copies every application table (users, subjects, questions, attempts, …)
from local SQLite into Supabase and skips rows that are already there, so
nothing is overwritten or deleted and the command is safe to re-run. It reads
the `SUPABASE_DB_*` values in `.env`.

### Backup & restore

```powershell
.\scripts\backup.ps1                                 # dump -> .\backups\
.\scripts\restore.ps1 .\backups\<dump-file>.sql      # guided restore
```

Credentials are read from `.env` — nothing is hardcoded in the scripts.

## 🧪 Testing

PHPUnit feature + unit tests, isolated in-memory so they never touch local or
live data:

```bash
php artisan test
```

## 🚢 Deployment

1. Provision a PostgreSQL database (Supabase) and fill the `DB_*` keys in the
   server's `.env` (see the production block in `.env.example`).
2. Install dependencies without dev packages and build assets:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
3. Apply the schema and cache the framework:
   ```bash
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
4. Point the web server's document root at `public/` and set
   `APP_ENV=production`, `APP_DEBUG=false`.
5. Take regular backups with `scripts/backup.ps1` (schedule it with Task
   Scheduler for automated snapshots).

## 📖 Documentation

- **[TECH_DOC.md](TECH_DOC.md)**: technical architecture, MVC request flow, and core logic (DSS / quiz engine / verification workflow).
- **[DATABASE_DOCUMENTATION.md](DATABASE_DOCUMENTATION.md)**: ERD, normalization, indexes with EXPLAIN examples, PostgreSQL function & trigger, database roles, Row-Level Security policies, and backup/restore.

## 👥 Roles

- **Student**: register, take quizzes, view analytics, and get personalized recommendations.
- **Administrator**: manage the question bank, subjects, users, and system settings.

## ⚖️ License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
