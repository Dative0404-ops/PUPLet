<?php

namespace Tests\Feature\Exam;

use App\Enums\AttemptStatus;
use App\Models\AttemptAnswer;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamAttemptTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Starting a sitting
    |--------------------------------------------------------------------------
    */

    public function test_starting_an_attempt_draws_verified_questions_and_shuffles_the_choices(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 2]);

        $first = Question::factory()->verified()->create(['correct_index' => 0]);
        $second = Question::factory()->verified()->create(['correct_index' => 3]);
        // Only verified items are ever drawn.
        Question::factory()->pending()->create();

        $response = $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/exams/{$exam->id}/attempts")
            ->assertCreated()
            ->assertJsonPath('data.status', AttemptStatus::InProgress->value)
            ->assertJsonPath('data.total_questions', 2)
            ->assertJsonCount(2, 'data.questions');

        $attempt = ExamAttempt::firstOrFail();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $attempt->question_order);
        $this->assertSame(2, $attempt->answers()->count());

        // The sitting payload must never leak the answer.
        $payload = $response->json('data.questions.0');
        $this->assertArrayNotHasKey('correct_index', $payload);
        $this->assertArrayNotHasKey('explanation', $payload);

        // The frozen shuffle is what the choices follow, in order.
        $firstAnswer = $attempt->answers()->orderBy('position')->firstOrFail();
        $this->assertSame($firstAnswer->question_id, $response->json('data.questions.0.question_id'));
        $this->assertSame(
            $firstAnswer->displayOptions(),
            $response->json('data.questions.0.options'),
        );

        foreach ($attempt->answers as $answer) {
            $this->assertEqualsCanonicalizing([0, 1, 2, 3], $answer->option_order);
            $this->assertCount(4, $answer->displayOptions());
        }
    }

    public function test_a_timed_attempt_carries_a_server_side_deadline(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->timed(45)->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/exams/{$exam->id}/attempts")
            ->assertCreated()
            ->assertJsonPath('data.remaining_seconds', fn (int $seconds): bool => $seconds > 44 * 60 && $seconds <= 45 * 60);

        $attempt = ExamAttempt::firstOrFail();
        $this->assertNotNull($attempt->expires_at);
        $this->assertSame(45, (int) round($attempt->started_at->diffInMinutes($attempt->expires_at)));
    }

    public function test_an_untimed_attempt_has_no_deadline(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/exams/{$exam->id}/attempts")
            ->assertCreated()
            ->assertJsonPath('data.remaining_seconds', null)
            ->assertJsonPath('data.expires_at', null);

        $this->assertNull(ExamAttempt::firstOrFail()->expires_at);
    }

    public function test_an_exam_with_no_available_questions_cannot_be_started(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 5]);

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/exams/{$exam->id}/attempts")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exam');

        $this->assertSame(0, ExamAttempt::count());
    }

    /*
    |--------------------------------------------------------------------------
    | Autosave
    |--------------------------------------------------------------------------
    */

    public function test_autosave_stores_the_choice_and_the_flag(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 2]);
        Question::factory()->count(2)->verified()->create();

        $attemptId = $this->startAttempt($student, $exam);
        $answer = AttemptAnswer::where('exam_attempt_id', $attemptId)->firstOrFail();

        $this->fromSpa()
            ->actingAs($student)
            ->patchJson("/api/attempts/{$attemptId}/answers", [
                'answers' => [[
                    'question_id' => $answer->question_id,
                    'selected_index' => 3,
                    'flagged_for_review' => true,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.answered_count', 1);

        $answer->refresh();
        $this->assertSame(3, $answer->selected_index);
        $this->assertTrue($answer->flagged_for_review);
        $this->assertNotNull($answer->answered_at);
    }

    public function test_autosave_can_flag_without_touching_the_choice(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $attemptId = $this->startAttempt($student, $exam);
        $answer = AttemptAnswer::where('exam_attempt_id', $attemptId)->firstOrFail();

        $this->fromSpa()
            ->actingAs($student)
            ->patchJson("/api/attempts/{$attemptId}/answers", [
                'answers' => [[
                    'question_id' => $answer->question_id,
                    'flagged_for_review' => true,
                ]],
            ])
            ->assertOk();

        $answer->refresh();
        $this->assertTrue($answer->flagged_for_review);
        // The choice was never sent, so it is untouched.
        $this->assertNull($answer->selected_index);
    }

    public function test_autosave_ignores_a_question_that_is_not_part_of_the_attempt(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $attemptId = $this->startAttempt($student, $exam);

        // No 422: an autosave that names an unrelated item is simply skipped.
        $this->fromSpa()
            ->actingAs($student)
            ->patchJson("/api/attempts/{$attemptId}/answers", [
                'answers' => [['question_id' => 999999, 'selected_index' => 1]],
            ])
            ->assertOk();

        $this->assertSame(
            0,
            AttemptAnswer::where('exam_attempt_id', $attemptId)->whereNotNull('selected_index')->count(),
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Scoring
    |--------------------------------------------------------------------------
    */

    public function test_scoring_survives_the_choice_shuffle(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        $question = Question::factory()->verified()->create([
            'options' => ['Alpha', 'Beta', 'Gamma', 'Delta'],
            'correct_index' => 2,
            'explanation' => 'Gamma is the third letter of the Greek alphabet.',
        ]);

        $attemptId = $this->startAttempt($student, $exam);
        $answer = AttemptAnswer::where('exam_attempt_id', $attemptId)->firstOrFail();

        $correctPosition = array_search($question->correct_index, $answer->option_order, true);
        $this->assertNotFalse($correctPosition);
        // The correct choice is exactly where the shuffle put it.
        $this->assertSame('Gamma', $answer->displayOptions()[$correctPosition]);

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/attempts/{$attemptId}/submit", [
                'answers' => [[
                    'question_id' => $question->id,
                    'selected_index' => $correctPosition,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AttemptStatus::Submitted->value)
            ->assertJsonPath('data.correct_count', 1)
            ->assertJsonPath('data.answered_count', 1)
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.percentage', fn ($value): bool => (float) $value === 100.0)
            ->assertJsonPath('data.review.0.selected_index', $correctPosition)
            ->assertJsonPath('data.review.0.correct_index', $correctPosition)
            ->assertJsonPath('data.review.0.is_correct', true)
            ->assertJsonPath('data.review.0.explanation', $question->explanation);
    }

    public function test_answering_the_wrong_display_index_scores_zero(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        $question = Question::factory()->verified()->create(['correct_index' => 1]);

        $attemptId = $this->startAttempt($student, $exam);
        $answer = AttemptAnswer::where('exam_attempt_id', $attemptId)->firstOrFail();
        $correctPosition = (int) array_search($question->correct_index, $answer->option_order, true);
        $wrongPosition = ($correctPosition + 1) % 4;

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/attempts/{$attemptId}/submit", [
                'answers' => [[
                    'question_id' => $question->id,
                    'selected_index' => $wrongPosition,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.correct_count', 0)
            ->assertJsonPath('data.passed', false)
            ->assertJsonPath('data.percentage', fn ($value): bool => (float) $value === 0.0)
            ->assertJsonPath('data.review.0.is_correct', false)
            // The correct answer is still revealed on review.
            ->assertJsonPath('data.review.0.correct_index', $correctPosition);
    }

    public function test_submitting_twice_does_not_rescore(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        $question = Question::factory()->verified()->create(['correct_index' => 0]);

        $attemptId = $this->startAttempt($student, $exam);
        $answer = AttemptAnswer::where('exam_attempt_id', $attemptId)->firstOrFail();
        $correctPosition = array_search($question->correct_index, $answer->option_order, true);

        $payload = ['answers' => [['question_id' => $question->id, 'selected_index' => $correctPosition]]];

        $this->fromSpa()->actingAs($student)
            ->postJson("/api/attempts/{$attemptId}/submit", $payload)
            ->assertOk()
            ->assertJsonPath('data.correct_count', 1);

        // A second submit — a double click, or the autosubmit racing the user —
        // returns the same scored result rather than failing.
        $this->fromSpa()->actingAs($student)
            ->postJson("/api/attempts/{$attemptId}/submit", $payload)
            ->assertOk()
            ->assertJsonPath('data.status', AttemptStatus::Submitted->value)
            ->assertJsonPath('data.correct_count', 1);

        $this->assertSame(1, ExamAttempt::count());
    }

    /*
    |--------------------------------------------------------------------------
    | The server-side timer
    |--------------------------------------------------------------------------
    */

    public function test_an_expired_attempt_is_auto_submitted_when_it_is_read(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->timed(60)->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $attemptId = $this->startAttempt($student, $exam);

        $this->travel(61)->minutes();

        $this->fromSpa()
            ->actingAs($student)
            ->getJson("/api/attempts/{$attemptId}")
            ->assertOk()
            ->assertJsonPath('data.status', AttemptStatus::Expired->value)
            ->assertJsonPath('data.remaining_seconds', null);

        $this->assertSame(AttemptStatus::Expired, ExamAttempt::findOrFail($attemptId)->status);

        $this->travelBack();
    }

    public function test_an_expired_attempt_is_finalised_before_an_answer_can_be_written(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->timed(60)->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $attemptId = $this->startAttempt($student, $exam);
        $answer = AttemptAnswer::where('exam_attempt_id', $attemptId)->firstOrFail();

        $this->travel(61)->minutes();

        $this->fromSpa()
            ->actingAs($student)
            ->patchJson("/api/attempts/{$attemptId}/answers", [
                'answers' => [['question_id' => $answer->question_id, 'selected_index' => 2]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AttemptStatus::Expired->value);

        // The clock won: the late answer was never stored.
        $this->assertNull($answer->fresh()->selected_index);
        $this->assertSame(0, ExamAttempt::findOrFail($attemptId)->answered_count);

        $this->travelBack();
    }

    /*
    |--------------------------------------------------------------------------
    | History, results and retake
    |--------------------------------------------------------------------------
    */

    public function test_the_history_lists_only_the_candidates_own_attempts(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        $exam = Exam::factory()->published()->create();

        ExamAttempt::factory()->create(['exam_id' => $exam->id, 'user_id' => $student->id]);
        ExamAttempt::factory()->create(['exam_id' => $exam->id, 'user_id' => $other->id]);

        $this->fromSpa()
            ->actingAs($student)
            ->getJson('/api/attempts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.exam_title', $exam->title);
    }

    public function test_the_results_endpoint_reveals_the_correct_answers_and_explanations(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        $question = Question::factory()->verified()->create([
            'correct_index' => 0,
            'explanation' => 'Because it is.',
        ]);

        $attemptId = $this->startAttempt($student, $exam);
        $this->fromSpa()->actingAs($student)->postJson("/api/attempts/{$attemptId}/submit")->assertOk();

        $this->fromSpa()
            ->actingAs($student)
            ->getJson("/api/attempts/{$attemptId}/results")
            ->assertOk()
            ->assertJsonPath('data.total_questions', 1)
            ->assertJsonPath('data.correct_count', 0)
            ->assertJsonPath('data.passing_percentage', $exam->passing_percentage)
            ->assertJsonPath('data.review.0.question_id', $question->id)
            ->assertJsonPath('data.review.0.explanation', 'Because it is.')
            ->assertJsonPath('data.review.0.correct_index', fn ($value): bool => $value !== null);
    }

    public function test_a_candidate_can_retake_an_exam(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->published()->create(['question_count' => 1]);
        Question::factory()->verified()->create();

        $firstId = $this->startAttempt($student, $exam);
        $this->fromSpa()->actingAs($student)->postJson("/api/attempts/{$firstId}/submit")->assertOk();

        $newId = (int) $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/attempts/{$firstId}/retake")
            ->assertCreated()
            ->assertJsonPath('data.status', AttemptStatus::InProgress->value)
            ->assertJsonPath('data.total_questions', 1)
            ->json('data.id');

        $this->assertNotSame($firstId, $newId);
        $this->assertSame(2, ExamAttempt::count());
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    */

    public function test_a_candidate_cannot_touch_another_candidates_attempt(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        $attempt = ExamAttempt::factory()->create(['user_id' => $other->id]);

        $this->fromSpa()->actingAs($student)->getJson("/api/attempts/{$attempt->id}")->assertForbidden();
        $this->fromSpa()->actingAs($student)->getJson("/api/attempts/{$attempt->id}/results")->assertForbidden();
        $this->fromSpa()->actingAs($student)->patchJson("/api/attempts/{$attempt->id}/answers", [
            'answers' => [['question_id' => 1, 'selected_index' => 0]],
        ])->assertForbidden();
        $this->fromSpa()->actingAs($student)->postJson("/api/attempts/{$attempt->id}/submit")->assertForbidden();
        $this->fromSpa()->actingAs($student)->postJson("/api/attempts/{$attempt->id}/retake")->assertForbidden();
    }

    public function test_an_unpublished_exam_owned_by_someone_else_cannot_be_sat(): void
    {
        $student = User::factory()->create();
        $exam = Exam::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/exams/{$exam->id}/attempts")
            ->assertForbidden();
    }

    public function test_a_guest_cannot_reach_the_attempt_endpoints(): void
    {
        $attempt = ExamAttempt::factory()->create();

        $this->fromSpa()->getJson('/api/attempts')->assertUnauthorized();
        $this->fromSpa()->getJson("/api/attempts/{$attempt->id}")->assertUnauthorized();
        $this->fromSpa()->getJson("/api/attempts/{$attempt->id}/results")->assertUnauthorized();
        $this->fromSpa()->postJson("/api/attempts/{$attempt->id}/submit")->assertUnauthorized();
    }

    /** Begin a sitting through the API and return its id. */
    private function startAttempt(User $student, Exam $exam): int
    {
        return (int) $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/exams/{$exam->id}/attempts")
            ->assertCreated()
            ->json('data.id');
    }
}
