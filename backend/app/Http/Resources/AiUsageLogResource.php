<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AiUsageLog */
class AiUsageLogResource extends JsonResource
{
    /**
     * One line of the AI usage ledger.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'question_generation_id' => $this->question_generation_id,
            'question_verification_id' => $this->question_verification_id,
            'provider' => $this->provider,
            'model' => $this->model,
            'prompt_tokens' => $this->prompt_tokens,
            'completion_tokens' => $this->completion_tokens,
            'total_tokens' => $this->total_tokens,
            'cost_usd' => $this->cost_usd,
            'created_at' => $this->created_at,
        ];
    }
}
