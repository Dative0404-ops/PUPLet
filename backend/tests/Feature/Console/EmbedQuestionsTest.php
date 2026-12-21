<?php

namespace Tests\Feature\Console;

use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmbedQuestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_backfill_streams_the_bank_and_logs_the_cost(): void
    {
        Question::factory()->count(2)->create();

        Http::fake([
            '*/embed-questions' => Http::response([
                'provider' => 'openai',
                'model' => 'text-embedding-3-small',
                'embedded' => 2,
                'usage' => [
                    'prompt_tokens' => 40,
                    'completion_tokens' => 0,
                    'total_tokens' => 40,
                    'cost_usd' => 0.000006,
                ],
            ], 200),
        ]);

        $this->artisan('questions:embed')->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/embed-questions')
            && count($request['questions']) === 2);

        $this->assertDatabaseHas('ai_usage_logs', [
            'provider' => 'openai',
            'model' => 'text-embedding-3-small',
            'total_tokens' => 40,
        ]);
    }

    public function test_the_backfill_stops_when_the_service_refuses(): void
    {
        Question::factory()->count(2)->create();

        Http::fake([
            '*/embed-questions' => Http::response(['detail' => 'The provider is down.'], 502),
        ]);

        $this->artisan('questions:embed')->assertFailed();

        $this->assertDatabaseCount('ai_usage_logs', 0);
    }

    public function test_an_empty_bank_does_nothing(): void
    {
        Http::fake();

        $this->artisan('questions:embed')->assertSuccessful();

        Http::assertNothingSent();
    }
}
