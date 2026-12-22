<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Publishes the signed-in user's identity to the PostgreSQL session, so that
 * the Row-Level Security policies can reference it with current_setting().
 *
 * Runs on every request (not just authenticated ones): guest traffic sets
 * user_id 0 / role "student", which keeps the values on the reused persistent
 * connection from leaking between requests.
 */
class SetDatabaseContext
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only meaningful on PostgreSQL; the SQLite test/local setup skips it.
        if (DB::getDriverName() === 'pgsql') {
            $user = $request->user();

            DB::statement(
                "SELECT set_config('app.user_id', ?, false), set_config('app.user_role', ?, false)",
                [
                    (string) ($user?->id ?? 0),
                    ($user !== null && $user->isAdmin()) ? 'admin' : 'student',
                ],
            );
        }

        return $next($request);
    }
}
