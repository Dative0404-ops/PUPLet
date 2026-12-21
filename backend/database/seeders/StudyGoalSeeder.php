<?php

namespace Database\Seeders;

use App\Models\StudyGoal;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A starting goal for the demo candidate.
 *
 * Only the documented student account gets one: the goal is per-candidate and
 * the dashboard falls back to the model's defaults when none exists, so seeding
 * one for an arbitrary user would invent a target nobody chose.
 *
 * Idempotent: matched on `user_id`, so re-seeding does not overwrite a target the
 * candidate has since changed.
 */
class StudyGoalSeeder extends Seeder
{
    public function run(): void
    {
        $studentId = User::where('email', 'student@pup.edu.ph')->value('id');

        if ($studentId === null) {
            return;
        }

        StudyGoal::firstOrCreate(
            ['user_id' => $studentId],
            [
                'weekly_exams' => 3,
                'weekly_minutes' => 240,
                'target_readiness' => 80,
            ],
        );
    }
}
