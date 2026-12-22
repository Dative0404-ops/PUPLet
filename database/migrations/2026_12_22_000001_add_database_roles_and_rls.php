<?php

// Adds PostgreSQL-level administration features on top of the schema:
//   1. Two least-privilege group roles (app_readonly / app_readwrite) so the
//      database no longer depends on a single all-powerful account.
//   2. Row-Level Security policies on the sensitive tables, driven by session
//      settings that the SetDatabaseContext middleware publishes per request.
//
// The application itself connects as the table owner, and table owners bypass
// RLS unless it is FORCEd - the same model Supabase uses for its service_role.
// The policies therefore act as defence-in-depth: they bind any NON-owner role
// (for example a reporting user created from app_readonly) without changing
// how the Laravel app behaves.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Everything below is PostgreSQL-only; SQLite (local/tests) skips it.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // ---- 1. Least-privilege group roles --------------------------------
        // NOLOGIN group roles: real LOGIN users are minted from them with
        // "CREATE USER reporting_user IN ROLE app_readonly ...".
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app_readonly') THEN
                    CREATE ROLE app_readonly NOLOGIN;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app_readwrite') THEN
                    CREATE ROLE app_readwrite NOLOGIN;
                END IF;
            END
            $$;

            GRANT USAGE ON SCHEMA public TO app_readonly, app_readwrite;

            -- Read-only reporting role: can read everything, change nothing.
            GRANT SELECT ON ALL TABLES IN SCHEMA public TO app_readonly;

            -- Application role: exactly what the app needs and nothing more.
            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO app_readwrite;
            GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO app_readwrite;

            -- Future tables created by later migrations inherit the same grants.
            ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT ON TABLES TO app_readonly;
            ALTER DEFAULT PRIVILEGES IN SCHEMA public
                GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app_readwrite;
            ALTER DEFAULT PRIVILEGES IN SCHEMA public
                GRANT USAGE, SELECT ON SEQUENCES TO app_readwrite;
        SQL);

        // ---- 2. Row-Level Security ------------------------------------------
        DB::statement('ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE quiz_attempts ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE feedbacks ENABLE ROW LEVEL SECURITY');

        DB::unprepared(<<<'SQL'
            -- Audit trail: only administrators may read it. Nobody else gets
            -- any policy, so non-owner roles can neither read nor write it.
            DROP POLICY IF EXISTS admins_can_view_audit_logs ON audit_logs;
            CREATE POLICY admins_can_view_audit_logs
                ON audit_logs FOR SELECT
                USING (current_setting('app.user_role', true) = 'admin');

            -- Quiz attempts: students may only read their own attempts;
            -- administrators may read and manage every attempt.
            DROP POLICY IF EXISTS students_view_own_attempts ON quiz_attempts;
            CREATE POLICY students_view_own_attempts
                ON quiz_attempts FOR SELECT
                USING (user_id::text = COALESCE(current_setting('app.user_id', true), '0'));

            DROP POLICY IF EXISTS admins_manage_all_attempts ON quiz_attempts;
            CREATE POLICY admins_manage_all_attempts
                ON quiz_attempts FOR ALL
                USING (current_setting('app.user_role', true) = 'admin')
                WITH CHECK (current_setting('app.user_role', true) = 'admin');

            -- Contact-form messages are anonymous (no user_id): anyone may
            -- submit one, but only administrators may read them.
            DROP POLICY IF EXISTS anyone_can_submit_feedback ON feedbacks;
            CREATE POLICY anyone_can_submit_feedback
                ON feedbacks FOR INSERT
                WITH CHECK (true);

            DROP POLICY IF EXISTS admins_can_view_feedback ON feedbacks;
            CREATE POLICY admins_can_view_feedback
                ON feedbacks FOR SELECT
                USING (current_setting('app.user_role', true) = 'admin');
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP POLICY IF EXISTS admins_can_view_audit_logs ON audit_logs;
            DROP POLICY IF EXISTS students_view_own_attempts ON quiz_attempts;
            DROP POLICY IF EXISTS admins_manage_all_attempts ON quiz_attempts;
            DROP POLICY IF EXISTS anyone_can_submit_feedback ON feedbacks;
            DROP POLICY IF EXISTS admins_can_view_feedback ON feedbacks;

            ALTER TABLE audit_logs DISABLE ROW LEVEL SECURITY;
            ALTER TABLE quiz_attempts DISABLE ROW LEVEL SECURITY;
            ALTER TABLE feedbacks DISABLE ROW LEVEL SECURITY;

            REVOKE ALL ON ALL TABLES IN SCHEMA public FROM app_readonly, app_readwrite;
            REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM app_readonly, app_readwrite;
            REVOKE USAGE ON SCHEMA public FROM app_readonly, app_readwrite;

            DROP ROLE IF EXISTS app_readonly;
            DROP ROLE IF EXISTS app_readwrite;
        SQL);
    }
};
