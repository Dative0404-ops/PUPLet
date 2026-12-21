<?php

namespace Database\Factories;

use App\Enums\ExamMode;
use App\Models\Exam;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Practice Set '.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'mode' => ExamMode::Practice,
            'timed' => false,
            'duration_minutes' => null,
            // Unscoped by default: the pool is every question.
            'area' => null,
            'subject_id' => null,
            'topic_id' => null,
            'difficulty' => null,
            'question_count' => 10,
            'passing_percentage' => 75,
            'is_published' => false,
            'created_by' => null,
        ];
    }

    /** A curated, published mock board sitting. */
    public function mockBoard(): static
    {
        return $this->state(fn (array $attributes) => [
            'mode' => ExamMode::MockBoard,
            'timed' => true,
            'duration_minutes' => 120,
            'question_count' => 20,
            'is_published' => true,
        ]);
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_published' => true,
        ]);
    }

    public function timed(int $minutes = 60): static
    {
        return $this->state(fn (array $attributes) => [
            'timed' => true,
            'duration_minutes' => $minutes,
        ]);
    }
}
