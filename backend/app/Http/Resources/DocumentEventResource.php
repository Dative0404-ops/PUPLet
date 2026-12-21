<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DocumentEvent */
class DocumentEventResource extends JsonResource
{
    /**
     * One line of a document's history.
     *
     * The raw `type` travels with its label so the SPA can pick an icon without
     * owning the vocabulary — the enum is the source of truth.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->type->label(),
            'message' => $this->message,
            'user' => new UserResource($this->whenLoaded('user')),
            'created_at' => $this->created_at,
        ];
    }
}
