<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Chunk and vectorise a freshly extracted document.
 *
 * Queued behind extraction because the embeddings call costs money and must not
 * make the upload or the extraction wait. The document is already `ready` and
 * readable when this runs; what it adds is retrievability — the passages the
 * study assistant searches.
 *
 * `DocumentService::embed()` owns the HTTP call, so this stays a thin adapter
 * between the queue and the pipeline, the same split ExtractDocumentJob uses.
 */
class EmbedDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 240;

    public function __construct(public readonly Document $document)
    {
    }

    public function handle(DocumentService $documents): void
    {
        // Re-read so the job sees the status extraction left behind rather than
        // the snapshot taken when it was queued.
        $document = $this->document->fresh();

        // Nothing to embed unless extraction actually produced pages.
        if ($document === null || ! $document->isReady()) {
            return;
        }

        $documents->embed($document);
    }
}
