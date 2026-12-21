<#
.SYNOPSIS
    Demonstrate Row Level Security on the candidate-owned tables.

.DESCRIPTION
    Provisions a non-owner application role (let_app), grants it read access, then
    runs the same count three times under different session identities to show the
    policies filtering rows:

        owner  -> sees everything (the table owner bypasses RLS)
        let_app as candidate X -> sees only X's rows
        let_app with no identity -> sees nothing (default deny)
        let_app as admin -> sees everything (admin bypass policy)

    A throwaway row for a second candidate is inserted inside a transaction and
    rolled back at the end, so the application data is never changed.

.EXAMPLE
    ./scripts/db/rls-demo.ps1
#>
[CmdletBinding()]
param(
    [string]$Container = "let-reviewer-db",
    [string]$Database  = "let_reviewer",
    [string]$DbUser    = "postgres"
)

$ErrorActionPreference = "Stop"

$sql = @'
-- A dedicated, non-owner application role. The tables are owned by `postgres`,
-- and RLS is not forced, so the policies only bite for a different role -- which
-- is exactly how the application is meant to connect in production.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'let_app') THEN
        CREATE ROLE let_app NOLOGIN;
    END IF;
END
$$;

GRANT USAGE ON SCHEMA public TO let_app;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO let_app;

BEGIN;

-- A second candidate's goal, so "sees only their own" is visible. Rolled back.
INSERT INTO study_goals (user_id, weekly_exams, weekly_minutes, target_readiness, created_at, updated_at)
SELECT id, 1, 60, 50, now(), now()
FROM users
WHERE email = 'admin@pup.edu.ph'
ON CONFLICT (user_id) DO NOTHING;

\echo ''
\echo '=== 1. Owner (postgres) -- RLS is bypassed for the table owner ==='
SELECT count(*) AS study_goals_visible FROM study_goals;

\echo ''
\echo '=== 2. App role as the student -- only the student''s own goal ==='
SET ROLE let_app;
SELECT set_config('app.current_user_id', (SELECT id::text FROM users WHERE email = 'student@pup.edu.ph'), false);
SELECT set_config('app.is_admin', 'false', false);
SELECT count(*) AS study_goals_visible FROM study_goals;

\echo ''
\echo '=== 3. App role with an identity that owns nothing -- default deny ==='
SELECT set_config('app.current_user_id', '99999', false);
SELECT count(*) AS study_goals_visible FROM study_goals;

\echo ''
\echo '=== 4. App role with no identity set -- still denied ==='
SELECT set_config('app.current_user_id', '', false);
SELECT count(*) AS study_goals_visible FROM study_goals;

\echo ''
\echo '=== 5. App role with app.is_admin = true -- the admin bypass policy ==='
SELECT set_config('app.is_admin', 'true', false);
SELECT count(*) AS study_goals_visible FROM study_goals;

RESET ROLE;
ROLLBACK;

\echo ''
\echo 'Rolled back -- no application data was changed.'
'@

Write-Host "Running Row Level Security demonstration on '$Database' ..."
$sql | docker exec -i $Container psql -U $DbUser -d $Database -v ON_ERROR_STOP=1
if ($LASTEXITCODE -ne 0) { throw "psql exited with code $LASTEXITCODE" }
