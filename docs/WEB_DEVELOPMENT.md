# Web Development — PUP LET Reviewer

This is the web-development reference and defense pack for the **COMP 016 Web
Development** final project. It traces the request lifecycle through the MVC
layers, documents the security posture, the API design, the deployment and
environment story, and the design decisions behind them — then maps all of it to
the COMP 016 rubric and lists the "what-if" drills for the individual
questioning.

The database-specific parts (RLS, backup/restore, schema) live in the companion
document [DATABASE_ADMINISTRATION.md](DATABASE_ADMINISTRATION.md). The two are
meant to be read together.

---

## 1. The request flow in MVC

The classic MVC pipeline is **route → middleware → controller → model → view**.
This project is an **API-only** Laravel app, so the "view" is not a Blade
template — it is a **React SPA** that renders JSON returned by **API Resources**.
Everything else in the chain is conventional Laravel.

```
  Browser (React SPA)
    │  apiFetch()  — credentials: include, X-XSRF-TOKEN, Accept: application/json
    ▼
  routes/api.php ................................. ROUTE
    │  the path is matched; the route's middleware stack is assembled
    ▼
  "api" middleware group ......................... MIDDLEWARE
    │  1. EnsureFrontendRequestsAreStateful   (first-party → session + CSRF)
    │  2. route middleware: auth:sanctum, suspended, throttle:*, signed
    │  3. ApplyRowLevelSecurityContext         (publishes identity to Postgres)
    ▼
  Form Request ................................... VALIDATION
    │  rules() run; a failure short-circuits to a 422 JSON response
    ▼
  Controller (thin) .............................. CONTROLLER
    │  $this->authorize(...)  →  Policy (route-level access control)
    │  delegates the work to a Service
    ▼
  Service ........................................ BUSINESS LOGIC
    │  the only place that knows the rules (state machines, filters, scoping)
    ▼
  Model (Eloquent) ............................... MODEL
    │  casts, relationships, state-machine write methods
    ▼
  PostgreSQL (+ Row Level Security) .............. DATA
    ▼
  API Resource ................................... VIEW (serialization)
    │  QuestionResource — decides exactly which fields leave the server
    ▼
  JSON  →  React (react-query cache)  →  components render
```

### A worked example — `GET /api/admin/questions?search=teacher`

1. **React.** The admin questions page calls `apiFetch("/admin/questions?search=teacher")`.
   `apiFetch` sets `credentials: "include"` and `Accept: application/json`; a GET
   is a safe method, so no CSRF token is attached. See `frontend/src/lib/api.ts`.
2. **Route.** `routes/api.php` matches the `/admin/questions` GET inside the
   `['auth:sanctum', 'suspended']` + `prefix('admin')` group → `QuestionController@index`.
3. **Middleware.** The `api` group runs `EnsureFrontendRequestsAreStateful`
   first (so a first-party SPA request gets a session), then `auth:sanctum`
   resolves `$request->user()`, then `suspended` rejects a suspended account,
   then the appended `ApplyRowLevelSecurityContext` publishes the caller's id to
   Postgres (`app.current_user_id`).
4. **Validation.** `ListQuestionsRequest` validates the query string (unknown
   filter values → 422); on success its `filters()` helper returns the clean
   array.
5. **Controller.** `QuestionController@index` is three lines: `authorize`,
   delegate, serialize. No business logic lives here.
6. **Policy.** `$this->authorize('viewAny', Question::class)` →
   `QuestionPolicy::viewAny()` → `$user->isAdmin()`.
7. **Service.** `QuestionService::paginate($filters)` composes the Eloquent
   query (subject/topic/difficulty/status/origin filters + the `ILIKE` search),
   orders by id desc, and paginates 20 per page.
8. **Model.** `Question` is an Eloquent model with enum casts and relationships;
   the query hits PostgreSQL, where RLS is a second net under the policy.
9. **Resource (the "view").** `QuestionResource::collection(...)` writes the
   exact JSON shape — no more, no less (verified answers, for instance, are never
   serialized for a list).
10. **React.** `react-query` caches the page and the table re-renders.

### A write example — `POST /api/admin/questions`

The same chain, with two differences that matter for the defense:

