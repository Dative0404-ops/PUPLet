<?php

namespace App\Console\Commands;

use App\Models\AiUsageLog;
use App\Models\Question;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Seed the vectors that back AI duplicate detection.
 *
 * Verification stores an item's embedding as it checks it, so a bank that has
 * never been verified has nothing to compare a new item against. This streams
 * the existing bank to the AI service's `/embed-questions` in batches; the write
 * is an upsert keyed on the question id, so running it again only refreshes what
 * it already stored.
 */
class EmbedQuestions extends Command
{
    protected $signature = 'questions:embed {--chunk=100 : Questions per request, at most 100}';

    protected $description = 'Vectorise the existing question bank for duplicate detection';

    public function handle(): int
    {
        // The AI service caps a batch at 100, so anything larger is clamped
        // rather than rejected by the far end.
        $chunk = max(1, min(100, (int) $this->option('chunk')));

        $total = Question::query()->count();

        if ($total === 0) {
            $this->info('The question bank is empty; nothing to embed.');

            return self::SUCCESS;
        }

        $embedded = 0;
        $aborted = false;

        Question::query()->orderBy('id')->chunkById(
            $chunk,
            function ($questions) use (&$embedded, &$aborted): bool {
                $response = Http::timeout(200)
                    ->acceptJson()
                    ->post(rtrim((string) config('services.ai.url'), '/').'/embed-questions', [
                        'questions' => $questions->map(fn (Question $question): array => [
                            'question_id' => $question->id,
                            'body' => $question->body,
                            'options' => $question->options,
                        ])->all(),
                    ]);

                if ($response->failed()) {
                    $this->error('The AI service refused a batch: '.$this->reasonFrom($response));
                    $aborted = true;

                    // Returning false halts `chunkById`; there is no point
                    // sending the rest against the same wall.
                    return false;
                }

                $body = $response->json();
                $body = is_array($body) ? $body : [];

                $embedded += (int) ($body['embedded'] ?? 0);

                $this->logUsage($body);

                return true;
            },
        );

        if ($aborted) {
            $this->warn("Embedded {$embedded} of {$total} questions before stopping.");

            return self::FAILURE;
        }

        $this->info("Embedded {$embedded} of {$total} questions.");

        return self::SUCCESS;
    }

    /**
     * Record what the embedding batch cost.
     *
     * The ledger is one row per provider call, so the backfill's calls belong in
     * it too; both link columns stay null because no single batch or review paid
     * for them.
     *
     * @param  array<string, mixed>  $body
     */
    private function logUsage(array $body): void
    {
        $usage = is_array($body['usage'] ?? null) ? $body['usage'] : [];

        AiUsageLog::create([
            'provider' => (string) ($body['provider'] ?? 'unknown'),
            'model' => (string) ($body['model'] ?? 'unknown'),
            'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
            'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
            'cost_usd' => (float) ($usage['cost_usd'] ?? 0),
        ]);
    }

    private function reasonFrom(Response $response): string
    {
        $detail = $response->json('detail');

        return is_string($detail) && $detail !== ''
            ? $detail
            : "status {$response->status()}";
    }
}
