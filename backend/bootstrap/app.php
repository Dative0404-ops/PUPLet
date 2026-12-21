<?php

use App\Http\Middleware\ApplyRowLevelSecurityContext;
use App\Http\Middleware\EnsureAiBudgetAvailable;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Gives first-party SPA requests session-cookie auth (instead of bearer
        // tokens) for any host listed in SANCTUM_STATEFUL_DOMAINS.
        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        // Publishes the signed-in identity to PostgreSQL so the Row Level
        // Security policies can scope the candidate-owned tables.
        $middleware->api(append: [
            ApplyRowLevelSecurityContext::class,
        ]);

        $middleware->alias([
            // Applied to signed-in routes only, so a suspended account can still
            // register, log in and log out.
            'suspended' => EnsureUserIsNotSuspended::class,
            // Guards the three routes that spend with the AI provider against the
            // month-to-date cap set in Settings.
            'ensure.ai-budget' => EnsureAiBudgetAvailable::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });
    })->create();
