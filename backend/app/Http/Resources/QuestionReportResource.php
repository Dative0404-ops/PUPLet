<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\QuestionReport */
class QuestionReportResource extends JsonResource
{
    /**
     * One report, as a flat mirror of the stored row plus the question it
     * concerns.
     *
     * The reason and status are sent as their enum instances and serialise to
     * their backing strings — the same values the SPA's own vocabulary uses —
     * so no lookup table is needed on either side. `question` carries the
     * subject, topic and open-report count the queue renders in the row.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'question_id' => $this->question_id,
            'reason' => $this->reason,
            'detail' => $this->detail,
            'status' => $this->status,
            'reported_by' => $this->reported_by,
            'resolved_by' => $this->resolved_by,
            'resolved_at' => $this->resolved_at,
            'resolution_note' => $this->resolution_note,
            'question' => new QuestionResource($this->whenLoaded('question')),
            'reporter' => new UserResource($this->whenLoaded('reporter')),
            'resolver' => new UserResource($this->whenLoaded('resolver')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
