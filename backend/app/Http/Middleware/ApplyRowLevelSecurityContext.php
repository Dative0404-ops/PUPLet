<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Publishes the signed-in identity to PostgreSQL as session settings.
 *
 * The Row Level Security policies (see the `enable_row_level_security` migration)
 * match on `app.current_user_id` and `app.is_admin`. This middleware sets both on
 * every request, including the empty identity for a guest, which the policies
 * treat as "no rows" — so the database enforces the same scoping the Policies do,
 * one layer below the application.
 *
 * It runs after Sanctum's EnsureFrontendRequestsAreStateful, which starts the
 * session for first-party requests, so `$request->user()` resolves the same
 * account the route middleware will. On the SQLite test connection there is no
 * RLS, so the whole block is skipped and the middleware costs nothing.
 */
class ApplyRowLevelSecurityContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $user = $request->user();

            DB::statement('SELECT set_config(?, ?, false)', [
                'app.current_user_id',
                $user === null ? '' : (string) $user->getKey(),
            ]);

            DB::statement('SELECT set_config(?, ?, false)', [
                'app.is_admin',
                $user !== null && $user->isAdmin() ? 'true' : 'false',
            ]);
        }

        return $next($request);
    }
}
