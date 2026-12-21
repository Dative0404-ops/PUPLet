<?php

namespace App\Models;

use Database\Factories\DocumentPageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One page of extracted text.
 *
 * `text` is nullable: a scanned page that neither the text layer nor OCR could
 * read is still a page, and the row has to exist for the count to hold.
 */
class DocumentPage extends Model
{
    /** @use HasFactory<DocumentPageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'document_id',
        'page_number',
        'text',
        'used_ocr',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'page_number' => 'integer',
            'used_ocr' => 'boolean',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
