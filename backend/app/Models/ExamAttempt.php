<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Database\Factories\ExamAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamAttempt extends Model
{
    /** @use HasFactory<ExamAttemptFactory> */
    use HasFactory;

    /**
     * `status` is deliberately absent: it moves together with `submitted_at`
     * and the score columns, so it is only ever written by `finalize()` — the
     * same discipline `Question` applies to its review status.
     *
     * @var list<string>
     */
    protected $fillable = [
        'exam_id',
        'user_id',
        'started_at',
        'expires_at',
        'submitted_at',
        'question_order',
        'total_questions',
        'answered_count',
        'correct_count',
        'percentage',
        'passed',
    ];

    /**
     * Mirror the column default so a freshly created attempt — the one the
     * start response is built from — reports the same status the database
     * stored. Plain default, not mass assignment.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => AttemptStatus::InProgress->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttemptStatus::class,
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'question_order' => 'array',
            'total_questions' => 'integer',
            'answered_count' => 'integer',
            'correct_count' => 'integer',
            'percentage' => 'float',
            'passed' => 'boolean',
        ];
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AttemptAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }

    public function isInProgress(): bool
    {
        return $this->status === AttemptStatus::InProgress;
    }

    /** The server-side deadline has passed. Only meaningful on a timed exam. */
    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Close the attempt, stamping the status and the whole outcome together so
     * they can never drift apart.
     */
    public function finalize(
        AttemptStatus $status,
        int $correct,
        int $answered,
        float $percentage,
        bool $passed,
    ): void {
        $this->forceFill([
            'status' => $status,
            'correct_count' => $correct,
            'answered_count' => $answered,
            'percentage' => $percentage,
            'passed' => $passed,
            'submitted_at' => now(),
        ])->save();
    }
}
