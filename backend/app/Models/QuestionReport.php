<?php

namespace App\Models;

use App\Enums\QuestionReportStatus;
use App\Enums\ReportReason;
use Database\Factories\QuestionReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A concern raised against a question.
 *
 * `status` is a state machine rather than an attribute: it is absent from
 * `$fillable`, and it moves together with `resolved_by`, `resolved_at` and
 * `resolution_note`, so the audit columns can never contradict the state — the
 * same discipline `Question` applies to its review status.
 */
class QuestionReport extends Model
{
    /** @use HasFactory<QuestionReportFactory> */
    use HasFactory;

    /**
     * `status` and the three resolution columns are deliberately absent: they
     * are only meaningful in step with one another, so they are written
     * together by `setStatus()`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'question_id',
        'reported_by',
        'reason',
        'detail',
    ];

    /**
     * Mirror the column default so a freshly created report — the one the store
     * response is built from — reports the state the database stored. A plain
     * default, not mass assignment.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => QuestionReportStatus::Open->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => QuestionReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @param Builder<QuestionReport> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', QuestionReportStatus::Open->value);
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /**
     * The only way `status` changes — not reachable from mass assignment.
     *
     * The four columns are written together so they can never drift: a resolved
     * report always names who settled it and when, and an open one carries
     * neither. Reopening therefore clears the resolution through the same write.
     */
    public function setStatus(
        QuestionReportStatus $status,
        ?int $resolverId = null,
        ?string $note = null,
    ): void {
        $settled = ! $status->isOpen();

        $this->forceFill([
            'status' => $status,
            'resolved_by' => $settled ? $resolverId : null,
            'resolved_at' => $settled ? now() : null,
            'resolution_note' => $settled ? $note : null,
        ])->save();
    }
}
