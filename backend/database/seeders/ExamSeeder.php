<?php

namespace Database\Seeders;

use App\Enums\ExamMode;
use App\Enums\SubjectCategory;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The curated mock board sittings.
 *
 * One per part of the LET, each timed and published so the catalogue has
 * something to show from the first sign-in. Questions are not attached here —
 * a blueprint only describes its scope, and the items are drawn when a sitting
 * starts.
 *
 * Idempotent: exams are matched on `title`, so re-seeding leaves a candidate's
 * existing attempts and the exam's identity untouched.
 */
class ExamSeeder extends Seeder
{
    public function run(): void
    {
        $reviewerId = User::where('email', 'admin@pup.edu.ph')->value('id');

        foreach ($this->exams() as $row) {
            Exam::firstOrCreate(
                ['title' => $row['title']],
                [
                    'description' => $row['description'],
                    'mode' => ExamMode::MockBoard,
                    'timed' => true,
                    'duration_minutes' => $row['duration_minutes'],
                    'area' => $row['area'],
                    'question_count' => $row['question_count'],
                    'passing_percentage' => 75,
                    'is_published' => true,
                    'created_by' => $reviewerId,
                ],
            );
        }
    }

    /**
     * @return list<array{
     *     title: string,
     *     description: string,
     *     area: SubjectCategory,
     *     duration_minutes: int,
     *     question_count: int,
     * }>
     */
    private function exams(): array
    {
        return [
            [
                'title' => 'Mock Board Exam — General Education',
                'description' => 'A timed run at the General Education component of the LET.',
                'area' => SubjectCategory::GenEd,
                'duration_minutes' => 60,
                'question_count' => 5,
            ],
            [
                'title' => 'Mock Board Exam — Professional Education',
                'description' => 'A timed run at the Professional Education component of the LET.',
                'area' => SubjectCategory::ProfEd,
                'duration_minutes' => 60,
                'question_count' => 5,
            ],
            [
                'title' => 'Mock Board Exam — Major Area',
                'description' => 'A timed run at the Major Area component of the LET.',
                'area' => SubjectCategory::Major,
                'duration_minutes' => 90,
                'question_count' => 5,
            ],
        ];
    }
}
