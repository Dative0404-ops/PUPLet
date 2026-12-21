<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Subject */
class SubjectResource extends JsonResource
{
    /**
     * `topics` is nested rather than served from a second endpoint: the admin
     * question list needs both dropdowns at once, and there are only a handful
     * of subjects, so one small call beats two paginated ones.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'category' => $this->category,
            'description' => $this->description,
            'topics' => TopicResource::collection($this->whenLoaded('topics')),
        ];
    }
}
