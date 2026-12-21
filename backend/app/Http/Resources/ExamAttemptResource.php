<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An attempt as the exam-taking screen needs it.
 *
 * The clock is the server's, so the client is handed both the remaining seconds
 * and the server's own time — it renders a countdown from the first and uses
 * the second to correct for any skew. `questions` carries no answers.
 *
 * @mixin \App\Models\ExamAttempt
 */
class ExamAttemptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $questionsLoaded = $this->relationLoaded('answers');

        return [
            'id' => $this->id,
            'exam_id' => $this->exam_id,
            'status' => $this->status,
            'started_at' => $this->started_at,
            'expires_at' => $this->expires_at,
            'submitted_at' => $this->submitted_at,
            'remaining_seconds' => $this->remainingSeconds(),
            'server_time' => now()->toIso8601String(),
            'total_questions' => $this->total_questions,
            // Live count while sitting; the stored column once scored.
            'answered_count' => $questionsLoaded
                ? $this->answers->whereNotNull('selected_index')->count()
                : $this->answered_count,
            'exam' => new ExamResource($this->whenLoaded('exam')),
            'questions' => AttemptQuestionResource::collection($this->whenLoaded('answers')),
        ];
    }

    /**
     * Seconds left on the server's clock, or null on an untimed or finished
     * sitting (the client only counts down while there is something to count).
     */
    private function remainingSeconds(): ?int
    {
        if (! $this->isInProgress() || $this->expires_at === null) {
            return null;
        }

        return (int) max(0, now()->diffInSeconds($this->expires_at, false));
    }
}
