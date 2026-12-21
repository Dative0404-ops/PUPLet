<?php

namespace Tests\Unit;

use App\Enums\AttemptStatus;
use App\Enums\Difficulty;
use App\Enums\SubjectCategory;
use App\Models\AttemptAnswer;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\StudyGoal;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Services\DssService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The decision-support rules, tested against a real (in-memory) history.
 *
 * DssService reads the database rather than taking a payload, so these exercise
 * it through the models the way the API does — the point being to pin the
 * arithmetic (bands, weighting, ranking) that the dashboard silently depends on.
 */
class DssServiceTest extends TestCase
{
    use RefreshDatabase;

    private DssService $dss;

    protected function setUp(): void
    {
        parent::setUp();

        // A fresh instance per test: the service caches answers for its lifetime.
        $this->dss = new DssService;
    }

    /*
    |--------------------------------------------------------------------------
    | Bands and difficulty
    |--------------------------------------------------------------------------
    */

    public function test_mastery_is_classified_into_actionable_bands(): void
    {
        // No evidence is not the same as weakness.
        $this->assertSame('unknown', $this->dss->classify(null));
        $this->assertSame('weak', $this->dss->classify(0.0));
        $this->assertSame('weak', $this->dss->classify(59.99));
        $this->assertSame('developing', $this->dss->classify(60.0));
        $this->assertSame('developing', $this->dss->classify(79.99));
        $this->assertSame('strong', $this->dss->classify(80.0));
        $this->assertSame('strong', $this->dss->classify(100.0));
    }

    public function test_recommended_difficulty_follows_mastery(): void
    {
        $this->assertSame(Difficulty::Easy, $this->dss->recommendedDifficulty(null));
        $this->assertSame(Difficulty::Easy, $this->dss->recommendedDifficulty(59.0));
        $this->assertSame(Difficulty::Medium, $this->dss->recommendedDifficulty(60.0));
        $this->assertSame(Difficulty::Medium, $this->dss->recommendedDifficulty(79.0));
        $this->assertSame(Difficulty::Hard, $this->dss->recommendedDifficulty(80.0));
    }

    /*
    |--------------------------------------------------------------------------
    | Mastery
    |--------------------------------------------------------------------------
    */

    public function test_topic_mastery_is_ordered_weakest_first_and_skips_untopiced_items(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->genEd()->create();
        $strong = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Grammar']);
        $weak = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Vocabulary']);

        $this->sit($user, [
            ['question' => $this->question($subject, $strong), 'is_correct' => true],
            ['question' => $this->question($subject, $weak), 'is_correct' => false],
            ['question' => $this->question($subject, $weak), 'is_correct' => false],
            // No topic: it still feeds the subject, but there is no topic to score.
            ['question' => $this->question($subject, null), 'is_correct' => true],
        ]);

        $topics = $this->dss->topicMastery($user);

        $this->assertCount(2, $topics);
        $this->assertSame('Vocabulary', $topics[0]['topic']);
        $this->assertSame(0.0, $topics[0]['mastery']);
        $this->assertSame('weak', $topics[0]['status']);
        $this->assertSame('Grammar', $topics[1]['topic']);
        $this->assertSame(100.0, $topics[1]['mastery']);
    }

    public function test_subject_mastery_counts_every_answered_question_including_untopiced_ones(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->genEd()->create();
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);

        $this->sit($user, [
            ['question' => $this->question($subject, $topic), 'is_correct' => true],
            ['question' => $this->question($subject, $topic), 'is_correct' => false],
            ['question' => $this->question($subject, null), 'is_correct' => true],
            ['question' => $this->question($subject, null), 'is_correct' => false],
        ]);

        $subjects = $this->dss->subjectMastery($user);

