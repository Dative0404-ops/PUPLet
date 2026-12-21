<?php

namespace App\Services;

use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Models\AiUsageLog;
use Illuminate\Support\Facades\DB;

/**
 * What the AI has been used for and what it has cost.
 *
 * Read-only, and built from two sources that already exist: `ai_usage_logs` is
 * the spend ledger (one row per provider call, priced by the AI service), and
 * `failed_jobs` is the queue's own record of work that gave up. Nothing here
 * writes, and the figures are the same the `ensure.ai-budget` middleware guards
 * against, so the dashboard and the cap can never disagree about what was spent.
 */
class AiMonitorService
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * The whole monitor payload.
     *
     * One request answers the screen: the totals, the two breakdowns, the
     * generated-versus-manual split and the failed queue. The series are fixed
     * size (a month of days, a handful of models), so there is no need to
     * paginate any of it.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        return [
            'generated_at' => now()->toIso8601String(),
            'usage' => $this->usage(),
            'cost_per_day' => $this->costPerDay(),
            'cost_per_model' => $this->costPerModel(),
            'generated_vs_manual' => $this->generatedVsManual(),
            'failed_jobs' => $this->failedJobs(),
        ];
    }

    /**
     * Headline usage: calls, tokens, spend and where the calls came from.
     *
     * Month-to-date spend is reported beside the configured cap, so an
     * administrator can see how close the platform is to the `ensure.ai-budget`
     * gate that refuses further AI work.
     *
     * @return array<string, mixed>
     */
    public function usage(): array
    {
        return [
            'calls' => AiUsageLog::query()->count(),
            'prompt_tokens' => (int) AiUsageLog::query()->sum('prompt_tokens'),
            'completion_tokens' => (int) AiUsageLog::query()->sum('completion_tokens'),
            'total_tokens' => (int) AiUsageLog::query()->sum('total_tokens'),
            'cost_total_usd' => round((float) AiUsageLog::query()->sum('cost_usd'), 4),
            'cost_month_to_date_usd' => round((float) AiUsageLog::query()
                ->where('created_at', '>=', now()->startOfMonth())
                ->sum('cost_usd'), 4),
            'monthly_cap_usd' => (float) $this->settings->get('ai.monthly_cost_cap_usd'),
            'by_source' => [
                'generation' => AiUsageLog::query()->whereNotNull('question_generation_id')->count(),
                'verification' => AiUsageLog::query()->whereNotNull('question_verification_id')->count(),
                'chat' => AiUsageLog::query()->whereNotNull('conversation_id')->count(),
            ],
            'last_call_at' => AiUsageLog::query()->max('created_at'),
        ];
    }

    /**
     * Spend and call volume for each of the last `$days` days.
     *
     * Every day in the window appears, zero-filled, so the chart has a continuous
     * x-axis rather than gaps on the days nothing was spent.
     *
     * @return list<array{date: string, calls: int, total_tokens: int, cost_usd: float}>
     */
    public function costPerDay(int $days = 30): array
    {
        $start = now()->subDays($days - 1)->startOfDay();

        $buckets = AiUsageLog::query()
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'cost_usd', 'total_tokens'])
            ->groupBy(static fn (AiUsageLog $log): string => $log->created_at->toDateString());

        $series = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = now()->subDays($days - 1 - $offset)->toDateString();
            $day = $buckets->get($date, collect());

            $series[] = [
                'date' => $date,
                'calls' => $day->count(),
                'total_tokens' => (int) $day->sum('total_tokens'),
                'cost_usd' => round((float) $day->sum('cost_usd'), 4),
            ];
        }

        return $series;
    }

    /**
     * Spend and tokens per provider/model, dearest first.
     *
     * @return list<array{provider: string, model: string, calls: int, total_tokens: int, cost_usd: float}>
     */
    public function costPerModel(): array
    {
        return AiUsageLog::query()
            ->selectRaw('provider, model, count(*) as calls, sum(total_tokens) as total_tokens, sum(cost_usd) as cost_usd')
            ->groupBy('provider', 'model')
            ->orderByDesc('cost_usd')
            ->get()
            ->map(static fn (object $row): array => [
                'provider' => (string) $row->provider,
                'model' => (string) $row->model,
                'calls' => (int) $row->calls,
                'total_tokens' => (int) $row->total_tokens,
                'cost_usd' => round((float) $row->cost_usd, 4),
            ])
            ->all();
    }

    /**
     * How the bank splits between AI-drafted and manually authored items.
     *
     * `origin` on the question is the whole story: an item drafted by the AI
     * service but since rewritten by hand is still, in provenance terms, an AI
     * item, and the split is reported that way so the two counts always add up
     * to the bank.
     *
     * @return array<string, mixed>
     */
    public function generatedVsManual(): array
    {
        // Read the raw columns rather than the model: `origin` and `status` are
        // cast to enums on `Question`, and an enum object cannot be a `pluck()`
        // key. The query builder hands back the stored strings directly.
        $rows = DB::table('questions')
            ->selectRaw('origin, status, count(*) as total')
            ->groupBy('origin', 'status')
            ->get();

        $split = function (QuestionOrigin $origin) use ($rows): array {
            $of = $rows->where('origin', $origin->value);
            $byStatus = $of->pluck('total', 'status')->map(static fn ($total): int => (int) $total);

            return [
                'total' => (int) $of->sum('total'),
                'verified' => (int) $byStatus->get(QuestionStatus::Verified->value, 0),
                'pending' => (int) $byStatus->get(QuestionStatus::Pending->value, 0),
                'draft' => (int) $byStatus->get(QuestionStatus::Draft->value, 0),
                'archived' => (int) $byStatus->get(QuestionStatus::Archived->value, 0),
            ];
        };

        $ai = $split(QuestionOrigin::Ai);
        $manual = $split(QuestionOrigin::Manual);
        $total = $ai['total'] + $manual['total'];

        return [
            'ai' => $ai,
            'manual' => $manual,
            'total' => $total,
            'ai_share' => $total > 0 ? round($ai['total'] / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * The queue's `failed_jobs`, counted and sampled.
     *
     * Only the first line of each stored exception is returned — enough to name
     * the failure without streaming a full stack trace into the screen.
     *
     * @return array{total: int, recent: list<array{uuid: string, queue: string, failed_at: string, exception: string}>}
     */
    public function failedJobs(): array
    {
        $recent = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->limit(20)
            ->get(['uuid', 'queue', 'failed_at', 'exception'])
            ->map(fn (object $row): array => [
                'uuid' => (string) $row->uuid,
                'queue' => (string) $row->queue,
                'failed_at' => (string) $row->failed_at,
                'exception' => $this->firstLine((string) $row->exception),
            ])
            ->all();

        return [
            'total' => DB::table('failed_jobs')->count(),
            'recent' => $recent,
        ];
    }

    private function firstLine(string $exception): string
    {
        $line = strtok($exception, "\n");

        return $line === false ? '' : $line;
    }
}