- **CSRF.** A POST is state-changing, so `apiFetch` guarantees an `XSRF-TOKEN`
  cookie exists (fetching `/sanctum/csrf-cookie` if not) and echoes it as
  `X-XSRF-TOKEN`. Laravel's `ValidateCsrfToken` (inside the stateful pipeline)
  checks it and answers **419** if it is missing or stale.
- **Validation → 422.** `StoreQuestionRequest` proves `subject_id` exists,
  `topic_id` belongs to that subject, `options` is exactly four of a kind,
  `correct_index` is 0–3, and `difficulty`/`bloom_level` are valid enum cases.
  A failure returns `422` with a per-field `errors` object the form renders.
- On success the controller returns **201** with a `QuestionResource`.

### MVC mapping

| MVC layer | In this project | Where |
| --- | --- | --- |
| **Model** | Eloquent models, casts, state-machine write methods | `backend/app/Models/*` |
| **View** | React SPA + JSON API Resources (no Blade/Livewire) | `frontend/src/**`, `backend/app/Http/Resources/*` |
| **Controller** | Thin controllers: authorize → delegate → serialize | `backend/app/Http/Controllers/**` |
| Route | `routes/api.php` | `backend/routes/api.php` |
| Middleware | Sanctum stateful pipeline, `auth:sanctum`, `suspended`, `throttle:*`, RLS context | `backend/bootstrap/app.php`, `backend/app/Http/Middleware/*` |

**Why no Blade?** The project is a single-page app, so the browser needs JSON,
not HTML. Keeping the backend a pure JSON API means the same API can serve the
React SPA, a future mobile client, or the AI service without a rewrite. Rule
enforced from day one: *never use Blade for UI; Laravel returns JSON only.*

---

## 2. Design decisions (the "why", for the individual questioning)

**API-only, SPA on top.** One JSON contract, many possible clients. Views are
React components; the server never renders HTML, so there is no server-side
template to attack and no server-side session to leak into markup.

**Sanctum SPA cookie auth, not bearer tokens.** The SPA is first-party, so it
gets an HttpOnly session cookie plus a readable `XSRF-TOKEN` cookie. This gives
real **CSRF protection** for the browser while avoiding tokens sitting in
`localStorage`. `EnsureFrontendRequestsAreStateful` is prepended to the `api`
group, and `SANCTUM_STATEFUL_DOMAINS` lists the SPA origins.

**Validation in Form Requests, authorization in Policies, logic in Services.**
A binding convention. It means a controller is a map, not a rulebook: you read a
request and see *what it does* and *who may do it* at a glance. Validation is one
class per request (`StoreQuestionRequest`, `LoginRequest`, …); authorization is
one policy per model (`QuestionPolicy`, `UserPolicy`, …).

**State is a machine, not an attribute.** `status`, `role` and `suspended_at` are
deliberately **not mass assignable**. They change only through explicit model
methods (`Question::setReviewStatus()`, `User::changeRole()`,
`ExamAttempt::finalize()`, `Document::setStatus()`) that go through `forceFill`.
Request input can therefore *never* move a row into a privileged state. This is
what makes the audit columns (`verified_by`, `verified_at`, `archived_at`)
trustworthy.

**Enums as PHP classes, stored as strings.** `difficulty`, `status`, `role`,
`mode`… are PHP enums cast onto `varchar` columns. `Rule::enum()` guards every
write at the edge. (The database-side rationale — why not a Postgres `ENUM`
type — is in the companion DB document, §3.)

**No hard delete for authored content.** Questions *archive*, they do not delete
— exams may already cite them. The route table says so: there is no
`DELETE /questions/{id}`, only `/archive` and its inverse.

**Thin controllers, one public method per action.** RESTful controllers
(`index/store/show/update/destroy`) plus named extras (`archive`, `verify`). No
resource controllers with hidden behaviour.

---

## 3. Unit testing (PHPUnit)

Automated tests use **PHPUnit 11** (`phpunit/phpunit ^11.5`). The suite is mostly
**feature tests** — the rubric's "unit testing" is read as *automated tests with
PHPUnit*, and feature tests exercise more of the flow per assertion.

