<?php

namespace Database\Factories;

use App\Models\AiUsageLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsageLog>
 */
class AiUsageLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $prompt = fake()->numberBetween(500, 4000);
        $completion = fake()->numberBetween(100, 1500);

        return [
            // Unlinked by default: the ledger can record a call the batch no
            // longer exists for. A test that wants the link passes a generation.
            'question_generation_id' => null,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $prompt + $completion,
            'cost_usd' => fake()->randomFloat(6, 0, 0.05),
        ];
    }
}
