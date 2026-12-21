<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Document */
class DocumentResource extends JsonResource
{
    /**
     * The admin document payload.
     *
     * `subject`, `uploader` and the suggestion pair are included only when the
     * caller eager-loaded them (the list does; the one-row mutations do not), so
     * the SPA gets the names it needs to render the table without every response
     * paying for the joins.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subject_id' => $this->subject_id,
            'original_name' => $this->original_name,
            'description' => $this->description,
            'status' => $this->status,
            'page_count' => $this->page_count,
            'failure_reason' => $this->failure_reason,
            'suggested_subject_id' => $this->suggested_subject_id,
            'suggested_topic_id' => $this->suggested_topic_id,
            'uploaded_by' => $this->uploaded_by,
            'subject' => new SubjectResource($this->whenLoaded('subject')),
            'uploader' => new UserResource($this->whenLoaded('uploader')),
            'suggested_subject' => new SubjectResource($this->whenLoaded('suggestedSubject')),
            'suggested_topic' => new TopicResource($this->whenLoaded('suggestedTopic')),
            'pages_count' => $this->whenCounted('pages'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
