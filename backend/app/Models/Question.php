<?php

namespace App\Models;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * `status` and its three audit columns (`verified_by`, `verified_at`,
     * `archived_at`) are deliberately absent: status is a state machine, and the
     * audit columns are only meaningful in step with it, so they are written
     * together by `setReviewStatus()`. `origin` stays mass assignable — it is
     * provenance (who or what produced the item), not a privilege.
     *
     * @var list<string>
     */
    protected $fillable = [
        'subject_id',
        'topic_id',
        'body',
        'options',
        'correct_index',
        'explanation',
        'difficulty',
        'bloom_level',
        'source_document_id',
        'source_page',
        'origin',
    ];

    /**
     * Mirror the column defaults so a freshly created instance — the one the
     * create response is built from — reports the same state the database
     * already stored. Plain defaults, not mass assignment: `status` is still
     * absent from `$fillable`, so request input can never reach it.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => QuestionStatus::Draft->value,
        'origin' => QuestionOrigin::Manual->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_index' => 'integer',
            'source_page' => 'integer',
            'difficulty' => Difficulty::class,
            'bloom_level' => BloomLevel::class,
            'origin' => QuestionOrigin::class,
            'status' => QuestionStatus::class,
            'verified_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasMany<AttemptAnswer, $this> */
    public function attemptAnswers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }

    /**
     * The only way `status` changes — not reachable from mass assignment.
     *
     * The four columns are written together so they can never drift: `verified`
     * is meaningless without the reviewer it credits and the moment it happened,
     * `archived` without the moment it was archived. At most one audit pair is
     * populated at a time, so rejecting, reopening or archiving clears any
     * earlier verification.
     */
    public function setReviewStatus(QuestionStatus $status, ?int $reviewerId = null): void
    {
        $verified = $status === QuestionStatus::Verified;

        $this->forceFill([
            'status' => $status,
            'verified_by' => $verified ? $reviewerId : null,
            'verified_at' => $verified ? now() : null,
            'archived_at' => $status === QuestionStatus::Archived ? now() : null,
        ])->save();
    }
}