```powershell
cd backend
php artisan test              # 148 passed (679 assertions)
php artisan test --filter=Question
```

| Kind | Example | Covers |
| --- | --- | --- |
| Feature | `tests/Feature/Admin/QuestionManagementTest.php` | every question endpoint: filters, 422s, archive/restore, verify/reject, authorization (403/401) |
| Feature | `tests/Feature/Auth/*` | register, login, password reset, verification, suspended accounts |
| Feature | `tests/Feature/Exam/*` | exam delivery, attempt lifecycle, shuffle + server-side timing |
| Unit | `tests/Unit/DssServiceTest.php` | the dashboard decision-support maths in isolation |

The suite runs on **SQLite in memory** (`backend/phpunit.xml`), so anything
Postgres-only is driver-gated in the code — which is itself a design decision
documented in the DB pack. The Postgres path is validated separately with
`php artisan migrate:fresh --seed` against the Docker database.

**Each test exercises the flow end to end:** arrange (factory) → act (HTTP call)
→ assert (status, JSON shape, database state). One test per endpoint is a
standing convention.

---

## 4. Validation and mass assignment

### Validation — Form Requests

18 Form Requests, one per write path: `backend/app/Http/Requests/**`. Controllers
call `$request->validated()` and nothing else — unvalidated input never reaches a
service or model. Examples of rules doing real work:

- `subject_id => ['required','integer','exists:subjects,id']`
- `topic_id` — `Rule::exists('topics','id')->where('subject_id', $this->input('subject_id'))`
  (a topic must belong to the chosen subject).
- `options => ['required','array','size:4']` and `correct_index => ['between:0,3']`.
- `difficulty => [Rule::enum(Difficulty::class)]`, and
  `status => [Rule::in(QuestionStatus::assignableValues())]` — the enum itself
  decides which states a client may request.
- File uploads: `StoreDocumentRequest` enforces PDF mime + size, ≤ 20 files.

See `StoreQuestionRequest::rules()` for the canonical example.

### Mass assignment — the `$fillable` boundary

Privilege fields are absent from `$fillable` on purpose and written only through
`forceFill` methods. From `User`:

```php
protected $fillable = ['name', 'email', 'password'];   // role, suspended_at NOT here

public function changeRole(Role $role): void { $this->forceFill(['role' => $role])->save(); }
public function suspend(): void              { $this->forceFill(['suspended_at' => now()])->save(); }
```

`role` and `suspended_at` are cast (`Role::class`, `datetime`) and hidden from
generic serialization. The registration flow can never self-promote, because even
if a request smuggled `role=admin` into the body, mass assignment would silently
drop it. The only path to a privileged write is a greppable `forceFill` call.

---

## 5. API design

**Style.** RESTful, JSON-only, under `/api`. Plural nouns, kebab-case segments,
route-model binding (`{question}`, `{attempt}`). Literal segments are declared
before wildcards so they are matched first (see the comment block in
`routes/api.php`).

**Serialization.** Every response body is an **API Resource** — the exact wire
shape is a deliberate, reviewable file in `backend/app/Http/Resources/`. A list
never leaks fields a detail view withholds.

**Status codes.**

| Code | Meaning here |
| --- | --- |
| 200 | read / update OK |
| 201 | resource created (`POST`) |
| 204 | no content (logout, deletes) |
| 401 | unauthenticated (`auth:sanctum`) |
| 403 | authenticated but not allowed (Policy), or `account_suspended` |
| 404 | route-model binding found nothing |
| 419 | CSRF token missing/stale |
| 422 | validation failed (`{message, errors:{field:[…]}}`) |
| 429 | rate limited |

**Error envelope.** Laravel's default validation shape plus a domain code where
it helps — e.g. a suspended account returns
`{"message": "...", "code": "account_suspended"}` so the SPA can react to the
*reason*, not just the status (a bare 403 is indistinguishable from a role
failure). All exceptions render as JSON because
`shouldRenderJsonWhen(fn ($r) => $r->is('api/*') || $r->expectsJson())` is set in
`bootstrap/app.php`.

**Endpoint catalogue** (all JSON):

