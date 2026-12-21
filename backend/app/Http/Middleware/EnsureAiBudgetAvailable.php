<?php

namespace App\Http\Middleware;

use App\Models\AiUsageLog;
use App\Services\SettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses an AI call once the month-to-date spend has reached the configured cap.
 *
 * Applied to the three routes that spend money with the provider — drafting a
 * batch, verifying a question, and a study-assistant turn. The cap lives in the
 * settings table (see `SettingService`), so an administrator can lift or tighten
 * it from the SPA without a deploy; a cap of zero means uncapped and the check
 * does nothing.
 *
 * The spend is the sum of `ai_usage_logs` since the start of the month — the same
 * ledger the AI monitor reports on, so the guard and the dashboard can never
 * disagree about what has been spent.
 */
class EnsureAiBudgetAvailable
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $cap = (float) $this->settings->get('ai.monthly_cost_cap_usd');

        if ($cap > 0) {
            $spent = (float) AiUsageLog::query()
                ->where('created_at', '>=', now()->startOfMonth())
                ->sum('cost_usd');

            if ($spent >= $cap) {
                return response()->json([
                    'message' => sprintf(
                        'The monthly AI budget of $%s has been reached. Raise it in Settings to continue.',
                        number_format($cap, 2),
                    ),
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }
        }

        return $next($request);
    }
}
