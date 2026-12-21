<?php

namespace App\Models;

use App\Enums\DocumentEventType;
use App\Enums\DocumentStatus;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A source document in the reviewer's library.
 *
 * Every question is meant to be traceable to the page of a document it came
 * from (`Question::sourceDocument()` + `source_page`); this is the top of that
 * trail, and the extraction pipeline below it turns a PDF into the per-page text
 * (`document_pages`) an author draws questions from.
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * `status` and `failure_reason` are deliberately absent: they move together,
     * so they are only ever written by `setStatus()` — the same discipline
     * `Question` applies to `status`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'subject_id',
        'original_name',
        'path',
        'description',
        'url',
        'page_count',
        'uploaded_by',
        'suggested_subject_id',
        'suggested_topic_id',
    ];

    /**
     * Mirror the column default so a freshly created instance — the one the
     * upload response is built from — reports the state the database stored.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => DocumentStatus::Uploaded->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'page_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function suggestedSubject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'suggested_subject_id');
    }

    /** @return BelongsTo<Topic, $this> */
    public function suggestedTopic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'suggested_topic_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'source_document_id');
    }

    /** @return HasMany<DocumentPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(DocumentPage::class)->orderBy('page_number');
    }

    /** @return HasMany<DocumentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(DocumentEvent::class)->latest('id');
    }

    /**
     * The retrievable passages the study assistant searches.
     *
     * Written by the AI service, ordered here the way they read: page first, then
     * position within the page.
     *
     * @return HasMany<DocumentChunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class)->orderBy('page_number')->orderBy('chunk_index');
    }

    public function isReady(): bool
    {
        return $this->status === DocumentStatus::Ready;
    }

    /**
     * The only way `status` changes — not reachable from mass assignment.
     *
     * `failure_reason` is cleared on every transition except into `failed`, so a
     * document that recovers cannot keep a stale reason. A history entry is
     * appended at the same time, which is what makes the timeline complete
     * without a second write at the call site.
     */
    public function setStatus(DocumentStatus $status, ?string $failureReason = null): void
    {
        $failed = $status === DocumentStatus::Failed;

        $this->forceFill([
            'status' => $status,
            'failure_reason' => $failed ? $failureReason : null,
        ])->save();

        $this->recordEvent(match ($status) {
            DocumentStatus::Uploaded => DocumentEventType::Uploaded,
            DocumentStatus::Processing => DocumentEventType::Processing,
            DocumentStatus::Ready => DocumentEventType::Extracted,
            DocumentStatus::Failed => DocumentEventType::Failed,
        }, $failed ? $failureReason : null);
    }

    /** Append one line to the document's history. */
    public function recordEvent(DocumentEventType $type, ?string $message = null, ?int $userId = null): DocumentEvent
    {
        return $this->events()->create([
            'type' => $type,
            'message' => $message,
            'user_id' => $userId,
        ]);
    }
}