| Area | Endpoints |
| --- | --- |
| Health | `GET /api/health` |
| Auth | `POST /api/auth/{register,login,forgot-password,reset-password}`, `POST /api/auth/logout`, `GET/POST /api/auth/email/verify/{id}/{hash}`, `POST /api/auth/email/verification-notification` |
| Profile | `GET /api/user`, `PATCH /api/profile`, `PUT /api/profile/password` |
| Admin · users | `GET /api/admin/users`, `PATCH /api/admin/users/{user}/role`, `POST/DELETE /api/admin/users/{user}/suspend` |
| Admin · taxonomy | `GET /api/admin/subjects` |
| Admin · questions | `GET/POST /api/admin/questions`, `GET/PATCH /api/admin/questions/{question}`, `POST/DELETE /api/admin/questions/{question}/archive`, `POST /api/admin/questions/{question}/verify`, `/reject` |
| Admin · documents | `GET/POST /api/admin/documents`, `GET /api/admin/documents/{document}`, `/pages`, `/history`, `/preview`, `/download`, `PATCH/DELETE /api/admin/documents/{document}` |
| Exams | `GET /api/exams/setup`, `GET/POST /api/exams`, `GET /api/exams/{exam}` |
| Attempts | `GET /api/attempts`, `POST /api/exams/{exam}/attempts`, `GET /api/attempts/{attempt}`, `/results`, `PATCH /api/attempts/{attempt}/answers`, `POST /api/attempts/{attempt}/submit`, `/retake` |
| Dashboard | `GET /api/dashboard`, `GET/PUT /api/study-goal` |

**Versioning.** None. There is a single first-party client, so a URL version
prefix would be speculative. If a breaking change were needed, the decisions above
make it cheap: bump the resource, add a route group.

---

## 6. Security

The rubric names four protections. Each is present and pointed at code.

### CSRF

`EnsureFrontendRequestsAreStateful` is prepended to the `api` group, so
first-party requests — those whose `Origin`/`Referer` matches
`SANCTUM_STATEFUL_DOMAINS` — run Laravel's `ValidateCsrfToken`. The SPA primes the
token via `GET /sanctum/csrf-cookie`, reads the `XSRF-TOKEN` cookie, and echoes it
as `X-XSRF-TOKEN` on every mutating request (`frontend/src/lib/api.ts`). `apiFetch`
fetches a fresh token automatically if a mutating request is made with none (the
cold-start / expired-session case). CORS is locked down:
`allowed_origins => [env('FRONTEND_URL')]` and `supports_credentials => true`
(`backend/config/cors.php`).

### XSS

Two independent layers:

1. The server returns **JSON only** — there is no HTML template for an attacker's
   payload to be injected into.
2. React **escapes all interpolated text by default**, and the codebase contains
   no raw-HTML escape hatches. Verified: a search for
   `dangerouslySetInnerHTML`, `innerHTML` and `eval(` across `frontend/src`
   returns **no matches**. Even admin-supplied question text and PDF-extracted
   transcripts are rendered as text nodes, never as markup.

### SQL injection

All database access goes through **Eloquent / the query builder with bound
parameters**. The one hand-written fragment — the question free-text search —
still binds its value and escapes LIKE wildcards, from `QuestionService`:

```php
$query->whereRaw(
    "body {$operator} ? escape '\\'",           // operator is a code-chosen literal
    ['%'.addcslashes($term, '\\%_').'%'],       // the user's term is a bound parameter
);
```

`$operator` is `ilike`/`like`, selected from the driver name in code — never from
input. Column names in `orderBy`/filters are hard-coded; only *values* are ever
bound. Raw user input is never interpolated into SQL.

### Authentication & roles

- Auth guard `auth:sanctum`; passwords hashed via the `password => hashed` cast
  (bcrypt, `BCRYPT_ROUNDS=12`).
- Authorization is per-model **Policies** (`app/Policies/*`), each checked in the
  controller with `$this->authorize(...)`. Example: `QuestionPolicy::viewAny()`
  returns `$user->isAdmin()`.
- Roles are the `Role` enum (`admin` | `student`), cast on the model and never
  mass assignable (§4).
- Suspended accounts are blocked by the `suspended` middleware from everything
  except logout (`EnsureUserIsNotSuspended`).
