<?php

namespace App\Models;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionReportStatus;
use App\Enums\QuestionStatus;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
        // Which AI batch drafted this item, if one did. Provenance, like
        // `origin` and `source_document_id`: not a privilege.
        'generation_id',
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

    /**
     * The AI batch this item was drafted by, if any.
     *
     * @return BelongsTo<QuestionGeneration, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(QuestionGeneration::class, 'generation_id');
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
     * Every AI review this item has been given, newest first.
     *
     * @return HasMany<QuestionVerification, $this>
     */
    public function verifications(): HasMany
    {
        return $this->hasMany(QuestionVerification::class)->orderByDesc('id');
    }

    /**
     * The latest AI review, for the queue and the bank list.
     *
     * A reviewer reads one verdict beside the Approve/Reject buttons, not the
     * history, so the surfaces eager-load this single row rather than the whole
     * collection.
     *
     * @return HasOne<QuestionVerification, $this>
     */
    public function latestVerification(): HasOne
    {
        return $this->hasOne(QuestionVerification::class)->latestOfMany();
    }

    /**
     * Every concern raised against this item, newest first.
     *
     * @return HasMany<QuestionReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(QuestionReport::class)->orderByDesc('id');
    }

    /**
     * The reports still awaiting a moderator, newest first.
     *
     * The moderation queue counts these per question, so the relationship is
     * eager-loaded with a count rather than the whole history.
     *
     * @return HasMany<QuestionReport, $this>
     */
    public function openReports(): HasMany
    {
        return $this->hasMany(QuestionReport::class)->where('status', QuestionReportStatus::Open->value);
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
