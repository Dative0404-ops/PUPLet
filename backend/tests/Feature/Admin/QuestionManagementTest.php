<?php

namespace Tests\Feature\Admin;

use App\Enums\QuestionStatus;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionManagementTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Listing and filtering
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_list_questions(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();
        $topic = Topic::factory()->for($subject)->create();

        Question::factory()->count(3)->for($subject)->create(['topic_id' => $topic->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.subject.id', $subject->id)
            ->assertJsonPath('data.0.topic.id', $topic->id);
    }

    /**
     * The filter the brief calls out explicitly, proved end to end: the rows are
     * written with different difficulties, the request carries the filter, and
     * both the returned page and the paginator's total come back scoped to it.
     */
    public function test_the_difficulty_filter_is_applied_end_to_end(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        Question::factory()->count(2)->for($subject)->easy()->create();
        Question::factory()->count(3)->for($subject)->medium()->create();
        Question::factory()->for($subject)->hard()->create();

        $this->assertSame(6, Question::count());

        $response = $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?difficulty=easy')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->assertSame(['easy'], array_values(array_unique(array_column($response->json('data'), 'difficulty'))));

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?difficulty=hard')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.difficulty', 'hard');
    }

    public function test_the_difficulty_filter_composes_with_the_other_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();
        $otherSubject = Subject::factory()->create();

        Question::factory()->for($subject)->easy()->create();
        Question::factory()->for($otherSubject)->easy()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/questions?difficulty=easy&subject={$subject->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.subject_id', $subject->id);
    }

    public function test_the_subject_and_topic_filters_are_applied(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();
        $topic = Topic::factory()->for($subject)->create();
        $otherTopic = Topic::factory()->for($subject)->create();

        Question::factory()->for($subject)->create(['topic_id' => $topic->id]);
        Question::factory()->for($subject)->create(['topic_id' => $otherTopic->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/questions?subject={$subject->id}&topic={$topic->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.topic_id', $topic->id);
    }

    public function test_the_status_and_origin_filters_are_applied(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        Question::factory()->for($subject)->verified($admin)->create();
        Question::factory()->for($subject)->pending()->create();
        Question::factory()->for($subject)->ai()->pending()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?status=verified')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?status=pending&origin=ai')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.origin', 'ai');
    }

    public function test_the_search_filter_matches_part_of_the_body(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        Question::factory()->for($subject)->create(['body' => 'Define photosynthesis.']);
        Question::factory()->for($subject)->create(['body' => 'What is the capital of the Philippines?']);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?search=photosynthesis')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Define photosynthesis.');
    }

    public function test_the_search_filter_treats_wildcards_as_literal_text(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        Question::factory()->for($subject)->create(['body' => 'What is 50% of 200?']);
        Question::factory()->for($subject)->create(['body' => 'Define photosynthesis.']);

        // Unescaped, "%" would be a LIKE wildcard and match every row.
        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?search=%25')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'What is 50% of 200?');
    }

    public function test_a_filter_must_be_a_known_value(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?difficulty=impossible')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('difficulty');

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/questions?status=finished')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_an_admin_can_view_a_single_question(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/questions/{$question->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $question->id)
            ->assertJsonPath('data.options', $question->options);
    }

    /*
    |--------------------------------------------------------------------------
    | Authoring
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_create_a_question(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();
        $topic = Topic::factory()->for($subject)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/questions', [
                'subject_id' => $subject->id,
                'topic_id' => $topic->id,
                'body' => 'What is the capital of the Philippines?',
                'options' => ['Manila', 'Cebu', 'Davao', 'Baguio'],
                'correct_index' => 0,
                'explanation' => 'Manila is the capital of the Philippines.',
                'difficulty' => 'easy',
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'What is the capital of the Philippines?')
            ->assertJsonPath('data.options.0', 'Manila')
            ->assertJsonPath('data.difficulty', 'easy')
            // New items land in the authoring pool, attributed to a human.
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.origin', 'manual')
            ->assertJsonPath('data.subject.id', $subject->id);

        $this->assertSame(1, Question::count());
    }

    public function test_a_question_needs_four_options_and_an_answer_within_them(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/questions', [
                'subject_id' => Subject::factory()->create()->id,
                'body' => 'How many options does this have?',
                'options' => ['One', 'Two', 'Three'],
                'correct_index' => 3,
                'difficulty' => 'easy',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['options']);

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/questions', [
                'subject_id' => Subject::factory()->create()->id,
                'body' => 'Is the answer index inside the option list?',
                'options' => ['One', 'Two', 'Three', 'Four'],
                'correct_index' => 4,
                'difficulty' => 'easy',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['correct_index']);
    }

    public function test_a_question_needs_a_known_difficulty(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/questions', [
                'subject_id' => Subject::factory()->create()->id,
                'body' => 'How hard is this?',
                'options' => ['One', 'Two', 'Three', 'Four'],
                'correct_index' => 0,
                'difficulty' => 'impossible',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('difficulty');

        $this->assertSame(0, Question::count());
    }

    public function test_a_topic_must_belong_to_the_questions_subject(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();
        $foreignTopic = Topic::factory()->for(Subject::factory())->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson('/api/admin/questions', [
                'subject_id' => $subject->id,
                'topic_id' => $foreignTopic->id,
                'body' => 'Does this topic belong here?',
                'options' => ['One', 'Two', 'Three', 'Four'],
                'correct_index' => 0,
                'difficulty' => 'easy',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('topic_id');
    }

    /**
     * `verified` claims a reviewer and `archived` claims an archive timestamp, so
     * neither can be requested as authored input — they are the result of the
     * verify and archive endpoints, which keeps the audit columns honest.
     */
    public function test_a_question_cannot_be_authored_straight_into_a_reviewed_state(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['verified', 'archived'] as $status) {
            $this->fromSpa()
                ->actingAs($admin)
                ->postJson('/api/admin/questions', [
                    'subject_id' => Subject::factory()->create()->id,
                    'body' => 'Can I skip the review?',
                    'options' => ['One', 'Two', 'Three', 'Four'],
                    'correct_index' => 0,
                    'difficulty' => 'easy',
                    'status' => $status,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');
        }

        $this->assertSame(0, Question::count());
    }

    public function test_an_admin_can_update_a_question(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->easy()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/questions/{$question->id}", [
                'body' => 'Revised body?',
                'difficulty' => 'hard',
            ])
            ->assertOk()
            ->assertJsonPath('data.body', 'Revised body?')
            ->assertJsonPath('data.difficulty', 'hard');

        $this->assertSame('hard', $question->fresh()->difficulty->value);
    }

    public function test_an_admin_can_queue_a_question_for_review_but_not_verify_it_by_patching(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/questions/{$question->id}", ['status' => 'pending'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/questions/{$question->id}", ['status' => 'verified'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(QuestionStatus::Pending, $question->fresh()->status);
    }

    /*
    |--------------------------------------------------------------------------
    | Review and lifecycle
    |--------------------------------------------------------------------------
    */

    public function test_verifying_records_the_reviewer(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->pending()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/questions/{$question->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'verified')
            ->assertJsonPath('data.verified_by', $admin->id)
            ->assertJsonPath('data.verified_at', fn ($value) => $value !== null);

        $this->assertSame($admin->id, $question->fresh()->verified_by);
    }

    public function test_rejecting_clears_an_earlier_verification(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->verified($admin)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/questions/{$question->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.verified_by', null)
            ->assertJsonPath('data.verified_at', null);

        $this->assertSame(QuestionStatus::Rejected, $question->fresh()->status);
    }

    public function test_an_admin_can_archive_and_restore_a_question(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->verified($admin)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/questions/{$question->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.archived_at', fn ($value) => $value !== null)
            ->assertJsonPath('data.verified_by', null);

        $this->assertSame(QuestionStatus::Archived, $question->fresh()->status);

        // Restoring returns the item to the authoring pool, not to `verified`.
        $this->fromSpa()
            ->actingAs($admin)
            ->deleteJson("/api/admin/questions/{$question->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.archived_at', null);

        $this->assertSame(QuestionStatus::Draft, $question->fresh()->status);
    }

    public function test_restoring_a_question_that_is_not_archived_leaves_it_alone(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->verified($admin)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->deleteJson("/api/admin/questions/{$question->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    */

    public function test_a_student_cannot_reach_the_question_bank(): void
    {
        $student = User::factory()->create();
        $question = Question::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/questions')->assertForbidden();
        $this->fromSpa()->actingAs($student)->getJson("/api/admin/questions/{$question->id}")->assertForbidden();
        $this->fromSpa()->actingAs($student)->postJson('/api/admin/questions', [
            'subject_id' => Subject::factory()->create()->id,
            'body' => 'Should a student be able to post this?',
            'options' => ['One', 'Two', 'Three', 'Four'],
            'correct_index' => 0,
            'difficulty' => 'easy',
        ])->assertForbidden();
        $this->fromSpa()->actingAs($student)->patchJson("/api/admin/questions/{$question->id}", ['difficulty' => 'hard'])->assertForbidden();
        $this->fromSpa()->actingAs($student)->postJson("/api/admin/questions/{$question->id}/verify")->assertForbidden();
        $this->fromSpa()->actingAs($student)->postJson("/api/admin/questions/{$question->id}/archive")->assertForbidden();

        // None of the rejected writes created anything.
        $this->assertSame(1, Question::count());
    }

    public function test_a_guest_cannot_reach_the_question_bank(): void
    {
        $question = Question::factory()->create();

        $this->fromSpa()->getJson('/api/admin/questions')->assertUnauthorized();
        $this->fromSpa()->getJson("/api/admin/questions/{$question->id}")->assertUnauthorized();
        $this->fromSpa()->postJson('/api/admin/questions')->assertUnauthorized();
        $this->fromSpa()->postJson("/api/admin/questions/{$question->id}/verify")->assertUnauthorized();
    }
}
