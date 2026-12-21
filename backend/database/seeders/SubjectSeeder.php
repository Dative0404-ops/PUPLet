<?php

namespace Database\Seeders;

use App\Enums\SubjectCategory;
use App\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * The three coverage areas the LET examines, and the subjects inside each.
 *
 * `code` is the stable handle — the SPA and future imports key off it — so the
 * seeder matches on it and refreshes everything else. That keeps re-running
 * `db:seed` idempotent and lets a rename here flow through without duplicating
 * a subject.
 */
class SubjectSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->subjects() as $code => $attributes) {
            Subject::updateOrCreate(['code' => $code], $attributes);
        }
    }

    /**
     * @return array<string, array{name: string, category: SubjectCategory, description: string}>
     */
    private function subjects(): array
    {
        return [
            // General Education — the common core every candidate sits.
            'GENED-ENG' => [
                'name' => 'English',
                'category' => SubjectCategory::GenEd,
                'description' => 'Grammar, vocabulary, and reading comprehension.',
            ],
            'GENED-FIL' => [
                'name' => 'Filipino',
                'category' => SubjectCategory::GenEd,
                'description' => 'Wika, gramatika, panitikan, at pagbasa.',
            ],
            'GENED-MATH' => [
                'name' => 'Mathematics',
                'category' => SubjectCategory::GenEd,
                'description' => 'Number theory, algebra, geometry, and problem solving.',
            ],
            'GENED-SCI' => [
                'name' => 'Science',
                'category' => SubjectCategory::GenEd,
                'description' => 'Earth science, biology, and physical science.',
            ],
            'GENED-SOC' => [
                'name' => 'Social Studies',
                'category' => SubjectCategory::GenEd,
                'description' => 'Philippine history, government, and economics.',
            ],

            // Professional Education — the pedagogy core.
            'PROFED-CAD' => [
                'name' => 'The Child and Adolescent Learners',
                'category' => SubjectCategory::ProfEd,
                'description' => 'Development and learning principles across the school years.',
            ],
            'PROFED-TP' => [
                'name' => 'The Teaching Profession',
                'category' => SubjectCategory::ProfEd,
                'description' => 'The Code of Ethics and the legal bases of Philippine education.',
            ],
            'PROFED-FLC' => [
                'name' => 'Facilitating Learner-Centered Teaching',
                'category' => SubjectCategory::ProfEd,
                'description' => 'Learner-centered pedagogy and classroom management.',
            ],
            'PROFED-ASL' => [
                'name' => 'Assessment in Learning',
                'category' => SubjectCategory::ProfEd,
                'description' => 'Assessment of, for, and as learning; test construction.',
            ],
            'PROFED-TTL' => [
                'name' => 'Technology for Teaching and Learning',
                'category' => SubjectCategory::ProfEd,
                'description' => 'Technology integration frameworks and digital citizenship.',
            ],

            // Major — the candidate's chosen specialization.
            'MAJOR-ENG' => [
                'name' => 'English Specialization',
                'category' => SubjectCategory::Major,
                'description' => 'Literary criticism, linguistics, and advanced composition.',
            ],
            'MAJOR-MATH' => [
                'name' => 'Mathematics Specialization',
                'category' => SubjectCategory::Major,
                'description' => 'Calculus, linear algebra, and abstract mathematics.',
            ],
            'MAJOR-SCI' => [
                'name' => 'Science Specialization',
                'category' => SubjectCategory::Major,
                'description' => 'Chemistry, physics, and advanced biological science.',
            ],
        ];
    }
}
