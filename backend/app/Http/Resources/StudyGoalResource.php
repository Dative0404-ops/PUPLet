<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A candidate's weekly study targets.
 *
 * `id` is null until the goal has been saved, which is how the dashboard can tell
 * "the defaults" from "targets the candidate chose" without a second endpoint.
 *
 * @mixin \App\Models\StudyGoal
 */
class StudyGoalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'weekly_exams' => $this->weekly_exams,
            'weekly_minutes' => $this->weekly_minutes,
            'target_readiness' => $this->target_readiness,
        ];
    }
}
