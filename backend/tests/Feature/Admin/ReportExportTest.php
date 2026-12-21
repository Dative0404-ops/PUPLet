<?php

namespace Tests\Feature\Admin;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | The summary and authorization
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_read_the_report_summary(): void
    {
        $admin = User::factory()->admin()->create();
        Question::factory()->count(2)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonPath('data.questions.total', 2)
            ->assertJsonPath('data.users.admins', 1)
            ->assertJsonStructure([
                'data' => [
                    'generated_at',
                    'users' => ['total', 'admins', 'suspended'],
                    'questions' => ['total', 'verified', 'pending'],
                    'documents',
                    'attempts' => ['total', 'submitted', 'passed', 'average_percentage', 'pass_rate'],
                    'reports' => ['open', 'total'],
                    'ai' => ['cost_month_to_date_usd', 'cost_total_usd'],
                ],
            ]);
    }

    public function test_a_student_cannot_reach_the_reports(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/reports')->assertForbidden();
        $this->fromSpa()->actingAs($student)->get('/api/admin/reports/exam-records.csv')->assertForbidden();
    }

    public function test_a_guest_cannot_reach_the_reports(): void
    {
        $this->fromSpa()->getJson('/api/admin/reports')->assertUnauthorized();
        $this->fromSpa()->getJson('/api/admin/reports/print')->assertUnauthorized();
    }

    /*
    |--------------------------------------------------------------------------
    | The exports
    |--------------------------------------------------------------------------
    */

    public function test_the_exam_records_export_streams_a_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $exam = Exam::factory()->create(['title' => 'Mock 1']);
        $student = User::factory()->create(['name' => 'Juan Dela Cruz']);

        ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'user_id' => $student->id,
            'submitted_at' => now(),
            'total_questions' => 10,
            'answered_count' => 10,
            'correct_count' => 8,
            'percentage' => 80.0,
            'passed' => true,
        ]);

        $response = $this->fromSpa()->actingAs($admin)->get('/api/admin/reports/exam-records.csv');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));

        $rows = $this->parseCsv($response->streamedContent());

        $this->assertSame(
            ['Attempt ID', 'Candidate', 'Email', 'Exam', 'Mode', 'Status', 'Total', 'Answered', 'Correct', 'Percentage', 'Passed', 'Submitted'],
            $rows[0],
        );
        $this->assertContains('Juan Dela Cruz', $rows[1]);
        $this->assertContains('Mock 1', $rows[1]);
        $this->assertContains('80.00', $rows[1]);
    }

    public function test_the_performance_export_aggregates_by_exam(): void
    {
        $admin = User::factory()->admin()->create();
        $exam = Exam::factory()->create(['title' => 'Mock 1']);

        ExamAttempt::factory()->count(2)->create([
            'exam_id' => $exam->id,
            'submitted_at' => now(),
            'percentage' => 80.0,
            'passed' => true,
        ]);

        $rows = $this->parseCsv(
            $this->fromSpa()
                ->actingAs($admin)
                ->get('/api/admin/reports/performance.csv')
                ->assertOk()
                ->streamedContent(),
        );

        $this->assertSame(['Exam', 'Mode', 'Sittings', 'Average %', 'Passed', 'Pass rate %'], $rows[0]);
        $this->assertSame(['Mock 1', 'Practice', '2', '80.00', '2', '100.0'], $rows[1]);
    }

    public function test_the_question_bank_export_counts_by_axis(): void
    {
        $admin = User::factory()->admin()->create();
        Question::factory()->count(2)->create();

        $csv = $this->fromSpa()
            ->actingAs($admin)
            ->get('/api/admin/reports/question-bank.csv')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Axis,Value,Questions', $csv);
        $this->assertStringContainsString('Status,Draft,2', $csv);
        $this->assertStringContainsString('Origin,Manual,2', $csv);
    }

    public function test_the_print_route_returns_a_self_contained_html_page(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->fromSpa()->actingAs($admin)->get('/api/admin/reports/print');

        $response->assertOk();
        $this->assertStringContainsString('text/html', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('Exam performance', $response->getContent());
        $this->assertStringContainsString('Question bank', $response->getContent());
    }

    /**
     * Split a streamed CSV into rows so assertions are not thrown off by the
     * quoting `fputcsv` applies to any cell containing a space.
     *
     * @return list<list<string>>
     */
    private function parseCsv(string $csv): array
    {
        return array_map(
            static fn (string $line): array => str_getcsv($line, ',', '"', ''),
            preg_split('/\r\n|\n|\r/', trim($csv)),
        );
    }
}
