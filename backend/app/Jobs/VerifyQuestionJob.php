<?php

namespace App\Jobs;

use App\Models\QuestionVerification;
use App\Services\VerificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Hand one question to the AI service's reviewer and record the verdict.
 *
 * The work is queued for the same reason drafting is: the call is slow and costs
 * money, so the HTTP request that asks for it must not wait on the provider. The
 * review row exists the moment the request returns; the pipeline catches up
 * behind it, and the SPA polls for the status change.
 *
 * `VerificationService::run()` owns the HTTP call and the status transitions, so
 * this class stays a thin adapter between the queue and the pipeline — the same
 * split `GenerateQuestionsJob` uses.
 */
class VerifyQuestionJob implements ShouldQueue
{
    use Queueable;

    /**
     * A verification makes one or two provider calls, like a drafting batch, so
     * it gets the same two attempts to ride out a cold start.
     */
    public int $tries = 2;

    public int $timeout = 240;

    public function __construct(public readonly QuestionVerification $verification)
    {
    }

    public function handle(VerificationService $verifications): void
    {
        // Re-read so the job sees the status a concurrent request may already
        // have changed, rather than the snapshot taken at dispatch.
        $verification = $this->verification->fresh();

        if ($verification === null) {
            return;
        }

        $verifications->run($verification);
    }

    /**
     * The last attempt failed before `handle()` could record a reason — a fatal
     * worker timeout, an out-of-memory kill. The review is closed out here so it
     * never sits in `processing` forever.
     */
    public function failed(?Throwable $exception): void
    {
        $verification = $this->verification->fresh();

        if ($verification === null) {
            return;
        }

        app(VerificationService::class)->fail(
            $verification,
            $exception?->getMessage() ?? 'Verification did not finish.',
        );
    }
}
