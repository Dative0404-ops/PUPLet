<?php

namespace App\Models;

use App\Enums\QuestionVerificationStatus;
use Database\Factories\QuestionVerificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One AI review of a question.
 *
 * The mirror of `QuestionGeneration`: a reviewer asks for a check, the work is
 * queued, and this row is the handle the SPA polls until the verdict lands. The
 * verdict is advisory — a reviewer still presses Approve or Reject — so nothing
 * here can move a question into the examinable pool on its own.
 *
 * `status` is a state machine rather than an attribute: it is absent from
 * `$fillable`, so request input can never reach it and every change goes through
 * `setStatus()`. The verdict columns ARE fillable — they are the AI service's
 * findings, written once by the pipeline, not a privilege — the same way
 * `QuestionGeneration` holds its request parameters.
 */
class QuestionVerification extends Model
{
    /** @use HasFactory<QuestionVerificationFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'question_id',
        'requested_by',
        'provider',
        'model',
        'answer_correct',
        'explanation_accurate',
        'relevant_to_source',
        'ambiguous',
        'unsupported_info',
        'recommended_index',
        'quality_score',
        'confidence',
        'cited_pages',
        'duplicates',
        'issues',
        'source_available',
    ];

    /**
     * Mirror the column defaults so a freshly created instance — the one the
     * queue response is built from — reports the state the database stored.
     * Plain defaults, not mass assignment: `status` is still absent from
     * `$fillable`.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => QuestionVerificationStatus::Queued->value,
        'source_available' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answer_correct' => 'boolean',
            'explanation_accurate' => 'boolean',
            'relevant_to_source' => 'boolean',
            'ambiguous' => 'boolean',
            'unsupported_info' => 'boolean',
            'recommended_index' => 'integer',
            'quality_score' => 'integer',
            // Stored as a fraction 0–1; exposed as a number, not the string a
            // `decimal` cast would return, because the UI renders it as one.
            'confidence' => 'float',
            'cited_pages' => 'array',
            'duplicates' => 'array',
            'issues' => 'array',
            'source_available' => 'boolean',
            'status' => QuestionVerificationStatus::class,
        ];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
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
     * `failure_reason` is meaningful only in `failed`, so the two move together
     * here rather than by two writes at the call site.
     */
    public function setStatus(QuestionVerificationStatus $status, ?string $failureReason = null): void
    {
        $this->forceFill([
            'status' => $status,
            'failure_reason' => $status === QuestionVerificationStatus::Failed ? $failureReason : null,
        ])->save();
    }
}
