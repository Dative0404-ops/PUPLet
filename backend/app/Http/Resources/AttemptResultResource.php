<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The scored outcome of a finished sitting, with the full review.
 *
 * @mixin \App\Models\ExamAttempt
 */
class AttemptResultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exam_id' => $this->exam_id,
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'started_at' => $this->started_at,
            'expires_at' => $this->expires_at,
            'submitted_at' => $this->submitted_at,
            'time_taken_seconds' => $this->timeTakenSeconds(),
            'total_questions' => $this->total_questions,
            'answered_count' => $this->answered_count,
            'correct_count' => $this->correct_count,
            'percentage' => $this->percentage,
            'passed' => $this->passed,
            'passing_percentage' => $this->whenLoaded(
                'exam',
                fn (): int => $this->exam->passing_percentage,
            ),
            'exam' => new ExamResource($this->whenLoaded('exam')),
            'review' => AttemptReviewItemResource::collection($this->whenLoaded('answers')),
        ];
    }

    /** Wall-clock seconds the candidate spent, from start to submit. */
    private function timeTakenSeconds(): ?int
    {
        if ($this->started_at === null || $this->submitted_at === null) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->submitted_at);
    }
}