- Auth routes are **rate-limited** by named limiters registered in
  `AppServiceProvider` (`throttle:auth-login`, `auth-register`,
  `auth-password`, `auth-verification`).
- Email verification links are `signed` (tamper-proof) **and** validated against
  the signed-in user.
- Underneath all of it, **PostgreSQL RLS** scopes candidate-owned rows at the
  database layer — a second net the application cannot bypass. Full detail in
  [DATABASE_ADMINISTRATION.md](DATABASE_ADMINISTRATION.md) §5.

### File uploads

`POST /api/admin/documents` is the upload path. `StoreDocumentRequest` enforces
PDF mime type, a size cap, and at most 20 files per batch. Files land on the
**private** `local` disk (`storage/app/private/documents`) — never under
`public/` — and are only served by the authorized `preview`/`download` controller
actions. Full policy in [DATABASE_ADMINISTRATION.md](DATABASE_ADMINISTRATION.md) §6.

---

## 7. Deployment settings and environment configuration

### Configuration comes from the environment

No secrets or hosts are hard-coded: everything is read from `.env` and centralised
in `backend/config/*`. Each app ships a `.env.example` documenting every key
(`backend`, `frontend`, `ai-service`).

### Environment matrix

| | Local (dev) | Staging | Production |
| --- | --- | --- | --- |
| `APP_ENV` | `local` | `staging` | `production` |
| `APP_DEBUG` | `true` | `false` | `false` |
| `APP_URL` | `http://localhost:8000` | staging host | `https://…` |
| DB | Docker `let_reviewer` @ 5433 | staging DB | prod DB, `DB_SSLMODE=require` |
| DB role | owner | runtime role + RLS | runtime role + RLS |
| `QUEUE_CONNECTION` | `database` | `database` | `database` (supervised worker) |
| `FILESYSTEM_DISK` | `local` | `local`/`s3` | `s3` |
| `SESSION_SECURE_COOKIE` | `false` | `true` | `true` |
| Frontend | `npm run dev` (Vite) | `npm run build` → static | `npm run build` → static/CDN |

### Deploy steps (backend)

```powershell
composer install --no-dev --optimize-autoloader
php artisan down
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan view:cache          # or: php artisan optimize
php artisan storage:link        # public disk only; uploads stay on the private disk
php artisan up
```

- **Caching matters.** `config:cache` / `route:cache` / `optimize` cut boot time
  measurably in production. They are *not* run locally, where they only get in the
  way of edits.
