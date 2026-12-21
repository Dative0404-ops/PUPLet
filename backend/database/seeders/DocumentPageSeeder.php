<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\DocumentPage;
use Illuminate\Database\Seeder;

/**
 * A handful of extracted pages for each seeded document.
 *
 * Enough for the pages endpoint and the document detail view to have something
 * real to render, without writing hundreds of rows per document — the point is
 * that the shape is exercised, not that the library is complete.
 *
 * Idempotent: matched on `[document_id, page_number]`.
 */
class DocumentPageSeeder extends Seeder
{
    private const PAGES_PER_DOCUMENT = 5;

    public function run(): void
    {
        foreach (Document::all() as $document) {
            for ($page = 1; $page <= self::PAGES_PER_DOCUMENT; $page++) {
                DocumentPage::updateOrCreate(
                    ['document_id' => $document->id, 'page_number' => $page],
                    [
                        'text' => "Page {$page} of {$document->title}. Review notes, sample items, and worked solutions for this component.",
                        'used_ocr' => false,
                    ],
                );
            }
        }
    }
}
