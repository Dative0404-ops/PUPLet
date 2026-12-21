<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One retrievable passage of a study document.
 *
 * Extraction stores a document as pages (`document_pages`); retrieval needs
 * finer grain, so the AI service splits those pages into overlapping chunks and
 * writes one row here per chunk, alongside its vector. `page_number` is kept so
 * an answer can cite the page it came from, and `chunk_index` gives the document
 * a stable reading order.
 *
 * Laravel never writes this table — the AI service is its only writer, through
 * `/embed-document` — so the model is read-only by convention: there is no
 * `embedding` attribute here, only the prose the assistant retrieves.
 */
class DocumentChunk extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'document_id',
        'page_number',
        'chunk_index',
        'content',
        'model',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'page_number' => 'integer',
            'chunk_index' => 'integer',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
