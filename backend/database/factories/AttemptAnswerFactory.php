<?php

namespace Database\Factories;

use App\Models\AttemptAnswer;
use App\Models\ExamAttempt;
use App\Models\Question;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttemptAnswer>
 */
class AttemptAnswerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_attempt_id' => ExamAttempt::factory(),
            'question_id' => Question::factory(),
            'position' => 0,
            // Identity mapping unless a caller supplies a real shuffle.
            'option_order' => [0, 1, 2, 3],
            'selected_index' => null,
            'flagged_for_review' => false,
            'answered_at' => null,
        ];
    }
}
