<?php

namespace Tests\Feature\Admin;

use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Jobs\GenerateQuestionsJob;
use App\Models\Document;
use App\Models\Question;
use App\Models\QuestionGeneration;
use App\Models\Subject;
use App\Models\User;
use App\Services\GenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QuestionGenerationTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Queueing a batch
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_queue_a_generation(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/generations', $this->payload())
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.generated_count', 0)
            ->assertJsonPath('data.requested_by', $admin->id);

        Queue::assertPushed(GenerateQuestionsJob::class);
        $this->assertDatabaseHas('question_generations', [
            'requested_by' => $admin->id,
            'status' => 'queued',
        ]);
    }

    /**
     * Drafting is an authoring action, so it is gated exactly like the question
     * bank: a signed-in candidate must not be able to spend the provider budget.
     */
    public function test_a_non_admin_cannot_queue_a_generation(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->postJson('/api/admin/generations', $this->payload())
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_an_unordered_page_window_is_rejected(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/generations', $this->payload(['page_from' => 9, 'page_to' => 4]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('page_to');

        Queue::assertNothingPushed();
    }

    /*
    |--------------------------------------------------------------------------
    | Drafting
    |--------------------------------------------------------------------------
    */

    /**
     * The pipeline end to end: the job calls the AI service, and what comes back
     * lands in the bank as reviewable AI items rather than examinable ones.
     */
    public function test_the_job_saves_drafted_items_as_pending_ai_questions(): void
    {
        $generation = QuestionGeneration::factory()
            ->targeting(Subject::factory()->create())
            ->queued()
            ->create();

        Http::fake([
            '*/generate-questions' => Http::response($this->aiReply(2), 200),
        ]);

        (new GenerateQuestionsJob($generation))->handle(app(GenerationService::class));

        $generation->refresh();

        $this->assertSame('completed', $generation->status->value);
        $this->assertSame(2, $generation->generated_count);

        $this->assertDatabaseCount('questions', 2);
        $this->assertDatabaseHas('questions', [
            'origin' => QuestionOrigin::Ai->value,
            'status' => QuestionStatus::Pending->value,
            'generation_id' => $generation->id,
            'subject_id' => $generation->subject_id,
            'source_document_id' => $generation->document_id,
        ]);

        // The usage ledger records what the call cost, linked to the batch.
        $this->assertDatabaseHas('ai_usage_logs', [
            'question_generation_id' => $generation->id,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 1200,
            'completion_tokens' => 300,
            'total_tokens' => 1500,
        ]);
    }

    /** A provider refusal is recorded on the batch, not swallowed. */
    public function test_a_refused_call_is_recorded_as_a_failed_batch(): void
    {
        $generation = QuestionGeneration::factory()
            ->targeting(Subject::factory()->create())
            ->queued()
            ->create();

        Http::fake([
            '*/generate-questions' => Http::response(
                ['detail' => 'The selected pages have no extracted text to ground questions on.'],
                422,
            ),
        ]);

        (new GenerateQuestionsJob($generation))->handle(app(GenerationService::class));

        $generation->refresh();

        $this->assertSame('failed', $generation->status->value);
        $this->assertStringContainsString('no extracted text', (string) $generation->failure_reason);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('ai_usage_logs', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Preview
    |--------------------------------------------------------------------------
    */

    public function test_the_preview_returns_the_batch_and_its_questions(): void
    {
        $admin = User::factory()->admin()->create();
        $generation = QuestionGeneration::factory()->completed(1)->create();

        Question::factory()->ai()->pending()->create([
            'subject_id' => $generation->subject_id,
            'generation_id' => $generation->id,
        ]);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/generations/{$generation->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonCount(1, 'data.questions')
            ->assertJsonPath('data.questions.0.origin', QuestionOrigin::Ai->value);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'document_id' => Document::factory()->ready()->create()->id,
            'page_from' => 1,
            'page_to' => 5,
            'subject_id' => Subject::factory()->create()->id,
            'topic_id' => null,
            'count' => 3,
            'difficulty' => 'medium',
            'question_type' => 'standard',
            'bloom_level' => null,
        ], $overrides);
    }

    /**
     * A well-formed `/generate-questions` body, shaped like the real one.
     *
     * @return array<string, mixed>
     */
    private function aiReply(int $count): array
    {
        return [
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'usage' => [
                'prompt_tokens' => 1200,
                'completion_tokens' => 300,
                'total_tokens' => 1500,
                'cost_usd' => 0.00036,
            ],
            'questions' => collect(range(1, $count))->map(fn (int $i): array => [
                'body' => "Drafted question {$i}?",
                'options' => ['Alpha', 'Beta', 'Gamma', 'Delta'],
                'correct_index' => 1,
                'explanation' => 'Because Beta.',
                'difficulty' => 'medium',
                'bloom_level' => 'understand',
                'source_page' => $i,
            ])->all(),
        ];
    }
}
