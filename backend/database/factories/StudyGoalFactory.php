<?php

namespace Database\Factories;

use App\Models\StudyGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudyGoal>
 */
class StudyGoalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            ...StudyGoal::DEFAULTS,
        ];
    }

    /** A candidate reaching for a higher bar than the default. */
    public function ambitious(): static
    {
        return $this->state(fn (array $attributes): array => [
            'weekly_exams' => 5,
            'weekly_minutes' => 360,
            'target_readiness' => 85,
        ]);
    }
}