        $this->assertCount(1, $subjects);
        $this->assertSame($subject->id, $subjects[0]['subject_id']);
        $this->assertSame(4, $subjects[0]['answered']);
        $this->assertSame(2, $subjects[0]['correct']);
        $this->assertSame(50.0, $subjects[0]['mastery']);
        $this->assertSame('weak', $subjects[0]['status']);
    }

    public function test_only_the_candidates_own_finished_answers_are_considered(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $subject = Subject::factory()->create();
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);

        // Another candidate's finished sitting.
        $this->sit($other, [['question' => $this->question($subject, $topic), 'is_correct' => true]]);

        // The candidate's own sitting, still open — a draft, not evidence.
        $open = ExamAttempt::factory()->create([
            'user_id' => $user->id,
            'total_questions' => 1,
            'answered_count' => 1,
        ]);
        AttemptAnswer::factory()
            ->create([
                'exam_attempt_id' => $open->id,
                'question_id' => $this->question($subject, $topic)->id,
                'position' => 0,
                'selected_index' => 0,
            ])
            ->forceFill(['is_correct' => true])
            ->save();

        $this->assertSame([], $this->dss->topicMastery($user));
        $this->assertSame([], $this->dss->subjectMastery($user));
        $this->assertSame(0.0, $this->dss->examReadiness($user)['score']);
    }

    /*
    |--------------------------------------------------------------------------
    | Ranking
    |--------------------------------------------------------------------------
    */

    public function test_priority_topics_rank_by_mastery_then_by_evidence_volume(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->create();
        $weakButThin = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Weak']);
        $weakButSolid = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Solid']);
        $strong = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Strong']);

        $rows = [
            ['question' => $this->question($subject, $weakButThin), 'is_correct' => false],
            // Same 0% mastery, but measured over more answers, so it outranks.
            ['question' => $this->question($subject, $weakButSolid), 'is_correct' => false],
            ['question' => $this->question($subject, $weakButSolid), 'is_correct' => false],
            ['question' => $this->question($subject, $weakButSolid), 'is_correct' => false],
            ['question' => $this->question($subject, $strong), 'is_correct' => true],
            ['question' => $this->question($subject, $strong), 'is_correct' => true],
            ['question' => $this->question($subject, $strong), 'is_correct' => true],
        ];

        $this->sit($user, $rows);

        $topics = $this->dss->priorityTopics($user, 5);

        // Solid (0% over 3) first, then Weak (0% over 1), then Strong (100%).
        $this->assertSame(['Solid', 'Weak', 'Strong'], array_column($topics, 'topic'));
        $this->assertSame([1, 2, 3], array_column($topics, 'priority'));
        $this->assertSame(['easy', 'easy', 'hard'], array_column($topics, 'recommended_difficulty'));

        $this->assertCount(2, $this->dss->priorityTopics($user, 2));
    }

    /*
    |--------------------------------------------------------------------------
    | Readiness
    |--------------------------------------------------------------------------
    */

    public function test_exam_readiness_weights_areas_and_renormalises_over_practised_ones(): void
    {
        $user = User::factory()->create();
        $genEd = Subject::factory()->genEd()->create();
        $major = Subject::factory()->major()->create();

        // GenEd 50% (weight 0.30) and Major 100% (weight 0.30), ProfEd untouched.
        // Renormalised: (50 * .30 + 100 * .30) / .60 = 75.
        $this->sit($user, [
            ['question' => $this->question($genEd, null), 'is_correct' => true],
            ['question' => $this->question($genEd, null), 'is_correct' => false],
            ['question' => $this->question($major, null), 'is_correct' => true],
            ['question' => $this->question($major, null), 'is_correct' => true],
        ]);

        $readiness = $this->dss->examReadiness($user);

        $this->assertSame(75.0, $readiness['score']);
        $this->assertSame('ready', $readiness['band']);
        $this->assertCount(2, $readiness['breakdown']);
        $this->assertSame('gen_ed', $readiness['breakdown'][0]['area']);
        $this->assertSame(50.0, $readiness['breakdown'][0]['accuracy']);
        $this->assertSame('major', $readiness['breakdown'][1]['area']);
        $this->assertSame(100.0, $readiness['breakdown'][1]['accuracy']);
    }

    public function test_readiness_of_a_single_practised_area_is_that_areas_accuracy(): void
    {
        $user = User::factory()->create();
        $profEd = Subject::factory()->profEd()->create();

        // A candidate who has drilled only one area is scored on that area, not
        // marked down for the two they have not opened.
        $this->sit($user, [
            ['question' => $this->question($profEd, null), 'is_correct' => true],
            ['question' => $this->question($profEd, null), 'is_correct' => true],
            ['question' => $this->question($profEd, null), 'is_correct' => false],
            ['question' => $this->question($profEd, null), 'is_correct' => false],
        ]);

        $readiness = $this->dss->examReadiness($user);

        $this->assertSame(50.0, $readiness['score']);
        $this->assertSame('not_ready', $readiness['band']);
        $this->assertCount(1, $readiness['breakdown']);
        $this->assertSame('prof_ed', $readiness['breakdown'][0]['area']);
    }

    public function test_readiness_is_not_ready_with_no_history(): void
    {
        $readiness = $this->dss->examReadiness(User::factory()->create());

        $this->assertSame(0.0, $readiness['score']);
        $this->assertSame('not_ready', $readiness['band']);
        $this->assertSame([], $readiness['breakdown']);
    }

    /*
    |--------------------------------------------------------------------------
    | The plan
    |--------------------------------------------------------------------------
    */

    public function test_study_plan_targets_the_weakest_topic_with_verified_questions(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->major()->create();
        $weak = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Fractions']);

        $this->sit($user, [
            ['question' => $this->question($subject, $weak), 'is_correct' => false],
        ]);

        // Three verified items are what the drill can actually draw from.
        Question::factory()->count(3)->verified()->create([
            'subject_id' => $subject->id,
            'topic_id' => $weak->id,
        ]);
        // A pending one is never drawn.
        Question::factory()->pending()->create([
            'subject_id' => $subject->id,
            'topic_id' => $weak->id,
        ]);

        $plan = $this->dss->studyPlan($user);

        $this->assertSame('Focused drill — Fractions', $plan['recommended_exam']['title']);
        $this->assertSame('major', $plan['recommended_exam']['area']);
        $this->assertSame($weak->id, $plan['recommended_exam']['topic_id']);
        $this->assertSame(Difficulty::Easy->value, $plan['recommended_exam']['difficulty']);
        $this->assertSame(3, $plan['recommended_exam']['question_count']);
        $this->assertCount(1, $plan['schedule']);
        $this->assertSame('Fractions', $plan['schedule'][0]['focus']);
        $this->assertSame(now()->addDay()->toDateString(), $plan['schedule'][0]['date']);
    }

    public function test_study_plan_without_history_is_a_diagnostic_drill(): void
    {
        $plan = $this->dss->studyPlan(User::factory()->create());

        $this->assertSame('Diagnostic practice drill', $plan['recommended_exam']['title']);
        $this->assertNull($plan['recommended_exam']['area']);
        $this->assertNull($plan['recommended_exam']['topic_id']);
        $this->assertSame(20, $plan['recommended_exam']['question_count']);
        $this->assertSame([], $plan['focus_topics']);
        $this->assertCount(1, $plan['schedule']);
    }

    /*
    |--------------------------------------------------------------------------
    | The dashboard
    |--------------------------------------------------------------------------
    */

    public function test_dashboard_summarises_history_and_reports_the_goal(): void
    {
        $user = User::factory()->create();
        StudyGoal::factory()->ambitious()->create(['user_id' => $user->id]);
        $subject = Subject::factory()->profEd()->create();
        $topic = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Assessment']);

        $this->sit($user, [
            ['question' => $this->question($subject, $topic), 'is_correct' => true],
            ['question' => $this->question($subject, $topic), 'is_correct' => true],
            ['question' => $this->question($subject, $topic), 'is_correct' => true],
            ['question' => $this->question($subject, $topic), 'is_correct' => false],
        ]);

        $dashboard = $this->dss->dashboard($user);

        $this->assertSame(4, $dashboard['summary']['total_answered']);
        $this->assertSame(75.0, $dashboard['summary']['average_score']);
        $this->assertSame(1, $dashboard['summary']['completed_exams']);

        $this->assertSame(75.0, $dashboard['readiness']['score']);
        $this->assertSame('ready', $dashboard['readiness']['band']);

        $this->assertSame($subject->name, $dashboard['strongest_subject']['subject']);
        $this->assertSame($subject->name, $dashboard['weakest_subject']['subject']);

        $this->assertSame($topic->name, $dashboard['study_next'][0]['topic']);
        $this->assertSame(
            'Focused drill — '.$topic->name,
            $dashboard['study_plan']['recommended_exam']['title'],
        );

        $this->assertSame([$subject->name], $dashboard['subject_chart']['labels']);
        $this->assertSame([75.0], $dashboard['subject_chart']['values']);
        $this->assertSame([$topic->name], $dashboard['topic_chart']['labels']);

        $this->assertSame(1, $dashboard['recent_results']->count());
        $this->assertSame('completed', $dashboard['activity'][0]['type']);

        // The saved, more ambitious goal is reported, with this week's progress.
        $this->assertSame(5, $dashboard['goal']['weekly_exams']);
        $this->assertSame(360, $dashboard['goal']['weekly_minutes']);
        $this->assertSame(85, $dashboard['goal']['target_readiness']);
        $this->assertSame(1, $dashboard['goal']['progress']['weekly_exams']);
        $this->assertSame(75.0, $dashboard['goal']['progress']['readiness']);
    }

    public function test_dashboard_falls_back_to_the_default_goal_before_one_is_set(): void
    {
        $dashboard = $this->dss->dashboard(User::factory()->create());

        $this->assertSame(StudyGoal::DEFAULTS['weekly_exams'], $dashboard['goal']['weekly_exams']);
        $this->assertSame(StudyGoal::DEFAULTS['weekly_minutes'], $dashboard['goal']['weekly_minutes']);
        $this->assertSame(StudyGoal::DEFAULTS['target_readiness'], $dashboard['goal']['target_readiness']);
        $this->assertSame(0, $dashboard['goal']['progress']['weekly_exams']);
        $this->assertSame(0, $dashboard['recent_results']->count());
        $this->assertSame([], $dashboard['activity']);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * A question filed under a subject, optionally under a topic.
     */
    private function question(Subject $subject, ?Topic $topic): Question
    {
        return Question::factory()->create([
            'subject_id' => $subject->id,
            'topic_id' => $topic?->id,
        ]);
    }

    /**
     * Record a finished sitting for the candidate — one answer per given row —
     * and return it.
     *
     * `answered_count`/`percentage` are written onto the attempt itself (they
     * are what the dashboard summarises); `is_correct` is set per answer through
     * `forceFill`, because the scorer, not the factory, owns that column.
     *
     * @param  list<array{question: Question, is_correct: bool}>  $rows
     */
    private function sit(User $user, array $rows): ExamAttempt
    {
        $answered = count($rows);
        $correct = count(array_filter($rows, fn (array $row): bool => $row['is_correct']));
        $percentage = $answered > 0 ? round($correct / $answered * 100, 2) : 0.0;

        $attempt = ExamAttempt::factory()->create([
            'user_id' => $user->id,
            'total_questions' => $answered,
            'answered_count' => $answered,
            'correct_count' => $correct,
            'percentage' => $percentage,
            'passed' => $percentage >= 75,
        ]);

        foreach (array_values($rows) as $position => $row) {
            AttemptAnswer::factory()
                ->create([
                    'exam_attempt_id' => $attempt->id,
                    'question_id' => $row['question']->id,
                    'position' => $position,
                    'selected_index' => 0,
                ])
                ->forceFill(['is_correct' => $row['is_correct']])
                ->save();
        }

        $attempt->finalize(
            AttemptStatus::Submitted,
            $correct,
            $answered,
            $percentage,
            $percentage >= 75,
        );

        return $attempt;
    }
}
