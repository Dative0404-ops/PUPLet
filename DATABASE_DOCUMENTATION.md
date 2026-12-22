# PUP LET Review — Database Documentation & Audit

This document describes the database design, administration features, and
integration used by the PUP LET Reviewer. It is the companion to
[TECH_DOC.md](TECH_DOC.md), which covers the application architecture.

## 1. Environments

| Environment | Engine | Connection | Purpose |
|---|---|---|---|
| Local development | SQLite (file) | `DB_CONNECTION=sqlite` | Fast coding; no server needed |
| Automated tests | SQLite (in-memory) | `phpunit.xml` | Isolated; never touches live data |
| Production | PostgreSQL 16 (Supabase, Singapore) | session pooler host, `postgres.<project-ref>` user | Live data |

The same migration set builds both engines. PostgreSQL-only features
(functions, triggers, roles, Row-Level Security) are guarded with
`DB::getDriverName() === 'pgsql'` checks so they are simply skipped on SQLite.

## 2. Entity Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ QUIZ_ATTEMPTS : takes
    USERS ||--o{ STUDY_GOALS : sets
    USERS ||--o{ QUESTION_BOOKMARKS : saves
    USERS ||--o{ QUESTION_REPORTS : files
    USERS ||--o{ LESSON_PROGRESS : tracks
    USERS ||--o{ QUESTIONS : verifies

    SUBJECTS ||--o{ TOPICS : contains
    TOPICS ||--o{ QUESTIONS : holds
    TOPICS ||--o{ QUIZZES : holds
    TOPICS ||--o{ LESSONS : holds
    LESSONS ||--o{ LESSON_PROGRESS : "is tracked by"

    QUIZZES ||--o{ QUIZ_ATTEMPTS : "is taken in"
    QUIZ_ATTEMPTS ||--o{ QUIZ_ATTEMPT_ANSWERS : contains
    QUESTIONS ||--o{ QUIZ_ATTEMPT_ANSWERS : "is answered in"
    QUESTIONS ||--o{ QUESTION_BOOKMARKS : "is saved as"
    QUESTIONS ||--o{ QUESTION_REPORTS : "is reported in"

    SETTINGS {
        string key PK
        text value
    }
    AUDIT_LOGS {
        bigint id PK
        bigint user_id FK
        string event
        jsonb payload
    }
    FEEDBACKS {
        bigint id PK
        string category
        text message
    }
```

Full entity/attribute detail is defined by the migrations in
`database/migrations` (20 migrations, each reversible via `down()`). A
schema-only SQL dump of the live production database is committed at
`database/schema/postgres-schema.sql`.

## 3. Normalization, Keys, and Relationships

The schema follows **Third Normal Form (3NF)**: every non-key column depends on
the key, the whole key, and nothing but the key.

- **Primary keys**: every table has an auto-incrementing `id` (`bigserial` on
  PostgreSQL).
- **Foreign keys**: enforced on all relationships (17 FK constraints), e.g.
  `quiz_attempts.user_id -> users.id`, `questions.topic_id -> topics.id`.
- **Cascading deletes**: child records are cleaned up automatically when a
  parent is deleted.
- **Junction tables**: `quiz_attempt_answers` resolves the many-to-many
  relationship between attempts and questions; `question_bookmarks` does the
  same for users and questions.
- **Uniqueness**: e.g. `subjects.name` unique per area, `topics.name` unique
  per subject, `settings.key` unique.

## 4. Indexes and Performance

- **Primary keys**: automatic indexes on all `id` columns.
- **Composite index**: `idx_attempt_results` on
  `quiz_attempt_answers (quiz_attempt_id, is_correct)` — speeds up score
  calculation and the "mistake retry" feature.
- **Search indexes**: `(topic_id, sort_order)` on `questions` for fast catalog
  rendering, plus lookup indexes on every foreign key.

### Reading EXPLAIN output

```sql
EXPLAIN ANALYZE SELECT * FROM quiz_attempt_answers
WHERE quiz_attempt_id = 1 AND is_correct = false;
```

```text
Index Scan using idx_attempt_results on quiz_attempt_answers
  (cost=0.29..8.31 rows=1 width=45)
  Index Cond: ((quiz_attempt_id = 1) AND (is_correct = false))
```

*Interpretation: the planner uses `idx_attempt_results` instead of a full
table scan, so score recomputation stays near-instant.*

## 5. Postgres Function and Trigger

Implemented in migration `2026_10_27_162608_enhance_database_features.php`
(PostgreSQL only).

- **Function**: `log_question_verification()`
  - Fires when a question's `verified_at` changes from `NULL` to a value.
- **Trigger**: `trg_question_verified`
  - `AFTER UPDATE ON questions`
  - Inserts a row into `audit_logs` capturing the reviewer ID, the question
    ID, and the verification time as a `jsonb` payload.

This is demonstrated live: verifying a question in the admin panel produces a
new `audit_logs` row (queryable with `SELECT * FROM audit_logs ORDER BY id DESC;`).

## 6. Roles and Privileges

### 6.1 Database-level roles (PostgreSQL)

Migration `2026_12_22_000001_add_database_roles_and_rls.php` creates two
least-privilege **group roles** (NOLOGIN — mint real LOGIN users from them):

| Role | Privileges | Intended use |
|---|---|---|
| `app_readonly` | `SELECT` on all tables in `public` (plus default privileges for future tables) | Reporting / analytics users |
| `app_readwrite` | `SELECT, INSERT, UPDATE, DELETE` on all tables + `USAGE, SELECT` on sequences | The application itself, if you choose not to connect as the owner |

Create a login user from a group role when needed:

```sql
CREATE USER reporting_user WITH LOGIN PASSWORD '...' IN ROLE app_readonly;
```

`ALTER DEFAULT PRIVILEGES` ensures tables created by future migrations inherit
the same grants automatically.

### 6.2 Application-level roles

Role-Based Access Control is enforced in the application layer:

- **Admin**: full CRUD over questions, subjects, topics, users, and settings.
- **Student**: read-only catalog, create quiz attempts, manage own profile,
  bookmarks, goals, and reports.
- **Enforcement**: the `admin` middleware alias
  (`app/Http/Middleware/EnsureUserIsAdmin.php`) guards every `/admin` route
  and returns 404 for non-admins; ownership checks use inline
  `abort_if`/`abort_unless` guards (14 sites). Roles and suspension dates are
  deliberately excluded from the `User::$fillable` mass-assignment list and
  are only set through explicit `forceFill()` calls.

## 7. Row-Level Security (RLS)

The same migration enables **Row-Level Security** on the sensitive tables and
defines the following policies:

| Table | Policy | Command | Rule |
|---|---|---|---|
| `audit_logs` | `admins_can_view_audit_logs` | SELECT | `current_setting('app.user_role', true) = 'admin'` |
| `quiz_attempts` | `students_view_own_attempts` | SELECT | `user_id::text = current_setting('app.user_id', true)` |
| `quiz_attempts` | `admins_manage_all_attempts` | ALL | `current_setting('app.user_role', true) = 'admin'` |
| `feedbacks` | `anyone_can_submit_feedback` | INSERT | `WITH CHECK (true)` — the contact form is anonymous |
| `feedbacks` | `admins_can_view_feedback` | SELECT | `current_setting('app.user_role', true) = 'admin'` |

**How the session context is published:** the `SetDatabaseContext` middleware
(`app/Http/Middleware/SetDatabaseContext.php`, registered in
`bootstrap/app.php`) runs on every web request and executes

```sql
SELECT set_config('app.user_id', ?, false), set_config('app.user_role', ?, false);
```

with the signed-in user's ID and role (guests get `0` / `student`). This keeps
the values correct even across the reused persistent database connections.

**Why the app is not blocked by these policies:** the application connects as
the *table owner*, and PostgreSQL exempts table owners from RLS unless
`FORCE ROW LEVEL SECURITY` is set — the same model Supabase uses for its
`service_role` key. The policies are defence-in-depth: they bind any
*non-owner* role (e.g. a user created from `app_readonly`) without changing
application behaviour.

## 8. Backup and Restore

Scripts live in `/scripts` and read all connection settings from `.env`
(`SUPABASE_DB_*`, falling back to `DB_*`) — no credentials are hardcoded in
the repository.

```powershell
# Full logical backup -> .\backups\database_backup_<timestamp>.sql
.\scripts\backup.ps1

# Restore a dump (asks you to type RESTORE first)
.\scripts\restore.ps1 .\backups\database_backup_20261222_120000.sql
```

Requirements: `pg_dump` / `psql` on the PATH (the scripts also probe
`C:\Program Files\PostgreSQL\<version>\bin`). Dumps are created with
`--no-owner --no-privileges` so they restore into any role; restores run with
`ON_ERROR_STOP=1` so a broken restore fails loudly instead of half-completing.

The `backups/` folder is git-ignored — never commit dumps; they contain user data.

## 9. Laravel Integration

- **Connections**: defined in `config/database.php` — the default `pgsql`
  connection uses the standard `DB_*` `.env` keys; a second `supabase`
  connection (`SUPABASE_DB_*` keys) is the target for `db:sync-supabase`.
- **Persistent connections**: both Postgres connections set
  `PDO::ATTR_PERSISTENT => true`, skipping the per-request TCP + TLS + pooler
  handshake.
- **Migrations**: `php artisan migrate` applies all 20 migrations to
  PostgreSQL directly (verified with `migrate:status`).
- **Eloquent ORM**: all reads/writes go through Eloquent models; the few raw
  SQL fragments are static aggregates or bound parameters only.
- **Per-request context**: the `SetDatabaseContext` middleware (see §7).

## 10. Design Decisions

- **SQLite locally, PostgreSQL in production**: instant, zero-setup local
  runs and tests; engine-specific code paths are guarded so behaviour stays
  identical where it matters.
- **Schema builder over hand-written DDL**: migrations are engine-portable
  and reversible; PostgreSQL-specific DDL is isolated in guarded blocks.
- **Trigger for audit logging**: integrity does not depend on application
  code — every verification is logged at the database layer.
- **Group roles + RLS as defence-in-depth**: the app keeps working as the
  owner, while non-owner roles are constrained by both GRANTs and RLS
  policies.
- **No Supabase Auth/Storage**: the app uses Laravel's session auth and a
  server-rendered Blade UI, so Supabase is used purely as a managed
  PostgreSQL host; Supabase RLS-vs-JWT alignment therefore does not apply.
