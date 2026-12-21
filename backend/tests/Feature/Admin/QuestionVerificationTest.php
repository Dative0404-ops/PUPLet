<?php

namespace Tests\Feature\Admin;

use App\Enums\QuestionStatus;
use App\Jobs\VerifyQuestionJob;
use App\Models\Question;
use App\Models\QuestionVerification;
use App\Models\Subject;
use App\Models\User;
use App\Services\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QuestionVerificationTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Queueing a review
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_queue_a_verification(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->pending()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/questions/{$question->id}/verifications")
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.question_id', $question->id)
            ->assertJsonPath('data.requested_by', $admin->id);

        Queue::assertPushed(VerifyQuestionJob::class);
        $this->assertDatabaseHas('question_verifications', [
            'question_id' => $question->id,
            'requested_by' => $admin->id,
            'status' => 'queued',
        ]);
    }

    /**
     * Reviewing spends the provider budget, so it is gated like the question
     * bank: a signed-in candidate must not be able to trigger a check.
     */
    public function test_a_non_admin_cannot_queue_a_verification(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $question = Question::factory()->pending()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->postJson("/api/admin/questions/{$question->id}/verifications")
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewing
    |--------------------------------------------------------------------------
    */

    /**
     * The pipeline end to end: the job calls the AI service and files the
     * verdict, leaving the question itself untouched — the call is advisory.
     */
    public function test_the_job_files_the_verdict_and_logs_the_call(): void
    {
        $question = Question::factory()->pending()->create();
        $verification = QuestionVerification::factory()->forQuestion($question)->queued()->create();

        Http::fake([
            '*/verify-question' => Http::response($this->aiVerdict(), 200),
        ]);

        (new VerifyQuestionJob($verification))->handle(app(VerificationService::class));

        $verification->refresh();

        $this->assertSame('completed', $verification->status->value);
        $this->assertSame(85, $verification->quality_score);
        $this->assertSame(0.9, $verification->confidence);
        $this->assertTrue($verification->answer_correct);
        $this->assertFalse($verification->ambiguous);
        $this->assertSame(3, $verification->cited_pages[0]['page_number']);

        // The verdict never moves the question: a person still signs it off.
        $this->assertSame(QuestionStatus::Pending, $question->fresh()->status);

        // The usage ledger records what the call cost, linked to the review.
        $this->assertDatabaseHas('ai_usage_logs', [
            'question_verification_id' => $verification->id,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 1200,
            'completion_tokens' => 300,
            'total_tokens' => 1500,
        ]);
    }

    /** A provider refusal is recorded on the review, not swallowed. */
    public function test_a_refused_call_is_recorded_as_a_failed_review(): void
    {
        $verification = QuestionVerification::factory()->queued()->create();

        Http::fake([
            '*/verify-question' => Http::response(
                ['detail' => 'The LLM provider could not be reached.'],
                502,
            ),
        ]);

        (new VerifyQuestionJob($verification))->handle(app(VerificationService::class));

        $verification->refresh();

        $this->assertSame('failed', $verification->status->value);
        $this->assertStringContainsString('could not be reached', (string) $verification->failure_reason);
        $this->assertDatabaseCount('ai_usage_logs', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Surfacing the verdict
    |--------------------------------------------------------------------------
    */

    public function test_the_verdict_can_be_polled(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->pending()->create();
        $verification = QuestionVerification::factory()->forQuestion($question)->completed()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/verifications/{$verification->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.question_id', $question->id)
            ->assertJsonPath('data.quality_score', 100)
            ->assertJsonPath('data.question.id', $question->id);
    }

    /**
     * The bank list carries each item's latest verdict, which is what the queue
     * and the Questions table render beside the Approve/Reject buttons.
     */
    public function test_the_question_list_carries_the_latest_verdict(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->pending()->create([
            'subject_id' => Subject::factory()->create()->id,
        ]);

        QuestionVerification::factory()->forQuestion($question)->completed()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.id', $question->id)
            ->assertJsonPath('data.0.verification.status', 'completed')
            ->assertJsonPath('data.0.verification.quality_score', 100);
    }

    /** A question never reviewed carries no verdict, rather than a null-shaped one. */
    public function test_a_question_without_a_verdict_reports_none(): void
    {
        $admin = User::factory()->admin()->create();
        Question::factory()->pending()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.verification', null);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * A well-formed `/verify-question` body, shaped like the real one.
     *
     * @return array<string, mixed>
     */
    private function aiVerdict(): array
    {
        return [
            'question_id' => 1,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'checks' => [
                'answer_correct' => true,
                'explanation_accurate' => true,
                'relevant_to_source' => true,
                'ambiguous' => false,
                'unsupported_info' => false,
            ],
            'recommended_index' => null,
            'quality_score' => 85,
            'confidence' => 0.9,
            'cited_pages' => [
                ['page_number' => 3, 'excerpt' => 'The passage the item is grounded on.'],
            ],
            'duplicates' => [],
            'issues' => [],
            'source_available' => true,
            'usage' => [
                'prompt_tokens' => 1200,
                'completion_tokens' => 300,
                'total_tokens' => 1500,
                'cost_usd' => 0.00036,
            ],
        ];
    }
}
