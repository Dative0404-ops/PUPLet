<?php

namespace Database\Factories;

use App\Enums\QuestionVerificationStatus;
use App\Models\Question;
use App\Models\QuestionVerification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionVerification>
 */
class QuestionVerificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory(),
            // Left to the caller: the requester is whoever asked for the check.
            'requested_by' => null,
        ];
    }

    /**
     * `status` is a state machine, not a plain attribute: it is absent from
     * `$fillable`, so every status goes through
     * `QuestionVerification::setStatus()` after the row exists — the same reason
     * `QuestionGenerationFactory` uses `afterCreating()`.
     */
    public function queued(): static
    {
        return $this->afterCreating(
            fn (QuestionVerification $verification) => $verification->setStatus(QuestionVerificationStatus::Queued)
        );
    }

    /** The provider call is in flight. */
    public function processing(): static
    {
        return $this->afterCreating(
            fn (QuestionVerification $verification) => $verification->setStatus(QuestionVerificationStatus::Processing)
        );
    }

    /**
     * A review that landed, with a clean verdict.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function completed(array $attributes = []): static
    {
        return $this->afterCreating(function (QuestionVerification $verification) use ($attributes): void {
            $verification->fill(array_merge([
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
                'answer_correct' => true,
                'explanation_accurate' => true,
                'relevant_to_source' => true,
                'ambiguous' => false,
                'unsupported_info' => false,
                'recommended_index' => null,
                'quality_score' => 100,
                'confidence' => 0.9,
                'cited_pages' => [],
                'duplicates' => [],
                'issues' => [],
                'source_available' => false,
            ], $attributes))->save();

            $verification->setStatus(QuestionVerificationStatus::Completed);
        });
    }

    /** Failed, with a reason recorded. */
    public function failed(string $reason = 'The AI service could not review this item.'): static
    {
        return $this->afterCreating(
            fn (QuestionVerification $verification) => $verification->setStatus(
                QuestionVerificationStatus::Failed,
                $reason,
            )
        );
    }

    /** A review of a particular item. */
    public function forQuestion(Question $question): static
    {
        return $this->state(fn (array $attributes) => ['question_id' => $question->id]);
    }
}
