<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureGates();
    }

    /**
     * Gates for the two admin screens that are not backed by a model.
     *
     * Everything else authorises through a policy against a row; the reporting
     * and AI-monitoring screens read aggregates rather than one entity, so there
     * is nothing to write a policy against. Both are admin-only, the same rule
     * the policies beside them apply.
     */
    private function configureGates(): void
    {
        Gate::define('view-admin-reports', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-ai-monitor', fn (User $user): bool => $user->isAdmin());
    }

    /**
     * Named limiters for every auth route, including reset-password.
     *
     * Login and the two password-reset endpoints are limited per email+IP as well
     * as per IP: the per-email key stops an attacker spraying one account, and
     * the per-IP key stops one account being sprayed from a rotating address pool.
     * Exceeding a limit answers 429 with `Retry-After`.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(5)->by($this->emailKey($request)),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        RateLimiter::for('auth-register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('auth-password', fn (Request $request) => [
            Limit::perMinute(5)->by($this->emailKey($request)),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        RateLimiter::for('auth-verification', fn (Request $request) => Limit::perMinute(6)
            ->by($request->user()?->getKey() ?: $request->ip()));

        // AI drafting spends money with the provider on every call, so it is
        // capped per admin rather than left open to a runaway loop.
        RateLimiter::for('ai-generate', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->getKey() ?: $request->ip()));

        // Verification does the same — one or two provider calls per review — so
        // it is capped the same way, under its own name so the two budgets are
        // independent.
        RateLimiter::for('ai-verify', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->getKey() ?: $request->ip()));

        // A study-assistant turn spends on a retrieval embedding and a grounded
        // completion, so it is capped per candidate under its own name. The
        // budget is wider than the admin routes because a candidate asks
        // follow-ups in a single sitting rather than filing one off.
        RateLimiter::for('ai-chat', fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->getKey() ?: $request->ip()));
    }

    private function emailKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());
    }
}
