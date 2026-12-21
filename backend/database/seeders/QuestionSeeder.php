<?php

namespace Database\Seeders;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Models\Document;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A hand-written starter bank.
 *
 * These are real LET-style items rather than faker output, because the point of
 * seeding them is to give the admin question list believable rows to filter:
 * all three difficulties, all five statuses, and both origins are represented,
 * and the pages of the seeded documents are cited as provenance.
 *
 * Idempotent: items are matched on `[subject_id, body]`, and `status` is only
 * rewritten when it actually differs, so re-seeding does not restamp the
 * verification audit columns.
 */
class QuestionSeeder extends Seeder
{
    public function run(): void
    {
        $subjectIds = Subject::pluck('id', 'code');
        $documentIds = Document::pluck('id', 'title');
        $reviewerId = User::where('email', 'admin@pup.edu.ph')->value('id');

        $topics = Topic::with('subject')->get()
            ->keyBy(fn (Topic $topic): string => $topic->subject->code.'|'.$topic->name);

        foreach ($this->questions() as $row) {
            $code = $row['subject'];
            $subjectId = $subjectIds[$code];

            $question = Question::firstOrCreate(
                ['subject_id' => $subjectId, 'body' => $row['body']],
                [
                    'topic_id' => $topics->get($code.'|'.$row['topic'])?->id,
                    'options' => $row['options'],
                    'correct_index' => $row['correct_index'],
                    'explanation' => $row['explanation'],
                    'difficulty' => $row['difficulty'],
                    'bloom_level' => $row['bloom_level'],
                    'source_document_id' => $this->documentIdFor($code, $documentIds),
                    'source_page' => $row['source_page'],
                    'origin' => $row['origin'] ?? QuestionOrigin::Manual,
                ],
            );

            // `status` is not mass assignable, so it is applied through the
            // model's own transition method — the same route the API takes.
            if ($question->status !== $row['status']) {
                $question->setReviewStatus($row['status'], $reviewerId);
            }
        }
    }

    /**
     * Every item cites the document for its component.
     *
     * @param  \Illuminate\Support\Collection<string, int>  $documentIds
     */
    private function documentIdFor(string $code, $documentIds): ?int
    {
        $title = match (Str::before($code, '-')) {
            'GENED' => 'LET Reviewer 2024 — General Education',
            'PROFED' => 'LET Reviewer 2024 — Professional Education',
            default => 'LET Reviewer 2024 — Majors',
        };

        return $documentIds[$title] ?? null;
    }

