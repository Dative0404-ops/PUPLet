<?php

namespace App\Models;

use Database\Factories\AttemptAnswerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttemptAnswer extends Model
{
    /** @use HasFactory<AttemptAnswerFactory> */
    use HasFactory;

    /**
     * `is_correct` is absent: it is derived by the scorer, never sent by the
     * client, so it is written through `forceFill` rather than mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'exam_attempt_id',
        'question_id',
        'position',
        'option_order',
        'selected_index',
        'flagged_for_review',
        'answered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'option_order' => 'array',
            'position' => 'integer',
            'selected_index' => 'integer',
            'flagged_for_review' => 'boolean',
            'is_correct' => 'boolean',
            'answered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ExamAttempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /**
     * The display position of the correct choice for this attempt.
     *
     * This is the whole point of storing `option_order`: the correct answer is
     * wherever `questions.correct_index` ended up after the shuffle. Returns
     * null only if the mapping is malformed, which the scorer treats as wrong.
     */
    public function correctPosition(): ?int
    {
        $position = array_search($this->question->correct_index, $this->option_order, true);

        return $position === false ? null : (int) $position;
    }

    /** The choices in the order the candidate saw them. */
    public function displayOptions(): array
    {
        $options = $this->question->options;

        return array_map(static fn (int $original): string => $options[$original], $this->option_order);
    }
}
