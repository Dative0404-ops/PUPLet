<?php

namespace Tests\Feature\Admin;

use App\Models\AiUsageLog;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_sees_the_ai_monitor_overview(): void
    {
        $admin = User::factory()->admin()->create();
        AiUsageLog::factory()->create([
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 800,
            'completion_tokens' => 200,
            'total_tokens' => 1000,
            'cost_usd' => 0.012345,
        ]);

        $response = $this->fromSpa()->actingAs($admin)->getJson('/api/admin/ai-monitor')->assertOk();

        $response->assertJsonPath('data.usage.calls', 1)
            ->assertJsonPath('data.usage.total_tokens', 1000)
            ->assertJsonPath('data.cost_per_model.0.model', 'gpt-4o-mini')
            ->assertJsonStructure([
                'data' => [
                    'generated_at',
                    'usage' => ['calls', 'prompt_tokens', 'completion_tokens', 'total_tokens', 'cost_total_usd', 'cost_month_to_date_usd', 'monthly_cap_usd', 'by_source'],
                    'cost_per_day',
                    'cost_per_model',
                    'generated_vs_manual' => ['ai', 'manual', 'total', 'ai_share'],
                    'failed_jobs' => ['total', 'recent'],
                ],
            ]);

        $this->assertSame(0.0123, round((float) $response->json('data.usage.cost_total_usd'), 4));
    }

    public function test_the_daily_series_is_zero_filled_and_records_today(): void
    {
        $admin = User::factory()->admin()->create();
        AiUsageLog::factory()->create(['cost_usd' => 0.25]);
        AiUsageLog::factory()->create(['cost_usd' => 0.75]);

        $series = $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/ai-monitor')
            ->assertOk()
            ->json('data.cost_per_day');

        $this->assertCount(30, $series);

        $today = $series[29];
        $this->assertSame(now()->toDateString(), $today['date']);
        $this->assertSame(2, $today['calls']);
        $this->assertSame(1.0, round((float) $today['cost_usd'], 4));
        // Yesterday had no calls, and still appears.
        $this->assertSame(0, $series[28]['calls']);
    }

    public function test_the_generated_versus_manual_split_counts_the_bank(): void
    {
        $admin = User::factory()->admin()->create();
        Question::factory()->count(3)->ai()->create();
        Question::factory()->count(2)->create();

        $response = $this->fromSpa()->actingAs($admin)->getJson('/api/admin/ai-monitor')->assertOk();

        $response->assertJsonPath('data.generated_vs_manual.ai.total', 3)
            ->assertJsonPath('data.generated_vs_manual.manual.total', 2)
            ->assertJsonPath('data.generated_vs_manual.total', 5);

        $this->assertSame(60.0, round((float) $response->json('data.generated_vs_manual.ai_share'), 1));
    }

    public function test_failed_jobs_are_reported_with_their_first_exception_line(): void
    {
        $admin = User::factory()->admin()->create();

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => "RuntimeException: the AI service timed out\n#0 /app/jobs/GenerateQuestionsJob.php",
            'failed_at' => now(),
        ]);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/ai-monitor')
            ->assertOk()
            ->assertJsonPath('data.failed_jobs.total', 1)
            ->assertJsonPath('data.failed_jobs.recent.0.queue', 'default')
            ->assertJsonPath('data.failed_jobs.recent.0.exception', 'RuntimeException: the AI service timed out');
    }

    public function test_a_student_cannot_reach_the_ai_monitor(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/ai-monitor')->assertForbidden();
    }
}
