<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\QuestionVerification */
class QuestionVerificationResource extends JsonResource
{
    /**
     * One AI verdict on a question, as a flat mirror of the stored row.
     *
     * The findings, the score they were folded into and the evidence behind them
     * are all top level, so the SPA renders the verdict without a second lookup.
     * The collection fields fall back to `[]` rather than `null`: a queued or
     * failed review has none, and an empty list is easier for the queue to read
     * than a nullable one.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'question_id' => $this->question_id,
            'status' => $this->status,
            'provider' => $this->provider,
            'model' => $this->model,
            'answer_correct' => $this->answer_correct,
            'explanation_accurate' => $this->explanation_accurate,
            'relevant_to_source' => $this->relevant_to_source,
            'ambiguous' => $this->ambiguous,
            'unsupported_info' => $this->unsupported_info,
            'recommended_index' => $this->recommended_index,
            'quality_score' => $this->quality_score,
            'confidence' => $this->confidence,
            'cited_pages' => $this->cited_pages ?? [],
            'duplicates' => $this->duplicates ?? [],
            'issues' => $this->issues ?? [],
            'source_available' => $this->source_available,
            'failure_reason' => $this->failure_reason,
            'requested_by' => $this->requested_by,
            'question' => new QuestionResource($this->whenLoaded('question')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
