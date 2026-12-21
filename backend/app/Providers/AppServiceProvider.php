<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
    }

    private function emailKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());
    }
}
