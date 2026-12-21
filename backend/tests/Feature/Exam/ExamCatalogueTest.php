<?php

namespace Tests\Feature\Exam;

use App\Enums\ExamMode;
use App\Models\Exam;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamCatalogueTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Catalogue
    |--------------------------------------------------------------------------
    */

    public function test_a_student_sees_only_published_exams(): void
    {
        $student = User::factory()->create();

        Exam::factory()->mockBoard()->create(['title' => 'Published Board']);
        Exam::factory()->create(['title' => 'Someone else\'s private drill']);

        $this->fromSpa()
            ->actingAs($student)
            ->getJson('/api/exams')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Published Board')
            ->assertJsonPath('data.0.mode', ExamMode::MockBoard->value);
    }

    public function test_the_catalogue_can_be_filtered_by_mode(): void
    {
        $student = User::factory()->create();

        Exam::factory()->mockBoard()->create();
        Exam::factory()->published()->create(['title' => 'Published practice drill']);

        $this->fromSpa()
            ->actingAs($student)
            ->getJson('/api/exams?mode=mock_board')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.mode', ExamMode::MockBoard->value);

        $this->fromSpa()
            ->actingAs($student)
            ->getJson('/api/exams?mode=practice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.mode', ExamMode::Practice->value);
    }

    public function test_an_unknown_mode_is_rejected(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->getJson('/api/exams?mode=trivia')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mode');
    }

    public function test_a_student_can_view_a_published_exam_but_not_a_private_one(): void
    {
        $student = User::factory()->create();
        $published = Exam::factory()->mockBoard()->create();
        $private = Exam::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->getJson("/api/exams/{$published->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $published->id);

        $this->fromSpa()
            ->actingAs($student)
            ->getJson("/api/exams/{$private->id}")
            ->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | Setup vocabulary
    |--------------------------------------------------------------------------
    */

    public function test_the_setup_endpoint_returns_the_areas_difficulties_and_subjects(): void
    {
        $student = User::factory()->create();
        $subject = Subject::factory()->create();
        Topic::factory()->for($subject)->create();

        $this->fromSpa()
            ->actingAs($student)
            ->getJson('/api/exams/setup')
            ->assertOk()
            ->assertJsonPath('data.categories.0.value', 'gen_ed')
            ->assertJsonCount(3, 'data.categories')
            ->assertJsonCount(3, 'data.difficulties')
            ->assertJsonCount(1, 'data.subjects')
            ->assertJsonPath('data.subjects.0.id', $subject->id)
            ->assertJsonCount(1, 'data.subjects.0.topics');
    }

    /*
    |--------------------------------------------------------------------------
    | Authoring a practice blueprint
    |--------------------------------------------------------------------------
    */

    public function test_a_student_can_author_a_private_practice_blueprint(): void
    {
        $student = User::factory()->create();
        $subject = Subject::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson('/api/exams', [
                'title' => 'My Grammar Drill',
                'subject_id' => $subject->id,
                'difficulty' => 'easy',
                'question_count' => 10,
                'timed' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'My Grammar Drill')
            // The service — not the request — decides the mode and visibility.
            ->assertJsonPath('data.mode', ExamMode::Practice->value)
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('data.timed', false)
            ->assertJsonPath('data.subject.id', $subject->id);

        $this->assertSame($student->id, Exam::first()->created_by);
    }

    public function test_a_timed_blueprint_must_carry_a_duration(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson('/api/exams', [
                'title' => 'Timed but no clock',
                'question_count' => 10,
                'timed' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_minutes');

        $this->assertSame(0, Exam::count());
    }

    public function test_a_practice_blueprint_needs_a_question_count(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->postJson('/api/exams', ['title' => 'Countless'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('question_count');
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    */

    public function test_a_guest_cannot_reach_the_exam_catalogue(): void
    {
        $exam = Exam::factory()->create();

        $this->fromSpa()->getJson('/api/exams')->assertUnauthorized();
        $this->fromSpa()->getJson('/api/exams/setup')->assertUnauthorized();
        $this->fromSpa()->getJson("/api/exams/{$exam->id}")->assertUnauthorized();
        $this->fromSpa()->postJson('/api/exams')->assertUnauthorized();
    }
}
