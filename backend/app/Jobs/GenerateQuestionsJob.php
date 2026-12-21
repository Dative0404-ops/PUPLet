<?php

namespace App\Jobs;

use App\Models\QuestionGeneration;
use App\Services\GenerationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Hand one generation batch to the AI service and record what comes back.
 *
 * The work is queued because drafting is slow and costs money — the HTTP request
 * that asks for it must not wait on the provider. The batch row exists the
 * moment the request returns; the pipeline catches up behind it, and the SPA
 * polls for the status change.
 *
 * `GenerationService::run()` owns the HTTP call and the status transitions, so
 * this class stays a thin adapter between the queue and the pipeline — the same
 * split `ExtractDocumentJob` uses.
 */
class GenerateQuestionsJob implements ShouldQueue
{
    use Queueable;

    /**
     * A drafting call talks to an LLM, which is slower than the extraction's
     * OCR-free path. Two attempts ride out a cold start without retrying a
     * genuinely broken request for minutes.
     */
    public int $tries = 2;

    public int $timeout = 240;

    public function __construct(public readonly QuestionGeneration $generation)
    {
    }

    public function handle(GenerationService $generations): void
    {
        // Re-read so the job sees the status a concurrent request may already
        // have changed, rather than the snapshot taken at dispatch.
        $generation = $this->generation->fresh();

        if ($generation === null) {
            return;
        }

        $generations->run($generation);
    }

    /**
     * The last attempt failed before `handle()` could record a reason — a fatal
     * worker timeout, an out-of-memory kill. The batch is closed out here so it
     * never sits in `processing` forever.
     */
    public function failed(?Throwable $exception): void
    {
        $generation = $this->generation->fresh();

        if ($generation === null) {
            return;
        }

        app(GenerationService::class)->fail(
            $generation,
            $exception?->getMessage() ?? 'Generation did not finish.',
        );
    }
}
