<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamAttempt>
 */
class ExamAttemptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'user_id' => User::factory(),
            'started_at' => now(),
            'expires_at' => null,
            'submitted_at' => null,
            'question_order' => [],
            'total_questions' => 0,
            'answered_count' => 0,
            'correct_count' => 0,
            'percentage' => null,
            'passed' => null,
        ];
    }
}
