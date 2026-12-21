<?php

namespace Tests\Feature\Admin;

use App\Enums\QuestionStatus;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionReportTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | The queue
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_read_the_moderation_queue(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();
        QuestionReport::factory()->count(2)->create(['question_id' => $question->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/question-reports')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.escalation_threshold', 3)
            ->assertJsonPath('data.0.question.id', $question->id);
    }

    public function test_the_queue_can_be_filtered_by_status(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();
        QuestionReport::factory()->create(['question_id' => $question->id]);
        QuestionReport::factory()->resolved()->create(['question_id' => $question->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/question-reports?status=resolved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'resolved');
    }

    public function test_the_escalated_filter_returns_only_repeatedly_flagged_questions(): void
    {
        $admin = User::factory()->admin()->create();

        $noisy = Question::factory()->create();
        QuestionReport::factory()->count(3)->create(['question_id' => $noisy->id]);

        $quiet = Question::factory()->create();
        QuestionReport::factory()->create(['question_id' => $quiet->id]);

        $response = $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/question-reports?escalated=1')
            ->assertOk();

        $flagged = collect($response->json('data'))->pluck('question_id')->unique()->values();

        $this->assertSame([$noisy->id], $flagged->all());
    }

    public function test_an_unknown_filter_value_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/question-reports?reason=typoo')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    /*
    |--------------------------------------------------------------------------
    | Triaging
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_resolve_a_report(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();
        $report = QuestionReport::factory()->create(['question_id' => $question->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/question-reports/{$report->id}/resolve", [
                'resolution_note' => 'Corrected the key.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.resolved_by', $admin->id)
            ->assertJsonPath('data.resolution_note', 'Corrected the key.');

        $this->assertDatabaseHas('question_reports', [
            'id' => $report->id,
            'status' => 'resolved',
            'resolved_by' => $admin->id,
        ]);
    }

    public function test_an_admin_can_dismiss_a_report_without_a_note(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();
        $report = QuestionReport::factory()->create(['question_id' => $question->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/question-reports/{$report->id}/dismiss")
            ->assertOk()
            ->assertJsonPath('data.status', 'dismissed')
            ->assertJsonPath('data.resolution_note', null);
    }

    public function test_settling_a_report_never_moves_the_question(): void
    {
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();
        $report = QuestionReport::factory()->create(['question_id' => $question->id]);

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/question-reports/{$report->id}/resolve")
            ->assertOk();

        // The report is advisory: a moderator still approves or rejects the item
        // through the ordinary review endpoints, so its status is untouched.
        $this->assertSame(QuestionStatus::Draft, $question->fresh()->status);
    }

    public function test_a_student_cannot_read_or_settle_reports(): void
    {
        $student = User::factory()->create();
        $question = Question::factory()->create();
        $report = QuestionReport::factory()->create(['question_id' => $question->id]);

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/question-reports')->assertForbidden();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson("/api/admin/question-reports/{$report->id}/resolve")
            ->assertForbidden();

        $this->assertDatabaseHas('question_reports', ['id' => $report->id, 'status' => 'open']);
    }
}
