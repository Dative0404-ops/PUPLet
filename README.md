# PUP LET Reviewer

Licensure Exam for Teachers review platform. Monorepo with three applications plus a
containerised database:

```
/backend       Laravel 12 API only (Sanctum, SPA cookie auth)   -> http://localhost:8000
/frontend      React + Vite + TS + Tailwind + shadcn/ui         -> http://localhost:5173
/ai-service    Python FastAPI (embeddings / RAG)                -> http://localhost:8001
docker-compose.yml   PostgreSQL 16 + pgvector                   -> localhost:5433
```

Current state: **Phases 0–6 complete** — auth and roles, the subject/question bank,
exam delivery, the dashboard/DSS, and the PDF extraction pipeline. Full status and
schema history: [PROJECT_OVERVIEW.txt](PROJECT_OVERVIEW.txt).

Defense packs (rubric-mapped):
- Web development — request lifecycle, MVC, security, API design, deployment:
  [docs/WEB_DEVELOPMENT.md](docs/WEB_DEVELOPMENT.md).
- Database administration — Row Level Security, backup/restore, environments:
  [docs/DATABASE_ADMINISTRATION.md](docs/DATABASE_ADMINISTRATION.md).

---

## Conventions (binding rules)

**Backend**
- API only. No Blade, no server-rendered UI. All responses are JSON (API Resources).
- Validation in Form Requests, authorization in Policies, business logic in Services. Controllers stay thin.
- `role`, `suspended_at`, and any privilege field are **never** mass assignable, and are never exposed on a generic user payload.
- Every auth route (including password reset) is rate-limited.
- Every table ships with migration + factory + seeder.
- `questions` must have: `difficulty` (easy|medium|hard), `source_document_id`, `source_page`, `status`, `origin` (manual|ai).
- Exam delivery randomizes both question order and answer choices.
- Write a feature test for every endpoint.

**Frontend**
- Design tokens come **only** from `frontend/src/styles/tokens.css`. No hard-coded colors anywhere else — including Tailwind arbitrary values.
- `src/index.css` maps tokens into Tailwind's theme namespace, so `bg-primary`, `text-muted-foreground`, `border-border` etc. are token-backed.

**Database**
- PostgreSQL 16 + pgvector. Laravel owns the schema; the AI service reads it.

---

## Quick start

Each service has its own `.env.example`. Copy it to `.env` before running.

### 1. Database (Docker)

```powershell
docker compose up -d db
docker compose ps                      # wait for STATUS = healthy
```

The container publishes **5433** on the host to avoid colliding with a native PostgreSQL
already listening on 5432. `docker/postgres/init/01-extensions.sql` creates the `vector`
extension automatically the first time the volume is empty.

If you'd rather use a native server, set `DB_PORT=5432` (or your port) in `backend/.env`
and `ai-service/.env`, then create the database by hand:

```sql
CREATE DATABASE let_reviewer;
\c let_reviewer
CREATE EXTENSION IF NOT EXISTS vector;
```

### 2. Backend

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

- Health: `GET http://localhost:8000/api/health` → `{"status":"ok","service":"backend"}`
- Verify: `php artisan route:list`, `php artisan test`

> Sandbox note: Composer's default home (`%LOCALAPPDATA%\Composer`) can be write-restricted
> here. If `composer install` fails with `Permission denied`, isolate it first:
> `$env:COMPOSER_HOME="$PWD\.composer-home"; $env:COMPOSER_CACHE_DIR="$PWD\.composer-cache"`

### 3. Frontend

```powershell
cd frontend
npm install
Copy-Item .env.example .env
npm run dev
```

- Verify: `npx tsc --noEmit`, `npm run build`

### 4. AI service

```powershell
cd ai-service
python -m venv .venv
.\.venv\Scripts\python -m pip install -r requirements.txt
Copy-Item .env.example .env
.\.venv\Scripts\python -m uvicorn app.main:app --port 8001
```

- Health: `GET http://localhost:8001/health` (no DB needed), `GET /health/db` (needs Postgres)
- Verify: `.\.venv\Scripts\python -m pytest -q`

---

## Authentication: Sanctum SPA cookie auth

First-party requests from the SPA use **session cookies**, not bearer tokens.
`EnsureFrontendRequestsAreStateful` is prepended to the `api` middleware group, and any
host in `SANCTUM_STATEFUL_DOMAINS` is treated as first-party.

Flow:
1. SPA calls `primeCsrfCookie()` → `GET /sanctum/csrf-cookie` (issued by Sanctum).
2. `apiFetch` reads the `XSRF-TOKEN` cookie and echoes it back as `X-XSRF-TOKEN` on
   every request, with `credentials: "include"` so the session cookie is stored and sent.
3. `GET /api/user` is guarded by `auth:sanctum` and returns a `UserResource`.

**Host consistency matters.** Cookies are scoped by host and ignore ports, so
`localhost:5173` and `localhost:8000` share them, but `127.0.0.1` and `localhost` do not.
Point `APP_URL`, `VITE_API_URL`, `VITE_APP_URL`, `SESSION_DOMAIN`, and
`SANCTUM_STATEFUL_DOMAINS` at the same top-level host or the cookie will be dropped.

Login, logout, registration, email verification and password reset are all built,
under `/api/auth/*` — see `backend/routes/api.php`.

---

## Ports

| Service | Host port | Notes |
| --- | --- | --- |
| Laravel API | 8000 | `php artisan serve` |
| Vite dev server | 5173 | CORS-allowed via `FRONTEND_URL` |
| FastAPI | 8001 | uvicorn |
| PostgreSQL (Docker) | 5433 | container 5432; native PG lives on 5432 |
