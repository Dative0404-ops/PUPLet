<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row in the attempt history: enough to list past sittings without pulling
 * every question.
 *
 * @mixin \App\Models\ExamAttempt
 */
class AttemptSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exam_id' => $this->exam_id,
            'exam_title' => $this->whenLoaded('exam', fn (): string => $this->exam->title),
            'mode' => $this->whenLoaded('exam', fn () => $this->exam->mode),
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'total_questions' => $this->total_questions,
            'answered_count' => $this->answered_count,
            'correct_count' => $this->correct_count,
            'percentage' => $this->percentage,
            'passed' => $this->passed,
            'started_at' => $this->started_at,
            'submitted_at' => $this->submitted_at,
        ];
    }
}