- **Queues must be supervised.** The PDF pipeline is queue-driven
  (`ExtractDocumentJob`). In production a long-running
  `php artisan queue:work` sits under a process manager (systemd / Supervisor /
  the platform's worker) — a worker that dies leaves uploads stuck at `uploaded`.
- **Maintenance window.** `php artisan down` before a schema change and
  `php artisan up` after; pair it with a backup (see the DB pack §7).

### Deploy steps (frontend)

```powershell
cd frontend
npm ci
npm run build        # tsc -b && vite build  → static ./dist
```

`dist/` is served by the web server / CDN; `VITE_API_URL` is baked at build time,
so it is set per environment before the build.

### Host consistency (a real gotcha, documented)

Cookies are scoped by host and ignore ports. `localhost:5173` and `localhost:8000`
share cookies; `127.0.0.1` and `localhost` do not. In every environment,
`APP_URL`, `VITE_API_URL`, `VITE_APP_URL`, `SESSION_DOMAIN` and
`SANCTUM_STATEFUL_DOMAINS` must agree on the **same top-level host**, or the
session cookie is dropped and the SPA appears to be logged out.

### The AI service

FastAPI runs under `uvicorn` behind a process manager; Laravel reaches it via
`AI_SERVICE_URL` (`config/services.php`). It only *reads* the database Laravel
writes, and can run without the DB for its `GET /health` check.

---

## 8. "What if" / live change scenarios

App-level drills for the individual questioning — each is a short, safe change.

- **"What if we add a field to a question?"** → one migration (nullable or
  defaulted), one rule in `StoreQuestionRequest`/`UpdateQuestionRequest`, one line
  in `QuestionResource`, one line in the factory, one test. Five files, same PR.
- **"What if a suspended admin is mid-session?"** → the `suspended` middleware
  returns `403 {code: account_suspended}` on the next request; login/register/logout
  stay open so they can end the session.
- **"What if the CSRF token expires while the tab is open?"** → `apiFetch` sees no
  `XSRF-TOKEN` cookie on a mutating call and re-primes it automatically — no 419
  reaches the user.
- **"What if we add a second front-end origin?"** → add it to
  `SANCTUM_STATEFUL_DOMAINS` and to the CORS `allowed_origins`; no code change.
- **"What if a student calls an admin endpoint?"** → the Policy's `authorize()`
  aborts with **403**; the route's `auth:sanctum` already handled the guest (401).
- **"What if the queue worker dies?"** → uploads stall at `uploaded`; restarting
  `queue:work` drains the backlog (jobs are in the `jobs` table, not in memory).
- **"What if we must return to a previous release?"** → `APP_ENV`-appropriate
  restore of the pre-deploy dump (DB pack §7) plus `php artisan migrate:rollback`.

---

## 9. Rubric self-assessment (COMP 016)

| Criterion | Weight | Evidence | Self-check |
| --- | --- | --- | --- |
| **Functionality & Correctness** | 40% | Full feature set (auth, roles, question bank, exams, dashboard, PDF pipeline); 148 PHPUnit tests (679 assertions); input validated, errors graceful | Strong |
| **Database Design & Integration (PostgreSQL)** | 20% | 3NF schema, explicit cascade policy, indexes + GIN trigram, RLS, Eloquent relationships, migrations for every table | Strong — see DB pack |
| **Code Quality & Best Practices** | 20% | MVC separation (thin controllers, Services, Form Requests, Policies); PHP enums; DRY resources; 15/16 feature-test files one-per-endpoint; frontend oxlint + strict TS | Strong (note: `laravel/pint` is installed but not yet gated as a pre-commit step) |
| **Documentation & Presentation** | 10% | `README.md`, `PROJECT_OVERVIEW.txt`, this doc, DB pack, inline migration/middleware commentary | Strong |
| **Timeliness & Compliance** | 10% | Every table has migration + factory + seeder; binding conventions held throughout | Complete |
| **Individual — Understanding of Design Decisions** | 35% | §1 (MVC), §2 (design), §4 (validation/mass assignment) | Ready |
| **Individual — Code Tracing** | 35% | §1 worked examples; the layer table; the endpoint catalogue in §5 | Ready |
| **Individual — Applied "What-If"** | 15% | §8 scenarios | Ready |
| **Individual — Clarity of Communication** | 15% | this document, structured top to bottom | Ready |

**Topic coverage** (from the project brief):

| Topic | Where |
| --- | --- |
| Request flow in MVC | §1 |
| Unit testing (PHPUnit) | §3 |
| Validation & mass assignment (CRUD ≥ 2 entities) | §4 (questions, documents, users, subjects, exams) |
| API design | §5 |
| Deployment settings & environment configuration | §7 |
| File uploads & validation | §5 (Security → file uploads), §4 |
| Security: CSRF, XSS, SQL injection, auth roles | §6 |

---

## 10. Reference — files that implement all of the above

| Concern | File(s) |
| --- | --- |
| Routes | `backend/routes/api.php` |
| Middleware pipeline | `backend/bootstrap/app.php`, `backend/app/Http/Middleware/*` |
| Controllers (thin) | `backend/app/Http/Controllers/**` |
| Services (business logic) | `backend/app/Services/*` |
| Form Requests (validation) | `backend/app/Http/Requests/**` |
| Policies (authorization) | `backend/app/Policies/*` |
| Models & casts | `backend/app/Models/*`, `backend/app/Enums/*` |
| API Resources (view) | `backend/app/Http/Resources/*` |
| Frontend request client | `frontend/src/lib/api.ts` |
| CORS | `backend/config/cors.php` |
| Env keys | `backend/.env.example`, `frontend/.env.example`, `ai-service/.env.example` |
| Tests | `backend/tests/**`, `ai-service/tests/*` |
| Database administration | `docs/DATABASE_ADMINISTRATION.md` |
