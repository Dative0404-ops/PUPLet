<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One item as the candidate sees it, during a sitting.
 *
 * This is the payload that must never leak an answer: it carries the body and
 * the choices in *display* order (the frozen shuffle), plus the candidate's own
 * selection and flag — but not `correct_index` and not the explanation.
 *
 * @mixin \App\Models\AttemptAnswer
 */
class AttemptQuestionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'answer_id' => $this->id,
            'question_id' => $this->question_id,
            'position' => $this->position,
            'body' => $this->question->body,
            'options' => $this->displayOptions(),
            'selected_index' => $this->selected_index,
            'flagged_for_review' => $this->flagged_for_review,
        ];
    }
}