    /**
     * @return list<array{
     *     subject: string,
     *     topic: string,
     *     body: string,
     *     options: list<string>,
     *     correct_index: int,
     *     explanation: string,
     *     difficulty: Difficulty,
     *     bloom_level: BloomLevel,
     *     source_page: int|null,
     *     status: QuestionStatus,
     *     origin?: QuestionOrigin,
     * }>
     */
    private function questions(): array
    {
        return [
            [
                'subject' => 'GENED-ENG',
                'topic' => 'Grammar and Usage',
                'body' => 'Which sentence observes correct subject-verb agreement?',
                'options' => [
                    'The list of requirements were posted on the board.',
                    'The list of requirements was posted on the board.',
                    'The list of requirements have been posted on the board.',
                    'The list of requirements are posted on the board.',
                ],
                'correct_index' => 1,
                'explanation' => 'The subject is "list", which is singular. The prepositional phrase "of requirements" does not change the number of the verb.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Remember,
                'source_page' => 14,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-ENG',
                'topic' => 'Vocabulary',
                'body' => 'Choose the word that best fits: "The lecturer\'s explanation was so ___ that even the slowest student followed it."',
                'options' => ['abstruse', 'lucid', 'redundant', 'ambiguous'],
                'correct_index' => 1,
                'explanation' => '"Lucid" means clear and easy to understand, which is what the sentence calls for; "abstruse" and "ambiguous" mean the opposite.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Understand,
                'source_page' => 27,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-FIL',
                'topic' => 'Panitikan',
                'body' => 'Alin sa mga sumusunod ang akdang isinulat ni Jose Rizal na naglalahad ng mga suliranin sa lipunang Pilipino noong panahon ng Kastila?',
                'options' => ['Noli Me Tangere', 'Florante at Laura', 'Ibong Adarna', 'Ang Panday'],
                'correct_index' => 0,
                'explanation' => 'Ang Noli Me Tangere ay nobelang sinulat ni Jose Rizal; ang Florante at Laura ay kay Francisco Balagtas, at ang Ibong Adarna ay isang korido.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Remember,
                'source_page' => 8,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-MATH',
                'topic' => 'Number Theory',
                'body' => 'Which of the following numbers is divisible by both 3 and 4?',
                'options' => ['114', '132', '146', '218'],
                'correct_index' => 1,
                'explanation' => 'A number divisible by both 3 and 4 must be divisible by 12. Only 132 = 12 x 11 is a multiple of 12.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Apply,
                'source_page' => 41,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-MATH',
                'topic' => 'Algebra',
                'body' => 'If x + 1/x = 5, what is the value of x^2 + 1/x^2?',
                'options' => ['21', '23', '25', '27'],
                'correct_index' => 1,
                'explanation' => 'Squaring both sides gives x^2 + 2 + 1/x^2 = 25, so x^2 + 1/x^2 = 23.',
                'difficulty' => Difficulty::Hard,
                'bloom_level' => BloomLevel::Apply,
                'source_page' => 55,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-SCI',
                'topic' => 'Earth Science',
                'body' => 'Which layer of the atmosphere contains the ozone layer that absorbs most of the sun\'s ultraviolet radiation?',
                'options' => ['Troposphere', 'Stratosphere', 'Mesosphere', 'Thermosphere'],
                'correct_index' => 1,
                'explanation' => 'The ozone layer sits in the stratosphere, roughly 15 to 35 kilometres above the surface.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Remember,
                'source_page' => 63,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-SCI',
                'topic' => 'Biology',
                'body' => 'In photosynthesis, which gas is released as a by-product of the light-dependent reactions?',
                'options' => ['Carbon dioxide', 'Nitrogen', 'Oxygen', 'Methane'],
                'correct_index' => 2,
                'explanation' => 'Splitting water in the light-dependent reactions produces oxygen, which diffuses out of the leaf.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Understand,
                'source_page' => 71,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-SOC',
                'topic' => 'Philippine History',
                'body' => 'The Katipunan was founded in 1892 by which Filipino revolutionary?',
                'options' => ['Emilio Aguinaldo', 'Andres Bonifacio', 'Apolinario Mabini', 'Marcelo H. del Pilar'],
                'correct_index' => 1,
                'explanation' => 'Andres Bonifacio founded the Kataastaasan, Kagalanggalangang Katipunan ng mga Anak ng Bayan in July 1892.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Remember,
                'source_page' => 12,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'GENED-SOC',
                'topic' => 'Economics',
                'body' => 'When the price of a good rises and, all else equal, the quantity demanded falls, this illustrates:',
                'options' => [
                    'the law of supply',
                    'the law of demand',
                    'the law of diminishing returns',
                    'the law of comparative advantage',
                ],
                'correct_index' => 1,
                'explanation' => 'The inverse relationship between price and quantity demanded is the law of demand.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Understand,
                'source_page' => 24,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'PROFED-CAD',
                'topic' => 'Child and Adolescent Development',
                'body' => 'A learner can classify objects by shape and size but cannot yet reason about abstract propositions. According to Piaget, this learner is in the:',
                'options' => [
                    'sensorimotor stage',
                    'preoperational stage',
                    'concrete operational stage',
                    'formal operational stage',
                ],
                'correct_index' => 2,
                'explanation' => 'Classification and conservation emerge in the concrete operational stage (about 7 to 11 years), where reasoning is still tied to concrete objects.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Apply,
                'source_page' => 18,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'PROFED-TP',
                'topic' => 'Code of Ethics for Professional Teachers',
                'body' => 'Under the Code of Ethics for Professional Teachers, a teacher who learns of a colleague\'s misconduct should FIRST:',
                'options' => [
                    'report the matter to the proper school authorities',
                    'post about it on social media',
                    'confront the colleague in front of the class',
                    'ignore it to avoid conflict',
                ],
                'correct_index' => 0,
                'explanation' => 'The Code directs teachers to bring grievances and violations to the proper school authorities rather than to public or unofficial channels.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Understand,
                'source_page' => 33,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'PROFED-FLC',
                'topic' => 'Learner-Centered Teaching',
                'body' => 'Vygotsky\'s zone of proximal development is used to justify which classroom practice?',
                'options' => [
                    'grouping learners by ability and never regrouping them',
                    'providing temporary scaffolds that are removed as competence grows',
                    'testing first, then teaching only the unmastered items',
                    'letting learners discover everything without any guidance',
                ],
                'correct_index' => 1,
                'explanation' => 'The ZPD is the gap between what a learner can do alone and what they can do with help, so instruction targets that gap with support that is gradually withdrawn.',
                'difficulty' => Difficulty::Hard,
                'bloom_level' => BloomLevel::Analyze,
                'source_page' => 46,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'PROFED-ASL',
                'topic' => 'Assessment of Learning',
                'body' => 'Which assessment is used to make instructional decisions DURING teaching rather than to certify learning at the end of it?',
                'options' => [
                    'Formative assessment',
                    'Summative assessment',
                    'Norm-referenced assessment',
                    'Placement assessment',
                ],
                'correct_index' => 0,
                'explanation' => 'Formative assessment is administered during instruction to inform adjustments; summative assessment certifies learning after instruction.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Understand,
                'source_page' => 59,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'PROFED-TTL',
                'topic' => 'Technology Integration',
                'body' => 'In the TPACK framework, which knowledge domain is most evident when a teacher chooses an online simulation because it makes a specific concept observable for a particular class?',
                'options' => [
                    'Technological knowledge alone',
                    'Technological pedagogical content knowledge',
                    'Content knowledge alone',
                    'Pedagogical knowledge alone',
                ],
                'correct_index' => 1,
                'explanation' => 'Selecting a tool because it reveals a specific topic to specific learners requires the intersection of technology, pedagogy, and content knowledge — TPACK.',
                'difficulty' => Difficulty::Hard,
                'bloom_level' => BloomLevel::Evaluate,
                'source_page' => null,
                'status' => QuestionStatus::Pending,
                'origin' => QuestionOrigin::Ai,
            ],
            [
                'subject' => 'PROFED-TTL',
                'topic' => 'Digital Citizenship',
                'body' => 'Which practice best models digital citizenship for student teachers?',
                'options' => [
                    'publishing learners\' work online without consent',
                    'attributing reused online material to its author',
                    'reusing a single password across all accounts',
                    'sharing student records through a personal email address',
                ],
                'correct_index' => 1,
                'explanation' => 'Attributing sources respects intellectual property and models the academic honesty expected of learners.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Apply,
                'source_page' => null,
                'status' => QuestionStatus::Rejected,
                'origin' => QuestionOrigin::Ai,
            ],
            [
                'subject' => 'MAJOR-ENG',
                'topic' => 'Literary Criticism',
                'body' => '"The wind whispered secrets to the sleeping trees" is an example of:',
                'options' => ['simile', 'personification', 'hyperbole', 'metonymy'],
                'correct_index' => 1,
                'explanation' => 'Personification attributes human qualities — whispering and sleeping — to non-human things.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Remember,
                'source_page' => 88,
                'status' => QuestionStatus::Verified,
            ],
            [
                'subject' => 'MAJOR-MATH',
                'topic' => 'Calculus',
                'body' => 'What is the derivative of f(x) = ln(3x^2 + 1)?',
                'options' => ['6x / (3x^2 + 1)', '(3x^2 + 1) / 6x', '1 / (3x^2 + 1)', '6x'],
                'correct_index' => 0,
                'explanation' => 'By the chain rule, d/dx ln(u) = u\'/u with u = 3x^2 + 1, which gives 6x / (3x^2 + 1).',
                'difficulty' => Difficulty::Hard,
                'bloom_level' => BloomLevel::Apply,
                'source_page' => null,
                'status' => QuestionStatus::Pending,
                'origin' => QuestionOrigin::Ai,
            ],
            [
                'subject' => 'MAJOR-SCI',
                'topic' => 'Chemistry',
                'body' => 'What is the molarity of a solution containing 0.50 mole of solute in 250 mL of solution?',
                'options' => ['0.125 M', '0.50 M', '2.0 M', '4.0 M'],
                'correct_index' => 2,
                'explanation' => 'Molarity is moles divided by litres: 0.50 / 0.250 = 2.0 M.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Apply,
                'source_page' => 96,
                'status' => QuestionStatus::Verified,
            ],
            // One draft and one archived item so every status is represented and
            // the status filter has something to separate.
            [
                'subject' => 'GENED-MATH',
                'topic' => 'Geometry',
                'body' => 'The sum of the interior angles of a plane triangle is:',
                'options' => ['90 degrees', '180 degrees', '270 degrees', '360 degrees'],
                'correct_index' => 1,
                'explanation' => 'The interior angles of any Euclidean triangle sum to 180 degrees.',
                'difficulty' => Difficulty::Easy,
                'bloom_level' => BloomLevel::Remember,
                'source_page' => 37,
                'status' => QuestionStatus::Draft,
            ],
            [
                'subject' => 'GENED-SCI',
                'topic' => 'Physical Science',
                'body' => 'Which of the following is a chemical change?',
                'options' => ['melting ice', 'rusting iron', 'dissolving sugar in water', 'boiling water'],
                'correct_index' => 1,
                'explanation' => 'Rusting produces a new substance, iron oxide; the other options only change the physical state of the material.',
                'difficulty' => Difficulty::Medium,
                'bloom_level' => BloomLevel::Understand,
                'source_page' => 68,
                'status' => QuestionStatus::Archived,
            ],
        ];
    }
}
