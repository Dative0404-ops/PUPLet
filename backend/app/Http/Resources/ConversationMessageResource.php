<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ConversationMessage */
class ConversationMessageResource extends JsonResource
{
    /**
     * One turn of a chat, as the SPA renders it.
     *
     * `sources` falls back to `[]` rather than `null`: a user turn, a
     * no-answer reply and an assistant turn that cited nothing all have no
     * citations, and an empty list is easier for the chat to read than a
     * nullable one. `mode` is null on user turns.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role,
            'mode' => $this->mode,
            'content' => $this->content,
            'sources' => $this->sources ?? [],
            'created_at' => $this->created_at,
        ];
    }
}
