<?php

namespace Database\Factories;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            // Optional by design — an item can exist before the taxonomy settles.
            'topic_id' => null,
            'body' => fake()->sentence().'?',
            'options' => [
                fake()->words(3, true),
                fake()->words(3, true),
                fake()->words(3, true),
                fake()->words(3, true),
            ],
            'correct_index' => 0,
            'explanation' => fake()->paragraph(),
            'difficulty' => Difficulty::Medium,
            'bloom_level' => fake()->randomElement(BloomLevel::cases()),
            'source_document_id' => null,
            'source_page' => null,
            'origin' => QuestionOrigin::Manual,
        ];
    }

    /** An item the AI service drafted rather than a human. */
    public function ai(): static
    {
        return $this->state(fn (array $attributes) => [
            'origin' => QuestionOrigin::Ai,
        ]);
    }

    public function easy(): static
    {
        return $this->state(fn (array $attributes) => [
            'difficulty' => Difficulty::Easy,
        ]);
    }

    public function medium(): static
    {
        return $this->state(fn (array $attributes) => [
            'difficulty' => Difficulty::Medium,
        ]);
    }

    public function hard(): static
    {
        return $this->state(fn (array $attributes) => [
            'difficulty' => Difficulty::Hard,
        ]);
    }

    /**
     * Waiting on a reviewer.
     *
     * `status` is a state machine, not an attribute: it is absent from
     * `$fillable`, so `state()` would silently drop it. Every status therefore
     * goes through `Question::setReviewStatus()` after the row exists — the same
     * reason `UserFactory::admin()` writes `role` through `changeRole()`.
     */
    public function pending(): static
    {
        return $this->afterCreating(
            fn (Question $question) => $question->setReviewStatus(QuestionStatus::Pending)
        );
    }

    /** Signed off by a reviewer, which the audit columns then record. */
    public function verified(?User $reviewer = null): static
    {
        return $this->afterCreating(
            fn (Question $question) => $question->setReviewStatus(
                QuestionStatus::Verified,
                ($reviewer ?? User::factory()->admin()->create())->id,
            )
        );
    }

    /** Sent back by a reviewer. */
    public function rejected(): static
    {
        return $this->afterCreating(
            fn (Question $question) => $question->setReviewStatus(QuestionStatus::Rejected)
        );
    }

    /** Retired from the bank without deleting it. */
    public function archived(): static
    {
        return $this->afterCreating(
            fn (Question $question) => $question->setReviewStatus(QuestionStatus::Archived)
        );
    }
}
