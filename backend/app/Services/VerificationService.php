<?php

namespace App\Services;

use App\Enums\QuestionVerificationStatus;
use App\Jobs\VerifyQuestionJob;
use App\Models\AiUsageLog;
use App\Models\Question;
use App\Models\QuestionVerification;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The AI question-verification pipeline.
 *
 * The mirror of `GenerationService`: a review is queued here, judged by the AI
 * service, and filed back into `question_verifications`. `status` is a state
 * machine rather than an attribute, so nothing in this class lets request input
 * reach it: a review always starts `queued`, and every other value is written by
 * the pipeline through `QuestionVerification::setStatus()`.
 *
 * The verdict is advisory. Nothing here approves, rejects or otherwise moves a
 * question — a reviewer reads the findings beside the Approve/Reject buttons and
 * presses one themselves, so a wrong call by the model can never reach an exam.
 */
class VerificationService
{
    /**
     * Queue a review of one question and hand it back in `queued` state.
     */
    public function start(User $requester, Question $question): QuestionVerification
    {
        return DB::transaction(function () use ($requester, $question): QuestionVerification {
            $verification = QuestionVerification::create([
                'question_id' => $question->id,
                'requested_by' => $requester->id,
            ]);

            VerifyQuestionJob::dispatch($verification);

            return $verification;
        });
    }

    /**
     * Ask the AI service to review the item, then file what comes back.
     *
     * This is what the queued job calls. The status flips to `processing` before
     * the call so a poller sees movement immediately, and to `completed`/`failed`
     * once the answer is in. A failure is recorded rather than rethrown: the
     * review is left in a terminal, visible state instead of being retried into
     * the same wall.
     */
    public function run(QuestionVerification $verification): void
    {
        $verification->setStatus(QuestionVerificationStatus::Processing);

        $question = $verification->question()->first();

        if ($question === null) {
            $this->fail($verification, 'The question this review was asked about no longer exists.');

            return;
        }

        try {
            $response = Http::timeout(200)
                ->acceptJson()
                ->post(rtrim((string) config('services.ai.url'), '/').'/verify-question', [
                    'question_id' => $question->id,
                    'body' => $question->body,
                    'options' => $question->options,
                    'correct_index' => $question->correct_index,
                    'explanation' => $question->explanation,
                    'subject_id' => $question->subject_id,
                    'source_document_id' => $question->source_document_id,
                    'source_page' => $question->source_page,
                ]);

            if ($response->failed()) {
                $this->fail($verification, $this->reasonFrom($response));

                return;
            }

            $payload = $response->json();
            $payload = is_array($payload) ? $payload : [];

            $this->persist(
                $verification,
                $payload,
                is_array($payload['checks'] ?? null) ? $payload['checks'] : [],
                is_array($payload['usage'] ?? null) ? $payload['usage'] : [],
                (string) ($payload['provider'] ?? 'unknown'),
                (string) ($payload['model'] ?? 'unknown'),
            );
        } catch (Throwable $exception) {
            $this->fail($verification, $exception->getMessage());
        }
    }

    /**
     * File the verdict and log what the call cost.
     *
     * Both writes are one transaction, and the review is only marked `completed`
     * after they commit — so a poller that sees `completed` can trust the verdict
     * and the usage row are already there.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $checks
     * @param  array<string, mixed>  $usage
     */
    private function persist(
        QuestionVerification $verification,
        array $payload,
        array $checks,
        array $usage,
        string $provider,
        string $model,
    ): void {
        DB::transaction(function () use ($verification, $payload, $checks, $usage, $provider, $model): void {
            $verification->fill([
                'provider' => $provider,
                'model' => $model,
                'answer_correct' => $checks['answer_correct'] ?? null,
                'explanation_accurate' => $checks['explanation_accurate'] ?? null,
                'relevant_to_source' => $checks['relevant_to_source'] ?? null,
                'ambiguous' => $checks['ambiguous'] ?? null,
                'unsupported_info' => $checks['unsupported_info'] ?? null,
                'recommended_index' => $payload['recommended_index'] ?? null,
                'quality_score' => $payload['quality_score'] ?? null,
                'confidence' => $payload['confidence'] ?? null,
                'cited_pages' => is_array($payload['cited_pages'] ?? null) ? $payload['cited_pages'] : [],
                'duplicates' => is_array($payload['duplicates'] ?? null) ? $payload['duplicates'] : [],
                'issues' => is_array($payload['issues'] ?? null) ? $payload['issues'] : [],
                'source_available' => (bool) ($payload['source_available'] ?? false),
            ])->save();

            AiUsageLog::create([
                'question_verification_id' => $verification->id,
                'provider' => $provider,
                'model' => $model,
                'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
                'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
                'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
                'cost_usd' => (float) ($usage['cost_usd'] ?? 0),
            ]);
        });

        $verification->setStatus(QuestionVerificationStatus::Completed);
    }

    /**
     * Record a failed review and its reason.
     *
     * Kept public alongside `run()` so the job's `failed()` hook — the last
     * attempt, after retries are exhausted — can close the same way.
     */
    public function fail(QuestionVerification $verification, string $reason): void
    {
        $verification->setStatus(QuestionVerificationStatus::Failed, Str::limit($reason, 500, ''));
    }

    /**
     * The provider's own message when it sent one, otherwise a plain statement of
     * the status. The AI service answers 422 for "there is nothing to review" and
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
}
