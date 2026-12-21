<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Console\Command;

/**
 * Seed the vectors the study assistant retrieves from.
 *
 * A document is embedded automatically once extraction finishes, so this is the
 * backfill: a library that predates the assistant, a document embedded under an
 * older model, or one whose embed call failed the first time. The write replaces
 * whatever was stored for the document, so running it again only refreshes what
 * is already there.
 */
class EmbedDocuments extends Command
{
    protected $signature = 'documents:embed';

    protected $description = 'Chunk and vectorise the ready documents for study-assistant retrieval';

    public function handle(DocumentService $documents): int
    {
        $ready = Document::query()
            ->where('status', DocumentStatus::Ready->value)
            ->orderBy('id')
            ->get();

        if ($ready->isEmpty()) {
            $this->info('No ready documents to embed.');

            return self::SUCCESS;
        }

        $embedded = 0;
        $failed = 0;

        foreach ($ready as $document) {
            if ($documents->embed($document)) {
                $embedded++;
                $this->line("Embedded \"{$document->title}\".");
            } else {
                $failed++;
                $this->warn("Could not embed \"{$document->title}\".");
            }
        }

        $this->info("Embedded {$embedded} of {$ready->count()} documents.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
