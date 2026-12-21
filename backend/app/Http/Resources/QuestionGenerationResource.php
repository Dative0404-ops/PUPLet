<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\QuestionGeneration */
class QuestionGenerationResource extends JsonResource
{
    /**
     * The generation batch payload.
     *
     * `document`, `subject` and `topic` are included only when the caller
     * eager-loaded them, so the list and the polled detail get the names they
     * render without every response paying for the joins. `questions` and
     * `usage_logs` are nested resources so the polled detail carries the whole
     * preview in one response — the SPA has nothing else to fetch.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'subject_id' => $this->subject_id,
            'topic_id' => $this->topic_id,
            'page_from' => $this->page_from,
            'page_to' => $this->page_to,
            'count' => $this->count,
            'difficulty' => $this->difficulty,
            'question_type' => $this->question_type,
            'bloom_level' => $this->bloom_level,
            'status' => $this->status,
            'generated_count' => $this->generated_count,
            'failure_reason' => $this->failure_reason,
            'requested_by' => $this->requested_by,
            'document' => new DocumentResource($this->whenLoaded('document')),
            'subject' => new SubjectResource($this->whenLoaded('subject')),
            'topic' => new TopicResource($this->whenLoaded('topic')),
            'questions' => QuestionResource::collection($this->whenLoaded('questions')),
            'usage_logs' => AiUsageLogResource::collection($this->whenLoaded('usageLogs')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
