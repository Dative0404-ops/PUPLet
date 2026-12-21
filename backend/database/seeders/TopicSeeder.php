<?php

namespace Database\Seeders;

use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Database\Seeder;

/**
 * A starter taxonomy, two to three topics per subject.
 *
 * Topics are keyed by `[subject_id, name]` — the column pair the unique index
 * covers — so re-seeding updates descriptions instead of piling up duplicates.
 */
class TopicSeeder extends Seeder
{
    public function run(): void
    {
        $subjectIds = Subject::pluck('id', 'code');

        foreach ($this->topics() as $code => $names) {
            foreach ($names as $name) {
                Topic::updateOrCreate(
                    ['subject_id' => $subjectIds[$code], 'name' => $name],
                    ['description' => null],
                );
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function topics(): array
    {
        return [
            'GENED-ENG' => ['Grammar and Usage', 'Vocabulary', 'Reading Comprehension'],
            'GENED-FIL' => ['Wika at Gramatika', 'Panitikan', 'Pagbasa at Pagsulat'],
            'GENED-MATH' => ['Number Theory', 'Algebra', 'Geometry'],
            'GENED-SCI' => ['Earth Science', 'Biology', 'Physical Science'],
            'GENED-SOC' => ['Philippine History', 'Economics', 'Government and Constitution'],

            'PROFED-CAD' => ['Child and Adolescent Development', 'Learning Theories'],
            'PROFED-TP' => ['Code of Ethics for Professional Teachers', 'Legal Bases of Education'],
            'PROFED-FLC' => ['Learner-Centered Teaching', 'Classroom Management'],
            'PROFED-ASL' => ['Assessment of Learning', 'Test Construction'],
            'PROFED-TTL' => ['Technology Integration', 'Digital Citizenship'],

            'MAJOR-ENG' => ['Literary Criticism', 'English Linguistics'],
            'MAJOR-MATH' => ['Calculus', 'Linear Algebra'],
            'MAJOR-SCI' => ['Chemistry', 'Physics'],
        ];
    }
}
