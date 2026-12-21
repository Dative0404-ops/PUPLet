<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Document */
class StudyDocumentResource extends JsonResource
{
    /**
     * A ready document as the study assistant offers it.
     *
     * Deliberately narrower than `DocumentResource`: a candidate browsing the
     * source library has no business seeing the file path, the uploader or the
     * extraction failure reason, and the summarise picker only needs enough to
     * name the document and open it.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subject_id' => $this->subject_id,
            'page_count' => $this->page_count,
            'subject' => new SubjectResource($this->whenLoaded('subject')),
        ];
    }
}
