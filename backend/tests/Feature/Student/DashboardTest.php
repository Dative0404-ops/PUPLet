<?php

namespace Tests\Feature\Student;

use App\Enums\AttemptStatus;
use App\Enums\SubjectCategory;
use App\Models\AttemptAnswer;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\StudyGoal;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard and study-goal endpoints.
 *
 * The decision-support arithmetic is unit-tested in Tests\Unit\DssServiceTest;
 * these tests cover the wiring around it — auth, scoping, the empty state, the
 * payload shape the React page renders, and the goal's create-then-update.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Access
    |--------------------------------------------------------------------------
    */

    public function test_the_dashboard_endpoints_require_authentication(): void
    {
        $this->fromSpa()->getJson('/api/dashboard')->assertUnauthorized();
        $this->fromSpa()->getJson('/api/study-goal')->assertUnauthorized();
        $this->fromSpa()->putJson('/api/study-goal', ['weekly_exams' => 4])->assertUnauthorized();
    }

    public function test_a_suspended_candidate_is_blocked(): void
    {
        $user = User::factory()->suspended()->create();

        $this->fromSpa()->actingAs($user)->getJson('/api/dashboard')->assertForbidden();
        $this->fromSpa()->actingAs($user)->getJson('/api/study-goal')->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | The dashboard payload
    |--------------------------------------------------------------------------
    */

    public function test_the_dashboard_renders_an_empty_state_for_a_new_candidate(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.total_answered', 0)
            ->assertJsonPath('data.summary.average_score', fn ($value): bool => (float) $value === 0.0)
            ->assertJsonPath('data.summary.completed_exams', 0)
            ->assertJsonPath('data.readiness.band', 'not_ready')
            ->assertJsonPath('data.readiness.breakdown', [])
            ->assertJsonPath('data.strongest_subject', null)
            ->assertJsonPath('data.weakest_subject', null)
            ->assertJsonCount(0, 'data.study_next')
            ->assertJsonPath('data.study_plan.recommended_exam.title', 'Diagnostic practice drill')
            ->assertJsonPath('data.subject_chart.labels', [])
            ->assertJsonPath('data.topic_chart.labels', [])
            ->assertJsonCount(0, 'data.recent_results')
            ->assertJsonCount(0, 'data.activity')
            ->assertJsonPath('data.goal.weekly_exams', StudyGoal::DEFAULTS['weekly_exams'])
            ->assertJsonPath('data.goal.progress.readiness', fn ($value): bool => (float) $value === 0.0);
    }

    public function test_the_dashboard_reports_a_finished_sitting(): void
    {
        $user = User::factory()->create();
        $subject = Subject::factory()->create(['category' => SubjectCategory::ProfEd]);
        $topic = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Assessment']);
        $exam = Exam::factory()->published()->create(['title' => 'ProfEd Set A']);
        $question = Question::factory()->create([
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
        ]);

        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'user_id' => $user->id,
            'total_questions' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'percentage' => 100.0,
            'passed' => true,
        ]);

        AttemptAnswer::factory()
            ->create([
                'exam_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'position' => 0,
                'selected_index' => 0,
            ])
            ->forceFill(['is_correct' => true])
            ->save();

        $attempt->finalize(AttemptStatus::Submitted, 1, 1, 100.0, true);

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.completed_exams', 1)
            ->assertJsonPath('data.summary.total_answered', 1)
            ->assertJsonPath('data.summary.average_score', fn ($value): bool => (float) $value === 100.0)
            ->assertJsonPath('data.readiness.score', fn ($value): bool => (float) $value === 100.0)
            ->assertJsonPath('data.readiness.band', 'ready')
            ->assertJsonPath('data.strongest_subject.subject', $subject->name)
            ->assertJsonPath('data.study_next.0.topic', $topic->name)
            ->assertJsonPath('data.study_next.0.priority', 1)
            ->assertJsonPath('data.study_next.0.recommended_difficulty', 'hard')
            ->assertJsonPath('data.recent_results.0.exam_title', 'ProfEd Set A')
            ->assertJsonPath('data.activity.0.type', 'completed');
    }

    public function test_the_dashboard_never_shows_another_candidates_history(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $exam = Exam::factory()->published()->create();

        $otherAttempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'user_id' => $other->id,
            'total_questions' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'percentage' => 100.0,
        ]);
        $otherAttempt->finalize(AttemptStatus::Submitted, 1, 1, 100.0, true);

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.completed_exams', 0)
            ->assertJsonCount(0, 'data.recent_results')
            ->assertJsonCount(0, 'data.activity');
    }

    /*
    |--------------------------------------------------------------------------
    | The study goal
    |--------------------------------------------------------------------------
    */

    public function test_the_study_goal_defaults_before_it_has_been_set(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/study-goal')
            ->assertOk()
            ->assertJsonPath('data.id', null)
            ->assertJsonPath('data.weekly_exams', StudyGoal::DEFAULTS['weekly_exams'])
            ->assertJsonPath('data.weekly_minutes', StudyGoal::DEFAULTS['weekly_minutes'])
            ->assertJsonPath('data.target_readiness', StudyGoal::DEFAULTS['target_readiness']);
    }

    public function test_a_candidate_can_set_their_study_goal(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->putJson('/api/study-goal', [
                'weekly_exams' => 4,
                'weekly_minutes' => 300,
                'target_readiness' => 82,
            ])
            ->assertOk()
            ->assertJsonPath('data.weekly_exams', 4)
            ->assertJsonPath('data.weekly_minutes', 300)
            ->assertJsonPath('data.target_readiness', 82)
            ->assertJsonPath('data.id', fn ($id): bool => $id !== null);

        $this->assertDatabaseHas('study_goals', [
            'user_id' => $user->id,
            'weekly_exams' => 4,
            'weekly_minutes' => 300,
            'target_readiness' => 82,
        ]);

        // Saving again updates the same row, leaving untouched targets alone.
        $this->fromSpa()
            ->actingAs($user)
            ->putJson('/api/study-goal', ['weekly_exams' => 2])
            ->assertOk()
            ->assertJsonPath('data.weekly_exams', 2)
            ->assertJsonPath('data.weekly_minutes', 300);

        $this->assertSame(1, StudyGoal::count());

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/study-goal')
            ->assertOk()
            ->assertJsonPath('data.weekly_exams', 2);
    }

    public function test_the_study_goal_is_validated(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()->actingAs($user)
            ->putJson('/api/study-goal', ['weekly_exams' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weekly_exams');

        $this->fromSpa()->actingAs($user)
            ->putJson('/api/study-goal', ['weekly_minutes' => 10])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weekly_minutes');

        $this->fromSpa()->actingAs($user)
            ->putJson('/api/study-goal', ['target_readiness' => 101])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_readiness');

        $this->assertSame(0, StudyGoal::count());
    }
}
