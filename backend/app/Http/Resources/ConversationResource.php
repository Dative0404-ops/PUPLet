<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Conversation */
class ConversationResource extends JsonResource
{
    /**
     * One study-assistant chat.
     *
     * `messages` is nested when the caller eager-loaded it — the resume read
     * does; the list does not, because a chat list only needs the titles. The
     * scope (`subject`, `document`) is nested the same way so the SPA can label a
     * resumed chat without a second lookup.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subject_id' => $this->subject_id,
            'document_id' => $this->document_id,
            'subject' => new SubjectResource($this->whenLoaded('subject')),
            'document' => new StudyDocumentResource($this->whenLoaded('document')),
            'messages' => ConversationMessageResource::collection($this->whenLoaded('messages')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
