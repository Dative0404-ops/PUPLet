<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Row Level Security on the candidate-owned tables.
     *
     * Authorization here is two layers deep. The Laravel Policies decide what a
     * *route* may do; these policies decide what the *database* will hand back,
     * so an application bug (or a forgotten `where user_id = ...`) cannot leak
     * one candidate's history to another.
     *
     * How a policy reads the caller: the app publishes the signed-in identity as
     * the session settings `app.current_user_id` and `app.is_admin` (see
     * App\Http\Middleware\ApplyRowLevelSecurityContext). A row is visible when it
     * belongs to that user, or when the session is flagged as an admin. With no
     * identity set the settings resolve to NULL / '' and the comparison is NULL,
     * so nothing matches — the default is deny.
     *
     * These tables are owned by the migration role (`postgres`) and RLS is NOT
     * forced, so the owner — which is what the local and CI connection uses —
     * bypasses the policies entirely. They only apply to a non-owner role, which
     * is the production posture: the app connects as a least-privilege role, not
     * as the owner. That is why enabling RLS here does not change local
     * behaviour, while still being a real, testable control.
     *
     * SQLite (the test connection) has no RLS, so every statement below is gated
     * on the driver and the migration is a no-op there.
     */
    private const USER_OWNED = ['exam_attempts', 'study_goals'];

    public function up(): void
    {
        if ($this->driver() !== 'pgsql') {
            return;
        }

        foreach (self::USER_OWNED as $table) {
            $this->enableRls($table);
            $this->createPolicy($table, $this->ownerPredicate('user_id'));
        }

        // `attempt_answers` carries no user_id of its own; ownership is reached
        // through the attempt it belongs to.
        $this->enableRls('attempt_answers');
        $this->createPolicy('attempt_answers', $this->childPredicate());
    }

    public function down(): void
    {
        if ($this->driver() !== 'pgsql') {
            return;
        }

        foreach ([...self::USER_OWNED, 'attempt_answers'] as $table) {
            DB::statement("DROP POLICY IF EXISTS {$table}_candidate_access ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }

    private function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    private function enableRls(string $table): void
    {
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
    }

    /**
     * Allow when the row belongs to the current candidate, or when the session
     * is flagged as admin. NULLIF guards against an empty setting being cast.
     */
    private function ownerPredicate(string $column): string
    {
        $owner = "{$column} = NULLIF(current_setting('app.current_user_id', true), '')::bigint";
        $admin = "current_setting('app.is_admin', true) = 'true'";

        return "({$owner}) OR ({$admin})";
    }

    /**
     * Same rule for a child table, reached through its parent attempt. The
     * subquery on `exam_attempts` is itself subject to that table's policy, so
     * the two stay consistent without duplicating the rule.
     */
    private function childPredicate(): string
    {
        $owner = <<<'SQL'
            EXISTS (
                SELECT 1 FROM exam_attempts a
                WHERE a.id = attempt_answers.exam_attempt_id
                  AND a.user_id = NULLIF(current_setting('app.current_user_id', true), '')::bigint
            )
            SQL;
        $admin = "current_setting('app.is_admin', true) = 'true'";

        return "({$owner}) OR ({$admin})";
    }

    private function createPolicy(string $table, string $predicate): void
    {
        DB::statement(
            "CREATE POLICY {$table}_candidate_access ON {$table} "
            ."USING ({$predicate}) WITH CHECK ({$predicate})"
        );
    }
};
