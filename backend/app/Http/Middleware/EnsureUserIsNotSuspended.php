<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks suspended accounts from everything that requires authentication.
 *
 * Signed-in routes only: registration, login and logout stay reachable, so a
 * suspended user is never trapped in a session they cannot end.
 *
 * The `account_suspended` code is what the SPA keys off — a plain 403 is not
 * distinguishable from "wrong role".
 */
class EnsureUserIsNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended. Please contact an administrator.',
                'code' => 'account_suspended',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
