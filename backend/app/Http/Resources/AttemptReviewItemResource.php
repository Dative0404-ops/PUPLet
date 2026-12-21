<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One item in the post-exam review.
 *
 * Unlike the sitting payload, this one reveals everything: the correct choice
 * (in display position, found through the stored shuffle) and the explanation.
 * It is only ever returned by the results endpoint, once the attempt is scored.
 *
 * @mixin \App\Models\AttemptAnswer
 */
class AttemptReviewItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'question_id' => $this->question_id,
            'position' => $this->position,
            'body' => $this->question->body,
            'options' => $this->displayOptions(),
            'selected_index' => $this->selected_index,
            'correct_index' => $this->correctPosition(),
            'is_correct' => (bool) $this->is_correct,
            'flagged_for_review' => $this->flagged_for_review,
            'explanation' => $this->question->explanation,
            'difficulty' => $this->question->difficulty,
        ];
    }
}
