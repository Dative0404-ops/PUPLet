<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Hand one uploaded document to the AI service and record what comes back.
 *
 * The work is queued because extraction is slow and fallible — OCR on a scanned
 * PDF can take a minute — and because the upload response must not wait on it.
 * The document exists the moment the request returns; the pipeline catches up
 * behind it, and the SPA polls for the status change.
 *
 * `DocumentService::extract()` owns the HTTP call and the status transitions, so
 * this class stays a thin adapter between the queue and the pipeline — the same
 * split the controllers use.
 */
class ExtractDocumentJob implements ShouldQueue
{
    use Queueable;

    /**
     * A PDF that needs OCR can take a while, and the AI service has its own
     * timeout. Two attempts is enough to ride out a cold start without leaving a
     * genuinely broken file retrying for minutes.
     */
    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(public readonly Document $document)
    {
    }

    public function handle(DocumentService $documents): void
    {
        // The row is re-read so the job sees the status a concurrent request
        // may already have changed, rather than the snapshot taken at dispatch.
        $document = $this->document->fresh();

        if ($document === null) {
            return;
        }

        $documents->extract($document);
    }

    /**
     * The last attempt failed before `handle()` could record a reason — a fatal
     * worker timeout, an out-of-memory kill. The document is closed out here so
     * it never sits in `processing` forever.
     */
    public function failed(?Throwable $exception): void
    {
        $document = $this->document->fresh();

        if ($document === null) {
            return;
        }

        app(DocumentService::class)->fail(
            $document,
            $exception?->getMessage() ?? 'Extraction did not finish.',
        );
    }
}
