<?php

namespace App\Services;

use App\Enums\Difficulty;
use App\Enums\QuestionGenerationStatus;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Jobs\GenerateQuestionsJob;
use App\Models\AiUsageLog;
use App\Models\Question;
use App\Models\QuestionGeneration;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The AI question-drafting pipeline.
 *
 * A batch is queued here, drafted by the AI service, and written back into the
 * bank. `status` is a state machine rather than an attribute, so nothing in this
 * class lets request input reach it: a batch always starts `queued`, and every
 * other value is written by the pipeline through
 * `QuestionGeneration::setStatus()`.
 *
 * Nothing an AI drafts is examinable. Generated items are saved
 * `origin = ai`, `status = pending`, which is exactly the review queue a human
 * author's items land in — the reviewer saves or discards them through the
 * ordinary question review endpoints, so an AI item can never reach an exam
 * without a person signing it off.
 */
class GenerationService
{
    /**
     * Queue a batch and hand it back in `queued` state.
     *
     * @param  array<string, mixed>  $data
     */
    public function start(User $requester, array $data): QuestionGeneration
    {
        return DB::transaction(function () use ($requester, $data): QuestionGeneration {
            $generation = QuestionGeneration::create([
                'document_id' => $data['document_id'],
                'subject_id' => $data['subject_id'],
                'topic_id' => $data['topic_id'] ?? null,
                'page_from' => $data['page_from'],
                'page_to' => $data['page_to'],
                'count' => $data['count'],
                'difficulty' => $data['difficulty'] ?? null,
                'question_type' => $data['question_type'],
                'bloom_level' => $data['bloom_level'] ?? null,
                'requested_by' => $requester->id,
            ]);

            GenerateQuestionsJob::dispatch($generation);

            return $generation;
        });
    }

    /**
     * Ask the AI service to draft the batch, then persist what comes back.
     *
     * This is what the queued job calls. The status flips to `processing` before
     * the call so a poller sees movement immediately, and to `completed`/`failed`
     * once the answer is in. A failure is recorded rather than rethrown: the
     * batch is left in a terminal, visible state instead of being retried into
     * the same wall.
     */
    public function run(QuestionGeneration $generation): void
    {
        $generation->setStatus(QuestionGenerationStatus::Processing);

        try {
            $response = Http::timeout(200)
                ->acceptJson()
                ->post(rtrim((string) config('services.ai.url'), '/').'/generate-questions', [
                    'document_id' => $generation->document_id,
                    'page_from' => $generation->page_from,
                    'page_to' => $generation->page_to,
                    'subject_id' => $generation->subject_id,
                    'topic_id' => $generation->topic_id,
                    'count' => $generation->count,
                    'difficulty' => $generation->difficulty?->value,
                    'question_type' => $generation->question_type->value,
                    'bloom_level' => $generation->bloom_level?->value,
                ]);

            if ($response->failed()) {
                $this->fail($generation, $this->reasonFrom($response));

                return;
            }

            $payload = $response->json();

            $this->persist(
                $generation,
                is_array($payload['questions'] ?? null) ? $payload['questions'] : [],
                is_array($payload['usage'] ?? null) ? $payload['usage'] : [],
                (string) ($payload['provider'] ?? 'unknown'),
                (string) ($payload['model'] ?? 'unknown'),
            );
        } catch (Throwable $exception) {
            $this->fail($generation, $exception->getMessage());
        }
    }

    /**
     * Write the drafted items to the bank and log what the call cost.
     *
     * Both writes are one transaction, and the batch is only marked `completed`
     * after they commit — so a poller that sees `completed` can trust the items
     * and the usage row are already there. Items the model could not shape into a
     * usable question are skipped rather than failing the whole batch; a run that
     * yields nothing is still `completed`, with `generated_count` of zero.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $usage
     */
    private function persist(
        QuestionGeneration $generation,
        array $items,
        array $usage,
        string $provider,
        string $model,
    ): void {
        $created = DB::transaction(function () use ($generation, $items, $usage, $provider, $model): int {
            $created = 0;

            foreach ($items as $item) {
                if (! $this->isUsable($item)) {
                    continue;
                }

                $question = Question::create([
                    'subject_id' => $generation->subject_id,
                    'topic_id' => $generation->topic_id,
                    'body' => $item['body'],
                    'options' => $item['options'],
                    'correct_index' => $item['correct_index'],
                    'explanation' => $item['explanation'] ?? null,
                    'difficulty' => $item['difficulty'] ?? Difficulty::Medium->value,
                    // Fall back to the level the batch asked for when the model
                    // left it out.
                    'bloom_level' => $item['bloom_level'] ?? $generation->bloom_level,
                    'source_document_id' => $generation->document_id,
                    'source_page' => $item['source_page'] ?? null,
                    'origin' => QuestionOrigin::Ai->value,
                    'generation_id' => $generation->id,
                ]);

                // Landing in the review queue, not the examinable pool.
                $question->setReviewStatus(QuestionStatus::Pending);

                $created++;
            }

            AiUsageLog::create([
                'question_generation_id' => $generation->id,
                'provider' => $provider,
                'model' => $model,
                'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
                'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
                'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
                'cost_usd' => (float) ($usage['cost_usd'] ?? 0),
            ]);

            return $created;
        });

        $generation->setStatus(QuestionGenerationStatus::Completed, generatedCount: $created);
    }

    /**
     * Record a failed run and its reason.
     *
     * Kept public alongside `run()` so the job's `failed()` hook — the last
     * attempt, after retries are exhausted — can close the same way.
     */
    public function fail(QuestionGeneration $generation, string $reason): void
    {
        $generation->setStatus(QuestionGenerationStatus::Failed, Str::limit($reason, 500, ''));
    }

    /**
     * The provider's own message when it sent one, otherwise a plain statement of
     * the status. The AI service answers 422 for "these pages have no text" and
     * 502 for "the provider is down", and both carry a `detail` the reviewer can
     * act on.
     */
    private function reasonFrom(Response $response): string
    {
        $detail = $response->json('detail');

        return is_string($detail) && $detail !== ''
            ? $detail
            : "The AI service answered {$response->status()}.";
    }

    /**
     * Whether a drafted item has the shape a question needs.
     *
     * The AI service validates its output with Pydantic before it answers, so
     * this is a boundary check against a separate process rather than a
     * second-guess of our own code: a malformed item is dropped, and the batch
     * carries on with the rest.
     *
     * @param  mixed  $item
     */
    private function isUsable(mixed $item): bool
    {
        return is_array($item)
            && filled($item['body'] ?? null)
            && is_array($item['options'] ?? null)
            && count($item['options']) === 4
            && is_int($item['correct_index'] ?? null)
            && $item['correct_index'] >= 0
            && $item['correct_index'] <= 3;
    }
}
