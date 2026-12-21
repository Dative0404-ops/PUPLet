<?php

namespace App\Models;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionGenerationStatus;
use App\Enums\QuestionType;
use Database\Factories\QuestionGenerationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One AI drafting batch.
 *
 * A reviewer picks a page window and a few directives, the backend queues the
 * work, and this row is the handle they poll: it starts `queued`, moves to
 * `processing` while the provider is being called, and ends `completed` or
 * `failed`. The items it produced hang off `questions()` via `generation_id`.
 */
class QuestionGeneration extends Model
{
    /** @use HasFactory<QuestionGenerationFactory> */
    use HasFactory;

    /**
     * `status`, `failure_reason` and `generated_count` are deliberately absent:
     * they are only meaningful together with the transition that produced them,
     * so they are written by `setStatus()` — the same discipline `Document`
     * applies to its pipeline columns.
     *
     * @var list<string>
     */
    protected $fillable = [
        'document_id',
        'subject_id',
        'topic_id',
        'page_from',
        'page_to',
        'count',
        'difficulty',
        'question_type',
        'bloom_level',
        'requested_by',
    ];

    /**
     * Mirror the column defaults so a freshly created instance — the one the
     * dispatch response is built from — reports the state the database stored.
     * Plain defaults, not mass assignment: `status` is still absent from
     * `$fillable`, so request input can never reach it.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => QuestionGenerationStatus::Queued->value,
        'generated_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'page_from' => 'integer',
            'page_to' => 'integer',
            'count' => 'integer',
            'generated_count' => 'integer',
            'difficulty' => Difficulty::class,
            'question_type' => QuestionType::class,
            'bloom_level' => BloomLevel::class,
            'status' => QuestionGenerationStatus::class,
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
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

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * The items this batch drafted, newest first.
     *
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'generation_id')->orderByDesc('id');
    }

    /** @return HasMany<AiUsageLog, $this> */
    public function usageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    /**
     * The only way `status` changes — not reachable from mass assignment.
     *
     * `failure_reason` is meaningful only in `failed` and `generated_count` only
     * once a run has finished producing something, so the three move together
     * here rather than by three writes at the call site. A run that completes
     * without producing an item records `0` — a real answer, not a failure.
     */
    public function setStatus(
        QuestionGenerationStatus $status,
        ?string $failureReason = null,
        int $generatedCount = 0,
    ): void {
        $attributes = [
            'status' => $status,
            'failure_reason' => $status === QuestionGenerationStatus::Failed ? $failureReason : null,
        ];

        // Only a finished run carries a count; every other transition leaves the
        // column where it was rather than resetting it to zero.
        if ($status === QuestionGenerationStatus::Completed) {
            $attributes['generated_count'] = $generatedCount;
        }

        $this->forceFill($attributes)->save();
    }
}
