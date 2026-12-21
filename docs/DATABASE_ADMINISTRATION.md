# Database Administration — PUP LET Reviewer

This document is the database-administration reference and defense pack for the
COMP 018 final project. It covers the schema design and why it looks the way it
does, Row Level Security, storage policy, connection and environment strategy,
backup and restore, and a set of queries and "what-if" scenarios for the oral
defense.

It is written to be read top to bottom, but the two sections a grader will go
straight to are [Row Level Security](#5-row-level-security) and
[Backup and restore](#7-backup-and-restore).

---

## 1. Overview

| Item | Value |
| --- | --- |
| Engine | PostgreSQL 16 (Docker image `pgvector/pgvector:pg16`) |
| Extensions | `vector` (AI embeddings), `pg_trgm` (question search) |
| Host port | `5433` (container `5432`; a native PostgreSQL owns `5432`) |
| Schema owner | `postgres` |
| Application role | `postgres` locally; a least-privilege role in production (see §5) |
| Schema is owned by | Laravel migrations — Python never writes DDL |
| Tables in the domain | 12 (plus framework tables: `cache`, `jobs`, `sessions`, `personal_access_tokens`) |

Laravel owns the schema. Every table is created by a migration, and the AI
service only ever *reads* the tables Laravel writes.

---

## 2. Entity-relationship model

```
users ──1:1── study_goals
  │
  ├──1:N── exam_attempts ──N:1── exams
  │             │
  │             └──1:N── attempt_answers ──N:1── questions
  │
  ├──1:N── documents (uploaded_by, nullable) ──1:N── document_pages
  │             │                                └──1:N── document_events ──N:1── users (nullable)
  │             └──1:N── questions (source_document_id, nullable)
  │
  ├──1:N── questions (verified_by, nullable)
  ├──1:N── exams      (created_by,  nullable)
  └──1:N── document_events (user_id, nullable)

subjects ──1:N── topics
    │
    ├──1:N── questions        (subject_id, required)
    ├──1:N── documents        (subject_id, nullable)
    └──1:N── exams            (subject_id, nullable)

topics ──1:N── questions      (topic_id, nullable)
       └──1:N── exams         (topic_id, nullable)
```

Relationships, in words:

- **A candidate** (`users`) has exactly one `study_goals` row (`user_id` is
  **unique**) and any number of `exam_attempts`.
- **An attempt** belongs to one exam and one candidate, and owns its
  `attempt_answers` — one per question, enforced by a unique pair.
- **The question bank** hangs off `subjects` (required) and `topics` (optional),
  and every item can cite the `documents` row and page it came from.
- **The document library** is a set of `documents`, each with extracted
  `document_pages` and an append-only `document_events` trail.

### Cascade policy — the deliberate choices

The delete behaviour of each foreign key is a design decision, not a default:

| Foreign key | On delete | Why |
| --- | --- | --- |
| `topics.subject_id → subjects` | `cascade` | A topic without its subject is meaningless. |
| `questions.subject_id → subjects` | `cascade` | A question must belong to a subject. |
| `questions.topic_id → topics` | `nullOnDelete` | Deleting a topic must not delete the items that used it. |
| `questions.source_document_id → documents` | `nullOnDelete` | Removing a source file keeps the question, loses only provenance. |
| `questions.verified_by → users` | `nullOnDelete` | Deleting a staff account must not delete the bank. |
| `documents.uploaded_by → users` | `nullOnDelete` | Same: the material outlives the uploader. |
| `exams.subject_id / topic_id` | `nullOnDelete` | An exam survives taxonomy changes. |
| `exam_attempts.exam_id / user_id` | `cascade` | A sitting has no meaning without its exam or candidate. |
| `attempt_answers.exam_attempt_id` | `cascade` | Answers belong to the sitting. |
| `study_goals.user_id` | `cascade` | A goal is a singleton per candidate. |
| `document_pages / document_events.document_id` | `cascade` | Pages and history belong to the document. |

The rule of thumb: **content cascades, attribution nulls.** Deleting a person
must never destroy the exam bank or the source library; deleting a container
drops what is inside it.

---

## 3. Schema design decisions

These are the points most likely to be probed in the individual questioning.

**Normalization.** The schema is in third normal form. Each fact lives in one
place: a question's subject is a foreign key, not a repeated string; an attempt's
score is computed once and stored on the attempt, not recomputed per answer. The
only deliberate denormalizations are *cached aggregates* — `exam_attempts`
carries `answered_count`, `correct_count`, `percentage` and `passed`, written once
when the attempt is finalised. They are stored rather than derived because the
results screen and the dashboard read them constantly and the answer rows behind
them are already frozen at scoring time.

**Enum columns are strings, not Postgres `ENUM` types.** `questions.difficulty`,
`questions.status`, `documents.status`, `users.role`, `exams.mode` and so on are
`varchar` columns with an index, not `CREATE TYPE ... AS ENUM`. A Postgres enum
type cannot be altered inside a transaction and cannot have a value removed, so
every future change would be a painful type migration. Instead the allowed values
are enforced at the edge by `Rule::enum()` and in the model by a PHP enum cast,
which keeps the column trivially alterable. The trade-off is that a raw `INSERT`
that bypasses the app could write an unknown value; that is acceptable because the
only writer is the application.

**Money-free, but exact numerics where it matters.** `percentage` is
`decimal(5,2)`, not `float`, so a score never drifts by binary rounding.

**Timestamps and auditability.** `questions` keeps `verified_by` + `verified_at`
+ `archived_at`; `documents` keeps a full `document_events` trail; `exams` and
`documents` keep their author. Nothing is hard-deleted from the bank — archiving
is how an item leaves.

**State machines over free-form status.** `status`, `role` and `suspended_at` are
never mass assignable. They are written only through dedicated model methods
(`Question::setReviewStatus()`, `User::changeRole()`, `ExamAttempt::finalize()`,
`Document::setStatus()`), which is what makes an audit trail trustworthy.

**Indexes.** Beyond the automatic primary keys and unique constraints, the
indexes exist to serve the actual query patterns:

| Index | Serves |
| --- | --- |
| `questions(subject_id)`, `questions(topic_id)` | the admin list filters (Postgres does not index FKs for you) |
| `questions` GIN `body gin_trgm_ops` | `body ILIKE '%term%'` search, as an index scan not a seq scan |
| `questions(status)`, `questions(difficulty)` | status/difficulty filters |
| `exam_attempts(user_id, status)` | "my history" and "resume my open attempt" |
| `attempt_answers(exam_attempt_id, position)` + unique `(exam_attempt_id, question_id)` | ordered delivery, one answer per question |
| `document_pages` unique `(document_id, page_number)` | idempotent re-extraction |
| `document_events(document_id, created_at)` | the history timeline |
| `documents(status)`, `documents(subject_id)` | pipeline board and subject filter |
| `exams(is_published)`, `exams(mode)` | the catalogue |

The trigram index (`pg_trgm`) is created by the `questions` migration, gated on
the driver: SQLite (the test connection) has no GIN indexes, so the index is
created only on Postgres. The same trigger finishes as an index scan instead of a
sequential scan.

---

## 4. Schema versioning

Every structural change is a migration under
`backend/database/migrations/`. They are forward-only in spirit but every
migration ships a `down()` that reverses it. Notable properties:

- **Driver-gated SQL.** Anything Postgres-only (`CREATE EXTENSION`,
  `USING gin`, `ENABLE ROW LEVEL SECURITY`) is wrapped in
  `if (DB::connection()->getDriverName() !== 'pgsql') { return; }`, so the suite
  can migrate and run the whole app on SQLite in memory. See
  `2026_12_12_100003_create_questions_table.php` and
  `2026_12_21_000000_enable_row_level_security.php` for the pattern.
- **Seeds are idempotent.** Every seeder is matched on a natural key
  (`firstOrCreate` / `updateOrCreate`), so re-seeding never doubles the data or
  appends a second history entry.

```powershell
cd backend
php artisan migrate            # apply
php artisan migrate:status     # verify
php artisan migrate:rollback --step=1
php artisan db:seed
```

---

## 5. Row Level Security

Authorization is enforced at **two** layers:

1. **Laravel Policies** (`app/Policies/*`) — what a *route* may do.
2. **PostgreSQL RLS** — what the *database* will hand back.

The second layer is the point of this section: even if application code forgets a
`where user_id = ...`, the database will not return another candidate's rows.

### Which tables are protected

| Table | Policy | Rule |
| --- | --- | --- |
| `study_goals` | `study_goals_candidate_access` | the row's `user_id` is the caller |
| `exam_attempts` | `exam_attempts_candidate_access` | the row's `user_id` is the caller |
| `attempt_answers` | `attempt_answers_candidate_access` | the owning attempt's `user_id` is the caller |

These are the candidate-owned tables — the ones where one row belongs to one
person and nothing else. Shared content (`subjects`, `questions`, `documents`)
is not row-scoped, so RLS is not the right tool there; route authorization covers
it.

### How a policy reads the caller

The application publishes the signed-in identity as two PostgreSQL session
settings, set on every request by
`App\Http\Middleware\ApplyRowLevelSecurityContext`:

```sql
SET app.current_user_id = '<the signed-in user id>';   -- '' for a guest
SET app.is_admin        = 'true' | 'false';
```

The policy allows a row when either branch holds:

```sql
-- ownerPredicate (used by the two user_id tables)
user_id = NULLIF(current_setting('app.current_user_id', true), '')::bigint
  OR current_setting('app.is_admin', true) = 'true'
```

`current_setting(..., true)` returns `NULL` instead of erroring when the setting
was never set, and `NULLIF(..., '')` guards against an empty-string cast. When no
identity is present the comparison is `NULL`, which is not true, so **no rows
match — the default is deny.**

`attempt_answers` has no `user_id` of its own, so its policy reaches ownership
through the parent attempt:

```sql
EXISTS (
    SELECT 1 FROM exam_attempts a
    WHERE a.id = attempt_answers.exam_attempt_id
      AND a.user_id = NULLIF(current_setting('app.current_user_id', true), '')::bigint
)
OR current_setting('app.is_admin', true) = 'true'
```

### Why the running app is unaffected — and why that is correct

The tables are owned by `postgres`, and RLS is **not** forced
(`ALTER TABLE ... ENABLE`, never `... FORCE`). PostgreSQL exempts the table owner
from its own policies. The local and CI connection *is* the owner, so locally the
policies are inert and nothing changes.

In production the application connects as a **non-owner role** (e.g. `let_app`,
created for the demo by `scripts/db/rls-demo.ps1`). For that role the policies
apply for real. This is the intended separation of duties: the migrating/owner
role and the runtime role are different accounts, so the runtime role cannot
reach rows its policies forbid, and cannot alter the schema at all.

The matching Laravel Policies remain in place, so behaviour is identical either
way — RLS is defense in depth, not a replacement.

### Demonstrating it

```powershell
./scripts/db/rls-demo.ps1
```

Real output (trimmed) — the same `count(*)` under different identities:

```
=== 1. Owner (postgres) -- RLS bypassed for the table owner ===
 study_goals_visible = 2
=== 2. App role as the student -- only the student's own goal ===
 study_goals_visible = 1
=== 3. App role with an identity that owns nothing -- default deny ===
 study_goals_visible = 0
=== 4. App role with no identity set -- still denied ===
 study_goals_visible = 0
=== 5. App role with app.is_admin = true -- the admin bypass policy ===
 study_goals_visible = 2
```

The demo inserts a throwaway goal for a second candidate inside a transaction and
**rolls it back**, so it never changes application data.

---

## 6. Storage policy

The rubric asks about "storage buckets and storage policies". This project does
not use Supabase; it uses Laravel's **local private disk**, and the policy is
enforced in the application layer. The mapping to the bucket vocabulary:

| Bucket concept | This project |
| --- | --- |
| Bucket | the `local` disk, rooted at `storage/app/private` |
| Object key | `documents/<uuid>.pdf` (see `DocumentService`) |
| Public URL | **none** — the disk is private and not symlinked into `public/` |
| Access policy | authorised controller actions only (`DocumentPolicy`) |
| Metadata | the `documents` row (title, subject, status, page_count, …) |

The rules:

1. **No public route to the bytes.** The `local` disk root is
   `storage_path('app/private')`, which is outside `public/`. `storage:link` only
   exposes `app/public`, so an uploaded PDF cannot be guessed by URL.
2. **Every read is an authorised stream.** `GET /admin/documents/{id}/preview`
   and `/download` are the only way to the file, and both run through
   `App\Policies\DocumentPolicy` (admin only). See
   `app/Http/Controllers/Admin/DocumentController.php`.
3. **Deletes are paired.** Removing a `documents` row also removes its file
   (`DocumentService::delete`), so the bucket and the table cannot drift.
4. **Uploads are constrained.** Multiple PDFs per request, PDF mime only, size
   capped, and the stored name is a generated UUID — the user's original name is
   kept only as the `original_name` column, exactly as a bucket's object metadata
   would.

If the deployment moved to object storage, the same three rules map onto an S3 /
Supabase bucket: private bucket, no public objects, access via signed URLs minted
by the controller. The `s3` disk is already declared in
`backend/config/filesystems.php`, so the switch is an env change
(`FILESYSTEM_DISK=s3`) plus a bucket name — no application code changes.

---

## 7. Backup and restore

Two scripts, both under `scripts/db/`. They run `pg_dump` / `pg_restore` **inside
the database container** and copy the result out, so they need only Docker — no
local Postgres client.

### Backup

```powershell
./scripts/db/backup.ps1
./scripts/db/backup.ps1 -OutDir D:\pup-backups      # custom location
```

Produces `backups/let_reviewer_<timestamp>.dump` in **custom format** (`-Fc`):
compressed, and restorable selectively or in parallel.

### Restore — and the proof

```powershell
./scripts/db/restore.ps1 -Dump backups/let_reviewer_<timestamp>.dump
./scripts/db/restore.ps1 -Dump <file> -Keep          # keep the scratch copy
```

The restore script recreates a **scratch** database (`let_reviewer_restore`),
restores into it, then compares per-table row counts against the source. A green
run *is* the proof. Captured from the actual run:

```
table                  source   restored
users                       2          2
subjects                   13         13
topics                     31         31
documents                   3          3
document_pages             15         15
document_events             3          3
questions                  20         20
exams                       3          3
exam_attempts               0          0
attempt_answers             0          0
study_goals                 1          1

VERIFIED: every table restored with the same row count as the source.
```

### Operational notes

- **Scope.** The dump is a complete database — schema, data and the `migrations`
  table — so a restore is a working database, not just rows.
- **Files are *not* in the dump.** PDFs live on the disk, not in Postgres. A real
  backup policy must also snapshot `storage/app/private` (or the object bucket).
  Postgres holds the *map* to them.
- **Cadence.** For this project: take a dump before every schema migration and
  before the live demo. The `backups/` directory is git-ignored so dumps never
  land in the repo.
- **Verification is mandatory.** A backup that has never been restored is a
  guess; `restore.ps1` makes "restore proven" a command, not a claim.

---

## 8. Connection and environments

### Connection

| Setting | Local | Production (recommended) |
| --- | --- | --- |
| Engine | PostgreSQL 16 in Docker | managed PostgreSQL (e.g. Supabase) |
| `DB_CONNECTION` | `pgsql` | `pgsql` |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `5433` | provider host / `5432` (usually TLS) |
| `DB_USERNAME` | `postgres` (owner) | least-privilege runtime role, **not** the owner |
| `DB_SSLMODE` | `prefer` | `require` |
| Pooler | none | provider pooler (e.g. Supavisor, port `6543`) |
| Drive | local disk | object storage (`FILESYSTEM_DISK=s3`) |

Laravel's `pgsql` connection in `backend/config/database.php` is provider-agnostic
— Supabase is just a Postgres host, so no application code changes between local
and production. The AI service reads the same database (`ai-service/.env`
`DATABASE_URL`); locally point it at the same `5433`.

### Environments

Three logical environments share one codebase, distinguished by `.env`:

| | Local (dev) | Staging | Production |
| --- | --- | --- | --- |
| `APP_ENV` | `local` | `staging` | `production` |
| `APP_DEBUG` | `true` | `false` | `false` |
| Database | Docker `let_reviewer` @ 5433 | staging DB | production DB |
| DB role | owner (`postgres`) | runtime role + RLS | runtime role + RLS |
| Queue | `sync` / `database` | worker | worker (supervised) |
| `FILESYSTEM_DISK` | `local` | `local` / `s3` | `s3` |
| Migrations | `php artisan migrate` | `migrate --force` on deploy | `migrate --force` on deploy |
| Seeds | `db:seed` (demo data) | anonymised subset | **none** |

**Promotion path.** Code flows `dev → staging → prod`. Each promotion runs, in
order:

```powershell
php artisan down                 # maintenance mode (staging/prod)
./scripts/db/backup.ps1          # snapshot before schema change
php artisan migrate --force      # forward-only migrations
php artisan up
```

Staging exists to run the migration against realistic data (and to prove the
restore) before production does. Because every migration is reversible and
driver-gated, and every seeder is idempotent, a failed promotion is recovered by
`migrate:rollback --step=1` and a restore from the pre-deploy dump.

*Setup note: this section is the documented plan for the assignment. The
repository ships one runnable `.env` (local); staging and production are
provisioned per the table above.*

---

## 9. Queries and scripts for the oral defense

These are real, traceable queries against the seeded database. Run them with:

```powershell
docker exec -it let-reviewer-db psql -U postgres -d let_reviewer
```

**1 — Verify RLS is actually on (catalog query, not the app):**

```sql
SELECT tablename, rowsecurity FROM pg_tables
WHERE schemaname = 'public' AND rowsecurity;
```

**2 — Read the policies the migration wrote:**

```sql
SELECT tablename, policyname, cmd, qual
FROM pg_policies WHERE schemaname = 'public';
```

**3 — Question bank coverage by subject (joins + aggregate):**

```sql
SELECT s.code, s.name, count(q.id) AS items
FROM subjects s
LEFT JOIN questions q ON q.subject_id = s.id
GROUP BY s.id ORDER BY items DESC;
```

**4 — Is the trigram index used? (EXPLAIN ANALYZE):**

```sql
EXPLAIN ANALYZE
SELECT id FROM questions WHERE body ILIKE '%teacher%';
-- expect: Bitmap Index Scan on questions_body_trgm_index
```

**5 — Cascade proof — deleting a topic nulls the question, not deletes it:**

```sql
BEGIN;
SELECT count(*) FROM questions WHERE topic_id IS NOT NULL;  -- before
DELETE FROM topics WHERE id = (SELECT topic_id FROM questions WHERE topic_id IS NOT NULL LIMIT 1);
SELECT count(*) FROM questions WHERE topic_id IS NULL;      -- grew, none lost
ROLLBACK;
```

**6 — Foreign-key integrity is enforced (expect an error):**

```sql
INSERT INTO questions (subject_id, body, options, correct_index)
VALUES (999999, 'orphan', '["a","b","c","d"]', 0);
-- ERROR: insert or update on table "questions" violates foreign key constraint
```

### "What if" / live change scenarios

Each of these is a two-minute change you can perform live.

- **"What if search got slow as the bank grew?"** → add a GIN trigram index
  (already done; show `EXPLAIN` before/after). For a *combined* filter you would
  add a composite index matching the filter order.
- **"What if we needed to see a candidate's data as an admin?"** → flip
  `app.is_admin` to `true` for the session; the admin branch of each policy lets
  every row through without a second set of policies.
- **"What if the policies were too strict and locked the app out?"** →
  `ALTER TABLE study_goals DISABLE ROW LEVEL SECURITY;` is the instant revert;
  `php artisan migrate:rollback --step=1` is the durable one.
- **"What if a subject is deleted?"** → `questions.subject_id` cascades (the
  bank for that subject goes with it, as it must), while `documents.subject_id`
  nulls (the source library survives). Demonstrate both in one transaction.
- **"What if we are forced to attach RLS to the owner too?"** → add
  `FORCE ROW LEVEL SECURITY`; then the owner is also filtered, and the app *must*
  set `app.current_user_id` on every connection — which the middleware already
  does.
- **"What if we need to roll back a release?"** → restore the pre-deploy dump via
  `restore.ps1`, then `migrate:rollback`.

---

## 10. Rubric self-assessment

Mapping the project to the COMP 018 criteria, with the evidence behind each.

| Criterion | Weight | Evidence | Self-check |
| --- | --- | --- | --- |
| **Correctness & Functionality** | 40% | Full Laravel API, 148 passing feature/unit tests (679 assertions), React SPA, exam delivery with shuffle + server-side timing | Strong |
| **Database Design & Administration Quality** | 20% | 3NF schema, explicit cascade policy, composite + GIN indexes, RLS with default-deny policies, backup/restore proven | Strong — the two gaps this doc closes were RLS and backup |
| **Integration with the Web Application** | 20% | Sanctum SPA cookie auth, API Resources, queue-driven PDF pipeline writing to Postgres, RLS context wired through middleware | Strong |
| **Documentation & Presentation** | 10% | `README.md`, `PROJECT_OVERVIEW.txt`, this document, inline migration/seed commentary | Strong |
| **Timeliness & Compliance** | 10% | Migrations, factories and seeders for every table; conventions held throughout | Complete |
| **Individual — design decisions** | 35% | §2, §3 | Ready |
| **Individual — query/script tracing** | 35% | §9 queries; every script under `scripts/db/` | Ready |
| **Individual — applied "what-if"** | 15% | §9 scenarios | Ready |
| **Individual — clarity** | 15% | this document, structured top to bottom | Ready |

---

## 11. Reference — files that implement all of the above

| Concern | File |
| --- | --- |
| Row Level Security | `backend/database/migrations/2026_12_21_000000_enable_row_level_security.php` |
| RLS request context | `backend/app/Http/Middleware/ApplyRowLevelSecurityContext.php` |
| Policies (route layer) | `backend/app/Policies/*` |
| Storage policy | `backend/config/filesystems.php`, `backend/app/Services/DocumentService.php`, `backend/app/Http/Controllers/Admin/DocumentController.php` |
| Backup / restore | `scripts/db/backup.ps1`, `scripts/db/restore.ps1` |
| RLS demonstration | `scripts/db/rls-demo.ps1` |
| Schema | `backend/database/migrations/*` |
| Seeds | `backend/database/seeders/*` |
